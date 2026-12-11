{{-- AQC fare rules (loaded into the "Fare rules" popup): one tab per fare component, text exactly as the airline / API sends it --}}
@if(!empty($error))
    <p class="fl-rules-full-msg"><i class="fas fa-circle-exclamation"></i> {{ $error }}</p>
@else
    @php
        $frUid = 'frt' . substr(md5(json_encode($blocks)), 0, 8);
        $frBadge = fn ($t) => match (true) {
            str_contains($t, 'NEGOTIATED') => 'NEG', str_contains($t, 'CORPORATE') => 'CORP', str_contains($t, 'PUBLISHED') => 'PUB', default => '',
        };
    @endphp
    <div class="fr-tabs" role="tablist">
        @foreach($blocks as $i => $block)
            <button type="button" class="fr-tab {{ $i === 0 ? 'is-active' : '' }}" role="tab" aria-selected="{{ $i === 0 ? 'true' : 'false' }}" data-fr-tab="{{ $frUid }}-{{ $i }}">
                @if($frBadge($block['fare_type']))<span class="fr-tab-badge">{{ $frBadge($block['fare_type']) }}</span>@endif
                <span class="fr-tab-text"><b>{{ $block['carrier'] }}</b><small>{{ $block['route'] ?? ($block['from'] . '-' . $block['to']) }}</small></span>
            </button>
        @endforeach
    </div>

    @foreach($blocks as $i => $block)
        @php
            $penalty = collect($block['sections'])->filter(fn ($d) => str_contains(strtoupper($d['descriptionType'] ?? ''), 'PENALT'))->values();
            $other = collect($block['sections'])->reject(fn ($d) => str_contains(strtoupper($d['descriptionType'] ?? ''), 'PENALT'))->values();
        @endphp
        <div class="fr-pane" id="{{ $frUid }}-{{ $i }}" @if($i > 0) hidden @endif>
            <dl class="fr-meta">
                @if($block['cabin'])<div><dt>General:</dt><dd>{{ ucwords(strtolower(str_replace('_', ' ', $block['cabin']))) }}@if($block['brand']) · {{ ucwords(strtolower(str_replace('_', ' ', $block['brand']))) }}@endif</dd></div>@endif
                @if($block['fare_basis'])<div><dt>Farebase:</dt><dd>{{ $block['fare_basis'] }}</dd></div>@endif
                @if($block['name'])<div><dt>Fare:</dt><dd>{{ $block['name'] }}</dd></div>@endif
                <div><dt>Flights:</dt><dd>{{ implode(', ', $block['flights']) }}</dd></div>
            </dl>

            <div class="fr-toggle-all">
                <button type="button" data-fr-all="open">Expand all</button>
                <button type="button" data-fr-all="close">Collapse all</button>
            </div>

            <details class="fr-sec" open>
                <summary>Penalties</summary>
                <div class="fr-sec-body">
                    @if($block['amenities'])
                        <ul class="fr-lines">
                            @foreach($block['amenities'] as $a)
                                <li>{{ ucfirst(strtolower($a['description'] ?? '')) }}: {{ !empty($a['isChargeable']) ? 'Allowed with fee' : 'Allowed' }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @forelse($penalty as $sec)
                        <div class="fr-text">{{ trim($sec['text'] ?? '') }}</div>
                    @empty
                        @unless($block['amenities'])<p class="fr-empty">The airline did not send penalty details for this fare.</p>@endunless
                    @endforelse
                </div>
            </details>

            @if($other->isNotEmpty())
                <details class="fr-sec">
                    <summary>Other</summary>
                    <div class="fr-sec-body">
                        @foreach($other as $sec)
                            <h6 class="fr-sub">{{ ucwords(strtolower($sec['descriptionType'] ?? 'Rule')) }}</h6>
                            <div class="fr-text">{{ trim($sec['text'] ?? '') }}</div>
                        @endforeach
                    </div>
                </details>
            @endif
        </div>
    @endforeach
@endif
