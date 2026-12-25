/**
 * F22 Access List (add-on AdnACL, Pro; docs/feature-gaps/F22-access-list.fa.md) on the real site. No request leaves
 * the machine: the webhook and the Google Sheets API are stand-ins (mu-plugins/efb-e2e-acl.php), e-mails are recorded
 * (efb-e2e-f11.php), text messages go to the WP SMS stand-in (efb-e2e-f02.php).
 *
 *  acl-list   built-in list, username + password: the lock card (labels, autocomplete, no field ids in the page), a
 *             wrong password and a name not on the list get the same answer, an ended row says so only after the
 *             password, the right one opens the form (HttpOnly cookie) with the welcome and the prefill (locked:
 *             the stored value is the list's even when the browser changes it), the entry holds access_id and
 *             access_name (entry rows, notification e-mail), one answer per row (the second visitor of the same row
 *             is told so), a permanent delete gives the row its turn back; 5 failures lock the name for 15 minutes.
 *  acl-otp    e-mail + code: a member gets one e-mail with the code, a non-member gets the same screen and no e-mail;
 *             a wrong code ("N attempts left"), the code in Persian digits opens the form; "use another address".
 *  acl-sms    mobile + code through the WP SMS stand-in (0912… with the default country code 98).
 *  acl-sheet  Google Sheet source (stand-in API through the Google Sheets add-on's read helper): ID + date of birth,
 *             a custom code column; the first use reads the sheet, a stale cache answers at once and is read again
 *             by WP-Cron; a row removed from the sheet is refused at the submit (checked again).
 *  acl-hook   signed webhook: a member with a server-side password, a refusal with the server's message, the
 *             signature checked by the stand-in, no secret in the request of an e-mail mode, "cannot check right
 *             now" when the server is down (not counted as a failure); the shared password mode and pw_row.
 *  acl-ui     the wizard in the builder (Access list → source, paste, identity, columns with the preview, access,
 *             Save, status panel, Test with one row, log); the F18 dialog when the add-on is off; the form stays
 *             closed without the add-on (fail closed); axe on the unlock screen and the wizard; screenshots en 1280,
 *             fa_IR 375 and ar 375.
 */
'use strict';

const path = require('path');

module.exports = function (S) {
  const { scenario, R, ctl, wp, CFG, sleep, SHOT, openNewForm, addTile } = S;
  const A = (...a) => { const out = wp('eval-file', path.join(__dirname, 'ctl-acl.php'), ...a).trim().split('\n'); return JSON.parse(out[out.length - 1]); };
  const byId = (id) => `[id="${id}"]`;
  const b64 = (s) => Buffer.from(s, 'utf8').toString('base64');
  const run = String(Date.now()).slice(-7);
  const fa = (s) => String(s).replace(/[0-9]/g, (d) => String.fromCharCode(0x06F0 + Number(d)));

  function setup() {
    ctl('f11-mu');
    A('mu');
    // The add-on is loaded when WordPress starts: after a plan change, the second call sees it.
    let on = A('on');
    if (!on.acl) on = A('on');
    if (!on.acl) throw new Error('the Access List add-on did not load: ' + JSON.stringify(on));
    ctl('set-option', 'efb_e2e_capture_mail', '1');
  }
  function form(name, extra) {
    const F = ctl('f11-form', name, 'acc_lock=acl' + (extra ? '&' + extra : ''));
    F.url = ctl('page', String(F.form_id)).url;
    A('reset', String(F.form_id));
    return F;
  }
  async function lockPage(context, url, label, opts) {
    const p = await (await context(opts || {}, label)).newPage();
    await p.goto(url, { waitUntil: 'load' });
    await p.waitForSelector('.efb-acc-card', { timeout: 20000 });
    return p;
  }
  /** Types the inputs and presses the main button: the JSON of forms/access/unlock (the page may reload after it). */
  async function unlock(p, input) {
    for (const k of Object.keys(input)) await p.fill(`.efb-acc-form [name="${k}"]`, input[k]);
    // The body is read in the route: on success the page reloads at once and the response body is gone.
    let got;
    const done = new Promise((ok) => { got = ok; });
    await p.route('**/forms/access/unlock*', async (route) => {
      const r = await route.fetch();
      let j = {};
      try { j = JSON.parse(await r.text()); } catch (e) { j = { bad: true }; }
      got(j);
      await route.fulfill({ response: r });
    });
    const step0 = await p.evaluate(() => document.querySelector('.efb-acc-form').dataset.step || '');
    const loaded = p.waitForEvent('load', { timeout: 60000 }).catch(() => null); // the reload after the answer: on a slow machine it has not begun when the answer is here
    await p.click('.efb-acc-form button[type="submit"]');
    const res = await Promise.race([done, sleep(20000).then(() => ({ timeout: true }))]);
    await p.unroute('**/forms/access/unlock*');
    if (res.ok || res.final || res.code === 'efb_access_next' || (res.step && res.step !== step0)) { await loaded; await sleep(900); } else await sleep(300); // as form-access-efb.js send()
    return res;
  }
  async function formShown(p, F) {
    await p.waitForSelector(byId(F.email + '_'), { timeout: 20000 });
    await sleep(1200);
  }
  async function send(p, F, email, name) {
    await p.fill(byId(F.email + '_'), email);
    if (name !== undefined) await p.fill(byId(F.name + '_'), name);
    const w = p.waitForResponse((x) => /forms\/message\/add/.test(x.url()), { timeout: 30000 }).catch(() => null);
    await p.click('#btn_send_efb');
    const r = await w;
    return r ? (await r.json()).data || {} : {};
  }
  const entryRows = (fid) => (ctl('entries', String(fid)) || []).map((e) => (Array.isArray(e.content) ? e.content : Object.values(e.content || {})));
  const lastMail = (to) => {
    const log = ctl('option', 'efb_e2e_mail_bodies') || [];
    const list = (Array.isArray(log) ? log : Object.values(log || {})).filter((m) => JSON.stringify(m.to).indexOf(to) !== -1);
    return list[list.length - 1] || null;
  };
  const mailCode = (m) => { const x = m && /letter-spacing:6px[^>]*>(\d{6,8})</.exec(m.message); return x ? x[1] : ''; };

  scenario('acl-list', 'F22 built-in list, username + password: same answer for unknown and wrong, ended, welcome, locked prefill, access_id, once per row, lockout', async ({ context }) => {
    setup();
    const F = form('ACL e2e list');
    const cfg = A('cfg', String(F.form_id), JSON.stringify({ source: 'list', mode: 'user_pw', pw_format: 'plain', once: 1, lock_prefill: 1, map: { key: 'user', pw: 'pass', aid: 'member', name: 'name', exp: 'ends' }, prefill: { [F.name]: 'name' } }));
    R.check('acl-list: settings saved (option, not the form)', cfg.mode === 'user_pw' && cfg.once === 1, cfg.error || cfg.mode);
    const imp = A('list', String(F.form_id), b64(`user,pass,member,name,ends\nali${run},pw-ali,M-1,Ali Rezaei,2099-12-31\nsara${run},pw-sara,M-2,Sara,2020-01-01\nreza${run},pw-reza,M-3,Reza,\n`));
    R.check('acl-list: three rows imported', imp.ok === true && imp.rows === 3, imp);
    const raw = JSON.stringify(A('rows', String(F.form_id)));
    R.check('acl-list: the cache keeps no clear password and no clear username key', raw.indexOf('pw-ali') === -1 && raw.indexOf('"k":"ali') === -1, raw.slice(0, 200));

    const g = await lockPage(context, F.url, 'acl-list');
    const card = await g.evaluate((fid) => {
      const c = document.querySelector('.efb-acc-card');
      const inputs = [...c.querySelectorAll('.efb-acc-input')].map((i) => ({ name: i.name, type: i.type, ac: i.autocomplete, label: (i.labels[0] || {}).textContent }));
      return { provider: c.dataset.provider, title: c.querySelector('h2').textContent, inputs, form: !!document.getElementById('body_efb_' + fid), html: document.documentElement.outerHTML };
    }, F.form_id);
    R.check('acl-list: the lock card (provider acl), username + password with labels and autocomplete, no form', card.provider === 'acl' && card.inputs.length === 2 && card.inputs[0].ac === 'username' && card.inputs[1].ac === 'current-password' && card.inputs[1].type === 'password' && !card.form, card.inputs);
    R.check('acl-list: neither the list nor the field ids are in the locked page', card.html.indexOf('Ali Rezaei') === -1 && card.html.indexOf(F.email) === -1 && card.html.indexOf('pw-ali') === -1, null);
    const r1 = await unlock(g, { ident: `ali${run}`, password: 'wrong' });
    const r2 = await unlock(g, { ident: `nobody${run}`, password: 'pw-ali' });
    R.check('acl-list: a wrong password and a name not on the list get the same answer', r1.code === 'efb_access_denied' && r2.code === r1.code && r2.message === r1.message, [r1, r2]);
    const err = await g.evaluate(() => { const e = document.querySelector('.efb-acc-err'); return { role: e.getAttribute('role'), text: e.textContent, visible: !e.classList.contains('d-none'), invalid: document.querySelector('.efb-acc-input').getAttribute('aria-invalid') }; });
    R.check('acl-list: the error is shown (role=alert, aria-invalid)', err.role === 'alert' && err.visible && err.invalid === 'true' && /do not match/.test(err.text), err);
    const r3 = await unlock(g, { ident: `SARA${run}`, password: 'pw-sara' });
    R.check('acl-list: an ended row: "Your access to this form has ended." (after the password, name in any case)', r3.code === 'efb_access_expired' && /has ended/.test(r3.message), r3);
    const r4 = await unlock(g, { ident: ` Ali${run} `, password: 'pw-ali' });
    R.check('acl-list: the right username and password open the form', r4.ok === true, r4);
    await formShown(g, F);
    const ck = (await g.context().cookies()).find((c) => c.name === 'efb_acc_' + F.form_id);
    R.check('acl-list: session cookie efb_acc_<fid>: HttpOnly, SameSite=Lax, 32 hex', ck && ck.httpOnly && ck.sameSite === 'Lax' && /^[a-f0-9]{32}$/.test(ck.value), ck);
    await g.waitForSelector('.efb-acc-welcome', { timeout: 10000 });
    const wl = await g.evaluate((id) => ({ w: document.querySelector('.efb-acc-welcome-t').textContent, v: document.getElementById(id + '_').value, ro: document.getElementById(id + '_').readOnly }), F.name);
    R.check('acl-list: "Welcome, Ali Rezaei" and the name field filled from the row, read-only', wl.w === 'Welcome, Ali Rezaei' && wl.v === 'Ali Rezaei' && wl.ro === true, wl);
    await g.screenshot({ path: SHOT('acl-unlocked-en') });
    // The browser changes a locked value: the server stores the list's.
    await g.evaluate((id) => { const e = document.getElementById(id + '_'); e.readOnly = false; }, F.name);
    ctl('set-option', 'efb_e2e_mail_bodies', 'del');
    const s1 = await send(g, F, `ali${run}@example.test`, 'Someone Else');
    R.check('acl-list: the submission is saved', s1.success === true, s1);
    const rows = entryRows(F.form_id);
    const last = rows[rows.length - 1] || [];
    const aid = last.find((x) => x.id_ === 'access_id') || {};
    const an = last.find((x) => x.id_ === 'access_name') || {};
    const nm = last.find((x) => x.id_ === F.name) || {};
    R.check('acl-list: the entry holds access_id M-1 and access_name, never the password', aid.value === 'M-1' && aid.name === 'Access ID' && an.value === 'Ali Rezaei' && JSON.stringify(last).indexOf('pw-ali') === -1, last);
    R.check('acl-list: a locked prefill is stored as the list says (not what the browser sent)', nm.value === 'Ali Rezaei', nm);
    await sleep(1500);
    const mail = lastMail('owner@example.test') || lastMail(`ali${run}@example.test`);
    R.check('acl-list: the notification e-mail shows the access ID', !!mail && /M-1/.test(mail.message), mail && mail.subject);
    // Once per row: another browser, the same row.
    const h = await lockPage(context, F.url, 'acl-list-2');
    const r5 = await unlock(h, { ident: `ali${run}`, password: 'pw-ali' });
    R.check('acl-list: the same row again: "You have already answered this form."', r5.code === 'efb_access_used' && /already answered/.test(r5.message), r5);
    // A permanent delete gives the turn back (F11-A2 ledger).
    const del = (ctl('entries', String(F.form_id)) || []).map((e) => ctl('f11-delete-entry', String(e.msg_id)));
    const r6 = await unlock(h, { ident: `ali${run}`, password: 'pw-ali' });
    R.check('acl-list: after the entry is deleted for good the row may answer again', r6.ok === true, { del, r6 });
    // Lockout: 5 failures for one name.
    const k = await lockPage(context, F.url, 'acl-list-lock');
    let r7;
    for (let i = 0; i < 6; i++) r7 = await unlock(k, { ident: `reza${run}`, password: 'nope' + i });
    R.check('acl-list: 5 failures lock the name: "Too many tries… N minutes" with retry_after', r7.code === 'efb_access_locked' && r7.retry_after > 0 && /minute/.test(r7.message), r7);
    const r8 = await unlock(k, { ident: `reza${run}`, password: 'pw-reza' });
    R.check('acl-list: even the right password waits while the name is locked', r8.code === 'efb_access_locked', r8);
    const logs = A('logs', String(F.form_id));
    R.check('acl-list: the attempt log has ok / bad / expired / used / locked, masked names, no password', ['ok', 'bad', 'expired', 'used', 'locked'].every((x) => logs.some((l) => l.result === x)) && JSON.stringify(logs).indexOf('pw-') === -1 && logs.every((l) => l.who.indexOf(`reza${run}`) === -1), logs.slice(0, 4));
  });

  scenario('acl-otp', 'F22 e-mail + one-time code: one e-mail to a member, none to others, same screen, wrong code, Persian digits', async ({ context }) => {
    setup();
    const F = form('ACL e2e otp');
    A('cfg', String(F.form_id), JSON.stringify({ source: 'list', mode: 'email_otp', map: { key: 'email', name: 'name' } }));
    const who = `m${run}@example.test`;
    const imp = A('list', String(F.form_id), b64(`email,name\n${who.toUpperCase()},Mina\n`));
    R.check('acl-otp: list imported (e-mail in any case)', imp.rows === 1, imp);
    ctl('set-option', 'efb_e2e_mail_bodies', 'del');
    const g = await lockPage(context, F.url, 'acl-otp');
    const t = await g.evaluate(() => { const i = document.querySelector('.efb-acc-input'); return { type: i.type, ac: i.autocomplete, im: i.inputMode, dir: i.dir }; });
    R.check('acl-otp: e-mail field (type email, autocomplete email, ltr)', t.type === 'email' && t.ac === 'email' && t.dir === 'ltr', t);
    const n1 = await unlock(g, { ident: `stranger${run}@example.test` });
    const scr1 = await g.evaluate(() => ({ step: document.querySelector('.efb-acc-form').dataset.step, text: document.querySelector('.efb-acc-text').textContent, ac: (document.querySelector('.efb-acc-input') || {}).autocomplete }));
    await sleep(1000);
    R.check('acl-otp: not on the list → the code screen all the same, and no e-mail', n1.code === 'efb_access_next' && scr1.step === 'code' && /If st\*\*\*@example\.test is on the list/.test(scr1.text) && !lastMail(`stranger${run}`), { n1, scr1 });
    const n2 = await unlock(g, { code: '123456' });
    R.check('acl-otp: any code for a non-member is "wrong" with the attempts left', n2.code === 'efb_access_denied' && /4/.test(n2.message), n2);
    // "Use another address": back to the first step.
    await Promise.all([g.waitForEvent('load', { timeout: 60000 }), g.click('.efb-acc-alt')]); await sleep(900);
    R.check('acl-otp: "Use another address or send a new code" goes back', await g.evaluate(() => document.querySelector('.efb-acc-form').dataset.step) === 'id', null);
    const m1 = await unlock(g, { ident: who });
    await sleep(1500);
    const mail = lastMail(who);
    const code = mailCode(mail);
    R.check('acl-otp: a member gets one e-mail with a 6-digit code', m1.code === 'efb_access_next' && code.length === 6, { m1, subject: mail && mail.subject });
    const c1 = await g.evaluate(() => { const i = document.querySelector('.efb-acc-input'); return { ac: i.autocomplete, im: i.inputMode, max: i.maxLength }; });
    R.check('acl-otp: code field: one-time-code, numeric', c1.ac === 'one-time-code' && c1.im === 'numeric', c1);
    const w = await unlock(g, { code: code === '000000' ? '111111' : '000000' });
    R.check('acl-otp: a wrong code: "N attempts left"', w.code === 'efb_access_denied' && /attempt/.test(w.message), w);
    const ok = await unlock(g, { code: fa(code) });
    R.check('acl-otp: the code in Persian digits opens the form', ok.ok === true, ok);
    await formShown(g, F);
    const wl = await g.evaluate(() => (document.querySelector('.efb-acc-welcome-t') || {}).textContent);
    R.check('acl-otp: welcome with the name', wl === 'Welcome, Mina', wl);
    const s = await send(g, F, who, 'Mina');
    const last = entryRows(F.form_id).pop() || [];
    R.check('acl-otp: stored with access_id = the e-mail address (lower case)', s.success === true && (last.find((x) => x.id_ === 'access_id') || {}).value === who, last.filter((x) => /^access_/.test(x.id_)));
  });

  scenario('acl-sms', 'F22 mobile + code through WP SMS (0912… with country code 98)', async ({ context }) => {
    setup();
    ctl('f02-mu');
    ctl('addon-flag', 'AdnSS', '1');
    ctl('f02-wpsms', '1', 'ok');
    ctl('f02-settings', JSON.stringify({ sms: { allowed_countries: ['ir'] } }));
    ctl('f02-sms', 'clear');
    try {
      const F = form('ACL e2e sms');
      const num = '0912' + run;
      A('cfg', String(F.form_id), JSON.stringify({ source: 'list', mode: 'sms_otp', cc: '98', map: { key: 'mobile', aid: 'id' } }));
      const imp = A('list', String(F.form_id), b64(`mobile,id\n${num},S-${run}\n`));
      R.check('acl-sms: list imported', imp.rows === 1, imp);
      const g = await lockPage(context, F.url, 'acl-sms');
      const t = await g.evaluate(() => { const i = document.querySelector('.efb-acc-input'); return { type: i.type, ac: i.autocomplete }; });
      R.check('acl-sms: tel field, autocomplete tel', t.type === 'tel' && t.ac === 'tel', t);
      const m = await unlock(g, { ident: fa(num) });
      await sleep(1000);
      const log = ctl('f02-sms');
      const sms = (Array.isArray(log) ? log : Object.values(log || {})).pop() || {};
      const code = (/(\d{4,8})/.exec(sms.msg || '') || [])[1] || '';
      R.check('acl-sms: one text message to +98912…, through WP SMS', m.code === 'efb_access_next' && String(sms.to).replace(/\D/g, '').endsWith('98912' + run) && code.length >= 4, { m, to: sms.to });
      const ok = await unlock(g, { code });
      R.check('acl-sms: the code opens the form', ok.ok === true, ok);
      await formShown(g, F);
      const s = await send(g, F, `s${run}@example.test`, 'S');
      R.check('acl-sms: stored with access_id S-…', s.success === true && ((entryRows(F.form_id).pop() || []).find((x) => x.id_ === 'access_id') || {}).value === 'S-' + run, null);
    } finally { ctl('f02-wpsms', '0'); }
  });

  scenario('acl-sheet', 'F22 Google Sheet source (stand-in API): ID + date of birth, custom code, cache and background refresh, recheck at the submit', async ({ context }) => {
    setup();
    A('sheet-rows', JSON.stringify([['National ID', 'Birth date', 'Name', 'Ticket'], ['001-234-5678', '1990-05-06', 'Nima', 'T-77'], ['009 999 9999', '1985-01-01', 'Old', 'T-88']]));
    A('sheet-reads', 'clear');
    const F = form('ACL e2e sheet');
    const c = A('cfg', String(F.form_id), JSON.stringify({ source: 'sheet', mode: 'id_second', second: 'dob', sheet: { conn: 'e2e-conn', id: 'https://docs.google.com/spreadsheets/d/e2e-sheet/edit#gid=0', tab: 'Members' }, map: { key: 'National ID', second: 'Birth date', name: 'Name' } }));
    R.check('acl-sheet: saving reads the sheet once (2 rows) through the Google Sheets add-on', c.stats && c.stats.rows === 2 && A('sheet-reads').reads >= 1, c.stats);
    const g = await lockPage(context, F.url, 'acl-sheet');
    const t = await g.evaluate(() => [...document.querySelectorAll('.efb-acc-input')].map((i) => i.type + ':' + (i.labels[0] || {}).textContent));
    R.check('acl-sheet: ID + date of birth fields', t.length === 2 && t[1].indexOf('date:') === 0, t);
    const bad = await unlock(g, { ident: '0012345678', second: '1990-05-07' });
    R.check('acl-sheet: a wrong date of birth is refused', bad.code === 'efb_access_denied', bad);
    A('sheet-reads', 'clear');
    const ok = await unlock(g, { ident: fa('001 234 5678'), second: '1990-05-06' });
    R.check('acl-sheet: ID typed in Persian digits with spaces + the right date open the form; no Google request (cache)', ok.ok === true && A('sheet-reads').reads === 0, ok);
    await formShown(g, F);
    // Stale cache: answers at once from the cache; the new read happens in WP-Cron (the site's own loopback, or the
    // 'cron' command below when the loopback has not run yet). Old is no longer on the sheet by then.
    const age = A('age', String(F.form_id), '3600');
    A('sheet-rows', JSON.stringify([['National ID', 'Birth date', 'Name', 'Ticket'], ['001-234-5678', '1990-05-06', 'Nima', 'T-77']]));
    A('sheet-reads', 'clear');
    const h = await lockPage(context, F.url, 'acl-sheet-2');
    const r2 = await unlock(h, { ident: '0099999999', second: '1985-01-01' });
    R.check('acl-sheet: a stale cache still answers at once (the row read before is used)', r2.ok === true, { age, r2 });
    const cr = A('cron');
    await sleep(500);
    const gone = A('test-row', String(F.form_id), JSON.stringify({ ident: '0099999999', second: '1985-01-01' }));
    R.check('acl-sheet: the refresh is done in the background by WP-Cron (efb_acl_refresh): the sheet was read again, 1 row now', A('sheet-reads').reads >= 1 && gone.found === false, { cr, gone });
    await formShown(h, F);
    const s = await send(h, F, `old${run}@example.test`, 'Old');
    R.check('acl-sheet: a row removed from the sheet is refused at the submit (checked again)', s.success !== true && /no longer valid|unlock/i.test(JSON.stringify(s)), s);
    const s2 = await send(g, F, `nima${run}@example.test`, 'Nima');
    R.check('acl-sheet: a row still on the sheet is saved', s2.success === true, s2);
    // Custom code column.
    const F2 = form('ACL e2e sheet code');
    A('cfg', String(F2.form_id), JSON.stringify({ source: 'sheet', mode: 'custom', label: 'Ticket code', sheet: { conn: 'e2e-conn', id: 'e2e-sheet', tab: 'Members' }, map: { key: 'Ticket', aid: 'Ticket', name: 'Name' } }));
    const k = await lockPage(context, F2.url, 'acl-sheet-code');
    const lab = await k.evaluate(() => document.querySelector('.efb-acc-label').textContent);
    const r3 = await unlock(k, { ident: ' t-77 ' });
    R.check('acl-sheet: custom column "Ticket code" (owner label), case and spaces ignored', lab === 'Ticket code' && r3.ok === true, { lab, r3 });
  });

  scenario('acl-hook', 'F22 signed webhook: server password, server message, signature, no secret for e-mail modes, server down; shared password and pw_row', async ({ context }) => {
    setup();
    const F = form('ACL e2e hook');
    A('cfg', String(F.form_id), JSON.stringify({ source: 'hook', mode: 'user_pw', hook: { url: 'https://hooks.example.test/efb-check' } }));
    const sec = A('secret', String(F.form_id));
    R.check('acl-hook: a secret is made (only its last 4 characters are shown)', /^[a-f0-9]{4}$/.test(sec.tail || ''), sec);
    A('members', JSON.stringify({ ['lea' + run]: { allow: true, id: 'H-9', name: 'Lea', expires: '2099-01-01', prefill: { [F.name]: 'Lea from server' }, _secret: 'srv-pw' }, ['ex' + run]: { allow: false, message: 'Your membership is suspended.' } }));
    A('hook-mode', 'ok');
    A('hook-log', 'clear');
    const g = await lockPage(context, F.url, 'acl-hook');
    const bad = await unlock(g, { ident: 'lea' + run, password: 'nope' });
    const msg = await unlock(g, { ident: 'ex' + run, password: 'x' });
    R.check('acl-hook: a wrong password on the server is refused; the server message is shown', bad.code === 'efb_access_denied' && msg.message === 'Your membership is suspended.', [bad, msg]);
    A('hook-mode', 'down');
    const down = await unlock(g, { ident: 'lea' + run, password: 'srv-pw' });
    R.check('acl-hook: server down → "We cannot check that right now" (efb_access_unavailable)', down.code === 'efb_access_unavailable' && /cannot check/.test(down.message), down);
    A('hook-mode', 'ok');
    const ok = await unlock(g, { ident: 'lea' + run, password: 'srv-pw' });
    R.check('acl-hook: the server says allow → the form opens', ok.ok === true, ok);
    const log = A('hook-log');
    R.check('acl-hook: every request is signed (X-EFB-Signature checked), has v, form_id, mode, identifier, secret, site, ts', log.length >= 3 && log.every((l) => l.sig === true) && ['v', 'form_id', 'mode', 'identifier', 'secret', 'site', 'ts'].every((k) => log[log.length - 1].keys.includes(k)), log);
    await formShown(g, F);
    const v = await g.evaluate((id) => document.getElementById(id + '_').value, F.name);
    R.check('acl-hook: prefill from the server answer', v === 'Lea from server', v);
    const s = await send(g, F, `lea${run}@example.test`, undefined);
    R.check('acl-hook: stored with access_id H-9', s.success === true && ((entryRows(F.form_id).pop() || []).find((x) => x.id_ === 'access_id') || {}).value === 'H-9', null);
    // E-mail mode: the server is asked before a code is sent, without a secret.
    const F2 = form('ACL e2e hook otp');
    A('cfg', String(F2.form_id), JSON.stringify({ source: 'hook', mode: 'email_otp', hook: { url: 'https://hooks.example.test/efb-check' } }));
    A('secret', String(F2.form_id));
    A('members', JSON.stringify({ [`h${run}@example.test`]: { allow: true, id: 'H-1', name: 'Hana' } }));
    A('hook-log', 'clear');
    ctl('set-option', 'efb_e2e_mail_bodies', 'del');
    const k = await lockPage(context, F2.url, 'acl-hook-otp');
    await unlock(k, { ident: `h${run}@example.test` });
    await sleep(1200);
    const hl = A('hook-log');
    const code = mailCode(lastMail(`h${run}@example.test`));
    R.check('acl-hook: e-mail mode: the server gets the address and no secret; a code is e-mailed', hl.length === 1 && hl[0].identifier === `h${run}@example.test` && !hl[0].has_secret && code.length === 6, hl);
    const ok2 = await unlock(k, { code });
    R.check('acl-hook: the code opens the form', ok2.ok === true, ok2);
    // Shared password and pw_row (built-in list).
    const F3 = form('ACL e2e shared');
    A('cfg', String(F3.form_id), JSON.stringify({ source: 'list', mode: 'pw_shared', shared_pw: 'club-2026' }));
    const p3 = await lockPage(context, F3.url, 'acl-shared');
    const one = await p3.evaluate(() => document.querySelectorAll('.efb-acc-input').length);
    const s3a = await unlock(p3, { password: 'club-2025' });
    const s3b = await unlock(p3, { password: 'club-2026' });
    R.check('acl-hook: shared password: one field, wrong refused, right opens', one === 1 && s3a.code === 'efb_access_denied' && s3b.ok === true, [s3a, s3b]);
    const F4 = form('ACL e2e pwrow');
    A('cfg', String(F4.form_id), JSON.stringify({ source: 'list', mode: 'pw_row', pw_format: 'sha256', map: { pw: 'hash', name: 'name' } }));
    const crypto = require('crypto');
    A('list', String(F4.form_id), b64(`hash,name\n${crypto.createHash('sha256').update('alpha-1').digest('hex')},Alpha\n${crypto.createHash('sha256').update('beta-2').digest('hex')},Beta\n`));
    const p4 = await lockPage(context, F4.url, 'acl-pwrow');
    const r4 = await unlock(p4, { password: 'beta-2' });
    R.check('acl-hook: one password per row (SHA-256 column): the password finds its row (Welcome, Beta)', r4.ok === true, r4);
    await formShown(p4, F4);
    await p4.waitForSelector('.efb-acc-welcome', { timeout: 10000 });
    R.check('acl-hook: pw_row welcome', await p4.evaluate(() => document.querySelector('.efb-acc-welcome-t').textContent) === 'Welcome, Beta', null);
  });

  scenario('acl-ui', 'F22 wizard in the builder, status panel, F18 without the add-on, fail closed, axe, fa_IR / ar 375 and en 1280', async ({ context, adminPage }) => {
    setup();
    const admin = await adminPage();
    await openNewForm(admin);
    await addTile(admin, 'email');
    const saved = admin.waitForResponse((x) => /admin-ajax\.php/.test(x.url()) && /add_form_Emsfb|update_form_Emsfb/.test(x.request().postData() || ''), { timeout: 20000 }).catch(() => null);
    await admin.evaluate(() => saveFormEfb(1));
    await saved; await sleep(1200);
    const fid = await admin.evaluate(() => Number(form_ID_emsFormBuilder));
    R.check('acl-ui: the new form has an id', fid > 0, fid);
    if (await admin.$('#settingModalEfb.show')) { await admin.click('#settingModalEfb-close'); await admin.waitForFunction(() => !document.querySelector('#settingModalEfb.show'), null, { timeout: 8000 }).catch(() => {}); await sleep(500); }
    await admin.click("a[onclick=\"show_setting_window_efb('formSet')\"]");
    await sleep(900);
    await admin.evaluate(() => document.getElementById('access_collapse').click());
    await sleep(600);
    const opt = await admin.evaluate(() => [...document.querySelectorAll('#accLockSel option')].map((o) => o.value + '=' + o.textContent));
    R.check('acl-ui: the lock list offers "An access list" (no "— Pro" with the add-on)', opt.some((o) => /^acl=An access list/.test(o) && !/Pro/.test(o)), opt);
    await admin.selectOption('#accLockSel', 'acl');
    await admin.waitForSelector('#efbAccPanel .efb-acl-prog', { timeout: 15000 });
    const p1 = await admin.evaluate(() => ({ cur: document.querySelector('.efb-acl-dot[aria-current="step"]').textContent, srcs: [...document.querySelectorAll('#efbAccPanel input[type=radio]')].map((r) => r.value + (r.disabled ? ':off' : '')) }));
    R.check('acl-ui: step 1 of 4 "Source": list / sheet / webhook', /Source/.test(p1.cur) && p1.srcs.join(',') === 'list,sheet,hook', p1);
    await admin.fill('#efbAccPanel .efb-acl-paste', `email,name,city,ends\nui${run}@example.test,Ui User,Tabriz,2099-01-01\nother${run}@example.test,Other,Yazd,\n`);
    await admin.click('#efbAccPanel .efb-acl-upload');
    await admin.waitForFunction(() => /rows (in use|read)/.test((document.querySelector('#efbAccPanel .efb-acl-msg') || {}).textContent || ''), null, { timeout: 15000 });
    R.check('acl-ui: "Use this list" before the columns are chosen: "2 rows read. Choose the columns in step 3"', /2 rows read\. Choose the columns in step 3/.test(await admin.textContent('#efbAccPanel .efb-acl-msg')), await admin.textContent('#efbAccPanel .efb-acl-msg'));
    await admin.click('#efbAccPanel .efb-acl-next');
    await admin.waitForFunction(() => /Identity/.test((document.querySelector('.efb-acl-dot[aria-current="step"]') || {}).textContent || ''), null, { timeout: 15000 });
    const focus = await admin.evaluate(() => document.activeElement && document.activeElement.classList.contains('efb-acl-h'));
    R.check('acl-ui: Next saves and moves the focus to the step heading', focus, null);
    await admin.check('#efbAccPanel input[value="email_otp"]');
    await sleep(400);
    await admin.click('#efbAccPanel .efb-acl-next');
    await admin.waitForSelector('#efbAccPanel .efb-acl-table', { timeout: 15000 });
    // Columns without the identifier column → the error names it.
    await admin.click('#efbAccPanel .efb-acl-next');
    await sleep(500);
    const miss = await admin.evaluate(() => ({ m: document.querySelector('.efb-acl-msg').textContent, role: document.querySelector('.efb-acl-msg').getAttribute('role'), f: document.activeElement && document.activeElement.dataset.col }));
    R.check('acl-ui: a missing column: message role=alert and focus on that select', /column/.test(miss.m) && miss.role === 'alert' && miss.f === 'key', miss);
    await admin.selectOption('#efbAccPanel .efb-acl-col[data-col="key"]', 'email');
    await admin.selectOption('#efbAccPanel .efb-acl-col[data-col="name"]', 'name');
    await admin.selectOption('#efbAccPanel .efb-acl-col[data-col="exp"]', 'ends');
    await admin.click('#efbAccPanel .efb-acl-next');
    await admin.waitForFunction(() => /Access/.test((document.querySelector('.efb-acl-dot[aria-current="step"]') || {}).textContent || ''), null, { timeout: 15000 });
    await admin.check('#efbAccPanel .efb-acl-once');
    await admin.fill('#efbAccPanel .efb-acl-welcome', 'Hello %s!');
    await admin.screenshot({ path: SHOT('acl-wizard-en') });
    // axe on the wizard (the settings panel).
    await admin.addScriptTag({ path: path.join(__dirname, '..', '..', 'node_modules', 'axe-core', 'axe.min.js') }).catch(() => null);
    const ax = await admin.evaluate(async () => { if (!window.axe) return null; const r = await axe.run(document.getElementById('efbAccPanel'), { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] }, resultTypes: ['violations'] }); return r.violations.filter((v) => ['serious', 'critical'].includes(v.impact)).map((v) => v.id + ':' + v.nodes.length); });
    R.check('acl-ui: axe: no serious or critical issue in the wizard', ax !== null && ax.length === 0, ax);
    await admin.click('#efbAccPanel .efb-acl-next');
    await admin.waitForFunction(() => /Saved/.test((document.querySelector('.efb-acl-msg') || {}).textContent || ''), null, { timeout: 15000 });
    const st = A('cfg', String(fid), '{}');
    // ('cfg' with {} would reset; read through test-row instead)
    void st;
    // Status panel: test one row.
    await admin.evaluate(() => { document.querySelector('.efb-acl-status').open = true; });
    await admin.fill('#efbAccPanel .efb-acl-t1', `UI${run}@example.test`);
    await admin.click('#efbAccPanel .efb-acl-test-go');
    await admin.waitForFunction(() => /Found|Not found/.test((document.querySelector('.efb-acl-test-out') || {}).textContent || ''), null, { timeout: 15000 });
    const out = await admin.textContent('#efbAccPanel .efb-acl-test-out');
    R.check('acl-ui: "Test with one row": found, its id and name, the end date', /Found: ui.*@example\.test · Ui User · ends 2099-01-01/.test(out), out);
    // Save the form: acc_lock = acl only (the list is not in the form).
    const s2 = admin.waitForResponse((x) => /admin-ajax\.php/.test(x.url()) && /update_form_Emsfb|add_form_Emsfb/.test(x.request().postData() || ''), { timeout: 20000 }).catch(() => null);
    await admin.evaluate(() => saveFormEfb(1));
    await s2; await sleep(800);
    const row0 = (ctl('form', String(fid)).form_structer || [])[0] || {};
    R.check('acl-ui: the form stores acc_lock=acl and nothing of the list', row0.acc_lock === 'acl' && JSON.stringify(row0).indexOf('Ui User') === -1, { acc_lock: row0.acc_lock });
    const url = ctl('page', String(fid)).url;

    // Unlock screen: axe, en 1280, fa_IR 375, ar 375.
    const g = await lockPage(context, url, 'acl-ui-en');
    await g.addScriptTag({ path: path.join(__dirname, '..', '..', 'node_modules', 'axe-core', 'axe.min.js') }).catch(() => null);
    const ax2 = await g.evaluate(async () => { if (!window.axe) return null; const r = await axe.run(document.querySelector('.efb-acc-card'), { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] }, resultTypes: ['violations'] }); return r.violations.filter((v) => ['serious', 'critical'].includes(v.impact)).map((v) => v.id + ':' + v.nodes.length); });
    R.check('acl-ui: axe: no serious or critical issue on the unlock screen', ax2 !== null && ax2.length === 0, ax2);
    await g.$eval('.efb-acc-card', (e) => e.scrollIntoView({ block: 'center' }));
    await sleep(300);
    await g.screenshot({ path: SHOT('acl-unlock-en-1280') });
    for (const loc of ['fa_IR', 'ar']) {
      ctl('locale', loc);
      try {
        const m = await lockPage(context, url, 'acl-ui-' + loc, { viewport: { width: 375, height: 760 } });
        const f = await m.evaluate(() => { const c = document.querySelector('.efb-acc-card'); const b = c.querySelector('.efb-acc-btn').getBoundingClientRect(); return { dir: getComputedStyle(c).direction, scroll: document.documentElement.scrollWidth <= window.innerWidth + 1, btn: Math.round(b.height), input: getComputedStyle(c.querySelector('.efb-acc-input')).direction }; });
        R.check(`acl-ui: ${loc} at 375 px: right to left card, the e-mail field left to right, no horizontal scroll, 44 px button`, f.dir === 'rtl' && f.input === 'ltr' && f.scroll && f.btn >= 44, f);
        await m.addScriptTag({ path: path.join(__dirname, '..', '..', 'node_modules', 'axe-core', 'axe.min.js') }).catch(() => null);
        const ax3 = await m.evaluate(async () => { if (!window.axe) return null; const r = await axe.run(document.querySelector('.efb-acc-card'), { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21aa'] }, resultTypes: ['violations'] }); return r.violations.filter((v) => ['serious', 'critical'].includes(v.impact)).map((v) => v.id); });
        R.check(`acl-ui: ${loc}: axe clean on the unlock screen`, ax3 !== null && ax3.length === 0, ax3);
        await unlock(m, { ident: `nobody${run}@example.test` });
        await m.screenshot({ path: SHOT(`acl-unlock-${loc}-375`) });
      } finally { ctl('locale', ''); }
    }

    // Without the add-on: the form stays closed; the builder shows the Pro dialog for "access list".
    A('off');
    try {
      const x = await (await context({}, 'acl-off')).newPage();
      await x.goto(url, { waitUntil: 'load' });
      await x.waitForSelector('.efb-acc-card, [data-efb-gate]', { timeout: 15000 });
      const t = await x.evaluate((id) => ({ text: document.body.innerText, form: !!document.getElementById('body_efb_' + id) }), fid);
      R.check('acl-ui: add-on off → the form stays closed ("not available right now"), never open', !t.form && /not available/i.test(t.text), t.text.slice(0, 200));
      const a2 = await adminPage({}, 'acl-off-admin');
      await openNewForm(a2);
      await a2.click("a[onclick=\"show_setting_window_efb('formSet')\"]");
      await sleep(900);
      await a2.evaluate(() => document.getElementById('access_collapse').click());
      await sleep(500);
      const lbl = await a2.evaluate(() => [...document.querySelectorAll('#accLockSel option')].find((o) => o.value === 'acl').textContent);
      await a2.selectOption('#accLockSel', 'acl');
      await sleep(1200);
      const dlg = await a2.evaluate(() => { const d = document.querySelector('.efb-upg-dialog, #efbUpgradeDialog, [data-efb-upgrade], .modal.show'); return d ? d.textContent.slice(0, 200) : ''; });
      const sel = await a2.evaluate(() => document.getElementById('accLockSel').value);
      R.check('acl-ui: without the add-on the option says "— Pro" and choosing it opens the upgrade dialog (the lock is not set)', /Pro/.test(lbl) && dlg !== '' && sel !== 'acl', { lbl, dlg, sel });
    } finally {
      A('on');
      // The set-up's Pro is emsfb_pro = 1 without an activation code (ctl-acl.php `on`): not Pro for the plugin
      // (efbFunction::is_efb_pro()), so the scenarios after this one saw a half-Pro site (P2 final: f02, f03c..h, f06,
      // f07, f08 failed after acl-ui). Put the plan back to Free Plus, as the other scenarios do.
      ctl('plan', 3);
    }
  });
};
