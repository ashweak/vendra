// Walks every page a visitor, customer, staff member, manager, owner and platform admin can reach by
// following links, and fails on anything broken: server errors, dead links, links to pages that role
// can't open, script errors, missing files, controls you can't see, and pages wider than the screen.
// Writes screenshots/crawl-report.txt. Run against a seeded app: node scripts/crawl.mjs
import { chromium } from 'playwright';
import fs from 'node:fs';

const BASE = process.env.BASE_URL || 'http://127.0.0.1:8000';
const OUT = 'screenshots';
const LIMIT = 260; // pages per role
fs.mkdirSync(OUT, { recursive: true });

const problems = [];
problems.push = (...items) => { items.forEach(i => console.log('   ✗', i)); return Array.prototype.push.apply(problems, items); };
const lines = [];
const note = (...a) => { lines.push(a.join(' ')); console.log(...a); };

// Never follow these: they sign you out, are machine endpoints, or only differ by an endless query.
const SKIP = [/\/logout/, /\/webhooks\//, /\/push\/latest/, /\/slots\b/, /\/chat$/, /\/email\/verify\//, /\/reset-password\//, /\.ics$/, /\/r\/[^/]+$/];

function normal(href, base = BASE) {
    const u = new URL(href, base);
    u.hash = '';
    return u;
}

// Page "shape" for limiting near-duplicates: numbers and query values collapse.
const shapeOf = u => u.pathname.replace(/\/\d+(?=\/|$)/g, '/#') + '?' + [...u.searchParams.keys()].sort().join('&') + (u.searchParams.get('frame') ? u.searchParams.get('layout') : '');

async function checkPage(page) {
    return await page.evaluate(() => {
        const out = [];
        const visible = el => {
            const r = el.getBoundingClientRect();
            const s = getComputedStyle(el);
            return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.display !== 'none' && Number(s.opacity) > 0.05 && !el.closest('[hidden],dialog:not([open]),details:not([open]) > :not(summary)');
        };
        // Any CSS color (rgb, oklch, color-mix…) → [r, g, b, alpha 0–1], via a 1×1 canvas.
        const cv = document.createElement('canvas'); cv.width = cv.height = 1;
        const cx = cv.getContext('2d', { willReadFrequently: true });
        const rgb = c => { cx.clearRect(0, 0, 1, 1); cx.fillStyle = '#000'; cx.fillStyle = c; cx.fillRect(0, 0, 1, 1); const d = cx.getImageData(0, 0, 1, 1).data; return [d[0], d[1], d[2], d[3] / 255]; };
        const lum = ([r, g, b]) => { const f = v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }; return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b); };
        const bgOf = el => {
            for (let e = el; e; e = e.parentElement) {
                const c = rgb(getComputedStyle(e).backgroundColor);
                if ((c[3] ?? 1) > 0.5) return c;
                if (getComputedStyle(e).backgroundImage !== 'none') return null; // gradient/photo: can't judge
            }
            return [255, 255, 255, 1];
        };
        const contrast = (a, b) => { const x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
        const label = el => (el.getAttribute('aria-label') || el.innerText || el.value || el.name || el.id || el.tagName).trim().slice(0, 40);

        for (const el of document.querySelectorAll('button, a.btn, [role=button], input:not([type=hidden]), select, textarea')) {
            if (!visible(el) || el.closest('.sr-only')) continue;
            const r = el.getBoundingClientRect();
            if (el.type !== 'checkbox' && el.type !== 'radio' && (r.width < 16 || r.height < 16)) out.push(`tiny control "${label(el)}" ${Math.round(r.width)}x${Math.round(r.height)}`);
            if (el.type === 'file') {
                const b = getComputedStyle(el, '::file-selector-button');
                if ((rgb(b.backgroundColor)[3] ?? 1) < 0.5 && b.borderStyle === 'none') out.push(`file picker "${label(el)}" has no visible button`);
                continue;
            }
            const text = (el.innerText || el.value || '').trim();
            if (!text) continue;
            const bg = bgOf(el);
            const fg = rgb(getComputedStyle(el).color);
            if (bg && contrast(fg, bg) < 2) out.push(`hard-to-see text on "${label(el)}" (${fg.slice(0, 3)} on ${bg.slice(0, 3)})`);
        }
        // Buttons/links that say nothing to a screen reader.
        for (const el of document.querySelectorAll('button, a[href]')) {
            if (!visible(el)) continue;
            const name = (el.getAttribute('aria-label') || el.innerText || el.getAttribute('title') || el.querySelector('img[alt]')?.alt || '').trim();
            if (!name) out.push(`unnamed ${el.tagName.toLowerCase()} ${el.outerHTML.slice(0, 80)}`);
        }
        if (document.scrollingElement.scrollWidth > innerWidth + 1) out.push(`page is ${document.scrollingElement.scrollWidth}px wide in a ${innerWidth}px window`);
        if (/(Whoops|Undefined (variable|array key|index)|ErrorException|SQLSTATE|Call to undefined|\{\{|@endif|@foreach)/.test(document.body.innerText)) out.push('raw error or template text on page');
        return out;
    });
}

// Everything a person can use on the page: links (by address) and controls (by name/label/text).
// open = also open folded menus/sections first, as someone on a smaller screen would.
async function features(page, open) {
    if (open) {
        const menu = page.locator('label[for="nav-toggle"][aria-label="Open menu"]');
        if (await menu.count() && await menu.first().isVisible()) { await menu.first().click(); await page.waitForTimeout(350); }
        await page.evaluate(() => document.querySelectorAll('details:not([open])').forEach(d => { d.open = true; }));
        await page.waitForTimeout(100);
    }
    return await page.evaluate(() => {
        const keys = new Set();
        const shown = el => {
            if (el.closest('.sr-only,[aria-hidden="true"],dialog:not([open])')) return false;
            const r = el.getBoundingClientRect();
            const st = getComputedStyle(el);
            if (r.width < 2 || r.height < 2 || r.right <= 0 || r.bottom <= -5000 || st.visibility === 'hidden' || Number(st.opacity) < 0.05) return false;
            for (let e = el; e; e = e.parentElement) if (getComputedStyle(e).display === 'none') return false;
            return true;
        };
        const txt = el => (el.getAttribute('aria-label') || el.getAttribute('name') || el.innerText || el.value || el.getAttribute('title') || '').trim().replace(/\s+/g, ' ').toLowerCase().slice(0, 40);
        for (const a of document.querySelectorAll('a[href]')) {
            if (!shown(a)) continue;
            const u = new URL(a.href, location.href);
            if (u.origin === location.origin) { if (u.pathname === location.pathname && u.search === location.search) continue; keys.add('link ' + u.pathname + u.search); }
            else keys.add('link ' + u.href);
        }
        for (const el of document.querySelectorAll('button, input:not([type=hidden]), select, textarea')) {
            if (!shown(el) && !(el.matches('input[type=radio],input[type=checkbox]') && el.closest('label') && shown(el.closest('label')))) continue;
            const k = txt(el);
            if (k) keys.add(el.tagName.toLowerCase() + ' ' + k);
        }
        return [...keys];
    });
}

async function crawl(browser, role, start, login, signedIn = true, base = BASE) {
    const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 }, timezoneId: 'Asia/Manila' });
    const page = await ctx.newPage();
    let current = '';
    const pageIssues = [];
    page.on('pageerror', e => pageIssues.push(`script error: ${String(e).slice(0, 160)}`));
    page.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) pageIssues.push(`console error: ${m.text().slice(0, 160)}`); });
    page.on('response', r => { if (r.status() >= 400 && r.request().resourceType() !== 'document' && new URL(r.url()).origin === new URL(base).origin) pageIssues.push(`${r.status()} for ${r.request().resourceType()} ${new URL(r.url()).pathname}`); });
    if (login) await login(page);

    const seen = new Set();
    const pages = [];
    const desktop = new Map();
    const shapes = new Map();
    const queue = start.map(s => [normal(s, base).href, '(start)']);
    let visited = 0;
    while (queue.length && visited < LIMIT) {
        const [url, from] = queue.shift();
        if (seen.has(url)) continue;
        seen.add(url);
        const u = new URL(url);
        const shape = shapeOf(u);
        shapes.set(shape, (shapes.get(shape) || 0) + 1);
        if (shapes.get(shape) > 2) continue;
        current = url;
        // Check the response first so downloads (CSV, JSON, ICS) aren't opened as pages.
        const head = await ctx.request.get(url, { maxRedirects: 5 }).catch(e => ({ status: () => 0, headers: () => ({}), err: e }));
        const status = head.status();
        const type = (head.headers()['content-type'] || '');
        visited++;
        if (status >= 400 || status === 0) {
            problems.push(`[${role}] ${status} ${u.pathname}${u.search} (linked from ${from})`);
            continue;
        }
        if (!type.includes('text/html')) { note(`  ${role} ${status} ${type.split(';')[0]} ${u.pathname}`); continue; }
        pageIssues.length = 0;
        pages.push(url);
        await page.goto(url, { waitUntil: 'networkidle' }).catch(e => pageIssues.push(`navigation: ${e.message.slice(0, 120)}`));
        if (signedIn && login && new URL(page.url()).pathname.endsWith('/login') && !u.pathname.endsWith('/login')) {
            problems.push(`[${role}] ${u.pathname} signed the user out (linked from ${from})`);
            await login(page);
            continue;
        }
        const found = [...pageIssues, ...(await checkPage(page))];
        desktop.set(url, { lang: await page.evaluate(() => document.documentElement.lang), keys: await features(page, true) });
        for (const f of new Set(found)) problems.push(`[${role}] ${u.pathname}${u.search}: ${f}`);
        note(`  ${role} ${status} ${u.pathname}${u.search}${found.length ? '  ✗ ' + found.length : ''}`);
        const links = await page.$$eval('a[href]', as => as.map(a => a.href));
        for (const l of links) {
            const n = normal(l, base);
            if (n.origin !== new URL(base).origin || SKIP.some(r => r.test(n.pathname))) continue;
            if (!seen.has(n.href)) queue.push([n.href, u.pathname + u.search]);
        }
    }

    // Tablets (portrait and landscape) and a phone: every page again. Tablets must offer everything the
    // desktop page offers (after opening the menu and folded sections) and pass the same checks.
    const devices = [
        { name: 'tablet portrait', width: 768, height: 1024, parity: true, full: true },
        { name: 'tablet landscape', width: 1024, height: 768, parity: true, full: true },
        { name: 'phone', width: 390, height: 844, parity: false, full: false },
    ];
    for (const d of devices) {
        await page.setViewportSize({ width: d.width, height: d.height });
        for (const url of pages) {
            const u = new URL(url);
            pageIssues.length = 0;
            const r = await page.goto(url, { waitUntil: 'networkidle' }).catch(() => null);
            if (!r || !(r.headers()['content-type'] || '').includes('text/html') || r.status() >= 400) continue;
            const wide = await page.evaluate((w) => {
                if (document.scrollingElement.scrollWidth <= innerWidth + 1) return null;
                // The outermost elements that stick out past the right edge (their parents fit).
                const out = [];
                for (const el of document.body.querySelectorAll('*')) {
                    const r = el.getBoundingClientRect();
                    if (r.width === 0 || r.right <= innerWidth + 1) continue;
                    const p = el.parentElement.getBoundingClientRect();
                    if (p.right > innerWidth + 1) continue;
                    out.push(`<${el.tagName.toLowerCase()} class="${(el.getAttribute('class') || '').slice(0, 70)}"> ${Math.round(r.width)}px "${(el.innerText || '').trim().slice(0, 30)}"`);
                    if (out.length === 3) break;
                }
                return `${document.scrollingElement.scrollWidth}px wide on a ${w}px screen — ${out.join(' | ') || 'no single culprit'}`;
            }, d.width);
            const tag = `[${role} ${d.name}] ${u.pathname}${u.search}`;
            if (wide) problems.push(`${tag}: page is ${wide}`);
            if (d.full) {
                for (const f of new Set([...pageIssues, ...(await checkPage(page))].filter(f => !f.startsWith('page is ')))) problems.push(`${tag}: ${f}`);
            }
            if (d.parity && desktop.has(url)) {
                const was = desktop.get(url);
                // Customer pages remember the visitor's language; compare in the language desktop used.
                if (await page.evaluate(() => document.documentElement.lang) !== was.lang) {
                    const again = new URL(url); again.searchParams.set('lang', was.lang.startsWith('en') ? 'en' : 'fil');
                    await page.goto(again.href, { waitUntil: 'networkidle' }).catch(() => null);
                    await page.goto(url, { waitUntil: 'networkidle' }).catch(() => null);
                }
                const have = new Set(await features(page, true));
                const missing = was.keys.filter(k => !have.has(k));
                if (missing.length) problems.push(`${tag}: not available on tablet: ${missing.slice(0, 8).join(' · ')}`);
            }
        }
    }
    note(`${role}: ${visited} pages checked`);
    await ctx.close();
}

const loginAs = email => async page => {
    await page.goto(`${BASE}/login`);
    await page.fill('#email', email);
    await page.fill('#password', 'password');
    await page.click('button:has-text("Sign in")');
    await page.waitForLoadState('networkidle');
};

const browser = await chromium.launch();
const slugs = ['lumina-studio', 'ganda-beauty', 'kislap-cleaning'];
// Vendra Control first (its one-time enrolment link expires after 30 minutes), as a Super admin, signed in with a virtual passkey (passkeys need a host name, so localhost).
const CTL = process.env.CONTROL_BASE || 'http://localhost:8000/ctl-ci';
await crawl(browser, 'control admin', [`${CTL}/`], async page => {
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('WebAuthn.enable');
    await cdp.send('WebAuthn.addVirtualAuthenticator', { options: { protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true } });
    await page.goto(fs.readFileSync(process.env.CONTROL_CRAWL_ENROL_FILE || '/tmp/enrol-crawl.txt', 'utf8').trim());
    await page.click('[data-passkey-start]');
    await page.waitForURL(/\/codes$/, { timeout: 15000 });
    await page.click("text=I've saved them");
    await page.waitForLoadState('networkidle');
}, true, new URL(CTL).origin);
// Visitor: landing, sign-in pages, and every customer page of the demo businesses.
await crawl(browser, 'visitor', ['/', '/login', '/register', '/forgot-password', ...slugs.flatMap(s => [`/b/${s}`, `/b/${s}/privacy`]),
    // Every layout with real data from each business (framed previews don't stick to the session).
    ...slugs.flatMap(s => ['classic', 'brochure', 'spotlight', 'cafe', 'panel', 'shop'].map(l => `/b/${s}?frame=1&layout=${l}`))]);
// Customer: places a booking request first, then walks their pages (result, my bookings, chat).
await crawl(browser, 'customer', ['/b/lumina-studio/my', '/b/lumina-studio'], async page => {
    await page.goto(`${BASE}/b/lumina-studio/book`);
    await page.selectOption('#service', { index: 1 });
    const d = new Date(); d.setDate(d.getDate() + 3); if (d.getDay() === 0) d.setDate(d.getDate() + 1);
    await page.fill('#date', d.toISOString().slice(0, 10)); await page.dispatchEvent('#date', 'change');
    await page.waitForSelector('#slots button', { timeout: 8000 });
    await page.locator('#slots button').last().click();
    await page.fill('#name', 'Crawl Tester'); await page.fill('#email', 'crawl@example.test'); await page.fill('#phone', '0918 555 0101');
    await page.click('button:has-text("Review booking")');
    await page.check('input[name=confirmed]');
    await page.click('button:has-text("Confirm and submit")');
    await page.waitForLoadState('networkidle');
}, false);
await crawl(browser, 'owner', ['/app'], loginAs('owner@lumina.test'));
await crawl(browser, 'manager', ['/app'], loginAs('manager@lumina.test'));
await crawl(browser, 'staff', ['/app'], loginAs('joy@lumina.test'));
await crawl(browser, 'retail owner', ['/app'], loginAs('owner@ganda.test'));
await crawl(browser, 'cleaning owner', ['/app'], loginAs('owner@kislap.test'));

await browser.close();

const unique = [...new Set(problems)];
fs.writeFileSync(`${OUT}/crawl-report.txt`, (unique.length ? unique.join('\n') : 'No problems found.') + '\n\n' + lines.join('\n') + '\n');
console.log(`\n${unique.length} problem(s)`);
unique.forEach(p => console.log(' ✗', p));
process.exit(unique.length ? 1 : 0);
