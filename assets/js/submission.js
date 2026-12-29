/* PrideChecker — Hinweis-Formular: Feldgruppen je Meldungstyp ein-/ausblenden. */
(function () {
    'use strict';
    var form = document.getElementById('pc-submission-form');
    if (!form) {
        return;
    }
    var radios = form.querySelectorAll('input[name="subject_type"]');
    if (!radios.length) {
        return;
    }

    function currentType() {
        var checked = form.querySelector('input[name="subject_type"]:checked');
        return checked ? checked.value : 'person';
    }

    function apply() {
        var type = currentType();
        Array.prototype.forEach.call(form.querySelectorAll('.type-group'), function (group) {
            var forTypes = (group.getAttribute('data-for') || '').split(/\s+/);
            var show = forTypes.indexOf(type) !== -1;
            group.style.display = show ? '' : 'none';
            Array.prototype.forEach.call(group.querySelectorAll('input[required], select[required]'), function (el) {
                if (show) {
                    el.setAttribute('required', 'required');
                } else {
                    el.removeAttribute('required');
                }
            });
        });
        var label = form.querySelector('[data-label-person]');
        if (label) {
            var text = label.getAttribute('data-label-' + type);
            if (text) {
                label.childNodes[0].nodeValue = text + ' ';
            }
        }
        var input = form.querySelector('#subject_label');
        if (input) {
            var placeholders = { person: 'z. B. Dana Terrace', werk: 'z. B. „The Owl House“', general: 'z. B. ein Branchen-Thema' };
            if (placeholders[type]) {
                input.setAttribute('placeholder', placeholders[type]);
            }
        }
    }

    Array.prototype.forEach.call(radios, function (radio) {
        radio.addEventListener('change', apply);
    });
    apply();
    /* ---------- Tätigkeitsbereich: Präzisierungsfeld nur bei Sonstiges ---------- */
    Array.prototype.forEach.call(form.querySelectorAll('select[data-detail-target]'), function (select) {
        var wrap = document.getElementById(select.getAttribute('data-detail-target'));
        if (!wrap) {
            return;
        }
        var apply = function () {
            var option = select.options[select.selectedIndex];
            var show = option !== undefined && option.getAttribute('data-slug') === 'sonstiges';
            wrap.style.display = show ? '' : 'none';
        };
        select.addEventListener('change', apply);
        apply();
    });
})();
