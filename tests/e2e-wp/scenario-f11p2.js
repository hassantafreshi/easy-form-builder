/**
 * F11 phase 2 on the real site (docs/feature-gaps/F11-form-limits-resume.fa.md, "فاز ۲ — اجرا"; contract P24):
 *
 *  f11w   A1 weekly hours: outside the hours the card says when the form opens again (no form); all day → the form.
 *  f11rel A2 a per-person place comes back when the entry is deleted for good; the trash does not give it back.
 *  f11enc A3 a guest's saved answers are stored encrypted (efbenc…), the link still opens them; a draft saved before
 *         (plain) is encrypted at its next opening (lazy migration).
 *  f11pw  A4 password lock: the card (no form, no password in the page or in the form), wrong / right, the session
 *         cookie, the submit is stored; without the cookie the submit is refused (efb_access_required).
 *  f11age A5 age gate: "I am younger" → the final refusal; date of birth: under age refused, of age opens.
 *  f11end A6-A8 landing screen ("Start", focus in the form), endings by answer (end rules), timed redirect with a
 *         countdown (aria-live) and "Stay on this page"; axe on the landing and the countdown.
 *  f11tl  A9 time limit: the landing says "N minutes", the timer, auto-submit at the end (stored), block mode
 *         (the card, then the server's efb_time_up past the grace).
 *  f11kio A10 kiosk: nothing in localStorage, "Start a new answer" after the submit, the form starts again.
 */
'use strict';

const path = require('path');

module.exports = function (S) {
  const { scenario, R, ctl, CFG, sleep, SHOT } = S;
  const byId = (id) => `[id="${id}"]`;
  const AXE = path.join(__dirname, '..', '..', 'node_modules', 'axe-core', 'axe.min.js');
  const b64 = (o) => 'b64:' + Buffer.from(JSON.stringify(o), 'utf8').toString('base64');
  const enc = (s) => encodeURIComponent(s);
  // Free Plus: every phase-2 setting is free, the per-person limit is Free Plus. (A Pro plan without a licence falls
  // back on the first submit on this test site; save-and-continue is opened with the plugin's filter, as in f11e.)
  const pro = () => { ctl('f11-mu'); if (String(ctl('state').emsfb_pro) !== '3') ctl('plan', 3); };
  /** A form session asked by the page itself (a refusal on purpose: its console line is expected): {status, code}. */
  const prepare = async (p, fid) => {
    p.efbFailOnPurpose = /forms\/session\/prepare/;
    return p.evaluate(async (id) => { const r = await fetch('/wp-json/Emsfb/v1/forms/session/prepare', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ form_id: id }) }); let j = {}; try { j = await r.json(); } catch (e) { j = {}; } return { status: r.status, code: j.code }; }, fid);
  };
  function form(name, kv, steps) {
    const F = ctl('f11-form', name, kv || '', steps ? String(steps) : '1');
    F.url = ctl('page', String(F.form_id)).url;
    return F;
  }
  async function open(context, url, label, opts) {
    const p = await (await context(opts || {}, label)).newPage();
    await p.goto(url, { waitUntil: 'load' });
    return p;
  }
  async function shown(p, F) { await p.waitForSelector(byId(F.email + '_'), { timeout: 20000 }); await sleep(1000); }
  async function send(p, F, email, name) {
    await p.fill(byId(F.email + '_'), email);
    if (name !== undefined) await p.fill(byId(F.name + '_'), name);
    const w = p.waitForResponse((x) => /forms\/message\/add/.test(x.url()), { timeout: 30000 }).catch(() => null);
    await p.click('#btn_send_efb');
    const r = await w;
    let j = null;
    try { j = r ? await r.json() : null; } catch (e) { j = null; }
    return (j && (j.data || j)) || {};
  }
  async function shot(p, sel, name) {
    await p.$eval(sel, (e) => e.scrollIntoView({ block: 'center' })).catch(() => null);
    await sleep(300);
    await p.screenshot({ path: SHOT(name) });
  }
  async function axe(p, sel) {
    await p.addScriptTag({ path: AXE }).catch(() => null);
    // QA round 4 (the flaky f11end countdown check): after Send the pointer rests where "Stay on this page" appears.
    // Its hover transition (color, background-color, 0.15 s) was running while axe measured it (1.33:1 to 2.27:1, half
    // way), and axe's own scrolling moved the button under the pointer and started it again. The pointer is moved off
    // the page's content first; then finite animations and transitions inside the checked part end (at most 3 s); the
    // endless ones (the striped progress bar) are not waited for.
    await p.mouse.move(0, 0).catch(() => null);
    return p.evaluate(async (s) => {
      if (!window.axe) return null;
      const root = document.querySelector(s);
      const run = document.getAnimations().filter((a) => a.playState === 'running' && a.effect && a.effect.target && root && root.contains(a.effect.target) && Number.isFinite(a.effect.getComputedTiming().endTime));
      await Promise.race([Promise.all(run.map((a) => a.finished.catch(() => null))), new Promise((ok) => setTimeout(ok, 3000))]);
      const r = await axe.run(document.querySelector(s), { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] }, resultTypes: ['violations'] });
      return r.violations.filter((v) => ['serious', 'critical'].includes(v.impact)).map((v) => v.id + ':' + v.nodes.length);
    }, sel);
  }
  async function unlock(p, input, button) {
    for (const k of Object.keys(input || {})) await p.fill(`.efb-acc-form [name="${k}"]`, input[k]);
    let got;
    const done = new Promise((ok) => { got = ok; });
    await p.route('**/forms/access/unlock*', async (route) => {
      const r = await route.fetch();
      let j = {};
      try { j = JSON.parse(await r.text()); } catch (e) { j = {}; }
      got(j);
      await route.fulfill({ response: r });
    });
    const step0 = await p.evaluate(() => document.querySelector('.efb-acc-form').dataset.step || '');
    const loaded = p.waitForEvent('load', { timeout: 60000 }).catch(() => null); // the reload after the answer: on a slow machine it has not begun when the answer is here
    await p.click(button || '.efb-acc-form button[type="submit"]');
    const res = await Promise.race([done, sleep(20000).then(() => ({ timeout: true }))]);
    await p.unroute('**/forms/access/unlock*');
    if (res.ok || res.final || res.code === 'efb_access_next' || (res.step && res.step !== step0)) { await loaded; await sleep(900); } else await sleep(300); // as form-access-efb.js send()
    return res;
  }

  scenario('f11w', 'F11-A1 weekly hours: the card with the next opening outside the hours, the form inside them', async ({ context }) => {
    pro();
    const F = form('F11p2 weekly', 'sched_weekly=' + enc('0123456@00:00-00:01') + '&sched_weekly_msg=');
    const g = await open(context, F.url, 'f11w');
    await g.waitForSelector('[data-efb-gate="hours"]', { timeout: 15000 });
    const c = await g.evaluate((fid) => { const n = document.querySelector('[data-efb-gate="hours"]'); return { role: n.getAttribute('role'), text: n.textContent.trim(), next: n.dataset.efbGateNext, form: !!document.getElementById('body_efb_' + fid), icon: getComputedStyle(n.querySelector('.efb-gate-icon i'), '::before').content }; }, F.form_id);
    R.check('f11w: outside the hours: "open at set hours. It opens again on …" (role=status, next opening, no form, icon drawn)', c.role === 'status' && /This form is open at set hours\. It opens again on /.test(c.text) && Number(c.next) > Date.now() / 1000 && !c.form && c.icon && c.icon !== 'none', c);
    await shot(g, '[data-efb-gate="hours"]', 'f11p2-hours-en');
    const s = await prepare(g, F.form_id);
    R.check('f11w: the server refuses a session outside the hours (403 efb_form_outside_hours)', s.status === 403 && s.code === 'efb_form_outside_hours', s);
    ctl('f11-set', String(F.form_id), 'sched_weekly=' + enc('۰۱۲۳۴۵۶@۰۰:۰۰-۲۴:۰۰'));
    const h = await open(context, F.url, 'f11w-open');
    await shown(h, F);
    R.check('f11w: every day 00:00-24:00 (typed in Persian digits) → the form', await h.$(byId(F.email + '_')) !== null, null);
  });

  scenario('f11rel', 'F11-A2 a per-person place comes back when the entry is deleted for good, not when it is trashed', async ({ context }) => {
    pro();
    const F = form('F11p2 release', 'lim_cookie=1');
    const g = await open(context, F.url, 'f11rel');
    await shown(g, F);
    const s1 = await send(g, F, 'rel@example.test', 'Rel');
    R.check('f11rel: the first answer is stored', s1.success === true, s1);
    await sleep(600);
    await g.goto(F.url, { waitUntil: 'load' });
    await g.waitForSelector('[data-efb-gate="limited"]', { timeout: 15000 });
    const mid = (ctl('entries', String(F.form_id)) || []).map((e) => e.msg_id).pop();
    const tr = ctl('f12-op', String(F.form_id), 'trash', String(mid));
    await g.goto(F.url, { waitUntil: 'load' });
    await sleep(800);
    R.check('f11rel: in the trash, the place is still taken ("already sent")', !!(await g.$('[data-efb-gate="limited"]')), tr);
    const del = ctl('f11-delete-entry', String(mid));
    await g.goto(F.url, { waitUntil: 'load' });
    await shown(g, F);
    R.check('f11rel: deleted for good → the same visitor may answer again', !(await g.$('[data-efb-gate="limited"]')), del);
    const s2 = await send(g, F, 'rel@example.test', 'Rel again');
    R.check('f11rel: and the new answer is stored', s2.success === true, s2);
  });

  scenario('f11enc', 'F11-A3 a guest draft is stored encrypted, the link opens it, an old plain draft is encrypted at its next opening', async ({ context }) => {
    pro();
    ctl('set-option', 'efb_e2e_f11_plan', '1');
    try { await encTest(context); } finally { ctl('set-option', 'efb_e2e_f11_plan', 'del'); }
  });
  async function encTest(context) {
    const F = form('F11p2 sealed', 'draft_on=1', 2);
    const g = await open(context, F.url, 'f11enc');
    await shown(g, F);
    await g.fill(byId(F.email + '_'), 'sealed@example.test');
    await g.fill(byId(F.name + '_'), 'Sealed Person');
    await g.click('#next_efb');
    await g.waitForSelector(byId(F.city + '_'), { state: 'visible', timeout: 10000 });
    await g.fill(byId(F.city + '_'), 'Shiraz');
    const save = g.waitForResponse((x) => /forms\/draft\/save/.test(x.url()), { timeout: 20000 }).catch(() => null);
    await g.click('#efb-draft-save-' + F.form_id);
    await save;
    await g.waitForSelector('#efb-draft-dlg-' + F.form_id + '[open]', { timeout: 10000 });
    const link = await g.evaluate((fid) => document.getElementById('efb-draft-dlg-' + fid + '-url').value, F.form_id);
    const token = (/efb_resume=([a-f0-9]{64})/.exec(link) || [])[1] || '';
    const rows = ctl('f11-drafts', String(F.form_id));
    const d = rows[rows.length - 1] || {};
    R.check('f11enc: the stored content is encrypted (efbenc…), no answer readable in the database', /^efbenc[12]:/.test(d.content || '') && (d.content || '').indexOf('Shiraz') === -1 && (d.content || '').indexOf('sealed@') === -1, String(d.content || '').slice(0, 40));
    const h = await open(context, link, 'f11enc-resume');
    await h.waitForSelector('#efb-draft-banner-' + F.form_id, { timeout: 20000 });
    const city = await h.evaluate((id) => document.getElementById(id + '_').value, F.city);
    R.check('f11enc: the link opens the encrypted draft (City = Shiraz)', city === 'Shiraz', city);
    // A draft saved before phase 2 (plain): it opens, and is encrypted then.
    const plain = ctl('f11-draft-plain', String(F.form_id), token);
    const raw = (ctl('f11-drafts', String(F.form_id)).pop() || {}).content || '';
    R.check('f11enc: (setup) the draft is plain again, as before phase 2', plain.opened === true && raw.indexOf('Shiraz') !== -1, plain);
    const k = await open(context, link, 'f11enc-legacy');
    await k.waitForSelector('#efb-draft-banner-' + F.form_id, { timeout: 20000 });
    const city2 = await k.evaluate((id) => document.getElementById(id + '_').value, F.city);
    const after = (ctl('f11-drafts', String(F.form_id)).pop() || {}).content || '';
    R.check('f11enc: the plain draft opens and is encrypted at that opening (lazy migration)', city2 === 'Shiraz' && /^efbenc[12]:/.test(after), { city2, after: after.slice(0, 12) });
    const bad = await (await context({}, 'f11enc-bad')).newPage();
    bad.efbFailOnPurpose = /forms\/draft\/load/; // 404: the server finds no draft for that token
    await bad.goto(link.replace(/efb_resume=[a-f0-9]{4}/, 'efb_resume=0000'), { waitUntil: 'load' });
    await bad.waitForSelector('#efb-draft-banner-' + F.form_id, { timeout: 20000 });
    const bt = await bad.evaluate((a) => ({ b: document.getElementById('efb-draft-banner-' + a.f).textContent, city: document.getElementById(a.c + '_').value }), { f: F.form_id, c: F.city });
    R.check('f11enc: a wrong token opens nothing ("This link has expired or is not valid.")', /expired or is not valid/.test(bt.b) && bt.city === '', bt);
  }

  scenario('f11pw', 'F11-A4 password lock: card, wrong and right password, HttpOnly session, stored answer, refused submit without it', async ({ context }) => {
    pro();
    const F = form('F11p2 password', 'acc_lock=password&acc_pw=' + enc('open sesame 7') + '&acc_title=' + enc('Staff only') + '&acc_forgot=' + enc('Ask Sara at the desk.'));
    const stored = JSON.stringify((ctl('form', String(F.form_id)) || {}).form_structer || []);
    R.check('f11pw: the password never stays in the form (acc_pw gone, acc_pw_set=1)', stored.indexOf('open sesame') === -1 && /"acc_pw_set":"1"/.test(stored), null);
    const g = await open(context, F.url, 'f11pw');
    await g.waitForSelector('.efb-acc-card', { timeout: 15000 });
    const c = await g.evaluate((fid) => { const k = document.querySelector('.efb-acc-card'); const i = k.querySelector('input'); return { title: k.querySelector('h2').textContent, type: i.type, ac: i.autocomplete, label: i.labels[0].textContent, form: !!document.getElementById('body_efb_' + fid), forgot: k.querySelector('.efb-acc-forgot').textContent, icon: getComputedStyle(k.querySelector('.efb-gate-icon i'), '::before').content }; }, F.form_id);
    R.check('f11pw: the card "Staff only": one password field (current-password, labelled), "Forgot?" with the owner\'s text, no form, icon drawn', c.title === 'Staff only' && c.type === 'password' && c.ac === 'current-password' && !c.form && /Ask Sara/.test(c.forgot) && c.icon && c.icon !== 'none', c);
    const ax = await axe(g, '.efb-acc-card');
    R.check('f11pw: axe: no serious or critical issue on the unlock screen', ax !== null && ax.length === 0, ax);
    const w = await unlock(g, { password: 'open sesame' });
    R.check('f11pw: a wrong password: efb_access_denied, the message', w.code === 'efb_access_denied' && !!w.message, w);
    const ok = await unlock(g, { password: 'open sesame 7' });
    R.check('f11pw: the right password opens the form', ok.ok === true, ok);
    const ck = (await g.context().cookies()).find((c) => c.name === 'efb_acc_' + F.form_id);
    R.check('f11pw: the session cookie is HttpOnly (the page script cannot read it)', !!ck && ck.httpOnly === true && !(await g.evaluate(() => document.cookie)).includes('efb_acc_'), ck && { httpOnly: ck.httpOnly });
    await shown(g, F);
    const s = await send(g, F, 'pw@example.test', 'Pw');
    R.check('f11pw: the answer is stored', s.success === true, s);
    // Without the session cookie the server gives no form session (someone who never unlocked).
    const h = await open(context, F.url, 'f11pw-none');
    const r = await prepare(h, F.form_id);
    R.check('f11pw: no session cookie → the server refuses a form session (403 efb_access_required)', r.status === 403 && r.code === 'efb_access_required', r);
  });

  scenario('f11age', 'F11-A5 age gate: "I am younger" is final; date of birth under / of age', async ({ context }) => {
    pro();
    const F = form('F11p2 age', 'age_min=18&age_mode=confirm');
    const g = await open(context, F.url, 'f11age');
    await g.waitForSelector('.efb-acc-card', { timeout: 15000 });
    const b = await g.evaluate(() => [...document.querySelectorAll('.efb-acc-btn')].map((x) => x.value + '=' + x.textContent));
    R.check('f11age: two buttons "I am 18 or older" / "I am younger"', b.join('|') === 'yes=I am 18 or older|no=I am younger', b);
    const no = await unlock(g, {}, '.efb-acc-btn[value="no"]');
    const txt = await g.evaluate(() => ({ t: document.querySelector('.efb-acc-card').textContent, form: !!document.querySelector('.efb-acc-form') }));
    R.check('f11age: "I am younger" → "only for people aged 18 or older", final (no buttons after the reload)', no.code === 'efb_age_denied' && /only for people aged 18 or older/.test(txt.t) && !txt.form, { no, txt });
    const h = await open(context, F.url, 'f11age-yes');
    await h.waitForSelector('.efb-acc-card', { timeout: 15000 });
    const yes = await unlock(h, {}, '.efb-acc-btn[value="yes"]');
    R.check('f11age: "I am 18 or older" opens the form', yes.ok === true, yes);
    await shown(h, F);
    const F2 = form('F11p2 age dob', 'age_min=18&age_mode=dob');
    const k = await open(context, F2.url, 'f11age-dob');
    await k.waitForSelector('.efb-acc-card input[type="date"]', { timeout: 15000 });
    const y = new Date().getFullYear();
    const young = await unlock(k, { dob: `${y - 10}-01-01` });
    R.check('f11age: a date of birth 10 years ago is refused', young.code === 'efb_age_denied', young);
    const m = await open(context, F2.url, 'f11age-dob2');
    await m.waitForSelector('.efb-acc-card input[type="date"]', { timeout: 15000 });
    const adult = await unlock(m, { dob: `${y - 30}-06-15` });
    R.check('f11age: 30 years old opens the form', adult.ok === true, adult);
  });

  scenario('f11end', 'F11-A6..A8 landing screen, endings by answer, timed redirect countdown; axe on landing and countdown', async ({ context }) => {
    pro();
    const F = form('F11p2 landing', 'land_on=1&land_title=' + enc('Customer survey') + '&land_text=' + enc('Two short questions.') + '&land_btn=' + enc('Begin'));
    ctl('f11-set', String(F.form_id), 'end_rules=' + enc(b64([{ f: F.name, op: 'is', v: 'vip', t: 'Thanks, VIP', m: 'A manager will call you today.' }])));
    const g = await open(context, F.url, 'f11end');
    await g.waitForSelector('#efb-land-' + F.form_id, { timeout: 15000 });
    const l = await g.evaluate((fid) => { const c = document.getElementById('efb-land-' + fid); return { h: c.querySelector('h2').textContent, p: c.querySelector('.efb-land-text').textContent, b: c.querySelector('button').textContent, hidden: document.getElementById('body_efb_' + fid).classList.contains('d-none') }; }, F.form_id);
    R.check('f11end: landing "Customer survey" / text / "Begin", the form hidden', l.h === 'Customer survey' && l.p === 'Two short questions.' && l.b === 'Begin' && l.hidden, l);
    const ax = await axe(g, '#efb-land-' + F.form_id);
    R.check('f11end: axe: no serious or critical issue on the landing screen', ax !== null && ax.length === 0, ax);
    await shot(g, '#efb-land-' + F.form_id, 'f11p2-landing-en');
    await g.click('#efb-land-' + F.form_id + ' button');
    await sleep(1200);
    const f = await g.evaluate((id) => ({ focus: document.activeElement && document.activeElement.id, land: !!document.querySelector('.efb-land-card') }), F.email);
    R.check('f11end: "Begin" shows the form and puts the focus in its first field', f.focus === F.email + '_' && !f.land, f);
    await send(g, F, 'vip@example.test', 'VIP');
    await g.waitForSelector('#efb-final-step', { timeout: 15000 });
    await sleep(800);
    const done = await g.evaluate(() => document.getElementById('efb-final-step').textContent);
    R.check('f11end: the end rule (Name is "vip", any case) gives its own thank-you text', /A manager will call you today\./.test(done) && /Thanks, VIP/.test(done), done.slice(0, 200));
    // Timed redirect with a countdown.
    const target = CFG.base + '/?efb_e2e_after=1';
    const R2 = form('F11p2 redirect', 'thank_you=rdrct&rePage=' + enc(target) + '&rdrct_delay=6');
    const k = await open(context, R2.url, 'f11end-rd');
    await shown(k, R2);
    await send(k, R2, 'rd@example.test', 'Rd');
    await k.waitForSelector('.efb-rd-count', { timeout: 15000 });
    const c1 = await k.evaluate(() => { const p = document.querySelector('.efb-rd-count'); return { t: p.textContent, live: p.getAttribute('aria-live'), focus: document.activeElement && document.activeElement.className }; });
    R.check('f11end: "Going to the next page in 6 seconds." (aria-live polite), the focus on the link', /Going to the next page in [56] seconds\./.test(c1.t) && c1.live === 'polite' && /efb-rd-link/.test(c1.focus), c1);
    const ax2 = await axe(k, '#efb-final-step');
    R.check('f11end: axe: no serious or critical issue on the countdown', ax2 !== null && ax2.length === 0, ax2);
    await shot(k, '#efb-final-step', 'f11p2-countdown-en');
    await sleep(2200);
    const c2 = await k.evaluate(() => document.querySelector('.efb-rd-count').textContent);
    R.check('f11end: the countdown goes down', /in [1-4] seconds/.test(c2), c2);
    await k.waitForURL(/efb_e2e_after=1/, { timeout: 12000 }).catch(() => null);
    R.check('f11end: after the countdown the visitor is on the redirect page', /efb_e2e_after=1/.test(k.url()), k.url());
    const m = await open(context, R2.url, 'f11end-stay');
    await shown(m, R2);
    await send(m, R2, 'stay@example.test', 'Stay');
    await m.waitForSelector('.efb-stay', { timeout: 15000 });
    await m.click('.efb-stay');
    await sleep(7500);
    R.check('f11end: "Stay on this page" stops the countdown and the redirect', m.url() === R2.url && !(await m.$('.efb-rd-count')), m.url());
    // Right to left at 375 px: the landing (fa_IR, ar) and the countdown (fa_IR).
    for (const loc of ['fa_IR', 'ar']) {
      ctl('locale', loc);
      try {
        const q = await open(context, F.url, 'f11end-' + loc, { viewport: { width: 375, height: 760 } });
        await q.waitForSelector('#efb-land-' + F.form_id, { timeout: 15000 });
        const d = await q.evaluate((fid) => { const c = document.getElementById('efb-land-' + fid); const b = c.querySelector('button').getBoundingClientRect(); return { dir: getComputedStyle(c).direction, scroll: document.documentElement.scrollWidth <= window.innerWidth + 1, btn: Math.round(b.height) }; }, F.form_id);
        R.check(`f11end: ${loc} at 375 px: the landing right to left, no horizontal scroll, 44 px button`, d.dir === 'rtl' && d.scroll && d.btn >= 44, d);
        const a3 = await axe(q, '#efb-land-' + F.form_id);
        R.check(`f11end: ${loc}: axe clean on the landing`, a3 !== null && a3.length === 0, a3);
        await shot(q, '#efb-land-' + F.form_id, `f11p2-landing-${loc}-375`);
        if (loc === 'fa_IR') {
          const z = await open(context, R2.url, 'f11end-rd-fa', { viewport: { width: 375, height: 760 } });
          await shown(z, R2);
          await send(z, R2, 'rdfa@example.test', 'Rd');
          await z.waitForSelector('.efb-rd-count', { timeout: 15000 });
          const zt = await z.evaluate(() => document.querySelector('.efb-rd-count').textContent);
          R.check('f11end: fa_IR: the countdown number in Persian digits', /[۰-۹]/.test(zt), zt);
          await shot(z, '#efb-final-step', 'f11p2-countdown-fa_IR-375');
          await z.click('.efb-stay');
        }
      } finally { ctl('locale', ''); }
    }
  });

  scenario('f11tl', 'F11-A9 time limit: landing note, timer, auto-submit at the end, block mode and the server deadline', async ({ context }) => {
    pro();
    const F = form('F11p2 timed', 'land_on=1&time_limit=1&time_mode=submit');
    const g = await open(context, F.url, 'f11tl');
    await g.waitForSelector('#efb-land-' + F.form_id, { timeout: 15000 });
    const note = await g.evaluate(() => document.querySelector('.efb-land-time').textContent);
    R.check('f11tl: the landing says "You have 1 minutes to fill this form."', /You have 1 minutes to fill this form\./.test(note), note);
    // The timer started 52 seconds ago (signed cookie, as after a reload): about 8 seconds left.
    const ck = ctl('f11-tl', String(F.form_id), '52');
    await g.context().addCookies([{ name: ck.name, value: ck.value, url: CFG.base }]);
    await g.click('#efb-land-' + F.form_id + ' button');
    await g.waitForSelector('#efb-timer-' + F.form_id, { timeout: 10000 });
    await g.fill(byId(F.email + '_'), 'timed@example.test');
    await g.fill(byId(F.name + '_'), 'Timed');
    const t = await g.evaluate((fid) => { const b = document.getElementById('efb-timer-' + fid); return { v: b.querySelector('.efb-timer-v').textContent, role: b.querySelector('.efb-timer-v').getAttribute('role'), low: b.classList.contains('efb-timer-low') }; }, F.form_id);
    R.check('f11tl: the timer shows about 0:08 (role=timer) and the last-minute colour', /^0:0\d$/.test(t.v) && t.role === 'timer' && t.low, t);
    await shot(g, '#efb-timer-' + F.form_id, 'f11p2-timer-en');
    const sub = g.waitForResponse((x) => /forms\/message\/add/.test(x.url()), { timeout: 25000 }).catch(() => null);
    const r = await sub;
    const j = r ? await r.json().catch(() => ({})) : {};
    R.check('f11tl: at 0:00 the answers are sent by themselves and stored', !!(j.data && j.data.success), j.data);
    // Block mode: the card at the end; past the 2-minute grace the server refuses (efb_time_up).
    const B = form('F11p2 timed block', 'time_limit=1&time_mode=block');
    const h = await (await context({}, 'f11tl-block')).newPage();
    const c2 = ctl('f11-tl', String(B.form_id), '57');
    await h.context().addCookies([{ name: c2.name, value: c2.value, url: CFG.base }]);
    await h.goto(B.url, { waitUntil: 'load' });
    await h.waitForSelector('#efb-timeup-' + B.form_id, { timeout: 15000 });
    const bc = await h.evaluate((fid) => ({ t: document.getElementById('efb-timeup-' + fid).textContent, role: document.getElementById('efb-timeup-' + fid).getAttribute('role'), inert: document.getElementById('body_efb_' + fid).hasAttribute('inert') }), B.form_id);
    R.check('f11tl: block mode: "The time to fill this form is over." (role=alert), the form inert', /time to fill this form is over/.test(bc.t) && bc.role === 'alert' && bc.inert, bc);
    const k = await (await context({}, 'f11tl-late')).newPage();
    const c3 = ctl('f11-tl', String(B.form_id), '200');
    await k.context().addCookies([{ name: c3.name, value: c3.value, url: CFG.base }]);
    await k.goto(B.url, { waitUntil: 'load' });
    await shown(k, B).catch(() => null);
    await k.evaluate((fid) => { const b = document.getElementById('body_efb_' + fid); if (b) { b.removeAttribute('inert'); b.classList.remove('efb-acc-inert', 'd-none'); } const c = document.getElementById('efb-timeup-' + fid); if (c) c.remove(); }, B.form_id);
    const late = await send(k, B, 'late@example.test', 'Late');
    R.check('f11tl: a submit past the limit and the grace is refused by the server (efb_time_up)', late.success !== true && /time to fill this form is over|efb_time_up/i.test(JSON.stringify(late)), late);
  });

  scenario('f11kio', 'F11-A10 kiosk: nothing kept in the browser, "Start a new answer", the form starts again', async ({ context }) => {
    pro();
    const F = form('F11p2 kiosk', 'kiosk_on=1&kiosk_reset=3');
    const g = await open(context, F.url, 'f11kio');
    await shown(g, F);
    await g.fill(byId(F.email + '_'), 'kiosk@example.test');
    await g.fill(byId(F.name + '_'), 'Kiosk One');
    await sleep(800);
    const ls = await g.evaluate(() => { try { return JSON.stringify(localStorage); } catch (e) { return ''; } });
    R.check('f11kio: nothing of the answers in localStorage while typing', ls.indexOf('Kiosk One') === -1 && ls.indexOf('kiosk@') === -1, ls.slice(0, 120));
    const s = await send(g, F, 'kiosk@example.test', 'Kiosk One');
    R.check('f11kio: the answer is stored', s.success === true, s);
    await g.waitForSelector('.efb-kiosk-next button', { timeout: 10000 });
    const n = await g.evaluate(() => ({ b: document.querySelector('.efb-kiosk-next button').textContent, p: document.querySelector('.efb-kiosk-next p').textContent }));
    R.check('f11kio: "Start a new answer" and "The form starts again in 3 seconds."', n.b === 'Start a new answer' && /starts again in [23] seconds/.test(n.p), n);
    await g.waitForLoadState('load');
    await sleep(4500);
    await g.waitForSelector(byId(F.email + '_'), { timeout: 15000 });
    const v = await g.evaluate((id) => ({ v: document.getElementById(id + '_').value, done: !!document.querySelector('.efb-kiosk-next') }), F.name);
    R.check('f11kio: after 3 seconds an empty form for the next person', v.v === '' && !v.done, v);
  });
};
