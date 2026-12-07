{{-- Expects: $tour (Tour|null — null on create, the model on edit),
     $packageTypes, $inclusions, $exclusions, $airports. Shared by
     create.blade.php / edit.blade.php so both stay pixel-identical except
     for the current-images gallery, which only makes sense on edit. --}}

@if($errors->any())
    <div class="bg-red-50 border border-red-200 rounded-2xl p-4 mb-5">
        <ul class="text-xs text-novadanger list-disc pl-5 space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

    <div class="lg:col-span-2 space-y-5">

        {{-- ===== BASIC INFORMATION ===== --}}
        <div class="tt-card bg-novacard rounded-2xl border border-novaborder shadow-sm p-4 sm:p-5">
            <h2 class="text-sm font-semibold text-novatext mb-4">Basic Information</h2>
            <div class="space-y-4">
                <div>
                    <label class="umf-label">Package Name <span class="umf-required">*</span></label>
                    <input type="text" name="name" class="umf-input" value="{{ old('name', $tour->name ?? '') }}" required>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="umf-label">Package Type <span class="umf-required">*</span></label>
                        <select name="packege_type" class="umf-input" required>
                            <option value="">Select Type</option>
                            @foreach($packageTypes as $type)
                                <option value="{{ $type->packege_type }}" {{ old('packege_type', $tour->packege_type ?? '') == $type->packege_type ? 'selected' : '' }}>{{ ucfirst($type->packege_type) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="umf-label">Location <span class="umf-required">*</span></label>
                        @php
                            $locVal = old('loaction', $tour->loaction ?? '');
                            $locSel = is_numeric($locVal) ? \App\Models\Location::find($locVal) : null;
                        @endphp
                        <select name="loaction" id="tourLocation" class="umf-input" required data-url="{{ request()->routeIs('agent.*') ? route('agent.tours.locations') : route('admin.tours.packages.locations') }}">
                            @if($locSel)<option value="{{ $locSel->id }}" selected>{{ $locSel->city }}, {{ $locSel->country }}</option>@endif
                        </select>
                        @if($locVal !== '' && !$locSel)<small class="text-danger">Old value "{{ $locVal }}" — please pick a location from the list.</small>@endif
                        @error('loaction')<small class="text-danger d-block">{{ $message }}</small>@enderror
                    </div>
                    <div>
                        <label class="umf-label">Leaving From</label>
                        <select name="leaving_from" class="umf-input airport-select" id="leaving_from">
                            <option value="">Select Airport</option>
                            @foreach($airports as $airport)
                                <option value="{{ $airport->id }}" data-airport="{{ $airport->airport }}" data-city="{{ $airport->city }}" data-country="{{ $airport->country }}" data-code="{{ $airport->code }}" {{ old('leaving_from', $tour->leaving_from ?? '') == $airport->id ? 'selected' : '' }}>{{ $airport->airport }} - {{ $airport->city }}, {{ $airport->country }} ({{ $airport->code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="umf-label">Going To</label>
                        <select name="going_to" class="umf-input airport-select" id="going_to">
                            <option value="">Select Airport</option>
                            @foreach($airports as $airport)
                                <option value="{{ $airport->id }}" data-airport="{{ $airport->airport }}" data-city="{{ $airport->city }}" data-country="{{ $airport->country }}" data-code="{{ $airport->code }}" {{ old('going_to', $tour->going_to ?? '') == $airport->id ? 'selected' : '' }}>{{ $airport->airport }} - {{ $airport->city }}, {{ $airport->country }} ({{ $airport->code }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-4">
                    <div>
                        <label class="umf-label">Currency <span class="umf-required">*</span></label>
                        {{-- All system currencies; new packages default to the system's active default currency --}}
                        @php
                            $umfCurrencies = \App\Models\Currencies::orderByDesc('currency_default')->orderByDesc('currency_status')->orderBy('currency_name')->get();
                            $umfCurrency   = old('currceny', $tour->currceny ?? optional(defaultCurrency())->currency_name);
                        @endphp
                        <select name="currceny" class="umf-input" required>
                            @if($umfCurrency && !$umfCurrencies->contains('currency_name', $umfCurrency))
                                <option value="{{ $umfCurrency }}" selected>{{ $umfCurrency }}</option>
                            @endif
                            @foreach($umfCurrencies as $cur)
                                <option value="{{ $cur->currency_name }}" {{ $umfCurrency == $cur->currency_name ? 'selected' : '' }}>{{ $cur->currency_name }}{{ $cur->currency_status == '1' ? '' : ' (inactive)' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="umf-label">Price <span class="umf-required">*</span></label>
                        <input type="number" name="price" class="umf-input" value="{{ old('price', $tour->price ?? '') }}" required>
                    </div>
                    <div>
                        <label class="umf-label">Duration <span class="umf-required">*</span></label>
                        <input type="text" name="duration" class="umf-input" placeholder="e.g., 1 Day, 7 Days / 6 Nights" value="{{ old('duration', $tour->duration ?? '') }}" required>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== TOUR AVAILABILITY: Fixed Date (schedule below) or Open Date (daily available) ===== --}}
        @php
            $umfAvail   = old('availability_type', $tour->availability_type ?? 'fixed');
            $umfDays    = array_map('intval', (array) old('available_days', $tour && $tour->available_days ? $tour->available_days : array_keys(\App\Models\Tour::WEEKDAYS)));
            $umfTimes   = array_values(array_filter((array) old('departure_time', $tour->departure_time ?? []))) ?: [''];
        @endphp
        <div class="tt-card bg-novacard rounded-2xl border border-novaborder shadow-sm p-4 sm:p-5 umf-avail" id="umfAvail">
            <h2 class="text-sm font-semibold text-novatext mb-4">Tour Availability</h2>
            <div class="umf-avail-types" role="radiogroup" aria-label="Tour Availability Type">
                <label class="umf-avail-type">
                    <input type="radio" name="availability_type" value="fixed" {{ $umfAvail === 'open' ? '' : 'checked' }}>
                    <span><i class="bi bi-calendar-event"></i> <b>Fixed Date</b><small>Runs on the scheduled dates only</small></span>
                </label>
                <label class="umf-avail-type">
                    <input type="radio" name="availability_type" value="open" {{ $umfAvail === 'open' ? 'checked' : '' }}>
                    <span><i class="bi bi-calendar-range"></i> <b>Open Date (Daily Available)</b><small>Customers choose their own travel date</small></span>
                </label>
            </div>
            @error('availability_type')<small class="text-danger d-block">{{ $message }}</small>@enderror

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 umf-avail-pane" data-avail-pane="fixed">
                <div>
                    <label class="umf-label">Check-in Date <span class="umf-required">*</span></label>
                    <input type="date" name="checkin_date" class="umf-input" required value="{{ old('checkin_date', optional($tour->checkin_date ?? null)->format('Y-m-d')) }}">
                </div>
                <div>
                    <label class="umf-label">Check-out Date <span class="umf-required">*</span></label>
                    <input type="date" name="checkout_date" class="umf-input" required value="{{ old('checkout_date', optional($tour->checkout_date ?? null)->format('Y-m-d')) }}">
                </div>
            </div>

            <div class="umf-avail-pane" data-avail-pane="open">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="umf-label">Availability Start Date</label>
                        <input type="date" name="availability_start_date" class="umf-input" value="{{ old('availability_start_date', optional($tour->availability_start_date ?? null)->format('Y-m-d')) }}">
                        <small class="umf-hint">Leave empty to start from tomorrow.</small>
                    </div>
                    <div>
                        <label class="umf-label">Availability End Date</label>
                        <input type="date" name="availability_end_date" class="umf-input" value="{{ old('availability_end_date', optional($tour->availability_end_date ?? null)->format('Y-m-d')) }}">
                        <small class="umf-hint">Leave empty for unlimited future availability.</small>
                    </div>
                </div>
                <div class="umf-avail-block">
                    <label class="umf-label">Available Days <span class="umf-required">*</span></label>
                    <div class="umf-days">
                        @foreach(\App\Models\Tour::WEEKDAYS as $num => $dayName)
                            <label class="umf-day"><input type="checkbox" name="available_days[]" value="{{ $num }}" {{ in_array($num, $umfDays, true) ? 'checked' : '' }}><span>{{ substr($dayName, 0, 3) }}</span></label>
                        @endforeach
                    </div>
                    <div class="umf-field-error" id="umfDaysError" hidden><i class="bi bi-exclamation-circle"></i> Select at least one available day.</div>
                    @error('available_days')<small class="text-danger d-block">{{ $message }}</small>@enderror
                </div>
                <div class="umf-avail-block">
                    <label class="umf-label">Daily Departure Time</label>
                    <div class="umf-times" id="umfTimes">
                        @foreach($umfTimes as $time)
                            <div class="umf-time"><input type="time" name="departure_time[]" class="umf-input" value="{{ $time }}"><button type="button" class="umf-time-remove" title="Remove time"><i class="bi bi-x-lg"></i></button></div>
                        @endforeach
                    </div>
                    <button type="button" class="umf-select-all" id="umfAddTime"><i class="bi bi-plus-lg"></i> <span>Add departure time</span></button>
                    <small class="umf-hint d-block">Optional. With several times the customer picks one.</small>
                    @error('departure_time.*')<small class="text-danger d-block">{{ $message }}</small>@enderror
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="umf-label">Maximum Participants / Daily Capacity</label>
                        <input type="number" name="daily_capacity" class="umf-input" min="1" placeholder="Unlimited" value="{{ old('daily_capacity', $tour->daily_capacity ?? '') }}">
                    </div>
                    <div>
                        <label class="umf-label">Minimum Participants</label>
                        <input type="number" name="min_participants" class="umf-input" min="1" placeholder="No minimum" value="{{ old('min_participants', $tour->min_participants ?? '') }}">
                    </div>
                </div>
                @error('daily_capacity')<small class="text-danger d-block">{{ $message }}</small>@enderror
                @error('min_participants')<small class="text-danger d-block">{{ $message }}</small>@enderror
            </div>
        </div>

        {{-- ===== STAY DETAILS ===== --}}
        <div class="tt-card bg-novacard rounded-2xl border border-novaborder shadow-sm p-4 sm:p-5">
            <h2 class="text-sm font-semibold text-novatext mb-4">Stay Details</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="umf-label">Days</label>
                    <input type="number" name="days" class="umf-input" min="0" value="{{ old('days', $tour->days ?? '') }}">
                </div>
                <div>
                    <label class="umf-label">Nights</label>
                    <input type="number" name="nights" class="umf-input" min="0" value="{{ old('nights', $tour->nights ?? '') }}">
                </div>
                <div>
                    <label class="umf-label">Class</label>
                    <select name="class" class="umf-input">
                        <option value="">Select Class</option>
                        @foreach(['economy' => 'Economy', 'business' => 'Business', 'first' => 'First Class'] as $val => $label)
                            <option value="{{ $val }}" {{ old('class', $tour->class ?? '') == $val ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="umf-label">Hotel Stars</label>
                    <select name="stars" class="umf-input">
                        <option value="">Select Stars</option>
                        @foreach(['3','4','5'] as $s)
                            <option value="{{ $s }}" {{ old('stars', $tour->stars ?? '') == $s ? 'selected' : '' }}>{{ $s }} Star</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        {{-- ===== GUEST DETAILS ===== --}}
        <div class="tt-card bg-novacard rounded-2xl border border-novaborder shadow-sm p-4 sm:p-5">
            <h2 class="text-sm font-semibold text-novatext mb-4">Guest Details</h2>
            <div class="grid grid-cols-3 gap-4">
                <div>
                    <label class="umf-label">Adults <span class="umf-required">*</span></label>
                    <input type="number" name="adults" class="umf-input" min="0" required value="{{ old('adults', $tour->adults ?? '1') }}">
                </div>
                <div>
                    <label class="umf-label">Children <span class="umf-required">*</span></label>
                    <input type="number" name="childs" class="umf-input" min="0" required value="{{ old('childs', $tour->childs ?? '0') }}">
                </div>
                <div>
                    <label class="umf-label">Infants <span class="umf-required">*</span></label>
                    <input type="number" name="infants" class="umf-input" min="0" required value="{{ old('infants', $tour->infants ?? '0') }}">
                </div>
            </div>
        </div>

        {{-- ===== DESCRIPTION & POLICY (rich text, per language) ===== --}}
        @php
            $umfLanguages = \App\Models\Language::where('status', 1)->orderByDesc('is_default')->orderBy('sort_order')->get();
            $umfDefaultLang = optional($umfLanguages->firstWhere('is_default', true))->code ?? 'en';
            $umfFlags = ['en' => 'gb', 'nl' => 'nl', 'fr' => 'fr', 'de' => 'de', 'es' => 'es', 'it' => 'it', 'ar' => 'ae', 'tr' => 'tr', 'ru' => 'ru', 'cn' => 'cn', 'zh' => 'cn', 'ja' => 'jp', 'ko' => 'kr', 'ur' => 'pk', 'pt' => 'pt', 'hi' => 'in'];
            $umfTr = $tour->translations ?? [];
            // Saved value for a language; packages from before translations show their desc / policy under the default language
            $umfVal = function ($code, $field) use ($umfTr, $tour, $umfDefaultLang) {
                $saved = $umfTr[$code][$field] ?? null;
                if (blank($saved) && $tour && $code === $umfDefaultLang) $saved = $tour->{$field};
                return old("translations.$code.$field", $saved ?? '');
            };
        @endphp
        <div class="tt-card bg-novacard rounded-2xl border border-novaborder shadow-sm p-4 sm:p-5 umf-translations" id="umfTranslations">
            <div class="umf-tr-head">
                <h2 class="text-sm font-semibold text-novatext">Description &amp; Policy</h2>
                <small class="umf-tr-hint"><i class="bi bi-info-circle"></i> {{ strtoupper($umfDefaultLang) }} is required; other languages fall back to it when left empty.</small>
            </div>
            <nav class="umf-lang-tabs" role="tablist">
                @foreach($umfLanguages as $lang)
                    <button type="button" class="umf-lang-tab {{ $loop->first ? 'is-active' : '' }}" data-lang-tab="{{ $lang->code }}" role="tab" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                        @if(isset($umfFlags[$lang->code]))<span class="fi fi-{{ $umfFlags[$lang->code] }}"></span>@endif
                        {{ $lang->name }}<i class="umf-lang-dot" data-lang-dot="{{ $lang->code }}" hidden></i>
                    </button>
                @endforeach
            </nav>
            @foreach($umfLanguages as $lang)
                @php $code = $lang->code; @endphp
                <div class="umf-lang-pane" data-lang-pane="{{ $code }}" dir="{{ $lang->direction === 'rtl' ? 'rtl' : 'ltr' }}" @unless($loop->first) hidden @endunless>
                    <div class="umf-tr-field">
                        <label class="umf-label">Description ({{ $lang->name }}) @if($code === $umfDefaultLang)<span class="umf-required">*</span>@endif</label>
                        <textarea data-rich @if($code === $umfDefaultLang) data-required="Description ({{ $lang->name }})" @endif name="translations[{{ $code }}][desc]" rows="5" placeholder="Write a short description about this tour package in {{ $lang->name }}…">{{ $umfVal($code, 'desc') }}</textarea>
                    </div>
                    <div class="umf-tr-field">
                        <label class="umf-label">Policy ({{ $lang->name }}) @if($code === $umfDefaultLang)<span class="umf-required">*</span>@endif</label>
                        <textarea data-rich @if($code === $umfDefaultLang) data-required="Policy ({{ $lang->name }})" @endif name="translations[{{ $code }}][policy]" rows="4" placeholder="Cancellation, refund or other policy details in {{ $lang->name }}…">{{ $umfVal($code, 'policy') }}</textarea>
                    </div>
                </div>
            @endforeach
            @error('desc')<div class="umf-img-errors">The {{ strtoupper($umfDefaultLang) }} description is required.</div>@enderror
            @error('policy')<div class="umf-img-errors">The {{ strtoupper($umfDefaultLang) }} policy is required.</div>@enderror
        </div>

        {{-- ===== INCLUSIONS & EXCLUSIONS ===== --}}
        <div class="tt-card bg-novacard rounded-2xl border border-novaborder shadow-sm p-4 sm:p-5">
            <h2 class="text-sm font-semibold text-novatext mb-4">Inclusions &amp; Exclusions</h2>
            {{-- Inclusions and Exclusions side by side (stacked on small screens) --}}
            <div class="umf-incl-grid">
                <div>
                    <div class="umf-check-head">
                        <label class="umf-label">Inclusions</label>
                        <button type="button" class="umf-select-all" data-select-all="inclusions"><i class="bi bi-check2-all"></i> <span>Select all</span></button>
                    </div>
                    <div class="umf-checklist" data-checklist="inclusions">
                        @php $selectedInclusions = old('inclusions', $tour->inclusions ?? []); @endphp
                        @foreach($inclusions as $inclusion)
                            <label>
                                <input type="checkbox" name="inclusions[]" value="{{ $inclusion->id }}" {{ in_array($inclusion->id, $selectedInclusions) ? 'checked' : '' }}>
                                {{ $inclusion->name }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <div>
                    <div class="umf-check-head">
                        <label class="umf-label">Exclusions</label>
                        <button type="button" class="umf-select-all" data-select-all="exclusions"><i class="bi bi-check2-all"></i> <span>Select all</span></button>
                    </div>
                    <div class="umf-checklist" data-checklist="exclusions">
                        @php $selectedExclusions = old('exclusions', $tour->exclusions ?? []); @endphp
                        @foreach($exclusions as $exclusion)
                            <label>
                                <input type="checkbox" name="exclusions[]" value="{{ $exclusion->id }}" {{ in_array($exclusion->id, $selectedExclusions) ? 'checked' : '' }}>
                                {{ $exclusion->name }}
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ===== SIDEBAR ===== --}}
    <div class="space-y-5">
        <div class="tt-card bg-novacard rounded-2xl border border-novaborder shadow-sm p-4 sm:p-5">
            <h2 class="text-sm font-semibold text-novatext mb-4">Status &amp; Visibility</h2>
            <div class="space-y-4">
                {{-- Status / Featured: on-off switches (hidden 0 is sent when the switch is off) --}}
                @php
                    $umfStatusOn   = old('status', $tour->status ?? '1') == '1';
                    $umfFeaturedOn = old('featured', $tour->featured ?? '0') == '1';
                @endphp
                <div class="umf-switch-row">
                    <span class="umf-label">Status</span>
                    <input type="hidden" name="status" value="0">
                    <label class="umf-switch">
                        <input type="checkbox" name="status" value="1" {{ $umfStatusOn ? 'checked' : '' }}>
                        <span class="umf-switch-track"></span>
                        <span class="umf-switch-text" data-on="Active" data-off="Inactive"></span>
                    </label>
                </div>
                <div class="umf-switch-row">
                    <span class="umf-label">Featured</span>
                    <input type="hidden" name="featured" value="0">
                    <label class="umf-switch">
                        <input type="checkbox" name="featured" value="1" {{ $umfFeaturedOn ? 'checked' : '' }}>
                        <span class="umf-switch-track"></span>
                        <span class="umf-switch-text" data-on="Yes" data-off="No"></span>
                    </label>
                </div>
                <div>
                    <label class="umf-label">Rating <span class="umf-required">*</span></label>
                    <input type="text" name="rating" class="umf-input" required placeholder="e.g., 4.5" value="{{ old('rating', $tour->rating ?? '') }}">
                </div>
            </div>
        </div>

        {{-- Package images: drag & drop, live previews, remove (max 10 incl. saved ones) --}}
        @php $savedImages = $tour ? $tour->images : collect(); @endphp
        <div class="tt-card bg-novacard rounded-2xl border border-novaborder shadow-sm p-4 sm:p-5 umf-images" id="umfImages"
             data-max="10" data-saved="{{ $savedImages->count() }}">
            <div class="umf-images-head">
                <span class="umf-images-title"><i class="bi bi-images"></i> Package Images</span>
                <span class="umf-images-count"><span id="umfImgCount">{{ $savedImages->count() }}</span> / 10 Images</span>
            </div>

            <div class="umf-drop" id="umfDrop" tabindex="0" role="button" aria-label="Upload package images">
                <i class="bi bi-cloud-arrow-up umf-drop-icon"></i>
                <strong>Upload Package Images</strong>
                <span>Drag &amp; drop images here or click to upload</span>
                <small>Supported formats: JPG, PNG, WEBP &nbsp;|&nbsp; Maximum file size: 5MB per image</small>
                <button type="button" class="umf-drop-btn" id="umfChoose"><i class="bi bi-folder2-open"></i> Choose Files</button>
            </div>
            <input type="file" name="images[]" id="umfFileInput" class="umf-file-hidden" multiple accept="image/jpeg,image/png,image/webp">

            <div class="umf-img-errors" id="umfImgErrors" hidden></div>
            @error('images')<div class="umf-img-errors">{{ $message }}</div>@enderror
            @error('images.*')<div class="umf-img-errors">{{ $message }}</div>@enderror

            <div class="umf-img-grid" id="umfImgGrid">
                @foreach($savedImages as $image)
                    <div class="umf-img-card" data-existing="{{ $image->id }}">
                        <img src="{{ asset('public/assets/images/' . $image->image) }}" alt="">
                        <button type="button" class="umf-img-remove" title="Delete image"
                                data-delete-url="{{ route($deleteImageRouteName ?? 'admin.tours.packages.delete-image', $image->id) }}"><i class="bi bi-x-lg"></i></button>
                        <span class="umf-img-tag">Saved</span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="space-y-2">
            <button type="submit" class="umf-btn-nova umf-btn-primary w-full py-3 text-sm font-semibold">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                {{ $tour ? 'Update Package' : 'Create Package' }}
            </button>
            <a href="{{ $backUrl ?? route('admin.tours.packages.index') }}" class="umf-btn-nova w-full py-3 text-sm font-semibold text-center">
                Cancel
            </a>
        </div>
    </div>
</div>

{{-- No delete-image <form>s here: this partial sits inside the package form, and a nested form's
     _method=DELETE would turn "Update" into "delete package". Saved images are deleted via AJAX. --}}

@push('scripts')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/flag-icons/7.2.3/css/flag-icons.min.css">
<script src="https://cdn.ckeditor.com/ckeditor5/39.0.1/classic/ckeditor.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function() {
    function formatAirport(option) {
        if (!option.id) return option.text;
        var $o = $(option.element);
        return $('<div><strong>' + $o.data('airport') + ' (' + $o.data('code') + ')</strong><br><small>' + $o.data('city') + ', ' + $o.data('country') + '</small></div>');
    }
    function formatAirportSelection(option) {
        if (!option.id) return option.text;
        var $o = $(option.element);
        return $o.data('airport') + ' (' + $o.data('code') + ')';
    }
    // Inclusions / Exclusions: Select all ⇄ Deselect all
    document.querySelectorAll('[data-select-all]').forEach(btn => {
        const list = document.querySelector(`[data-checklist="${btn.dataset.selectAll}"]`);
        if (!list) return;
        const boxes = () => [...list.querySelectorAll('input[type=checkbox]')];
        const refresh = () => {
            const all = boxes().length > 0 && boxes().every(b => b.checked);
            btn.querySelector('span').textContent = all ? 'Deselect all' : 'Select all';
            btn.classList.toggle('is-all', all);
            btn.disabled = !boxes().length;
        };
        btn.addEventListener('click', () => { const all = boxes().every(b => b.checked); boxes().forEach(b => { b.checked = !all; }); refresh(); });
        list.addEventListener('change', refresh);
        refresh();
    });

    // Duration is free text for tours (any value the client wants). Check-out just can't be before check-in.
    (function () {
        const ci = document.querySelector('[name="checkin_date"]'), co = document.querySelector('[name="checkout_date"]');
        if (!ci || !co) return;
        const sync = () => {
            if (ci.value) { co.min = ci.value; if (co.value && co.value < ci.value) co.value = ci.value; }
            else co.removeAttribute('min');
        };
        ci.addEventListener('change', sync); sync();
    })();

    // ===== Tour availability: Fixed Date / Open Date panes =====
    (function () {
        const box = document.getElementById('umfAvail');
        if (!box) return;
        const panes = box.querySelectorAll('[data-avail-pane]');
        const apply = () => {
            const type = box.querySelector('[name="availability_type"]:checked')?.value || 'fixed';
            // the hidden pane's fields are disabled, so they are neither checked nor sent (a saved schedule stays as it is)
            panes.forEach(p => { const on = p.dataset.availPane === type; p.hidden = !on; p.querySelectorAll('input').forEach(i => i.disabled = !on); });
        };
        box.addEventListener('change', e => {
            if (e.target.name === 'availability_type') apply();
            if (e.target.name === 'available_days[]') document.getElementById('umfDaysError').hidden = true;
        });
        apply();

        const times = document.getElementById('umfTimes');
        const row = () => times.querySelector('.umf-time');
        document.getElementById('umfAddTime').addEventListener('click', () => {
            if (times.children.length >= 10) return;
            const r = row().cloneNode(true);
            r.querySelector('input').value = '';
            times.appendChild(r);
            r.querySelector('input').focus();
        });
        times.addEventListener('click', e => {
            const rm = e.target.closest('.umf-time-remove');
            if (!rm) return;
            if (times.children.length > 1) rm.closest('.umf-time').remove();
            else row().querySelector('input').value = '';
        });
        const start = box.querySelector('[name="availability_start_date"]'), end = box.querySelector('[name="availability_end_date"]');
        const syncEnd = () => { start.value ? end.min = start.value : end.removeAttribute('min'); };
        start.addEventListener('change', syncEnd); syncEnd();
    })();

    // ===== Required fields: show messages before the form is sent =====
    (function () {
        const form = document.getElementById('umfImages')?.closest('form') || document.querySelector('#umfPage form');
        if (!form) return;
        form.setAttribute('novalidate', 'novalidate'); // we show our own messages (CKEditor / Select2 fields included)

        const labelOf = el => {
            if (el.dataset.required) return el.dataset.required;
            const lab = el.closest('div')?.querySelector('.umf-label');
            return lab ? lab.textContent.replace('*', '').trim() : (el.name || 'This field');
        };
        const isEmpty = el => {
            const v = el.tagName === 'TEXTAREA' && el.hasAttribute('data-rich')
                ? el.value.replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ')
                : el.value;
            return String(v ?? '').trim() === '';
        };
        // Where the message goes: under the Select2 box / CKEditor if present, else under the field
        const anchorOf = el => {
            if (el.hasAttribute('data-rich')) return el.nextElementSibling?.classList.contains('ck-editor') ? el.nextElementSibling : el;
            const s2 = el.nextElementSibling;
            return s2 && s2.classList.contains('select2') ? s2 : el;
        };
        const clear = el => {
            el.classList.remove('umf-invalid');
            anchorOf(el).classList.remove('umf-invalid');
            el.closest('div')?.querySelector(':scope > .umf-field-error')?.remove();
        };
        const show = (el, msg) => {
            const a = anchorOf(el);
            el.classList.add('umf-invalid'); a.classList.add('umf-invalid');
            const box = el.closest('div');
            if (!box.querySelector(':scope > .umf-field-error')) {
                const m = document.createElement('div');
                m.className = 'umf-field-error';
                m.innerHTML = '<i class="bi bi-exclamation-circle"></i> ' + msg;
                a.after(m);
            }
        };

        function fields() { return [...form.querySelectorAll('[required], textarea[data-required]')].filter(el => !el.disabled); }

        form.addEventListener('submit', e => {
            document.querySelectorAll('.ck-editor__editable').forEach(ed => ed.ckeditorInstance?.updateSourceElement());
            let first = null;
            fields().forEach(el => {
                clear(el);
                let msg = null;
                if (isEmpty(el)) msg = labelOf(el) + ' is required.';
                else if (el.type === 'number' && el.min !== '' && +el.value < +el.min) msg = labelOf(el) + ' must be at least ' + el.min + '.';
                if (msg) { show(el, msg); first ??= el; }
            });
            // Open Date: at least one weekday
            const daysErr = document.getElementById('umfDaysError');
            if (daysErr) {
                const open = form.querySelector('[name="availability_type"][value="open"]')?.checked;
                daysErr.hidden = !open || !!form.querySelector('[name="available_days[]"]:checked');
                if (!daysErr.hidden) first ??= daysErr;
            }
            if (!first) return;
            e.preventDefault();
            e.stopImmediatePropagation();
            // Open the language tab holding the first error, then bring it into view
            const pane = first.closest('[data-lang-pane]');
            if (pane && pane.hidden) document.querySelector(`[data-lang-tab="${pane.dataset.langPane}"]`)?.click();
            setTimeout(() => anchorOf(first).scrollIntoView({ behavior: 'smooth', block: 'center' }), 50);
        }, true);

        // Remove a message as soon as the field is filled
        form.addEventListener('input', e => { if (e.target.matches('[required]')) clear(e.target); });
        form.addEventListener('change', e => { if (e.target.matches('[required]')) clear(e.target); });
        $(form).on('select2:select', 'select', function () { clear(this); });
        form.addEventListener('keyup', e => {
            const ed = e.target.closest('.ck-editor');
            const ta = ed?.previousElementSibling;
            if (ta?.matches('textarea[data-required]')) { ed.querySelector('.ck-editor__editable')?.ckeditorInstance?.updateSourceElement(); if (!isEmpty(ta)) clear(ta); }
        });
    })();

    // ===== Description & Policy: language tabs + CKEditor (same editor as hotels/blog) =====
    (function () {
        const box = document.getElementById('umfTranslations');
        if (!box) return;
        const editors = [];
        function initEditors(pane) {
            if (!window.ClassicEditor || pane.dataset.editors) return;
            pane.dataset.editors = '1';
            const rtl = pane.getAttribute('dir') === 'rtl';
            pane.querySelectorAll('textarea[data-rich]').forEach(ta => {
                ClassicEditor.create(ta, {
                    toolbar: ['heading', '|', 'bold', 'italic', 'link', 'bulletedList', 'numberedList', '|', 'blockQuote', 'insertTable', '|', 'undo', 'redo'],
                    language: { ui: 'en', content: rtl ? 'ar' : 'en' },
                    placeholder: ta.getAttribute('placeholder') || ''
                }).then(ed => {
                    editors.push(ed);
                    ed.model.document.on('change:data', () => { ed.updateSourceElement(); markFilled(pane); });
                }).catch(err => console.error(err));
            });
        }
        function markFilled(pane) {
            const filled = [...pane.querySelectorAll('textarea')].some(t => t.value.replace(/<[^>]*>|&nbsp;/g, '').trim() !== '');
            const dot = box.querySelector(`[data-lang-dot="${pane.dataset.langPane}"]`);
            if (dot) dot.hidden = !filled;
        }
        const tabs = box.querySelectorAll('[data-lang-tab]');
        tabs.forEach(tab => tab.addEventListener('click', () => {
            tabs.forEach(t => { const on = t === tab; t.classList.toggle('is-active', on); t.setAttribute('aria-selected', on); });
            box.querySelectorAll('[data-lang-pane]').forEach(p => { p.hidden = p.dataset.langPane !== tab.dataset.langTab; if (!p.hidden) initEditors(p); });
        }));
        box.querySelectorAll('[data-lang-pane]').forEach(p => { markFilled(p); if (!p.hidden) initEditors(p); });
        // Make sure every editor has written its HTML back before the form posts
        box.closest('form')?.addEventListener('submit', () => editors.forEach(ed => ed.updateSourceElement()));
    })();

    // ===== Package images uploader =====
    (function () {
        const box = document.getElementById('umfImages');
        if (!box) return;
        const MAX = +box.dataset.max, MAX_SIZE = 5 * 1024 * 1024, TYPES = ['image/jpeg', 'image/png', 'image/webp'];
        const input = document.getElementById('umfFileInput'), grid = document.getElementById('umfImgGrid');
        const drop = document.getElementById('umfDrop'), errBox = document.getElementById('umfImgErrors');
        let files = [];          // [{file, url}]
        const savedCards = () => grid.querySelectorAll('[data-existing]');

        function errors(list) {
            errBox.hidden = !list.length;
            errBox.innerHTML = list.map(m => `<div><i class="bi bi-exclamation-circle"></i> ${m.replace(/[&<>]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;'}[c]))}</div>`).join('');
        }

        function add(list) {
            const msgs = [];
            for (const f of list) {
                if (!TYPES.includes(f.type)) { msgs.push(`${f.name}: only JPG, PNG or WEBP images are allowed.`); continue; }
                if (f.size > MAX_SIZE) { msgs.push(`${f.name}: larger than 5MB.`); continue; }
                if (savedCards().length + files.length >= MAX) { msgs.push(`Maximum ${MAX} images per package — ${f.name} was not added.`); continue; }
                files.push({ file: f, url: URL.createObjectURL(f) });
            }
            errors(msgs);
            sync();
        }

        function remove(i) {
            URL.revokeObjectURL(files[i].url);
            files.splice(i, 1);
            errors([]);
            sync();
        }

        // Rebuild the real <input type=file> from state so the normal form submit sends exactly these files
        function sync() {
            const dt = new DataTransfer();
            files.forEach(f => dt.items.add(f.file));
            input.files = dt.files;


            grid.querySelectorAll('[data-new]').forEach(el => el.remove());
            files.forEach((f, i) => {
                const card = document.createElement('div');
                card.className = 'umf-img-card';
                card.dataset.new = i;
                card.innerHTML = `<img alt=""><button type="button" class="umf-img-remove" title="Remove"><i class="bi bi-x-lg"></i></button>`;
                card.querySelector('img').src = f.url;
                grid.appendChild(card);
            });

            const total = savedCards().length + files.length;
            document.getElementById('umfImgCount').textContent = total;
            drop.classList.toggle('is-full', total >= MAX);
        }

        grid.addEventListener('click', e => {
            const card = e.target.closest('.umf-img-card');
            if (!card) return;
            const rm = e.target.closest('.umf-img-remove');
            if (rm) {
                if (card.dataset.new !== undefined) { remove(+card.dataset.new); return; }
                // Saved image: delete on the server (AJAX), then drop the card
                if (!confirm('Delete this image?')) return;
                rm.disabled = true;
                fetch(rm.dataset.deleteUrl, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                }).then(r => r.ok ? r.json() : Promise.reject(r.status)).then(() => {
                    card.remove(); errors([]); sync();
                }).catch(() => { rm.disabled = false; errors(['Could not delete the image. Please try again.']); });
                return;
            }
        });

        const pick = () => { const picker = document.createElement('input'); picker.type = 'file'; picker.multiple = true; picker.accept = input.accept; picker.onchange = () => add([...picker.files]); picker.click(); };
        drop.addEventListener('click', pick);
        drop.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); } });
        ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('is-drag'); }));
        ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('is-drag'); }));
        drop.addEventListener('drop', e => add([...e.dataTransfer.files]));
        window.addEventListener('beforeunload', () => files.forEach(f => URL.revokeObjectURL(f.url)));
        sync();
    })();

    // Location: all locations, 10 at a time, filtered as the admin types, more load on scroll
    $('#tourLocation').select2({
        placeholder: 'Search location…',
        allowClear: true,
        width: '100%',
        minimumInputLength: 0,
        ajax: {
            url: $('#tourLocation').data('url'),
            dataType: 'json',
            delay: 250,
            data: p => ({ q: p.term || '', page: p.page || 1 }),
            processResults: d => d,
            cache: true
        }
    }).on('select2:open', function () {
        setTimeout(() => document.querySelector('.select2-container--open .select2-search__field')?.focus(), 0);
    });

    $('.airport-select').select2({
        placeholder: 'Select Airport',
        allowClear: true,
        templateResult: formatAirport,
        templateSelection: formatAirportSelection
    });
});
</script>
@endpush
