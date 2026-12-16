<?php

namespace App\Http\Controllers;

use App\Services\ActivityLog;
use App\Services\ChannelService;
use App\Services\LedgerService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Daily income and expenses by category, paid from / received into cash or a bank account. */
class ExpenseController extends Controller
{
    public const TYPES = ['expense' => 'Expense', 'income' => 'Income'];

    private function bizId(): int
    {
        return (int) session('business_id');
    }

    public function index(Request $request)
    {
        $biz = $this->bizId();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : now()->format('Y-m');
        $from = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfDay();
        $to = $from->copy()->endOfMonth();
        $type = array_key_exists((string) $request->query('type'), self::TYPES) ? $request->query('type') : null;
        $categoryId = (int) $request->query('category');

        $base = DB::table('expenses')->where('expenses.business_id', $biz)
            ->whereBetween('expenses.date', [$from->toDateString(), $to->toDateString()]);

        $rows = (clone $base)
            ->leftJoin('expense_categories as c', 'c.id', '=', 'expenses.category_id')
            ->leftJoin('bank_accounts as ba', 'ba.id', '=', 'expenses.bank_account_id')
            ->leftJoin('bank_manages as bm', 'bm.id', '=', 'ba.bank_manage_id')
            ->leftJoin('mobile_accounts as ma', 'ma.id', '=', 'expenses.mobile_account_id')
            ->when($type, fn ($q) => $q->where('expenses.type', $type))
            ->when($categoryId, fn ($q) => $q->where('expenses.category_id', $categoryId))
            ->select('expenses.*', 'c.name as category_name', 'ba.account_name', 'bm.bank_name', 'ma.provider', 'ma.number')
            ->orderByDesc('expenses.date')->orderByDesc('expenses.id')->get();

        $byCategory = (clone $base)
            ->leftJoin('expense_categories as c', 'c.id', '=', 'expenses.category_id')
            ->groupBy('expenses.type', 'c.name')
            ->selectRaw('expenses.type, c.name as category_name, SUM(expenses.amount) as total, COUNT(*) as n')
            ->orderByDesc('total')->get();

        $sum = fn ($q, $t) => (float) (clone $q)->where('expenses.type', $t)->sum('expenses.amount');
        $todayQ = DB::table('expenses')->where('business_id', $biz)->where('date', now()->toDateString());
        $stats = [
            'income' => $sum($base, 'income'),
            'expense' => $sum($base, 'expense'),
            'todayIncome' => $sum($todayQ, 'income'),
            'todayExpense' => $sum($todayQ, 'expense'),
        ];

        $categories = DB::table('expense_categories')->where('business_id', $biz)->orderBy('type')->orderBy('name')->get();
        $channels = ChannelService::options($biz);
        $editRow = $request->filled('edit') ? DB::table('expenses')->where('business_id', $biz)->where('id', (int) $request->query('edit'))->first() : null;

        return view('expenses.index', compact('rows', 'byCategory', 'stats', 'categories', 'channels', 'editRow', 'month', 'from', 'type', 'categoryId'));
    }

    public function save(Request $request)
    {
        $biz = $this->bizId();
        $data = $request->validate([
            'id' => ['nullable', 'integer', Rule::exists('expenses', 'id')->where('business_id', $biz)],
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'category_id' => ['nullable', 'integer', Rule::exists('expense_categories', 'id')->where('business_id', $biz)],
            'new_category' => 'nullable|string|max:100',
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'channel' => ['nullable', 'string', 'regex:/^(cash|bank:\d+|mobile:\d+)$/'],
            'description' => 'nullable|string|max:255',
        ], ['channel.regex' => 'Choose a valid account.']);

        [$channel, $bankId, $mobileId] = ChannelService::parse($data['channel'] ?? null);
        if ($bankId && !DB::table('bank_accounts')->where('id', $bankId)->where('business_id', $biz)->exists()) {
            return back()->withErrors(['channel' => 'Choose a valid bank account.'])->withInput();
        }
        if ($mobileId && !DB::table('mobile_accounts')->where('id', $mobileId)->where('business_id', $biz)->exists()) {
            return back()->withErrors(['channel' => 'Choose a valid mobile number.'])->withInput();
        }

        $categoryId = $this->resolveCategory($data);
        if ($categoryId && DB::table('expense_categories')->where('id', $categoryId)->value('type') !== $data['type']) {
            return back()->withErrors(['category_id' => 'This category belongs to the other type.'])->withInput();
        }

        $date = Carbon::parse($data['date'])->toDateString();
        $values = [
            'business_id' => $biz, 'date' => $date, 'type' => $data['type'], 'category_id' => $categoryId,
            'amount' => $data['amount'], 'channel' => $channel, 'bank_account_id' => $bankId,
            'mobile_account_id' => $mobileId, 'description' => $data['description'] ?? null, 'updated_at' => now(),
        ];

        DB::transaction(function () use ($data, $values, $categoryId, $channel, $bankId, $date, $biz, &$id) {
            if (!empty($data['id'])) {
                $id = (int) $data['id'];
                $before = ActivityLog::row('expenses', $id);
                DB::table('expenses')->where('id', $id)->update($values);
                ActivityLog::record('updated', 'expenses', $id, $before, ActivityLog::row('expenses', $id));
            } else {
                $id = DB::table('expenses')->insertGetId($values + ['created_at' => now()]);
                ActivityLog::record('created', 'expenses', $id, null, ActivityLog::row('expenses', $id));
            }
            $cat = $categoryId ? DB::table('expense_categories')->where('id', $categoryId)->value('name') : null;
            $label = self::TYPES[$data['type']].($cat ? ': '.$cat : '').(!empty($data['description']) ? ' · '.$data['description'] : '');
            $touched = ChannelService::linkRow('expense_id', $id, $channel, $bankId,
                $data['type'] === 'income' ? 'credit' : 'debit', (float) $data['amount'], $date, $label, $biz);
            foreach ($touched as $b) {
                LedgerService::recalcBank($b);
            }
        });

        $msg = self::TYPES[$data['type']].' of ৳ '.number_format((float) $data['amount'], 2).(!empty($data['id']) ? ' updated.' : ' saved.');

        return redirect()->route('expenses.index', ['month' => substr($date, 0, 7)])->with('success', $msg);
    }

    public function delete($id)
    {
        $row = DB::table('expenses')->where('business_id', $this->bizId())->where('id', $id)->first();
        abort_if(!$row, 404);
        DB::transaction(function () use ($row) {
            foreach (ChannelService::unlinkBy('expense_id', $row->id) as $b) {
                LedgerService::recalcBank($b);
            }
            DB::table('expenses')->where('id', $row->id)->delete();
            ActivityLog::record('deleted', 'expenses', $row->id, (array) $row, null);
        });

        return back()->with('success', 'Entry deleted.');
    }

    /** Rename a category, or delete it when no entry uses it. */
    public function saveCategory(Request $request)
    {
        $biz = $this->bizId();
        $data = $request->validate([
            'id' => ['required', 'integer', Rule::exists('expense_categories', 'id')->where('business_id', $biz)],
            'name' => 'required|string|max:100',
        ]);
        $cat = DB::table('expense_categories')->where('id', $data['id'])->first();
        $clash = DB::table('expense_categories')->where('business_id', $biz)->where('type', $cat->type)
            ->where('name', trim($data['name']))->where('id', '!=', $cat->id)->exists();
        if ($clash) {
            return back()->with('error', 'A category with this name already exists.');
        }
        DB::table('expense_categories')->where('id', $cat->id)->update(['name' => trim($data['name']), 'updated_at' => now()]);

        return back()->with('success', 'Category renamed.');
    }

    public function deleteCategory($id)
    {
        $cat = DB::table('expense_categories')->where('business_id', $this->bizId())->where('id', $id)->first();
        abort_if(!$cat, 404);
        if (DB::table('expenses')->where('category_id', $cat->id)->exists()) {
            return back()->with('error', 'This category is used by entries, so it can\'t be deleted. Rename it instead.');
        }
        DB::table('expense_categories')->where('id', $cat->id)->delete();

        return back()->with('success', 'Category deleted.');
    }

    /** Use the chosen category, or find/create one from the typed name. */
    private function resolveCategory(array $data): ?int
    {
        $name = trim((string) ($data['new_category'] ?? ''));
        if ($name === '') {
            return !empty($data['category_id']) ? (int) $data['category_id'] : null;
        }
        $existing = DB::table('expense_categories')->where('business_id', $this->bizId())
            ->where('type', $data['type'])->where('name', $name)->value('id');

        return $existing ? (int) $existing : DB::table('expense_categories')->insertGetId([
            'business_id' => $this->bizId(), 'type' => $data['type'], 'name' => $name,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
