{{--
    Skeleton overlays for hotels, tours and umrah (flights have their own):
    shown the moment the visitor searches (list), clicks Book (booking) or submits
    the checkout form (invoice), until the next page opens.
    Trigger: data-skeleton="list|booking|invoice" on a form or link, or showSkeleton('list').
--}}
<div class="fl-skel-page fl-skel-overlay" id="skel-list" hidden aria-hidden="true">
    <div class="sk-overlay-inner">
        @include('common.skeleton-status', ['icon' => 'fa-magnifying-glass', 'msgs' => ['Searching the best options for you…', 'Checking availability and prices…', 'Almost there, preparing your results…']])
        @include('common.skeleton-list')
    </div>
</div>

<div class="fl-skel-page fl-skel-overlay" id="skel-booking" hidden aria-hidden="true">
    <div class="fl-skel-book">
        <div class="fl-skel-book-main">
            <div class="fl-skel-steps">@for($st = 0; $st < 3; $st++)<span class="sk sk-step"></span>@endfor</div>
            <div class="fl-skel-panel">
                <div class="fl-skel-airline"><span class="sk sk-logo"></span><span class="sk sk-name"></span></div>
                <div class="fl-skel-fields">@for($f = 0; $f < 6; $f++)<div><span class="sk sk-small"></span><span class="sk sk-input"></span></div>@endfor</div>
                <div class="fl-skel-fields is-wide"><div><span class="sk sk-small"></span><span class="sk sk-input"></span></div></div>
                <div class="fl-skel-actions"><span class="sk sk-btn-sm"></span><span class="sk sk-btn-md"></span></div>
            </div>
        </div>
        <aside class="fl-skel-book-side">
            <div class="fl-skel-panel">
                <span class="sk sk-list-img"></span>
                <span class="sk sk-title"></span>
                @for($r = 0; $r < 4; $r++)<div class="fl-skel-sumrow"><span class="sk sk-small"></span><span class="sk sk-small"></span></div>@endfor
                <div class="fl-skel-sumrow"><span class="sk sk-line is-short"></span><span class="sk sk-amount"></span></div>
            </div>
        </aside>
    </div>
</div>

<div class="fl-skel-page fl-skel-overlay" id="skel-invoice" hidden aria-hidden="true">
    <div class="fl-skel-inv">
        @include('common.skeleton-status', ['icon' => 'fa-file-invoice', 'msgs' => ['Confirming your booking…', 'Saving your details…', 'Preparing your invoice…'], 'note' => "Please don't close or refresh this page."])
        <div class="fl-skel-inv-card">
            <div class="fl-skel-inv-head">
                <span class="sk sk-logo-lg"></span>
                <div class="fl-skel-inv-ref"><span class="sk sk-title"></span><span class="sk sk-small"></span></div>
            </div>
            <div class="fl-skel-inv-grid">
                @for($b = 0; $b < 3; $b++)
                    <div class="fl-skel-inv-box"><span class="sk sk-title"></span><span class="sk sk-line"></span><span class="sk sk-line is-short"></span><span class="sk sk-line"></span></div>
                @endfor
            </div>
            <div class="fl-skel-inv-sec"><span class="sk sk-title"></span>
                @for($r = 0; $r < 3; $r++)<div class="fl-skel-inv-row"><span class="sk"></span><span class="sk"></span><span class="sk"></span><span class="sk"></span></div>@endfor
            </div>
            <div class="fl-skel-inv-total"><span class="sk sk-line is-short"></span><span class="sk sk-amount"></span></div>
        </div>
    </div>
</div>

<script>
(function () {
    // rotating message + progress bar for every .fl-skel-status inside a visible skeleton
    var timers = [];
    function animate(root) {
        root.querySelectorAll('.js-skel-msg').forEach(function (msg) {
            var msgs = JSON.parse(msg.getAttribute('data-msgs') || '[]'), i = 0, pct = 8;
            var bar = msg.parentNode.querySelector('.js-skel-bar');
            msg.textContent = msgs[0] || msg.textContent;
            if (bar) bar.style.width = pct + '%';
            timers.push(setInterval(function () { pct = Math.min(92, pct + (92 - pct) * 0.08); if (bar) bar.style.width = pct + '%'; }, 400));
            if (msgs.length > 1) timers.push(setInterval(function () { i = (i + 1) % msgs.length; msg.textContent = msgs[i]; }, 3500));
        });
    }
    window.skeletonStatusDone = function () {
        timers.forEach(clearInterval); timers = [];
        document.querySelectorAll('.js-skel-bar').forEach(function (b) { b.style.width = '100%'; });
    };

    // a page that is itself a skeleton (e.g. hotel/loading) animates at once
    if (!document.querySelector('.fl-skel-overlay:not([hidden])')) {
        document.querySelectorAll('.fl-skel-page:not(.fl-skel-overlay)').forEach(animate);
    }

    window.showSkeleton = function (type) {
        var sk = document.getElementById('skel-' + type);
        if (!sk) return false;
        window.__noPageLoader = true; // the skeleton replaces the compass loader
        var loader = document.getElementById('pageLoader');
        if (loader) loader.classList.add('hidden');
        sk.hidden = false;
        document.body.classList.add('fl-skel-lock');
        window.scrollTo(0, 0);
        animate(sk);
        return true;
    };

    // forms: after the form's own handlers (validation may cancel the submit)
    document.addEventListener('submit', function (e) {
        var form = e.target;
        var type = form && form.getAttribute && form.getAttribute('data-skeleton');
        if (!type) return;
        setTimeout(function () { if (!e.defaultPrevented) window.showSkeleton(type); }, 0);
    });
    // links: plain left click only (new-tab clicks keep the current page)
    document.addEventListener('click', function (e) {
        var link = e.target.closest && e.target.closest('a[data-skeleton]');
        if (!link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || link.target === '_blank') return;
        window.showSkeleton(link.getAttribute('data-skeleton'));
    });
    // back button (page restored from cache) → hide again
    window.addEventListener('pageshow', function (ev) {
        if (!ev.persisted) return;
        document.querySelectorAll('.fl-skel-overlay').forEach(function (s) { s.hidden = true; });
        document.body.classList.remove('fl-skel-lock');
        window.__noPageLoader = false;
        window.skeletonStatusDone();
    });
})();
</script>
