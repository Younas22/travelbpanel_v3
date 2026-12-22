@extends('common.layout')
@section('page_class', 'view-flight-checkout')
@section('content')
@php
    // Same three-step checkout as the hotel (contact → travellers → payment),
    // stepped in the browser and sent in one POST to flight_booking(). The
    // contact step is skipped for agents: flight_booking() takes it from the
    // agent's profile. A logged-in customer books with their account details.
    $loggedInCustomer = (auth()->check() && auth()->user()->isCustomer()) ? auth()->user() : null;
    $isAgent = auth()->check() && auth()->user()->isAgent();
    $matchedCountry = null;
    if ($loggedInCustomer && $loggedInCustomer->country) {
        $matchedCountry = $countries->first(fn($c) => strcasecmp($c->country, $loggedInCustomer->country) === 0
            || strcasecmp($c->country_code, $loggedInCustomer->country) === 0);
    }

    $months = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];
    $isRound = ($session_data['trip_type'] ?? '') === 'round';
    $first = $routes->segments[0][0];
    // the booked flight as plain arrays (same shape the invoice reads back)
    $legs = json_decode(json_encode($routes), true)['segments'] ?? [];
    $legs = $isRound ? array_slice($legs, 0, 2) : $legs;
    $outLast = end($legs[0]);
    $logoUrl = fn($code) => 'https://assets.duffel.com/img/airlines/for-light-background/full-color-logo/' . $code . '.svg';
    $bagText = fn($raw) => ($raw === null || $raw === '') ? '—' : (is_numeric($raw) ? (int) $raw . ' PC' : (string) $raw);

    $adults = (int) ($session_data['adults'] ?? 0);
    $childrenCount = (int) ($session_data['children'] ?? 0);
    $infants = (int) ($session_data['infants'] ?? 0);

    // Traveller groups. Field names are exactly what flight_booking() reads —
    // including the children nationality name, which the backend expects as is.
    $travellerGroups = [
        [
            'count' => $adults, 'label' => t('flightbooking.adult'),
            'p' => '', 'type_field' => 'traveller_type_', 'type_value' => 'adults', 'nat' => 'nationality_',
            'dob_years' => range(2023, 1920), 'passport' => true,
        ],
        [
            'count' => $childrenCount, 'label' => t('flightbooking.children'),
            'p' => 'children_', 'type_field' => 'children_traveller_type_', 'type_value' => 'children', 'nat' => 'nchildren_ationality_',
            'dob_years' => range((int) date('Y'), (int) date('Y') - 17), 'passport' => true,
        ],
        [
            'count' => $infants, 'label' => t('flightbooking.infant'),
            'p' => 'infant_', 'type_field' => 'infant_traveller_type_', 'type_value' => 'infant', 'nat' => null,
            'dob_years' => range((int) date('Y'), (int) date('Y') - 2), 'passport' => false,
        ],
    ];

    // Shown converted into the site's active currency, using the admin's
    // own exchange rates (not just relabeled).
    $__activeCurrency = activeCurrency();
    $__activeCurrencyCode = $__activeCurrency->currency_name ?? $first->currency;
    $__displayedFare = $__activeCurrency
        ? convertCurrency($first->price, $first->currency, $__activeCurrencyCode)
        : $first->price;
    // A logged-in agent's own fee (set on the dashboard / flight list) is shown on top
    // of the fare, only to that agent. The fare itself is what is booked and paid.
    $__agentFee = $isAgent ? auth()->user()->agentMarkupIn($__activeCurrencyCode) : 0;
    $fareText = $__activeCurrencyCode . ' ' . number_format($__displayedFare, 2);
    $totalText = $__activeCurrencyCode . ' ' . number_format($__displayedFare + $__agentFee, 2);

    $steps = [];
    if (!$isAgent) {
        $steps['contact'] = ['label' => t('flightbooking.personal_information'), 'icon' => 'fa-user'];
    }
    $steps['travellers'] = ['label' => t('flightbooking.travellers_information'), 'icon' => 'fa-users'];
    $steps['payment'] = ['label' => t('flightbooking.payment_methods'), 'icon' => 'fa-credit-card'];
    $stepNo = array_flip(array_keys($steps));
    $stepNo = array_map(fn($i) => $i + 1, $stepNo);

    $selected = fn($name, $value) => (string) old($name) === (string) $value ? 'selected' : '';
    $travellerNo = 0;
@endphp

<div class="fb-page hb-checkout" id="fbCheckout" data-checkout data-start="{{ session('error') && old('accept_payment') ? count($steps) : 1 }}">
    @if(session('error'))
        <div class="fb-alert"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif

    <div class="hb-head">
        <h1 class="td-title">{{ t('hotelbooking.complete_booking') }}</h1>
        <p class="hb-subtitle">{{ t('hotelbooking.complete_booking_sub') }}</p>
    </div>

    <form method="post" id="MSF-multiStepForm" action="{{ route('flight_booking') }}" class="hb-layout" novalidate>
        @csrf
        <input type="hidden" name="flight_segment" value="{{ encrypt(json_encode($routes))}}">
        <input type="hidden" name="booking_data" value="{{ encrypt(json_encode($booking_data)) }}">
        <input type="hidden" name="currency" value="{{ encrypt($first->currency)}}">
        <input type="hidden" name="price" value="{{ encrypt($first->price)}}">
        <input type="hidden" name="partner_name" value="{{ encrypt($first->supplier)}}">

        <div class="hb-main">
            @if(app()->isLocal() || config('app.debug'))
                {{-- Development only: fill every contact / traveller field with test data --}}
                <div class="fb-devfill">
                    <span><i class="fas fa-code"></i> Development mode</span>
                    <button type="button" class="fb-devfill-btn" id="fbFillTestData"><i class="fas fa-wand-magic-sparkles"></i> Fill Test Data</button>
                </div>
            @endif
            <ol class="hb-steps" aria-label="{{ t('hotelbooking.booking_progress') }}">
                @foreach($steps as $key => $step)
                    <li class="hb-step {{ $stepNo[$key] === 1 ? 'is-active' : '' }}" data-step="{{ $stepNo[$key] }}">
                        <button type="button" class="hb-step-btn" data-goto="{{ $stepNo[$key] }}" @if($stepNo[$key] > 1) disabled @else aria-current="step" @endif>
                            <span class="hb-step-num"><span>{{ $stepNo[$key] }}</span><i class="fas fa-check"></i></span>
                            <span class="hb-step-text"><small>{{ str_replace(':n', $stepNo[$key], t('hotelbooking.step_label')) }}</small><b>{{ $step['label'] }}</b></span>
                        </button>
                    </li>
                @endforeach
            </ol>

            @unless($isAgent)
            <!-- Step: booking contact -->
            <section class="td-card hb-panel" data-step="{{ $stepNo['contact'] }}">
                <header class="hb-panel-head">
                    <span class="hb-panel-icon"><i class="fas fa-user"></i></span>
                    <div>
                        <h2 class="hb-panel-title">{{ t('flightbooking.personal_information') }}</h2>
                        <p class="hb-panel-desc">{{ t('flightbooking.contact_desc') }}</p>
                    </div>
                </header>

                @if($loggedInCustomer)
                    <!-- Signed in: the account is the booking contact -->
                    <div class="hb-profile">
                        <span class="hb-profile-avatar">{{ strtoupper(mb_substr($loggedInCustomer->first_name ?? '', 0, 1) . mb_substr($loggedInCustomer->last_name ?? '', 0, 1)) ?: '?' }}</span>
                        <div class="hb-profile-info">
                            <small>{{ t('hotelbooking.logged_in_as') }}</small>
                            <b dir="auto">{{ trim($loggedInCustomer->first_name . ' ' . $loggedInCustomer->last_name) }}</b>
                            <span><i class="far fa-envelope"></i> <span dir="ltr">{{ $loggedInCustomer->email }}</span></span>
                            @if($loggedInCustomer->phone)
                                <span><i class="fas fa-phone"></i> <span dir="ltr">{{ $loggedInCustomer->phone }}</span></span>
                            @endif
                        </div>
                        <a href="{{ route('user.profile.index') }}" class="hb-link-btn"><i class="fas fa-pen"></i> {{ t('flightbooking.update_profile') }}</a>
                    </div>
                    <p class="hb-hint">{{ t('hotelbooking.profile_contact_note') }}</p>
                @endif

                <div class="fb-grid hb-fields" @if($loggedInCustomer) hidden @endif>
                    @foreach([
                        ['first_name', 'text', t('flightbooking.first_name'), t('flightbooking.enter_first_name'), 'far fa-user', 'given-name'],
                        ['last_name', 'text', t('flightbooking.last_name'), t('flightbooking.enter_last_name'), 'far fa-user', 'family-name'],
                        ['email', 'email', t('flightbooking.email'), 'example@email.com', 'far fa-envelope', 'email'],
                        ['phone', 'tel', t('flightbooking.phone_number'), '+92 300 1234567', 'fas fa-phone', 'tel'],
                        ['address', 'text', t('flightbooking.address'), t('flightbooking.enter_your_address'), 'fas fa-location-dot', 'street-address'],
                        ['city', 'text', t('flightbooking.city'), t('flightbooking.enter_city'), 'fas fa-city', 'address-level2'],
                    ] as [$f, $type, $label, $placeholder, $icon, $auto])
                        <label class="hb-field">
                            <span>{{ $label }} <em>*</em></span>
                            <span class="hb-input-wrap"><i class="{{ $icon }}"></i>
                                <input type="{{ $type }}" class="fb-input" name="user[{{ $f }}]" value="{{ old('user.' . $f, $loggedInCustomer->{$f} ?? '') }}" placeholder="{{ $placeholder }}" autocomplete="{{ $auto }}" @if($loggedInCustomer) readonly @else required @endif>
                            </span>
                            <small class="hb-error"></small>
                        </label>
                    @endforeach
                    <label class="hb-field is-wide">
                        <span>{{ t('flightbooking.country') }} <em>*</em></span>
                        @if($loggedInCustomer)
                            <input type="text" class="fb-input" value="{{ $matchedCountry->country ?? $loggedInCustomer->country ?? '—' }}" readonly>
                            <input type="hidden" name="user[country]" value="{{ old('user.country', $matchedCountry ? strtolower($matchedCountry->country_code) : '') }}">
                        @else
                            <select class="fb-input" name="user[country]" autocomplete="country" required>
                                <option value="">{{ t('flightbooking.select_country') }}</option>
                                @foreach($countries as $country)
                                    <option value="{{ strtolower($country->country_code) }}" {{ $selected('user.country', strtolower($country->country_code)) }}>{{ $country->country }}</option>
                                @endforeach
                            </select>
                        @endif
                        <small class="hb-error"></small>
                    </label>
                </div>

                <div class="hb-actions">
                    <button type="button" class="fb-back" onclick="history.back()"><i class="fas fa-arrow-left"></i> {{ t('flightbooking.back') }}</button>
                    <button type="button" class="td-book-btn hb-next" data-continue="{{ $stepNo['contact'] }}">
                        {{ t('flightbooking.continue_travellers') }} <i class="fas fa-arrow-right"></i>
                    </button>
                </div>
            </section>
            @endunless

            <!-- Step: one block per traveller (as on the passport) -->
            <section class="td-card hb-panel" data-step="{{ $stepNo['travellers'] }}" @if($stepNo['travellers'] !== 1) hidden @endif>
                <header class="hb-panel-head">
                    <span class="hb-panel-icon"><i class="fas fa-users"></i></span>
                    <div>
                        <h2 class="hb-panel-title">{{ t('flightbooking.travellers_information') }}</h2>
                        <p class="hb-panel-desc">{{ t('flightbooking.travellers_desc') }}</p>
                    </div>
                    <span class="hb-count"><b><i class="fas fa-user-group"></i> {{ str_replace(':count', $adults + $childrenCount + $infants, t('hotelbooking.traveller_count')) }}</b>
                        <small>{{ $adults }} {{ t('flightbooking.adult') }}@if($childrenCount) · {{ $childrenCount }} {{ t('flightbooking.children') }}@endif @if($infants) · {{ $infants }} {{ t('flightbooking.infant') }}@endif</small>
                    </span>
                </header>

                @foreach($travellerGroups as $g)
                    @for($i = 1; $i <= $g['count']; $i++)
                        @php $travellerNo++; $p = $g['p']; @endphp
                        <div class="hb-traveller">
                            <div class="hb-traveller-head">
                                <span class="hb-traveller-num">{{ $travellerNo }}</span>
                                <b>{{ t('flightbooking.traveller') }} {{ $travellerNo }}</b>
                                <span class="fb-tag">{{ $g['label'] }}</span>
                            </div>
                            <input type="hidden" name="{{ $g['type_field'] }}{{ $i }}" value="{{ $g['type_value'] }}"/>

                            <div class="fb-grid">
                                <label class="hb-field">
                                    <span>{{ t('flightbooking.first_name') }} <em>*</em></span>
                                    <span class="hb-input-wrap"><i class="far fa-user"></i>
                                        <input type="text" class="fb-input" name="{{ $p }}first_name_{{ $i }}" value="{{ old($p . 'first_name_' . $i) }}" placeholder="{{ t('flightbooking.as_per_passport') }}" maxlength="50" required>
                                    </span>
                                    <small class="hb-error"></small>
                                </label>
                                <label class="hb-field">
                                    <span>{{ t('flightbooking.last_name') }} <em>*</em></span>
                                    <span class="hb-input-wrap"><i class="far fa-user"></i>
                                        <input type="text" class="fb-input" name="{{ $p }}last_name_{{ $i }}" value="{{ old($p . 'last_name_' . $i) }}" placeholder="{{ t('flightbooking.as_per_passport') }}" maxlength="50" required>
                                    </span>
                                    <small class="hb-error"></small>
                                </label>
                                <label class="hb-field">
                                    <span>{{ t('flightbooking.gender') }} <em>*</em></span>
                                    <span class="hb-input-wrap"><i class="fas fa-venus-mars"></i>
                                        <select class="fb-input hb-select" name="{{ $p }}gender_{{ $i }}" required>
                                            <option value="">{{ t('flightbooking.select_gender') }}</option>
                                            @foreach(['m' => 'male', 'f' => 'female', 'o' => 'other'] as $gv => $gk)
                                                <option value="{{ $gv }}" {{ $selected($p . 'gender_' . $i, $gv) }}>{{ t('flightbooking.' . $gk) }}</option>
                                            @endforeach
                                        </select>
                                    </span>
                                    <small class="hb-error"></small>
                                </label>
                                <div class="hb-field">
                                    <span>{{ t('flightbooking.date_of_birth') }} <em>*</em></span>
                                    <div class="fb-date">
                                        <select class="fb-input" name="{{ $p }}dob_day_{{ $i }}" required aria-label="{{ t('flightbooking.day') }}">
                                            <option value="">{{ t('flightbooking.day') }}</option>
                                            @for($d = 1; $d <= 31; $d++)@php $dv = str_pad($d, 2, '0', STR_PAD_LEFT); @endphp<option value="{{ $dv }}" {{ $selected($p . 'dob_day_' . $i, $dv) }}>{{ $dv }}</option>@endfor
                                        </select>
                                        <select class="fb-input" name="{{ $p }}dob_month_{{ $i }}" required aria-label="{{ t('flightbooking.month') }}">
                                            <option value="">{{ t('flightbooking.month') }}</option>
                                            @foreach($months as $m => $key)<option value="{{ $m + 1 }}" {{ $selected($p . 'dob_month_' . $i, $m + 1) }}>{{ t('flightbooking.' . $key) }}</option>@endforeach
                                        </select>
                                        <select class="fb-input" name="{{ $p }}dob_year_{{ $i }}" required aria-label="{{ t('flightbooking.year') }}">
                                            <option value="">{{ t('flightbooking.year') }}</option>
                                            @foreach($g['dob_years'] as $y)<option value="{{ $y }}" {{ $selected($p . 'dob_year_' . $i, $y) }}>{{ $y }}</option>@endforeach
                                        </select>
                                    </div>
                                    <small class="hb-error"></small>
                                </div>
                            </div>

                            @if($g['passport'])
                                <div class="fb-passport">
                                    <div class="fb-passport-title"><i class="fas fa-passport"></i> {{ t('flightbooking.passport_details') }}</div>
                                    <div class="fb-grid">
                                        <label class="hb-field">
                                            <span>{{ t('flightbooking.passport_number') }} <em>*</em></span>
                                            <span class="hb-input-wrap"><i class="fas fa-passport"></i>
                                                <input type="text" class="fb-input" name="{{ $p }}passport_{{ $i }}" value="{{ old($p . 'passport_' . $i) }}" placeholder="AB123456" maxlength="20" required>
                                            </span>
                                            <small class="hb-error"></small>
                                        </label>
                                        <label class="hb-field">
                                            <span>{{ t('flightbooking.nationality') }} <em>*</em></span>
                                            <span class="hb-input-wrap"><i class="fas fa-flag"></i>
                                                <select class="fb-input fb-nationality" name="{{ $g['nat'] }}{{ $i }}" required data-placeholder="{{ t('flightbooking.select_country') }}">
                                                    <option value="">{{ t('flightbooking.select_country') }}</option>
                                                    @foreach($countries as $country)
                                                        <option value="{{ strtolower($country->country_code) }}" {{ $selected($g['nat'] . $i, strtolower($country->country_code)) }}>{{ $country->country }}</option>
                                                    @endforeach
                                                </select>
                                            </span>
                                            <small class="hb-error"></small>
                                        </label>
                                        @foreach([
                                            [t('flightbooking.passport_issuance_date'), 'passport_issuance_day_', 'passport_issuance_month_', 'passport_issuance_year_', range((int) date('Y'), 1920)],
                                            [t('flightbooking.passport_expiry_date'), 'passport_day_expiry_', 'passport_month_expiry_', 'passport_year_expiry_', range((int) date('Y') + 20, (int) date('Y'))],
                                        ] as [$dateLabel, $dayF, $monthF, $yearF, $years])
                                            <div class="hb-field">
                                                <span>{{ $dateLabel }} <em>*</em></span>
                                                <div class="fb-date">
                                                    <select class="fb-input" name="{{ $p }}{{ $dayF }}{{ $i }}" required aria-label="{{ t('flightbooking.day') }}">
                                                        <option value="">{{ t('flightbooking.day') }}</option>
                                                        @for($d = 1; $d <= 31; $d++)@php $dv = str_pad($d, 2, '0', STR_PAD_LEFT); @endphp<option value="{{ $dv }}" {{ $selected($p . $dayF . $i, $dv) }}>{{ $dv }}</option>@endfor
                                                    </select>
                                                    <select class="fb-input" name="{{ $p }}{{ $monthF }}{{ $i }}" required aria-label="{{ t('flightbooking.month') }}">
                                                        <option value="">{{ t('flightbooking.month') }}</option>
                                                        @foreach($months as $m => $key)<option value="{{ $m + 1 }}" {{ $selected($p . $monthF . $i, $m + 1) }}>{{ t('flightbooking.' . $key) }}</option>@endforeach
                                                    </select>
                                                    <select class="fb-input" name="{{ $p }}{{ $yearF }}{{ $i }}" required aria-label="{{ t('flightbooking.year') }}">
                                                        <option value="">{{ t('flightbooking.year') }}</option>
                                                        @foreach($years as $y)<option value="{{ $y }}" {{ $selected($p . $yearF . $i, $y) }}>{{ $y }}</option>@endforeach
                                                    </select>
                                                </div>
                                                <small class="hb-error"></small>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endfor
                @endforeach

                @if(($first->supplier ?? '') === 'pkfare' && !empty($booking_data['priced']))
                    <!-- PKFARE seats + paid baggage: loaded live from the airline after the page opens -->
                    <div class="fb-anc" id="fbAnc" data-anc-url="{{ route('flights.ancillary') }}" data-bd="{{ encrypt(json_encode($booking_data)) }}">
                        <div class="fb-anc-loading"><i class="fas fa-spinner fa-spin"></i> Checking seats and extra baggage with the airline…</div>
                    </div>
                @endif

                <div class="hb-actions">
                    @if($isAgent)
                        <button type="button" class="fb-back" onclick="history.back()"><i class="fas fa-arrow-left"></i> {{ t('flightbooking.back') }}</button>
                    @else
                        <button type="button" class="fb-back" data-back="{{ $stepNo['contact'] }}"><i class="fas fa-arrow-left"></i> {{ t('flightbooking.back_contact') }}</button>
                    @endif
                    <button type="button" class="td-book-btn hb-next" data-continue="{{ $stepNo['travellers'] }}">
                        {{ t('hotelbooking.continue_payment') }} <i class="fas fa-arrow-right"></i>
                    </button>
                </div>
            </section>

            <!-- Step: payment -->
            <section class="td-card hb-panel" data-step="{{ $stepNo['payment'] }}" hidden>
                <header class="hb-panel-head">
                    <span class="hb-panel-icon"><i class="far fa-credit-card"></i></span>
                    <div>
                        <h2 class="hb-panel-title">{{ t('flightbooking.payment_methods') }}</h2>
                        <p class="hb-panel-desc">{{ t('hotelbooking.payment_desc') }}</p>
                    </div>
                </header>

                <div class="hb-pays" role="radiogroup">
                    @if($isAgent)
                        {{-- Agents always pay from their wallet — no other gateway is offered. --}}
                        @if($agentWallet)
                            <label class="hb-pay">
                                <input type="radio" name="accept_payment" value="agent_wallet" data-label="Agent Wallet" checked>
                                <span class="hb-pay-radio"></span>
                                <span class="hb-pay-logo is-icon"><i class="fas fa-wallet"></i></span>
                                <span class="hb-pay-text"><b>Agent Wallet</b><small>Available Balance: {{ $walletDisplayCurrency }} {{ number_format($walletDisplayBalance, 2) }}</small></span>
                            </label>
                        @else
                            <div class="fb-alert">No wallet found for your account. Please contact admin.</div>
                        @endif
                    @else
                        @foreach($payment as $value)
                            <label class="hb-pay">
                                <input type="radio" name="accept_payment" value="{{ $value->name }}" data-label="{{ ucfirst(str_replace('_', ' ', $value->name)) }}" @checked($loop->first)>
                                <span class="hb-pay-radio"></span>
                                <img src="{{ url('public/assets/images/settings/payment/' . $value->name . '.png') }}" alt="" class="hb-pay-logo">
                                <span class="hb-pay-text"><b>{{ ucfirst(str_replace('_', ' ', $value->name)) }}</b></span>
                            </label>
                        @endforeach
                    @endif
                </div>
                <small class="hb-error" data-error-for="accept_payment"></small>
                @php
                    $__aqcPrice = \App\Models\FlightBooking::supportsReserve($first->supplier ?? '')
                        ? ($booking_data['lastTicketingDateTime'] ?? $booking_data['lastTicketingDate'] ?? null) : null;
                @endphp
                @if($__aqcPrice)
                    <p class="inv-guarantee"><i class="fas fa-shield-halved"></i> <span>Price guaranteed until: <b dir="ltr">{{ $__aqcPrice }}</b></span></p>
                    <p class="inv-guarantee is-limit"><i class="far fa-clock"></i> <span>Ticket time limit: <b dir="ltr">{{ $__aqcPrice }}</b></span></p>
                @endif

                <div class="hb-pay-summary">
                    <div><small>{{ t('hotelbooking.selected_method') }}</small><b id="fbSelectedMethod" data-selected-method>{{ $isAgent ? 'Agent Wallet' : ucfirst(str_replace('_', ' ', optional($payment->first())->name ?? '—')) }}</b></div>
                    <div class="is-amount"><small>{{ t('hotelbooking.amount_to_pay') }}</small><b data-anc-amount>{{ $fareText }}</b></div>
                </div>
                <p class="hb-secure-note"><i class="fas fa-shield-halved"></i> {{ t('hotelbooking.pay_secure_note') }}</p>
                @php $aqc = $isAgent && \App\Models\FlightBooking::supportsReserve($first->supplier ?? ''); @endphp
                @if($aqc)
                <p class="hb-secure-note fb-reserve-note"><i class="far fa-calendar-check"></i> <b>Reservation Only</b> creates your booking (PNR) with the airline now — you can pay later from your invoice.</p>
                @endif

                <div class="hb-actions">
                    <button type="button" class="fb-back" data-back="{{ $stepNo['travellers'] }}"><i class="fas fa-arrow-left"></i> {{ t('hotelbooking.back_travellers') }}</button>
                    <div class="fb-pay-btns">
                    @if($aqc)
                    <button type="submit" class="fb-reserve-btn" id="fbReserve" title="Create the PNR now and pay later">
                        <i class="far fa-calendar-check"></i> <span>Reservation Only</span>
                    </button>
                    <button type="submit" class="td-book-btn hb-next" id="fbConfirm" data-confirm>
                        <i class="fas fa-lock"></i> <span>Pay / Order</span>
                    </button>
                    @else
                    <button type="submit" class="td-book-btn hb-next" id="fbConfirm" data-confirm>
                        <i class="fas fa-lock"></i> <span>{{ t('flightbooking.pay_now') }}</span>
                    </button>
                    @endif
                    </div>
                </div>
            </section>
        </div>

        <!-- Booking summary: the selected flight (collapsible on phones) -->
        <aside class="hb-summary" id="fbSummary">
            <div class="fb-timer">
                <i class="fas fa-hourglass-half"></i>
                <span>{{ t('flightbooking.complete_booking_in') }}</span>
                <b id="timer">30:00</b>
            </div>
            <button type="button" class="hb-sum-toggle" aria-expanded="false" aria-controls="fbSummaryBody">
                <span><i class="fas fa-receipt"></i> {{ t('hotelbooking.booking_summary') }}</span>
                <b>{{ $totalText }}</b>
                <i class="fas fa-chevron-down hb-sum-caret"></i>
            </button>
            <div class="td-card hb-sum-card" id="fbSummaryBody">
                <h2 class="hb-sum-title">{{ t('hotelbooking.booking_summary') }}</h2>

                <div class="hb-hotel">
                    <div class="hb-hotel-img is-logo">
                        <i class="fas fa-plane"></i>
                        <img src="{{ $logoUrl($first->carrier->operating ?? $first->carrier->marketing) }}" alt="" onerror="this.onerror=null;this.remove()">
                    </div>
                    <div class="hb-hotel-info">
                        <span class="hb-badge">{{ $isRound ? t('flightbooking.round_trip') : t('flightbooking.one_way') }}</span>
                        <h3><bdi>{{ $first->departure->city_name ?? $first->departure->airport }}</bdi> <i class="fas {{ $isRound ? 'fa-arrow-right-arrow-left' : 'fa-arrow-right' }} fb-sum-arrow"></i> <bdi>{{ $outLast['arrival']['city_name'] ?? $outLast['arrival']['airport'] }}</bdi></h3>
                        <p class="hb-hotel-address">{{ $first->airline_name }}</p>
                    </div>
                </div>

                <div class="hb-sum-rows">
                    <div class="hb-row"><span><i class="fas fa-plane-departure"></i> {{ t('flightbooking.departure_date') }}</span><b>{{ $first->departure->date_convert }}</b></div>
                    @if($isRound && isset($legs[1][0]))
                        <div class="hb-row"><span><i class="fas fa-plane-arrival"></i> {{ t('flightbooking.return_date') }}</span><b>{{ $legs[1][0]['departure']['date_convert'] ?? '' }}</b></div>
                    @endif
                    <div class="hb-row"><span><i class="fas fa-user-group"></i> {{ t('flightbooking.traveller') }}</span><b>{{ $adults + $childrenCount + $infants }}</b></div>
                    @if(!empty($first->class))
                        <div class="hb-row"><span><i class="fas fa-couch"></i> {{ t('flightbooking.cabin_class') }}</span><b>{{ ucwords(str_replace('_', ' ', $first->class)) }}</b></div>
                    @endif
                    <div class="hb-row"><span><i class="fas fa-suitcase-rolling"></i> {{ t('flightbooking.baggage') }}</span><b>{{ $bagText($first->baggage ?? null) }} + {{ $bagText($first->cabin_baggage ?? null) }}</b></div>
                </div>

                <h3 class="hb-sum-sub">{{ t('flightbooking.itinerary') }}</h3>
                @include('flight.itinerary', ['legs' => $legs])

                <h3 class="hb-sum-sub">{{ t('flightbooking.price_summary') }}</h3>
                <div class="hb-row"><span>{{ t('flightbooking.base_fare') }}</span><b>{{ $fareText }}</b></div>
                <div class="hb-row"><span>{{ t('flightbooking.taxes_fees') }}</span><b>{{ $__activeCurrencyCode }} 0.00</b></div>
                @if($__agentFee > 0)
                    <div class="hb-row td-agent-fee"><span><i class="fas fa-hand-holding-dollar"></i> {{ t('flightlist.your_fee') }}</span><b>+ {{ $__activeCurrencyCode }} {{ number_format($__agentFee, 2) }}</b></div>
                @endif
                <div class="hb-row fb-anc-sum" data-anc-sum hidden><span><i class="fas fa-couch"></i> Seats &amp; extras</span><b data-anc-sum-val></b></div>
                <div class="hb-total" data-anc-base="{{ round($__displayedFare, 2) }}" data-anc-fee="{{ round($__agentFee, 2) }}" data-anc-cur="{{ $__activeCurrencyCode }}">
                    <span>{{ t('flightbooking.total') }}</span>
                    <b data-anc-total>{{ $totalText }}</b>
                </div>
                @if($__agentFee > 0)
                    <p class="td-agent-fee-note">{{ t('flightbooking.agent_fee_note') }}</p>
                @endif
                <p class="td-secure hb-secure"><i class="fas fa-lock"></i> {{ t('hotelbooking.secure_payment') }}</p>
            </div>
        </aside>
    </form>
</div>

@include('common.checkout-script')

<script>
document.addEventListener('DOMContentLoaded', function () {
    var $ = window.jQuery;

    // Nationality: searchable (Select2) — type to filter countries
    if ($ && $.fn.select2) {
        $('.fb-nationality').each(function () {
            var $sel = $(this);
            $sel.select2({
                width: '100%',
                placeholder: $sel.data('placeholder') || '',
                dropdownParent: $sel.closest('.hb-input-wrap'),
            }).on('select2:select select2:clear', function () {
                // let the checkout validation (native listeners) clear the error
                this.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });
    }

    // Reserve: same form, plus reserve=1 → PNR is created now, no payment
    var reserveBtn = document.getElementById('fbReserve');
    var bookForm = document.getElementById('MSF-multiStepForm');
    if (reserveBtn && bookForm) {
        bookForm.addEventListener('submit', function (e) {
            var old = bookForm.querySelector('input[name="reserve"]');
            if (old) old.remove();
            if (e.submitter !== reserveBtn || e.defaultPrevented) return;
            var h = document.createElement('input');
            h.type = 'hidden'; h.name = 'reserve'; h.value = '1';
            bookForm.appendChild(h);
            reserveBtn.disabled = true;
            reserveBtn.querySelector('span').textContent = 'Reserving…';
            var pay = document.getElementById('fbConfirm');
            if (pay) { pay.classList.remove('is-loading'); pay.querySelector('span').textContent = @json(t('flightbooking.pay_now')); }
        });
        window.addEventListener('pageshow', function () { reserveBtn.disabled = false; reserveBtn.querySelector('span').textContent = 'Reservation Only'; });
    }

    // Development: fill all fields with dummy data
    var fillBtn = document.getElementById('fbFillTestData');
    if (!fillBtn) return;
    var firstNames = ['John', 'Sarah', 'Ali', 'Fatima', 'David', 'Emma', 'Omar', 'Aisha', 'James', 'Maria'];
    var lastNames  = ['Smith', 'Khan', 'Brown', 'Ahmed', 'Wilson', 'Malik', 'Taylor', 'Hassan'];
    var pick = function (a) { return a[Math.floor(Math.random() * a.length)]; };
    var digits = function (n) { var s = ''; while (s.length < n) s += Math.floor(Math.random() * 10); return s; };
    var thisYear = new Date().getFullYear();

    function setSelect(el, value) {
        var opts = Array.prototype.filter.call(el.options, function (o) { return o.value !== ''; });
        if (!opts.length) return;
        var match = opts.find(function (o) { return o.value === String(value); });
        el.value = (match || opts[Math.floor(opts.length / 2)]).value;
    }

    fillBtn.addEventListener('click', function () {
        var form = document.getElementById('MSF-multiStepForm');
        var first = pick(firstNames), last = pick(lastNames);
        form.querySelectorAll('input.fb-input, select.fb-input').forEach(function (el) {
            if (!el.name || el.readOnly || el.disabled) return;
            var n = el.name;
            if (el.tagName === 'INPUT') {
                if (/first_name/.test(n))      el.value = n.indexOf('user[') === 0 ? first : pick(firstNames);
                else if (/last_name/.test(n))  el.value = n.indexOf('user[') === 0 ? last : pick(lastNames);
                else if (/email/.test(n))      el.value = 'test' + digits(4) + '@example.com';
                else if (/phone/.test(n))      el.value = '+44 7' + digits(9);
                else if (/address/.test(n))    el.value = digits(2) + ' Test Street';
                else if (/city/.test(n))       el.value = 'London';
                else if (/passport_\d/.test(n) || /passport_[0-9]+$/.test(n)) el.value = 'AB' + digits(7);
            } else {
                if (/gender/.test(n))                     setSelect(el, 'm');
                else if (el.classList.contains('fb-nationality') || /country/.test(n)) setSelect(el, 'gb');
                else if (/day/.test(n))                   setSelect(el, String(1 + Math.floor(Math.random() * 28)).padStart(2, '0'));
                else if (/month/.test(n))                 setSelect(el, 1 + Math.floor(Math.random() * 12));
                else if (/issuance_year/.test(n))         setSelect(el, thisYear - 2);
                else if (/year_expiry/.test(n))           setSelect(el, thisYear + 5);
                else if (/year/.test(n))                  setSelect(el, null); // date of birth: middle of the allowed years for this traveller type
                if ($ && $(el).data('select2')) $(el).trigger('change.select2');
            }
            el.dispatchEvent(new Event('change', { bubbles: true }));
        });
        fillBtn.innerHTML = '<i class="fas fa-check"></i> Test Data Filled';
        setTimeout(function () { fillBtn.innerHTML = '<i class="fas fa-wand-magic-sparkles"></i> Fill Test Data'; }, 1500);
    });
});
</script>

<script>
// PKFARE seats + extra baggage (#fbAnc): load live, pick a seat per traveller and flight, keep totals in step
(function () {
    var box = document.getElementById('fbAnc');
    if (!box) return;
    var totalEl = document.querySelector('[data-anc-base]');
    var money = function (v) { return (totalEl ? totalEl.dataset.ancCur : '') + ' ' + Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    var activePax = 1;

    var fd = new FormData();
    fd.append('booking_data', box.dataset.bd);
    fd.append('_token', (document.querySelector('input[name="_token"]') || {}).value || '');
    fetch(box.dataset.ancUrl, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.status === 200 ? r.text() : ''; })
        .then(function (html) {
            if (!html.trim()) { unavailable(); return; }
            box.innerHTML = html;
            box.classList.add('is-ready');
            names();
        })
        .catch(unavailable);

    // nothing from the airline (API off for the account, no seat map on this route…) → say so, booking goes on as normal
    function unavailable() {
        box.innerHTML = '<p class="fb-anc-off"><i class="fas fa-couch"></i> <span><b>Seat selection &amp; extra baggage</b> are not available for this flight right now. Seats are assigned by the airline at check-in.</span></p>';
        box.classList.add('is-off');
    }

    // traveller names typed above appear on the seat / bag choices
    function nameOf(field, lfield, fallback) {
        var f = document.querySelector('[name="' + field + '"]'), l = document.querySelector('[name="' + lfield + '"]');
        var n = ((f && f.value) || '').trim() + ' ' + ((l && l.value) || '').trim();
        return n.trim() || fallback;
    }
    function names() {
        box.querySelectorAll('[data-anc-pax]').forEach(function (b) {
            var el = b.querySelector('.fb-anc-pax-name'); el.textContent = nameOf(b.dataset.nameField, b.dataset.lnameField, el.dataset.default);
        });
        box.querySelectorAll('[data-anc-bag-name]').forEach(function (el) { el.textContent = nameOf(el.dataset.ancBagName, el.dataset.lnameField, el.dataset.default); });
        picked();
    }
    document.addEventListener('input', function (e) { if (e.target.name && /first_name_|last_name_/.test(e.target.name)) names(); });

    function seatOf(pax, seg) { return box.querySelector('[data-anc-seat-input="' + pax + '-' + seg + '"]'); }
    function paint() {
        box.querySelectorAll('.fb-seat[data-token]').forEach(function (s) {
            var owner = null;
            box.querySelectorAll('[data-anc-seat-input$="-' + s.dataset.seg + '"]').forEach(function (inp) { if (inp.value === s.dataset.token) owner = inp.dataset.ancSeatInput.split('-')[0]; });
            s.classList.toggle('is-mine', !!owner);
            s.classList.toggle('is-other', !!owner && owner !== String(activePax));
            s.dataset.owner = owner || '';
            s.textContent = owner ? owner : s.dataset.seat;
        });
    }
    function picked() {
        var list = box.querySelector('[data-anc-picked]');
        var sum = 0, rows = [];
        box.querySelectorAll('[data-anc-seat-input]').forEach(function (inp) {
            if (!inp.value) return;
            var s = box.querySelector('.fb-seat[data-token="' + CSS.escape(inp.value) + '"]');
            if (!s) return;
            var pax = inp.dataset.ancSeatInput.split('-')[0];
            var pb = box.querySelector('[data-anc-pax="' + pax + '"] .fb-anc-pax-name');
            sum += parseFloat(s.dataset.price) || 0;
            var seg = box.querySelector('[data-anc-map="' + s.dataset.seg + '"] .fb-anc-seg-name');
            rows.push('<li><span><b>' + (pb ? pb.textContent : 'Traveller ' + pax) + '</b> · Seat ' + s.dataset.seat + (seg ? ' · ' + seg.textContent.trim() : '') + '</span><span class="fb-anc-picked-price">' + ((parseFloat(s.dataset.price) || 0) > 0 ? money(s.dataset.price) : 'Free') + '</span></li>');
        });
        var seatSum = sum;
        box.querySelectorAll('[data-anc-bag]').forEach(function (sel) { sum += parseFloat(sel.selectedOptions[0] ? sel.selectedOptions[0].dataset.price : 0) || 0; });
        if (list) list.innerHTML = rows.join('');
        // seat popup: total in its footer, short status + button text on the page
        var mSum = box.querySelector('[data-seat-modal-sum]');
        if (mSum) mSum.textContent = rows.length ? (seatSum > 0 ? money(seatSum) : 'Free') : '—';
        var oText = box.querySelector('[data-seat-open-text]');
        if (oText) oText.textContent = rows.length ? rows.length + ' seat' + (rows.length > 1 ? 's' : '') + ' selected' : 'No seats selected yet — pick a seat for each traveller on the seat map.';
        var oBtn = box.querySelector('[data-seat-open] span');
        if (oBtn) oBtn.textContent = rows.length ? 'Change seats' : 'Select seats';
        if (!totalEl) return;
        var base = parseFloat(totalEl.dataset.ancBase) || 0, fee = parseFloat(totalEl.dataset.ancFee) || 0;
        var row = document.querySelector('[data-anc-sum]');
        row.hidden = sum <= 0;
        document.querySelector('[data-anc-sum-val]').textContent = '+ ' + money(sum);
        document.querySelector('[data-anc-total]').textContent = money(base + fee + sum);
        var amt = document.querySelector('[data-anc-amount]'); if (amt) amt.textContent = money(base + sum);
    }

    // seat map popup: open / close (button, backdrop, Done, Esc); the page behind doesn't scroll
    var opener = null;
    function seatModal(open) {
        var m = box.querySelector('[data-seat-modal]');
        if (!m) return;
        m.hidden = !open;
        document.body.classList.toggle('fb-seat-lock', open);
        if (open) { paint(); var x = m.querySelector('.fb-seat-x'); if (x) x.focus(); }
        else if (opener) opener.focus();
    }
    document.addEventListener('keydown', function (e) {
        var m = box.querySelector('[data-seat-modal]');
        if (e.key === 'Escape' && m && !m.hidden) seatModal(false);
    });

    box.addEventListener('click', function (e) {
        var o = e.target.closest('[data-seat-open]');
        if (o) { opener = o; seatModal(true); return; }
        if (e.target.closest('[data-seat-close]')) { seatModal(false); return; }
        var p = e.target.closest('[data-anc-pax]');
        if (p) {
            activePax = +p.dataset.ancPax;
            box.querySelectorAll('[data-anc-pax]').forEach(function (b) { b.classList.toggle('is-active', b === p); });
            paint(); return;
        }
        var g = e.target.closest('[data-anc-seg]');
        if (g) {
            box.querySelectorAll('[data-anc-seg]').forEach(function (b) { b.classList.toggle('is-active', b === g); });
            box.querySelectorAll('[data-anc-map]').forEach(function (m) { m.hidden = m.dataset.ancMap !== g.dataset.ancSeg; });
            return;
        }
        var s = e.target.closest('.fb-seat[data-token]');
        if (!s) return;
        var inp = seatOf(activePax, s.dataset.seg);
        if (s.dataset.owner && s.dataset.owner !== String(activePax)) return; // taken by another traveller in this booking
        inp.value = inp.value === s.dataset.token ? '' : s.dataset.token; // click again = remove
        paint(); picked();
    });
    box.addEventListener('change', function (e) { if (e.target.matches('[data-anc-bag]')) picked(); });
})();
</script>
@endsection
