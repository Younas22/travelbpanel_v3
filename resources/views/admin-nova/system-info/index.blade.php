@extends('admin-nova.layouts.app')

@section('title', 'System info')

@section('content')
@php
    // a row value is either plain text or [text, 'ok' | 'warn' | 'bad']
    $val = fn ($v) => is_array($v) ? $v : [$v, null];
    $missing = collect($critical)->where('loaded', false)->count();
    $notWritable = collect($permissions)->filter(fn ($p) => $p['needs'] && (!$p['exists'] || !$p['writable']))->count();
    $iniWarn = collect($phpConfig)->where('ok', false)->count();
    $sections = [
        'si-app' => 'Application', 'si-server' => 'Server', 'si-php-config' => 'PHP configuration', 'si-critical' => 'Critical extensions',
        'si-extensions' => 'All extensions', 'si-db' => 'Database', 'si-disk' => 'Disk space', 'si-perms' => 'Permissions', 'si-phpinfo' => 'PHP information',
    ];
@endphp
<div class="tbp-bookings-page rp-page si-page">
    <div class="tbp-bookings-top">
        <div class="tbp-bookings-title">
            <h1>System info</h1>
            <p>Application, server, PHP, database and storage details of this installation (read-only)</p>
        </div>
        <button type="button" class="tbp-bookings-btn" data-si-copy><i class="bi bi-clipboard"></i> <span>Copy report</span></button>
    </div>

    {{-- health summary --}}
    <div class="rp-kpis">
        <div class="rp-kpi"><span class="rp-kpi-icon"><i class="bi bi-filetype-php"></i></span><div><small>PHP</small><strong>{{ PHP_VERSION }}</strong><em>Laravel {{ app()->version() }}</em></div></div>
        <div class="rp-kpi"><span class="rp-kpi-icon {{ $missing ? 'is-bad' : 'is-ok' }}"><i class="bi bi-puzzle"></i></span><div><small>Critical extensions</small><strong>{{ $missing ? $missing . ' missing' : 'All loaded' }}</strong><em>{{ count($critical) - $missing }} / {{ count($critical) }} loaded</em></div></div>
        <div class="rp-kpi"><span class="rp-kpi-icon {{ $notWritable ? 'is-bad' : 'is-ok' }}"><i class="bi bi-folder-check"></i></span><div><small>Directory permissions</small><strong>{{ $notWritable ? $notWritable . ' not writable' : 'All writable' }}</strong></div></div>
        <div class="rp-kpi"><span class="rp-kpi-icon {{ $disk['percent'] > 90 ? 'is-bad' : ($disk['percent'] > 75 ? 'is-warn' : 'is-ok') }}"><i class="bi bi-hdd"></i></span><div><small>Disk used</small><strong>{{ $disk['percent'] }}%</strong><em>{{ $disk['free'] }} free of {{ $disk['total'] }}</em></div></div>
        <div class="rp-kpi"><span class="rp-kpi-icon {{ $iniWarn ? 'is-warn' : 'is-ok' }}"><i class="bi bi-sliders"></i></span><div><small>PHP settings</small><strong>{{ $iniWarn ? $iniWarn . ' to review' : 'All good' }}</strong></div></div>
        <div class="rp-kpi"><span class="rp-kpi-icon {{ !empty($database['ok']) ? 'is-ok' : 'is-bad' }}"><i class="bi bi-database"></i></span><div><small>Database</small><strong>{{ !empty($database['ok']) ? $database['rows']['Database size'] : 'Not reachable' }}</strong><em>{{ !empty($database['ok']) ? $database['rows']['Tables'] . ' tables' : '' }}</em></div></div>
    </div>

    <nav class="rp-tabs si-jump" aria-label="Sections">
        @foreach($sections as $id => $label)<a href="#{{ $id }}" class="rp-tab">{{ $label }}</a>@endforeach
    </nav>

    <div class="rp-grid" data-si-report>
        {{-- Application --}}
        <section class="tbp-bookings-card" id="si-app">
            <div class="tbp-bookings-list-head"><h2><i class="bi bi-app-indicator"></i> Application</h2></div>
            <dl class="si-list">
                @foreach($app as $k => $v) @php [$t, $s] = $val($v); @endphp
                    <div><dt>{{ $k }}</dt><dd class="{{ $s ? 'is-' . $s : '' }}">{{ $t }}</dd></div>
                @endforeach
            </dl>
        </section>

        {{-- Server --}}
        <section class="tbp-bookings-card" id="si-server">
            <div class="tbp-bookings-list-head"><h2><i class="bi bi-server"></i> Server information</h2></div>
            <dl class="si-list">
                @foreach($server as $k => $v) @php [$t, $s] = $val($v); @endphp
                    <div><dt>{{ $k }}</dt><dd class="{{ $s ? 'is-' . $s : '' }}">{{ $t }}</dd></div>
                @endforeach
            </dl>
        </section>

        {{-- PHP configuration --}}
        <section class="tbp-bookings-card rp-span-2" id="si-php-config">
            <div class="tbp-bookings-list-head"><h2><i class="bi bi-sliders"></i> PHP configuration</h2></div>
            <div class="tbp-bookings-table-wrap">
                <table class="tbp-bookings-table">
                    <thead><tr><th>Setting</th><th>Current value</th><th>Recommended</th><th>Note</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach($phpConfig as $k => $r)
                        <tr>
                            <td class="rp-mono"><b>{{ $k }}</b></td>
                            <td class="rp-wrap">{{ $r['value'] }}</td>
                            <td>{{ $r['min'] !== null ? '≥ ' . $r['min'] : '—' }}</td>
                            <td class="rp-wrap">{{ $r['why'] ?: '' }}</td>
                            <td><span class="si-badge {{ $r['ok'] ? 'is-ok' : 'is-warn' }}"><i class="bi {{ $r['ok'] ? 'bi-check-circle' : 'bi-exclamation-triangle' }}"></i> {{ $r['ok'] ? 'OK' : 'Review' }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Critical extensions --}}
        <section class="tbp-bookings-card rp-span-2" id="si-critical">
            <div class="tbp-bookings-list-head"><h2><i class="bi bi-puzzle"></i> Critical PHP extensions</h2></div>
            <div class="si-ext-grid">
                @foreach($critical as $ext => $c)
                    <div class="si-ext {{ $c['loaded'] ? 'is-ok' : 'is-bad' }}">
                        <i class="bi {{ $c['loaded'] ? 'bi-check-circle-fill' : 'bi-x-circle-fill' }}"></i>
                        <div><b>{{ $ext }}</b> @if($c['version'])<small class="rp-mono">{{ $c['version'] }}</small>@endif<span>{{ $c['loaded'] ? $c['why'] : 'Missing — ' . $c['why'] }}</span></div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- All extensions --}}
        <section class="tbp-bookings-card rp-span-2" id="si-extensions">
            <div class="tbp-bookings-list-head"><h2><i class="bi bi-grid-3x3-gap"></i> All PHP extensions <span>{{ count($extensions) }} loaded</span></h2>
                <label class="tbp-bookings-field si-filter"><span class="tbp-bookings-control"><i class="bi bi-search"></i><input type="search" placeholder="Filter extensions…" data-si-ext-filter aria-label="Filter extensions"></span></label></div>
            <div class="rp-chips" data-si-ext-list>
                @foreach($extensions as $e => $v)
                    <span class="rp-chip" data-name="{{ strtolower($e) }}"><i class="bi bi-plug"></i> {{ $e }} @if($v)<b>{{ $v }}</b>@endif</span>
                @endforeach
            </div>
        </section>

        {{-- Database --}}
        <section class="tbp-bookings-card" id="si-db">
            <div class="tbp-bookings-list-head"><h2><i class="bi bi-database"></i> Database information</h2></div>
            @if(!empty($database['ok']))
                <dl class="si-list">
                    @foreach($database['rows'] as $k => $v) @php [$t, $s] = $val($v); @endphp
                        <div><dt>{{ $k }}</dt><dd class="{{ $s ? 'is-' . $s : '' }}">{{ $t }}</dd></div>
                    @endforeach
                    <div><dt>WebBeds SQLite (database/webbeds.db)</dt><dd>{{ $database['sqlite'] ?: 'Not found' }}</dd></div>
                </dl>
            @else
                <p class="si-alert is-bad"><i class="bi bi-x-octagon"></i> {{ $database['error'] ?? 'Database not reachable.' }}</p>
            @endif
        </section>

        <section class="tbp-bookings-card" id="si-db-tables">
            <div class="tbp-bookings-list-head"><h2><i class="bi bi-table"></i> Largest tables</h2></div>
            <div class="tbp-bookings-table-wrap">
                <table class="tbp-bookings-table">
                    <thead><tr><th>Table</th><th class="rp-num">Rows (approx.)</th><th class="rp-num">Size</th><th>Engine</th></tr></thead>
                    <tbody>
                    @foreach($database['largest'] ?? [] as $t)
                        <tr><td class="rp-mono">{{ $t['name'] }}</td><td class="rp-num">{{ number_format($t['rows']) }}</td><td class="rp-num"><b>{{ $t['size'] }}</b></td><td>{{ $t['engine'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Disk --}}
        <section class="tbp-bookings-card" id="si-disk">
            <div class="tbp-bookings-list-head"><h2><i class="bi bi-hdd"></i> Disk space usage</h2></div>
            <div class="si-disk">
                <div class="si-disk-bar"><span class="{{ $disk['percent'] > 90 ? 'is-bad' : ($disk['percent'] > 75 ? 'is-warn' : '') }} si-w-{{ (int) min(100, round($disk['percent'] / 5) * 5) }}"></span></div>
                <div class="si-disk-legend"><span><b>{{ $disk['used'] }}</b> used</span><span><b>{{ $disk['free'] }}</b> free</span><span><b>{{ $disk['total'] }}</b> total</span></div>
            </div>
            <div class="tbp-bookings-table-wrap">
                <table class="tbp-bookings-table">
                    <thead><tr><th>Folder</th><th class="rp-num">Files</th><th class="rp-num">Size</th></tr></thead>
                    <tbody>
                    @foreach($disk['folders'] as $f => $s)
                        <tr><td class="rp-mono">{{ $f }}</td><td class="rp-num">{{ number_format($s['files']) }}{{ $s['capped'] ? '+' : '' }}</td><td class="rp-num"><b>{{ $s['size'] }}{{ $s['capped'] ? '+' : '' }}</b></td></tr>
                    @endforeach
                    @if($disk['log'])<tr><td class="rp-mono">storage/logs/laravel.log</td><td class="rp-num">1</td><td class="rp-num"><b>{{ $disk['log'] }}</b></td></tr>@endif
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Permissions --}}
        <section class="tbp-bookings-card" id="si-perms">
            <div class="tbp-bookings-list-head"><h2><i class="bi bi-folder-check"></i> Directory permissions</h2></div>
            <div class="tbp-bookings-table-wrap">
                <table class="tbp-bookings-table">
                    <thead><tr><th>Path</th><th>Permission</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach($permissions as $p => $r)
                        @php $bad = $r['needs'] && (!$r['exists'] || !$r['writable']); @endphp
                        <tr>
                            <td class="rp-mono">{{ $p }}</td>
                            <td class="rp-mono">{{ $r['perms'] ?: '—' }}</td>
                            <td><span class="si-badge {{ $bad ? 'is-bad' : 'is-ok' }}"><i class="bi {{ $bad ? 'bi-x-circle' : 'bi-check-circle' }}"></i>
                                {{ !$r['exists'] ? 'Missing' : ($r['writable'] ? 'Writable' : ($r['needs'] ? 'Not writable' : 'Read-only')) }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- phpinfo --}}
        <section class="tbp-bookings-card rp-span-2" id="si-phpinfo">
            <div class="tbp-bookings-list-head"><h2><i class="bi bi-info-circle"></i> PHP information</h2>
                <button type="button" class="tbp-bookings-btn" data-si-phpinfo="{{ route('admin.system-info.phpinfo') }}"><i class="bi bi-eye"></i> <span>Show phpinfo()</span></button></div>
            <p class="si-note"><i class="bi bi-shield-lock"></i> Full PHP details. Environment and request variables are left out because they can contain passwords.</p>
            <iframe class="si-phpinfo" title="PHP information" hidden data-si-frame></iframe>
        </section>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    // filter the "All PHP extensions" chips
    var input = document.querySelector('[data-si-ext-filter]');
    if (input) input.addEventListener('input', function () {
        var q = input.value.trim().toLowerCase();
        document.querySelectorAll('[data-si-ext-list] [data-name]').forEach(function (c) { c.hidden = q && c.dataset.name.indexOf(q) === -1; });
    });
    // phpinfo() loads only when asked
    var btn = document.querySelector('[data-si-phpinfo]'), frame = document.querySelector('[data-si-frame]');
    if (btn) btn.addEventListener('click', function () {
        if (!frame.src) frame.src = btn.dataset.siPhpinfo;
        frame.hidden = !frame.hidden;
        btn.querySelector('span').textContent = frame.hidden ? 'Show phpinfo()' : 'Hide phpinfo()';
    });
    // copy a plain-text report (for support tickets)
    var copy = document.querySelector('[data-si-copy]');
    if (copy) copy.addEventListener('click', function () {
        var out = [];
        document.querySelectorAll('[data-si-report] > section').forEach(function (s) {
            var h = s.querySelector('h2'); if (!h || s.id === 'si-phpinfo') return;
            out.push('== ' + h.childNodes[h.childNodes.length - 1].textContent.trim() + ' ==');
            s.querySelectorAll('.si-list > div').forEach(function (r) { out.push(r.querySelector('dt').textContent.trim() + ': ' + r.querySelector('dd').textContent.trim()); });
            s.querySelectorAll('tbody tr').forEach(function (r) { out.push(Array.prototype.map.call(r.cells, function (c) { return c.textContent.replace(/\s+/g, ' ').trim(); }).join(' | ')); });
            s.querySelectorAll('.si-ext').forEach(function (e) { out.push((e.classList.contains('is-ok') ? '[OK] ' : '[MISSING] ') + e.querySelector('b').textContent); });
            if (s.id === 'si-extensions') out.push(Array.prototype.map.call(s.querySelectorAll('[data-name]'), function (c) { return c.textContent.replace(/\s+/g, ' ').trim(); }).join(', '));
            out.push('');
        });
        navigator.clipboard.writeText(out.join('\n')).then(function () {
            copy.querySelector('span').textContent = 'Copied';
            setTimeout(function () { copy.querySelector('span').textContent = 'Copy report'; }, 2000);
        });
    });
})();
</script>
@endpush
