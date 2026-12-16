// Cash Manager page helpers (no framework).
// [data-cm-filter] search box + chips filter rows of the [data-cm-table] in the same panel.
// [data-cm-all] / [data-cm-check] / [data-cm-bulk] handle "select all" and the bulk-delete button.
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-cm-filter]').forEach(function (tools) {
        var panel = tools.closest('.bm-panel') || document;
        var rows = Array.prototype.slice.call(panel.querySelectorAll('[data-cm-row]'));
        var search = tools.querySelector('[data-cm-search]');
        var none = panel.querySelector('[data-cm-none]');
        var kind = 'all';
        function apply() {
            var q = (search && search.value || '').trim().toLowerCase();
            var shown = 0;
            rows.forEach(function (r) {
                var ok = (kind === 'all' || r.getAttribute('data-cm-kind') === kind) &&
                         (q === '' || (r.getAttribute('data-cm-text') || '').indexOf(q) !== -1);
                r.hidden = !ok;
                if (ok) { shown++; }
            });
            if (none) { none.hidden = shown > 0 || rows.length === 0; }
        }
        if (search) { search.addEventListener('input', apply); }
        tools.querySelectorAll('[data-cm-chip]').forEach(function (chip) {
            chip.addEventListener('click', function () {
                tools.querySelectorAll('[data-cm-chip]').forEach(function (c) { c.classList.remove('is-on'); });
                chip.classList.add('is-on');
                kind = chip.getAttribute('data-cm-chip');
                apply();
            });
        });
    });

    document.querySelectorAll('[data-cm-all]').forEach(function (all) {
        var scope = all.closest('.bm-panel') || document;
        var checks = Array.prototype.slice.call(scope.querySelectorAll('[data-cm-check]'));
        var bulk = scope.querySelector('[data-cm-bulk]');
        function sync() { if (bulk) { bulk.disabled = !checks.some(function (c) { return c.checked; }); } }
        all.addEventListener('change', function () {
            checks.forEach(function (c) { if (!c.closest('tr').hidden) { c.checked = all.checked; } });
            sync();
        });
        checks.forEach(function (c) { c.addEventListener('change', function () { if (!c.checked) { all.checked = false; } sync(); }); });
    });
});
