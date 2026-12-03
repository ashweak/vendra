// Six-box code entry for two-factor codes (see resources/views/components/code-input.blade.php).
(function () {
    'use strict';
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function setup(group) {
        var boxes = Array.prototype.slice.call(group.querySelectorAll('input'));
        var form = group.closest('form');
        var hint = group.querySelector('[data-code-hint]');
        if (!form || boxes.length !== 6) return;

        function digits(s) { return String(s || '').replace(/\D/g, ''); }
        function value() { return boxes.map(function (b) { return b.value; }).join(''); }
        function clearMarks() {
            boxes.forEach(function (b) { b.classList.remove('is-bad', 'border-red-500'); b.removeAttribute('aria-invalid'); });
            group.querySelector('.code-shake') && group.querySelector('.code-shake').classList.remove('code-shake');
        }
        // Put a run of digits into the boxes starting at `from`, then focus the next empty box.
        function fill(from, text) {
            var d = digits(text);
            if (d.length >= 6) { from = 0; }
            for (var i = 0; i < d.length && from + i < 6; i++) boxes[from + i].value = d[i];
            var next = Math.min(from + d.length, 5);
            boxes[next].focus();
            boxes[next].select();
        }

        boxes.forEach(function (box, i) {
            box.addEventListener('focus', function () { box.select(); });
            box.addEventListener('input', function () {
                clearMarks();
                var d = digits(box.value);
                if (d.length > 1) { box.value = ''; fill(i, d); return; } // phone suggestion or autofill
                box.value = d;
                if (d && i < 5) { boxes[i + 1].focus(); }
            });
            box.addEventListener('paste', function (e) {
                var text = (e.clipboardData || window.clipboardData).getData('text');
                if (!digits(text)) return;
                e.preventDefault();
                clearMarks();
                fill(i, text);
            });
            box.addEventListener('keydown', function (e) {
                if (e.key === 'Backspace' && !box.value && i > 0) { e.preventDefault(); boxes[i - 1].value = ''; boxes[i - 1].focus(); }
                else if (e.key === 'ArrowLeft' && i > 0) { e.preventDefault(); boxes[i - 1].focus(); }
                else if (e.key === 'ArrowRight' && i < 5) { e.preventDefault(); boxes[i + 1].focus(); }
            });
        });

        var sending = false;
        form.addEventListener('submit', function (e) {
            if (sending) { e.preventDefault(); return; }
            var code = value();
            if (!/^\d{6}$/.test(code)) {
                e.preventDefault();
                var first = boxes.find(function (b) { return !b.value; }) || boxes[0];
                boxes.forEach(function (b) { if (!b.value) { b.classList.add('is-bad'); b.setAttribute('aria-invalid', 'true'); } });
                if (hint) hint.textContent = 'Enter all 6 digits.';
                first.focus();
                return;
            }
            // Confirmation: each box turns green in turn, then the form is sent.
            e.preventDefault();
            sending = true;
            clearMarks();
            var button = form.querySelector('button[type=submit], button:not([type])');
            if (button) { button.disabled = true; button.dataset.label = button.textContent; button.textContent = 'Checking…'; }
            var step = reduce ? 0 : 110;
            boxes.forEach(function (b, i) { setTimeout(function () { b.classList.add('is-ok'); }, i * step); });
            setTimeout(function () { HTMLFormElement.prototype.submit.call(form); }, reduce ? 0 : 6 * step + 220);
        });

        // Coming back with the browser's back button: allow sending again.
        window.addEventListener('pageshow', function () {
            sending = false;
            boxes.forEach(function (b) { b.classList.remove('is-ok'); });
            var button = form.querySelector('button[disabled]');
            if (button) { button.disabled = false; if (button.dataset.label) button.textContent = button.dataset.label; }
        });
    }

    function init() { document.querySelectorAll('[data-code-input]').forEach(setup); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
