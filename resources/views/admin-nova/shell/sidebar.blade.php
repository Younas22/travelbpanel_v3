<div class="sidebar">

    {{-- Header --}}
    <div class="sidebar-header">
        <button class="sidebar-toggle d-lg-none" type="button" onclick="toggleSidebar()" aria-label="Toggle sidebar">
            <i class="bi bi-list"></i>
        </button>
        <a href="{{ route('admin.dashboard.index') }}" class="sidebar-brand">
            @if(getSettingImage('favicon','branding'))
                <img src="{{ getSettingImage('business_logo','branding') }}"
                     alt="{{ getSetting('business_name', 'main', 'Default Title') }}"
                     class="sidebar-logo">
            @else
                <div class="sidebar-logo-icon">
                    <i class="bi bi-airplane"></i>
                </div>
            @endif
            @if(showBusinessNameWithLogo())
                <span class="sidebar-brand-name">{{ getSetting('business_name', 'main', 'Default Title') }}</span>
            @endif
        </a>

        {{-- Desktop sidebar collapse button — Nova only (see .sidebar-collapse-btn
             in admin-nova.css, display:none by default, shown under
             body.design-nova). Classic already has its own
             .sidebar-toggle above for the separate mobile off-canvas
             behaviour; this is a distinct desktop show/hide affordance. --}}
        <button class="sidebar-collapse-btn" type="button" onclick="toggleNovaSidebar()" aria-label="Collapse sidebar">
            <i class="bi bi-layout-sidebar-inset"></i>
        </button>
    </div>

    {{-- View Website --}}
    <div class="sb-view-web">
        <a href="{{ url('/') }}" target="_blank" class="sb-web-btn">
            <i class="bi bi-globe2"></i>
            <span>View website</span>
            <i class="bi bi-arrow-up-right"></i>
        </a>
    </div>

    {{-- Navigation --}}
    <nav class="sidebar-nav">

        {{-- Dashboard --}}
        <a href="{{ route('admin.dashboard.index') }}"
           class="sb-row {{ request()->routeIs('admin.dashboard*') ? 'sb-on' : '' }}">
            <i class="bi bi-speedometer2 sb-ico"></i>
            <span>Dashboard</span>
        </a>

        {{-- Bookings --}}
        <div class="sb-group {{ request()->routeIs('admin.bookings*') ? 'sb-group-open' : '' }}">
            <button class="sb-row {{ request()->routeIs('admin.bookings*') ? 'sb-on' : '' }}"
                    onclick="toggleSbGroup(this)" type="button">
                <i class="bi bi-calendar-check sb-ico"></i>
                <span>Bookings</span>
                <div class="sb-right">
                    <i class="bi bi-chevron-right sb-chev"></i>
                </div>
            </button>
            <div class="sb-kids">
                <a href="{{ route('admin.bookings.all') }}"
                   class="sb-kid {{ request()->routeIs('admin.bookings.all') && !request('type') ? 'sb-kid-on' : '' }}">
                    <i class="bi bi-list-ul"></i> All bookings
                </a>
                <a href="{{ route('admin.bookings.cancelled-refunds') }}"
                   class="sb-kid {{ request()->routeIs('admin.bookings.cancelled-refunds') ? 'sb-kid-on' : '' }}">
                    <i class="bi bi-x-circle"></i> Cancelled / refunds
                </a>
                <a href="{{ route('admin.bookings.pending-confirmations') }}"
                   class="sb-kid {{ request()->routeIs('admin.bookings.pending-confirmations') ? 'sb-kid-on' : '' }}">
                    <i class="bi bi-clock"></i> Pending confirmations
                </a>
            </div>
        </div>

        {{-- Reports --}}
        <div class="sb-group {{ request()->routeIs('admin.reports*') ? 'sb-group-open' : '' }}">
            <button class="sb-row {{ request()->routeIs('admin.reports*') ? 'sb-on' : '' }}"
                    onclick="toggleSbGroup(this)" type="button">
                <i class="bi bi-bar-chart-line sb-ico"></i>
                <span>Reports</span>
                <div class="sb-right">
                    <i class="bi bi-chevron-right sb-chev"></i>
                </div>
            </button>
            <div class="sb-kids">
                <a href="{{ route('admin.reports.overview') }}" class="sb-kid {{ request()->routeIs('admin.reports.overview') ? 'sb-kid-on' : '' }}"><i class="bi bi-grid-1x2"></i> Overview</a>
                <a href="{{ route('admin.reports.agents') }}" class="sb-kid {{ request()->routeIs('admin.reports.agents') ? 'sb-kid-on' : '' }}"><i class="bi bi-briefcase"></i> Agent report</a>
                <a href="{{ route('admin.reports.search-logs') }}" class="sb-kid {{ request()->routeIs('admin.reports.search-logs') ? 'sb-kid-on' : '' }}"><i class="bi bi-search"></i> Search logs</a>
                <a href="{{ route('admin.reports.booking-logs') }}" class="sb-kid {{ request()->routeIs('admin.reports.booking-logs') ? 'sb-kid-on' : '' }}"><i class="bi bi-journal-arrow-up"></i> Booking logs</a>
                <a href="{{ route('admin.reports.activity-logs') }}" class="sb-kid {{ request()->routeIs('admin.reports.activity-logs') ? 'sb-kid-on' : '' }}"><i class="bi bi-activity"></i> Activity logs</a>
                <a href="{{ route('admin.reports.bookings') }}" class="sb-kid {{ request()->routeIs('admin.reports.bookings') ? 'sb-kid-on' : '' }}"><i class="bi bi-journal-text"></i> Booking report</a>
                <a href="{{ route('admin.reports.users') }}" class="sb-kid {{ request()->routeIs('admin.reports.users') ? 'sb-kid-on' : '' }}"><i class="bi bi-people"></i> User report</a>
                <a href="{{ route('admin.reports.transactions') }}" class="sb-kid {{ request()->routeIs('admin.reports.transactions') ? 'sb-kid-on' : '' }}"><i class="bi bi-cash-coin"></i> Transaction report</a>
            </div>
        </div>

        {{-- Suppliers --}}
        <a href="{{ route('admin.travel-partners.index') }}"
           class="sb-row {{ request()->routeIs('admin.travel-partners*') ? 'sb-on' : '' }}">
            <i class="bi bi-building sb-ico"></i>
            <span>Suppliers</span>
        </a>

        {{-- WebBeds (only while the supplier is active) --}}
        @php $sbWebbeds = \App\Models\TravelPartner::where('status', 'active')->whereRaw('LOWER(TRIM(company_name)) = ?', ['webbeds'])->first(); @endphp
        @if($sbWebbeds)
            @php $sbWbOn = request()->routeIs('admin.travel-partners.webbeds.*') || (request()->routeIs('admin.travel-partners.edit') && optional(request()->route('partner'))->id == $sbWebbeds->id); @endphp
            <div class="sb-group {{ $sbWbOn ? 'sb-group-open' : '' }}">
                <button class="sb-row {{ $sbWbOn ? 'sb-on' : '' }}" onclick="toggleSbGroup(this)" type="button">
                    <i class="bi bi-globe2 sb-ico"></i>
                    <span>WebBeds</span>
                    <div class="sb-right"><i class="bi bi-chevron-right sb-chev"></i></div>
                </button>
                <div class="sb-kids">
                    <a href="{{ route('admin.travel-partners.edit', $sbWebbeds) }}" class="sb-kid {{ request()->routeIs('admin.travel-partners.edit') && $sbWbOn ? 'sb-kid-on' : '' }}"><i class="bi bi-gear"></i> Settings</a>
                    <a href="{{ route('admin.travel-partners.webbeds.import', $sbWebbeds) }}" class="sb-kid {{ request()->routeIs('admin.travel-partners.webbeds.import') ? 'sb-kid-on' : '' }}"><i class="bi bi-cloud-arrow-up"></i> Import</a>
                    <a href="{{ route('admin.travel-partners.webbeds.logs', $sbWebbeds) }}" class="sb-kid {{ request()->routeIs('admin.travel-partners.webbeds.logs') ? 'sb-kid-on' : '' }}"><i class="bi bi-journal-text"></i> Logs</a>
                </div>
            </div>
        @endif

        {{-- Support Tickets --}}
        <a href="{{ route('admin.support.index') }}"
           class="sb-row {{ request()->routeIs('admin.support*') ? 'sb-on' : '' }}">
            <i class="bi bi-headset sb-ico"></i>
            <span>Support Tickets</span>
        </a>

        @php
            // Show module in sidebar only when it has at least one active manual partner
            $sidebarModule = function(string $slug) {
                return \App\Models\Module::where('slug', $slug)
                    ->whereHas('partners', fn($p) => $p->where('status', 'active')->where('supplier_type', 'manual'))
                    ->first();
            };
            $visaModule   = $sidebarModule('visa');
            $umrahModule  = $sidebarModule('umrah');
            $toursModule  = $sidebarModule('tours');
            $hotelsModule = $sidebarModule('hotel');
            $featuredFlightsOn = \App\Models\TravelPartner::where('company_name', \App\Models\FeaturedFlight::PARTNER_NAME)->where('supplier_type', 'manual')->where('status', 'active')->exists();
        @endphp

        {{-- Featured flights (manual entries under Suppliers → Flight) --}}
        @if($featuredFlightsOn)
            <a href="{{ route('admin.featured-flights.index') }}"
               class="sb-row {{ request()->routeIs('admin.featured-flights*') ? 'sb-on' : '' }}">
                <i class="bi bi-airplane sb-ico"></i>
                <span>Featured flights</span>
            </a>
        @endif

        {{-- Hotels --}}
        @if($hotelsModule)
            <div class="sb-group {{ request()->routeIs('admin.hotels*') ? 'sb-group-open' : '' }}">
                <button class="sb-row {{ request()->routeIs('admin.hotels*') ? 'sb-on' : '' }}"
                        onclick="toggleSbGroup(this)" type="button">
                    <i class="bi bi-building sb-ico"></i>
                    <span>Hotels</span>
                    <div class="sb-right"><i class="bi bi-chevron-right sb-chev"></i></div>
                </button>
                <div class="sb-kids">
                    <a href="{{ route('admin.hotels.index') }}" class="sb-kid {{ request()->routeIs('admin.hotels.index*') || request()->routeIs('admin.hotels.edit*') || request()->routeIs('admin.hotels.create*') || request()->routeIs('admin.hotels.room-types.*', 'admin.hotels.rooms.*', 'admin.hotels.rate-calendar.*') ? 'sb-kid-on' : '' }}"><i class="bi bi-building-fill"></i> Hotels</a>
                    <a href="{{ route('admin.hotels.catalog.index', 'stay-types') }}" class="sb-kid {{ request()->routeIs('admin.hotels.catalog.*') && request()->route('section') === 'stay-types' ? 'sb-kid-on' : '' }}"><i class="bi bi-tags"></i> Stay types</a>
                    <a href="{{ route('admin.hotels.catalog.index', 'stay-amenities') }}" class="sb-kid {{ request()->routeIs('admin.hotels.catalog.*') && request()->route('section') === 'stay-amenities' ? 'sb-kid-on' : '' }}"><i class="bi bi-stars"></i> Stay amenities</a>
                    <a href="{{ route('admin.hotels.catalog.index', 'room-types') }}" class="sb-kid {{ request()->routeIs('admin.hotels.catalog.*') && request()->route('section') === 'room-types' ? 'sb-kid-on' : '' }}"><i class="bi bi-door-closed"></i> Room types</a>
                    <a href="{{ route('admin.hotels.catalog.index', 'room-amenities') }}" class="sb-kid {{ request()->routeIs('admin.hotels.catalog.*') && request()->route('section') === 'room-amenities' ? 'sb-kid-on' : '' }}"><i class="bi bi-lamp"></i> Room amenities</a>
                    <a href="{{ route('admin.hotels.catalog.index', 'meal-plans') }}" class="sb-kid {{ request()->routeIs('admin.hotels.catalog.*') && request()->route('section') === 'meal-plans' ? 'sb-kid-on' : '' }}"><i class="bi bi-cup-hot"></i> Meal plans</a>
                    <a href="{{ route('admin.bookings.all') }}?type=hotel" class="sb-kid {{ request()->routeIs('admin.bookings.all') && request('type') === 'hotel' ? 'sb-kid-on' : '' }}"><i class="bi bi-calendar-check"></i> Hotel bookings</a>
                </div>
            </div>
        @endif

        {{-- Tours --}}
        @if($toursModule)
            <div class="sb-group {{ request()->routeIs('admin.tours*') ? 'sb-group-open' : '' }}">
                <button class="sb-row {{ request()->routeIs('admin.tours*') ? 'sb-on' : '' }}"
                        onclick="toggleSbGroup(this)" type="button">
                    <i class="bi bi-geo-alt sb-ico"></i>
                    <span>Tours</span>
                    <div class="sb-right"><i class="bi bi-chevron-right sb-chev"></i></div>
                </button>
                <div class="sb-kids">
                    <a href="{{ route('admin.tours.packages.index') }}" class="sb-kid {{ request()->routeIs('admin.tours.packages*') ? 'sb-kid-on' : '' }}"><i class="bi bi-box-seam"></i> Tour packages</a>
                    <a href="{{ route('admin.tours.package-types.index') }}" class="sb-kid {{ request()->routeIs('admin.tours.package-types*') ? 'sb-kid-on' : '' }}"><i class="bi bi-tags"></i> Package types</a>
                    <a href="{{ route('admin.tours.inclusions.index') }}" class="sb-kid {{ request()->routeIs('admin.tours.inclusions*') ? 'sb-kid-on' : '' }}"><i class="bi bi-check-circle"></i> Inclusions</a>
                    <a href="{{ route('admin.tours.exclusions.index') }}" class="sb-kid {{ request()->routeIs('admin.tours.exclusions*') ? 'sb-kid-on' : '' }}"><i class="bi bi-x-circle"></i> Exclusions</a>
                    <a href="{{ route('admin.bookings.all') }}?type=tour" class="sb-kid {{ request()->routeIs('admin.bookings.all') && request('type') === 'tour' ? 'sb-kid-on' : '' }}"><i class="bi bi-calendar-check"></i> Tour bookings</a>
                </div>
            </div>
        @endif

        {{-- Visa --}}
        @if($visaModule)
            <a href="{{ route('admin.visa-requests.visaindex') }}"
               class="sb-row {{ request()->routeIs('admin.visa-requests*') ? 'sb-on' : '' }}">
                <i class="bi bi-passport sb-ico"></i>
                <span>Visa requests</span>
            </a>
        @endif

        {{-- Umrah --}}
        @if($umrahModule)
            <div class="sb-group {{ request()->routeIs('admin.umrah*') ? 'sb-group-open' : '' }}">
                <button class="sb-row {{ request()->routeIs('admin.umrah*') ? 'sb-on' : '' }}"
                        onclick="toggleSbGroup(this)" type="button">
                    <i class="bi bi-moon-stars sb-ico"></i>
                    <span>Umrah</span>
                    <div class="sb-right"><i class="bi bi-chevron-right sb-chev"></i></div>
                </button>
                <div class="sb-kids">
                    <a href="{{ route('admin.umrah.packages.index') }}" class="sb-kid {{ request()->routeIs('admin.umrah.packages*') ? 'sb-kid-on' : '' }}"><i class="bi bi-box-seam"></i> Umrah packages</a>
                    <a href="{{ route('admin.umrah.package-types.index') }}" class="sb-kid {{ request()->routeIs('admin.umrah.package-types*') ? 'sb-kid-on' : '' }}"><i class="bi bi-tags"></i> Package types</a>
                    <a href="{{ route('admin.umrah.inclusions.index') }}" class="sb-kid {{ request()->routeIs('admin.umrah.inclusions*') ? 'sb-kid-on' : '' }}"><i class="bi bi-check-circle"></i> Inclusions</a>
                    <a href="{{ route('admin.umrah.exclusions.index') }}" class="sb-kid {{ request()->routeIs('admin.umrah.exclusions*') ? 'sb-kid-on' : '' }}"><i class="bi bi-x-circle"></i> Exclusions</a>
                    <a href="{{ route('admin.bookings.all') }}?type=umrah" class="sb-kid {{ request()->routeIs('admin.bookings.all') && request('type') === 'umrah' ? 'sb-kid-on' : '' }}"><i class="bi bi-calendar-check"></i> Umrah bookings</a>
                </div>
            </div>
        @endif

        <div class="sb-sep"></div>

        {{-- Customers --}}
        <a href="{{ route('admin.customers.index') }}"
           class="sb-row {{ request()->routeIs('admin.customers*') ? 'sb-on' : '' }}">
            <i class="bi bi-people sb-ico"></i>
            <span>Customers</span>
        </a>

        {{-- Agents — hidden in B2C-only mode --}}
        @if(businessModel() !== 'b2c')
            @php $pendingAgents = \App\Models\User::agents()->where('approval_status', 'pending')->count(); @endphp
            <div class="sb-group {{ request()->routeIs('admin.agents*') || request()->routeIs('admin.topup*') ? 'sb-group-open' : '' }}">
                <button class="sb-row {{ request()->routeIs('admin.agents*') || request()->routeIs('admin.topup*') ? 'sb-on' : '' }}"
                        onclick="toggleSbGroup(this)" type="button">
                    <i class="bi bi-person-badge sb-ico"></i>
                    <span>Agents</span>
                    <div class="sb-right">
                        @if($pendingAgents > 0)
                            <span class="sb-pill">{{ $pendingAgents }}</span>
                        @endif
                        <i class="bi bi-chevron-right sb-chev"></i>
                    </div>
                </button>
                <div class="sb-kids">
                    <a href="{{ route('admin.agents.index') }}"
                       class="sb-kid {{ request()->routeIs('admin.agents.index') ? 'sb-kid-on' : '' }}">
                        <i class="bi bi-people"></i> All agents
                    </a>
                    <a href="{{ route('admin.agents.create') }}"
                       class="sb-kid {{ request()->routeIs('admin.agents.create') ? 'sb-kid-on' : '' }}">
                        <i class="bi bi-person-plus"></i> Add new agent
                    </a>
                </div>
            </div>
        @endif

        {{-- Messages --}}
        @php $newMessages = \App\Models\ContactMessage::where('status', 'new')->count(); @endphp
        <a href="{{ route('admin.contact-messages.index') }}"
           class="sb-row {{ request()->routeIs('admin.contact-messages.*') ? 'sb-on' : '' }}">
            <i class="bi bi-envelope sb-ico"></i>
            <span>Messages</span>
            @if($newMessages > 0)
                <div class="sb-right">
                    <span class="sb-pill sb-pill-warn">{{ $newMessages }}</span>
                </div>
            @endif
        </a>

        {{-- Currencies --}}
        <a href="{{ route('admin.currencies.index') }}"
           class="sb-row {{ request()->routeIs('admin.currencies*') ? 'sb-on' : '' }}">
            <i class="bi bi-currency-exchange sb-ico"></i>
            <span>Currencies</span>
        </a>

        {{-- Content --}}
        <div class="sb-group {{ (request()->routeIs('admin.content*') && !request()->routeIs('admin.content.translations*')) || request()->routeIs('admin.pages*') || request()->routeIs('admin.menus*') || request()->routeIs('admin.page-manager*') ? 'sb-group-open' : '' }}">
            <button class="sb-row {{ (request()->routeIs('admin.content*') && !request()->routeIs('admin.content.translations*')) || request()->routeIs('admin.pages*') || request()->routeIs('admin.menus*') || request()->routeIs('admin.page-manager*') ? 'sb-on' : '' }}"
                    onclick="toggleSbGroup(this)" type="button">
                <i class="bi bi-file-earmark-text sb-ico"></i>
                <span>Content</span>
                <div class="sb-right"><i class="bi bi-chevron-right sb-chev"></i></div>
            </button>
            <div class="sb-kids">
                {{-- pages, menus and page translations are managed together here --}}
                <a href="{{ route('admin.page-manager.index') }}" class="sb-kid {{ request()->routeIs('admin.page-manager*') ? 'sb-kid-on' : '' }}"><i class="bi bi-diagram-3"></i> Page &amp; Menu Manager</a>
                <a href="{{ route('admin.content.blog.index') }}" class="sb-kid {{ request()->routeIs('admin.content.blog*') ? 'sb-kid-on' : '' }}"><i class="bi bi-journal-text"></i> Blog</a>
                <a href="{{ route('admin.content.newsletter.subscribers') }}" class="sb-kid {{ request()->routeIs('admin.content.newsletter.subscribers*') ? 'sb-kid-on' : '' }}"><i class="bi bi-people-fill"></i> Newsletter</a>
            </div>
        </div>

        {{-- Languages --}}
        @php $sbLangOpen = request()->routeIs('admin.settings.languages*') || request()->routeIs('admin.content.translations*'); @endphp
        <div class="sb-group {{ $sbLangOpen ? 'sb-group-open' : '' }}">
            <button class="sb-row {{ $sbLangOpen ? 'sb-on' : '' }}"
                    onclick="toggleSbGroup(this)" type="button">
                <i class="bi bi-translate sb-ico"></i>
                <span>Languages</span>
                <div class="sb-right"><i class="bi bi-chevron-right sb-chev"></i></div>
            </button>
            <div class="sb-kids">
                <a href="{{ route('admin.settings.languages.index') }}" class="sb-kid {{ request()->routeIs('admin.settings.languages.index') || request()->routeIs('admin.settings.languages.edit') ? 'sb-kid-on' : '' }}"><i class="bi bi-globe"></i> All languages</a>
                <a href="{{ route('admin.settings.languages.create') }}" class="sb-kid {{ request()->routeIs('admin.settings.languages.create') ? 'sb-kid-on' : '' }}"><i class="bi bi-plus-circle"></i> Add language</a>
                <a href="{{ route('admin.content.translations.index') }}" class="sb-kid {{ request()->routeIs('admin.content.translations*') ? 'sb-kid-on' : '' }}"><i class="bi bi-translate"></i> Translations</a>
            </div>
        </div>

        {{-- Settings --}}
        <div class="sb-group {{ ((request()->routeIs('admin.settings*') && !request()->routeIs('admin.settings.languages*')) || request()->routeIs('admin.system-info*')) ? 'sb-group-open' : '' }}">
            <button class="sb-row {{ ((request()->routeIs('admin.settings*') && !request()->routeIs('admin.settings.languages*')) || request()->routeIs('admin.system-info*')) ? 'sb-on' : '' }}"
                    onclick="toggleSbGroup(this)" type="button">
                <i class="bi bi-gear sb-ico"></i>
                <span>Settings</span>
                <div class="sb-right"><i class="bi bi-chevron-right sb-chev"></i></div>
            </button>
            <div class="sb-kids">
                <a href="{{ route('admin.settings.website') }}" class="sb-kid {{ request()->routeIs('admin.settings.website*') ? 'sb-kid-on' : '' }}"><i class="bi bi-globe"></i> Website</a>
                <a href="{{ route('admin.settings.email') }}" class="sb-kid {{ request()->routeIs('admin.settings.email*') ? 'sb-kid-on' : '' }}"><i class="bi bi-envelope-at"></i> Email</a>
                <a href="{{ route('admin.settings.payment') }}" class="sb-kid {{ request()->routeIs('admin.settings.payment*') ? 'sb-kid-on' : '' }}"><i class="bi bi-wallet2"></i> Payment</a>
                <a href="{{ route('admin.settings.theme') }}" class="sb-kid {{ request()->routeIs('admin.settings.theme*') ? 'sb-kid-on' : '' }}"><i class="bi bi-palette"></i> Theme</a>
                <a href="{{ route('admin.system-info') }}" class="sb-kid {{ request()->routeIs('admin.system-info*') ? 'sb-kid-on' : '' }}"><i class="bi bi-cpu"></i> System info</a>
            </div>
        </div>

        {{-- Quick Actions --}}
        <div class="sb-sep sb-quick-sep"></div>
        <span class="sb-section-label">Quick actions</span>

        <a href="{{ route('admin.page-manager.index', ['new' => 1]) }}" class="sb-row sb-quick {{ request()->routeIs('admin.page-manager*') && request()->boolean('new') ? 'sb-quick-on' : '' }}">
            <i class="bi bi-plus-circle sb-ico"></i><span>Add menu &amp; page</span>
        </a>
        <a href="{{ route('admin.content.blog.create') }}" class="sb-row sb-quick {{ request()->routeIs('admin.content.blog.create') ? 'sb-quick-on' : '' }}">
            <i class="bi bi-pencil-square sb-ico"></i><span>Write new post</span>
        </a>

    </nav>

    {{-- Need Help — Nova only (hidden in Modern via .sb-help default display:none). --}}
    @php $sbSupportEmail = getSetting('support_email', 'contact'); @endphp
    <div class="sb-help">
        <div class="sb-help-icon"><i class="bi bi-headset"></i></div>
        <div class="sb-help-title">Need Help?</div>
        <p class="sb-help-text">Our support team is here to help you with bookings, suppliers and setup.</p>
        <a href="{{ $sbSupportEmail ? 'mailto:'.$sbSupportEmail : route('admin.support.index') }}" class="sb-help-btn">
            Contact Support <i class="bi bi-arrow-right"></i>
        </a>
    </div>
</div>

<script>
    function toggleSbGroup(btn) {
        btn.closest('.sb-group').classList.toggle('sb-group-open');
    }

    // Keep the sidebar where it was across page loads: remember its scroll offset
    // on click and restore it on the next page; otherwise bring the active item into view.
    (function () {
        var KEY = 'tbpSidebarScroll';
        function scroller() {
            return [document.querySelector('.sidebar-nav'), document.querySelector('.sidebar')]
                .filter(function (el) { return el && el.scrollHeight > el.clientHeight + 1 && /(auto|scroll)/.test(getComputedStyle(el).overflowY); })[0];
        }
        function restore() {
            var box = scroller();
            if (!box) return;
            var saved = null;
            try { saved = sessionStorage.getItem(KEY); sessionStorage.removeItem(KEY); } catch (e) {}
            var active = document.querySelector('.sidebar .sb-kid-on, .sidebar .sb-on');
            if (saved !== null) box.scrollTop = +saved;
            if (active) {
                var a = active.getBoundingClientRect(), b = box.getBoundingClientRect();
                if (a.top < b.top || a.bottom > b.bottom) box.scrollTop += a.top - b.top - box.clientHeight / 2 + a.height / 2;
            }
        }
        document.addEventListener('click', function (e) {
            if (!e.target.closest('.sidebar a[href]')) return;
            var box = scroller();
            try { if (box) sessionStorage.setItem(KEY, box.scrollTop); } catch (err) {}
        });
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', restore); else restore();
    })();

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.sidebar .sb-row, .sidebar .sb-kid').forEach(function (el) {
            el.addEventListener('click', function () {
                if (window.innerWidth < 992) {
                    const sidebar = document.querySelector('.sidebar');
                    const overlay = document.querySelector('.sidebar-overlay');
                    if (sidebar && sidebar.classList.contains('open')) {
                        sidebar.classList.remove('open');
                        if (overlay) overlay.classList.remove('active');
                    }
                }
            });
        });
    });
</script>
