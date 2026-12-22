{{-- PKFARE seats + paid baggage on the flight booking page (loaded by fetch, see flight/booking).
     Prices and keys come from the live AncillaryPricing response; every choice is an encrypted token. --}}
@php
    $ancCur = optional(activeCurrency())->currency_name;
    $show = function ($price, $cur) use ($ancCur) {
        $cur = strtoupper((string) $cur);
        $v = ($ancCur && $cur && $ancCur !== $cur) ? (float) convertCurrency((float) $price, $cur, $ancCur) : (float) $price;
        return [$ancCur ?: $cur, round($v, 2)];
    };
    $token = fn (array $opt) => encrypt(json_encode($opt));
    $paxList = [];
    for ($i = 1; $i <= $adults; $i++) $paxList[] = ['no' => count($paxList) + 1, 'type' => 'Adult', 'field' => 'first_name_' . $i, 'lfield' => 'last_name_' . $i];
    for ($i = 1; $i <= $children; $i++) $paxList[] = ['no' => count($paxList) + 1, 'type' => 'Child', 'field' => 'children_first_name_' . $i, 'lfield' => 'children_last_name_' . $i];
    $segLabel = fn ($g) => ($g['departure'] ?? '') . ' → ' . ($g['arrival'] ?? '') . ' · ' . ($g['airline'] ?? '') . ' ' . ($g['flightNum'] ?? '');

    // baggage options grouped by the journey they cover
    $bagGroups = collect($baggage)->groupBy(fn ($b) => json_encode($b['ancillaryJourneys'] ?? []))->values();
@endphp

<div class="fb-anc-inner">
    @if($seats)
        <div class="fb-anc-block">
            <h3 class="fb-anc-title"><i class="fas fa-couch"></i> Choose your seats <small>Optional</small></h3>
            <div class="fb-seat-open-row">
                <p class="fb-seat-open-text" data-seat-open-text>No seats selected yet — pick a seat for each traveller on the seat map.</p>
                <button type="button" class="fb-seat-open" data-seat-open aria-haspopup="dialog"><i class="fas fa-couch"></i> <span>Select seats</span></button>
            </div>
            <ul class="fb-anc-picked" data-anc-picked></ul>

            {{-- seat map popup (full screen on phones) --}}
            <div class="fb-seat-modal" data-seat-modal hidden>
            <div class="fb-seat-modal-bg" data-seat-close></div>
            <div class="fb-seat-dialog" role="dialog" aria-modal="true" aria-labelledby="fbSeatTitle">
            <div class="fb-seat-dialog-head">
                <h3 id="fbSeatTitle"><i class="fas fa-couch"></i> Choose your seats</h3>
                <button type="button" class="fb-seat-x" data-seat-close aria-label="Close"><i class="fas fa-xmark"></i></button>
            </div>
            <div class="fb-seat-dialog-body">
            <div class="fb-anc-pax" role="tablist" aria-label="Traveller">
                @foreach($paxList as $k => $pax)
                    <button type="button" class="fb-anc-pax-btn {{ $k === 0 ? 'is-active' : '' }}" data-anc-pax="{{ $pax['no'] }}" data-name-field="{{ $pax['field'] }}" data-lname-field="{{ $pax['lfield'] }}">
                        <span class="fb-anc-pax-no">{{ $pax['no'] }}</span>
                        <span class="fb-anc-pax-name" data-default="Traveller {{ $pax['no'] }} · {{ $pax['type'] }}">Traveller {{ $pax['no'] }} · {{ $pax['type'] }}</span>
                    </button>
                @endforeach
            </div>

            @if(count($seats) > 1)
                <div class="fb-anc-segs" role="tablist" aria-label="Flight">
                    @foreach($seats as $si => $seg)
                        <button type="button" class="fb-anc-seg-btn {{ $si === 0 ? 'is-active' : '' }}" data-anc-seg="{{ $si }}">{{ $segLabel($seg['segment']) }}</button>
                    @endforeach
                </div>
            @endif

            @foreach($seats as $si => $seg)
                @php
                    $map = collect($seg['seatMaps']);
                    $rows = $map->pluck('row')->map(fn ($r) => (int) $r)->unique()->sort()->values();
                    $cols = $map->pluck('column')->map(fn ($c) => strtoupper((string) $c))->unique()->sort()->values();
                    $byPos = $map->keyBy(fn ($x) => (int) $x['row'] . '-' . strtoupper((string) $x['column']));
                    // aisle between two neighbouring columns whose seats are both "aisle"
                    $isAisle = fn ($c) => $map->filter(fn ($x) => strtoupper((string) $x['column']) === $c)
                        ->contains(fn ($x) => collect($x['characteristics'] ?? [])->contains(fn ($t) => stripos((string) $t, 'aisle') !== false));
                    $gaps = [];
                    for ($c = 0; $c < $cols->count() - 1; $c++) {
                        if ($isAisle($cols[$c]) && $isAisle($cols[$c + 1])) $gaps[$c] = true;
                    }
                    if (!$gaps && $cols->count() >= 4) $gaps[intdiv($cols->count(), 2) - 1] = true;
                    $prices = $map->where('available', true)->map(fn ($x) => (float) ($x['seatPrice'] ?? 0));
                @endphp
                <div class="fb-anc-map" data-anc-map="{{ $si }}" @if($si > 0) hidden @endif>
                    <p class="fb-anc-seg-name"><i class="fas fa-plane"></i> {{ $segLabel($seg['segment']) }}</p>
                    <div class="fb-anc-legend">
                        <span><i class="fb-seat-dot is-free"></i> Free</span>
                        <span><i class="fb-seat-dot is-paid"></i> Paid</span>
                        <span><i class="fb-seat-dot is-taken"></i> Occupied</span>
                        <span><i class="fb-seat-dot is-mine"></i> Selected</span>
                    </div>
                    <div class="fb-anc-cabin">
                        <div class="fb-anc-grid is-cols-{{ min(14, $cols->count() + count($gaps)) }}">
                            <span class="fb-anc-head"></span>
                            @foreach($cols as $ci => $c)
                                <span class="fb-anc-head">{{ $c }}</span>
                                @if(isset($gaps[$ci]))<span class="fb-anc-head"></span>@endif
                            @endforeach
                            @foreach($rows as $r)
                                <span class="fb-anc-rowno">{{ $r }}</span>
                                @foreach($cols as $ci => $c)
                                    @php $seat = $byPos[$r . '-' . $c] ?? null; @endphp
                                    @if(!$seat)
                                        <span class="fb-seat is-none"></span>
                                    @else
                                        @php
                                            [$dCur, $dPrice] = $show($seat['seatPrice'] ?? 0, $seat['seatCurrency'] ?? '');
                                            $free = (float) ($seat['seatPrice'] ?? 0) <= 0;
                                            $traits = implode(', ', array_filter((array) ($seat['characteristics'] ?? [])));
                                            $title = ($seat['seatName'] ?? ($r . $c)) . ($traits ? ' · ' . $traits : '') . ' · ' . ($free ? 'Free' : $dCur . ' ' . number_format($dPrice, 2));
                                        @endphp
                                        @if(empty($seat['available']))
                                            <span class="fb-seat is-taken" title="{{ ($seat['seatName'] ?? '') }} · Occupied" aria-label="{{ ($seat['seatName'] ?? '') }} occupied"><i class="fas fa-xmark"></i></span>
                                        @else
                                            <button type="button" class="fb-seat {{ $free ? 'is-free' : 'is-paid' }}" title="{{ $title }}" aria-label="Seat {{ $title }}"
                                                data-seat="{{ $seat['seatName'] ?? ($r . $c) }}" data-seg="{{ $si }}" data-price="{{ $dPrice }}"
                                                data-token="{{ $token(['kind' => 'seat', 'slot' => $si, 'label' => 'Seat ' . ($seat['seatName'] ?? ($r . $c)) . ' · ' . $segLabel($seg['segment']), 'price' => (float) ($seat['seatPrice'] ?? 0), 'currency' => $seat['seatCurrency'] ?? '', 'item' => ['ancillaryKey' => $seat['ancillaryKey'] ?? '', 'segment' => $seg['segment'], 'seatName' => $seat['seatName'] ?? null]]) }}">{{ $seat['seatName'] ?? ($r . $c) }}</button>
                                        @endif
                                    @endif
                                    @if(isset($gaps[$ci]))<span class="fb-anc-aisle"></span>@endif
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                    @if($prices->isNotEmpty())
                        @php [$pCur, $pMin] = $show($prices->min(), $map->first()['seatCurrency'] ?? ''); [, $pMax] = $show($prices->max(), $map->first()['seatCurrency'] ?? ''); @endphp
                        <p class="fb-anc-hint">Seat prices: {{ $pMin <= 0 ? 'Free' : $pCur . ' ' . number_format($pMin, 2) }}@if($pMax > $pMin) – {{ $pCur }} {{ number_format($pMax, 2) }}@endif per traveller</p>
                    @endif
                    @foreach($paxList as $pax)
                        <input type="hidden" name="anc_seat[{{ $pax['no'] }}][{{ $si }}]" value="" data-anc-seat-input="{{ $pax['no'] }}-{{ $si }}">
                    @endforeach
                </div>
            @endforeach
            </div>
            <div class="fb-seat-dialog-foot">
                <div class="fb-seat-foot-sum"><small>Seats total</small><b data-seat-modal-sum>—</b></div>
                <button type="button" class="fb-seat-done" data-seat-close><i class="fas fa-check"></i> Done</button>
            </div>
            </div>
            </div>
        </div>
    @else
        <p class="fb-anc-off fb-anc-noseat"><i class="fas fa-couch"></i> <span><b>Seat selection</b> is not offered by the airline for this flight. Seats are assigned by the airline at check-in.</span></p>
    @endif

    @if($bagGroups->isNotEmpty())
        <div class="fb-anc-block">
            <h3 class="fb-anc-title"><i class="fas fa-suitcase-rolling"></i> Extra baggage <small>Optional</small></h3>
            @foreach($bagGroups as $gi => $opts)
                @php $js = $opts->first()['ancillaryJourneys'] ?? []; $route = $js ? ($js[0]['departure'] ?? '') . ' → ' . (end($js)['arrival'] ?? '') : 'Flight'; @endphp
                <p class="fb-anc-seg-name"><i class="fas fa-plane"></i> {{ $route }}</p>
                <div class="fb-anc-bags">
                    @foreach($paxList as $pax)
                        <label class="fb-anc-bag">
                            <span class="fb-anc-bag-pax" data-anc-bag-name="{{ $pax['field'] }}" data-lname-field="{{ $pax['lfield'] }}" data-default="Traveller {{ $pax['no'] }} · {{ $pax['type'] }}">Traveller {{ $pax['no'] }} · {{ $pax['type'] }}</span>
                            <select class="fb-input" name="anc_bag[{{ $pax['no'] }}][{{ $gi }}]" data-anc-bag>
                                <option value="" data-price="0">No extra baggage</option>
                                @foreach($opts as $b)
                                    @php
                                        [$dCur, $dPrice] = $show($b['baggagePrice'] ?? 0, $b['baggageCurrency'] ?? '');
                                        $what = trim(($b['baggageWeight'] ?? '') . ((int) ($b['baggagePiece'] ?? 0) > 0 ? ' · ' . (int) $b['baggagePiece'] . ' pc' : '')
                                            . ((int) ($b['payBaggageType'] ?? 1) === 2 ? ' · carry-on' : ''), ' ·');
                                    @endphp
                                    <option data-price="{{ $dPrice }}" value="{{ $token(['kind' => 'baggage', 'slot' => $gi, 'label' => 'Extra baggage ' . $what . ' · ' . $route, 'price' => (float) ($b['baggagePrice'] ?? 0), 'currency' => $b['baggageCurrency'] ?? '', 'item' => $b]) }}">{{ $what ?: ($b['description'] ?? 'Baggage') }} — {{ $dCur }} {{ number_format($dPrice, 2) }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif
    <p class="fb-anc-note"><i class="fas fa-circle-info"></i> Seats and baggage are offered by the airline and charged with your booking. Infants sit on an adult's lap and don't get a seat.</p>
</div>
