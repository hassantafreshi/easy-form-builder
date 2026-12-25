/**
 * QA g3 (plan downgrade) on a real WordPress: a published form that uses a feature the site cannot run now never stops
 * leads without the owner knowing why. Standalone (not part of run.js): it uses the suite's lib.js, ctl.php and
 * ctl-acl.php. The site is put back as it was when it ends (QA r21 T4).
 *
 *  pro       Pro, SMS ready, the Access List add-on on: no plan note in the builder, no notice, no admin hint (unchanged).
 *  freeplus  Pro → Free Plus: the SMS switch says "SMS codes need the Pro plan" (not WP SMS) with a plans link; the
 *            access list panel explains why it is off (plan); Settings › Verification names the plan; the forms list
 *            notice "Visitors cannot send N of your published forms" lists the forms with links; the public page shows
 *            an administrator the admin-only hint, a guest nothing extra.
 *  free      Free Plus → Free: the e-mail code says "E-mail codes need the Free Plus plan" (not "this site does not send
 *            e-mails"); a guest who asks for a code reads the kind reason at the field and, at Send, the same reason
 *            (not "Please verify …"), with what they typed kept; the notice is dismissed and stays away for the same
 *            set of forms.
 *  addon     Pro with the Access List add-on off: the panel says the add-on is off (link to Add-ons).
 *
 * Env: EFB_E2E_URL, EFB_E2E_WPCLI, EFB_E2E_SITE_DIR (README.md); EFB_G3_SHOTS (screenshots, default EFB_E2E_OUT/g3).
 * Run: node tests/e2e-wp/g3-downgrade-e2e.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { CFG, ctl, wp, launch, sleep, keepForRun } = require('./lib.js');
keepForRun(false); // a guest on the site (README.md)

const SHOTS = process.env.EFB_G3_SHOTS || path.join(CFG.out, 'g3');
fs.mkdirSync(SHOTS, { recursive: true });
const A = (...a) => { const out = wp('eval-file', path.join(__dirname, 'ctl-acl.php'), ...a).trim().split('\n'); return JSON.parse(out[out.length - 1]); };
/** A CSS selector for an element id: field ids are random and may start with a digit ('#0gorw2kyi_' is not a valid selector). */
const byId = (id) => '[id="' + String(id).replace(/["\\]/g, '\\$&') + '"]';
let pass = 0, fail = 0;
const check = (label, ok, detail) => { if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 500) : '')); } };

async function login(page) {
  await page.goto(CFG.base + '/wp-login.php', { waitUntil: 'load' });
  await page.fill('#user_login', CFG.user); await page.fill('#user_pass', CFG.pass);
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
}
async function closePanel(p) { if (await p.evaluate(() => { const s = document.getElementById('sideBoxEfb'); return !!(s && s.classList.contains('show')); })) { await p.click('#sideBoxEfb a.BtnSideEfb.text-danger').catch(() => {}); await sleep(500); } }
async function openForm(p, fid) {
  await p.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'load' }); await sleep(2500);
  await p.locator('.efb-act-edit[data-id="' + fid + '"]').first().click();
  await p.waitForFunction(() => typeof valj_efb !== 'undefined' && valj_efb.length > 1 && document.getElementById('dropZoneEFB'), null, { timeout: 30000 }); await sleep(1500);
}
async function fieldPanel(p, fid, type, noteId) {
  await openForm(p, fid);
  const d = await p.evaluate((t) => { const r = valj_efb.find((x) => x && x.type === t); return r && r.dataId; }, type);
  await closePanel(p);
  await p.click(`#dropZoneEFB [data-id="${d}"]`, { position: { x: 20, y: 10 } });
  await p.waitForFunction(() => document.getElementById('sideBoxEfb').classList.contains('show') && document.getElementById('vrfBuilderEl'), null, { timeout: 8000 }); await sleep(500);
  await p.evaluate((id) => { const e = document.getElementById(id) || document.getElementById('vrfBuilderEl'); if (e) e.scrollIntoView({ block: 'center' }); }, noteId); await sleep(300);
  return p.evaluate((id) => { const n = document.getElementById(id); return { note: n ? n.innerText : '', reason: n ? n.getAttribute('data-reason') : null, plans: !!(n && n.querySelector('.efb-vrf-plan')), all: document.getElementById('vrfBuilderEl').innerText }; }, noteId);
}
async function aclPanel(p, fid) {
  await openForm(p, fid);
  await p.click("a[onclick=\"show_setting_window_efb('formSet')\"]"); await sleep(1200);
  const exp = await p.evaluate(() => { const a = document.getElementById('access_collapse'); return a && a.getAttribute('aria-expanded'); });
  if (exp !== 'true') { await p.evaluate(() => document.getElementById('access_collapse').scrollIntoView({ block: 'start' })); await p.click('#access_collapse'); await sleep(900); }
  await p.evaluate(() => { const e = document.getElementById('efbAccAclOff') || document.getElementById('efbAccPanel') || document.getElementById('accLockSel'); if (e) e.scrollIntoView({ block: 'center' }); }); await sleep(400);
  return p.evaluate(() => { const n = document.getElementById('efbAccAclOff'); const pnl = document.getElementById('efbAccPanel'); return { note: n ? n.innerText : '', reason: n ? n.getAttribute('data-reason') : null, wizard: !!(pnl && pnl.querySelector('.efb-acl-prog')), panelEmpty: !!(pnl && !pnl.childElementCount) }; });
}
async function notice(p) {
  await p.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'load' }); await sleep(2500);
  return p.evaluate(() => {
    const n = document.getElementById('efbUnavailNotice');
    return n ? { text: n.innerText, forms: Array.from(n.querySelectorAll('a[data-form-id]')).map((a) => Number(a.getAttribute('data-form-id'))), hrefs: Array.from(n.querySelectorAll('a[data-form-id]')).map((a) => a.href), plans: !!n.querySelector('.efb-unavail-upgrade') } : null;
  });
}
async function hint(p, url) {
  await p.goto(url, { waitUntil: 'load' }); await sleep(2500);
  return p.evaluate(() => { const h = document.querySelector('.efb-unavail-admin'); return h ? h.innerText : ''; });
}

(async () => {
  /* Set-up: the site as an owner on Pro had it (SMS through the WP SMS stand-in, the access list with a built-in list). */
  ctl('f11-mu'); ctl('f02-mu'); A('mu'); A('on');
  ctl('addon-flags', 'AdnSS', '1'); ctl('f02-wpsms', '1', 'ok'); ctl('f02-settings', JSON.stringify({ sms: { allowed_countries: ['ir'] } }));
  ctl('set-option', 'emsfb_onboarding_pending', 'del');
  ctl('locale', 'en_US');
  const mk = (name, fields, row0) => ctl('f03-form', name, JSON.stringify(fields), row0 || '');
  const E = mk('G3 e-mail code', [{ key: 'Name', type: 'text' }, { key: 'Email', type: 'email', email_confirm_mode: 'otp', required: 1 }]);
  const S = mk('G3 SMS code', [{ key: 'Name', type: 'text' }, { key: 'Mobile', type: 'mobile', otp_enabled: '1', otp_channel: 'sms', otp_required_when: 'filled' }]);
  const L = mk('G3 members only', [{ key: 'Name', type: 'text' }], 'acc_lock=acl&acc_scope=view_fill');
  A('cfg', String(L.form_id), JSON.stringify({ source: 'list', mode: 'user_pw', pw_format: 'plain', map: { key: 'user', pw: 'pass', name: 'name' } }));
  A('list', String(L.form_id), Buffer.from('user,pass,name\nali,pw-ali,Ali\n').toString('base64'));
  const url = (f) => ctl('page', String(f.form_id)).url;
  const U = { E: url(E), S: url(S), L: url(L) };
  console.log('forms', E.form_id, S.form_id, L.form_id);

  const b = await launch();
  const ctx = await b.newContext({ viewport: { width: 1280, height: 900 } });
  const p = await ctx.newPage();
  const errs = []; p.on('pageerror', (e) => errs.push(e.message));
  await login(p);
  const guestCtx = await b.newContext({ viewport: { width: 1280, height: 900 } });
  const g = await guestCtx.newPage();

  /* pro */
  ctl('plan', '1'); A('on');
  let r = await fieldPanel(p, S.form_id, 'mobile', 'vrfSmsNotReadyEl');
  check('pro: the SMS switch has no warning', r.note === '', r);
  r = await fieldPanel(p, E.form_id, 'email', 'vrfEmailNotReadyEl');
  check('pro: the e-mail code has no warning', r.note === '', r);
  r = await aclPanel(p, L.form_id);
  check('pro: the access list wizard shows (unchanged)', r.wizard && !r.note, r);
  let n = await notice(p);
  check('pro: no "cannot send" notice', !n || ![E.form_id, S.form_id, L.form_id].some((id) => n.forms.includes(id)), n);
  check('pro: no admin hint on the public page', (await hint(p, U.S)) === '');

  /* freeplus */
  ctl('plan', '3');
  r = await fieldPanel(p, S.form_id, 'mobile', 'vrfSmsNotReadyEl');
  await p.screenshot({ path: path.join(SHOTS, 'g3-fplus-en-1280-builder-sms.png') });
  check('freeplus: the SMS note names the Pro plan', /Pro plan/.test(r.note) && r.reason === 'plan', r);
  check('freeplus: the SMS note does not send the owner to WP SMS', r.note !== '' && r.note.indexOf('WP SMS') === -1, r);
  check('freeplus: the SMS note links to the plans', r.plans, r);
  r = await aclPanel(p, L.form_id);
  await p.screenshot({ path: path.join(SHOTS, 'g3-fplus-en-1280-builder-acl.png') });
  check('freeplus: the access list panel says it needs Pro (not an empty panel)', r.reason === 'plan' && /Pro plan/.test(r.note), r);
  await p.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb&state=setting&tab=verify', { waitUntil: 'load' });
  await p.waitForSelector('#vrfs-ChannelStates', { timeout: 15000 }); await sleep(500);
  const set = await p.evaluate(() => ({ plan: (document.getElementById('vrfs-Plan-sms') || {}).innerText || '', addonOff: !!document.getElementById('vrfs-AddonOff') }));
  await p.evaluate(() => document.getElementById('efb-verify-settings').scrollIntoView({ block: 'start' }));
  await p.screenshot({ path: path.join(SHOTS, 'g3-fplus-en-1280-settings.png') });
  check('freeplus: Settings › Verification says SMS codes need the Pro plan', /Pro plan/.test(set.plan), set);
  check('freeplus: Settings › Verification does not say "the SMS add-on is off"', !set.addonOff, set);
  n = await notice(p);
  await p.screenshot({ path: path.join(SHOTS, 'g3-fplus-en-1280-forms-list.png') });
  check('freeplus: the forms list notice lists the SMS and access list forms', !!n && n.forms.includes(S.form_id) && n.forms.includes(L.form_id) && !n.forms.includes(E.form_id), n);
  check('freeplus: the notice links each form to the builder and to the plans', !!n && n.hrefs.every((h) => /state=edit-form&id=\d+/.test(h)) && n.plans, n);
  const h1 = await hint(p, U.S);
  await p.screenshot({ path: path.join(SHOTS, 'g3-fplus-en-1280-public-admin.png') });
  check('freeplus: an administrator sees the admin-only hint above the form', /Admins only/.test(h1) && /SMS verification codes/.test(h1), h1);
  check('freeplus: a guest sees no admin hint', (await hint(g, U.S)) === '');
  check('freeplus: a guest still meets the closed access list (fail closed, kind text)', await g.evaluate(() => /not available right now/.test((document.querySelector('.efb-acc-card') || {}).innerText || '')) || (await (async () => { await g.goto(U.L); await sleep(2000); return g.evaluate(() => /not available right now/.test((document.querySelector('.efb-acc-card') || {}).innerText || '')); })()));

  /* free */
  ctl('plan', '2');
  r = await fieldPanel(p, E.form_id, 'email', 'vrfEmailNotReadyEl');
  await p.screenshot({ path: path.join(SHOTS, 'g3-free-en-1280-builder-email.png') });
  check('free: the e-mail note names the Free Plus plan', /Free Plus plan/.test(r.note) && r.reason === 'plan' && r.plans, r);
  check('free: the e-mail note is not "this site does not send e-mails"', r.note !== '' && r.note.indexOf('does not send') === -1, r);
  n = await notice(p);
  check('free: the notice now lists the e-mail code form too', !!n && [E.form_id, S.form_id, L.form_id].every((id) => n.forms.includes(id)), n);
  /* a guest */
  await g.goto(U.E, { waitUntil: 'load' }); await sleep(3000);
  const ids = E.ids;
  await g.fill(byId(ids.Name + '_'), 'Sara Example');
  await g.fill(byId(ids.Email + '_'), 'sara@example.test');
  await g.locator(byId(ids.Email + '_')).blur(); await sleep(500);
  await g.click('.efb-vrf-send'); await sleep(2500);
  const atField = await g.evaluate((v) => { const e = document.getElementById(v + '_vrf-error'); return e && !e.hidden ? e.innerText.trim() : ''; }, ids.Email);
  check('free: a guest who asks for a code reads the kind reason at the field', /cannot be sent right now/.test(atField), atField); // round 2: vrfFormBlocked (owner decision)
  await g.click('#btn_send_efb'); await sleep(2000);
  const afterSend = await g.evaluate((a) => ({ err: (document.getElementById(a.e + '_vrf-error') || {}).innerText || '', name: (document.getElementById(a.n + '_') || {}).value, email: (document.getElementById(a.e + '_') || {}).value, page: document.body.innerText }), { e: ids.Email, n: ids.Name });
  await g.screenshot({ path: path.join(SHOTS, 'g3-free-en-1280-visitor-email.png'), fullPage: true });
  check('free: at Send the guest reads the same reason, not "Please verify …"', /cannot be sent right now/.test(afterSend.err) && afterSend.page.indexOf('Please verify') === -1, afterSend.err);
  check('free: what the guest typed is kept', afterSend.name === 'Sara Example' && afterSend.email === 'sara@example.test', afterSend);
  check('free: nothing was stored (fail closed)', (ctl('entries', String(E.form_id)) || []).length === 0);
  /* dismiss */
  await p.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'load' }); await sleep(2500);
  await p.click('#efbUnavailNotice .notice-dismiss'); await sleep(1500);
  n = await notice(p);
  check('free: the dismissed notice stays away for the same forms', n === null, n);
  const E2 = mk('G3 e-mail code 2', [{ key: 'Email', type: 'email', email_confirm_mode: 'otp' }]);
  n = await notice(p);
  check('free: it comes back when another form uses the feature', !!n && n.forms.includes(E2.form_id), n);

  /* fa_IR 375 */
  ctl('locale', 'fa_IR');
  const fa = await b.newContext({ viewport: { width: 375, height: 812 } });
  const q = await fa.newPage(); q.on('pageerror', (e) => errs.push(e.message));
  await login(q);
  n = await notice(q);
  const hs = await q.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
  await q.screenshot({ path: path.join(SHOTS, 'g3-free-fa-375-forms-list.png') });
  check('fa_IR 375: the notice shows, no sideways scroll', !!n && !hs, { n, hs });
  r = await fieldPanel(q, E.form_id, 'email', 'vrfEmailNotReadyEl');
  await q.screenshot({ path: path.join(SHOTS, 'g3-free-fa-375-builder-email.png') });
  check('fa_IR 375: the e-mail note shows the plan reason', r.reason === 'plan' && r.plans, r);
  r = await aclPanel(q, L.form_id);
  await q.screenshot({ path: path.join(SHOTS, 'g3-free-fa-375-builder-acl.png') });
  check('fa_IR 375: the access list note shows', r.reason === 'plan', r);
  await q.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb&state=setting&tab=verify', { waitUntil: 'load' });
  await q.waitForSelector('#vrfs-ChannelStates', { timeout: 15000 }); await sleep(500);
  await q.evaluate(() => document.getElementById('vrfs-ChannelStates').scrollIntoView({ block: 'center' }));
  await q.screenshot({ path: path.join(SHOTS, 'g3-free-fa-375-settings.png') });
  check('fa_IR 375: Settings names the plan for both channels', await q.evaluate(() => !!document.getElementById('vrfs-Plan-email') && !!document.getElementById('vrfs-Plan-sms')));
  const fh = await hint(q, U.E);
  await q.screenshot({ path: path.join(SHOTS, 'g3-free-fa-375-public-admin.png'), fullPage: true });
  check('fa_IR 375: the admin hint shows on the public page', fh !== '', fh);
  const gfa = await (await b.newContext({ viewport: { width: 375, height: 812 } })).newPage();
  await gfa.goto(U.E, { waitUntil: 'load' }); await sleep(3000);
  await gfa.fill(byId(ids.Email + '_'), 'sara@example.test'); await gfa.locator(byId(ids.Email + '_')).blur(); await sleep(400);
  await gfa.click('.efb-vrf-send'); await sleep(2500);
  await gfa.click('#btn_send_efb'); await sleep(1500);
  const faErr = await gfa.evaluate((v) => (document.getElementById(v + '_vrf-error') || {}).innerText || '', ids.Email);
  await gfa.screenshot({ path: path.join(SHOTS, 'g3-free-fa-375-visitor-email.png'), fullPage: true });
  // The phrase system's vrfUnavailable (its Persian is up to the language pack; none is added here).
  check('fa_IR 375: the guest reads the kind reason at the field, not "Please verify"', faErr !== '' && faErr.indexOf('Please verify') === -1 && faErr.indexOf('لطفا') === -1, faErr);
  ctl('locale', 'en_US');

  /* addon */
  ctl('plan', '1'); A('on'); A('off');
  r = await aclPanel(p, L.form_id);
  await p.screenshot({ path: path.join(SHOTS, 'g3-addon-off-en-1280-builder-acl.png') });
  check('addon off: the access list panel says the add-on is off', r.reason === 'addon' && /add-on is off/.test(r.note), r);
  n = await notice(p);
  check('addon off: the notice lists the access list form with the add-on cause', !!n && n.forms.includes(L.form_id) && /add-on is off/.test(n.text), n);

  A('on');
  check('no page error', errs.length === 0, errs);
  await b.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
