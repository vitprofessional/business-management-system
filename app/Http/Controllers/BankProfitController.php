<?php

namespace App\Http\Controllers;

use App\Services\ActivityLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Daily bank-channel profit: one amount per day, typed in by hand. */
class BankProfitController extends Controller
{
    private function bizId(): int
    {
        return (int) session('business_id');
    }

    public function index(Request $request)
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : now()->format('Y-m');
        $from = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfDay();
        $to = $from->copy()->endOfMonth();

        $rows = DB::table('bank_profits')->where('business_id', $this->bizId())
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('date')->get();
        $today = DB::table('bank_profits')->where('business_id', $this->bizId())->where('date', now()->toDateString())->first();
        $editRow = $request->filled('edit') ? DB::table('bank_profits')->where('business_id', $this->bizId())->where('id', (int) $request->query('edit'))->first() : null;

        $stats = [
            'today' => (float) ($today->amount ?? 0),
            'month' => (float) $rows->sum('amount'),
            'days' => $rows->count(),
            'year' => (float) DB::table('bank_profits')->where('business_id', $this->bizId())
                ->whereBetween('date', [now()->startOfYear()->toDateString(), now()->toDateString()])->sum('amount'),
        ];

        return view('bank.profit', compact('rows', 'stats', 'month', 'from', 'editRow', 'today'));
    }

    /** Save the profit for a day; a second entry for the same day replaces the first. */
    public function save(Request $request)
    {
        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'amount' => 'required|numeric|between:-999999999,999999999',
            'note' => 'nullable|string|max:255',
        ], ['date.before_or_equal' => 'The date can\'t be in the future.']);
        $date = Carbon::parse($data['date'])->toDateString();

        $existing = DB::table('bank_profits')->where('business_id', $this->bizId())->where('date', $date)->first();
        if ($existing) {
            DB::table('bank_profits')->where('id', $existing->id)->update(['amount' => $data['amount'], 'note' => $data['note'] ?? null, 'updated_at' => now()]);
            ActivityLog::record('updated', 'bank_profits', $existing->id, (array) $existing, ActivityLog::row('bank_profits', $existing->id));
            $msg = 'Bank profit for '.Carbon::parse($date)->format('d M Y').' updated.';
        } else {
            $id = DB::table('bank_profits')->insertGetId([
                'business_id' => $this->bizId(), 'date' => $date, 'amount' => $data['amount'],
                'note' => $data['note'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            ActivityLog::record('created', 'bank_profits', $id, null, ActivityLog::row('bank_profits', $id));
            $msg = 'Bank profit for '.Carbon::parse($date)->format('d M Y').' saved.';
        }

        return redirect()->route('bankProfit.index', ['month' => substr($date, 0, 7)])->with('success', $msg);
    }

    public function delete($id)
    {
        $row = DB::table('bank_profits')->where('business_id', $this->bizId())->where('id', $id)->first();
        abort_if(!$row, 404);
        DB::table('bank_profits')->where('id', $row->id)->delete();
        ActivityLog::record('deleted', 'bank_profits', $row->id, (array) $row, null);

        return back()->with('success', 'Entry deleted.');
    }
}
