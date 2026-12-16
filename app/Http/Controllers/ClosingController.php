<?php

namespace App\Http\Controllers;

use App\Services\ClosingService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Daily closing: the whole business at a glance for one day. */
class ClosingController extends Controller
{
    public function index(Request $request)
    {
        $date = now()->toDateString();
        if ($request->filled('date')) {
            try {
                $date = min(Carbon::parse($request->query('date'))->toDateString(), now()->toDateString());
            } catch (\Throwable $e) {
                // keep today
            }
        }

        return view('reports.dailyClosing', ClosingService::snapshot((int) session('business_id'), $date));
    }
}
