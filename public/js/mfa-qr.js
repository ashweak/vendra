// Draws the two-factor setup QR code (otpauth link) as an SVG, in the browser. Uses qrcode.js (MIT, Kazuhiko Arase).
(function () {
    'use strict';
    function draw(box) {
        if (typeof qrcode !== 'function') return;
        var qr = qrcode(0, 'M');
        qr.addData(box.getAttribute('data-otpauth'));
        qr.make();
        var n = qr.getModuleCount(), q = 4, size = n + q * 2, d = '';
        for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) if (qr.isDark(r, c)) d += 'M' + (c + q) + ' ' + (r + q) + 'h1v1h-1z';
        var ns = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('viewBox', '0 0 ' + size + ' ' + size);
        svg.setAttribute('shape-rendering', 'crispEdges');
        svg.setAttribute('role', 'img');
        svg.setAttribute('aria-label', 'QR code for setting up two-factor authentication in your authenticator app');
        svg.setAttribute('class', 'h-full w-full');
        var bg = document.createElementNS(ns, 'rect');
        bg.setAttribute('width', size); bg.setAttribute('height', size); bg.setAttribute('fill', '#ffffff');
        var path = document.createElementNS(ns, 'path');
        path.setAttribute('d', d); path.setAttribute('fill', '#171612');
        var title = document.createElementNS(ns, 'title');
        title.textContent = 'Scan with your authenticator app';
        svg.appendChild(title); svg.appendChild(bg); svg.appendChild(path);
        box.replaceChildren(svg);
        box.removeAttribute('aria-busy');
    }
    // "Copy key" for typing the key into the app by hand (shown only where copying is possible).
    function copyButton(btn) {
        if (!navigator.clipboard) return;
        btn.hidden = false;
        btn.addEventListener('click', function () {
            navigator.clipboard.writeText(btn.getAttribute('data-copy-key')).then(function () {
                btn.textContent = 'Copied';
                setTimeout(function () { btn.textContent = 'Copy key'; }, 2000);
            }, function () { btn.textContent = 'Select the key to copy it'; });
        });
    }
    function init() {
        document.querySelectorAll('[data-otpauth]').forEach(draw);
        document.querySelectorAll('[data-copy-key]').forEach(copyButton);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
