{{-- KPI cards. Expects $kpis = [['label', 'icon', 'value', optional 'note']]. --}}
<div class="rp-kpis">
    @foreach($kpis as $k)
        <div class="rp-kpi">
            <span class="rp-kpi-icon"><i class="bi {{ $k['icon'] }}"></i></span>
            <div>
                <small>{{ $k['label'] }}</small>
                <strong>{{ $k['value'] }}</strong>
                @if(!empty($k['note']))<em>{{ $k['note'] }}</em>@endif
            </div>
        </div>
    @endforeach
</div>
