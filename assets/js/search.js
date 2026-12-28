/* PrideChecker — Suche: AJAX-Vorschläge für Suchfelder (Progressive Enhancement).
   Funktioniert ohne JavaScript (normale Formular-Übermittlung). */
(function () {
    'use strict';

    var base = document.body.getAttribute('data-pc-base') || '';
    var MIN_CHARS = 2;
    var DEBOUNCE_MS = 250;

    var inputs = document.querySelectorAll('input[data-pc-suggest]');
    if (inputs.length === 0) { return; }

    function apiUrl(q, type) {
        return base + '/api/search?q=' + encodeURIComponent(q) +
            '&typ=' + type + '&per_page=4';
    }

    function fetchJson(url) {
        return fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : { items: [] }; })
            .catch(function () { return { items: [] }; });
    }

    var typeLabels = { person: 'Person', organisation: 'Organisation', activity: 'Aktivität' };

    function render(box, groups) {
        box.innerHTML = '';
        var total = groups.reduce(function (n, g) { return n + g.items.length; }, 0);
        if (total === 0) { box.hidden = true; return; }

        groups.forEach(function (group) {
            group.items.forEach(function (item) {
                var link = document.createElement('a');
                link.setAttribute('role', 'option');
                link.href = item.url;
                link.innerHTML = '';
                var title = document.createElement('strong');
                title.textContent = item.title;
                link.appendChild(title);
                var meta = document.createElement('span');
                meta.className = 'sug-meta';
                meta.textContent = (typeLabels[group.type] || '') +
                    (item.subtitle ? ' · ' + item.subtitle : '') +
                    (item.meta ? ' · ' + item.meta : '');
                link.appendChild(meta);
                box.appendChild(link);
            });
        });
        box.hidden = false;
    }

    Array.prototype.forEach.call(inputs, function (input) {
        var form = input.closest('form');
        if (!form) { return; }
        var box = form.querySelector('.pc-suggest');
        if (!box) { return; }

        var timer = null;
        var activeIndex = -1;

        function close() {
            box.hidden = true;
            box.innerHTML = '';
            activeIndex = -1;
        }

        function options() {
            return Array.prototype.slice.call(box.querySelectorAll('a[role="option"]'));
        }

        input.addEventListener('input', function () {
            var q = input.value.trim();
            clearTimeout(timer);
            if (q.length < MIN_CHARS) { close(); return; }

            timer = setTimeout(function () {
                Promise.all([
                    fetchJson(apiUrl(q, 'person')),
                    fetchJson(apiUrl(q, 'organisation')),
                    fetchJson(apiUrl(q, 'activity'))
                ]).then(function (results) {
                    render(box, [
                        { type: 'person', items: results[0].items },
                        { type: 'organisation', items: results[1].items },
                        { type: 'activity', items: results[2].items }
                    ]);
                });
            }, DEBOUNCE_MS);
        });

        input.addEventListener('keydown', function (event) {
            var opts = options();
            if (box.hidden || opts.length === 0) { return; }

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                var delta = event.key === 'ArrowDown' ? 1 : -1;
                activeIndex = (activeIndex + delta + opts.length) % opts.length;
                opts.forEach(function (el, i) {
                    el.setAttribute('aria-selected', i === activeIndex ? 'true' : 'false');
                });
            } else if (event.key === 'Enter' && activeIndex >= 0) {
                event.preventDefault();
                window.location.href = opts[activeIndex].href;
            } else if (event.key === 'Escape') {
                close();
            }
        });

        document.addEventListener('click', function (event) {
            if (!box.contains(event.target) && event.target !== input) { close(); }
        });
    });
})();
