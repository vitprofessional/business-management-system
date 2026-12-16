<?php

namespace App\Http\Controllers;

use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class BusinessController extends Controller
{
    /** Every table that keeps data per business (deleted with the business). */
    protected const BUSINESS_TABLES = [
        'transactions', 'client_balances', 'client_creations', 'sources',
        'bank_transactions', 'bank_balances', 'bank_accounts', 'bank_manages',
        'daily_cash_records', 'transaction_details', 'mobile_balances', 'mobile_providers',
        'configs', 'activity_logs',
    ];

    protected function count(string $table, $bizId): int
    {
        return Schema::hasTable($table) ? DB::table($table)->where('business_id', $bizId)->count() : 0;
    }

    public function index(Request $request)
    {
        $businesses = Auth::user()->businesses()->orderBy('name')->get()->map(function ($b) {
            $b->my_role = $b->pivot->role ?? 'member';
            $b->clients = $this->count('client_creations', $b->id);
            $b->txns = $this->count('transactions', $b->id);
            $b->accounts = $this->count('bank_accounts', $b->id);
            $b->members = DB::table('business_user')->where('business_id', $b->id)->count();
            return $b;
        });
        $currentId = (int) $request->session()->get('business_id');
        $editBusiness = $request->filled('edit') ? $businesses->firstWhere('id', (int) $request->query('edit')) : null;
        $deleteBusiness = $request->filled('delete') ? $businesses->firstWhere('id', (int) $request->query('delete')) : null;

        return view('business.index', compact('businesses', 'currentId', 'editBusiness', 'deleteBusiness'));
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:255']);
        $business = Business::create([
            'name' => trim($data['name']),
            'slug' => Str::slug($data['name']).'-'.Str::random(6),
        ]);
        $user = Auth::user();
        $user->businesses()->attach($business->id, ['role' => 'owner']);
        $request->session()->put('business_id', $business->id);
        $request->session()->put('business_name', $business->name);
        if ((bool) ($user->need_new_business ?? false)) {
            $user->need_new_business = false;
            $user->save();
        }
        return redirect()->route('business.index')->with('success', 'Business '.$business->name.' created and opened.');
    }

    public function switch(Request $request)
    {
        $request->validate(['business_id' => 'required|integer']);
        $business = Auth::user()->businesses()->where('business_user.business_id', (int) $request->input('business_id'))->first();
        if (!$business) {
            return back()->withErrors(['business_id' => 'You do not have access to this business.']);
        }
        $request->session()->put('business_id', $business->id);
        $request->session()->put('business_name', $business->name);
        return redirect()->route('dashboard')->with('success', 'Switched to '.$business->name.'.');
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'business_id' => 'required|integer',
            'name' => 'required|string|max:255',
        ]);
        $business = Auth::user()->businesses()->where('business_user.business_id', $data['business_id'])->first();
        if (!$business) {
            return back()->withErrors(['business_id' => 'You do not have access to this business.'])->withInput();
        }
        if (($business->pivot->role ?? '') !== 'owner') {
            return back()->with('error', 'Only the owner can rename this business.');
        }
        $business->name = trim($data['name']);
        $business->save();
        if ((int) $request->session()->get('business_id') === (int) $business->id) {
            $request->session()->put('business_name', $business->name);
        }
        return redirect()->route('business.index')->with('success', 'Business renamed.');
    }

    /**
     * Delete a business and everything in it. The owner must type the business name.
     * (The old "business only" option left invisible orphan rows behind, so it is gone.)
     */
    public function destroy(Request $request)
    {
        $data = $request->validate([
            'business_id' => 'required|integer',
            'confirm_name' => 'required|string',
        ]);
        $business = Auth::user()->businesses()->where('business_user.business_id', $data['business_id'])->first();
        if (!$business) {
            return back()->withErrors(['business_id' => 'You do not have access to this business.']);
        }
        if (($business->pivot->role ?? '') !== 'owner') {
            return back()->with('error', 'Only the owner can delete this business.');
        }
        if (trim($data['confirm_name']) !== $business->name) {
            return redirect()->route('business.index', ['delete' => $business->id])
                ->withErrors(['confirm_name' => 'The name you typed does not match. Nothing was deleted.']);
        }

        $bizId = $business->id;
        DB::transaction(function () use ($bizId, $business) {
            if (Schema::hasTable('mobile_accounts')) {
                $mobileIds = DB::table('mobile_accounts')->where('business_id', $bizId)->pluck('id');
                if (Schema::hasTable('mobile_entries')) {
                    DB::table('mobile_entries')->whereIn('mobile_account_id', $mobileIds)->delete();
                }
                DB::table('mobile_accounts')->whereIn('id', $mobileIds)->delete();
            }
            foreach (self::BUSINESS_TABLES as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'business_id')) {
                    DB::table($table)->where('business_id', $bizId)->delete();
                }
            }
            DB::table('business_user')->where('business_id', $bizId)->delete();
            $business->delete();
        });

        if ((int) $request->session()->get('business_id') === (int) $bizId) {
            $request->session()->forget(['business_id', 'business_name']);
        }
        return redirect()->route('business.index')->with('success', 'Business '.$business->name.' and all its data were deleted.');
    }
}
