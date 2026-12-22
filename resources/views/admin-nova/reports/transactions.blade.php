@extends('admin-nova.layouts.app')

@section('title', 'Reports — Transactions')

@section('content')
<div class="tbp-bookings-page rp-page">
    @include('admin-nova.reports._head', [
        'title' => 'Transaction report', 'subtitle' => 'Agent wallet movements and online booking payments',
        'filters' => [
            'source' => ['Source', 'bi-diagram-3', ['' => 'All sources', 'wallet' => 'Agent wallet', 'gateway' => 'Payment gateway']],
            'direction' => ['Type', 'bi-arrow-down-up', ['' => 'Credit & debit', 'credit' => 'Credit (money in)', 'debit' => 'Debit (money out)']],
            'agent' => ['Agent', 'bi-briefcase', ['' => 'All agents'] + $agents],
        ],
    ])

    @include('admin-nova.reports._kpis', ['kpis' => [
        ['label' => 'Transactions', 'icon' => 'bi-receipt', 'value' => number_format($summary['count'])],
        ['label' => 'Credits', 'icon' => 'bi-arrow-down-circle', 'value' => $baseCurrency . ' ' . number_format($summary['credit'], 2)],
        ['label' => 'Debits', 'icon' => 'bi-arrow-up-circle', 'value' => $baseCurrency . ' ' . number_format($summary['debit'], 2)],
        ['label' => 'Gateway payments', 'icon' => 'bi-credit-card', 'value' => $baseCurrency . ' ' . number_format($summary['gateway'], 2)],
        ['label' => 'Wallet top-ups', 'icon' => 'bi-wallet2', 'value' => $baseCurrency . ' ' . number_format($summary['topups'], 2), 'note' => number_format($summary['pending_topups']) . ' request(s) pending'],
    ]])

    <section class="tbp-bookings-card">
        <div class="tbp-bookings-list-head"><h2>Transactions <span>{{ number_format($rows->total()) }} total</span></h2></div>
        <div class="tbp-bookings-table-wrap">
            <table class="tbp-bookings-table">
                <thead><tr><th>Date</th><th>Source</th><th>Agent / customer</th><th>Reference</th><th>Method</th><th class="rp-num">Amount</th><th class="rp-num">{{ $baseCurrency }}</th><th>Balance after</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($rows as $r)
                    <tr>
                        <td>{{ $r['created_at']->format('M j, Y H:i') }}</td>
                        <td><span class="rp-action {{ $r['type'] === 'credit' ? 'is-green' : 'is-red' }}"><i class="bi {{ $r['type'] === 'credit' ? 'bi-arrow-down-circle' : 'bi-arrow-up-circle' }}"></i> {{ ucfirst($r['type']) }}</span>
                            <small class="rp-sub">{{ $r['source'] === 'wallet' ? 'Agent wallet' : 'Payment gateway' }}</small></td>
                        <td>{{ $r['who'] ?: '—' }}</td>
                        <td><span class="rp-mono">{{ $r['reference'] ?: '—' }}</span>@if($r['note'])<small class="rp-sub rp-wrap">{{ $r['note'] }}</small>@endif</td>
                        <td>{{ $r['method'] ? ucwords(str_replace('_', ' ', $r['method'])) : '—' }}</td>
                        <td class="rp-num {{ $r['type'] === 'credit' ? 'rp-in' : 'rp-out' }}">{{ $r['type'] === 'credit' ? '+' : '−' }} {{ $r['currency'] }} {{ number_format($r['amount'], 2) }}</td>
                        <td class="rp-num"><b>{{ number_format($r['base_amount'], 2) }}</b></td>
                        <td>{{ $r['balance_after'] ?: '—' }}</td>
                        <td><span class="tbp-bookings-status is-{{ in_array($r['status'], ['completed', 'paid'], true) ? 'confirmed' : ($r['status'] === 'failed' ? 'cancelled' : 'pending') }}">{{ ucfirst($r['status'] ?: '—') }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="rp-empty">No transactions in this period.</td></tr>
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
