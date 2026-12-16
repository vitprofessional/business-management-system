<?php
namespace App\Http\Controllers;

use App\Models\TransactionDetail;
use App\Services\ActivityLog;
use App\Services\CapitalService;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MobileBankingController extends Controller
{
    protected function bizId()
    {
        return request()->session()->get('business_id');
    }

    // exists-rule limited to the active business
    protected function bizExists(string $table)
    {
        return Rule::exists($table, 'id')->where('business_id', $this->bizId());
    }

    // ids of this business's mobile accounts
    protected function bizAccountIds()
    {
        return DB::table('mobile_accounts')->where('business_id', $this->bizId())->pluck('id');
    }

    /** ?date=YYYY-MM-DD from the request, or today. */
    protected function pickDate(Request $request): string
    {
        $d = $request->query('date');
        if (is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d)) {
            return $d;
        }
        return now()->toDateString();
    }

    protected function providerName($providerId): ?string
    {
        if (empty($providerId)) {
            return null;
        }
        return DB::table('mobile_providers')->where('id', $providerId)->where('business_id', $this->bizId())->value('name');
    }

    protected function numberTaken(string $number, ?string $provider, $exceptId = null): bool
    {
        return DB::table('mobile_accounts')
            ->where('business_id', $this->bizId())
            ->where('number', $number)
            ->when($provider === null, fn ($q) => $q->whereNull('provider'), fn ($q) => $q->where('provider', $provider))
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->exists();
    }

    /** Mobile banking: one row per number with its balance for the chosen day. */
    public function index(Request $request)
    {
        $bizId = $this->bizId();
        $date = $this->pickDate($request);

        $accounts = DB::table('mobile_accounts as a')
            ->leftJoin('mobile_entries as e', function ($j) use ($date) {
                $j->on('e.mobile_account_id', '=', 'a.id')->where('e.date', '=', $date);
            })
            ->where('a.business_id', $bizId)
            ->select('a.id', 'a.provider', 'a.number', 'e.id as entry_id', 'e.balance as day_balance')
            ->selectRaw('(select pe.balance from mobile_entries pe where pe.mobile_account_id = a.id and pe.date < ? order by pe.date desc, pe.id desc limit 1) as prev_balance', [$date])
            ->selectRaw('(select max(pe.date) from mobile_entries pe where pe.mobile_account_id = a.id and pe.date < ?) as prev_date', [$date])
            ->selectRaw('(select count(*) from mobile_entries pe where pe.mobile_account_id = a.id) as entry_count')
            ->orderBy('a.provider')
            ->orderBy('a.number')
            ->get();

        $providers = DB::table('mobile_providers')->where('business_id', $bizId)->orderBy('name')->get();

        $stats = [
            'total' => CapitalService::mobileTotalAsOf((int) $bizId, $date),
            'previous' => CapitalService::mobileTotalAsOf((int) $bizId, $date, true),
            'entered' => $accounts->whereNotNull('entry_id')->count(),
            'count' => $accounts->count(),
        ];
        $stats['change'] = $stats['total'] - $stats['previous'];

        // Totals of the last days that have entries, to jump back quickly.
        $history = DB::table('mobile_entries')
            ->join('mobile_accounts', 'mobile_entries.mobile_account_id', '=', 'mobile_accounts.id')
            ->where('mobile_accounts.business_id', $bizId)
            ->groupBy('mobile_entries.date')
            ->orderByDesc('mobile_entries.date')
            ->limit(10)
            ->selectRaw('mobile_entries.date as d, SUM(mobile_entries.balance) as total, COUNT(*) as n')
            ->get();

        $editAccount = null;
        if ($request->filled('edit_account')) {
            $editAccount = $accounts->firstWhere('id', (int) $request->query('edit_account'));
        }

        return view('mobile.index', compact('accounts', 'providers', 'date', 'stats', 'history', 'editAccount'));
    }

    /**
     * Save balances for a day. Accepts balances[account_id] => amount (the page's table)
     * or a single account_id + balance. An existing entry for that number and day is updated.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'balances' => 'nullable|array',
            'balances.*' => 'nullable|numeric',
            'account_id' => ['nullable', 'integer', $this->bizExists('mobile_accounts')],
            'balance' => 'nullable|numeric',
        ], [
            'balances.*.numeric' => 'Balances must be numbers.',
        ]);

        $date = date('Y-m-d', strtotime($validated['date']));
        $map = [];
        foreach ((array) ($validated['balances'] ?? []) as $id => $value) {
            if ($value !== null && $value !== '') {
                $map[(int) $id] = (float) $value;
            }
        }
        if (!empty($validated['account_id']) && isset($validated['balance']) && $validated['balance'] !== '') {
            $map[(int) $validated['account_id']] = (float) $validated['balance'];
        }

        $allowed = $this->bizAccountIds()->map(fn ($v) => (int) $v)->all();
        $map = array_intersect_key($map, array_flip($allowed));
        if (empty($map)) {
            return back()->withErrors(['balances' => 'Enter at least one balance.'])->withInput();
        }

        $added = 0;
        $updated = 0;
        DB::transaction(function () use ($map, $date, &$added, &$updated) {
            foreach ($map as $accountId => $balance) {
                $existing = DB::table('mobile_entries')->where('mobile_account_id', $accountId)->where('date', $date)->first();
                if ($existing) {
                    if ((float) $existing->balance !== $balance) {
                        DB::table('mobile_entries')->where('id', $existing->id)->update(['balance' => $balance, 'updated_at' => now()]);
                        $updated++;
                    }
                } else {
                    DB::table('mobile_entries')->insert([
                        'mobile_account_id' => $accountId,
                        'date' => $date,
                        'balance' => $balance,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $added++;
                }
            }
        });

        $parts = [];
        if ($added) { $parts[] = $added.' saved'; }
        if ($updated) { $parts[] = $updated.' updated'; }
        $msg = $parts ? 'Balances for '.\Carbon\Carbon::parse($date)->format('d M Y').': '.implode(', ', $parts).'.' : 'No changes to save.';

        return redirect()->route('mobile.index', ['date' => $date])->with('success', $msg);
    }

    public function addAccount(Request $request)
    {
        $validated = $request->validate([
            'provider_id' => ['nullable', 'integer', $this->bizExists('mobile_providers')],
            'number' => 'required|string|max:30',
        ]);
        $number = trim($validated['number']);
        $providerName = $this->providerName($validated['provider_id'] ?? null);
        if ($this->numberTaken($number, $providerName)) {
            return back()->withErrors(['number' => 'This number already exists for the selected provider.'])->withInput();
        }
        try {
            DB::table('mobile_accounts')->insert([
                'business_id' => $this->bizId(),
                'number' => $number,
                'provider' => $providerName,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->withErrors(['number' => 'This number already exists.'])->withInput();
        }
        return redirect()->route('mobile.index')->with('success', 'Number '.$number.' added.');
    }

    public function updateAccount(Request $request)
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', $this->bizExists('mobile_accounts')],
            'provider_id' => ['nullable', 'integer', $this->bizExists('mobile_providers')],
            'number' => 'required|string|max:30',
        ]);
        $number = trim($validated['number']);
        $providerName = $this->providerName($validated['provider_id'] ?? null);
        if ($this->numberTaken($number, $providerName, $validated['id'])) {
            return back()->withErrors(['number' => 'This number already exists for the selected provider.'])->withInput();
        }
        try {
            DB::table('mobile_accounts')->where('id', $validated['id'])->where('business_id', $this->bizId())->update([
                'provider' => $providerName,
                'number' => $number,
                'updated_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->withErrors(['number' => 'This number already exists.'])->withInput();
        }
        return redirect()->route('mobile.index')->with('success', 'Number updated.');
    }

    public function deleteAccount($id)
    {
        $exists = DB::table('mobile_accounts')->where('id', $id)->where('business_id', $this->bizId())->exists();
        if (!$exists) {
            abort(404);
        }
        DB::transaction(function () use ($id) {
            DB::table('mobile_entries')->where('mobile_account_id', $id)->delete();
            DB::table('mobile_accounts')->where('id', $id)->delete();
        });
        return redirect()->route('mobile.index')->with('success', 'Number and its balance history deleted.');
    }

    public function deleteEntry($id)
    {
        DB::table('mobile_entries')->where('id', $id)->whereIn('mobile_account_id', $this->bizAccountIds())->delete();
        return back()->with('success', 'Balance entry deleted.');
    }

    public function updateEntry(Request $request)
    {
        $validated = $request->validate([
            'id' => 'required|integer|exists:mobile_entries,id',
            'balance' => 'required|numeric',
        ]);
        DB::table('mobile_entries')->where('id', $validated['id'])->whereIn('mobile_account_id', $this->bizAccountIds())->update([
            'balance' => $validated['balance'],
            'updated_at' => now(),
        ]);
        return back()->with('success', 'Balance entry updated.');
    }

    /** Cash in hand for a day: debit/credit records plus the mobile total for that day. */
    public function cashCalculator(Request $request)
    {
        $bizId = (int) $this->bizId();
        $date = $this->pickDate($request);
        $today = now()->toDateString();

        $accountCount = DB::table('mobile_accounts')->where('business_id', $bizId)->count();
        $enteredCount = DB::table('mobile_entries')
            ->join('mobile_accounts', 'mobile_entries.mobile_account_id', '=', 'mobile_accounts.id')
            ->where('mobile_accounts.business_id', $bizId)
            ->where('mobile_entries.date', $date)
            ->count();
        $mobileTotal = CapitalService::mobileTotalAsOf($bizId, $date);
        $mobilePrevious = CapitalService::mobileTotalAsOf($bizId, $date, true);

        $cashRecords = DB::table('daily_cash_records')
            ->leftJoin('transaction_details', 'daily_cash_records.transaction_detail_id', '=', 'transaction_details.id')
            ->where('daily_cash_records.business_id', $bizId)
            ->where('daily_cash_records.date', $date)
            ->select('daily_cash_records.*', 'transaction_details.name as detail_name')
            ->orderBy('daily_cash_records.created_at')
            ->orderBy('daily_cash_records.id')
            ->get();

        $totalDebit = (float) $cashRecords->where('type', 'debit')->sum('amount');
        $totalCredit = (float) $cashRecords->where('type', 'credit')->sum('amount');

        $transactionDetails = TransactionDetail::activeForBusiness($bizId);
        $detailUse = DB::table('daily_cash_records')
            ->where('business_id', $bizId)
            ->whereNotNull('transaction_detail_id')
            ->groupBy('transaction_detail_id')
            ->selectRaw('transaction_detail_id, COUNT(*) as n')
            ->pluck('n', 'transaction_detail_id');

        $editRecord = $request->filled('edit') ? $cashRecords->firstWhere('id', (int) $request->query('edit')) : null;

        return view('mobile.cashCalculator', compact(
            'date', 'today', 'accountCount', 'enteredCount', 'mobileTotal', 'mobilePrevious',
            'cashRecords', 'totalDebit', 'totalCredit', 'transactionDetails', 'detailUse', 'editRecord'
        ));
    }

    /** Use the chosen description, or find/create one from the typed name. */
    protected function resolveDetailId(array $validated): ?int
    {
        $detailId = $validated['transaction_detail_id'] ?? null;
        $name = trim((string) ($validated['new_detail'] ?? ''));
        if (empty($detailId) && $name !== '') {
            $existing = TransactionDetail::where('business_id', $this->bizId())->where('name', $name)->first();
            if ($existing) {
                if (!$existing->is_active) {
                    $existing->update(['is_active' => true]);
                }
                return $existing->id;
            }
            return TransactionDetail::create([
                'business_id' => $this->bizId(),
                'name' => $name,
                'type' => null, // usable for both debit and credit
                'is_active' => true,
            ])->id;
        }
        return $detailId ? (int) $detailId : null;
    }

    protected function cashRules(): array
    {
        return [
            'type' => 'required|in:debit,credit',
            'amount' => 'required|numeric|min:0.01',
            'transaction_detail_id' => ['nullable', 'integer', $this->bizExists('transaction_details')],
            'new_detail' => 'nullable|string|max:255',
            'reference_no' => 'nullable|string|max:100',
        ];
    }

    public function addCashRecord(Request $request)
    {
        $validated = $request->validate(['date' => 'required|date'] + $this->cashRules());
        $date = date('Y-m-d', strtotime($validated['date']));

        $id = DB::table('daily_cash_records')->insertGetId([
            'business_id' => $this->bizId(),
            'date' => $date,
            'type' => $validated['type'],
            'amount' => $validated['amount'],
            'transaction_detail_id' => $this->resolveDetailId($validated),
            'reference_no' => $validated['reference_no'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        ActivityLog::record('created', 'daily_cash_records', $id, null, ActivityLog::row('daily_cash_records', $id));

        return redirect()->route('mobile.cashCalculator', ['date' => $date])
            ->with('success', ($validated['type'] === 'credit' ? 'Cash in' : 'Cash out').' of ৳ '.Format::money($validated['amount']).' added.');
    }

    public function updateCashRecord(Request $request)
    {
        $validated = $request->validate(['id' => ['required', 'integer', $this->bizExists('daily_cash_records')]] + $this->cashRules());

        $before = ActivityLog::row('daily_cash_records', $validated['id']);
        if (!empty($before['expense_id'])) {
            return redirect()->route('expenses.index', ['edit' => $before['expense_id']])
                ->with('error', 'This cash entry comes from Income & Expense. Change it here instead.');
        }
        if (!empty($before['client_transaction_id'])) {
            return redirect()->route('transactionEdit', ['id' => $before['client_transaction_id']])
                ->with('error', 'This cash entry comes from a client transaction. Change it here instead.');
        }
        DB::table('daily_cash_records')->where('id', $validated['id'])->where('business_id', $this->bizId())->update([
            'type' => $validated['type'],
            'amount' => $validated['amount'],
            'transaction_detail_id' => $this->resolveDetailId($validated),
            'reference_no' => $validated['reference_no'] ?? null,
            'updated_at' => now(),
        ]);
        ActivityLog::record('updated', 'daily_cash_records', $validated['id'], $before, ActivityLog::row('daily_cash_records', $validated['id']));

        $date = $before ? date('Y-m-d', strtotime($before['date'])) : null;
        return redirect()->route('mobile.cashCalculator', $date ? ['date' => $date] : [])->with('success', 'Record updated.');
    }

    public function deleteCashRecord($id)
    {
        $row = DB::table('daily_cash_records')->where('id', $id)->where('business_id', $this->bizId())->first();
        if ($row && (!empty($row->client_transaction_id) || !empty($row->expense_id))) {
            return back()->with('error', 'This cash entry comes from a client transaction or Income & Expense. Delete or change it there instead.');
        }
        if ($row) {
            DB::table('daily_cash_records')->where('id', $id)->delete();
            ActivityLog::record('deleted', 'daily_cash_records', $id, (array) $row);
        }
        return back()->with('success', 'Record deleted.');
    }

    public function createTransactionDetail(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'nullable|in:debit,credit',
        ]);
        $name = trim($validated['name']);

        if (TransactionDetail::where('business_id', $this->bizId())->where('name', $name)->exists()) {
            return response()->json(['success' => false, 'message' => 'This description already exists.'], 422);
        }

        $detail = TransactionDetail::create([
            'business_id' => $this->bizId(),
            'name' => $name,
            'type' => $validated['type'] ?? null,
            'is_active' => true,
        ]);

        return response()->json(['success' => true, 'message' => 'Description added.', 'id' => $detail->id, 'name' => $detail->name]);
    }

    public function updateTransactionDetail(Request $request)
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', $this->bizExists('transaction_details')],
            'name' => 'required|string|max:255',
            'type' => 'nullable|in:debit,credit',
        ]);
        $name = trim($validated['name']);

        $taken = TransactionDetail::where('business_id', $this->bizId())
            ->where('name', $name)
            ->where('id', '!=', $validated['id'])
            ->exists();
        if ($taken) {
            return response()->json(['success' => false, 'message' => 'Another description with this name already exists.'], 422);
        }

        $detail = TransactionDetail::where('id', $validated['id'])->where('business_id', $this->bizId())->first();
        $detail->update(['name' => $name, 'type' => $validated['type'] ?? null]);

        return response()->json(['success' => true, 'message' => 'Description renamed.', 'id' => $detail->id, 'name' => $detail->name]);
    }

    public function deleteTransactionDetail($id)
    {
        $detail = TransactionDetail::where('id', $id)->where('business_id', $this->bizId())->first();
        if (!$detail) {
            return response()->json(['success' => false, 'message' => 'Description not found.'], 404);
        }
        if (DB::table('daily_cash_records')->where('transaction_detail_id', $id)->exists()) {
            return response()->json(['success' => false, 'message' => 'This description is used by cash records, so it can\'t be deleted.'], 422);
        }
        $detail->delete();

        return response()->json(['success' => true, 'message' => 'Description deleted.']);
    }

    public function bulkDeleteAccounts(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $ids = DB::table('mobile_accounts')->whereIn('id', $data['ids'])->where('business_id', $this->bizId())->pluck('id');
        DB::transaction(function () use ($ids) {
            DB::table('mobile_entries')->whereIn('mobile_account_id', $ids)->delete();
            DB::table('mobile_accounts')->whereIn('id', $ids)->delete();
        });
        return redirect()->route('mobile.index')->with('success', $ids->count().' '.Str::plural('number', $ids->count()).' deleted.');
    }

    public function bulkDeleteEntries(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);
        DB::table('mobile_entries')->whereIn('id', $data['ids'])->whereIn('mobile_account_id', $this->bizAccountIds())->delete();
        return back()->with('success', 'Selected entries deleted.');
    }
}
