// Vendra Control: passkey buttons and confirmations. Loaded as a file (Control's CSP allows no inline script).
(() => {
    'use strict';
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const b64uToBuf = (s) => {
        const b = atob(s.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((s.length + 3) % 4));
        const out = new Uint8Array(b.length);
        for (let i = 0; i < b.length; i++) out[i] = b.charCodeAt(i);
        return out.buffer;
    };
    const bufToB64u = (buf) => {
        if (!buf) return null;
        const bytes = new Uint8Array(buf);
        let s = '';
        for (let i = 0; i < bytes.length; i++) s += String.fromCharCode(bytes[i]);
        return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    };
    const post = async (url, body) => {
        const r = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: JSON.stringify(body || {}),
        });
        let data = {};
        try { data = await r.json(); } catch (e) { /* not JSON */ }
        if (!r.ok) {
            if (data.step_up) { window.location.href = data.step_up; }
            throw new Error(data.message || 'Something went wrong. Try again.');
        }
        return data;
    };

    document.querySelectorAll('[data-passkey]').forEach((box) => {
        const btn = box.querySelector('[data-passkey-start]');
        const err = box.querySelector('[data-passkey-error]');
        const nameInput = box.querySelector('[data-passkey-name]');
        const showError = (m) => { if (err) { err.textContent = m; err.classList.remove('hidden'); } };
        if (!window.PublicKeyCredential || !navigator.credentials) {
            btn.disabled = true;
            showError('This browser does not support passkeys. Use an up-to-date Chrome, Safari, Edge or Firefox.');
            return;
        }
        btn.addEventListener('click', async () => {
            if (err) err.classList.add('hidden');
            btn.disabled = true;
            try {
                const opts = await post(box.dataset.options);
                const pk = opts.publicKey;
                pk.challenge = b64uToBuf(pk.challenge);
                let cred;
                if (box.dataset.mode === 'create') {
                    pk.user.id = b64uToBuf(pk.user.id);
                    (pk.excludeCredentials || []).forEach((c) => { c.id = b64uToBuf(c.id); });
                    delete pk.extensions;
                    cred = await navigator.credentials.create({ publicKey: pk });
                } else {
                    (pk.allowCredentials || []).forEach((c) => { c.id = b64uToBuf(c.id); });
                    cred = await navigator.credentials.get({ publicKey: pk });
                }
                const r = cred.response;
                const credential = {
                    id: cred.id, type: cred.type,
                    response: box.dataset.mode === 'create'
                        ? { clientDataJSON: bufToB64u(r.clientDataJSON), attestationObject: bufToB64u(r.attestationObject) }
                        : { clientDataJSON: bufToB64u(r.clientDataJSON), authenticatorData: bufToB64u(r.authenticatorData), signature: bufToB64u(r.signature), userHandle: bufToB64u(r.userHandle) },
                };
                const done = await post(box.dataset.submit, { credential, name: nameInput ? nameInput.value : null });
                window.location.assign(done.redirect || window.location.href);
            } catch (e) {
                const msg = e && e.name === 'InvalidStateError'
                    ? 'This device already has one of your passkeys (it may be synced, e.g. by Google Password Manager). To add a separate one, choose another place to save it, such as Windows Hello or a security key.'
                    : (e && e.name === 'NotAllowedError' ? 'The passkey request was cancelled or timed out. Try again.' : (e.message || 'Something went wrong.'));
                showError(msg);
                btn.disabled = false;
            }
        });
    });

    // Forms that change something important ask once more.
    document.querySelectorAll('form[data-confirm]').forEach((f) => {
        f.addEventListener('submit', (e) => { if (!window.confirm(f.dataset.confirm)) e.preventDefault(); });
    });
})();
