{{-- Customer chat (auto-assistant + staff). Separate from page forms: typing in chat can never submit a booking/order (P8). --}}
<div id="vchat" data-history="{{ route('public.chat.history', $business) }}" data-send="{{ route('public.chat.send', $business) }}" data-handoff="{{ route('public.chat.handoff', $business) }}" data-name="{{ $business->name }}">
    <button id="vchat-open" type="button" class="fixed right-4 bottom-4 z-40 max-sm:bottom-32 flex h-14 w-14 items-center justify-center gap-2.5 rounded-full bg-sun text-sm font-semibold text-ink-900 shadow-[0_10px_30px_-12px_rgba(23,22,18,.45)] transition hover:bg-sun-deep focus:outline-none focus-visible:ring-4 focus-visible:ring-ink-900/30 sm:right-5 sm:bottom-5 sm:h-auto sm:w-auto sm:py-3 sm:pr-5 sm:pl-3" aria-expanded="false" aria-controls="vchat-panel" aria-label="{{ __('Ask us anything') }}">
        <span class="flex h-9 w-9 items-center justify-center sm:h-7 sm:w-7"><x-icon name="chat" class="h-[18px] w-[18px] sm:h-4 sm:w-4" /></span><span class="hidden sm:inline">{{ __('Ask us anything') }}</span>
    </button>
    <section id="vchat-panel" class="fixed inset-0 z-50 hidden flex-col overflow-hidden bg-white sm:inset-auto sm:right-5 sm:bottom-5 sm:h-[36rem] sm:w-[25rem] sm:rounded-2xl sm:border sm:border-line sm:shadow-[0_30px_80px_-20px_rgba(0,0,0,.35)]" role="dialog" aria-label="{{ __('Chat with :business', ['business' => $business->name]) }}">
        <header class="flex items-center gap-3 border-b border-line px-4 py-3.5">
            <span class="flex h-10 w-10 items-center justify-center rounded-full bg-ink-900 text-sun"><x-icon name="spark" class="h-5 w-5" /></span>
            <div class="min-w-0 flex-1">
                <p class="truncate font-semibold">{{ $business->name }}</p>
                <p id="vchat-state" class="text-xs text-ink-500">{{ __('Auto-assistant · staff can join anytime') }}</p>
            </div>
            <button id="vchat-min" type="button" class="flex h-9 w-9 items-center justify-center rounded-full text-ink-500 hover:bg-tile" aria-label="{{ __('Minimize chat') }}">—</button>
        </header>
        <div id="vchat-log" class="dots flex-1 space-y-3 overflow-y-auto bg-tile p-4 text-sm" aria-live="polite">
            <div class="max-w-[85%] rounded-2xl rounded-tl-md bg-white px-3.5 py-2.5">
                {{ $business->greeting ?: __('Hi! I’m :business’s auto-assistant. Ask about prices, hours or open times — English, Tagalog or Taglish is fine.', ['business' => $business->name]) }}
            </div>
        </div>
        <form id="vchat-form" class="border-t border-line p-3">
            <div class="flex gap-2">
                <label for="vchat-input" class="sr-only">{{ __('Message') }}</label>
                <input id="vchat-input" name="message" maxlength="1000" autocomplete="off" class="input rounded-full" placeholder="{{ __('Type your message…') }}">
                <button class="btn btn-sun px-4" aria-label="{{ __('Send') }}"><x-icon name="arrow" class="h-4 w-4" /></button>
            </div>
            <div class="mt-2 flex items-center justify-between text-xs text-ink-500">
                <button id="vchat-staff" type="button" class="link">{{ __('Talk to staff') }}</button>
                <span>{{ __('Nothing is booked until you confirm a form.') }}</span>
            </div>
        </form>
    </section>
</div>
@push('scripts')
<script>
(() => {
    const root = document.getElementById('vchat'), panel = document.getElementById('vchat-panel'), log = document.getElementById('vchat-log');
    const openBtn = document.getElementById('vchat-open'), form = document.getElementById('vchat-form'), input = document.getElementById('vchat-input');
    const stateEl = document.getElementById('vchat-state');
    const csrf = document.querySelector('meta[name=csrf-token]').content;
    let loaded = false, busy = false, lastId = 0, poll = null;
    const T = {{ \Illuminate\Support\Js::from([
        'states' => ['ai_active' => __('Auto-assistant · staff can join anytime'), 'waiting_for_staff' => __('Waiting for staff · auto-replies paused'), 'staff_active' => __('Staff is replying'), 'closed' => __('Conversation closed')],
        'ai' => __('Auto-assistant'), 'staff' => __('Staff'), 'review' => __('Review & confirm'), 'typing' => __('Typing…'),
        'slow' => __('You’re sending messages quickly. Please wait a moment.'), 'failed' => __('Message not sent. Please try again or use the forms on this page.'),
    ]) }};
    const states = T.states;

    function bubble(m) {
        const wrap = document.createElement('div');
        const mine = m.from === 'customer';
        wrap.className = mine ? 'flex justify-end' : '';
        const b = document.createElement('div');
        b.className = mine ? 'max-w-[85%] rounded-2xl rounded-tr-md bg-ink-900 px-3.5 py-2.5 text-white whitespace-pre-line' : (m.from === 'system' ? 'mx-auto max-w-[90%] rounded-lg bg-amber-50 px-3 py-2 text-center text-xs text-amber-900' : 'max-w-[85%] rounded-2xl rounded-tl-md bg-white px-3.5 py-2.5 whitespace-pre-line');
        if (m.from === 'ai' || m.from === 'staff') {
            const who = document.createElement('p');
            who.className = 'mb-0.5 text-[11px] font-medium text-ink-500';
            who.textContent = m.from === 'ai' ? T.ai : (m.name || T.staff);
            b.appendChild(who);
        }
        b.appendChild(document.createTextNode(m.body));
        if (m.draft) {
            const card = document.createElement('div');
            card.className = 'mt-2.5 rounded-xl bg-sun-soft p-3';
            const t = document.createElement('p'); t.className = 'font-semibold'; t.textContent = m.draft.title; card.appendChild(t);
            (m.draft.lines || []).forEach(l => { const p = document.createElement('p'); p.className = 'text-xs text-ink-600'; p.textContent = l; card.appendChild(p); });
            const a = document.createElement('a'); a.href = m.draft.url; a.className = 'btn btn-primary btn-sm mt-2.5 w-full'; a.textContent = T.review;
            card.appendChild(a); b.appendChild(card);
        }
        wrap.appendChild(b);
        log.appendChild(wrap);
    }
    function render(data) {
        (data.messages || []).forEach(m => { if (m.id > lastId) { bubble(m); lastId = m.id; } });
        stateEl.textContent = states[data.state] || states.ai_active;
        log.scrollTop = log.scrollHeight;
        clearInterval(poll);
        if (data.state === 'waiting_for_staff' || data.state === 'staff_active') poll = setInterval(refresh, 8000);
    }
    async function refresh() {
        const r = await fetch(root.dataset.history, { headers: { Accept: 'application/json' } });
        if (r.ok) render(await r.json());
    }
    async function post(url, body) {
        const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body || {}) });
        if (r.status === 429) { bubble({ from: 'system', body: T.slow }); return; }
        if (!r.ok) { bubble({ from: 'system', body: T.failed }); return; }
        return await r.json();
    }
    function resetLog() { [...log.children].slice(1).forEach(n => n.remove()); lastId = 0; }
    function open() {
        panel.classList.remove('hidden'); panel.classList.add('flex'); openBtn.classList.add('hidden'); openBtn.setAttribute('aria-expanded', 'true');
        input.focus(); fitToViewport();
        if (!loaded) { loaded = true; refresh(); }
    }
    function close() { panel.classList.add('hidden'); panel.classList.remove('flex'); fitToViewport(); openBtn.classList.remove('hidden'); openBtn.setAttribute('aria-expanded', 'false'); openBtn.focus(); }
    // Phones: keep the full-screen chat (and its message box) inside the visible area when the keyboard opens.
    const vv = window.visualViewport;
    function fitToViewport() {
        if (!vv || window.innerWidth >= 640 || panel.classList.contains('hidden')) { panel.style.height = ''; panel.style.top = ''; return; }
        panel.style.top = vv.offsetTop + 'px';
        panel.style.height = vv.height + 'px';
        log.scrollTop = log.scrollHeight;
    }
    if (vv) { vv.addEventListener('resize', fitToViewport); vv.addEventListener('scroll', fitToViewport); }
    openBtn.addEventListener('click', open);
    document.querySelectorAll('[data-open-chat]').forEach(el => el.addEventListener('click', open));
    document.getElementById('vchat-min').addEventListener('click', close);
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !panel.classList.contains('hidden')) close(); });
    form.addEventListener('submit', async e => {
        e.preventDefault();
        const text = input.value.trim();
        if (!text || busy) return;
        busy = true; input.value = '';
        bubble({ from: 'customer', body: text });
        const typing = document.createElement('p'); typing.className = 'text-xs text-ink-500'; typing.textContent = T.typing; log.appendChild(typing); log.scrollTop = log.scrollHeight;
        let data = null;
        try { data = await post(root.dataset.send, { message: text }); } finally { typing.remove(); busy = false; }
        if (data) { resetLog(); render(data); }
    });
    document.getElementById('vchat-staff').addEventListener('click', async () => { const d = await post(root.dataset.handoff); if (d) { resetLog(); render(d); } });
})();
</script>
@endpush
