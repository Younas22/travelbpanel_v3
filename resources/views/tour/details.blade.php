@extends('common.layout')
@section('content')
    @php
        $active_currency = activeCurrency();

        $tdImages = $tour->images->map(fn($img) => asset('public/assets/images/' . $img->image))->values()->all();
        $tdLocation = trim((string) ($tour->location_name ?? ''));
        if (!empty($tour->location_country) && stripos($tdLocation, $tour->location_country) === false) {
            $tdLocation = trim($tdLocation . ', ' . $tour->location_country, ', ');
        }
        $tdHasCoords = !empty($tour->location_lat) && !empty($tour->location_lng);
        $tdStars = max(0, min(5, (int) $tour->stars));
        $tdRating = is_numeric($tour->rating) && (float) $tour->rating > 0 ? (float) $tour->rating : null;
        // visitor's language, HTML from the admin editor (older tours: plain text with line breaks)
        $tdIsModel = $tour instanceof \App\Models\Tour;
        $tdDescription = $tdIsModel
            ? (trim(strip_tags($tour->translated('desc'))) !== '' ? $tour->translatedHtml('desc') : '')
            : nl2br(e(trim((string) ($tour->desc ?? $tour->description ?? ''))));
        $tdPolicy = $tdIsModel ? $tour->translatedHtml('policy') : nl2br(e((string) $tour->policy));
        $tdType = $tour->packageType->packege_type ?? $tour->packege_type ?? '';

        $adults = (int) ($searchParams['adult'] ?? 2);
        $children = (int) ($searchParams['child'] ?? 0);

        // Same pricing as the tour booking page (tour/booking.blade.php)
        $tdAdultPrice = convertCurrency($tour->price, $tour->currency ?? 'USD', $active_currency->currency_name);
        $tdChildPrice = $tour->child_price ?? ($tdAdultPrice * 0.7);
        $tdTotal = ($tdAdultPrice * $adults) + ($tdChildPrice * $children);

        $tdBookingUrl = route('tour.booking', [
            'slug' => \Str::slug($tour->name),
            'location' => $searchParams['location'],
            'type' => $searchParams['type'],
            'startDate' => $searchParams['original_start_date'],
            'endDate' => $searchParams['original_end_date'],
            'adult' => $searchParams['adult'],
            'child' => $searchParams['child'],
        ]);
    @endphp

<div class="td-page">
    <!-- Breadcrumbs -->
    <nav class="td-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ url('/') }}">{{ t('header.Home') }}</a>
        <i class="fas fa-chevron-right" aria-hidden="true"></i>
        <a href="{{ route('tours.index') }}">{{ t('footer.Tours') }}</a>
        @if(!empty($tour->location_name))
            <i class="fas fa-chevron-right" aria-hidden="true"></i>
            <span>{{ $tour->location_name }}</span>
        @endif
        <i class="fas fa-chevron-right" aria-hidden="true"></i>
        <span aria-current="page">{{ $tour->name }}</span>
    </nav>

    <!-- Header -->
    <div class="td-header">
        <h1 class="td-title" dir="auto">{{ $tour->name }}</h1>
        <div class="td-meta">
            @if($tdLocation)
                <span class="td-meta-item"><i class="fas fa-location-dot"></i> {{ $tdLocation }}</span>
            @endif
            @if($tour->duration)
                <span class="td-meta-item"><i class="fas fa-clock"></i> {{ $tour->duration }}</span>
            @endif
            @if($tdStars > 0)
                <span class="td-stars" aria-label="{{ $tdStars }} stars">
                    @for($i = 1; $i <= 5; $i++)<i class="fas fa-star {{ $i <= $tdStars ? 'is-on' : '' }}"></i>@endfor
                </span>
            @endif
            @if($tdRating !== null)
                <span class="td-score">{{ rtrim(rtrim(number_format($tdRating, 1), '0'), '.') }}</span>
            @endif
        </div>
    </div>

    <div class="td-main">
        <div class="td-main-col">
            <!-- Gallery -->
            <div class="td-gallery">
                <div class="td-gallery-grid {{ count($tdImages) > 1 ? '' : 'is-single' }}">
                    <div class="td-gallery-main">
                        <img src="{{ $tdImages[0] ?? asset('public/assets/images/placeholder/default.jpg') }}" alt="{{ $tour->name }}" id="mainImage">
                        @if(count($tdImages) > 1)
                            <button type="button" class="td-nav-btn prev" onclick="prevImage()" aria-label="Previous photo"><i class="fas fa-chevron-left"></i></button>
                            <button type="button" class="td-nav-btn next" onclick="nextImage()" aria-label="Next photo"><i class="fas fa-chevron-right"></i></button>
                            <span class="td-photo-count"><i class="fas fa-images"></i> <span id="photoIndex">1</span> / {{ count($tdImages) }}</span>
                        @endif
                    </div>
                    @if(count($tdImages) > 1)
                        <div class="td-gallery-side">
                            @foreach(array_slice($tdImages, 1, 4) as $i => $image)
                                @php $idx = $i + 1; $isLast = $i === min(3, count($tdImages) - 2); $more = count($tdImages) - 5; @endphp
                                <button type="button" class="gallery-thumbnail td-thumb" data-index="{{ $idx }}"
                                    onclick="{{ $isLast && $more > 0 ? 'toggleAllImages()' : 'changeImage(' . $idx . ')' }}"
                                    aria-label="Photo {{ $idx + 1 }}">
                                    <img src="{{ $image }}" alt="{{ $tour->name }} {{ $idx + 1 }}">
                                    @if($isLast && $more > 0)
                                        <span class="td-more">+{{ $more }}</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>

                @if(count($tdImages) > 5)
                    <div class="td-all-photos" id="remainingImages" hidden>
                        @foreach($tdImages as $index => $image)
                            <button type="button" class="gallery-thumbnail td-thumb" data-index="{{ $index }}" onclick="changeImage({{ $index }}, true)" aria-label="Photo {{ $index + 1 }}">
                                <img src="{{ $image }}" alt="{{ $tour->name }} {{ $index + 1 }}" loading="lazy">
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Facts bar -->
            <div class="td-facts">
                @if($tour->days)
                    <div class="td-fact"><span class="td-fact-icon"><i class="fas fa-sun"></i></span>
                        <span><small>{{ t('tourlist.duration') }}</small>{{ $tour->days }} {{ t('tourlist.days') }}@if($tour->nights) / {{ $tour->nights }} {{ t('tourlist.nights') }}@endif</span></div>
                @elseif($tour->duration)
                    <div class="td-fact"><span class="td-fact-icon"><i class="fas fa-clock"></i></span>
                        <span><small>{{ t('tourlist.duration') }}</small>{{ $tour->duration }}</span></div>
                @endif
                @if($tdType)
                    <div class="td-fact"><span class="td-fact-icon"><i class="fas fa-tag"></i></span>
                        <span><small>{{ t('tourlist.tour_type') }}</small>{{ $tdType }}</span></div>
                @endif
                @if($tour->location_name)
                    <div class="td-fact"><span class="td-fact-icon"><i class="fas fa-location-dot"></i></span>
                        <span><small>{{ t('tourlist.destination') }}</small>{{ $tour->location_name }}</span></div>
                @endif
                <div class="td-fact"><span class="td-fact-icon"><i class="fas fa-users"></i></span>
                    <span><small>{{ t('tourlist.travelers') }}</small>{{ $adults }} {{ t('tourlist.adults') }}@if($children > 0), {{ $children }} {{ t('tourlist.children') }}@endif</span></div>
            </div>

            <!-- Overview -->
            @if($tdDescription !== '')
                <div class="td-card">
                    <h2 class="td-section-title">{{ t('tourlist.overview') }}</h2>
                    <div class="td-clamp" data-td-clamp>
                        <div class="td-text">{!! $tdDescription !!}</div>
                    </div>
                    <button type="button" class="td-more-btn" data-td-toggle hidden>{{ t('tour.read_more') }} <i class="fas fa-chevron-down"></i></button>
                </div>
            @endif

            <!-- What's included / not included -->
            @if(count($tour->inclusion_names) || count($tour->exclusion_names))
                <div class="td-card">
                    <div class="td-incl-grid">
                        @if(count($tour->inclusion_names))
                            <div>
                                <h2 class="td-section-title">{{ t('tourlist.whats_included') }}</h2>
                                <ul class="td-list is-included">
                                    @foreach($tour->inclusion_names as $inclusion)
                                        <li><i class="fas fa-circle-check"></i> {{ $inclusion }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        @if(count($tour->exclusion_names))
                            <div>
                                <h2 class="td-section-title">{{ t('tourlist.not_included') }}</h2>
                                <ul class="td-list is-excluded">
                                    @foreach($tour->exclusion_names as $exclusion)
                                        <li><i class="fas fa-circle-xmark"></i> {{ $exclusion }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <!-- Cancellation Policy -->
            @if($tour->policy)
                <div class="td-card">
                    <h2 class="td-section-title">{{ t('tourlist.cancellation_policy') }}</h2>
                    <div class="td-policy">
                        <i class="fas fa-file-contract"></i>
                        <div class="td-text">{!! $tdPolicy !!}</div>
                    </div>
                </div>
            @endif
        </div>

        <!-- Sidebar -->
        <aside class="td-sidebar">
            <!-- Booking summary -->
            <div class="td-card td-summary">
                <h2 class="td-side-title">{{ t('tourbooking.booking_summary') }}</h2>

                <div class="td-price-box">
                    <span class="td-price-label">{{ t('tourlist.starting_from') }}</span>
                    <span class="td-price">{{ $active_currency->currency_name }} {{ number_format($tdAdultPrice) }}</span>
                    <span class="td-price-unit">{{ t('tourlist.per_person') }}</span>
                </div>

                @if(session('error'))
                    <div class="td-alert" role="alert"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
                @endif
                @if($openDate)
                    {{-- Open Date (daily available): the customer picks the travel date / time --}}
                    @php
                        $tdDayNames = collect(\App\Models\Tour::WEEKDAYS)->map(fn($n) => substr($n, 0, 3));
                        $tdDaysText = count($openDate['days']) === 7 ? t('tourbooking.every_day') : collect($openDate['days'])->map(fn($d) => $tdDayNames[$d])->implode(', ');
                    @endphp
                    <div class="td-open" id="tdOpen" data-open='@json($openDate)'
                         data-text-left="{{ t('tourbooking.seats_left') }}" data-text-full="{{ t('tourbooking.fully_booked') }}">
                        <div class="td-row"><span><i class="fas fa-calendar-check"></i> {{ t('tourbooking.daily_available') }}</span><b>{{ $tdDaysText }}</b></div>
                        <label class="td-open-label" for="tdOpenDate">{{ t('tourbooking.travel_date') }}</label>
                        <div class="td-open-field">
                            <i class="far fa-calendar"></i>
                            <input type="text" id="tdOpenDate" class="td-open-input" placeholder="{{ t('tourbooking.select_travel_date') }}" value="{{ $openDate['selected'] }}" readonly>
                        </div>
                        @if(count($openDate['times']) > 1)
                            <label class="td-open-label" for="tdOpenTime">{{ t('tourbooking.departure_time') }}</label>
                            <div class="td-open-field">
                                <i class="far fa-clock"></i>
                                <select id="tdOpenTime" class="td-open-input">
                                    @foreach($openDate['times'] as $tm)
                                        <option value="{{ $tm }}">{{ \Carbon\Carbon::createFromFormat('H:i', $tm)->format('h:i A') }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @elseif(count($openDate['times']) === 1)
                            <input type="hidden" id="tdOpenTime" value="{{ $openDate['times'][0] }}">
                            <div class="td-row"><span><i class="fas fa-clock"></i> {{ t('tourbooking.departure_time') }}</span><b>{{ \Carbon\Carbon::createFromFormat('H:i', $openDate['times'][0])->format('h:i A') }}</b></div>
                        @endif
                        <p class="td-open-seats" id="tdOpenSeats" hidden></p>
                        @if($openDate['minPax'])
                            <p class="td-open-note"><i class="fas fa-users"></i> {{ str_replace(':count', $openDate['minPax'], t('tourbooking.min_participants')) }}</p>
                        @endif
                    </div>
                @else
                <div class="td-row"><span><i class="fas fa-calendar"></i> {{ t('tourbooking.departure_date') }}</span><b>{{ \Carbon\Carbon::parse($searchParams['start_date'])->format('d M Y') }}</b></div>
                <div class="td-row"><span><i class="fas fa-calendar"></i> {{ t('tourbooking.return_date') }}</span><b>{{ \Carbon\Carbon::parse($searchParams['end_date'])->format('d M Y') }}</b></div>
                @endif
                @if($tour->duration)
                    <div class="td-row"><span><i class="fas fa-clock"></i> {{ t('tourbooking.duration') }}</span><b>{{ $tour->duration }}</b></div>
                @endif
                @if($tdType)
                    <div class="td-row"><span><i class="fas fa-tag"></i> {{ t('tourbooking.tour_type') }}</span><b>{{ $tdType }}</b></div>
                @endif
                <div class="td-row"><span><i class="fas fa-users"></i> {{ t('tourbooking.travellers') }}</span><b>{{ $adults }} {{ t('tourlist.adults') }}@if($children > 0), {{ $children }} {{ t('tourlist.children') }}@endif</b></div>

                <div class="td-total">
                    <span>{{ t('tourbooking.total_amount') }}</span>
                    <b>{{ $active_currency->currency_name }} {{ number_format($tdTotal) }}</b>
                </div>

                <a href="{{ $tdBookingUrl }}" class="td-book-btn" id="tdBookBtn" data-skeleton="booking" data-pax="{{ $adults + $children }}">
                    <i class="fas fa-calendar-check"></i> {{ t('tourlist.book_now') }}
                </a>
                <p class="td-secure"><i class="fas fa-shield-halved"></i> {{ t('tourlist.secure_booking') }}</p>
            </div>

            <!-- Why book -->
            <div class="td-card">
                <h2 class="td-side-title">{{ t('tour.why_book_title') }}</h2>
                <ul class="td-why">
                    <li><i class="fas fa-circle-check"></i> {{ t('tour.curated_tours') }}</li>
                    <li><i class="fas fa-circle-check"></i> {{ t('tour.expert_guides') }}</li>
                    <li><i class="fas fa-circle-check"></i> {{ t('tour.safe_travel') }}</li>
                    <li><i class="fas fa-circle-check"></i> {{ t('tour.support_24_7') }}</li>
                </ul>
            </div>

            <!-- Location & map (from the tour's own location record) -->
            @if($tdLocation)
                @php $tdMapQuery = $tdHasCoords ? $tour->location_lat . ',' . $tour->location_lng : urlencode($tdLocation); @endphp
                <div class="td-card">
                    <h2 class="td-side-title">{{ t('tourlist.destination') }}</h2>
                    <div class="td-address"><i class="fas fa-location-dot"></i> {{ $tdLocation }}</div>
                    <div class="td-map">
                        <iframe src="https://maps.google.com/maps?q={{ $tdMapQuery }}&z=11&output=embed" title="{{ $tdLocation }} map" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                    </div>
                    <a class="td-map-link" href="https://www.google.com/maps/search/?api=1&query={{ $tdMapQuery }}" target="_blank" rel="noopener">
                        <i class="fas fa-up-right-from-square"></i> Open in Google Maps
                    </a>
                </div>
            @endif
        </aside>
    </div>
</div>

<script>
    const tourImages = @json($tdImages);
    let currentImageIndex = 0;

    function changeImage(index, scrollUp) {
        if (!tourImages.length) return;
        currentImageIndex = index;
        document.getElementById('mainImage').src = tourImages[index];
        const counter = document.getElementById('photoIndex');
        if (counter) counter.textContent = index + 1;
        document.querySelectorAll('.gallery-thumbnail').forEach(thumb => {
            thumb.classList.toggle('active', parseInt(thumb.dataset.index, 10) === index);
        });
        if (scrollUp) document.querySelector('.td-gallery').scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function prevImage() {
        currentImageIndex = (currentImageIndex - 1 + tourImages.length) % tourImages.length;
        changeImage(currentImageIndex);
    }

    function nextImage() {
        currentImageIndex = (currentImageIndex + 1) % tourImages.length;
        changeImage(currentImageIndex);
    }

    function toggleAllImages() {
        const all = document.getElementById('remainingImages');
        if (!all) return;
        all.hidden = !all.hidden;
        if (!all.hidden) all.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    // Open Date tour: calendar limited to the bookable range / weekdays / free dates; Book Now carries the picked date and time
    (function () {
        const box = document.getElementById('tdOpen');
        if (!box || typeof flatpickr === 'undefined') return;
        const cfg = JSON.parse(box.dataset.open);
        const btn = document.getElementById('tdBookBtn');
        const pax = +btn.dataset.pax || 1;
        const seats = document.getElementById('tdOpenSeats');
        const timeEl = document.getElementById('tdOpenTime');
        const pad = n => String(n).padStart(2, '0');
        const ymd = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
        const dmy = s => s.split('-').reverse().join('-');
        const left = s => cfg.capacity ? Math.max(0, cfg.capacity - (cfg.booked[s] || 0)) : null;
        const baseUrl = btn.getAttribute('href').split('?')[0];
        // .../{startDate}/{endDate}/{adult}/{child}: swap the two date segments
        const parts = baseUrl.split('/');

        function update(s) {
            const l = s ? left(s) : null;
            seats.hidden = l === null;
            if (l !== null) {
                seats.textContent = l < pax ? box.dataset.textFull : box.dataset.textLeft.replace(':count', l);
                seats.classList.toggle('is-full', l < pax);
            }
            const ok = !!s && (l === null || l >= pax);
            btn.classList.toggle('is-disabled', !ok);
            btn.setAttribute('aria-disabled', String(!ok));
            if (!ok) return;
            const p = parts.slice();
            p[p.length - 4] = dmy(s); p[p.length - 3] = dmy(s); // the server sets the return date from the tour length
            const time = timeEl ? timeEl.value : '';
            btn.href = p.join('/') + (time ? '?time=' + encodeURIComponent(time) : '');
        }

        const fp = flatpickr('#tdOpenDate', {
            dateFormat: 'Y-m-d', altInput: true, altFormat: 'D, d M Y', altInputClass: 'td-open-input',
            minDate: cfg.min, maxDate: cfg.max || null, defaultDate: cfg.selected || null,
            disableMobile: true, locale: { firstDayOfWeek: 1 },
            // weekday not offered, or no seats left for this group
            disable: [d => !cfg.days.includes(d.getDay() || 7) || (cfg.capacity && left(ymd(d)) < pax)],
            onChange: (sel, str) => update(str),
        });
        if (timeEl) timeEl.addEventListener('change', () => update(fp.input.value));
        btn.addEventListener('click', e => { if (btn.classList.contains('is-disabled')) { e.preventDefault(); fp.open(); } });
        update(cfg.selected);
    })();

    // Read more / show less for a long overview
    document.querySelectorAll('[data-td-clamp]').forEach(function (box) {
        const btn = box.parentElement.querySelector('[data-td-toggle]');
        if (!btn || box.scrollHeight <= box.clientHeight + 2) return;
        btn.hidden = false;
        const more = btn.innerHTML;
        btn.addEventListener('click', function () {
            const open = box.classList.toggle('is-open');
            btn.innerHTML = open ? '<i class="fas fa-chevron-up"></i>' : more;
        });
    });
</script>

@endsection
