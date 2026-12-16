<?php

namespace App\Http\Controllers;

use App\Models\source;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Transaction sources (labels such as "Shop", "bKash agent"). */
class frontController extends Controller
{
    public function sourceView()
    {
        return view('source', $this->listData());
    }

    public function sourceEdit($id)
    {
        $editSource = source::findOrFail($id);   // 404 for other businesses

        return view('source', $this->listData() + compact('editSource'));
    }

    private function listData(): array
    {
        $usage = DB::table('transactions')->where('business_id', session('business_id'))
            ->whereNotNull('transaction_source')->groupBy('transaction_source')
            ->selectRaw('transaction_source as sid, COUNT(*) as n, COALESCE(SUM(amount),0) as total');

        $sources = source::query()
            ->leftJoinSub($usage, 'u', 'u.sid', '=', 'sources.id')
            ->select('sources.*', DB::raw('COALESCE(u.n, 0) as txn_count'), DB::raw('COALESCE(u.total, 0) as txn_total'))
            ->orderBy('sources.source_name')->get();

        return compact('sources');
    }

    private function rules(Request $request, ?int $ignoreId = null): array
    {
        return ['sourceName' => ['required', 'string', 'max:255',
            Rule::unique('sources', 'source_name')->where('business_id', $request->session()->get('business_id'))->ignore($ignoreId)]];
    }

    public function saveSource(Request $request)
    {
        $data = $request->validate($this->rules($request), ['sourceName.unique' => 'A source with this name already exists.']);
        $s = new source();
        $s->source_name = trim($data['sourceName']);
        $s->business_id = $request->session()->get('business_id');
        $s->save();

        return redirect()->route('sourceView')->with('success', 'Source added.');
    }

    public function updateSource(Request $request)
    {
        $s = source::findOrFail((int) $request->input('itemId'));
        $data = $request->validate($this->rules($request, $s->id), ['sourceName.unique' => 'A source with this name already exists.']);
        $s->source_name = trim($data['sourceName']);
        $s->save();

        return redirect()->route('sourceView')->with('success', 'Source updated.');
    }

    /** A source that transactions use is kept, so those transactions don't lose their label. */
    public function deleteSource($id)
    {
        $s = source::findOrFail($id);
        $used = DB::table('transactions')->where('transaction_source', $s->id)->count();
        if ($used > 0) {
            return redirect()->route('sourceView')->with('error', "This source is used by {$used} transaction(s), so it can't be deleted. Rename it instead.");
        }
        $s->delete();

        return redirect()->route('sourceView')->with('success', 'Source deleted.');
    }

    public function bulkDeleteSources(Request $request)
    {
        $data = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer']);

        $ids = source::whereIn('id', $data['ids'])->pluck('id');
        $used = DB::table('transactions')->whereIn('transaction_source', $ids)->distinct()->pluck('transaction_source')->map(fn ($v) => (int) $v);
        $deletable = $ids->reject(fn ($id) => $used->contains((int) $id));
        source::whereIn('id', $deletable)->delete();

        $msg = $deletable->count().' source(s) deleted.';
        if ($used->isNotEmpty()) {
            $msg .= ' '.$used->count().' kept because transactions use them.';
        }

        return redirect()->route('sourceView')->with('success', $msg);
    }

    public function dashboardView()
    {
        return redirect()->route('dashboard');
    }
}
