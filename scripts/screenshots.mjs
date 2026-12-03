// Captures screenshots of the running app (fictional seed data) for review and the portfolio.
// Usage: BASE=http://127.0.0.1:8000 node scripts/screenshots.mjs
import { chromium } from 'playwright';
import fs from 'node:fs';

const BASE = process.env.BASE || 'http://127.0.0.1:8000';
const OUT = 'screenshots';
fs.mkdirSync(OUT, { recursive: true });
const browser = await chromium.launch();
const log = (...a) => console.log('•', ...a);

async function shot(page, name, full = true) {
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.screenshot({ path: `${OUT}/${name}.png`, fullPage: full });
    log(name, page.url());
}
async function login(page, email) {
    await page.goto(`${BASE}/login`);
    await page.fill('#email', email);
    await page.fill('#password', 'password');
    await page.click('button:has-text("Sign in")');
    await page.waitForLoadState('networkidle');
}

// ---------- Customer side (desktop)
const ctx = await browser.newContext({ viewport: { width: 1280, height: 860 }, locale: 'en-PH', timezoneId: 'Asia/Manila' });
let page = await ctx.newPage();
const errors = [];
page.on('pageerror', e => errors.push(String(e)));
await page.goto(BASE); await shot(page, '01-landing');
// The sticky navigation must stay on screen all the way down (landing and a customer page).
for (const url of [BASE, `${BASE}/b/lumina-studio`]) {
  await page.goto(url);
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await page.waitForTimeout(300);
  const top = await page.evaluate(() => { const el = document.querySelector('nav[aria-label="Main"], header nav, header'); return el ? Math.round(el.getBoundingClientRect().top) : null; });
  log('sticky-nav', url, top);
  if (top === null || top < -5 || top > 120) throw new Error(`Navigation scrolled away on ${url} (top=${top})`);
}
await page.goto(BASE); await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await page.waitForTimeout(300); await shot(page, '01b-landing-scrolled', false);
await page.goto(`${BASE}/register`); await shot(page, '01b-register', false);
await page.goto(`${BASE}/login`); await shot(page, '01c-login', false);
await page.goto(`${BASE}/b/lumina-studio`); await shot(page, '02-public-home');

await page.goto(`${BASE}/b/lumina-studio/book`);
const opts = await page.locator('#service option').allTextContents();
await page.selectOption('#service', { index: 1 });
// next Monday–Saturday date
const d = new Date(); d.setDate(d.getDate() + 2); if (d.getDay() === 0) d.setDate(d.getDate() + 1);
const iso = d.toISOString().slice(0, 10);
await page.fill('#date', iso); await page.dispatchEvent('#date', 'change');
await page.waitForSelector('#slots button', { timeout: 8000 });
await page.locator('#slots button').nth(2).click();
await page.fill('#name', 'Rina Flores'); await page.fill('#email', 'rina@example.test'); await page.fill('#phone', '0918 555 0000');
await shot(page, '03-booking-form');
await page.click('button:has-text("Review booking")');
await shot(page, '04-review');
await page.check('input[name=confirmed]');
await page.click('button:has-text("Confirm and submit")');
await shot(page, '05-result');
await page.goto(`${BASE}/b/lumina-studio/my`); await shot(page, '05b-my-requests-privacy');
await page.goto(`${BASE}/b/lumina-studio/privacy`); await shot(page, '05c-privacy-notice');
await page.goto(`${BASE}/forgot-password`); await shot(page, '05d-forgot-password', false);
await page.goto(`${BASE}/b/does-not-exist`); await shot(page, '05e-404', false);

// Chat
await page.goto(`${BASE}/b/lumina-studio`);
await page.click('#vchat-open');
for (const msg of ['Magkano po ang haircut?', `Pa-book po ng haircut sa ${['linggo','lunes','martes','miyerkules','huwebes','biyernes','sabado'][d.getDay()]} alas tres`]) {
    await page.fill('#vchat-input', msg);
    await page.click('#vchat-form button[aria-label=Send]');
    await page.waitForTimeout(1500);
}
await shot(page, '06-chat', false);

// Appearance (Settings → Appearance): every layout, then every palette on one layout.
for (const l of ['classic', 'brochure', 'spotlight', 'cafe', 'panel', 'shop']) {
    await page.goto(`${BASE}/b/lumina-studio?layout=${l}`); await shot(page, `06t-layout-${l}`);
}
for (const p of ['sunny', 'coral', 'ocean', 'espresso', 'slate', 'garden', 'berry', 'lavender']) {
    await page.goto(`${BASE}/b/lumina-studio?layout=brochure&palette=${p}`); await shot(page, `06p-palette-${p}`, false);
}
// A preview follows the visitor to other pages until they exit it.
await page.goto(`${BASE}/b/lumina-studio?layout=panel&palette=garden`);
await page.goto(`${BASE}/b/lumina-studio/book`); await shot(page, '06q-preview-on-book-page', false);
log('preview-persists', await page.evaluate(() => document.documentElement.dataset.layout + '/' + document.documentElement.dataset.palette));
await page.goto(`${BASE}/b/lumina-studio?preview=off`);
// Seeded pictures: Kislap (cover + gallery + logo) and Ganda (product photos) in other layouts.
await page.goto(`${BASE}/b/kislap-cleaning`); await shot(page, '06r-photos-kislap');
await page.goto(`${BASE}/b/ganda-beauty?layout=cafe&palette=coral`); await shot(page, '06s-photos-ganda-cafe');
await page.goto(`${BASE}/b/ganda-beauty?preview=off`);
// Filipino pages (visitor switch), then back to English for the rest.
await page.goto(`${BASE}/b/ganda-beauty?lang=fil`); await shot(page, '06u-filipino-home');
await page.goto(`${BASE}/b/lumina-studio/book`); await shot(page, '06v-filipino-book', false);
await page.goto(`${BASE}/b/lumina-studio?lang=en`);
await ctx.close();

// ---------- Mobile
const m = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, timezoneId: 'Asia/Manila' });
page = await m.newPage();
await page.goto(`${BASE}/b/ganda-beauty/track`); await shot(page, '07b-mobile-track', false);
await page.goto(`${BASE}/b/ganda-beauty`); await shot(page, '07-mobile-shop');
for (const l of ['classic', 'brochure', 'spotlight', 'cafe', 'panel', 'shop']) {
    await page.goto(`${BASE}/b/ganda-beauty?layout=${l}`); await shot(page, `07t-mobile-layout-${l}`);
}
await page.goto(`${BASE}/b/ganda-beauty?preview=off`);
await page.goto(`${BASE}/b/kislap-cleaning?layout=cafe&palette=lavender`);
{
    // The chat button must be the top element at its own position on every page.
    const hit = await page.evaluate(() => { const b = document.getElementById('vchat-open').getBoundingClientRect(); const el = document.elementFromPoint(b.x + b.width / 2, b.y + b.height / 2); return el ? (el.closest('#vchat-open') ? 'ok' : el.outerHTML.slice(0, 160)) : 'none'; });
    log('launcher-hit-test kislap', hit);
}
await page.goto(`${BASE}/b/kislap-cleaning?preview=off`);
await page.goto(`${BASE}/b/ganda-beauty`);
await page.click('#vchat-open');
await page.fill('#vchat-input', 'I want to order 2 niacinamide toner for pickup');
await page.click('#vchat-form button[aria-label=Send]');
await page.waitForTimeout(1500);
await shot(page, '08-mobile-chat-order-draft', false);
await login(page, 'owner@lumina.test');
await page.goto(`${BASE}/app`); await shot(page, '09-mobile-dashboard', false);
await m.close();

// ---------- Dashboard (desktop)
const dctx = await browser.newContext({ viewport: { width: 1366, height: 900 }, timezoneId: 'Asia/Manila' });
page = await dctx.newPage();
page.on('pageerror', e => errors.push(String(e)));
await login(page, 'owner@lumina.test');
await page.goto(`${BASE}/app`); await shot(page, '10-dashboard-overview');
await page.goto(`${BASE}/app/settings/appearance`); await shot(page, '10b-settings-appearance');
// Eye button → preview window (sandboxed customer page), phone width, then the X closes it.
await page.click('[data-preview-layout="panel"]');
await page.waitForSelector('#preview-dialog[open]');
await page.frameLocator('#preview-frame').locator('html[data-layout="panel"]').waitFor({ state: 'attached', timeout: 15000 });
await page.waitForTimeout(500); await shot(page, '10e-appearance-preview-desktop', false);
await page.click('#preview-dialog [data-width="phone"]'); await page.waitForTimeout(400); await shot(page, '10f-appearance-preview-phone', false);
await page.click('#preview-dialog [data-preview-close]');
if (await page.locator('#preview-dialog[open]').count()) throw new Error('Preview window did not close');
await page.click('[data-preview-current]'); await page.waitForSelector('#preview-dialog[open]');
await page.keyboard.press('Escape');
if (await page.locator('#preview-dialog[open]').count()) throw new Error('Esc did not close the preview');
await page.goto(`${BASE}/app/settings/photos`); await shot(page, '10c-settings-photos');
await page.goto(`${BASE}/app/account`); await shot(page, '10d-account-profile-picture', false);
await page.goto(`${BASE}/app/conversations`);
await page.locator('main a.card').first().click(); await shot(page, '11-inbox-handoff');
// The same conversation on a laptop (1080 px, like a browser window that isn't full screen) and on a phone.
{
  const convUrl = page.url();
  for (const [w, h, name] of [[1080, 900, '11b-conversation-1080'], [1280, 900, '11c-conversation-1280'], [390, 844, '11d-conversation-phone']]) {
    await page.setViewportSize({ width: w, height: h });
    await page.goto(convUrl);
    await shot(page, name, false);
    const sidebarVisible = await page.evaluate(() => { const a = document.querySelector('aside.fixed'); return a ? a.getBoundingClientRect().right > 0 : false; });
    const chatWidth = await page.evaluate(() => Math.round(document.querySelector('main section.card').getBoundingClientRect().width));
    log('conversation-layout', w, { sidebarVisible, chatWidth });
    if (w < 1280 && sidebarVisible) throw new Error(`Sidebar should be folded into the menu at ${w}px`);
    if (chatWidth < Math.min(w - 48, 560)) throw new Error(`Chat column too narrow at ${w}px: ${chatWidth}px`);
  }
  await page.setViewportSize({ width: 1366, height: 900 });
}
const tmr = new Date(Date.now() + 86400000); if (tmr.getDay() === 0) tmr.setDate(tmr.getDate() + 1);
await page.goto(`${BASE}/app/appointments?date=${tmr.toISOString().slice(0, 10)}`); await shot(page, '12-appointments');
if (await page.locator('main a.card').count()) { await page.locator('main a.card').first().click(); await shot(page, '13-appointment-detail'); }
await page.goto(`${BASE}/app/quotations`);
if (await page.locator('main table a').count()) { await page.locator('main table a').first().click(); await shot(page, '14-quotation'); }
await page.goto(`${BASE}/app/settings/assistant`);
await page.fill('#tm', 'Can I get a discount for 3 people?'); await page.click('form:has(#tm) button'); await page.waitForLoadState('networkidle');
await shot(page, '15-assistant-test');
await page.goto(`${BASE}/app/reports`); await shot(page, '16-reports');
await page.goto(`${BASE}/app/catalog`); await shot(page, '17-catalog');
await page.locator('a[href*="/app/catalog/"][href$="/edit"]').first().click(); await shot(page, '17b-catalog-edit', false);
await page.goto(`${BASE}/app/team`); await shot(page, '18-team');
await page.click('button:has-text("Sign out")');

await login(page, 'owner@ganda.test');
await page.goto(`${BASE}/app/orders`); await shot(page, '19-orders');
if (await page.locator('main table a').count()) { await page.locator('main table a').first().click(); await shot(page, '20-order-detail'); }
await page.goto(`${BASE}/app/account`); await shot(page, '20b-account');
await page.goto(`${BASE}/app/settings/billing`); await shot(page, '20d-plan-billing');
// Two-factor setup: QR code, six code boxes, the green confirmation, and a wrong code (MFA stays off for the rest of the run).
await page.goto(`${BASE}/mfa/setup`); await page.waitForSelector('[data-otpauth] svg'); await shot(page, '20e-mfa-setup', false);
await page.locator('[data-code-input] input').first().click(); await page.keyboard.type('123456');
if (await page.locator('[data-code-input] input').nth(5).inputValue() !== '6') throw new Error('code boxes did not move to the next box while typing');
await Promise.all([page.waitForNavigation(), (async () => { await page.click('button:has-text("Verify and turn on")'); await page.waitForTimeout(450); await shot(page, '20f-mfa-checking', false); })()]);
await page.waitForSelector('[data-code-input] [aria-invalid="true"]'); await shot(page, '20g-mfa-wrong-code', false);
await page.goto(`${BASE}/app/setup`); await shot(page, '20c-setup-legal');
await page.click('button:has-text("Sign out")');

await login(page, 'manager@lumina.test');
await page.goto(`${BASE}/app/settings/profile`); await shot(page, '21-manager-forbidden-settings');
await page.context().clearCookies();

// The old admin address is now a logged decoy.
await page.context().clearCookies();
const decoy = await page.goto(`${BASE}/admin`);
if (decoy.status() !== 404) throw new Error(`/admin should be a 404 decoy, got ${decoy.status()}`);
await dctx.close();

// ---------------------------------------------------------------- Vendra Control (passkeys via Chrome's virtual authenticator)
// Passkeys need a real host name (not an IP), so Control is opened on localhost.
const CTL = process.env.CONTROL_BASE || 'http://localhost:8000/ctl-ci';
const enrolUrl = fs.readFileSync(process.env.CONTROL_ENROL_FILE || '/tmp/enrol-shots.txt', 'utf8').trim();
const cctx = await browser.newContext({ viewport: { width: 1366, height: 900 }, timezoneId: 'Asia/Manila' });
const cp = await cctx.newPage();
cp.on('pageerror', e => errors.push('control: ' + String(e)));
cp.on('console', m => { if (m.type() === 'error') errors.push('control console: ' + m.text()); });
cp.on('dialog', d => d.accept());
const cdp = await cctx.newCDPSession(cp);
await cdp.send('WebAuthn.enable');
await cdp.send('WebAuthn.addVirtualAuthenticator', { options: { protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true } });
await cp.goto(`${CTL}/login`); await shot(cp, '40-control-login', false);
await cp.goto(enrolUrl); await shot(cp, '41-control-enrol', false);
await cp.fill('[data-passkey-name]', 'CI virtual key');
await cp.click('[data-passkey-start]');
await cp.waitForURL(/\/codes$/, { timeout: 15000 }); await shot(cp, '42-control-recovery-codes', false);
await cp.click('text=I\'ve saved them');
await cp.waitForURL(new RegExp(CTL.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '/?$'));
await shot(cp, '43-control-overview');
const bar = await cp.evaluate(() => { const r = document.querySelector('nav[aria-label="Control"] > div').getBoundingClientRect(); return { gap: Math.round(window.innerHeight - r.bottom), top: Math.round(r.top), height: window.innerHeight }; });
if (bar.gap > 24 || bar.top < bar.height / 2) throw new Error('Control navigation is not at the bottom of the screen: ' + JSON.stringify(bar));
await cp.goto(`${CTL}/businesses`); await shot(cp, '44-control-businesses');
await cp.locator('main table a').first().click(); await shot(cp, '45-control-business');
// Suspend waits 15 minutes and can be cancelled (the sign-in counts as a fresh passkey tap).
await cp.fill('#reason', 'CI check: unpaid fee'); await cp.click('button:has-text("Suspend")');
await cp.waitForSelector('text=Waiting:'); await shot(cp, '46-control-suspend-waiting', false);
await cp.click('button:has-text("Cancel")'); await cp.waitForSelector('text=Cancelled.');
await cp.goto(`${CTL}/users`); await shot(cp, '47-control-users');
await cp.goto(`${CTL}/billing`); await shot(cp, '47b-control-billing');
await cp.goto(`${CTL}/support`); await shot(cp, '48-control-support', false);
await cp.goto(`${CTL}/system`); await shot(cp, '49-control-system');
await cp.goto(`${CTL}/security`); await shot(cp, '50-control-security');
await cp.click('button:has-text("Check it now")'); await cp.waitForSelector('text=log rows check out');
await cp.goto(`${CTL}/security/audit`); await shot(cp, '51-control-audit');
// Sign out, then back in with the same passkey.
await cp.click('button[aria-label="Sign out of Control"]'); await cp.waitForURL(/\/login$/);
await cp.click('[data-passkey-start]'); await cp.waitForURL(new RegExp(CTL.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '/?$'));
// Phone: three sections + More in the bottom bar.
await cp.setViewportSize({ width: 390, height: 844 });
await cp.goto(`${CTL}/`); await shot(cp, '52-control-phone-overview', false);
await cp.click('nav[aria-label="Control"] >> text=More'); await shot(cp, '53-control-phone-more', false);
await cp.setViewportSize({ width: 768, height: 1024 });
await cp.goto(`${CTL}/security`); await shot(cp, '54-control-tablet-security', false);
await cctx.close();

// Tablet (iPad portrait 768 and landscape 1024): customer pages and the dashboard.
for (const [tag, viewport] of [['portrait', { width: 768, height: 1024 }], ['landscape', { width: 1024, height: 768 }]]) {
  const tctx = await browser.newContext({ viewport, timezoneId: 'Asia/Manila', hasTouch: true });
  const tp = await tctx.newPage();
  tp.on('pageerror', e => errors.push(String(e)));
  await tp.goto(BASE); await shot(tp, `30-tablet-${tag}-landing`, false);
  await tp.goto(`${BASE}/b/lumina-studio`); await shot(tp, `31-tablet-${tag}-public-home`);
  await tp.goto(`${BASE}/b/lumina-studio/book`); await shot(tp, `32-tablet-${tag}-book`, false);
  await tp.goto(`${BASE}/b/ganda-beauty?frame=1&layout=shop`); await shot(tp, `33-tablet-${tag}-shop`, false);
  await login(tp, 'owner@lumina.test');
  await tp.goto(`${BASE}/app`); await shot(tp, `34-tablet-${tag}-overview`);
  // The menu button opens the full sidebar on tablets.
  await tp.click('label[aria-label="Open menu"]'); await tp.waitForTimeout(400); await shot(tp, `35-tablet-${tag}-menu`, false);
  if (!(await tp.locator('aside a:has-text("Settings")').isVisible())) throw new Error(`Tablet ${tag}: menu did not open`);
  await tp.goto(`${BASE}/app/conversations`);
  await tp.locator('main a.card').first().click(); await shot(tp, `36-tablet-${tag}-conversation`, false);
  await tp.goto(`${BASE}/app/settings/appearance`);
  await tp.click('[data-preview-current]'); await tp.waitForSelector('#preview-dialog[open]');
  await tp.click('#preview-dialog [data-width="tablet"]'); await tp.waitForTimeout(600); await shot(tp, `37-tablet-${tag}-appearance-preview`, false);
  await tp.keyboard.press('Escape');
  await tp.goto(`${BASE}/app/settings/photos`); await shot(tp, `38-tablet-${tag}-settings`, false);
  await tp.goto(`${BASE}/app/catalog`); await shot(tp, `39-tablet-${tag}-catalog`, false);
  await tctx.close();
}
await browser.close();

fs.writeFileSync(`${OUT}/page-errors.txt`, errors.join('\n') || 'none');
console.log('JS errors:', errors.length ? errors : 'none');
