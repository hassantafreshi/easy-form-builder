/**
 * FX-PUB (4.3.2): the fixes of the QA-2 report (visitor runtime) in a real browser on the real WordPress.
 *  qa2a  QA2-011: a reCAPTCHA box whose script never loads (Google blocked): the visitor reads that the check could
 *        not load (not "tick the box"), for v2 and v2 invisible, and nothing is sent.
 *  qa2b  QA2-007 / QA5-014: a Conditional Logic forward jump (choice on step 1 → step 3): Next pressed at once on the
 *        step the jump showed stops at its empty required field with the focus ON that field (was: on Next), the
 *        visitor fills it and sends; no warning toast stays over the thank-you.
 *  qa2c  QA2-002: an optional mobile field with no country chosen: 2127365000 is stored as +12127365000 (the field starts
 *        on the site's country); a wrong number stops Send at the field instead of being dropped from the entry.
 *  qa2d  QA2-004 / QA2-005: keyboard only: the multiselect is a button that opens a listbox (Enter, arrows, Space,
 *        Escape), the stars and Yes / No are radio groups in the Tab order chosen with the arrow keys; the entry stores
 *        M2, 4 stars and "No".
 *  qa2e  QA2-003: a default Number field takes Persian and Arabic digits (typed ۲۵ is stored as 25, ٣٤ inserted is 34).
 *  qa2f  QA-5 note: a wrong file type in an image-only field says the type is not allowed and lists the types, and
 *        Send keeps that sentence (it said "Photo: This field is required.").
 *  qa2g  QA2-006: Send while offline: the error offers "Try again" (not only Previous) and has the focus; back online
 *        the kept answers are sent by themselves, once.
 *  qa2h  QA2-016: "1 place left" (singular); a tab opened before the last place was taken drops the line when it
 *        learns the form is full (it stayed above "This form has reached its limit").
 *  qa2i  QA2-014: the confirmation code finder: Enter searches, a wrong code keeps the box (message under it, focus
 *        back in the box) so the right code can be typed without a reload; the reply dates are in words.
 *  qa2j  QA2-008: the same form twice on one page: visitors get one working copy (the thank-you lands in it, one
 *        entry); an administrator reads a note at the second shortcode.
 *  qa2k  FX-ADMIN hand-off: the forms list at 375 px with a "Payment setup incomplete" badge has no sideways scroll.
 * Every form is made with `ctl.php f03-form` and deleted at the end; site settings are put back.
 */
'use strict';

module.exports = function (S) {
  const { scenario, R, ctl, sleep, SHOT, CFG } = S;
  const byId = (id) => `[id="${id}"]`;
  const form = (name, fields, row0, steps) => ctl('f03-form', name, JSON.stringify(fields), row0 || '', String(steps || 1));
  const drop = (fid) => { try { ctl('f12-delete-form', String(fid)); } catch (e) { /* already gone */ } };
  async function open(context, fid, label, opts) {
    const ctx = await context(opts || {}, label);
    const g = await ctx.newPage();
    await g.goto(ctl('page', String(fid)).url, { waitUntil: 'load' });
    await g.waitForSelector('#body_efb_' + fid, { state: 'attached', timeout: 20000 });
    await g.waitForFunction(() => typeof sendBack_emsFormBuilder_pub !== 'undefined', null, { timeout: 20000 });
    await sleep(600);
    return g;
  }
  const toast = (g) => g.evaluate(() => Array.from(document.querySelectorAll('.alert, [role=alert]')).filter((e) => e.offsetParent && e.innerText.trim()).map((e) => e.innerText.trim()).join(' | '));

  /* ------------------------------------------------------------------ qa2a */
  scenario('qa2a', 'QA2-011: a CAPTCHA whose script cannot load says so (not "tick the box"), for v2 and v2 invisible; nothing is sent', async ({ context }) => {
    ctl('locale', '');
    const keys = ctl('f12-setting', '');
    const own = !keys.siteKey;
    if (own) ctl('f12-setting', 'siteKey=qa2-v2-site-placeholder&secretKey=qa2-v2-secret-placeholder&rciSiteKey=qa2-v2i-site-placeholder&rciSecretKey=qa2-v2i-secret-placeholder&spam_min_time=0');
    const V2 = form('QA2 captcha v2', [{ key: 'nm', type: 'text', name: 'Name' }], 'captcha=1&captcha_provider=recaptcha_v2');
    const VI = form('QA2 captcha v2i', [{ key: 'nm', type: 'text', name: 'Name' }], 'captcha=1&captcha_provider=recaptcha_v2i');
    try {
      for (const [F, kind] of [[V2, 'v2'], [VI, 'v2i']]) {
        const ctx = await context({}, 'qa2a-' + kind);
        await ctx.route(/^https:\/\/www\.(google|recaptcha)\.(com|net)\/recaptcha\//, (r) => r.abort());
        const g = await ctx.newPage();
        let posted = 0;
        g.on('request', (q) => { if (/forms\/message\/add/.test(q.url())) posted++; });
        await g.goto(ctl('page', String(F.form_id)).url, { waitUntil: 'load' });
        await g.waitForSelector('#body_efb_' + F.form_id, { timeout: 20000 });
        await g.evaluate(() => { const b = document.querySelector('.efb-captcha-box'); if (b) b.scrollIntoView(); });
        await sleep(1500);
        await g.fill(byId(F.ids.nm + '_'), 'Cap Blocked');
        await g.click(`#body_efb_${F.form_id} #btn_send_efb`);
        await sleep(2500);
        const st = await g.evaluate((fid) => {
          const fin = document.querySelector(`#body_efb_${fid} #efb-final-step`);
          const box = document.querySelector(`.efb-captcha[data-formid="${fid}"]`);
          const msg = box && box.closest('.efb-captcha-box') ? (box.closest('.efb-captcha-box').querySelector('.efb-captcha-msg') || {}).textContent || '' : '';
          return { msg, final: fin && !fin.classList.contains('d-none') ? fin.innerText.trim() : '' };
        }, F.form_id);
        const all = (await toast(g)) + ' | ' + st.msg + ' | ' + st.final;
        R.check(`qa2a: ${kind} with Google blocked: "could not load", never "tick the box" / "problem with the Captcha"; nothing sent`, /could not load/i.test(all) && !/tick the box|check the box|problem with the Captcha/i.test(all) && posted === 0, { all, posted });
        if (kind === 'v2') await g.screenshot({ path: SHOT('qa2a-captcha-blocked-en') });
        await ctx.close();
      }
    } finally {
      drop(V2.form_id); drop(VI.form_id);
      if (own) ctl('f12-setting', 'siteKey=del&secretKey=del&rciSiteKey=del&rciSecretKey=del&spam_min_time=del');
    }
  });

  /* ------------------------------------------------------------------ qa2b */
  scenario('qa2b', 'QA2-007 / QA5-014: after a forward jump, Next on the empty required field focuses that field; no toast stays over the thank-you', async ({ context }) => {
    ctl('locale', '');
    ctl('addon-flag', 'AdnSMF', '1');
    const J = ctl('jump-form', 'form', 'QA2 jump form');
    const fid = Number(J.form_id);
    try {
      const g = await open(context, fid, 'qa2b');
      await g.fill(`[data-id="${J.em}-el"]`, 'visitor@example.test');
      await g.selectOption(byId(J.plan + '_options'), { label: 'Express' });
      await g.click(`#body_efb_${fid} #next_efb`);
      await sleep(1200);
      const a = await g.evaluate((fid) => ({ step: document.getElementById('body_efb_' + fid).dataset.currentstep, focus: document.activeElement && document.activeElement.id }), fid);
      R.check('qa2b: the jump lands on step 3; Next on its empty required field puts the focus on that field (not on Next)', a.step === '3' && a.focus !== 'next_efb' && /_$/.test(a.focus || ''), a);
      await g.fill(byId(a.focus), 'Last answer');
      await g.press(byId(a.focus), 'Tab');
      const resp = g.waitForResponse((x) => /forms\/message\/add/.test(x.url()), { timeout: 30000 }).catch(() => null);
      await g.click(`#body_efb_${fid} #next_efb`);
      await sleep(800);
      const confirm = g.getByText('Confirm and submit', { exact: true });
      if (await confirm.isVisible().catch(() => false)) await confirm.click();
      const r = await resp;
      await sleep(900);
      const left = await toast(g);
      R.check('qa2b: the entry is stored and no warning toast stays over the thank-you', !!r && r.status() === 200 && !/required/i.test(left), { status: r && r.status(), left });
    } finally {
      drop(fid);
    }
  });

  /* ------------------------------------------------------------------ qa2c */
  scenario('qa2c', 'QA2-002: a mobile number typed without choosing a country is taken in the site\'s country; a wrong one stops Send', async ({ context }) => {
    ctl('locale', '');
    const F = form('QA2 mobile', [{ key: 'nm', type: 'text', name: 'Name', required: 1 }, { key: 'mo', type: 'mobile', name: 'Mobile', c_c: [] }]);
    try {
      const g = await open(context, F.form_id, 'qa2c');
      await g.waitForFunction((id) => document.querySelector(`[id="${id}_"]`) && document.querySelector(`[id="${id}_"]`).closest('.iti'), F.ids.mo, { timeout: 15000 });
      await g.fill(byId(F.ids.nm + '_'), 'Mo Bile');
      let posted = 0;
      g.on('request', (q) => { if (/forms\/message\/add/.test(q.url())) posted++; });
      await g.fill(byId(F.ids.mo + '_'), '123');
      await g.press(byId(F.ids.mo + '_'), 'Tab');
      await sleep(800);
      await g.click(`#body_efb_${F.form_id} #btn_send_efb`);
      await sleep(1500);
      const bad = await g.evaluate((id) => ({ msg: (document.getElementById(id + '_-message') || {}).textContent || '' }), F.ids.mo);
      R.check('qa2c: a wrong mobile number stops Send with its message at the field (was: sent without it)', posted === 0 && bad.msg.trim() !== '', { posted, bad });
      await g.fill(byId(F.ids.mo + '_'), '2127365000');
      await g.press(byId(F.ids.mo + '_'), 'Tab');
      await sleep(800);
      const resp = g.waitForResponse((x) => /forms\/message\/add/.test(x.url()), { timeout: 30000 }).catch(() => null);
      await g.click(`#body_efb_${F.form_id} #btn_send_efb`);
      await resp;
      await sleep(1500);
      const e = (ctl('entries', String(F.form_id)) || []).pop();
      const mob = e && (e.content || []).find((r) => r && r.id_ === F.ids.mo);
      R.check('qa2c: 2127365000 with no country chosen is stored as +12127365000 (the site\'s country, en_US)', !!mob && mob.value === '+12127365000', e && e.content);
    } finally {
      drop(F.form_id);
    }
  });

  /* ------------------------------------------------------------------ qa2d */
  scenario('qa2d', 'QA2-004 / QA2-005: multiselect, star rating and Yes / No work with the keyboard alone and are a listbox / radio groups', async ({ context }) => {
    ctl('locale', '');
    ctl('plan', '3');
    const F = form('QA2 keyboard', [{ key: 'nm', type: 'text', name: 'Name' }, { key: 'ms', type: 'multiselect', name: 'Multi', maxSelect: '3' },
      { key: 'm1', type: 'option', parent_key: 'ms', value: 'M1' }, { key: 'm2', type: 'option', parent_key: 'ms', value: 'M2' }, { key: 'm3', type: 'option', parent_key: 'ms', value: 'M3' },
      { key: 'st', type: 'rating', name: 'Stars' }, { key: 'yn', type: 'yesNo', name: 'Agree', button_1_text: 'Yes', button_2_text: 'No' }]);
    try {
      const g = await open(context, F.form_id, 'qa2d');
      const f = () => g.evaluate(() => { const a = document.activeElement; return a ? (a.id || a.tagName) + '|' + (a.getAttribute('role') || a.type || '') : ''; });
      await g.fill(byId(F.ids.nm + '_'), 'Key Board');
      await g.press(byId(F.ids.nm + '_'), 'Tab');
      const onMs = await f();
      await g.keyboard.press('Enter'); await sleep(200);
      const open1 = await g.evaluate((id) => ({ exp: document.getElementById(id + '_options').getAttribute('aria-expanded'), focus: document.activeElement && document.activeElement.dataset.name }), F.ids.ms);
      await g.keyboard.press('ArrowDown'); await g.keyboard.press(' '); await sleep(200);
      const sel = await g.evaluate((id) => ({ txt: document.getElementById(id + '_options').innerText, sel: Array.from(document.querySelectorAll('[data-list="menu-' + id + '"] tr[aria-selected="true"]')).map((r) => r.dataset.name) }), F.ids.ms);
      await g.keyboard.press('Escape'); await sleep(200);
      const back = await f();
      R.check('qa2d: Tab reaches the multiselect (a button); Enter opens the listbox on its first choice; ArrowDown + Space choose M2 (aria-selected); Escape closes on the button', onMs === F.ids.ms + '_options|button' && open1.exp === 'true' && open1.focus === 'M1' && sel.sel.join() === 'M2' && /M2/.test(sel.txt) && back === F.ids.ms + '_options|button', { onMs, open1, sel, back });
      await g.keyboard.press('Tab'); const onStar = await f();
      await g.keyboard.press('ArrowDown'); await sleep(300);
      await g.keyboard.press('Tab'); const onYn = await f();
      await g.keyboard.press('ArrowRight'); await sleep(300);
      R.check('qa2d: Tab reaches the stars and then Yes / No (radios, in the Tab order)', /-star5\|radio$/.test(onStar) && new RegExp('^' + F.ids.yn + '_1\\|radio$').test(onYn), { onStar, onYn });
      const snap = await g.locator('#body_efb_' + F.form_id).ariaSnapshot();
      R.check('qa2d: the accessibility tree has two named radio groups (Stars, Agree), a "Multi" button and its listbox', /radiogroup "Stars/.test(snap) && /radiogroup "Agree/.test(snap) && /button "Multi/.test(snap), snap.slice(0, 900));
      const resp = g.waitForResponse((x) => /forms\/message\/add/.test(x.url()), { timeout: 30000 }).catch(() => null);
      await g.focus(`#body_efb_${F.form_id} #btn_send_efb`); await g.keyboard.press('Enter');
      await resp; await sleep(1500);
      const e = (ctl('entries', String(F.form_id)) || []).pop();
      const v = (k) => { const r = e && (e.content || []).find((x) => x && x.id_ === F.ids[k]); return r ? String(r.value) : null; };
      R.check('qa2d: the entry stores M2, 4 stars and No, chosen with the keyboard alone', e && /M2/.test(v('ms') || '') && v('st') === '4' && v('yn') === 'No', e && e.content);
    } finally {
      drop(F.form_id);
    }
  });

  /* ------------------------------------------------------------------ qa2e */
  scenario('qa2e', 'QA2-003: a Number field takes Persian and Arabic digits', async ({ context }) => {
    const F = form('QA2 number', [{ key: 'nu', type: 'number', name: 'Age' }, { key: 'n2', type: 'number', name: 'Count' }]);
    try {
      ctl('locale', 'fa_IR');
      const g = await open(context, F.form_id, 'qa2e', { locale: 'fa-IR' });
      await g.click(byId(F.ids.nu + '_')); await g.keyboard.type('۲۵');
      await g.click(byId(F.ids.n2 + '_')); await g.keyboard.insertText('٣٤');
      await g.press(byId(F.ids.n2 + '_'), 'Tab');
      const v = await g.evaluate((I) => [document.getElementById(I.nu + '_').value, document.getElementById(I.n2 + '_').value], F.ids);
      const resp = g.waitForResponse((x) => /forms\/message\/add/.test(x.url()), { timeout: 30000 }).catch(() => null);
      await g.click(`#body_efb_${F.form_id} #btn_send_efb`);
      await resp; await sleep(1500);
      const e = (ctl('entries', String(F.form_id)) || []).pop();
      const val = (k) => { const r = e && (e.content || []).find((x) => x && x.id_ === F.ids[k]); return r ? String(r.value) : null; };
      R.check('qa2e: ۲۵ typed and ٣٤ inserted show as 25 and 34 and are stored so (were empty)', v.join() === '25,34' && val('nu') === '25' && val('n2') === '34', { v, nu: val('nu'), n2: val('n2') });
    } finally {
      ctl('locale', '');
      drop(F.form_id);
    }
  });

  /* ------------------------------------------------------------------ qa2f */
  scenario('qa2f', 'QA-5 note: a refused file type names the allowed types, also after Send', async ({ context }) => {
    ctl('locale', '');
    const F = form('QA2 photo', [{ key: 'ph', type: 'file', name: 'Photo', file: 'image', required: 1 }]);
    try {
      const g = await open(context, F.form_id, 'qa2f');
      await g.setInputFiles(byId(F.ids.ph + '_'), { name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('not a photo') });
      await sleep(800);
      const msg = () => g.evaluate((id) => (document.getElementById(id + '_-message') || {}).textContent || '', F.ids.ph);
      const m1 = await msg();
      await g.click(`#body_efb_${F.form_id} #btn_send_efb`);
      await sleep(1200);
      const m2 = await msg();
      const all = m2 + ' | ' + (await toast(g)) + ' | ' + await g.evaluate(() => Array.from(document.querySelectorAll('.efb-errsum')).map((e) => e.innerText).join(' '));
      R.check('qa2f: "This file type is not allowed. Allowed: .png, .jpeg …" at the field, and still after Send (never "required")', /not allowed/i.test(m1) && /\.png/.test(m1) && /not allowed/i.test(m2) && !/required/i.test(all), { m1, all });
    } finally {
      drop(F.form_id);
    }
  });

  /* ------------------------------------------------------------------ qa2g */
  scenario('qa2g', 'QA2-006: offline Send offers Try again and sends by itself back online, once', async ({ context }) => {
    ctl('locale', '');
    const F = form('QA2 offline', [{ key: 'nm', type: 'text', name: 'Name', required: 1 }]);
    try {
      const g = await open(context, F.form_id, 'qa2g');
      await g.fill(byId(F.ids.nm + '_'), 'Off Line');
      await g.press(byId(F.ids.nm + '_'), 'Tab');
      await g.context().setOffline(true);
      await g.click(`#body_efb_${F.form_id} #btn_send_efb`);
      await sleep(1500);
      const st = await g.evaluate((fid) => ({ retry: !!document.getElementById('efb_retry_' + fid), text: (document.querySelector(`#body_efb_${fid} #efb-final-step`) || {}).innerText || '', focus: document.activeElement && document.activeElement.tagName }), F.form_id);
      R.check('qa2g: offline: the error has "Try again" and the focus is on its heading (not BODY)', st.retry && /Try again/.test(st.text) && st.focus !== 'BODY', st);
      const resp = g.waitForResponse((x) => /forms\/message\/add/.test(x.url()), { timeout: 30000 }).catch(() => null);
      await g.context().setOffline(false);
      const r = await resp;
      await sleep(2000);
      const n = (ctl('entries', String(F.form_id)) || []).length;
      R.check('qa2g: back online the answers are sent by themselves; one entry', !!r && n === 1, { status: r && r.status(), n });
    } finally {
      drop(F.form_id);
    }
  });

  /* ------------------------------------------------------------------ qa2h */
  scenario('qa2h', 'QA2-016: "1 place left"; the line goes away when the form is full', async ({ context, errors }) => {
    ctl('locale', '');
    const F = form('QA2 limit', [{ key: 'nm', type: 'text', name: 'Name' }], 'lim_total=1&lim_show_left=1');
    try {
      const g = await open(context, F.form_id, 'qa2h-a');
      const left0 = await g.evaluate((fid) => (document.getElementById('efb-gate-left-' + fid) || {}).textContent || '', F.form_id);
      const g2 = await open(context, F.form_id, 'qa2h-b');
      await g2.fill(byId(F.ids.nm + '_'), 'First');
      const resp = g2.waitForResponse((x) => /forms\/message\/add/.test(x.url()), { timeout: 30000 }).catch(() => null);
      await g2.click(`#body_efb_${F.form_id} #btn_send_efb`);
      await resp; await sleep(1200);
      await g.fill(byId(F.ids.nm + '_'), 'Second');
      await g.click(`#body_efb_${F.form_id} #btn_send_efb`);
      await sleep(2500);
      const after = await g.evaluate((fid) => ({ left: !!document.getElementById('efb-gate-left-' + fid), card: (document.querySelector(`#body_efb_${fid} #efb-final-step`) || {}).innerText || '' }), F.form_id);
      // The full form's 403 on forms/session/prepare is the expected answer (the browser logs it).
      for (let i = errors.length - 1; i >= 0; i--) if (/403/.test(errors[i].text || '') && /session\/prepare|message\/add/.test(errors[i].src || errors[i].url || '')) errors.splice(i, 1);
      R.check('qa2h: "1 place left" (not "1 places left"); once full, Send in the open tab says so (no Try again) and the line is gone', /^\s*1 place left\s*$/.test(left0) && !after.left && /limit/i.test(after.card) && !/Try again/.test(after.card), { left0, after });
    } finally {
      drop(F.form_id);
    }
  });

  /* ------------------------------------------------------------------ qa2i */
  scenario('qa2i', 'QA2-014: the code finder: Enter searches, a wrong code keeps the box, reply dates in words', async ({ context }) => {
    ctl('locale', '');
    const F = form('QA2 tracker', [{ key: 'nm', type: 'text', name: 'Name' }]);
    const T = ctl('f12-page-tracker');
    try {
      const g = await open(context, F.form_id, 'qa2i-form');
      await g.fill(byId(F.ids.nm + '_'), 'Track Me');
      const resp = g.waitForResponse((x) => /forms\/message\/add/.test(x.url()), { timeout: 30000 }).catch(() => null);
      await g.click(`#body_efb_${F.form_id} #btn_send_efb`);
      const r = await resp; let j = null; try { j = r ? await r.json() : null; } catch (e) { j = null; }
      const track = j && j.data && j.data.track;
      const ctx = await context({}, 'qa2i-tracker');
      const p = await ctx.newPage();
      await p.goto(T.url, { waitUntil: 'load' });
      await p.waitForSelector('#trackingCodeEfb', { timeout: 20000 });
      await sleep(800);
      const cp = await p.evaluate(() => !!document.querySelector('.efb-tracker-captcha .efb-captcha'));
      await p.fill('#trackingCodeEfb', 'ZZZZZZZZZZ');
      await p.press('#trackingCodeEfb', 'Enter');
      await sleep(2500);
      const w = await p.evaluate(() => ({ box: !!document.getElementById('trackingCodeEfb'), focus: document.activeElement && document.activeElement.id, msg: (document.querySelector('#body_efb-track #noti_content_efb') || {}).innerText || '' }));
      R.check('qa2i: Enter searches; a wrong code keeps the box, says why under it and puts the focus back in it' + (cp ? ' (the tracker has a CAPTCHA here: its message counts)' : ''), w.box && w.focus === 'trackingCodeEfb' && w.msg.trim() !== '', w);
      if (!cp && track) {
        await p.fill('#trackingCodeEfb', String(track));
        await p.press('#trackingCodeEfb', 'Enter');
        await p.waitForSelector('#replayM_emsFormBuilder, #resp_efb', { timeout: 20000 }).catch(() => {});
        const ok = await p.evaluate(() => !!document.querySelector('#resp_efb, .efb-msg-card, [id^="replay"]'));
        R.check('qa2i: then the right code opens the entry in the same box (no reload)', ok, { track });
        R.check('qa2i: no raw "YYYY-MM-DD HH:MM:SS" date on the opened entry', !(await p.evaluate(() => /\b\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\b/.test(document.body.innerText))));
      }
      await ctx.close();
    } finally {
      drop(F.form_id);
    }
  });

  /* ------------------------------------------------------------------ qa2j */
  scenario('qa2j', 'QA2-008: the same form twice on a page: one working copy, the thank-you in it; a note for the administrator', async ({ context, adminPage }) => {
    ctl('locale', '');
    const F = form('QA2 twice', [{ key: 'nm', type: 'text', name: 'Name' }]);
    try {
      const pg = ctl('f12-page-multi', String(F.form_id), String(F.form_id));
      const ctx = await context({}, 'qa2j');
      const g = await ctx.newPage();
      await g.goto(pg.url, { waitUntil: 'load' });
      await g.waitForSelector('#body_efb_' + F.form_id, { timeout: 20000 });
      await sleep(800);
      const n = await g.evaluate((fid) => document.querySelectorAll('[id="body_efb_' + fid + '"]').length, F.form_id);
      await g.fill(byId(F.ids.nm + '_'), 'Twice');
      const resp = g.waitForResponse((x) => /forms\/message\/add/.test(x.url()), { timeout: 30000 }).catch(() => null);
      await g.click(`#body_efb_${F.form_id} #btn_send_efb`);
      await resp; await sleep(1500);
      const done = await g.evaluate((fid) => { const f = document.querySelector(`#body_efb_${fid} #efb-final-step`); return f && !f.classList.contains('d-none') ? f.innerText : ''; }, F.form_id);
      R.check('qa2j: one copy for the visitor; the thank-you is in it; one entry', n === 1 && /Thank|Done|Confirmation/i.test(done) && (ctl('entries', String(F.form_id)) || []).length === 1, { n, done: done.slice(0, 80) });
      const admin = await adminPage({}, 'qa2j-admin');
      await admin.goto(pg.url, { waitUntil: 'load' });
      const note = await admin.evaluate(() => (document.querySelector('.efb-dup-note') || {}).textContent || '');
      R.check('qa2j: the administrator reads "already on this page" at the second copy', /already on this page/.test(note), note);
    } finally {
      drop(F.form_id);
    }
  });

  /* ------------------------------------------------------------------ qa2k */
  scenario('qa2k', 'Forms list at 375 px: the payment / add-on / draft badges wrap, no sideways scroll', async ({ adminPage }) => {
    ctl('locale', '');
    ctl('pay-mock', '1');
    ctl('pay-keys', 'test');
    const P = ctl('pay-form', 'fixed', 'QA2 payment setup incomplete with a long name');
    ctl('pay-clear-keys');
    try {
      const a = await adminPage({ viewport: { width: 375, height: 800 }, isMobile: true, hasTouch: true }, 'qa2k');
      await a.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'load' });
      await a.waitForSelector('#emsFormBuilder-list', { timeout: 20000 });
      await a.evaluate(() => fun_emsFormBuilder_render_view(valueJson_ws_form.length));
      await a.waitForSelector(`[data-efb-pay-notready="${P.form_id}"]`, { timeout: 20000 });
      await sleep(500);
      const m = await a.evaluate((fid) => ({ sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth, ws: getComputedStyle(document.querySelector(`[data-efb-pay-notready="${fid}"]`)).whiteSpace }), P.form_id);
      R.check('qa2k: at 375 px the forms list with a payment badge does not scroll sideways (scrollWidth <= clientWidth) and the badge wraps (it was one unbreakable line, 405 px under the plan picker)', m.sw <= m.cw && m.ws === 'normal', m);
      await a.screenshot({ path: SHOT('qa2k-forms-list-375') });
    } finally {
      drop(P.form_id);
      ctl('pay-mock', '0');
    }
  });
};
