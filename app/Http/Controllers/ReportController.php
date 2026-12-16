<?php
namespace App\Http\Controllers;

use App\Services\CapitalService;
use App\Services\LedgerService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Client statement, bank statement and Capital account.
 * Statements run oldest → newest so the running balance reads top to bottom:
 * opening balance + every transaction = closing balance.
 */
class ReportController extends Controller
{
    protected function bizId()
    {
        return request()->session()->get('business_id');
    }

    // Stop a report from showing a client of another business (id typed in the URL)
    protected function ensureClientInBusiness($clientId): void
    {
        if ($clientId && !DB::table('client_creations')->where('id', $clientId)->where('business_id', $this->bizId())->exists()) {
            abort(404);
        }
    }

    // Same check for bank accounts
    protected function ensureBankAccountInBusiness($accountId): void
    {
        if ($accountId && !DB::table('bank_accounts')->where('id', $accountId)->where('business_id', $this->bizId())->exists()) {
            abort(404);
        }
    }

    /**
     * Date range from the query string.
     * range = today | week | month | year | all (default) | custom (from + to).
     * The old report_type=daily&date / report_type=custom&from_date&to_date links still work.
     * Returns from/to as Y-m-d strings (null = open ended), the range key and a label.
     */
    protected function range(Request $request): array
    {
        $valid = fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
        $key = $request->query('range');
        $from = $request->query('from', $request->query('from_date'));
        $to = $request->query('to', $request->query('to_date'));

        if (!$key) {
            $legacy = $request->query('report_type');
            if ($legacy === 'custom') {
                $key = 'custom';
            } elseif ($legacy === 'daily') {
                $key = 'custom';
                $from = $to = $valid($request->query('date')) ? $request->query('date') : now()->toDateString();
            } elseif ($valid($from) || $valid($to)) {
                $key = 'custom';
            } else {
                $key = 'all';
            }
        }

        $today = now();
        switch ($key) {
            case 'today': $from = $to = $today->toDateString(); break;
            case 'week': $from = $today->copy()->subDays(6)->toDateString(); $to = $today->toDateString(); break;
            case 'month': $from = $today->copy()->startOfMonth()->toDateString(); $to = $today->toDateString(); break;
            case 'year': $from = $today->copy()->startOfYear()->toDateString(); $to = $today->toDateString(); break;
            case 'custom':
                $from = $valid($from) ? $from : null;
                $to = $valid($to) ? $to : null;
                if ($from && $to && $from > $to) {
                    [$from, $to] = [$to, $from];
                }
                if (!$from && !$to) {
                    $key = 'all';
                }
                break;
            default: $key = 'all'; $from = $to = null;
        }

        $fmt = fn ($d) => Carbon::parse($d)->format('d M Y');
        if (!$from && !$to) {
            $label = 'All time';
        } elseif ($from === $to) {
            $label = $fmt($from);
        } elseif ($from && $to) {
            $label = $fmt($from).' – '.$fmt($to);
        } elseif ($from) {
            $label = 'From '.$fmt($from);
        } else {
            $label = 'Up to '.$fmt($to);
        }

        return ['key' => $key, 'from' => $from, 'to' => $to, 'label' => $label];
    }

    /** Query string to keep the same range on export / PDF / other links. */
    protected function rangeQuery(array $r): array
    {
        return $r['key'] === 'custom' ? ['range' => 'custom', 'from' => $r['from'], 'to' => $r['to']] : ['range' => $r['key']];
    }

    protected function bankDateColumn(): string
    {
        foreach (['transaction_date', 'date', 'txn_date', 'trans_date', 'entry_date'] as $c) {
            if (Schema::hasColumn('bank_transactions', $c)) {
                return $c;
            }
        }
        return 'date';
    }

    /* ------------------------------------------------------------------ */
    /* Client statement                                                    */
    /* ------------------------------------------------------------------ */

    /** Opening balance, rows with running balance, totals and closing balance for one client. */
    protected function clientStatement(int $clientId, array $r): array
    {
        $client = DB::table('client_creations')->where('id', $clientId)->where('business_id', $this->bizId())->first();
        $opening = (float) ($client->opening_balance ?? 0);
        if ($r['from']) {
            $opening += (float) DB::table('transactions')
                ->where('transaction_client_name', $clientId)
                ->where('date', '<', $r['from'])
                ->selectRaw("COALESCE(SUM(CASE WHEN LOWER(type) = 'credit' THEN amount ELSE -amount END), 0) as net")
                ->value('net');
        }

        $txns = DB::table('transactions')
            ->leftJoin('sources', 'sources.id', '=', 'transactions.transaction_source')
            ->where('transactions.transaction_client_name', $clientId)
            ->when($r['from'], fn ($q) => $q->where('transactions.date', '>=', $r['from']))
            ->when($r['to'], fn ($q) => $q->where('transactions.date', '<=', $r['to']))
            ->tap(fn ($q) => \App\Services\ChannelService::joinLabels($q))
            ->orderBy('transactions.date')
            ->orderBy('transactions.id')
            ->select(['transactions.id', 'transactions.date', 'transactions.type', 'transactions.amount', 'transactions.description', 'sources.source_name'])
            ->selectRaw(\App\Services\ChannelService::sqlLabel().' as channel_label')   // the client sees "bKash", never Agent/Personal or profit
            ->get();

        $rows = [];
        $running = $opening;
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        foreach ($txns as $t) {
            $isCredit = strtolower((string) $t->type) === 'credit';
            $amount = (float) $t->amount;
            $running += LedgerService::effect($t->type, $amount);
            $isCredit ? $totalCredit += $amount : $totalDebit += $amount;
            $rows[] = [
                'id' => $t->id,
                'date' => Carbon::parse($t->date)->toDateString(),
                'description' => (string) ($t->description ?? ''),
                'source' => (string) ($t->channel_label ?? $t->source_name ?? ''),
                'debit' => $isCredit ? 0.0 : $amount,
                'credit' => $isCredit ? $amount : 0.0,
                'balance' => $running,
            ];
        }

        return [
            'client' => $client,
            'openingBalance' => $opening,
            'rows' => $rows,
            'totalDebit' => $totalDebit,
            'totalCredit' => $totalCredit,
            'closingBalance' => $running,
            'grandTotal' => $totalCredit - $totalDebit,
        ];
    }

    /** SQL pieces shared by the "all clients" / "all accounts" summaries. */
    protected function summarySelects($query, string $type, string $amt, string $date, ?string $from, ?string $to)
    {
        return $query
            ->selectRaw("COALESCE(SUM(CASE WHEN ? IS NOT NULL AND {$date} < ? THEN (CASE WHEN LOWER({$type}) = 'credit' THEN {$amt} ELSE -{$amt} END) ELSE 0 END), 0) as before_net", [$from, $from])
            ->selectRaw("COALESCE(SUM(CASE WHEN LOWER({$type}) = 'credit' AND (? IS NULL OR {$date} >= ?) AND (? IS NULL OR {$date} <= ?) THEN {$amt} ELSE 0 END), 0) as credit", [$from, $from, $to, $to])
            ->selectRaw("COALESCE(SUM(CASE WHEN LOWER({$type}) <> 'credit' AND (? IS NULL OR {$date} >= ?) AND (? IS NULL OR {$date} <= ?) THEN {$amt} ELSE 0 END), 0) as debit", [$from, $from, $to, $to])
            ->selectRaw("SUM(CASE WHEN (? IS NULL OR {$date} >= ?) AND (? IS NULL OR {$date} <= ?) THEN 1 ELSE 0 END) as n", [$from, $from, $to, $to]);
    }

    protected function finishSummaryRow($row)
    {
        $row->opening = (float) $row->opening_balance + (float) $row->before_net;
        $row->credit = (float) $row->credit;
        $row->debit = (float) $row->debit;
        $row->n = (int) $row->n;
        $row->closing = $row->opening + $row->credit - $row->debit;
        return $row;
    }

    /** One line per client for the chosen range (shown when no client is picked). */
    protected function clientSummary(array $r)
    {
        $sums = $this->summarySelects(
            DB::table('transactions')->groupBy('transaction_client_name')->selectRaw('transaction_client_name as cid'),
            'type', 'amount', 'date', $r['from'], $r['to']
        );

        return DB::table('client_creations as c')
            ->leftJoinSub($sums, 's', 's.cid', '=', 'c.id')
            ->where('c.business_id', $this->bizId())
            ->orderBy('c.client_name')
            ->get(['c.id', 'c.client_name', 'c.client_phone', 'c.opening_balance', 's.before_net', 's.credit', 's.debit', 's.n'])
            ->map(fn ($c) => $this->finishSummaryRow($c));
    }

    public function index(Request $request)
    {
        $clientId = $request->query('client_id') ? (int) $request->query('client_id') : null;
        $this->ensureClientInBusiness($clientId);
        $range = $this->range($request);

        $clients = DB::table('client_creations')->where('business_id', $this->bizId())->orderBy('client_name')->get(['id', 'client_name', 'client_phone']);
        $statement = $clientId ? $this->clientStatement($clientId, $range) : null;
        $summary = $clientId ? null : $this->clientSummary($range);
        $rangeQuery = $this->rangeQuery($range);

        return view('reports.clientTransaction', compact('clients', 'clientId', 'range', 'statement', 'summary', 'rangeQuery'));
    }

    public function clientTransactionPdf(Request $request)
    {
        $clientId = (int) $request->query('client_id');
        $this->ensureClientInBusiness($clientId);
        if (!$clientId) {
            return redirect()->route('reports.clientTransaction')->with('error', 'Pick a client to download a PDF.');
        }
        $range = $this->range($request);
        $s = $this->clientStatement($clientId, $range);

        $isDaily = $range['from'] && $range['from'] === $range['to'];
        $colCount = $isDaily ? 6 : 7;
        $data = $s + [
            'clientName' => $s['client']->client_name ?? ('#'.$clientId),
            'rangeLabel' => $range['label'],
            'isDaily' => $isDaily,
            'colCount' => $colCount,
            'colsBeforeBalance' => $colCount - 1,
            'bizName' => DB::table('businesses')->where('id', $this->bizId())->value('name') ?? config('app.name'),
            'generatedAt' => now()->format('d M Y H:i'),
            'useBanglaDigits' => false,
            'isMpdf' => env('PDF_ENGINE') === 'mpdf',
        ];
        $html = view('reports.pdf-client-transaction', $data)->render();
        $fileName = 'client-statement-'.$this->fileSlug($data['clientName'], $clientId).'-'.($range['from'] ?? 'all').'.pdf';

        return $this->pdfResponse($html, $fileName, 'reports.clientTransaction');
    }

    public function export(Request $request)
    {
        $clientId = (int) $request->query('client_id');
        $this->ensureClientInBusiness($clientId);
        if (!$clientId) {
            return redirect()->route('reports.clientTransaction')->with('error', 'Pick a client to export.');
        }
        $range = $this->range($request);
        $s = $this->clientStatement($clientId, $range);
        $name = $s['client']->client_name ?? ('#'.$clientId);
        $fileName = 'client-statement-'.$this->fileSlug($name, $clientId).'-'.($range['from'] ?? 'all').'.csv';

        return $this->csvResponse($fileName, function ($out) use ($s, $name, $range) {
            fputcsv($out, ['Client statement', $name, $range['label']]);
            fputcsv($out, []);
            fputcsv($out, ['Date', 'Description', 'Channel', 'Debit', 'Credit', 'Balance']);
            fputcsv($out, ['', 'Opening balance', '', '', '', $this->num($s['openingBalance'])]);
            foreach ($s['rows'] as $row) {
                fputcsv($out, [$row['date'], $row['description'], $row['source'],
                    $row['debit'] ? $this->num($row['debit']) : '', $row['credit'] ? $this->num($row['credit']) : '', $this->num($row['balance'])]);
            }
            fputcsv($out, ['', 'Totals', '', $this->num($s['totalDebit']), $this->num($s['totalCredit']), '']);
            fputcsv($out, ['', 'Closing balance', '', '', '', $this->num($s['closingBalance'])]);
        });
    }

    /* ------------------------------------------------------------------ */
    /* Bank statement                                                      */
    /* ------------------------------------------------------------------ */

    protected function bankStatement(int $accountId, array $r): array
    {
        [$typeCol, $amtCol] = LedgerService::bankColumns();
        $dateCol = $this->bankDateColumn();
        $account = DB::table('bank_accounts')
            ->leftJoin('bank_manages', 'bank_manages.id', '=', 'bank_accounts.bank_manage_id')
            ->where('bank_accounts.id', $accountId)
            ->where('bank_accounts.business_id', $this->bizId())
            ->first(['bank_accounts.*', 'bank_manages.bank_name']);

        $opening = (float) ($account->opening_balance ?? 0);
        if ($r['from']) {
            $opening += (float) DB::table('bank_transactions')
                ->where('bank_account_id', $accountId)
                ->where($dateCol, '<', $r['from'])
                ->selectRaw("COALESCE(SUM(CASE WHEN LOWER({$typeCol}) = 'credit' THEN {$amtCol} ELSE -{$amtCol} END), 0) as net")
                ->value('net');
        }

        $txns = DB::table('bank_transactions')
            ->where('bank_account_id', $accountId)
            ->when($r['from'], fn ($q) => $q->where($dateCol, '>=', $r['from']))
            ->when($r['to'], fn ($q) => $q->where($dateCol, '<=', $r['to']))
            ->orderBy($dateCol)
            ->orderBy('id')
            ->get();

        $rows = [];
        $running = $opening;
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        foreach ($txns as $t) {
            $type = $t->{$typeCol} ?? '';
            $amount = (float) ($t->{$amtCol} ?? 0);
            $isCredit = strtolower((string) $type) === 'credit';
            $running += LedgerService::effect($type, $amount);
            $isCredit ? $totalCredit += $amount : $totalDebit += $amount;
            $rows[] = [
                'id' => $t->id,
                'date' => $t->{$dateCol} ? Carbon::parse($t->{$dateCol})->toDateString() : '',
                'description' => (string) ($t->description ?? ($t->narration ?? '')),
                'debit' => $isCredit ? 0.0 : $amount,
                'credit' => $isCredit ? $amount : 0.0,
                'balance' => $running,
            ];
        }

        return [
            'account' => $account,
            'openingBalance' => $opening,
            'rows' => $rows,
            'totalDebit' => $totalDebit,
            'totalCredit' => $totalCredit,
            'closingBalance' => $running,
            'grandTotal' => $totalCredit - $totalDebit,
        ];
    }

    protected function bankSummary(array $r)
    {
        [$typeCol, $amtCol] = LedgerService::bankColumns();
        $sums = $this->summarySelects(
            DB::table('bank_transactions')->groupBy('bank_account_id')->selectRaw('bank_account_id as aid'),
            $typeCol, $amtCol, $this->bankDateColumn(), $r['from'], $r['to']
        );

        return DB::table('bank_accounts as a')
            ->leftJoinSub($sums, 's', 's.aid', '=', 'a.id')
            ->leftJoin('bank_manages as b', 'b.id', '=', 'a.bank_manage_id')
            ->where('a.business_id', $this->bizId())
            ->orderBy('a.account_name')
            ->get(['a.id', 'a.account_name', 'a.account_number', 'a.opening_balance', 'b.bank_name', 's.before_net', 's.credit', 's.debit', 's.n'])
            ->map(fn ($a) => $this->finishSummaryRow($a));
    }

    public function bankTransactionReport(Request $request)
    {
        $accountId = $request->query('account_id') ? (int) $request->query('account_id') : null;
        $this->ensureBankAccountInBusiness($accountId);
        $range = $this->range($request);

        $accounts = DB::table('bank_accounts')->where('business_id', $this->bizId())->orderBy('account_name')->get(['id', 'account_name', 'account_number']);
        $statement = $accountId ? $this->bankStatement($accountId, $range) : null;
        $summary = $accountId ? null : $this->bankSummary($range);
        $rangeQuery = $this->rangeQuery($range);

        return view('reports.bankTransactionReport', compact('accounts', 'accountId', 'range', 'statement', 'summary', 'rangeQuery'));
    }

    public function bankTransactionExport(Request $request)
    {
        $accountId = (int) $request->query('account_id');
        $this->ensureBankAccountInBusiness($accountId);
        if (!$accountId) {
            return redirect()->route('reports.bankTransaction')->with('error', 'Pick an account to export.');
        }
        $range = $this->range($request);
        $s = $this->bankStatement($accountId, $range);
        $name = $s['account']->account_name ?? ('#'.$accountId);
        $fileName = 'bank-statement-'.$this->fileSlug($name, $accountId).'-'.($range['from'] ?? 'all').'.csv';

        return $this->csvResponse($fileName, function ($out) use ($s, $name, $range) {
            fputcsv($out, ['Bank statement', $name, $range['label']]);
            fputcsv($out, []);
            fputcsv($out, ['Date', 'Description', 'Withdrawal', 'Deposit', 'Balance']);
            fputcsv($out, ['', 'Opening balance', '', '', $this->num($s['openingBalance'])]);
            foreach ($s['rows'] as $row) {
                fputcsv($out, [$row['date'], $row['description'],
                    $row['debit'] ? $this->num($row['debit']) : '', $row['credit'] ? $this->num($row['credit']) : '', $this->num($row['balance'])]);
            }
            fputcsv($out, ['', 'Totals', $this->num($s['totalDebit']), $this->num($s['totalCredit']), '']);
            fputcsv($out, ['', 'Closing balance', '', '', $this->num($s['closingBalance'])]);
        });
    }

    public function bankTransactionPdf(Request $request)
    {
        $accountId = (int) $request->query('account_id');
        $this->ensureBankAccountInBusiness($accountId);
        if (!$accountId) {
            return redirect()->route('reports.bankTransaction')->with('error', 'Pick an account to download a PDF.');
        }
        $range = $this->range($request);
        $s = $this->bankStatement($accountId, $range);

        $isDaily = $range['from'] && $range['from'] === $range['to'];
        $colCount = $isDaily ? 4 : 5;
        $data = $s + [
            'accountName' => ($s['account']->account_name ?? ('#'.$accountId)).(!empty($s['account']->bank_name) ? ' ('.$s['account']->bank_name.')' : ''),
            'rangeLabel' => $range['label'],
            'isDaily' => $isDaily,
            'colCount' => $colCount,
            'colsBeforeBalance' => $colCount - 1,
            'bizName' => DB::table('businesses')->where('id', $this->bizId())->value('name') ?? config('app.name'),
            'generatedAt' => now()->format('d M Y H:i'),
            'isMpdf' => env('PDF_ENGINE') === 'mpdf',
        ];
        $html = view('reports.pdf-bank-transaction', $data)->render();
        $fileName = 'bank-statement-'.$this->fileSlug($s['account']->account_name ?? '', $accountId).'-'.($range['from'] ?? 'all').'.pdf';

        return $this->pdfResponse($html, $fileName, 'reports.bankTransaction');
    }

    /* ------------------------------------------------------------------ */
    /* Capital account                                                     */
    /* ------------------------------------------------------------------ */

    public function capitalAccount()
    {
        $bizId = $this->bizId();
        if (!$bizId) {
            return redirect()->route('business.index')->with('error', 'Please select or create a business first.');
        }

        // Capital formula lives in App\Services\CapitalService (shared with the dashboard)
        $summary = CapitalService::summary((int) $bizId);

        $bankAccounts = DB::table('bank_accounts')
            ->leftJoin('bank_balances', function ($join) use ($bizId) {
                $join->on('bank_balances.bank_account_id', '=', 'bank_accounts.id')->where('bank_balances.business_id', $bizId);
            })
            ->leftJoin('bank_manages', 'bank_manages.id', '=', 'bank_accounts.bank_manage_id')
            ->where('bank_accounts.business_id', $bizId)
            ->select('bank_accounts.id', 'bank_accounts.account_name', 'bank_accounts.account_number', 'bank_manages.bank_name', 'bank_balances.balance')
            ->orderBy('bank_accounts.account_name')
            ->get();

        $clients = DB::table('client_creations')
            ->leftJoin('client_balances', function ($join) use ($bizId) {
                $join->on('client_balances.client_id', '=', 'client_creations.id')->where('client_balances.business_id', $bizId);
            })
            ->where('client_creations.business_id', $bizId)
            ->select('client_creations.id', 'client_creations.client_name', 'client_creations.client_phone', 'client_balances.balance')
            ->orderBy('client_creations.client_name')
            ->get();

        $mobile = DB::table('mobile_accounts as a')
            ->where('a.business_id', $bizId)
            ->select('a.id', 'a.provider', 'a.number')
            ->selectRaw('(select e.balance from mobile_entries e where e.mobile_account_id = a.id and e.date <= ? order by e.date desc, e.id desc limit 1) as balance', [now()->toDateString()])
            ->selectRaw('(select max(e.date) from mobile_entries e where e.mobile_account_id = a.id and e.date <= ?) as last_date', [now()->toDateString()])
            ->orderBy('a.provider')
            ->orderBy('a.number')
            ->get();

        return view('reports.capitalAccount', compact('summary', 'bankAccounts', 'clients', 'mobile') + ['capitalTotal' => $summary['capitalTotal']]);
    }

    /* ------------------------------------------------------------------ */
    /* Output helpers                                                      */
    /* ------------------------------------------------------------------ */

    protected function num($v): string
    {
        return number_format((float) $v, 2, '.', '');
    }

    protected function fileSlug(string $name, $id): string
    {
        $slug = trim(preg_replace('/[^A-Za-z0-9_\-]+/', '-', substr($name, 0, 40)), '-');
        return $slug !== '' ? $slug : (string) $id;
    }

    protected function csvResponse(string $fileName, callable $write): StreamedResponse
    {
        $response = new StreamedResponse(function () use ($write) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Bengali names correctly
            $write($out);
            fclose($out);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="'.$fileName.'"');
        return $response;
    }

    /** PDF via Browsershot, mPDF or Dompdf, whichever is set up (PDF_ENGINE in .env). */
    protected function pdfResponse(string $html, string $fileName, string $backRoute)
    {
        $headers = ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$fileName.'"'];

        if (env('PDF_ENGINE') === 'browsershot' && class_exists('Spatie\\Browsershot\\Browsershot')) {
            try {
                $bs = \Spatie\Browsershot\Browsershot::html($html)->showBackground()->format('A4')->margins(10, 10, 10, 10)->timeout(120);
                if ($chromePath = env('CHROME_PATH')) {
                    $bs->setChromePath($chromePath);
                }
                return response($bs->pdf(), 200, $headers);
            } catch (\Throwable $e) {
                // fall back to the next engine
            }
        }

        if (env('PDF_ENGINE') === 'mpdf' && class_exists('Mpdf\\Mpdf')) {
            try {
                $tmp = storage_path('framework/cache/mpdf');
                if (!is_dir($tmp)) { @mkdir($tmp, 0775, true); }
                $config = ['mode' => 'utf-8', 'format' => 'A4', 'margin_top' => 10, 'margin_right' => 10, 'margin_bottom' => 10, 'margin_left' => 10, 'tempDir' => $tmp];
                $fontDir = public_path('fonts');
                if (is_file($fontDir.'/NotoSansBengali-Regular.ttf') && is_file($fontDir.'/NotoSansBengali-Bold.ttf')) {
                    $config['fontDir'] = array_merge((new \Mpdf\Config\ConfigVariables())->getDefaults()['fontDir'], [$fontDir]);
                    $config['fontdata'] = (new \Mpdf\Config\FontVariables())->getDefaults()['fontdata'] + [
                        'notosansbengali' => ['R' => 'NotoSansBengali-Regular.ttf', 'B' => 'NotoSansBengali-Bold.ttf'],
                        'notosansbengalilocal' => ['R' => 'NotoSansBengali-Regular.ttf', 'B' => 'NotoSansBengali-Bold.ttf'],
                    ];
                    $config['default_font'] = 'notosansbengali';
                }
                $mpdf = new \Mpdf\Mpdf($config);
                $mpdf->autoScriptToLang = true;
                $mpdf->autoLangToFont = true;
                if (property_exists($mpdf, 'useOTL')) { $mpdf->useOTL = 0xFF; }
                if (property_exists($mpdf, 'useKerning')) { $mpdf->useKerning = true; }
                $mpdf->WriteHTML($html);
                return response($mpdf->Output($fileName, \Mpdf\Output\Destination::STRING_RETURN), 200, $headers);
            } catch (\Throwable $e) {
                \Log::error('mPDF generation failed: '.$e->getMessage());
            }
        }

        if (class_exists('Barryvdh\\DomPDF\\Facade\\Pdf')) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4', 'portrait');
            if (method_exists($pdf, 'setOption')) { $pdf->setOption('isRemoteEnabled', true); }
            return $pdf->download($fileName);
        }
        if (class_exists('Dompdf\\Dompdf')) {
            $dompdf = new \Dompdf\Dompdf();
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();
            return response($dompdf->output(), 200, $headers);
        }
        return redirect()->route($backRoute)->with('error', 'PDF export is not available. Run: composer require barryvdh/laravel-dompdf');
    }
}
