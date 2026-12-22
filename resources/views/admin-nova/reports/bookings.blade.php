@extends('admin-nova.layouts.app')

@section('title', 'Reports — Bookings')

@section('content')
<div class="tbp-bookings-page rp-page">
    @include('admin-nova.reports._head', [
        'title' => 'Booking report', 'subtitle' => 'Bookings, revenue, suppliers and payment gateways',
        'filters' => [
            'type' => ['Service', 'bi-grid', ['' => 'All services', 'flight' => 'Flights', 'hotel' => 'Hotels', 'tour' => 'Tours', 'umrah' => 'Umrah']],
            'status' => ['Status', 'bi-activity', ['' => 'All statuses', 'confirmed' => 'Confirmed', 'pending' => 'Pending', 'cancelled' => 'Cancelled']],
            'payment' => ['Payment', 'bi-credit-card', ['' => 'All payments', 'paid' => 'Paid', 'unpaid' => 'Unpaid', 'refunded' => 'Refunded']],
            'via' => ['Booked by', 'bi-person', ['' => 'Everyone', 'agent' => 'Agents (B2B)', 'customer' => 'Customers / guests (B2C)']],
        ],
        'searchPlaceholder' => 'Reference, PNR, customer, supplier…',
    ])

    @include('admin-nova.reports._kpis', ['kpis' => [
        ['label' => 'Bookings', 'icon' => 'bi-journal-text', 'value' => number_format($summary['total'])],
        ['label' => 'Confirmed', 'icon' => 'bi-check-circle', 'value' => number_format($summary['confirmed'])],
        ['label' => 'Pending', 'icon' => 'bi-hourglass-split', 'value' => number_format($summary['pending'])],
        ['label' => 'Cancelled', 'icon' => 'bi-x-octagon', 'value' => number_format($summary['cancelled'])],
        ['label' => 'Revenue (confirmed)', 'icon' => 'bi-cash-stack', 'value' => $baseCurrency . ' ' . number_format($summary['revenue'], 2), 'note' => 'Total value ' . $baseCurrency . ' ' . number_format($summary['value'], 2)],
    ]])

    <div class="rp-grid">
        <section class="tbp-bookings-card">
            <div class="tbp-bookings-list-head"><h2>By supplier</h2></div>
            <ul class="rp-rank">
                @forelse($bySupplier as $i => $s)
                    <li><span class="rp-rank-no">{{ $i + 1 }}</span><span class="rp-rank-name">{{ $s['name'] }}<small>{{ $s['count'] }} booking{{ $s['count'] == 1 ? '' : 's' }}</small></span><b>{{ $baseCurrency }} {{ number_format($s['revenue'], 2) }}</b></li>
                @empty
                    <li class="rp-empty">No bookings.</li>
                @endforelse
            </ul>
        </section>
        <section class="tbp-bookings-card">
            <div class="tbp-bookings-list-head"><h2>Paid by gateway</h2></div>
            <ul class="rp-rank">
                @forelse($byGateway as $i => $g)
                    <li><span class="rp-rank-no">{{ $i + 1 }}</span><span class="rp-rank-name">{{ ucwords(str_replace('_', ' ', $g['name'])) }}<small>{{ $g['count'] }} payment{{ $g['count'] == 1 ? '' : 's' }}</small></span><b>{{ $baseCurrency }} {{ number_format($g['amount'], 2) }}</b></li>
                @empty
                    <li class="rp-empty">No paid bookings.</li>
                @endforelse
            </ul>
        </section>
    </div>

    <section class="tbp-bookings-card">
        <div class="tbp-bookings-list-head"><h2>Bookings <span>{{ number_format($rows->total()) }} total</span></h2></div>
        <div class="tbp-bookings-table-wrap">
            <table class="tbp-bookings-table">
                <thead><tr><th>Date</th><th>Booking</th><th>Customer</th><th>Agent</th><th>Supplier</th><th>Status</th><th class="rp-num">Amount</th><th class="rp-num">{{ $baseCurrency }}</th></tr></thead>
                <tbody>
                @forelse($rows as $r)
                    <tr>
                        <td>{{ $r['created_at']->format('M j, Y H:i') }}</td>
                        <td><span class="tbp-bookings-type is-{{ $r['type'] }}">{{ ucfirst($r['type']) }}</span>
                            <a href="{{ route('admin.bookings.edit', [$r['type'], $r['id']]) }}" class="rp-link rp-mono rp-sub">{{ $r['ref'] }}</a>
                            @if($r['pnr'])<small class="rp-sub">PNR {{ $r['pnr'] }}</small>@endif</td>
                        <td>{{ $r['customer'] ?: '—' }}<small class="rp-sub">{{ $r['email'] }}</small></td>
                        <td>{{ $r['agent_id'] ? ($agentNames[$r['agent_id']] ?? 'Agent #' . $r['agent_id']) : 'B2C' }}</td>
                        <td>{{ $r['supplier'] ?: '—' }}</td>
                        <td><span class="tbp-bookings-status is-{{ $r['status'] }}">{{ ucfirst($r['status']) }}</span>
                            <small class="rp-sub tbp-bookings-payment is-{{ $r['payment'] }}">{{ ucfirst($r['payment']) }}{{ $r['gateway'] ? ' · ' . ucwords(str_replace('_', ' ', $r['gateway'])) : '' }}</small></td>
                        <td class="rp-num">{{ $r['currency'] }} {{ number_format($r['amount'], 2) }}</td>
                        <td class="rp-num"><b>{{ number_format($r['base_amount'], 2) }}</b></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="rp-empty">No bookings in this period.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin-nova.partials._tbp-pagination', ['paginator' => $rows])
    </section>
</div>
@endsection

@push('scripts')
    @include('admin-nova.reports._scripts')
@endpush
