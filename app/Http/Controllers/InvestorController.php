<?php

namespace App\Http\Controllers;

use App\Models\Investor;
use App\Services\ActivityLog;
use App\Services\InvestorService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Investors: profiles, investment ledger, monthly profit and the profit reserve. */
class InvestorController extends Controller
{
    private function bizId(): int
    {
        return (int) session('business_id');
    }

    public function index(Request $request)
    {
        $investors = Investor::orderByDesc('is_active')->orderBy('name')->get()->map(function ($inv) {
            $inv->capital = InvestorService::capitalAsOf($inv->id);
            $inv->month_profit = InvestorService::monthProfit($inv, now()->format('Y-m'))['profit'];
            $inv->reserve_held = InvestorService::reserveHeld($inv->id);
            $pcts = DB::table('investor_investments')->where('investor_id', $inv->id)->pluck('profit_percent')->map(fn ($v) => (float) $v);
            $inv->investment_count = $pcts->count();
            $inv->pct_label = $pcts->isEmpty() ? '—' : ($pcts->min() == $pcts->max()
                ? InvestorService::pct($pcts->min()).'%'
                : InvestorService::pct($pcts->min()).'–'.InvestorService::pct($pcts->max()).'%');
            return $inv;
        });
        $totals = InvestorService::totals($this->bizId());

        $month = now()->format('Y-m');
        $reservedThisMonth = DB::table('investor_entries')->where('business_id', $this->bizId())
            ->where('type', 'reserve')->where('month', $month)->pluck('investor_id')->map(fn ($v) => (int) $v)->all();

        $editInvestor = $request->filled('edit') ? $investors->firstWhere('id', (int) $request->query('edit')) : null;

        return view('investors.index', compact('investors', 'totals', 'reservedThisMonth', 'editInvestor', 'month'));
    }

    private function profileRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:50',
            'profit_percent' => 'required|numeric|min:0|max:100',
            'start_date' => 'required|date',
            'note' => 'nullable|string|max:255',
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->profileRules() + ['amount' => 'nullable|numeric|min:0']);

        $inv = DB::transaction(function () use ($data) {
            $inv = Investor::create([
                'business_id' => $this->bizId(),
                'name' => trim($data['name']),
                'phone' => $data['phone'] ?? null,
                'profit_percent' => $data['profit_percent'],
                'start_date' => $data['start_date'],
                'note' => $data['note'] ?? null,
                'is_active' => true,
            ]);
            ActivityLog::record('created', 'investors', $inv->id, null, ActivityLog::row('investors', $inv->id));
            if (!empty($data['amount']) && (float) $data['amount'] > 0) {
                $this->createInvestment($inv, (float) $data['amount'], $data['start_date'], (float) $data['profit_percent'], 'First investment');
            }
            return $inv;
        });

        return redirect()->route('investors.show', $inv->id)->with('success', 'Investor added.');
    }

    public function update(Request $request, $id)
    {
        $inv = Investor::findOrFail($id);
        $data = $request->validate($this->profileRules());
        $before = ActivityLog::row('investors', $inv->id);
        $inv->update([
            'name' => trim($data['name']),
            'phone' => $data['phone'] ?? null,
            'profit_percent' => $data['profit_percent'],
            'start_date' => $data['start_date'],
            'note' => $data['note'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);
        ActivityLog::record('updated', 'investors', $inv->id, $before, ActivityLog::row('investors', $inv->id));

        return redirect()->route('investors.show', $inv->id)->with('success', 'Investor saved.');
    }

    /** Only an investor with no money records can be deleted; otherwise mark them inactive. */
    public function destroy($id)
    {
        $inv = Investor::findOrFail($id);
        if (DB::table('investor_entries')->where('investor_id', $inv->id)->exists()) {
            return back()->with('error', 'This investor has money records, so they can\'t be deleted. Edit them and untick "Active" instead.');
        }
        $before = ActivityLog::row('investors', $inv->id);
        $inv->delete();
        ActivityLog::record('deleted', 'investors', $id, $before, null);

        return redirect()->route('investors.index')->with('success', 'Investor deleted.');
    }

    public function show(Request $request, $id)
    {
        $inv = Investor::findOrFail($id);
        $capital = InvestorService::capitalAsOf($inv->id);
        $reserveHeld = InvestorService::reserveHeld($inv->id);
        $totalPaid = InvestorService::totalPaid($inv->id);
        $months = InvestorService::months($inv);
        $investments = InvestorService::investments($inv);
        $entries = DB::table('investor_entries')->where('investor_id', $inv->id)
            ->orderByDesc('date')->orderByDesc('id')->get();
        $editing = $request->boolean('edit');

        return view('investors.show', compact('inv', 'capital', 'reserveHeld', 'totalPaid', 'months', 'entries', 'editing', 'investments'));
    }

    /** A new, separate investment with its own date and yearly %. */
    public function addInvestment(Request $request, $id)
    {
        $inv = Investor::findOrFail($id);
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'profit_percent' => 'required|numeric|min:0|max:100',
            'note' => 'nullable|string|max:255',
        ]);
        DB::transaction(fn () => $this->createInvestment($inv, (float) $data['amount'], Carbon::parse($data['date'])->toDateString(), (float) $data['profit_percent'], $data['note'] ?? null));

        return redirect()->route('investors.show', $inv->id)->with('success', 'New investment of ৳ '.number_format((float) $data['amount'], 2).' added.');
    }

    /** Change an investment's yearly % or note. Months already moved to the reserve keep their amount. */
    public function updateInvestment(Request $request, $investmentId)
    {
        $row = DB::table('investor_investments')->where('id', $investmentId)->where('business_id', $this->bizId())->first();
        abort_if(!$row, 404);
        $data = $request->validate([
            'profit_percent' => 'required|numeric|min:0|max:100',
            'note' => 'nullable|string|max:255',
        ]);
        DB::table('investor_investments')->where('id', $row->id)->update([
            'profit_percent' => $data['profit_percent'], 'note' => $data['note'] ?? null, 'updated_at' => now(),
        ]);
        ActivityLog::record('updated', 'investor_investments', $row->id, (array) $row, ActivityLog::row('investor_investments', $row->id));

        return redirect()->route('investors.show', $row->investor_id)->with('success', 'Investment saved.');
    }

    /** An investment whose profit was never moved to the reserve can be deleted (with its records). */
    public function deleteInvestment($investmentId)
    {
        $row = DB::table('investor_investments')->where('id', $investmentId)->where('business_id', $this->bizId())->first();
        abort_if(!$row, 404);
        if (DB::table('investor_entries')->where('investment_id', $row->id)->where('type', 'reserve')->exists()) {
            return back()->with('error', 'Profit from this investment is already in the reserve. Return the capital instead, or delete those reserve records first.');
        }
        DB::transaction(function () use ($row) {
            foreach (DB::table('investor_entries')->where('investment_id', $row->id)->get() as $e) {
                ActivityLog::record('deleted', 'investor_entries', $e->id, (array) $e, null);
            }
            DB::table('investor_entries')->where('investment_id', $row->id)->delete();
            DB::table('investor_investments')->where('id', $row->id)->delete();
            ActivityLog::record('deleted', 'investor_investments', $row->id, (array) $row, null);
        });

        return redirect()->route('investors.show', $row->investor_id)->with('success', 'Investment deleted.');
    }

    /** Capital returned from one investment, or profit paid out of the reserve. */
    public function addEntry(Request $request, $id)
    {
        $inv = Investor::findOrFail($id);
        $data = $request->validate([
            'type' => ['required', Rule::in(['withdraw', 'payout'])],
            'investment_id' => ['required_if:type,withdraw', 'nullable', 'integer',
                Rule::exists('investor_investments', 'id')->where('investor_id', $inv->id)],
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'description' => 'nullable|string|max:255',
        ], ['investment_id.required_if' => 'Choose which investment the capital is returned from.']);
        $amount = (float) $data['amount'];
        $date = Carbon::parse($data['date'])->toDateString();
        $investmentId = $data['type'] === 'withdraw' ? (int) $data['investment_id'] : null;

        if ($investmentId && $amount > InvestorService::investmentCapitalAsOf($investmentId, $date) + 0.001) {
            return back()->withErrors(['amount' => 'You can\'t return more than this investment held on that date (৳ '.number_format(InvestorService::investmentCapitalAsOf($investmentId, $date), 2).').'])->withInput();
        }
        if ($data['type'] === 'payout' && $amount > InvestorService::reserveHeld($inv->id) + 0.001) {
            return back()->withErrors(['amount' => 'This is more than the profit kept in the reserve for this investor (৳ '.number_format(InvestorService::reserveHeld($inv->id), 2).').'])->withInput();
        }

        $this->insertEntry($inv, $data['type'], $amount, $date, $data['description'] ?? null, $investmentId);

        return redirect()->route('investors.show', $inv->id)->with('success', InvestorService::TYPES[$data['type']].' saved.');
    }

    public function deleteEntry($entryId)
    {
        $entry = DB::table('investor_entries')->where('id', $entryId)->where('business_id', $this->bizId())->first();
        abort_if(!$entry, 404);

        if ($entry->type === 'invest' && $entry->investment_id) {
            return back()->with('error', 'This is the money of an investment. Delete the investment itself from the Investments list.');
        }
        // Deleting money in/out would change profit already set aside; keep the books consistent.
        if (in_array($entry->type, ['invest', 'withdraw'], true)) {
            $laterReserve = DB::table('investor_entries')
                ->where($entry->investment_id ? 'investment_id' : 'investor_id', $entry->investment_id ?: $entry->investor_id)
                ->where('type', 'reserve')->where('date', '>=', $entry->date)->exists();
            if ($laterReserve) {
                return back()->with('error', 'Profit was already set aside after this entry. Delete that month\'s "Profit to reserve" first.');
            }
        }
        if ($entry->type === 'reserve') {
            $held = InvestorService::reserveHeld((int) $entry->investor_id);
            if ($held - (float) $entry->amount < -0.001) {
                return back()->with('error', 'Part of this profit was already paid out. Delete the payout first.');
            }
        }

        $before = (array) $entry;
        DB::table('investor_entries')->where('id', $entry->id)->delete();
        ActivityLog::record('deleted', 'investor_entries', $entry->id, $before, null);

        return redirect()->route('investors.show', $entry->investor_id)->with('success', 'Entry deleted.');
    }

    /** Move one month's profit for one investor to the reserve. */
    public function reserve(Request $request, $id)
    {
        $inv = Investor::findOrFail($id);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $amount = InvestorService::reserveMonth($inv, $data['month']);
        $label = Carbon::createFromFormat('Y-m-d', $data['month'].'-01')->format('F Y');

        return back()->with($amount === null ? 'error' : 'success', $amount === null
            ? "Nothing to set aside for {$label} (already done, or no profit)."
            : "৳ ".number_format($amount, 2)." profit for {$label} moved to the reserve.");
    }

    /** Move a month's profit for every active investor to the reserve. */
    public function reserveAll(Request $request)
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $total = 0.0;
        $n = 0;
        DB::transaction(function () use ($data, &$total, &$n) {
            foreach (Investor::where('is_active', true)->get() as $inv) {
                $amount = InvestorService::reserveMonth($inv, $data['month']);
                if ($amount !== null) {
                    $total += $amount;
                    $n++;
                }
            }
        });
        $label = Carbon::createFromFormat('Y-m-d', $data['month'].'-01')->format('F Y');

        return back()->with($n ? 'success' : 'error', $n
            ? "৳ ".number_format($total, 2)." profit for {$label} moved to the reserve for {$n} investor(s)."
            : "Nothing to set aside for {$label}: every investor is already done.");
    }

    private function createInvestment(Investor $inv, float $amount, string $date, float $percent, ?string $note): int
    {
        $iid = DB::table('investor_investments')->insertGetId([
            'business_id' => $inv->business_id,
            'investor_id' => $inv->id,
            'start_date' => $date,
            'profit_percent' => $percent,
            'note' => $note,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        ActivityLog::record('created', 'investor_investments', $iid, null, ActivityLog::row('investor_investments', $iid));
        $this->insertEntry($inv, 'invest', $amount, $date, $note ?: 'Investment', $iid);

        return $iid;
    }

    private function insertEntry(Investor $inv, string $type, float $amount, string $date, ?string $description, ?int $investmentId = null): void
    {
        $id = DB::table('investor_entries')->insertGetId([
            'business_id' => $inv->business_id,
            'investor_id' => $inv->id,
            'investment_id' => $investmentId,
            'date' => $date,
            'type' => $type,
            'amount' => $amount,
            'description' => $description,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        ActivityLog::record('created', 'investor_entries', $id, null, ActivityLog::row('investor_entries', $id));
    }
}
