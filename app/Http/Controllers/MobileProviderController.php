<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MobileProviderController extends Controller
{
    protected function bizId()
    {
        return request()->session()->get('business_id');
    }

    /** Numbers store the provider by name, so usage is counted by name. */
    protected function usage(): \Illuminate\Support\Collection
    {
        return DB::table('mobile_accounts')
            ->where('business_id', $this->bizId())
            ->whereNotNull('provider')
            ->groupBy('provider')
            ->selectRaw('provider, COUNT(*) as n')
            ->pluck('n', 'provider');
    }

    public function index(Request $request)
    {
        $usage = $this->usage();
        $providers = DB::table('mobile_providers')
            ->where('business_id', $this->bizId())
            ->orderBy('name')
            ->get()
            ->map(function ($p) use ($usage) {
                $p->number_count = (int) ($usage[$p->name] ?? 0);
                return $p;
            });
        $editProvider = $request->filled('edit') ? $providers->firstWhere('id', (int) $request->query('edit')) : null;

        $rates = \App\Services\ChannelService::rates();

        return view('mobile.providers', compact('providers', 'editProvider', 'rates'));
    }

    /** One Agent rate and one Personal rate (৳ per 1,000) for every mobile provider. */
    public function saveRates(Request $request)
    {
        $data = $request->validate([
            'rate_agent' => 'required|numeric|min:0|max:1000',
            'rate_personal' => 'required|numeric|min:0|max:1000',
        ]);
        \App\Models\Config::set('mobile_rate_agent', (string) (float) $data['rate_agent']);
        \App\Models\Config::set('mobile_rate_personal', (string) (float) $data['rate_personal']);

        return redirect()->route('mobile.providers.index')->with('success', 'Profit rates saved. New mobile transactions use them; older ones keep their rate.');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50',
                Rule::unique('mobile_providers', 'name')->where('business_id', $this->bizId())],
        ], ['name.unique' => 'This provider already exists.']);

        DB::table('mobile_providers')->insert([
            'business_id' => $this->bizId(),
            'name' => trim($validated['name']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return redirect()->route('mobile.providers.index')->with('success', 'Provider '.trim($validated['name']).' added.');
    }

    public function update(Request $request)
    {
        $bizId = $this->bizId();
        $validated = $request->validate([
            'id' => ['required', 'integer', Rule::exists('mobile_providers', 'id')->where('business_id', $bizId)],
            'name' => ['required', 'string', 'max:50',
                Rule::unique('mobile_providers', 'name')->where('business_id', $bizId)->ignore($request->input('id'))],
        ], ['name.unique' => 'Another provider already has this name.']);

        $name = trim($validated['name']);
        $old = DB::table('mobile_providers')->where('id', $validated['id'])->value('name');
        DB::transaction(function () use ($validated, $bizId, $name, $old) {
            DB::table('mobile_providers')->where('id', $validated['id'])->where('business_id', $bizId)->update([
                'name' => $name,
                'updated_at' => now(),
            ]);
            // keep the numbers that use this provider in step with the new name
            if ($old !== null && $old !== $name) {
                DB::table('mobile_accounts')->where('business_id', $bizId)->where('provider', $old)->update(['provider' => $name, 'updated_at' => now()]);
            }
        });
        return redirect()->route('mobile.providers.index')->with('success', 'Provider updated.');
    }

    public function delete($id)
    {
        $p = DB::table('mobile_providers')->where('id', $id)->where('business_id', $this->bizId())->first();
        if (!$p) {
            abort(404);
        }
        $used = (int) ($this->usage()[$p->name] ?? 0);
        if ($used > 0) {
            return redirect()->route('mobile.providers.index')
                ->with('error', $p->name.' is used by '.$used.' '.Str::plural('number', $used).', so it can\'t be deleted. Change those numbers first.');
        }
        DB::table('mobile_providers')->where('id', $id)->delete();
        return redirect()->route('mobile.providers.index')->with('success', 'Provider deleted.');
    }

    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);
        $usage = $this->usage();
        $rows = DB::table('mobile_providers')->whereIn('id', $data['ids'])->where('business_id', $this->bizId())->get();
        $free = $rows->filter(fn ($p) => empty($usage[$p->name]))->pluck('id');
        $kept = $rows->count() - $free->count();
        DB::table('mobile_providers')->whereIn('id', $free)->delete();

        $msg = $free->count().' '.Str::plural('provider', $free->count()).' deleted.';
        if ($kept) {
            $msg .= ' '.$kept.' kept because numbers use them.';
        }
        return redirect()->route('mobile.providers.index')->with('success', $msg);
    }
}
