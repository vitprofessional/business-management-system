<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\bankManage;
use App\Models\bankAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Services\LedgerService;
use App\Services\ActivityLog;

class bankManageController extends Controller
{
    /* ---------- Bank names (bank_manages) ---------- */

    public function bankManageView()
    {
        return view('bank.bankManage', $this->bankListData());
    }

    public function bankManageEdit($id)
    {
        $editBank = bankManage::findOrFail($id);   // 404 for other businesses

        return view('bank.bankManage', $this->bankListData() + compact('editBank'));
    }

    private function bankListData(): array
    {
        $counts = DB::table('bank_accounts')->where('business_id', session('business_id'))
            ->whereNotNull('bank_manage_id')->groupBy('bank_manage_id')
            ->selectRaw('bank_manage_id as bid, COUNT(*) as n');
        $banks = bankManage::query()->leftJoinSub($counts, 'c', 'c.bid', '=', 'bank_manages.id')
            ->select('bank_manages.*', DB::raw('COALESCE(c.n, 0) as account_count'))
            ->orderBy('bank_manages.bank_name')->orderBy('bank_manages.branch_name')->get();

        return compact('banks');
    }

    private function bankRules(): array
    {
        return [
            'bankName' => 'required|string|max:255',
            'branchName' => 'nullable|string|max:255',
            'routingNumber' => 'nullable|string|max:50',
        ];
    }

    public function saveBankManage(Request $request)
    {
        $v = $request->validate($this->bankRules());
        $b = new bankManage();
        $b->bank_name = trim($v['bankName']);
        $b->branch_name = trim($v['branchName'] ?? '');
        $b->routing_number = trim($v['routingNumber'] ?? '');
        $b->business_id = $request->session()->get('business_id');
        $b->save();

        return redirect()->route('bankManageView')->with('success', 'Bank added.');
    }

    public function updateBankManage(Request $request)
    {
        $b = bankManage::findOrFail((int) $request->input('itemId'));
        $v = $request->validate($this->bankRules());
        $b->bank_name = trim($v['bankName']);
        $b->branch_name = trim($v['branchName'] ?? '');
        $b->routing_number = trim($v['routingNumber'] ?? '');
        $b->save();

        return redirect()->route('bankManageView')->with('success', 'Bank updated.');
    }

    /** A bank that accounts use is kept, so those accounts don't lose their bank. */
    public function deleteBankManage($id)
    {
        $b = bankManage::findOrFail($id);
        $used = DB::table('bank_accounts')->where('bank_manage_id', $b->id)->count();
        if ($used > 0) {
            return redirect()->route('bankManageView')->with('error', "This bank has {$used} account(s), so it can't be deleted.");
        }
        $b->delete();

        return redirect()->route('bankManageView')->with('success', 'Bank deleted.');
    }

    /* ---------- Bank accounts ---------- */

    public function bankAccountCreationView()
    {
        return view('bank.bankAccountCreation', $this->accountListData());
    }

    public function bankAccountEdit($id)
    {
        $editAccount = bankAccount::findOrFail($id);   // 404 for other businesses
        $editBalance = (float) (DB::table('bank_balances')->where('bank_account_id', $editAccount->id)->value('balance') ?? $editAccount->opening_balance);

        return view('bank.bankAccountCreation', $this->accountListData() + compact('editAccount', 'editBalance'));
    }

    /** Accounts with bank, balance, transaction count and last date (leftJoin: accounts without a bank still show). */
    private function accountListData(): array
    {
        [$typeCol, $amtCol] = LedgerService::bankColumns();
        $dateCol = \Illuminate\Support\Facades\Schema::hasColumn('bank_transactions', 'transaction_date') ? 'transaction_date' : 'date';
        $stats = DB::table('bank_transactions')->where('business_id', session('business_id'))
            ->groupBy('bank_account_id')
            ->selectRaw("bank_account_id as aid, COUNT(*) as n, MAX($dateCol) as last_date");

        $accounts = bankAccount::query()
            ->leftJoin('bank_manages', 'bank_manages.id', '=', 'bank_accounts.bank_manage_id')
            ->leftJoin('bank_balances', 'bank_balances.bank_account_id', '=', 'bank_accounts.id')
            ->leftJoinSub($stats, 's', 's.aid', '=', 'bank_accounts.id')
            ->select('bank_accounts.*', 'bank_manages.bank_name', 'bank_manages.branch_name',
                DB::raw('COALESCE(bank_balances.balance, bank_accounts.opening_balance, 0) as balance'),
                DB::raw('COALESCE(s.n, 0) as txn_count'), 's.last_date')
            ->orderBy('bank_accounts.account_name')->get();
        $banks = bankManage::orderBy('bank_name')->get();

        return compact('accounts', 'banks');
    }

    // Save new bank account and initial balance into bank_balances
	public function saveBankAccount(Request $request)
	{
		$validated = $request->validate([
			'account_name'    => 'required|string|max:255',
			'accountNumber'   => 'nullable|string|max:255',
			'bankManageId'    => ['nullable', 'integer', Rule::exists('bank_manages', 'id')->where('business_id', $request->session()->get('business_id'))],
			'entryDate'       => 'nullable|date',
			'currentBalance'  => 'nullable|numeric',
		]);

		$accountId = \DB::table('bank_accounts')->insertGetId([
			'account_name'   => $validated['account_name'],
			'account_number' => $validated['accountNumber'] ?? null,
			'bank_manage_id' => $validated['bankManageId'] ?? null,
			'entry_date'     => $validated['entryDate'] ?? null,
			'opening_balance' => (float) ($validated['currentBalance'] ?? 0),
                'business_id'    => $request->session()->get('business_id'),
			'created_at'     => now(),
			'updated_at'     => now(),
		]);

		// opening balance is stored on the account; the saved current balance is rebuilt from it
		ActivityLog::record('created', 'bank_accounts', $accountId, null, ActivityLog::row('bank_accounts', $accountId));
		LedgerService::recalcBank($accountId);

		return redirect()->route('bankAccountCreationView')->with('success', 'Bank account created.');
	}

    // Update bank account and ensure bank_balances row exists/updated
	public function updateBankAccount(Request $request)
	{
		$validated = $request->validate([
			'id'              => ['required', 'integer', Rule::exists('bank_accounts', 'id')->where('business_id', $request->session()->get('business_id'))],
			'account_name'    => 'required|string|max:255',
			'accountNumber'   => 'nullable|string|max:255',
			'bankManageId'    => ['nullable', 'integer', Rule::exists('bank_manages', 'id')->where('business_id', $request->session()->get('business_id'))],
			'entryDate'       => 'nullable|date',
			'currentBalance'  => 'nullable|numeric',
		]);

		$before = ActivityLog::row('bank_accounts', $validated['id']);
		\DB::table('bank_accounts')->where('id', $validated['id'])->where('business_id', $request->session()->get('business_id'))->update([
			'account_name'   => $validated['account_name'],
			'account_number' => $validated['accountNumber'] ?? null,
			'bank_manage_id' => $validated['bankManageId'] ?? null,
			'entry_date'     => $validated['entryDate'] ?? null,
			// the form field edits the OPENING balance
			'opening_balance' => (float) ($validated['currentBalance'] ?? 0),
			'updated_at'     => now(),
		]);

		ActivityLog::record('updated', 'bank_accounts', $validated['id'], $before, ActivityLog::row('bank_accounts', $validated['id']));
		LedgerService::recalcBank((int) $validated['id']);

		return redirect()->route('bankAccountCreationView')->with('success', 'Bank account updated.');
	}

    //bank account delete function
    public function deleteBankAccount($id)
    {
        $data = bankAccount::findOrFail($id);
        if (\DB::table('bank_transactions')->where('bank_account_id', $data->id)->exists()) {
            return redirect()->route('bankAccountCreationView')->with('error', 'This account has transactions. Delete the transactions first, then the account.');
        }
        LedgerService::forget('bank_balances', 'bank_account_id', [$data->id]);
        ActivityLog::record('deleted', 'bank_accounts', $data->id, ActivityLog::row('bank_accounts', $data->id));
        if ($data->delete()) :
            return redirect()->route('bankAccountCreationView')->with('success', 'Bank account deleted.');
        else : 
            return redirect()->route('bankAccountCreationView')->with('error', 'Bank account could not be deleted.');
        endif;
    }

    //bulk delete bank accounts
    public function bulkDeleteBankAccounts(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer'
        ]);
        
        try {
            $ids = bankAccount::whereIn('id', $data['ids'])->pluck('id');
            $used = \DB::table('bank_transactions')->whereIn('bank_account_id', $ids)->distinct()->pluck('bank_account_id')->map(fn ($v) => (int) $v);
            $ids = $ids->reject(fn ($id) => $used->contains((int) $id))->values();
            LedgerService::forget('bank_balances', 'bank_account_id', $ids->all());
            foreach ($ids as $aid) {
                ActivityLog::record('deleted', 'bank_accounts', $aid, ActivityLog::row('bank_accounts', $aid));
            }
            bankAccount::whereIn('id', $ids)->delete();
            if ($used->isNotEmpty()) {
                return redirect()->route('bankAccountCreationView')->with('success', $ids->count().' account(s) deleted. '.$used->count().' kept because they have transactions.');
            }
            return redirect()->route('bankAccountCreationView')->with('success','Selected bank accounts deleted.');
        } catch (\Throwable $e) {
            return redirect()->route('bankAccountCreationView')->with('error','Failed to delete selected bank accounts.');
        }
    }

    //bulk delete bank names (banks with accounts are kept)
    public function bulkDeleteBankManages(Request $request)
    {
        $data = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer']);
        $ids = bankManage::whereIn('id', $data['ids'])->pluck('id');
        $used = DB::table('bank_accounts')->whereIn('bank_manage_id', $ids)->distinct()->pluck('bank_manage_id')->map(fn ($v) => (int) $v);
        $deletable = $ids->reject(fn ($id) => $used->contains((int) $id));
        bankManage::whereIn('id', $deletable)->delete();

        $msg = $deletable->count().' bank(s) deleted.';
        if ($used->isNotEmpty()) {
            $msg .= ' '.$used->count().' kept because accounts use them.';
        }
        return redirect()->route('bankManageView')->with('success', $msg);
    }
}
