<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use App\Models\clientCreation;
use App\Models\transaction;
use App\Models\bankTransaction;
use App\Models\clientBalance;
use Illuminate\Validation\Rule;
use App\Services\LedgerService;
use App\Services\ActivityLog;
use App\Services\ChannelService;

class transactionController extends Controller
{
    public function transactionCreation()
    {
        return view('transaction.clientTransactionCreation', $this->formData(null));
    }

    /** Clients (with balances), sources and the latest entries for the add/edit form. */
    private function formData(?transaction $txn): array
    {
        $clients = \App\Models\clientCreation::query()
            ->leftJoin('client_balances', 'client_balances.client_id', '=', 'client_creations.id')
            ->select('client_creations.id', 'client_creations.client_name', 'client_creations.client_phone',
                DB::raw('COALESCE(client_balances.balance, client_creations.opening_balance, 0) as balance'))
            ->orderBy('client_creations.client_name')->get();
        $sources = \App\Models\source::orderBy('source_name')->get(['id', 'source_name']);
        $recent = transaction::query()
            ->leftJoin('client_creations', 'client_creations.id', '=', 'transactions.transaction_client_name')
            ->select('transactions.*', 'client_creations.client_name')
            ->orderByDesc('transactions.id')->limit(8)->get();
        $selectedClient = $txn ? (int) $txn->transaction_client_name : (int) request()->query('client');
        $channels = ChannelService::options((int) session('business_id'));
        $rates = ChannelService::rates();

        return compact('txn', 'clients', 'sources', 'recent', 'selectedClient', 'channels', 'rates');
    }

    // save or update client transaction
    public function saveTransaction(Request $request)
    {
        $data = $request->validate([
            'itemId'   => 'nullable|integer',
            'clientId' => ['required', 'integer', Rule::exists('client_creations', 'id')->where('business_id', $request->session()->get('business_id'))],
            'sourceId' => ['nullable', 'integer', Rule::exists('sources', 'id')->where('business_id', $request->session()->get('business_id'))],
            'type'     => 'required|in:Debit,Credit',
            'amount'   => 'required|numeric|min:0.01',
            'date'     => 'required|date',
            'description' => 'nullable|string',
            'channel'  => ['nullable', 'string', 'regex:/^(cash|bank:\d+|mobile:\d+)$/'],
            'mobile_mode' => 'nullable|in:agent,personal',
        ], ['channel.regex' => 'Choose a valid channel.']);

        [$channel, $bankId, $mobileId] = ChannelService::parse($data['channel'] ?? null);
        $bizId = (int) $request->session()->get('business_id');
        if ($bankId && !DB::table('bank_accounts')->where('id', $bankId)->where('business_id', $bizId)->exists()) {
            return back()->withErrors(['channel' => 'Choose a valid bank account.'])->withInput();
        }
        if ($mobileId && !DB::table('mobile_accounts')->where('id', $mobileId)->where('business_id', $bizId)->exists()) {
            return back()->withErrors(['channel' => 'Choose a valid mobile number.'])->withInput();
        }
        $mode = $channel === 'mobile' ? ($data['mobile_mode'] ?? 'agent') : null;

        DB::beginTransaction();
        try {
            $clientId = (int) $data['clientId'];
            $oldClientId = null;

            if (!empty($data['itemId'])) {
                $txn = transaction::find($data['itemId']);   // business scope applies
                if (!$txn) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Transaction not found.');
                }
                $oldClientId = (int) $txn->transaction_client_name;
                $before = ActivityLog::row('transactions', $txn->id);
            } else {
                $txn = new transaction();
                $txn->business_id = $request->session()->get('business_id');
            }

            $txn->transaction_client_name = $clientId;
            $txn->transaction_source = $data['sourceId'] ?? null;
            $txn->type = $data['type'];
            $txn->amount = (float) $data['amount'];
            $txn->date = $data['date'];
            $txn->description = $data['description'] ?? null;
            $txn->channel = $channel;
            $txn->bank_account_id = $bankId;
            $txn->mobile_account_id = $mobileId;
            $txn->mobile_mode = $mode;
            if ($channel === 'mobile') {
                // keep the rate saved on this transaction unless the mode changed
                $keepRate = $txn->exists && $txn->getOriginal('mobile_mode') === $mode && $txn->getOriginal('profit_rate') !== null;
                $txn->profit_rate = $keepRate ? (float) $txn->getOriginal('profit_rate') : ChannelService::rates()[$mode];
                $txn->profit = ChannelService::profit((float) $txn->amount, (float) $txn->profit_rate);
            } else {
                $txn->profit_rate = null;
                $txn->profit = 0;
            }
            $txn->save();
            $clientName = DB::table('client_creations')->where('id', $clientId)->value('client_name');
            foreach (ChannelService::sync($txn, $clientName) as $bankAccountId) {
                LedgerService::recalcBank($bankAccountId);
            }
            ActivityLog::record(isset($before) ? 'updated' : 'created', 'transactions', $txn->id, $before ?? null, ActivityLog::row('transactions', $txn->id));

            // rebuild balances from scratch for every client this touched
            if ($oldClientId && $oldClientId !== $clientId) {
                LedgerService::recalcClient($oldClientId);
            }
            LedgerService::recalcClient($clientId);

            DB::commit();
            // after editing go back to the list; after adding stay on the form for the next entry
            return !empty($data['itemId'])
                ? redirect()->route('transactionList')->with('success', 'Transaction saved.')
                : redirect()->route('transactionCreation')->with('success', 'Transaction saved.');
        } catch (\Throwable $e) {
            DB::rollBack();
            if (app()->environment('testing')) {
                throw $e;
            }
            report($e);
            return redirect()->back()->with('error', 'Failed to save transaction.');
        }
    }

    public function transactionList()
    {
        $req = request();
        $range = $req->query('range', 'month');            // today | week | month | all | custom
        $from = $to = null;
        if ($range === 'today') { $from = $to = now()->toDateString(); }
        elseif ($range === 'week') { $from = now()->subDays(6)->toDateString(); $to = now()->toDateString(); }
        elseif ($range === 'month') { $from = now()->startOfMonth()->toDateString(); $to = now()->toDateString(); }
        elseif ($range === 'custom') {
            $from = $req->date('from')?->toDateString();
            $to = $req->date('to')?->toDateString();
        }
        $clientId = (int) $req->query('client');
        $type = in_array($req->query('type'), ['Credit', 'Debit'], true) ? $req->query('type') : null;

        $query = transaction::query()
            ->leftJoin('client_creations', 'client_creations.id', '=', 'transactions.transaction_client_name')
            ->leftJoin('sources', 'sources.id', '=', 'transactions.transaction_source')
            ->tap(fn ($q) => ChannelService::joinLabels($q))
            ->when($from, fn ($q) => $q->where('transactions.date', '>=', $from))
            ->when($to, fn ($q) => $q->where('transactions.date', '<=', $to))
            ->when($clientId, fn ($q) => $q->where('transactions.transaction_client_name', $clientId))
            ->when($type, fn ($q) => $q->whereRaw('LOWER(transactions.type) = ?', [strtolower($type)]));

        $totals = (clone $query)->selectRaw("COALESCE(SUM(CASE WHEN LOWER(transactions.type) = 'credit' THEN transactions.amount ELSE 0 END),0) as credit, COALESCE(SUM(CASE WHEN LOWER(transactions.type) = 'debit' THEN transactions.amount ELSE 0 END),0) as debit, COUNT(*) as n, COALESCE(SUM(transactions.profit),0) as profit")->first();

        $transactions = $query
            ->select('transactions.*', 'client_creations.client_name', 'sources.source_name', 'ch_ma.number as mobile_number', 'ch_ba.account_number as bank_account_number')
            ->selectRaw(ChannelService::sqlLabel().' as channel_label')
            ->orderByDesc('transactions.date')->orderByDesc('transactions.id')
            ->paginate(50)->withQueryString();

        $clients = \App\Models\clientCreation::orderBy('client_name')->get(['id', 'client_name']);

        return view('transaction.clientTransactionList', [
            'transactions' => $transactions,
            'clients' => $clients,
            'filters' => compact('range', 'from', 'to', 'clientId', 'type'),
            'credit' => (float) $totals->credit,
            'debit' => (float) $totals->debit,
            'count' => (int) $totals->n,
            'profit' => (float) $totals->profit,
        ]);
    }

    public function transactionEdit($id)
    {
        $txn = transaction::findOrFail($id);   // 404 for other businesses

        return view('transaction.clientTransactionCreation', $this->formData($txn));
    }


    // Delete transaction and rebuild the client's balance
    public function deleteTransaction($id)
    {
        DB::beginTransaction();
        try {
            $txn = transaction::find($id);
            if (!$txn) {
                DB::rollBack();
                return redirect()->route('transactionList')->with('error', 'Transaction not found.');
            }
            $clientId = (int) $txn->transaction_client_name;
            ActivityLog::record('deleted', 'transactions', $txn->id, ActivityLog::row('transactions', $txn->id));
            foreach (ChannelService::unlink((int) $txn->id) as $bankAccountId) {
                LedgerService::recalcBank($bankAccountId);
            }
            $txn->delete();
            LedgerService::recalcClient($clientId);

            DB::commit();
            return redirect()->route('transactionList')->with('success', 'Transaction deleted.');
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            return redirect()->route('transactionList')->with('error', 'Failed to delete transaction.');
        }
    }

    // Bulk delete transactions and rebuild affected clients
    public function bulkDeleteTransactions(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer'
        ]);

        DB::beginTransaction();
        try {
            $txns = transaction::whereIn('id', $data['ids'])->get(['id', 'transaction_client_name']);
            if ($txns->isEmpty()) {
                DB::rollBack();
                return redirect()->route('transactionList')->with('error', 'No transactions found to delete.');
            }

            foreach ($txns as $t) {
                ActivityLog::record('deleted', 'transactions', $t->id, ActivityLog::row('transactions', $t->id));
            }
            $banks = [];
            foreach ($txns as $t) {
                $banks = array_merge($banks, ChannelService::unlink((int) $t->id));
            }
            transaction::whereIn('id', $txns->pluck('id'))->delete();
            foreach (array_unique($banks) as $bankAccountId) {
                LedgerService::recalcBank((int) $bankAccountId);
            }
            foreach ($txns->pluck('transaction_client_name')->unique() as $clientId) {
                LedgerService::recalcClient((int) $clientId);
            }

            DB::commit();
            return redirect()->route('transactionList')->with('success', 'Selected transactions deleted.');
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            return redirect()->route('transactionList')->with('error', 'Failed to delete selected transactions.');
        }
    }

    //bank transaction add/edit form (?id= edits, ?account= preselects an account)
    public function bankTransactionCreation(Request $request)
    {
        $bizId = $request->session()->get('business_id');
        [$typeCol, $amtCol] = LedgerService::bankColumns();
        $dateCol = $this->detectBankTransactionDateColumn();

        $editData = null;
        if ($request->query('id')) {
            $editData = DB::table('bank_transactions')->where('id', $request->query('id'))->where('business_id', $bizId)->first();
            abort_if(!$editData, 404);
            if (!empty($editData->client_transaction_id)) {
                return redirect()->route('transactionEdit', ['id' => $editData->client_transaction_id])
                    ->with('error', 'This bank entry comes from a client transaction. Change it here instead.');
            }
            if (!empty($editData->expense_id)) {
                return redirect()->route('expenses.index', ['edit' => $editData->expense_id])
                    ->with('error', 'This bank entry comes from Income & Expense. Change it here instead.');
            }
        }
        $accounts = DB::table('bank_accounts')
            ->leftJoin('bank_manages', 'bank_manages.id', '=', 'bank_accounts.bank_manage_id')
            ->leftJoin('bank_balances', 'bank_balances.bank_account_id', '=', 'bank_accounts.id')
            ->where('bank_accounts.business_id', $bizId)
            ->select('bank_accounts.id', 'bank_accounts.account_name', 'bank_accounts.account_number', 'bank_manages.bank_name',
                DB::raw('COALESCE(bank_balances.balance, bank_accounts.opening_balance, 0) as balance'))
            ->orderBy('bank_accounts.account_name')->get();
        $recent = DB::table('bank_transactions')
            ->leftJoin('bank_accounts', 'bank_accounts.id', '=', 'bank_transactions.bank_account_id')
            ->where('bank_transactions.business_id', $bizId)
            ->select('bank_transactions.id', "bank_transactions.$typeCol as t", "bank_transactions.$amtCol as a", "bank_transactions.$dateCol as d", 'bank_accounts.account_name')
            ->orderByDesc('bank_transactions.id')->limit(8)->get();
        $selectedAccount = $editData ? (int) $editData->bank_account_id : (int) $request->query('account');
        $edit = $editData ? (object) [
            'id' => $editData->id, 'type' => ucfirst(strtolower((string) $editData->{$typeCol})),
            'amount' => (float) $editData->{$amtCol}, 'date' => $editData->{$dateCol}, 'description' => $editData->description,
        ] : null;

        return view('transaction.bankTransactionCreation', compact('accounts', 'recent', 'selectedAccount', 'edit'));
    }

    // Edit link in the bank transaction list points here; reuse the creation form
    public function bankTransactionEdit($id)
    {
        return redirect()->route('bankTransactionCreation', ['id' => $id]);
    }

    // Helper: detect columns for bank_transactions
    protected function detectBankTransactionTypeColumn()
    {
        $candidates = ['type','transaction_type','txn_type','payment_type','tran_type','txnType','trx_type'];
        foreach ($candidates as $c) {
            if (Schema::hasColumn('bank_transactions', $c)) return $c;
        }
        return 'type';
    }
    protected function detectBankTransactionAmountColumn()
    {
        $candidates = ['amount','txn_amount','transaction_amount','credit_amount','debit_amount','amount_paid'];
        foreach ($candidates as $c) {
            if (Schema::hasColumn('bank_transactions', $c)) return $c;
        }
        return 'amount';
    }
    protected function detectBankTransactionDateColumn()
    {
        $candidates = ['date', 'txn_date', 'transaction_date', 'trans_date', 'entry_date'];
        foreach ($candidates as $c) {
            if (Schema::hasColumn('bank_transactions', $c)) return $c;
        }
        return 'date';
    }

    // Save or update bank transaction
    public function saveBankTransaction(Request $request)
    {
        $typeCol = $this->detectBankTransactionTypeColumn();
        $amtCol = $this->detectBankTransactionAmountColumn();
        $dateCol = $this->detectBankTransactionDateColumn();

        $validated = $request->validate([
            'bank_account_id' => ['required', 'integer', Rule::exists('bank_accounts', 'id')->where('business_id', $request->session()->get('business_id'))],
            'type' => 'required|in:Debit,Credit,credit,debit',
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'description' => 'nullable|string|max:255',
            'itemId' => 'nullable|integer'
        ]);

        $bankAccountId = $validated['bank_account_id'];
        $type = strtolower($validated['type']);
        $amount = (float)$validated['amount'];

        \DB::beginTransaction();
        try {
            if (!empty($validated['itemId'])) {
                // Update: reverse old effect, apply new effect
                $txn = \DB::table('bank_transactions')
                    ->where('id', $validated['itemId'])
                    ->where('business_id', $request->session()->get('business_id'))
                    ->first();
                if ($txn && !empty($txn->expense_id)) {
                    \DB::rollBack();
                    return redirect()->route('expenses.index', ['edit' => $txn->expense_id])
                        ->with('error', 'This bank entry comes from Income & Expense. Change it here instead.');
                }
                if ($txn && !empty($txn->client_transaction_id)) {
                    \DB::rollBack();
                    return redirect()->route('transactionEdit', ['id' => $txn->client_transaction_id])
                        ->with('error', 'This bank entry comes from a client transaction. Change it here instead.');
                }
                if ($txn) {
                    $before = (array) $txn;
                    \DB::table('bank_transactions')->where('id', $txn->id)->update([
                        'bank_account_id' => $bankAccountId,
                        $typeCol => $validated['type'],
                        $amtCol => $validated['amount'],
                        $dateCol => $validated['date'],
                        'description' => $validated['description'] ?? null,
                        'updated_at' => \Carbon\Carbon::now(),
                    ]);
                    ActivityLog::record('updated', 'bank_transactions', $txn->id, $before, ActivityLog::row('bank_transactions', $txn->id));
                    // rebuild the old account too when the transaction moved
                    LedgerService::recalcBank((int) $txn->bank_account_id);
                    LedgerService::recalcBank((int) $bankAccountId);
                }
                $msg = 'Bank transaction updated successfully.';
            } else {
                $newId = \DB::table('bank_transactions')->insertGetId([
                    'bank_account_id' => $bankAccountId,
                    'business_id' => $request->session()->get('business_id'),
                    $typeCol => $validated['type'],
                    $amtCol => $validated['amount'],
                    $dateCol => $validated['date'],
                    'description' => $validated['description'] ?? null,
                    'created_at' => \Carbon\Carbon::now(),
                    'updated_at' => \Carbon\Carbon::now(),
                ]);
                ActivityLog::record('created', 'bank_transactions', $newId, null, ActivityLog::row('bank_transactions', $newId));
                LedgerService::recalcBank((int) $bankAccountId);
                $msg = 'Bank transaction saved successfully.';
            }
            \DB::commit();
        } catch (\Throwable $e) {
            \DB::rollBack();
            report($e);
            return back()->withInput()->with('error', 'Failed to save transaction.');
        }
        // after adding stay on the form for the next entry; after editing go back to the list
        return !empty($validated['itemId'])
            ? redirect()->route('bankTransactionList')->with('success', $msg)
            : redirect()->route('bankTransactionCreation')->with('success', $msg);
    }

    // Delete bank transaction
    public function deleteBankTransaction($id)
    {
        $typeCol = $this->detectBankTransactionTypeColumn();
        $amtCol = $this->detectBankTransactionAmountColumn();

        \DB::beginTransaction();
        try {
            $txn = \DB::table('bank_transactions')
                ->where('id', $id)
                ->where('business_id', request()->session()->get('business_id'))
                ->first();
            if ($txn && (!empty($txn->client_transaction_id) || !empty($txn->expense_id))) {
                \DB::rollBack();
                return redirect()->route('bankTransactionList')->with('error', 'This bank entry comes from a client transaction or Income & Expense. Delete or change it there instead.');
            }
            if ($txn) {
                ActivityLog::record('deleted', 'bank_transactions', $txn->id, (array) $txn);
                \DB::table('bank_transactions')->where('id', $txn->id)->delete();
                LedgerService::recalcBank((int) $txn->bank_account_id);
            }
            \DB::commit();
        } catch (\Throwable $e) {
            \DB::rollBack();
            return redirect()->route('bankTransactionList')->with('error', 'Failed to delete transaction.');
        }
        return redirect()->route('bankTransactionList')->with('success', 'Bank transaction deleted.');
    }

    // Bulk delete bank transactions and adjust balances
    public function bulkDeleteBankTransactions(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer'
        ]);

        $typeCol = $this->detectBankTransactionTypeColumn();
        $amtCol = $this->detectBankTransactionAmountColumn();

        $bizId = $request->session()->get('business_id');

        \DB::beginTransaction();
        try {
            $ids = $data['ids'];

            $txns = \DB::table('bank_transactions')
                ->whereIn('id', $ids)
                ->where('business_id', $bizId)
                ->whereNull('client_transaction_id')   // linked rows belong to their client transaction
                ->whereNull('expense_id')
                ->lockForUpdate()
                ->get();

            if ($txns->isEmpty()) {
                \DB::rollBack();
                return redirect()->route('bankTransactionList')->with('error', 'No bank transactions found to delete.');
            }

            $deltasByAccount = [];
            foreach ($txns as $txn) {
                $accountId = (int)$txn->bank_account_id;
                $type = strtolower((string)$txn->{$typeCol});
                $amount = (float)$txn->{$amtCol};
                $reverse = $type === 'credit' ? -$amount : $amount;
                if (!isset($deltasByAccount[$accountId])) {
                    $deltasByAccount[$accountId] = 0.0;
                }
                $deltasByAccount[$accountId] += $reverse;
            }

            foreach ($txns as $t) {
                ActivityLog::record('deleted', 'bank_transactions', $t->id, (array) $t);
            }
            \DB::table('bank_transactions')->whereIn('id', $txns->pluck('id'))->delete();

            foreach (array_keys($deltasByAccount) as $accountId) {
                LedgerService::recalcBank((int) $accountId);
            }

            \DB::commit();
            return redirect()->route('bankTransactionList')->with('success', 'Selected bank transactions deleted.');
        } catch (\Throwable $e) {
            \DB::rollBack();
            return redirect()->route('bankTransactionList')->with('error', 'Failed to delete selected bank transactions.');
        }
    }

    // List bank transactions with filters (same as the client list)
    public function bankTransactionList()
    {
        $req = request();
        [$typeCol, $amtCol] = LedgerService::bankColumns();
        $dateCol = $this->detectBankTransactionDateColumn();
        $range = $req->query('range', 'month');
        $from = $to = null;
        if ($range === 'today') { $from = $to = now()->toDateString(); }
        elseif ($range === 'week') { $from = now()->subDays(6)->toDateString(); $to = now()->toDateString(); }
        elseif ($range === 'month') { $from = now()->startOfMonth()->toDateString(); $to = now()->toDateString(); }
        elseif ($range === 'custom') { $from = $req->date('from')?->toDateString(); $to = $req->date('to')?->toDateString(); }
        $accountId = (int) $req->query('account');
        $type = in_array($req->query('type'), ['Credit', 'Debit'], true) ? $req->query('type') : null;

        $query = DB::table('bank_transactions')
            ->leftJoin('bank_accounts', 'bank_transactions.bank_account_id', '=', 'bank_accounts.id')
            ->leftJoin('bank_manages', 'bank_manages.id', '=', 'bank_accounts.bank_manage_id')
            ->where('bank_transactions.business_id', $req->session()->get('business_id'))
            ->when($from, fn ($q) => $q->where("bank_transactions.$dateCol", '>=', $from))
            ->when($to, fn ($q) => $q->where("bank_transactions.$dateCol", '<=', $to))
            ->when($accountId, fn ($q) => $q->where('bank_transactions.bank_account_id', $accountId))
            ->when($type, fn ($q) => $q->whereRaw("LOWER(bank_transactions.$typeCol) = ?", [strtolower($type)]));

        $totals = (clone $query)->selectRaw("COALESCE(SUM(CASE WHEN LOWER(bank_transactions.$typeCol) = 'credit' THEN bank_transactions.$amtCol ELSE 0 END),0) as credit, COALESCE(SUM(CASE WHEN LOWER(bank_transactions.$typeCol) = 'credit' THEN 0 ELSE bank_transactions.$amtCol END),0) as debit, COUNT(*) as n")->first();

        $txns = $query->select('bank_transactions.id', 'bank_transactions.bank_account_id', 'bank_transactions.description',
                "bank_transactions.$typeCol as t", "bank_transactions.$amtCol as a", "bank_transactions.$dateCol as d",
                'bank_accounts.account_name', 'bank_accounts.account_number', 'bank_manages.bank_name', 'bank_transactions.client_transaction_id', 'bank_transactions.expense_id')
            ->orderByDesc("bank_transactions.$dateCol")->orderByDesc('bank_transactions.id')
            ->paginate(50)->withQueryString();
        $accounts = DB::table('bank_accounts')->where('business_id', $req->session()->get('business_id'))->orderBy('account_name')->get(['id', 'account_name']);

        return view('transaction.bankTransactionList', [
            'txns' => $txns, 'accounts' => $accounts,
            'filters' => compact('range', 'from', 'to', 'accountId', 'type'),
            'credit' => (float) $totals->credit, 'debit' => (float) $totals->debit, 'count' => (int) $totals->n,
        ]);
    }
}

