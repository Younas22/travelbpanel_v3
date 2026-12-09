{{--
    Development only (local / APP_DEBUG, same as the flight booking page): one click fills
    every contact and traveller field of the checkout form it sits in with test data.
    Used by hotel/booking and common/package-checkout (tours, umrah).
--}}
@if(app()->isLocal() || config('app.debug'))
<div class="fb-devfill">
    <span><i class="fas fa-code"></i> Development mode</span>
    <button type="button" class="fb-devfill-btn js-dev-fill"><i class="fas fa-wand-magic-sparkles"></i> Fill Test Data</button>
</div>
@once
<script>
document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('.js-dev-fill');
    if (!btn) return;
    var form = btn.closest('form');
    if (!form) return;
    var firstNames = ['John', 'Sarah', 'Ali', 'Fatima', 'David', 'Emma', 'Omar', 'Aisha', 'James', 'Maria'];
    var lastNames  = ['Smith', 'Khan', 'Brown', 'Ahmed', 'Wilson', 'Malik', 'Taylor', 'Hassan'];
    var pick = function (a) { return a[Math.floor(Math.random() * a.length)]; };
    var digits = function (n) { var s = ''; while (s.length < n) s += Math.floor(Math.random() * 10); return s; };
    var first = pick(firstNames), last = pick(lastNames);
    function setSelect(el, wanted) {
        var opts = Array.prototype.filter.call(el.options, function (o) { return o.value !== ''; });
        if (!opts.length) return;
        var match = opts.find(function (o) { return wanted.indexOf(o.value.toLowerCase()) !== -1; });
        el.value = (match || opts[0]).value;
    }

    form.querySelectorAll('input, select, textarea').forEach(function (el) {
        var n = el.name || '';
        if (!n || el.readOnly || el.disabled || el.type === 'hidden' || el.type === 'radio' || el.type === 'checkbox') return;
        var isUser = n.indexOf('user[') === 0;
        if (el.tagName === 'SELECT') {
            if (/gender/.test(n))       setSelect(el, ['male', 'm']);
            else if (/country|nationality/.test(n)) setSelect(el, ['gb', 'pk']);
            else setSelect(el, []);
            if (window.jQuery && jQuery(el).data('select2')) jQuery(el).trigger('change.select2');
        } else if (/first_name/.test(n)) el.value = isUser ? first : pick(firstNames);
        else if (/last_name/.test(n))    el.value = isUser ? last : pick(lastNames);
        else if (/email/.test(n))        el.value = 'test' + digits(4) + '@example.com';
        else if (/phone/.test(n))        el.value = '+44 7' + digits(9);
        else if (/address/.test(n))      el.value = digits(2) + ' Test Street';
        else if (/city/.test(n))         el.value = 'London';
        else if (/passport/.test(n))     el.value = 'AB' + digits(7);
        else if (el.tagName === 'TEXTAREA') el.value = 'Test booking - please ignore.';
        else return;
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    });
    // a payment method, when none is chosen yet
    var pay = form.querySelectorAll('input[type="radio"][name="accept_payment"]');
    if (pay.length && !form.querySelector('input[name="accept_payment"]:checked')) { pay[0].checked = true; pay[0].dispatchEvent(new Event('change', { bubbles: true })); }

    btn.innerHTML = '<i class="fas fa-check"></i> Test Data Filled';
    setTimeout(function () { btn.innerHTML = '<i class="fas fa-wand-magic-sparkles"></i> Fill Test Data'; }, 1500);
});
</script>
@endonce
@endif
