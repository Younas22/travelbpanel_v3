<script>
// Reports: show the From / To fields only for "Custom range"
(function () {
    var form = document.querySelector('[data-rp-filters]');
    if (!form) return;
    var range = form.querySelector('[data-rp-range]');
    range.addEventListener('change', function () {
        var custom = range.value === 'custom';
        form.querySelectorAll('[data-rp-custom]').forEach(function (el) {
            el.hidden = !custom;
            el.querySelector('input').disabled = !custom;
        });
        if (!custom) form.submit();
    });
    if (range.value !== 'custom') form.querySelectorAll('[data-rp-custom] input').forEach(function (i) { i.disabled = true; });
})();
</script>
