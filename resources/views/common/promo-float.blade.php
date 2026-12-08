@php
    $currentLocale = app()->getLocale();
    $isDemoSite = request()->getSchemeAndHttpHost() === 'https://demo.travelbookingpanel.com';

    // Load promo translations
    $promoTransPath = resource_path("lang/{$currentLocale}/promo.json");
    $promoTrans = file_exists($promoTransPath)
        ? json_decode(file_get_contents($promoTransPath), true)
        : [];
@endphp

{{-- Demo Environment Notice: only on demo.travelbookingpanel.com and localhost (by host, not APP_ENV,
     so a client site left on APP_ENV=local never shows it); once per browser session --}}
@if(in_array(strtolower(request()->getHost()), ['demo.travelbookingpanel.com', 'localhost', '127.0.0.1'], true))
<div id="demoNotice" class="demo-notice" role="dialog" aria-modal="true" aria-labelledby="demoNoticeTitle" hidden>
    <div class="demo-notice-overlay" data-demo-notice-close></div>
    <div class="demo-notice-panel">
        <div class="demo-notice-top">
            <img src="{{ getSettingImage('business_logo', 'branding') }}" alt="TravelBookingPanel" class="demo-notice-logo">
        </div>

        <div class="demo-notice-body">
            <div class="demo-notice-banner">
                <span class="demo-notice-icon is-plain"><i class="fas fa-circle-info"></i></span>
                <div class="demo-notice-text">
                    <h2 id="demoNoticeTitle">Important Notice: Demo Environment</h2>
                    <p>Welcome to the TravelBookingPanel demo! This environment allows you to explore the platform, test its features and experience the booking workflow.</p>
                </div>
                <svg class="demo-notice-plane" viewBox="0 0 320 110" aria-hidden="true">
                    <path d="M14 96c0-9 7-15 15-15 3-8 11-13 19-11 5-5 15-5 20 1 8 0 13 6 13 13v12H14z" fill="#e5e7eb"/>
                    <path d="M252 98c0-8 6-13 13-13 3-7 10-11 17-9 5-4 13-4 17 1 7 0 11 5 11 11v10h-58z" fill="#e5e7eb"/>
                    <path d="M92 70l170-46c14-4 27 0 30 7 2 7-6 15-20 19L120 92z" fill="#f9fafb" stroke="#9ca3af" stroke-width="2"/>
                    <path d="M150 58l-48-34h-18l38 44zM176 80l-20 30h18l40-38z" fill="#6b7280"/>
                    <path d="M98 72l-26-30H58l20 40z" fill="#6b7280"/>
                    <path d="M160 64h90" stroke="#9ca3af" stroke-width="3" stroke-dasharray="3 5"/>
                </svg>
            </div>

            <div class="demo-notice-item">
                <span class="demo-notice-icon"><i class="fas fa-flask"></i></span>
                <div class="demo-notice-text">
                    <h3>Demo Testing – No Real Bookings or Payments</h3>
                    <p>All transactions performed on this demo are for testing purposes only. No actual payments will be processed, flight tickets will be issued, or hotel reservations will be confirmed.</p>
                </div>
            </div>

            <div class="demo-notice-item">
                <span class="demo-notice-icon"><i class="fas fa-coins"></i></span>
                <div class="demo-notice-text">
                    <h3>Sample Pricing &amp; Availability</h3>
                    <p>Flight, hotel, tour and Umrah prices are retrieved from supplier testing environments. Displayed rates, availability and booking information are for demonstration purposes and may differ from actual supplier data.</p>
                </div>
            </div>

            <div class="demo-notice-item is-featured">
                <span class="demo-notice-icon"><i class="fas fa-key"></i></span>
                <div class="demo-notice-text">
                    <h3>Connect Your Own API Credentials</h3>
                    <p>When deploying your own TravelBookingPanel platform, configure your supplier and payment gateway credentials to activate your integrations.</p>
                    <div class="demo-notice-creds">
                        <div class="demo-notice-cred">
                            <i class="fas fa-layer-group"></i>
                            <div>
                                <h4>Supplier API Credentials</h4>
                                <p>Connect providers such as Amadeus, Sabre, Duffel, WebBeds, Hotelbeds and others.</p>
                                <span class="demo-notice-path">Admin Panel → Suppliers → Edit Supplier → API Credentials</span>
                            </div>
                        </div>
                        <div class="demo-notice-cred">
                            <i class="far fa-credit-card"></i>
                            <div>
                                <h4>Payment Gateway Configuration</h4>
                                <p>Set up your payment providers, including Stripe, PayPal and other supported gateways.</p>
                                <span class="demo-notice-path">Admin Panel → Settings → Payment → Edit Gateway</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="demo-notice-item">
                <span class="demo-notice-icon"><i class="fas fa-database"></i></span>
                <div class="demo-notice-text">
                    <h3>Demo Data &amp; System Maintenance</h3>
                    <p>This demo environment is maintained for evaluation and testing. Bookings, user accounts, configurations and other demo activities may be cleared periodically. Please avoid storing important business or customer information here.</p>
                </div>
            </div>

            <div class="demo-notice-item is-help">
                <span class="demo-notice-icon"><i class="fas fa-headset"></i></span>
                <div class="demo-notice-text">
                    <h3>Need Help or Ready for Production?</h3>
                    <p>For comprehensive documentation, technical support, API integration guides, and assistance with moving to production, visit <a href="https://travelbookingpanel.com/" target="_blank" rel="noopener"><b>travelbookingpanel.com</b></a>.</p>
                </div>
                <div class="demo-notice-links">
                    <a href="https://travelbookingpanel.com/pricing" target="_blank" rel="noopener" class="demo-notice-link"><i class="fas fa-tag"></i> View Pricing</a>
                    <a href="https://travelbookingpanel.com/" target="_blank" rel="noopener" class="demo-notice-link"><i class="fas fa-arrow-up-right-from-square"></i> Visit Website</a>
                </div>
            </div>
        </div>

        <div class="demo-notice-foot">
            <button type="button" class="demo-notice-cta" data-demo-notice-close>I Understand, Continue to Demo <i class="fas fa-arrow-right"></i></button>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var box = document.getElementById('demoNotice');
    if (!box) return;
    var KEY = 'tbpDemoNoticeSeen';
    var seen = false;
    try { seen = sessionStorage.getItem(KEY) === '1'; } catch (e) {}
    function close() {
        box.hidden = true;
        document.body.classList.remove('demo-notice-open');
        try { sessionStorage.setItem(KEY, '1'); } catch (e) {}
    }
    box.querySelectorAll('[data-demo-notice-close]').forEach(function (el) { el.addEventListener('click', close); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) close(); });
    if (!seen) {
        box.hidden = false;
        document.body.classList.add('demo-notice-open');
        box.querySelector('.demo-notice-cta').focus();
    }
});
</script>
@endif

@if($isDemoSite)
<!-- Floating Promo Button -->
<div id="promoFloatButton" class="promo-float-button" style="display: none;">
    <div class="promo-float-content">
        <span class="promo-float-icon">🎉</span>
        <span class="promo-float-text">{{ $promoTrans['float_text'] ?? 'Special Offer!' }}</span>
    </div>
</div>

<!-- Promo Modal -->
@php
    $pt = fn($key, $fallback) => $promoTrans[$key] ?? $fallback;
    $promoSuppliers = [
        ['Amadeus', 'partners/amadeus_enterprise.png', false],
        ['Sabre', 'promo/sabre-logo.png', true],
        ['Hotelbeds', 'partners/hotelbeds.png', false],
        ['WebBeds', 'partners/webbeds.png', false],
        ['Agoda', 'partners/agoda.png', true],
        ['Duffel', 'partners/duffel.png', true],
    ];
    $promoExperts = [
        ['label' => $pt('ceo', 'CEO'), 'phone' => '+92 320 7560200', 'wa' => '923207560200'],
        ['label' => $pt('ota_expert', 'OTA Expert'), 'phone' => '+92 346 0820722', 'wa' => '923460820722'],
    ];
@endphp
<div id="promoModal" class="promo-modal" role="dialog" aria-modal="true" aria-labelledby="promoModalTitle">
    <div class="promo-modal-overlay"></div>
    <div class="promo-modal-content">
        <!-- Branding + close -->
        <div class="promo-top">
            <img src="{{ getSettingImage('business_logo', 'branding') }}" alt="TravelBookingPanel" class="promo-logo">
            <button type="button" class="promo-modal-close" id="promoModalClose" aria-label="{{ $pt('close', 'Close') }}">
                <i class="fas fa-xmark"></i>
            </button>
        </div>

        <div class="promo-hero">
            <!-- Offer -->
            <div class="promo-hero-text">
                <span class="promo-modal-badge"><i class="fas fa-tag"></i> {{ $pt('limited_offer', 'Limited Time Offer') }}</span>
                <h2 class="promo-modal-title" id="promoModalTitle">
                    {{ $pt('title_lead', 'Start Your') }} <span>{{ $pt('title_highlight', 'Travel Business Today!') }}</span>
                </h2>
                <p class="promo-modal-subtitle">{{ $pt('modal_subtitle', 'Complete white-label solution for your travel agency') }}</p>

                <!-- Portals it supports (information only) -->
                <p class="promo-supports">
                    <span class="promo-supports-label">{{ $pt('supports', 'Supports') }}</span>
                    <span class="promo-support"><i class="fas fa-users"></i> <b>{{ $pt('b2b', 'B2B') }}</b> {{ $pt('agent_portal', 'Agent Portal') }}</span>
                    <span class="promo-support"><i class="fas fa-user"></i> <b>{{ $pt('b2c', 'B2C') }}</b> {{ $pt('customer_portal', 'Customer Portal') }}</span>
                </p>

                <ul class="promo-features">
                    @foreach([
                        $pt('feature_1', 'Hotels, Flights, Tours, Visa & Umrah'),
                        $pt('feature_2', 'White Label Solution'),
                        $pt('feature_3', 'Setup in 15 Minutes'),
                        $pt('feature_4', 'Full Admin Panel'),
                    ] as $feature)
                        <li class="promo-feature"><i class="fas fa-circle-check"></i> <span>{{ $feature }}</span></li>
                    @endforeach
                </ul>
            </div>

            <!-- Product visual + price -->
            <div class="promo-hero-side">
                <img src="{{ asset('public/assets/images/promo/promo-mockup.jpg') }}?v={{ filemtime(public_path('assets/images/promo/promo-mockup.jpg')) }}" alt="" class="promo-mockup" loading="lazy">
                <div class="promo-price-card">
                    <div class="promo-price-label">{{ $pt('starting_from', 'Starting from just') }}</div>
                    <div class="promo-price-value">$1599</div>
                    <div class="promo-price-desc">{{ $pt('one_time_payment', 'One-time payment, no monthly fees') }}</div>
                </div>
                <div class="promo-cta-group">
                    <a href="https://travelbookingpanel.com/pricing" target="_blank" rel="noopener" class="promo-btn promo-btn-primary">
                        <i class="fas fa-layer-group"></i> {{ $pt('view_pricing', 'View Pricing Plans') }}
                    </a>
                    <a href="https://demo.travelbookingpanel.com/" target="_blank" rel="noopener" class="promo-btn promo-btn-secondary">
                        <i class="far fa-eye"></i> {{ $pt('explore_demo', 'Explore Demo') }}
                    </a>
                </div>
            </div>
        </div>

        <!-- Supplier integrations -->
        <div class="promo-suppliers">
            <h3 class="promo-section-title"><span>{{ $pt('trusted_suppliers', 'Trusted Supplier Integrations') }}</span></h3>
            <div class="promo-supplier-grid">
                @foreach($promoSuppliers as [$name, $logo, $padded])
                    <div class="promo-supplier"><img src="{{ asset('public/assets/images/' . $logo) }}" alt="{{ $name }}" loading="lazy" @class(['is-padded' => $padded])></div>
                @endforeach
                <div class="promo-supplier is-more"><i class="fas fa-plus"></i> {{ $pt('much_more', '& Much More') }}</div>
            </div>
        </div>

        <!-- WhatsApp experts -->
        <div class="promo-contact">
            <div class="promo-contact-title"><i class="fas fa-headset"></i> <b>{{ $pt('talk_experts', 'Talk to Our Experts') }}</b></div>
            <div class="promo-contact-links">
                @foreach($promoExperts as $expert)
                    <a href="https://wa.me/{{ $expert['wa'] }}" target="_blank" rel="noopener" class="promo-whatsapp">
                        <i class="fab fa-whatsapp"></i>
                        <span><b>{{ $expert['label'] }}</b><small dir="ltr">{{ $expert['phone'] }}</small></span>
                        <i class="fas fa-arrow-right promo-whatsapp-arrow"></i>
                    </a>
                @endforeach
            </div>
        </div>

        <div class="promo-waves" aria-hidden="true"></div>
    </div>
</div>


<script>
document.addEventListener('DOMContentLoaded', function() {
    const floatButton = document.getElementById('promoFloatButton');
    const modal = document.getElementById('promoModal');
    const modalClose = document.getElementById('promoModalClose');
    const modalOverlay = modal.querySelector('.promo-modal-overlay');

    // Check if user has closed the promo before
    const promoClosed = localStorage.getItem('promoClosed');

    // Show float button after 2 seconds if not closed before
    if (!promoClosed) {
        setTimeout(() => {
            floatButton.style.display = 'block';
        }, 2000);
    } else {
        // Show button immediately if previously closed (so they can reopen)
        floatButton.style.display = 'block';
    }

    // Open modal on float button click
    floatButton.addEventListener('click', function() {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
        modalClose.focus();
    });

    // Close modal functions
    function closeModal() {
        modal.classList.remove('active');
        document.body.style.overflow = '';
        // Remember that user closed it
        localStorage.setItem('promoClosed', 'true');
    }

    modalClose.addEventListener('click', closeModal);
    modalOverlay.addEventListener('click', closeModal);

    // Close on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && modal.classList.contains('active')) {
            closeModal();
        }
    });
});
</script>
@endif
