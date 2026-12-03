/**
 * Phase 2, batch P2-FIELDS, on the real site, in Chromium.
 *
 *  p2f-f03  F03 tail: J1 typo hint (live region, real button, one click fixes it, never blocks), J2 help while in
 *           focus (still the field's description), J3 name attribute (autofill), J4 "do not accept an empty form"
 *           (the page's own message, nothing sent), J5 datalist, unique_case in the builder; axe 0 serious /
 *           critical; fa_IR and ar at 375 px, en at 1280 px; two forms on one page.
 *  p2f-f05  F05 tail: choice groups in a select (<optgroup>), multiselect, radio and checkbox (labelled groups);
 *           ranking results on the entries screen (table, CSV button); shared stock pools in the builder (add a
 *           pool, a choice linked to it, the page shows what the pool has left); axe; fa_IR / ar 375, en 1280.
 *
 * Wired in tests/e2e-wp/run.js.
 */
'use strict';
const path = require('path');

module.exports = function (S) {
  const { scenario, R, ctl, CFG, sleep, SHOT, openNewForm, addTile, closePanel, openField } = S;
  const AXE = path.join(__dirname, '..', '..', 'node_modules', 'axe-core', 'axe.min.js');
  const byId = (id) => `[id="${id}"]`;
  const form = (name, fields, row0) => ctl('f03-form', name, JSON.stringify(fields), row0 || '');
  const pageOf = (fid) => ctl('page', String(fid)).url;
  async function axe(p, sel) {
    await p.addScriptTag({ path: AXE }).catch(() => null);
    return p.evaluate(async (s) => {
      if (!window.axe) return ['axe-missing'];
      // 'a|b|c': only those parts of the page (the controls this batch added), each that is there
      const ctx = s.indexOf('|') === -1 ? (document.querySelector(s) || document) : { include: s.split('|').filter((x) => document.querySelector(x)).map((x) => [x]) };
      const r = await axe.run(ctx, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] }, resultTypes: ['violations'] });
      return r.violations.filter((v) => ['serious', 'critical'].includes(v.impact)).map((v) => v.id + ':' + v.nodes.length + ':' + v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join('|'));
    }, sel);
  }
  S.p2fAxe = axe;

  function f03Form() {
    return form('P2 F03 tail', [
      { key: 'mail', type: 'email', name: 'Email', email_suggest: '1', name_attr: 'email', message: 'We send the receipt here.', message_place: 'focus' },
      { key: 'city', type: 'text', name: 'City', datalist: 'Tehran\nShiraz\nTabriz\nIsfahan', value: '', placeholder: '' },
      { key: 'who', type: 'text', name: 'Your name', value: 'Guest' },
    ], 'deny_empty=1&deny_empty_msg=' + encodeURIComponent('Please tell us something first.'));
  }

  async function guest(context, url, F, label, opts) {
    const p = await (await context(opts || {}, label)).newPage();
    await p.goto(url, { waitUntil: 'load' });
    await p.waitForSelector(byId(F.ids.mail + '_'), { timeout: 20000 });
    await sleep(900);
    return p;
  }

  scenario('p2f-f03', 'P2 F03 tail: e-mail typo hint, help in focus, name attribute, empty form refused, datalist, unique comparison (fa_IR / ar 375, en 1280, axe)', async ({ context, adminPage }) => {
    if (!['1', '3'].includes(String(ctl('state').emsfb_pro))) ctl('plan', 3);
    const F = f03Form();
    const url = pageOf(F.form_id);
    const g = await guest(context, url, F, 'p2f-f03-en');
    const mail = byId(F.ids.mail + '_');
    // J3 + J5 markup
    const mk = await g.evaluate((ids) => {
      const m = document.getElementById(ids.mail + '_');
      const c = document.getElementById(ids.city + '_');
      const dl = c && document.getElementById(c.getAttribute('list'));
      return { name: m.getAttribute('name'), list: dl ? Array.from(dl.options).map((o) => o.value) : null, desc: m.getAttribute('aria-describedby') };
    }, F.ids);
    R.check('p2f-f03 J3: the e-mail input carries name="email"', mk.name === 'email', mk);
    R.check('p2f-f03 J5: the city input lists its 4 suggestions', JSON.stringify(mk.list) === '["Tehran","Shiraz","Tabriz","Isfahan"]', mk);
    // J2: hidden until focus, still the description of the input
    const before = await g.evaluate((id) => getComputedStyle(document.getElementById(id + '-desw')).visibility, F.ids.mail);
    await g.focus(mail);
    const during = await g.evaluate((id) => getComputedStyle(document.getElementById(id + '-desw')).visibility, F.ids.mail);
    R.check('p2f-f03 J2: help hidden, shown while the field has focus, -des in aria-describedby', before === 'hidden' && during === 'visible' && /-des/.test(mk.desc || ''), { before, during, desc: mk.desc });
    // J1: typo, live region, real button
    await g.fill(mail, 'sara@gmial.com');
    await g.keyboard.press('Tab');
    await sleep(300);
    const hint = await g.evaluate((id) => { const b = document.getElementById(id + '_-suggest'); const btn = b && b.querySelector('button'); return { live: b && b.getAttribute('aria-live'), text: b && b.textContent, btn: btn ? { tag: btn.tagName, type: btn.type, label: btn.getAttribute('aria-label'), h: btn.getBoundingClientRect().height } : null }; }, F.ids.mail);
    R.check('p2f-f03 J1: "Did you mean sara@gmail.com?" in a polite live region with a real button', hint.live === 'polite' && /sara@gmail\.com/.test(hint.text || '') && hint.btn && hint.btn.tag === 'BUTTON' && hint.btn.type === 'button', hint);
    await g.screenshot({ path: SHOT('p2f-f03-hint-en-1280') });
    R.check('p2f-f03 axe (en 1280, hint shown): 0 serious / critical', (await axe(g, '.body_efb, [id^="body_efb"]')).length === 0, await axe(g, '.body_efb, [id^="body_efb"]'));
    await g.click(`${byId(F.ids.mail + '_-suggest')} button`);
    await sleep(300);
    const fixed = await g.evaluate((id) => ({ v: document.getElementById(id + '_').value, hint: document.getElementById(id + '_-suggest').textContent, focus: document.activeElement && document.activeElement.id }), F.ids.mail);
    R.check('p2f-f03 J1: one click puts sara@gmail.com in, the hint goes, focus back on the field', fixed.v === 'sara@gmail.com' && fixed.hint === '' && fixed.focus === F.ids.mail + '_', fixed);
    // keyboard path
    // keyboard path: the hint comes after a pause in typing, so Tab then lands on its button
    await g.fill(mail, 'sara@yaho.com'); await sleep(1300); await g.keyboard.press('Tab'); await sleep(200);
    const focusedBtn = await g.evaluate(() => document.activeElement && document.activeElement.classList.contains('efb-suggest-use'));
    await g.keyboard.press('Enter'); await sleep(200);
    const kv = await g.$eval(mail, (e) => e.value);
    R.check('p2f-f03 J1: Tab reaches the button, Enter applies it', focusedBtn && kv === 'sara@yahoo.com', { focusedBtn, kv });
    // J4: nothing but the default → the page's message; nothing sent
    const p2 = await guest(context, url, F, 'p2f-f03-empty');
    let sent = 0;
    p2.on('request', (rq) => { if (/forms\/message\/add|forms%2Fmessage%2Fadd/.test(rq.url())) sent++; });
    await p2.fill(byId(F.ids.mail + '_'), '');
    await p2.click('#btn_send_efb');
    await sleep(1500);
    const msg = await p2.evaluate(() => document.body.innerText);
    R.check('p2f-f03 J4: an empty form (only the default "Guest") is refused in the page with the owner\'s message, nothing sent', /Please tell us something first\./.test(msg) && sent === 0, { sent, tail: msg.slice(-300) });

    // fa_IR and ar at 375 px
    for (const loc of ['fa_IR', 'ar']) {
      ctl('locale', loc);
      try {
        const m = await guest(context, url, F, 'p2f-f03-' + loc, { viewport: { width: 375, height: 812 } });
        await m.fill(byId(F.ids.mail + '_'), 'ali@hotmial.com');
        await m.keyboard.press('Tab');
        await sleep(400);
        const lay = await m.evaluate((id) => {
          const b = document.getElementById(id + '_-suggest');
          const btn = b.querySelector('button');
          const r = btn ? btn.getBoundingClientRect() : null;
          return { dir: getComputedStyle(b).direction, text: b.textContent, scroll: document.documentElement.scrollWidth <= innerWidth + 1, fits: r ? r.left >= 0 && r.right <= innerWidth : false, bdi: !!b.querySelector('bdi[dir="ltr"]') };
        }, F.ids.mail);
        R.check(`p2f-f03 ${loc} 375 px: the hint in RTL, the address as LTR <bdi>, no sideways scroll`, lay.dir === 'rtl' && /ali@hotmail\.com/.test(lay.text) && lay.bdi && lay.scroll && lay.fits, lay);
        await m.$eval(byId(F.ids.mail + '_'), (e) => e.scrollIntoView({ block: 'center' }));
        await m.screenshot({ path: SHOT(`p2f-f03-hint-${loc}-375`) });
        const ax = await axe(m, '.body_efb, [id^="body_efb"]');
        R.check(`p2f-f03 axe (${loc} 375): 0 serious / critical`, ax.length === 0, ax);
      } finally { ctl('locale', ''); }
    }

    // two forms on one page: each hint stays with its own field
    const F2 = f03Form();
    const c16 = (...a) => { const out = S.wp('eval-file', path.join(__dirname, 'ctl-f16.php'), ...a.map(String)).trim().split('\n'); return JSON.parse(out[out.length - 1]); };
    const two = c16('page', 'P2 two forms', F.form_id, F2.form_id);
    if (two && two.url) {
      const p3 = await (await context({}, 'p2f-f03-two')).newPage();
      await p3.goto(two.url, { waitUntil: 'load' });
      await p3.waitForSelector(byId(F2.ids.mail + '_'), { timeout: 20000 });
      await sleep(900);
      await p3.fill(byId(F2.ids.mail + '_'), 'a@gmail.con'); await p3.keyboard.press('Tab'); await sleep(300);
      const t2 = await p3.evaluate((ids) => [document.getElementById(ids[0] + '_-suggest').textContent, document.getElementById(ids[1] + '_-suggest').textContent], [F.ids.mail, F2.ids.mail]);
      R.check('p2f-f03 two forms on one page: only the second form\'s field gets its hint', t2[0] === '' && /a@gmail\.com/.test(t2[1]), t2);
    } else R.check('p2f-f03 two forms on one page: page made', false, two);

    // builder: the new controls
    const admin = await adminPage();
    await openNewForm(admin);
    const em = await addTile(admin, 'email');
    R.check('p2f-f03 builder: a new e-mail field has the typo hint on', em.email_suggest === '1', em.email_suggest);
    await openField(admin, em);
    await admin.click('#uniqueEl');
    await sleep(200);
    const ui = await admin.evaluate(() => ({ caseShown: !document.querySelector('.efb-fr-unique-case').classList.contains('d-none'), suggest: !!document.getElementById('emailSuggestEl'), name: !!document.getElementById('nameAttrEl'), dl: !!document.getElementById('datalistEl') }));
    R.check('p2f-f03 builder: "Compare values" appears with "only once", typo switch, name box, suggestions box', ui.caseShown && ui.suggest && ui.name && ui.dl, ui);
    await admin.selectOption('#uniqueCaseEl', 'fold');
    await admin.dispatchEvent('#uniqueCaseEl', 'change');
    await admin.evaluate(() => { const c = document.getElementById('collapseAdvanced'); if (c) c.classList.add('show'); });
    await admin.fill('#nameAttrEl', 'submit'); await admin.dispatchEvent('#nameAttrEl', 'change');
    const bad = await admin.evaluate(() => ({ m: document.getElementById('nameAttrMsgEl').textContent, inv: document.getElementById('nameAttrEl').getAttribute('aria-invalid') }));
    await admin.fill('#nameAttrEl', 'crm_email'); await admin.dispatchEvent('#nameAttrEl', 'change');
    await admin.fill('#datalistEl', 'a@x.com\nb@y.com\na@x.com'); await admin.dispatchEvent('#datalistEl', 'change');
    await sleep(300);
    const row = await admin.evaluate((id) => JSON.parse(JSON.stringify(valj_efb.find((r) => r.id_ === id))), em.id_);
    R.check('p2f-f03 builder: a reserved name is refused with a message; the good one, the list (no repeat) and "fold" are stored', /reserved/i.test(bad.m) && bad.inv === 'true' && row.name_attr === 'crm_email' && row.datalist === 'a@x.com@efb!b@y.com' && row.unique_case === 'fold', { bad, row: { n: row.name_attr, d: row.datalist, u: row.unique_case } });
    await admin.$eval('#nameAttrEl', (e) => e.scrollIntoView({ block: 'center' }));
    await admin.screenshot({ path: SHOT('p2f-f03-builder-en-1280') });
    // the F03 controls of the panel (the panel's older label-position radios are outside this batch)
    const axb = await axe(admin, '.efb-fr-main|.efb-fr-domains|.efb-fr-datalist|.efb-fr-name|.efb-fr-unique-case');
    R.check('p2f-f03 builder panel axe (F03 controls): 0 serious / critical', axb.length === 0, axb);
    // J4 in the form settings
    await closePanel(admin).catch(() => null);
    await admin.click("a[onclick=\"show_setting_window_efb('formSet')\"]");
    await sleep(800);
    const fs = await admin.evaluate(() => { const t = document.getElementById('denyEmptyEl'); return t ? { ok: true } : { ok: false }; });
    if (fs.ok) {
      await admin.click('#denyEmptyEl'); await sleep(200);
      const st = await admin.evaluate(() => ({ on: valj_efb[0].deny_empty, msgShown: !document.querySelector('.efb-fr-deny-msg').classList.contains('d-none') }));
      R.check('p2f-f03 builder: form settings "do not accept an empty form" stores deny_empty and shows the message box', String(st.on) === '1' && st.msgShown, st);
      const axf = await axe(admin, '.efb-fr-form');
      R.check('p2f-f03 form-settings axe (J4 controls): 0 serious / critical', axf.length === 0, axf);
    } else R.check('p2f-f03 builder: form settings show the J4 switch', false, fs);
  });

  scenario('p2f-f05', 'P2 F05 tail: choice groups, ranking results, shared stock pools (fa_IR / ar 375, en 1280, axe)', async ({ context, adminPage }) => {
    if (String(ctl('state').emsfb_pro) !== '3') ctl('plan', 3);
    ctl('set-option', 'efb_e2e_f05_plan', 'open');
    // a shared pool of 1 place, linked from the radio below
    const pool = JSON.parse(S.wp('eval', 'echo wp_json_encode(\\Emsfb\\Stock::pool_save("", "Hall A", 1));').trim());
    const G = form('P2 F05 groups', [
      { key: 'sel', type: 'select', name: 'City' },
      { key: 's1', type: 'option', parent_key: 'sel', value: 'Tehran', optgroup: 'Iran' },
      { key: 's2', type: 'option', parent_key: 'sel', value: 'Shiraz', optgroup: 'Iran' },
      { key: 's3', type: 'option', parent_key: 'sel', value: 'Cairo', optgroup: 'Egypt' },
      { key: 's4', type: 'option', parent_key: 'sel', value: 'Elsewhere' },
      { key: 'rad', type: 'radio', name: 'Seat', inv_on: '1', inv_left: '1' },
      { key: 'r1', type: 'option', parent_key: 'rad', value: 'Hall A', optgroup: 'Ground floor', inv_pool: pool },
      { key: 'r2', type: 'option', parent_key: 'rad', value: 'Hall B', optgroup: 'Ground floor' },
      { key: 'r3', type: 'option', parent_key: 'rad', value: 'Balcony', optgroup: 'Upstairs' },
      { key: 'chk', type: 'checkbox', name: 'Extras' },
      { key: 'c1', type: 'option', parent_key: 'chk', value: 'Tea', optgroup: 'Drinks' },
      { key: 'c2', type: 'option', parent_key: 'chk', value: 'Cake', optgroup: 'Food' },
      { key: 'ms', type: 'multiselect', name: 'Topics' },
      { key: 'm1', type: 'option', parent_key: 'ms', value: 'Forms', optgroup: 'Web' },
      { key: 'm2', type: 'option', parent_key: 'ms', value: 'Charts', optgroup: 'Data' },
      { key: 'rk', type: 'ranking', name: 'Best fruit', rank_touch: '0', op_random: '' },
      { key: 'k1', type: 'option', parent_key: 'rk', value: 'Apple' },
      { key: 'k2', type: 'option', parent_key: 'rk', value: 'Banana' },
      { key: 'k3', type: 'option', parent_key: 'rk', value: 'Cherry' },
    ]);
    const url = pageOf(G.form_id);
    const open = async (label, opts) => {
      const p = await (await context(opts || {}, label)).newPage();
      await p.goto(url, { waitUntil: 'load' });
      await p.waitForSelector(byId(G.ids.rad + '_options'), { timeout: 20000 }).catch(() => null);
      await sleep(900);
      return p;
    };
    const g = await open('p2f-f05-en');
    const mk = await g.evaluate((ids) => {
      const sel = document.getElementById(ids.sel + '_options');
      const grp = (fid) => Array.from(document.querySelectorAll(`[id="${fid}_options"] [role="group"].efb-opt-group`)).map((e) => ({ name: (document.getElementById(e.getAttribute('aria-labelledby')) || {}).textContent, n: e.querySelectorAll('input').length }));
      return {
        og: sel ? Array.from(sel.querySelectorAll('optgroup')).map((o) => o.label + ':' + o.querySelectorAll('option').length) : null,
        outside: sel ? Array.from(sel.children).filter((c) => c.tagName === 'OPTION').map((o) => o.textContent.trim()) : null,
        rad: grp(ids.rad), chk: grp(ids.chk),
        ms: Array.from(document.querySelectorAll('.efb-ms-grp')).map((e) => e.textContent.trim()),
        left: (document.querySelector(`[id="${ids.r1}"]`) || {}).disabled === false ? (document.getElementById(ids.rad + '_options') || {}).innerText : null,
      };
    }, G.ids);
    R.check('p2f-f05 groups: the select has <optgroup> Iran (2) and Egypt (1), "Elsewhere" outside', JSON.stringify(mk.og) === '["Iran:2","Egypt:1"]' && mk.outside && mk.outside.includes('Elsewhere'), mk);
    R.check('p2f-f05 groups: radio and checkbox choices in labelled groups (role=group named by its heading)', JSON.stringify(mk.rad) === '[{"name":"Ground floor","n":2},{"name":"Upstairs","n":1}]' && JSON.stringify(mk.chk) === '[{"name":"Drinks","n":1},{"name":"Food","n":1}]', mk);
    R.check('p2f-f05 groups: the multiselect list has a heading row per group', mk.ms.length === 2 && mk.ms[0] === 'Web', mk.ms);
    R.check('p2f-f05 pool: the choice in the shared pool shows the pool\'s 1 place left', /1/.test(mk.left || ''), mk.left);
    await g.$eval(byId(G.ids.rad + '_options'), (e) => e.scrollIntoView({ block: 'center' }));
    await g.screenshot({ path: SHOT('p2f-f05-groups-en-1280') });
    const ax = await axe(g, '.body_efb, [id^="body_efb"]');
    R.check('p2f-f05 axe (en 1280, groups, ranking, pool): 0 serious / critical', ax.length === 0, ax);
    // two entries for the ranking results (the default order, then Cherry moved to the top)
    const send = async (p, moveCherry) => {
      await p.click(byId(G.ids.r2)).catch(() => null);
      if (moveCherry) {
        for (let i = 0; i < 2; i++) { await p.evaluate((ids) => { const b = Array.from(document.querySelectorAll(`[id="${ids.rk}_options"] button`)).find((x) => /Cherry/.test(x.getAttribute('aria-label') || '') && /up/i.test(x.getAttribute('aria-label') || '')); if (b) b.click(); }, G.ids); await sleep(150); }
      }
      await p.click('#btn_send_efb');
      await p.waitForFunction(() => /Confirmation Code|Thank you/i.test(document.body.innerText), null, { timeout: 20000 }).catch(() => null);
    };
    await send(g, false);
    await send(await open('p2f-f05-en2'), true);
    const n = ctl('entries', String(G.form_id)).length;
    R.check('p2f-f05: two entries stored', n === 2, n);

    // fa_IR and ar at 375 px
    for (const loc of ['fa_IR', 'ar']) {
      ctl('locale', loc);
      try {
        const m = await open('p2f-f05-' + loc, { viewport: { width: 375, height: 812 } });
        const lay = await m.evaluate((ids) => {
          const h = document.querySelector(`[id="${ids.rad}_options"] .efb-opt-group-h`);
          return { dir: h ? getComputedStyle(h.parentElement).direction : null, align: h ? h.getBoundingClientRect().right > innerWidth / 2 : null, scroll: document.documentElement.scrollWidth <= innerWidth + 1, full: /0/.test((document.getElementById(ids.rad + '_options') || {}).innerText || '') };
        }, G.ids);
        R.check(`p2f-f05 ${loc} 375 px: the groups follow the page (RTL), no sideways scroll`, lay.dir === 'rtl' && lay.scroll, lay);
        await m.$eval(byId(G.ids.rad + '_options'), (e) => e.scrollIntoView({ block: 'center' }));
        await m.screenshot({ path: SHOT(`p2f-f05-groups-${loc}-375`) });
        const a2 = await axe(m, '.body_efb, [id^="body_efb"]');
        R.check(`p2f-f05 axe (${loc} 375): 0 serious / critical`, a2.length === 0, a2);
      } finally { ctl('locale', ''); }
    }

    // the entries screen: "Ranking results"
    const admin = await adminPage();
    await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'load' });
    await admin.waitForFunction(() => typeof emsFormBuilder_messages === 'function', null, { timeout: 20000 });
    await admin.evaluate((id) => emsFormBuilder_messages(Number(id)), G.form_id);
    const btn = await admin.waitForSelector('#efbRankResultsBtn', { timeout: 20000 }).catch(() => null);
    R.check('p2f-f05 entries: a form with a ranking question has "Ranking results"', !!btn, null);
    if (btn) {
      await btn.click();
      await admin.waitForSelector('#efbRankResBox table', { timeout: 20000 }).catch(() => null);
      const res = await admin.evaluate(() => ({ rows: Array.from(document.querySelectorAll('#efbRankResBox tbody tr')).map((r) => Array.from(r.children).map((c) => c.textContent.trim()).join('|')), csv: !!document.getElementById('efbRankCsvBtn') }));
      R.check('p2f-f05 entries: the table (points, average rank, ranked by) sorted by points, the CSV button', res.rows.length === 3 && res.csv && /^(Apple|Cherry)\|/.test(res.rows[0]) && res.rows.some((r) => /^Banana\|/.test(r)), res);
      await admin.screenshot({ path: SHOT('p2f-f05-ranking-results-en-1280') });
      const a3 = await axe(admin, '#efbRankResBox');
      R.check('p2f-f05 entries axe (ranking results): 0 serious / critical', a3.length === 0, a3);
    }

    // the builder: shared stock pools
    await openNewForm(admin);
    const rad = await addTile(admin, 'radio');
    const so = await admin.evaluate((id) => { const r = efbBuilderApi.setOptions(id, '## Floor 1\nRoom A\nRoom B\n##\nGarden', { refresh: false }); return { added: r.added, groups: valj_efb.filter((o) => o.parent === id).map((o) => o.value + ':' + (o.optgroup || '')) }; }, rad.id_);
    R.check('p2f-f05 AutoPilot: setOptions with "## Floor 1" stores the group on its choices only', so.added === 3 && JSON.stringify(so.groups) === '["Room A:Floor 1","Room B:Floor 1","Garden:"]', so);
    await openField(admin, rad);
    await admin.click('#invOnEl');
    await sleep(500);
    const pb = await admin.waitForSelector('#invPoolsBtn', { timeout: 8000 }).catch(() => null);
    R.check('p2f-f05 builder: "Shared stock pools" under the capacity settings', !!pb, null);
    if (pb) {
      await pb.click();
      await admin.waitForSelector('#efbPoolNewName', { timeout: 8000 });
      await sleep(600);
      await admin.fill('#efbPoolNewName', 'Workshop seats');
      await admin.fill('#efbPoolNewCap', '12');
      await admin.click('#efbPoolAdd');
      await admin.waitForFunction(() => /Workshop seats/.test((document.getElementById('efbPoolList') || {}).innerHTML || ''), null, { timeout: 10000 }).catch(() => null);
      const st = await admin.evaluate(() => ({ list: efb_stock_pool_list_efb().map((q) => q.name + ':' + q.cap), focus: document.activeElement && document.activeElement.id }));
      R.check('p2f-f05 builder: a pool added in the dialog (listed, focus back on the name box)', st.list.includes('Workshop seats:12') && st.focus === 'efbPoolNewName', st);
      await admin.screenshot({ path: SHOT('p2f-f05-pools-en-1280') });
      const a4 = await axe(admin, '#efbPoolBox');
      R.check('p2f-f05 builder axe (pools dialog): 0 serious / critical', a4.length === 0, a4);
      const opt = await admin.evaluate((id) => { const o = valj_efb.find((r) => r.type === 'option' && r.parent === id); return efbChoicesOptionEls(id, o.id_, 'radio'); }, rad.id_);
      R.check('p2f-f05 builder: each choice of the field can be linked to a pool (Shared stock select)', /ElPoolOptions-/.test(opt) && /Workshop seats \(12\)/.test(opt), opt.length);
    }
    S.wp('option', 'delete', 'emsfb_stock_pools');
  });
};
