/**
 * QA g3 round 2 (plan downgrade) on a real WordPress. Owner decision: a verification code whose channel is not on the
 * current plan always fails closed, kindly; the owner notice says what visitors really meet. Standalone (not part of
 * run.js): it uses the suite's lib.js, ctl.php and ctl-acl.php. The site is put back as it was when it ends
 * (QA r21 T4).
 *
 *  free      Pro → Free. SMS code on an optional mobile field (not drawn on Free): one kind sentence in its place, Send
 *            stops at it, the name typed is kept, nothing is stored. E-mail code: Send pressed before "Send code" gives
 *            the same sentence (not "Please verify"), what was typed is kept, nothing stored; "Send code" gives it too;
 *            the optional e-mail left empty sends (the code is asked only when the field is filled).
 *  notice    The owner notice at 1280 px: every link can be clicked (no decoration lies on top, on every EFB admin page
 *            that shows notices), a form link opens the builder; the text per case ("cannot send" only when true).
 *  freeplus  Free Plus: the SMS line says "who fill in that field"; a guest who fills in the drawn mobile field meets
 *            the kind sentence, nothing stored.
 *  rtl       fa_IR and ar at 375 px: the sentence at the field (dir auto), no sideways scroll; the notice's plan names
 *            are the admin's own (the same as in the builder note).
 *
 * Env: EFB_E2E_URL, EFB_E2E_WPCLI, EFB_E2E_SITE_DIR (README.md); EFB_G3_SHOTS (screenshots, default EFB_E2E_OUT/g3r2).
 * Run: node tests/e2e-wp/g3-downgrade-r2-e2e.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { CFG, ctl, wp, launch, sleep, keepForRun } = require('./lib.js');
keepForRun(false); // a guest on the site (README.md)

const SHOTS = process.env.EFB_G3_SHOTS || path.join(CFG.out, 'g3r2');
fs.mkdirSync(SHOTS, { recursive: true });
const A = (...a) => { const out = wp('eval-file', path.join(__dirname, 'ctl-acl.php'), ...a).trim().split('\n'); return JSON.parse(out[out.length - 1]); };
let pass = 0, fail = 0;
const check = (label, ok, detail) => { if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 600) : '')); } };
/** A CSS selector for an element id (field ids are random and may start with a digit: never '#' + id). */
const byId = (id) => '[id="' + String(id).replace(/["\\]/g, '\\$&') + '"]';
const BLOCKED = /cannot be sent right now/;
const entries = (f) => (ctl('entries', String(f.form_id)) || []).length;
const shot = (p, name, full) => p.screenshot({ path: path.join(SHOTS, name + '.png'), fullPage: !!full }).catch(() => {});

async function login(page) {
  await page.goto(CFG.base + '/wp-login.php', { waitUntil: 'load' });
  await page.fill('#user_login', CFG.user); await page.fill('#user_pass', CFG.pass);
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
}
/** What a visitor meets at a field: the sentence of its code block, its class, the page's other alerts. */
async function fieldState(p, vid) {
  return p.evaluate((v) => {
    const e = document.getElementById(v + '_vrf-error');
    const vis = (x) => !!(x && !x.hidden && x.offsetParent !== null && x.textContent.trim() !== '');
    return { text: vis(e) ? e.textContent.trim() : '', on: !!(e && e.classList.contains('efb-vrf-blocked-on')), dir: e ? e.getAttribute('dir') : null,
      page: document.body.innerText, hs: document.documentElement.scrollWidth > window.innerWidth + 1 };
  }, vid);
}
/** Every visible link of the notices on an admin page: whether a click at its middle reaches it. */
async function noticeLinksHit(p) {
  return p.evaluate(() => {
    const out = [];
    document.querySelectorAll('#wpbody-content .notice a[href]').forEach((a) => {
      const r = a.getClientRects()[0] || a.getBoundingClientRect(); // a link that wraps: its first line box
      if (!r.width || !r.height || r.bottom < 0 || r.top > window.innerHeight) return;
      const x = r.left + Math.min(r.width / 2, 8), y = r.top + r.height / 2;
      const hit = document.elementFromPoint(x, y);
      out.push({ text: a.textContent.trim().slice(0, 30), ok: !!(hit && (hit === a || a.contains(hit))), on: hit ? (hit.className || hit.tagName) + '' : null });
    });
    return out;
  });
}
async function closePanel(p) { if (await p.evaluate(() => { const s = document.getElementById('sideBoxEfb'); return !!(s && s.classList.contains('show')); })) { await p.click('#sideBoxEfb a.BtnSideEfb.text-danger').catch(() => {}); await sleep(500); } }
/** The builder's note of a verification field (the e-mail or SMS switch), as text and its isolated names. */
async function builderNote(p, fid, type, noteId) {
  // Straight to the builder (as the notice's links do): on a site with many forms the row may be on a later page.
  await p.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb&state=edit-form&id=' + fid, { waitUntil: 'load' });
  await p.waitForFunction(() => typeof valj_efb !== 'undefined' && valj_efb.length > 1 && document.getElementById('dropZoneEFB'), null, { timeout: 30000 }); await sleep(1500);
  const d = await p.evaluate((t) => { const r = valj_efb.find((x) => x && x.type === t); return r && r.dataId; }, type);
  await closePanel(p);
  await p.click('#dropZoneEFB [data-id="' + d + '"]', { position: { x: 20, y: 10 } });
  await p.waitForFunction(() => document.getElementById('sideBoxEfb').classList.contains('show') && document.getElementById('vrfBuilderEl'), null, { timeout: 8000 }); await sleep(500);
  await p.evaluate((id) => { const e = document.getElementById(id) || document.getElementById('vrfBuilderEl'); if (e) e.scrollIntoView({ block: 'center' }); }, noteId); await sleep(300);
  return p.evaluate((id) => { const n = document.getElementById(id); return { note: n ? n.innerText : '', bdi: n ? Array.from(n.querySelectorAll('bdi')).map((b) => b.textContent) : [] }; }, noteId);
}
async function notice(p) {
  await p.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'load' }); await sleep(2500);
  return p.evaluate(() => {
    const n = document.getElementById('efbUnavailNotice');
    if (!n) return null;
    const lines = {};
    n.querySelectorAll('li[data-feature]').forEach((li) => { (lines[li.getAttribute('data-feature')] = lines[li.getAttribute('data-feature')] || []).push(li.innerText); });
    return { title: (n.querySelector('#efbUnavailTitle') || {}).innerText || '', lines, bdi: Array.from(n.querySelectorAll('bdi')).map((b) => b.textContent) };
  });
}

(async () => {
  ctl('f11-mu'); ctl('f02-mu'); A('mu'); A('on');
  ctl('addon-flags', 'AdnSS', '1'); ctl('f02-wpsms', '1', 'ok'); ctl('f02-settings', JSON.stringify({ sms: { allowed_countries: ['ir'] } }));
  ctl('set-option', 'emsfb_onboarding_pending', 'del');
  ctl('locale', 'en_US'); ctl('plan', '1'); A('on');
  const mk = (name, fields, row0) => ctl('f03-form', name, JSON.stringify(fields), row0 || '');
  const S = mk('R2 SMS code', [{ key: 'Name', type: 'text' }, { key: 'Mobile', type: 'mobile', otp_enabled: '1', otp_channel: 'sms', otp_required_when: 'filled' }]);
  const E = mk('R2 e-mail code', [{ key: 'Name', type: 'text' }, { key: 'Email', type: 'email', email_confirm_mode: 'otp' }]);
  const ER = mk('R2 e-mail required', [{ key: 'Email', type: 'email', email_confirm_mode: 'otp', required: 1 }]);
  const L = mk('R2 members only', [{ key: 'Name', type: 'text' }], 'acc_lock=acl&acc_scope=view_fill');
  A('cfg', String(L.form_id), JSON.stringify({ source: 'list', mode: 'user_pw', pw_format: 'plain', map: { key: 'user', pw: 'pass', name: 'name' } }));
  A('list', String(L.form_id), Buffer.from('user,pass,name\nali,pw-ali,Ali\n').toString('base64'));
  const url = (f) => ctl('page', String(f.form_id)).url;
  const U = { S: url(S), E: url(E) };
  console.log('forms', S.form_id, E.form_id, ER.form_id, L.form_id);

  const b = await launch();
  const errs = [];
  const page = async (w, h) => { const c = await b.newContext({ viewport: { width: w, height: h } }); const p = await c.newPage(); p.on('pageerror', (e) => errs.push(e.message)); return p; };
  const p = await page(1280, 900);
  await login(p);

  /* ---------------------------------------------------------------- free: the visitor */
  ctl('plan', '2');
  let g = await page(1280, 900);
  await g.goto(U.S, { waitUntil: 'load' }); await sleep(3000);
  let st = await fieldState(g, S.ids.Mobile);
  await shot(g, 'r2-free-en-1280-visitor-sms-load', true);
  check('free: SMS code, the mobile field the plan does not draw shows one kind sentence in its place', BLOCKED.test(st.text) && !/currently unavailable/.test(st.page), st.text);
  await g.fill(byId(S.ids.Name + '_'), 'Sara Example');
  await g.click('#btn_send_efb'); await sleep(2500);
  st = await fieldState(g, S.ids.Mobile);
  const sName = await g.evaluate((id) => (document.getElementById(id) || {}).value, S.ids.Name + '_');
  await shot(g, 'r2-free-en-1280-visitor-sms-send', true);
  check('free: SMS code, Send stops at the kind sentence (fail closed)', BLOCKED.test(st.text) && st.on, st);
  check('free: SMS code, the name typed is kept', sName === 'Sara Example', sName);
  check('free: SMS code, nothing is stored (not stored unverified)', entries(S) === 0, entries(S));

  g = await page(1280, 900);
  await g.goto(U.E, { waitUntil: 'load' }); await sleep(3000);
  await g.fill(byId(E.ids.Name + '_'), 'Sara Example');
  await g.fill(byId(E.ids.Email + '_'), 'sara@example.test');
  await g.locator(byId(E.ids.Email + '_')).blur(); await sleep(400);
  await g.click('#btn_send_efb'); await sleep(2000);
  st = await fieldState(g, E.ids.Email);
  const kept = await g.evaluate((a) => ({ n: (document.getElementById(a.n) || {}).value, e: (document.getElementById(a.e) || {}).value }), { n: E.ids.Name + '_', e: E.ids.Email + '_' });
  await shot(g, 'r2-free-en-1280-visitor-email-send-first', true);
  check('free: e-mail code, Send before "Send code" gives the kind sentence, not "Please verify"', BLOCKED.test(st.text) && st.page.indexOf('Please verify') === -1, st.text);
  check('free: e-mail code, what was typed is kept', kept.n === 'Sara Example' && kept.e === 'sara@example.test', kept);
  check('free: e-mail code, nothing is stored', entries(E) === 0, entries(E));
  await g.click(byId(E.ids.Email + '_vrf-send')).catch(() => {}); await sleep(1500);
  st = await fieldState(g, E.ids.Email);
  check('free: e-mail code, "Send code" gives the same sentence', BLOCKED.test(st.text), st.text);
  g = await page(1280, 900);
  await g.goto(U.E, { waitUntil: 'load' }); await sleep(3000);
  await g.fill(byId(E.ids.Name + '_'), 'No Mail');
  await g.click('#btn_send_efb'); await sleep(4000);
  check('free: the optional e-mail left empty sends (the code is asked only when the field is filled)', entries(E) === 1, entries(E));

  /* ---------------------------------------------------------------- notice (Free, 1280) */
  let n = await notice(p);
  await shot(p, 'r2-free-en-1280-forms-list-notice');
  check('notice: the title does not say visitors cannot send every listed form', !!n && !/^Visitors cannot send/.test(n.title) && /cannot run now/.test(n.title), n && n.title);
  const line = (f, re) => !!n && (n.lines[f] || []).some((l) => re.test(l));
  check('notice (Free): the SMS line says visitors cannot send (the field is not shown)', line('verify_sms', /Visitors cannot send these forms/) && line('verify_sms', /R2 SMS code/), n && n.lines);
  check('notice (Free): the optional e-mail code says "who fill in that field"', (n.lines.verify_email || []).some((l) => /who fill in that field/.test(l) && /R2 e-mail code/.test(l) && !/R2 e-mail required/.test(l)), n && n.lines);
  check('notice (Free): the required e-mail code says "cannot send"', (n.lines.verify_email || []).some((l) => /Visitors cannot send these forms/.test(l) && /R2 e-mail required/.test(l)), n && n.lines);
  check('notice: the access list says "stay closed"', line('access_list', /stay closed to visitors/), n && n.lines);
  for (const pg of ['admin.php?page=Emsfb', 'admin.php?page=Emsfb_create', 'admin.php?page=Emsfb&state=setting', 'admin.php?page=Emsfb_addon']) {
    await p.goto(CFG.base + '/wp-admin/' + pg, { waitUntil: 'load' }); await sleep(2500);
    const hits = await noticeLinksHit(p);
    // A page without notices has nothing to click (the check is that no notice link is covered where there are some).
    check('notice links can be clicked at 1280 px on ' + pg + ' (' + hits.length + ' links)', hits.every((h) => h.ok), hits.filter((h) => !h.ok));
  }
  await p.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'load' }); await sleep(2500);
  const link = p.locator('#efbUnavailNotice a[data-form-id="' + S.form_id + '"]');
  const box = await link.evaluate((a) => { const r = a.getClientRects()[0]; return r ? { x: r.left, y: r.top, width: r.width, height: r.height } : null; });
  if (box) await p.mouse.click(box.x + Math.min(box.width / 2, 8), box.y + box.height / 2);
  await sleep(2500);
  check('notice: a real mouse click on a form link opens it in the builder', /state=edit-form&id=\d+/.test(p.url()), p.url());

  /* ---------------------------------------------------------------- freeplus */
  ctl('plan', '3');
  n = await notice(p);
  await shot(p, 'r2-fplus-en-1280-forms-list-notice');
  check('notice (Free Plus): the optional SMS code says "who fill in that field"', !!n && (n.lines.verify_sms || []).some((l) => /who fill in that field/.test(l) && /R2 SMS code/.test(l)), n && n.lines);
  g = await page(1280, 900);
  await g.goto(U.S, { waitUntil: 'load' }); await sleep(3000);
  await g.fill(byId(S.ids.Name + '_'), 'Sara Example');
  await g.fill(byId(S.ids.Mobile + '_'), '9121234567');
  await g.locator(byId(S.ids.Mobile + '_')).blur(); await sleep(400);
  await g.click('#btn_send_efb'); await sleep(2000);
  st = await fieldState(g, S.ids.Mobile);
  await shot(g, 'r2-fplus-en-1280-visitor-sms-send', true);
  check('freeplus: a guest who fills in the drawn mobile field meets the kind sentence', BLOCKED.test(st.text) && st.page.indexOf('Please verify') === -1, st.text);
  check('freeplus: nothing is stored', entries(S) === 0, entries(S));

  /* ---------------------------------------------------------------- rtl, 375 */
  ctl('plan', '2');
  for (const loc of ['fa_IR', 'ar']) {
    ctl('locale', loc);
    g = await page(375, 812);
    await g.goto(U.S, { waitUntil: 'load' }); await sleep(3000);
    st = await fieldState(g, S.ids.Mobile);
    await shot(g, 'r2-free-' + loc + '-375-visitor-sms-load', true);
    check(loc + ' 375: the sentence stands in the mobile field\'s place, isolated (dir auto), no sideways scroll', st.text !== '' && st.dir === 'auto' && !st.hs, st);
    await g.fill(byId(S.ids.Name + '_'), loc === 'ar' ? 'سارة' : 'سارا');
    await g.click('#btn_send_efb'); await sleep(2500);
    st = await fieldState(g, S.ids.Mobile);
    await shot(g, 'r2-free-' + loc + '-375-visitor-sms-send', true);
    check(loc + ' 375: Send stops at the sentence, nothing stored', st.text !== '' && st.on && entries(S) === 0, st);
    g = await page(375, 812);
    await g.goto(U.E, { waitUntil: 'load' }); await sleep(3000);
    await g.fill(byId(E.ids.Email + '_'), 'sara@example.test'); await g.locator(byId(E.ids.Email + '_')).blur(); await sleep(400);
    await g.click('#btn_send_efb'); await sleep(2000);
    st = await fieldState(g, E.ids.Email);
    await shot(g, 'r2-free-' + loc + '-375-visitor-email-send-first', true);
    check(loc + ' 375: e-mail code, Send first gives the sentence (dir auto), not "Please verify", no sideways scroll', st.text !== '' && st.dir === 'auto' && st.page.indexOf('Please verify') === -1 && !st.hs, st);
    const q = await page(375, 812);
    await login(q);
    n = await notice(q);
    const names = await q.evaluate(() => { const d = (s) => { const t = document.createElement('textarea'); t.innerHTML = s || ''; return t.value; }; const x = (window.efb_var && window.efb_var.text) || {}; return [d(x.freePlus), d(x.pro)]; });
    const hs = await q.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
    await shot(q, 'r2-free-' + loc + '-375-forms-list-notice', true);
    check(loc + ' 375: the notice names the plans as the rest of the admin does (efb_var.text freePlus / pro), no sideways scroll', !!n && names[0] && n.bdi.indexOf(names[0]) !== -1 && n.bdi.indexOf(names[1]) !== -1 && !hs, { bdi: n && n.bdi, names, hs });
    const bn = await builderNote(q, E.form_id, 'email', 'vrfEmailNotReadyEl');
    await shot(q, 'r2-free-' + loc + '-375-builder-email');
    check(loc + ' 375: the builder note names the plan as the notice does (one name, isolated)', bn.bdi.indexOf(names[0]) !== -1, bn);
    const sn = await builderNote(q, S.form_id, 'mobile', 'vrfSmsNotReadyEl');
    await shot(q, 'r2-free-' + loc + '-375-builder-sms');
    check(loc + ' 375: the builder SMS note on Free says the field is not shown, the plan named as in the notice', bn && sn.bdi.indexOf(names[1]) !== -1 && /not shown/.test(sn.note), sn);
  }
  ctl('locale', 'en_US');

  ctl('plan', '1'); A('on');
  check('no page error', errs.length === 0, errs);
  await b.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
