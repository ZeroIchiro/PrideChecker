/* PrideChecker — Admin: Verknüpfungsfelder (AJAX-Token-Picker),
   Organisations-Verbindungen (Art + Anmerkung), Lösch-Bestätigungen. */
(function () {
    'use strict';

    var base = document.body.getAttribute('data-pc-base') || '';
    var removeLabel = document.body.getAttribute('data-pc-remove-label') || 'Verknüpfung entfernen';

    function escapeHtml(text) {
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    /* ---------- Bestätigungsdialoge ---------- */
    document.addEventListener('submit', function (event) {
        var form = event.target;
        var message = form.getAttribute && form.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
            return;
        }
        // Buttons mit eigenem data-confirm (z. B. Freigabe im Formular).
        var button = event.submitter;
        if (button && button.hasAttribute('data-confirm') && !window.confirm(button.getAttribute('data-confirm'))) {
            event.preventDefault();
        }
    }, true);

    /* ---------- Token-Picker ---------- */
    function buildChip(name, id, label) {
        var chip = document.createElement('span');
        chip.className = 'chip chip-removable';
        chip.innerHTML = escapeHtml(label) +
            '<input type="hidden" name="' + escapeHtml(name) + '" value="' + id + '">' +
            '<button type="button" class="chip-x" aria-label="' + escapeHtml(removeLabel) + '">×</button>';
        return chip;
    }

    function kindOptionsHtml() {
        var tpl = document.getElementById('pc-org-kind-options');
        if (tpl) { return tpl.innerHTML; }
        return '<option value="other" selected>Sonstige Verbindung</option>';
    }

    function buildOrgRow(id, label) {
        var row = document.createElement('div');
        row.className = 'org-link-row';
        row.innerHTML =
            '<span class="org-link-name">' + escapeHtml(label) +
            '<input type="hidden" name="org_ids[]" value="' + id + '">' +
            '<button type="button" class="chip-x" aria-label="Verbindung entfernen">×</button></span>' +
            '<select name="org_kind[]" aria-label="Art der Verbindung">' +
            kindOptionsHtml() +
            '</select>' +
            '<input type="text" name="org_note[]" maxlength="255" placeholder="Anmerkung (optional)">';
        return row;
    }

    Array.prototype.forEach.call(document.querySelectorAll('.pc-picker'), function (picker) {
        var type = picker.getAttribute('data-pc-picker');
        var name = picker.getAttribute('data-name') || '';
        var isOrgPicker = name === 'pc_org_picker';
        var chips = picker.querySelector('.pc-picker-chips');
        var input = picker.querySelector('.pc-picker-input');
        var results = picker.querySelector('.pc-picker-results');
        if (!type || !input || !results) { return; }

        var timer = null;

        function close() { results.hidden = true; results.innerHTML = ''; }

        function addItem(id, label) {
            if (isOrgPicker) {
                var rows = document.querySelector('[data-org-rows]');
                if (rows) {
                    // Doppelte Zuordnung verhindern (UI-Ebene).
                    var exists = rows.querySelector('input[name="org_ids[]"][value="' + id + '"]');
                    if (exists) { close(); return; }
                    rows.appendChild(buildOrgRow(id, label));
                    var sel = rows.querySelector('.org-link-row:last-child select');
                    if (sel) { sel.value = 'other'; }
                }
            } else if (chips) {
                var existsChip = chips.querySelector('input[value="' + id + '"]');
                if (existsChip) { close(); return; }
                chips.appendChild(buildChip(name, id, label));
            }
            input.value = '';
            close();
        }

        input.addEventListener('input', function () {
            var q = input.value.trim();
            clearTimeout(timer);
            if (q.length < 1) { close(); return; }

            timer = setTimeout(function () {
                fetch(base + '/admin/api/lookup?typ=' + encodeURIComponent(type) +
                        '&q=' + encodeURIComponent(q),
                        { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : { items: [] }; })
                    .then(function (data) {
                        results.innerHTML = '';
                        if (!data.items || data.items.length === 0) { close(); return; }
                        data.items.forEach(function (item) {
                            var li = document.createElement('li');
                            var button = document.createElement('button');
                            button.type = 'button';
                            button.innerHTML = escapeHtml(item.label) +
                                (item.meta ? '<span class="meta">' + escapeHtml(item.meta) + '</span>' : '');
                            button.addEventListener('click', function () { addItem(item.id, item.label); });
                            li.appendChild(button);
                            results.appendChild(li);
                        });
                        results.hidden = false;
                    })
                    .catch(close);
            }, 200);
        });

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') { close(); }
            if (event.key === 'Enter') {
                var first = results.querySelector('button');
                if (first && !results.hidden) {
                    event.preventDefault();
                    first.click();
                }
            }
        });

        document.addEventListener('click', function (event) {
            if (!picker.contains(event.target)) { close(); }
        });

        // Entfernen von Chips/Zeilen (Delegation).
        picker.addEventListener('click', function (event) {
            if (!event.target.classList.contains('chip-x')) { return; }
            var chip = event.target.closest('.chip-removable, .org-link-row');
            if (chip) { chip.remove(); }
        });
    });

    // Entfernen von Organisations-Zeilen außerhalb des Pickers.
    var orgRows = document.querySelector('[data-org-rows]');
    if (orgRows) {
        orgRows.addEventListener('click', function (event) {
            if (!event.target.classList.contains('chip-x')) { return; }
            var row = event.target.closest('.org-link-row');
            if (row) { row.remove(); }
        });
    }
})();
