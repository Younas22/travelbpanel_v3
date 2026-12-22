<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FlightBooking;
use App\Models\HotelBooking;
use App\Models\TourBooking;
use App\Models\UmrahBooking;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Admin → Reports: overview, agents, search logs, booking logs, activity logs,
 * bookings, users and transactions. Every page has a date range, filters, pagination
 * and ?export=csv. Amounts are converted to the default currency (Currencies rates).
 */
class ReportController extends Controller
{
    private const PER_PAGE = 25;

    private const MODELS = [
        'flight' => FlightBooking::class,
        'hotel'  => HotelBooking::class,
        'tour'   => TourBooking::class,
        'umrah'  => UmrahBooking::class,
    ];

    // ───────────────────────────── pages ─────────────────────────────

    public function overview(Request $request)
    {
        [$from, $to] = $this->range($request);
        $bookings = $this->bookingRows($from, $to);
        $confirmed = $bookings->where('status', 'confirmed');

        $kpis = [
            ['label' => 'Total bookings', 'icon' => 'bi-journal-text', 'value' => number_format($bookings->count())],
            ['label' => 'Revenue (confirmed)', 'icon' => 'bi-cash-stack', 'value' => $this->base() . ' ' . number_format($confirmed->sum('base_amount'), 2)],
            ['label' => 'Confirmed', 'icon' => 'bi-check-circle', 'value' => number_format($confirmed->count())],
            ['label' => 'Cancelled', 'icon' => 'bi-x-octagon', 'value' => number_format($bookings->where('status', 'cancelled')->count())],
            ['label' => 'Searches', 'icon' => 'bi-search', 'value' => number_format(DB::table('search_logs')->whereBetween('created_at', [$from, $to])->count())],
            ['label' => 'New customers', 'icon' => 'bi-person-plus', 'value' => number_format(User::customers()->whereBetween('created_at', [$from, $to])->count())],
            ['label' => 'New agents', 'icon' => 'bi-briefcase', 'value' => number_format(User::agents()->whereBetween('created_at', [$from, $to])->count())],
            ['label' => 'Wallet top-ups', 'icon' => 'bi-wallet2', 'value' => $this->base() . ' ' . number_format($this->walletRows($from, $to)->where('type', 'credit')->sum('base_amount'), 2)],
        ];

        $byModule = collect(array_keys(self::MODELS))->map(fn ($t) => [
            'type'      => $t,
            'total'     => $bookings->where('type', $t)->count(),
            'confirmed' => $bookings->where('type', $t)->where('status', 'confirmed')->count(),
            'pending'   => $bookings->where('type', $t)->where('status', 'pending')->count(),
            'cancelled' => $bookings->where('type', $t)->where('status', 'cancelled')->count(),
            'revenue'   => $confirmed->where('type', $t)->sum('base_amount'),
        ]);

        $topRoutes = DB::table('search_logs')->whereBetween('created_at', [$from, $to])
            ->select('module', 'origin', 'destination', DB::raw('COUNT(*) as total'))
            ->groupBy('module', 'origin', 'destination')->orderByDesc('total')->limit(8)->get();

        $agentNames = $this->agentNames();
        $topAgents = $bookings->whereNotNull('agent_id')->groupBy('agent_id')->map(fn ($g, $id) => [
            'name'     => $agentNames[$id] ?? ('Agent #' . $id),
            'bookings' => $g->count(),
            'revenue'  => $g->where('status', 'confirmed')->sum('base_amount'),
        ])->sortByDesc('revenue')->take(5)->values();

        $recent = DB::table('activity_logs')->orderByDesc('id')->limit(10)->get();

        return $this->page('overview', compact('kpis', 'byModule', 'topRoutes', 'topAgents', 'recent'), $from, $to);
    }

    public function agents(Request $request)
    {
        [$from, $to] = $this->range($request);
        $bookings = $this->bookingRows($from, $to)->whereNotNull('agent_id')->groupBy('agent_id');
        $wallets = DB::table('agent_wallets')->get()->keyBy('agent_id');
        $q = trim((string) $request->query('q'));

        $rows = User::agents()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('first_name', 'like', "%$q%")->orWhere('last_name', 'like', "%$q%")
                ->orWhere('company_name', 'like', "%$q%")->orWhere('email', 'like', "%$q%")->orWhere('agent_code', 'like', "%$q%")))
            ->when($request->filled('status'), fn ($w) => $w->where('approval_status', $request->query('status')))
            ->orderBy('first_name')->get()
            ->map(function ($a) use ($bookings, $wallets) {
                $b = $bookings->get($a->id, collect());
                $w = $wallets->get($a->id);
                return [
                    'id'         => $a->id,
                    'name'       => trim($a->first_name . ' ' . $a->last_name),
                    'company'    => $a->company_name,
                    'code'       => $a->agent_code,
                    'email'      => $a->email,
                    'status'     => $a->approval_status ?: $a->status,
                    'bookings'   => $b->count(),
                    'confirmed'  => $b->where('status', 'confirmed')->count(),
                    'cancelled'  => $b->where('status', 'cancelled')->count(),
                    'revenue'    => $b->where('status', 'confirmed')->sum('base_amount'),
                    'wallet'     => $w ? (float) $w->balance : null,
                    'wallet_cur' => $w->currency ?? null,
                    'last'       => $b->max('created_at'),
                    'joined'     => $a->created_at,
                ];
            })->sortByDesc('revenue')->values();

        if ($request->query('export') === 'csv') {
            return $this->csv('agent-report', ['Agent', 'Company', 'Code', 'Email', 'Status', 'Bookings', 'Confirmed', 'Cancelled', 'Revenue (' . $this->base() . ')', 'Wallet', 'Last booking', 'Joined'],
                $rows->map(fn ($r) => [$r['name'], $r['company'], $r['code'], $r['email'], $r['status'], $r['bookings'], $r['confirmed'], $r['cancelled'],
                    number_format($r['revenue'], 2, '.', ''), $r['wallet'] !== null ? $r['wallet_cur'] . ' ' . number_format($r['wallet'], 2, '.', '') : '', optional($r['last'])->format('Y-m-d H:i'), optional($r['joined'])->format('Y-m-d')]));
        }

        $totals = ['agents' => $rows->count(), 'active' => $rows->where('bookings', '>', 0)->count(), 'bookings' => $rows->sum('bookings'), 'revenue' => $rows->sum('revenue')];
        $rows = $this->paginate($rows, $request);
        return $this->page('agents', compact('rows', 'totals'), $from, $to);
    }

    public function searchLogs(Request $request)
    {
        [$from, $to] = $this->range($request);
        $q = trim((string) $request->query('q'));
        $query = DB::table('search_logs as s')->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->whereBetween('s.created_at', [$from, $to])
            ->when($request->filled('module'), fn ($w) => $w->where('s.module', $request->query('module')))
            ->when($request->filled('user_type'), fn ($w) => $w->where('s.user_type', $request->query('user_type')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('s.origin', 'like', "%$q%")->orWhere('s.destination', 'like', "%$q%")
                ->orWhere('s.ip_address', 'like', "%$q%")->orWhere('u.email', 'like', "%$q%")))
            ->select('s.*', 'u.first_name', 'u.last_name', 'u.email')
            ->orderByDesc('s.id');

        if ($request->query('export') === 'csv') {
            return $this->csv('search-logs', ['Date', 'Module', 'From', 'To', 'Depart / Check-in', 'Return / Check-out', 'Trip', 'Cabin', 'Adults', 'Children', 'Infants', 'User', 'User type', 'IP'],
                $query->limit(20000)->get()->map(fn ($r) => [$r->created_at, $r->module, $r->origin, $r->destination, $r->date_from, $r->date_to, $r->trip_type, $r->cabin,
                    $r->adults, $r->children, $r->infants, trim($r->first_name . ' ' . $r->last_name) ?: ($r->email ?? 'Guest'), $r->user_type, $r->ip_address]));
        }

        $base = DB::table('search_logs')->whereBetween('created_at', [$from, $to]);
        $summary = [
            'total'  => (clone $base)->count(),
            'flight' => (clone $base)->where('module', 'flight')->count(),
            'hotel'  => (clone $base)->where('module', 'hotel')->count(),
            'umrah'  => (clone $base)->where('module', 'umrah')->count(),
            'guests' => (clone $base)->where('user_type', 'guest')->count(),
        ];
        $topRoutes = (clone $base)->select('module', 'origin', 'destination', DB::raw('COUNT(*) as total'))
            ->groupBy('module', 'origin', 'destination')->orderByDesc('total')->limit(6)->get();
        $rows = $query->paginate(self::PER_PAGE)->withQueryString();
        return $this->page('search-logs', compact('rows', 'summary', 'topRoutes'), $from, $to);
    }

    public function bookingLogs(Request $request)
    {
        return $this->logPage($request, ['booking'], 'booking-logs');
    }

    public function activityLogs(Request $request)
    {
        return $this->logPage($request, ['auth', 'admin', 'user'], 'activity-logs');
    }

    public function bookings(Request $request)
    {
        [$from, $to] = $this->range($request);
        $all = $this->bookingRows($from, $to);
        $q = strtolower(trim((string) $request->query('q')));
        $rows = $all
            ->when($request->filled('type'), fn ($c) => $c->where('type', $request->query('type')))
            ->when($request->filled('status'), fn ($c) => $c->where('status', $request->query('status')))
            ->when($request->filled('payment'), fn ($c) => $c->where('payment', $request->query('payment')))
            ->when($request->filled('via'), fn ($c) => $request->query('via') === 'agent' ? $c->whereNotNull('agent_id') : $c->whereNull('agent_id'))
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => str_contains(strtolower($r['ref'] . ' ' . $r['customer'] . ' ' . $r['email'] . ' ' . $r['supplier'] . ' ' . $r['pnr']), $q)))
            ->sortByDesc('created_at')->values();

        $agentNames = $this->agentNames();
        if ($request->query('export') === 'csv') {
            return $this->csv('booking-report', ['Date', 'Type', 'Reference', 'PNR', 'Customer', 'Email', 'Agent', 'Supplier', 'Status', 'Payment', 'Gateway', 'Amount', 'Currency', 'Amount (' . $this->base() . ')'],
                $rows->map(fn ($r) => [$r['created_at']->format('Y-m-d H:i'), $r['type'], $r['ref'], $r['pnr'], $r['customer'], $r['email'], $r['agent_id'] ? ($agentNames[$r['agent_id']] ?? $r['agent_id']) : '',
                    $r['supplier'], $r['status'], $r['payment'], $r['gateway'], number_format($r['amount'], 2, '.', ''), $r['currency'], number_format($r['base_amount'], 2, '.', '')]));
        }

        $summary = [
            'total'     => $rows->count(),
            'confirmed' => $rows->where('status', 'confirmed')->count(),
            'pending'   => $rows->where('status', 'pending')->count(),
            'cancelled' => $rows->where('status', 'cancelled')->count(),
            'paid'      => $rows->where('payment', 'paid')->count(),
            'revenue'   => $rows->where('status', 'confirmed')->sum('base_amount'),
            'value'     => $rows->sum('base_amount'),
        ];
        $bySupplier = $rows->groupBy(fn ($r) => $r['supplier'] ?: '—')->map(fn ($g, $k) => ['name' => $k, 'count' => $g->count(), 'revenue' => $g->where('status', 'confirmed')->sum('base_amount')])->sortByDesc('count')->take(6)->values();
        $byGateway = $rows->where('payment', 'paid')->groupBy(fn ($r) => $r['gateway'] ?: '—')->map(fn ($g, $k) => ['name' => $k, 'count' => $g->count(), 'amount' => $g->sum('base_amount')])->sortByDesc('amount')->take(6)->values();
        $rows = $this->paginate($rows, $request);
        return $this->page('bookings', compact('rows', 'summary', 'bySupplier', 'byGateway', 'agentNames'), $from, $to);
    }

    public function users(Request $request)
    {
        [$from, $to] = $this->range($request);
        $type = $request->query('type', 'customer');
        $bookings = $this->bookingRows($from, $to);
        $byUser = $bookings->whereNotNull('user_id')->groupBy('user_id');
        $byAgent = $bookings->whereNotNull('agent_id')->groupBy('agent_id');
        $q = trim((string) $request->query('q'));

        $users = User::query()
            ->when($type === 'agent', fn ($w) => $w->agents(), fn ($w) => $w->customers())
            ->when($request->query('joined') === 'range', fn ($w) => $w->whereBetween('created_at', [$from, $to]))
            ->when($request->filled('status'), fn ($w) => $w->where('status', $request->query('status')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('first_name', 'like', "%$q%")->orWhere('last_name', 'like', "%$q%")
                ->orWhere('email', 'like', "%$q%")->orWhere('phone', 'like', "%$q%")))
            ->orderByDesc('created_at')->get()
            ->map(function ($u) use ($byUser, $byAgent, $type) {
                $b = ($type === 'agent' ? $byAgent : $byUser)->get($u->id, collect());
                return [
                    'id' => $u->id, 'name' => trim($u->first_name . ' ' . $u->last_name), 'email' => $u->email, 'phone' => $u->phone,
                    'country' => $u->country, 'status' => $u->status, 'tier' => $u->customer_tier,
                    'bookings' => $b->count(), 'confirmed' => $b->where('status', 'confirmed')->count(),
                    'spent' => $b->where('status', 'confirmed')->sum('base_amount'),
                    'joined' => $u->created_at, 'last_activity' => $u->last_activity,
                ];
            });

        if ($request->query('export') === 'csv') {
            return $this->csv('user-report-' . $type, ['Name', 'Email', 'Phone', 'Country', 'Status', 'Bookings', 'Confirmed', 'Spent (' . $this->base() . ')', 'Joined', 'Last activity'],
                $users->map(fn ($r) => [$r['name'], $r['email'], $r['phone'], $r['country'], $r['status'], $r['bookings'], $r['confirmed'], number_format($r['spent'], 2, '.', ''),
                    optional($r['joined'])->format('Y-m-d'), $r['last_activity'] ? Carbon::parse($r['last_activity'])->format('Y-m-d H:i') : '']));
        }

        $summary = [
            'customers'     => User::customers()->count(),
            'agents'        => User::agents()->count(),
            'new_customers' => User::customers()->whereBetween('created_at', [$from, $to])->count(),
            'new_agents'    => User::agents()->whereBetween('created_at', [$from, $to])->count(),
            'booked'        => $users->where('bookings', '>', 0)->count(),
            'listed'        => $users->count(),
        ];
        $rows = $this->paginate($users->sortByDesc('spent')->values(), $request);
        return $this->page('users', compact('rows', 'summary', 'type'), $from, $to);
    }

    public function transactions(Request $request)
    {
        [$from, $to] = $this->range($request);
        $agentNames = $this->agentNames();

        // agent wallet movements + online booking payments (gateway), newest first
        $wallet = $this->walletRows($from, $to)->map(fn ($t) => $t + ['source' => 'wallet', 'who' => $agentNames[$t['agent_id']] ?? ('Agent #' . $t['agent_id'])]);
        $payments = $this->bookingRows($from, $to)->where('payment', 'paid')->filter(fn ($b) => $b['gateway'] && $b['gateway'] !== 'agent_wallet')
            ->map(fn ($b) => [
                'source' => 'gateway', 'created_at' => $b['created_at'], 'type' => 'credit', 'amount' => $b['amount'], 'currency' => $b['currency'],
                'base_amount' => $b['base_amount'], 'reference' => $b['txn'] ?: $b['ref'], 'method' => $b['gateway'], 'status' => $b['payment'],
                'note' => ucfirst($b['type']) . ' booking ' . $b['ref'], 'agent_id' => $b['agent_id'], 'who' => $b['customer'] ?: $b['email'],
                'balance_after' => null,
            ]);
        $rows = $wallet->concat($payments)
            ->when($request->filled('source'), fn ($c) => $c->where('source', $request->query('source')))
            ->when($request->filled('direction'), fn ($c) => $c->where('type', $request->query('direction')))
            ->when($request->filled('agent'), fn ($c) => $c->where('agent_id', (int) $request->query('agent')))
            ->sortByDesc('created_at')->values();

        if ($request->query('export') === 'csv') {
            return $this->csv('transaction-report', ['Date', 'Source', 'Type', 'Agent / Customer', 'Reference', 'Method', 'Note', 'Amount', 'Currency', 'Amount (' . $this->base() . ')', 'Balance after', 'Status'],
                $rows->map(fn ($r) => [$r['created_at']->format('Y-m-d H:i'), $r['source'], $r['type'], $r['who'], $r['reference'], $r['method'], $r['note'],
                    number_format($r['amount'], 2, '.', ''), $r['currency'], number_format($r['base_amount'], 2, '.', ''), $r['balance_after'], $r['status']]));
        }

        $summary = [
            'count'    => $rows->count(),
            'credit'   => $rows->where('type', 'credit')->sum('base_amount'),
            'debit'    => $rows->where('type', 'debit')->sum('base_amount'),
            'gateway'  => $rows->where('source', 'gateway')->sum('base_amount'),
            'topups'   => $rows->where('source', 'wallet')->where('type', 'credit')->sum('base_amount'),
            'pending_topups' => DB::table('agent_topup_requests')->where('status', 'pending')->count(),
        ];
        $agents = $agentNames;
        $rows = $this->paginate($rows, $request);
        return $this->page('transactions', compact('rows', 'summary', 'agents'), $from, $to);
    }

    // ───────────────────────────── shared ─────────────────────────────

    private function logPage(Request $request, array $categories, string $view)
    {
        [$from, $to] = $this->range($request);
        $q = trim((string) $request->query('q'));
        $query = DB::table('activity_logs')->whereIn('category', $categories)->whereBetween('created_at', [$from, $to])
            ->when($request->filled('category'), fn ($w) => $w->where('category', $request->query('category')))
            ->when($request->filled('action'), fn ($w) => $w->where('action', $request->query('action')))
            ->when($request->filled('subject_type'), fn ($w) => $w->where('subject_type', $request->query('subject_type')))
            ->when($request->filled('user_type'), fn ($w) => $w->where('user_type', $request->query('user_type')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('description', 'like', "%$q%")->orWhere('subject_ref', 'like', "%$q%")
                ->orWhere('user_name', 'like', "%$q%")->orWhere('ip_address', 'like', "%$q%")))
            ->orderByDesc('id');

        if ($request->query('export') === 'csv') {
            return $this->csv($view, ['Date', 'Category', 'Action', 'Description', 'Subject', 'Reference', 'User', 'User type', 'IP'],
                $query->limit(20000)->get()->map(fn ($r) => [$r->created_at, $r->category, $r->action, $r->description, $r->subject_type, $r->subject_ref, $r->user_name ?: 'Guest / system', $r->user_type, $r->ip_address]));
        }

        $actions = DB::table('activity_logs')->whereIn('category', $categories)->whereBetween('created_at', [$from, $to])
            ->select('action', DB::raw('COUNT(*) as total'))->groupBy('action')->orderByDesc('total')->pluck('total', 'action');
        $rows = $query->paginate(self::PER_PAGE)->withQueryString();
        return $this->page($view, compact('rows', 'actions', 'categories'), $from, $to);
    }

    /** All bookings of every module created in the range, as plain rows (amounts also in the default currency). */
    private function bookingRows(Carbon $from, Carbon $to): Collection
    {
        $rows = collect();
        foreach (self::MODELS as $type => $model) {
            $model::query()->whereBetween('created_at', [$from, $to])->get()->each(function ($b) use ($type, &$rows) {
                $u = $this->json($b->booking_user_data);
                $amount = (float) str_replace([',', ' '], '', (string) ($b->booking_fare_base ?? $b->total_price ?? $b->booking_total_price ?? 0));
                $currency = strtoupper((string) ($b->booking_currency_origin ?: 'USD'));
                $rows->push([
                    'type'        => $type,
                    'id'          => $b->id,
                    'ref'         => (string) $b->booking_code_ref,
                    'pnr'         => (string) ($b->booking_air_pnr ?? $b->booking_hotel_pnr ?? $b->booking_pnr ?? ''),
                    'created_at'  => $b->created_at,
                    'customer'    => trim(($u['first_name'] ?? $b->user_first_name ?? '') . ' ' . ($u['last_name'] ?? $b->user_last_name ?? '')),
                    'email'       => $u['user_email'] ?? $u['email'] ?? $b->user_email ?? '',
                    'user_id'     => $b->user_id,
                    'agent_id'    => $b->agent_id ?: null,
                    'supplier'    => (string) $b->booking_supplier_name,
                    'status'      => strtolower((string) $b->booking_status_flag) ?: 'pending',
                    'payment'     => strtolower((string) $b->booking_payment_state) ?: 'unpaid',
                    'gateway'     => (string) $b->booking_payment_gateway,
                    'txn'         => (string) $b->booking_txn_id,
                    'amount'      => $amount,
                    'currency'    => $currency,
                    'base_amount' => $this->toBase($amount, $currency),
                ]);
            });
        }
        return $rows;
    }

    private function walletRows(Carbon $from, Carbon $to): Collection
    {
        return DB::table('agent_wallet_transactions')->whereBetween('created_at', [$from, $to])->orderByDesc('id')->get()
            ->map(fn ($t) => [
                'created_at' => Carbon::parse($t->created_at), 'type' => strtolower((string) $t->type), 'amount' => (float) $t->amount,
                'currency' => strtoupper((string) ($t->currency ?: 'USD')), 'base_amount' => $this->toBase((float) $t->amount, strtoupper((string) ($t->currency ?: 'USD'))),
                'reference' => $t->reference ?: ($t->booking_type ? ucfirst($t->booking_type) . ' #' . $t->booking_id : ''), 'method' => $t->payment_method,
                'status' => $t->status, 'note' => $t->note, 'agent_id' => (int) $t->agent_id,
                'balance_after' => $t->balance_after !== null ? number_format((float) $t->balance_after, 2) . ' ' . $t->currency : null,
            ]);
    }

    private function range(Request $request): array
    {
        $preset = (string) $request->query('range', '30');
        if ($preset === 'custom' || $request->filled(['from', 'to'])) {
            try {
                $from = Carbon::parse($request->query('from'))->startOfDay();
                $to = Carbon::parse($request->query('to'))->endOfDay();
                return $from->gt($to) ? [$to->copy()->startOfDay(), $from->copy()->endOfDay()] : [$from, $to];
            } catch (\Throwable $e) {
                $preset = '30';
            }
        }
        if ($preset === 'all') return [Carbon::create(2000), now()->endOfDay()];
        $days = in_array($preset, ['1', '7', '30', '90', '365'], true) ? (int) $preset : 30;
        return [now()->subDays($days - 1)->startOfDay(), now()->endOfDay()];
    }

    private function page(string $view, array $data, Carbon $from, Carbon $to)
    {
        return view('admin-nova.reports.' . $view, $data + [
            'rangeFrom' => $from, 'rangeTo' => $to, 'baseCurrency' => $this->base(), 'reportKey' => $view,
        ]);
    }

    private function paginate(Collection $items, Request $request): LengthAwarePaginator
    {
        $page = max(1, (int) $request->query('page', 1));
        return (new LengthAwarePaginator($items->forPage($page, self::PER_PAGE)->values(), $items->count(), self::PER_PAGE, $page,
            ['path' => $request->url(), 'query' => $request->query()]));
    }

    private function csv(string $name, array $head, $rows)
    {
        $file = $name . '-' . now()->format('Y-m-d') . '.csv';
        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            fputcsv($out, $head);
            foreach ($rows as $r) {
                // a cell starting with = + - @ would run as a formula in Excel
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, (array) $r));
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private ?array $rates = null;
    private ?string $baseCur = null;

    private function base(): string
    {
        if ($this->baseCur === null) $this->loadRates();
        return $this->baseCur;
    }

    private function toBase(float $amount, string $currency): float
    {
        if ($this->rates === null) $this->loadRates();
        return $amount / ($this->rates[$currency] ?? 1.0) * ($this->rates[$this->baseCur] ?? 1.0);
    }

    private function loadRates(): void
    {
        $currencies = DB::table('currencies')->get();
        $this->baseCur = $currencies->firstWhere('currency_default', '1')->currency_name ?? 'USD';
        $this->rates = $currencies->pluck('currency_rate', 'currency_name')->map(fn ($r) => (float) $r ?: 1.0)->all();
    }

    private function agentNames(): array
    {
        return User::agents()->get(['id', 'first_name', 'last_name', 'company_name'])
            ->mapWithKeys(fn ($a) => [$a->id => trim($a->first_name . ' ' . $a->last_name) . ($a->company_name ? ' (' . $a->company_name . ')' : '')])->all();
    }

    private function json($v): array
    {
        while (is_string($v)) { $d = json_decode($v, true); if ($d === null) break; $v = $d; }
        return is_array($v) ? $v : [];
    }
}
