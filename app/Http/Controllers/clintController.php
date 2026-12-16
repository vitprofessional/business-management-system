<?php

namespace App\Http\Controllers;


use Illuminate\Http\Request;
use App\Models\clientCreation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use App\Services\LedgerService;
use App\Services\ActivityLog;

class clintController extends Controller
{
	// show client list
	public function clientCreation()
	{
		return view('client.clientCreation', $this->listData());
	}

	// open edit view (same page, the side panel becomes the edit form)
	public function clientEdit($id)
	{
		$editClient = clientCreation::findOrFail($id);   // 404 for other businesses
		$editBalance = (float) (DB::table('client_balances')->where('client_id', $editClient->id)->value('balance') ?? $editClient->opening_balance);

		return view('client.clientCreation', $this->listData() + compact('editClient', 'editBalance'));
	}

	/** Clients with balance, transaction count and last transaction date (one query, no N+1). */
	private function listData(): array
	{
		$txnStats = DB::table('transactions')
			->where('business_id', session('business_id'))
			->groupBy('transaction_client_name')
			->selectRaw('transaction_client_name as cid, COUNT(*) as txn_count, MAX(date) as last_date');

		$clients = clientCreation::query()
			->leftJoin('client_balances', 'client_balances.client_id', '=', 'client_creations.id')
			->leftJoinSub($txnStats, 'ts', 'ts.cid', '=', 'client_creations.id')
			->select('client_creations.*', DB::raw('COALESCE(client_balances.balance, client_creations.opening_balance, 0) as balance'), 'ts.txn_count', 'ts.last_date')
			->orderBy('client_creations.client_name')
			->get();

		$stats = [
			'count' => $clients->count(),
			'weOwe' => (float) $clients->where('balance', '>', 0)->sum('balance'),
			'weOweCount' => $clients->where('balance', '>', 0)->count(),
			'theyOwe' => (float) -$clients->where('balance', '<', 0)->sum('balance'),
			'theyOweCount' => $clients->where('balance', '<', 0)->count(),
		];

		return compact('clients', 'stats');
	}

	// save new client
	public function saveClient(Request $request)
	{
		$validated = $request->validate([
			'fullName' => 'required|string|max:255',
			'clientOpBalance' => 'required|numeric',
			'registerDate' => 'required|date',
			'email' => 'nullable|email|max:255',
			'mobileNo' => 'nullable|string|max:50',
		]);

		$client = new clientCreation();
		$client->client_name = $validated['fullName'];
		$client->client_email = $validated['email'] ?? null;
		$client->client_phone = $validated['mobileNo'] ?? null;
		$client->client_regDate = $validated['registerDate'];
		$client->opening_balance = (float) $validated['clientOpBalance'];
		if ($request->session()->has('business_id')) {
			$client->business_id = $request->session()->get('business_id');
		}
		$client->save();
		ActivityLog::record('created', 'client_creations', $client->id, null, ActivityLog::row('client_creations', $client->id));

		// current balance = opening balance (no transactions yet)
		LedgerService::recalcClient($client->id);

		return redirect()->route('clientCreation')->with('success','Client saved.');
	}

	// update existing client
	public function updateClient(Request $request)
	{
		$validated = $request->validate([
			'itemId' => ['required', 'integer', \Illuminate\Validation\Rule::exists('client_creations', 'id')->where('business_id', $request->session()->get('business_id'))],
			'fullName' => 'required|string|max:255',
			'clientOpBalance' => 'required|numeric',
			'registerDate' => 'required|date',
			'email' => 'nullable|email|max:255',
			'mobileNo' => 'nullable|string|max:50',
		]);

		$client = clientCreation::find($validated['itemId']);
		if (!$client) {
			return redirect()->route('clientCreation')->with('error','Client not found.');
		}

		$client->client_name = $validated['fullName'];
		$client->client_email = $validated['email'] ?? null;
		$client->client_phone = $validated['mobileNo'] ?? null;
		$client->client_regDate = $validated['registerDate'];
		// the form edits the OPENING balance; the current balance is rebuilt from it
		$before = ActivityLog::row('client_creations', $client->id);
		$client->opening_balance = (float) $validated['clientOpBalance'];
		$client->save();
		ActivityLog::record('updated', 'client_creations', $client->id, $before, ActivityLog::row('client_creations', $client->id));

		LedgerService::recalcClient($client->id);

		return redirect()->route('clientCreation')->with('success','Client updated.');
	}

	// delete client and its balance row.
	// A client that still has transactions is kept, otherwise those
	// transactions would be left without an owner and totals would be wrong.
	public function deleteClient($id)
	{
		$client = clientCreation::findOrFail($id);
		if (DB::table('transactions')->where('transaction_client_name', $client->id)->exists()) {
			return redirect()->route('clientCreation')
				->with('error', 'This client has transactions. Delete the transactions first, then the client.');
		}
		ActivityLog::record('deleted', 'client_creations', $client->id, ActivityLog::row('client_creations', $client->id));
		$client->delete();
		LedgerService::forget('client_balances', 'client_id', [$client->id]);

		return redirect()->route('clientCreation')->with('success','Client deleted.');
	}

	// Bulk delete clients (clients with transactions are skipped)
	public function bulkDeleteClients(Request $request)
	{
		$data = $request->validate([
			'ids' => 'required|array|min:1',
			'ids.*' => 'integer'
		]);

		try {
			// only clients of the active business (global scope on the model)
			$ids = clientCreation::whereIn('id', $data['ids'])->pluck('id');
			$withTxns = DB::table('transactions')->whereIn('transaction_client_name', $ids)
				->distinct()->pluck('transaction_client_name')->map(fn ($v) => (int) $v);
			$deletable = $ids->reject(fn ($id) => $withTxns->contains((int) $id))->values();

			foreach ($deletable as $cid) {
				ActivityLog::record('deleted', 'client_creations', $cid, ActivityLog::row('client_creations', $cid));
			}
			clientCreation::whereIn('id', $deletable)->delete();
			LedgerService::forget('client_balances', 'client_id', $deletable->all());

			$msg = $deletable->count().' client(s) deleted.';
			if ($withTxns->isNotEmpty()) {
				$msg .= ' '.$withTxns->count().' kept because they have transactions.';
			}
			return redirect()->route('clientCreation')->with('success', $msg);
		} catch (\Throwable $e) {
			report($e);
			return redirect()->route('clientCreation')->with('error','Failed to delete selected clients.');
		}
	}

}
