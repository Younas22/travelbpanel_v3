{{-- Activity / booking log table. Expects $rows (paginated activity_logs), $actions (action => count), $listTitle. --}}
@php
    $actIcon = [
        'created' => 'bi-plus-circle', 'paid' => 'bi-credit-card', 'confirmed' => 'bi-check-circle', 'ticketed' => 'bi-ticket-perforated',
        'cancelled' => 'bi-x-octagon', 'refunded' => 'bi-arrow-counterclockwise', 'pnr_created' => 'bi-upc', 'status_changed' => 'bi-arrow-left-right',
        'deleted' => 'bi-trash', 'updated' => 'bi-pencil', 'login' => 'bi-box-arrow-in-right', 'logout' => 'bi-box-arrow-right',
        'login_failed' => 'bi-shield-exclamation', 'registered' => 'bi-person-plus',
    ];
    $actTone = ['cancelled' => 'is-red', 'deleted' => 'is-red', 'login_failed' => 'is-red', 'refunded' => 'is-amber',
        'confirmed' => 'is-green', 'ticketed' => 'is-green', 'paid' => 'is-green', 'login' => 'is-green', 'registered' => 'is-green'];
@endphp

@if($actions->isNotEmpty())
    <div class="rp-chips">
        @foreach($actions as $a => $n)
            <a href="{{ request()->fullUrlWithQuery(['action' => request('action') === $a ? null : $a, 'page' => null]) }}" class="rp-chip {{ request('action') === $a ? 'is-active' : '' }}">
                <i class="bi {{ $actIcon[$a] ?? 'bi-dot' }}"></i> {{ ucwords(str_replace('_', ' ', $a)) }} <b>{{ number_format($n) }}</b></a>
        @endforeach
    </div>
@endif

<section class="tbp-bookings-card">
    <div class="tbp-bookings-list-head"><h2>{{ $listTitle }} <span>{{ number_format($rows->total()) }} total</span></h2></div>
    <div class="tbp-bookings-table-wrap">
        <table class="tbp-bookings-table">
            <thead><tr><th>Date</th><th>Action</th><th>Description</th><th>Reference</th><th>By</th><th>IP</th></tr></thead>
            <tbody>
            @forelse($rows as $r)
                @php $props = json_decode($r->properties ?? '', true) ?: []; @endphp
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('M j, Y H:i:s') }}</td>
                    <td><span class="rp-action {{ $actTone[$r->action] ?? '' }}"><i class="bi {{ $actIcon[$r->action] ?? 'bi-dot' }}"></i> {{ ucwords(str_replace('_', ' ', $r->action)) }}</span>
                        <small class="rp-sub">{{ ucfirst($r->category) }}{{ $r->subject_type && $r->subject_type !== 'route' ? ' · ' . ucfirst($r->subject_type) : '' }}</small></td>
                    <td class="rp-wrap">{{ $r->description }}
                        @if(!empty($props['url']))<small class="rp-sub rp-mono">/{{ $props['url'] }}</small>@endif</td>
                    <td>
                        @if($r->category === 'booking' && $r->subject_type && $r->subject_id && $r->action !== 'deleted')
                            <a href="{{ route('admin.bookings.edit', [$r->subject_type, $r->subject_id]) }}" class="rp-link rp-mono">{{ $r->subject_ref }}</a>
                        @else
                            <span class="rp-mono">{{ $r->subject_ref ?: '—' }}</span>
                        @endif
                    </td>
                    <td>{{ $r->user_name ?: ($r->user_type === 'system' ? 'System' : 'Guest') }}<small class="rp-sub">{{ ucfirst($r->user_type ?: 'guest') }}</small></td>
                    <td class="rp-mono">{{ $r->ip_address ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="rp-empty">Nothing logged in this period. Entries are recorded from now on.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('admin-nova.partials._tbp-pagination', ['paginator' => $rows])
</section>
