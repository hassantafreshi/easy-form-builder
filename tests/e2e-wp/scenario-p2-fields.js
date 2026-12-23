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
 *  p2f-f10  F10 tail: PDF viewer (<object> + link, the card under 576 px, only a PDF of this site), fill in the blanks
 *           (AdnFIB: named boxes, required = every blank, the stored row, the entries screen), drawing board
 *           (AdnDRW: toolbar, mouse and touch, Undo, the PNG stored, RTL order); two forms on one page; another
 *           WordPress theme; axe; fa_IR / ar 375, en 1280; the builder's tiles.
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
    ctl('f05-mu'); // QA r19 T3: its own gate mu-plugin (a run's copy is taken away when that run is gone)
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
  scenario('p2f-f10', 'P2 F10 tail: PDF viewer, fill in the blanks (AdnFIB), drawing board (AdnDRW); two forms, another theme, touch; axe; fa_IR / ar 375, en 1280', async ({ context, adminPage }) => {
    const fsx = require('fs');
    // Pro (the Drawing Board is a Pro add-on): a plan of 1 needs this site's activation code (ctl-f21.php pro).
    const c21 = (...a) => { const out = S.wp('eval-file', path.join(__dirname, 'ctl-f21.php'), ...a.map(String)).trim().split('\n'); return JSON.parse(out[out.length - 1]); };
    c21('pro');
    ctl('addon-flag', 'AdnDRW', '1');
    ctl('addon-flag', 'AdnFIB', '1');
    // a small PDF in the media library
    const pdfFile = path.join(CFG.out, 'p2f-terms.pdf');
    const objs = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>', null, '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
    const txt = 'BT /F1 18 Tf 30 100 Td (Terms of service) Tj ET';
    objs[3] = `<< /Length ${txt.length} >>\nstream\n${txt}\nendstream`;
    let pdf = '%PDF-1.4\n'; const offs = [];
    objs.forEach((o, i) => { offs.push(pdf.length); pdf += `${i + 1} 0 obj\n${o}\nendobj\n`; });
    const xref = pdf.length;
    pdf += `xref\n0 ${objs.length + 1}\n0000000000 65535 f \n` + offs.map((o) => String(o).padStart(10, '0') + ' 00000 n \n').join('') + `trailer\n<< /Size ${objs.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`;
    fsx.writeFileSync(pdfFile, pdf);
    const att = S.wp('media', 'import', pdfFile, '--porcelain').trim().split('\n').pop();
    const pdfUrl = S.wp('eval', `echo wp_get_attachment_url(${Number(att)});`).trim();
    R.check('p2f-f10 setup: a PDF in the media library', /\.pdf$/.test(pdfUrl), pdfUrl);

    const mk = (name) => form(name, [
      { key: 'pdf', type: 'pdfview', name: 'Terms of service', src: pdfUrl, pdf_height: '450', pdf_dl: '1', message: 'Please read before you sign.' },
      { key: 'bad', type: 'pdfview', name: 'Elsewhere', src: 'https://evil.example/x.pdf' },
      { key: 'fib', type: 'blanks', name: 'Capitals', value: 'Paris is the capital of [[country]] and Rome of [[second country]].', required: '1', message: 'One word each.' },
      { key: 'drw', type: 'esign', name: 'Sketch', esign_board: '1', required: '1', el_height: 'h-xxl-efb', icon: 'bi-x-lg', icon_color: 'text-white', button_single_text: 'Clear', button_color: 'btn-primary' },
      { key: 'who', type: 'text', name: 'Your name' },
    ]);
    const A = mk('P2 F10 tail A');
    const urlA = pageOf(A.form_id);
    const open = async (url, label, opts, waitId) => {
      const p = await (await context(opts || {}, label)).newPage();
      await p.goto(url, { waitUntil: 'load' });
      await p.waitForSelector(byId((waitId || A.ids.fib) + '_'), { timeout: 20000 });
      await sleep(1000);
      return p;
    };
    const draw = async (p, id, pts) => {
      const c = await p.$(byId(id + '_'));
      await c.scrollIntoViewIfNeeded();
      const b = await c.boundingBox();
      await p.mouse.move(b.x + b.width * pts[0][0], b.y + b.height * pts[0][1]);
      await p.mouse.down();
      for (const q of pts.slice(1)) await p.mouse.move(b.x + b.width * q[0], b.y + b.height * q[1], { steps: 6 });
      await p.mouse.up();
      await sleep(400);
    };
    const sigLen = (p, id) => p.evaluate((i) => { const h = document.getElementById(i + '-sig-data'); return h && /^data:image\/png;base64,/.test(h.value) ? h.value.length : 0; }, id);

    // en 1280
    const g = await open(urlA, 'p2f-f10-en');
    const m1 = await g.evaluate((ids) => {
      const f = (id) => document.getElementById(id);
      const obj = document.querySelector(`[id="${ids.pdf}-f"] object`);
      const card = document.querySelector(`[id="${ids.pdf}-f"] .efb-pdf-card`);
      const boxes = Array.from(document.querySelectorAll(`[id="${ids.fib}_fib"] input`));
      const bar = f(ids.drw + '_drawbar');
      return {
        obj: obj ? [obj.getAttribute('type'), obj.getAttribute('data'), getComputedStyle(obj).display !== 'none', !!obj.querySelector('a.efb-pdf-open')] : null,
        card: card ? getComputedStyle(card).display : null,
        bad: (document.querySelector(`[id="${ids.bad}-f"]`) || {}).innerText || '',
        badObj: !!document.querySelector(`[id="${ids.bad}-f"] object`),
        boxes: boxes.map((b) => b.id.replace(ids.fib, '#') + ':' + b.getAttribute('aria-label') + ':' + b.required),
        group: (f(ids.fib + '-f') || {}).getAttribute ? [f(ids.fib + '-f').getAttribute('role'), (f(f(ids.fib + '-f').getAttribute('aria-labelledby')) || {}).textContent] : null,
        bar: bar ? [bar.getAttribute('role'), bar.querySelectorAll('button').length, bar.querySelectorAll('[aria-pressed="true"]').length] : null,
        board: (f(ids.drw + '_') || {}).dataset ? f(ids.drw + '_').dataset.board : null,
        touch: f(ids.drw + '_') ? getComputedStyle(f(ids.drw + '_')).touchAction : null,
        icons: bar ? ['.bi-pencil', '.bi-arrow-counterclockwise'].map((c) => getComputedStyle(bar.querySelector(c), '::before').content).concat(getComputedStyle(document.querySelector(`[id="${ids.pdf}-f"] .efb-pdf-card .bi-file-earmark-pdf`), '::before').content) : null,
      };
    }, A.ids);
    R.check('p2f-f10 PDF: <object type="application/pdf"> of the site\'s PDF with the "Open the PDF" link inside; no card at 1280 px', m1.obj && m1.obj[0] === 'application/pdf' && m1.obj[1] === pdfUrl && m1.obj[2] && m1.obj[3] && m1.card === 'none', m1.obj);
    // QA r6 G3-3: a visitor gets nothing drawn for a PDF field without a usable PDF (editors still read "No PDF chosen yet.").
    R.check('p2f-f10 PDF: a PDF of another site is not shown, and the visitor reads no owner sentence (empty box)', !m1.badObj && m1.bad.trim() === '', m1.bad);
    R.check('p2f-f10 blanks: two boxes named for screen readers, both required, in a group named by the label', JSON.stringify(m1.boxes) === '["#_:country:true","#_2:second country:true"]' && m1.group && m1.group[0] === 'group' && /Capitals/.test(m1.group[1] || ''), m1);
    R.check('p2f-f10 icons: the pen, Undo and PDF icons are drawn (not in the form JSON)', m1.icons && m1.icons.every((c) => c && c !== 'none' && c !== 'normal' && c !== '""'), m1.icons);
    R.check('p2f-f10 board: a toolbar (2 tools, 6 colours, 3 widths, Undo; pen, black and medium pressed) on a canvas with touch-action none', m1.bar && m1.bar[0] === 'toolbar' && m1.bar[1] === 12 && m1.bar[2] === 3 && m1.board === '1' && m1.touch === 'none', m1);

    // required: nothing sent while a blank or the board is empty; the boxes keep what was typed
    await g.fill(byId(A.ids.fib + '_'), 'France');
    await sleep(500);
    const half = await g.evaluate((id) => { const m = document.getElementById(id + '_-message'); return { msg: m ? m.textContent.trim() : '', shown: m ? getComputedStyle(m).display !== 'none' : false, row: sendBack_emsFormBuilder_pub.some((r) => r.id_ === id) }; }, A.ids.fib);
    // QA r6 G3-4: the message names the empty blank.
    R.check('p2f-f10 blanks: one of two filled: "Blank 2 of 2 is empty.", no answer yet', /Blank 2 of 2 is empty\./.test(half.msg) && half.shown && !half.row, half);
    await g.fill(byId(A.ids.fib + '_2'), 'Italy');
    await sleep(500);
    const full = await g.evaluate((id) => { const r = sendBack_emsFormBuilder_pub.find((x) => x.id_ === id); const m = document.getElementById(id + '_-message'); return { v: r ? r.value : null, t: r ? r.type : null, hidden: !m || getComputedStyle(m).display === 'none' }; }, A.ids.fib);
    R.check('p2f-f10 blanks: both filled: one answer row, the answers in order joined with @efb!, the message gone', full.v === 'France@efb!Italy' && full.t === 'blanks' && full.hidden, full);
    // the board: draw, change colour, draw, undo
    await draw(g, A.ids.drw, [[0.1, 0.3], [0.5, 0.7], [0.8, 0.3]]);
    const l1 = await sigLen(g, A.ids.drw);
    await g.click(`[id="${A.ids.drw}_drawbar"] [data-draw-color="#dc2626"]`);
    await g.click(`[id="${A.ids.drw}_drawbar"] [data-draw-width="10"]`);
    await draw(g, A.ids.drw, [[0.2, 0.8], [0.9, 0.8]]);
    const l2 = await sigLen(g, A.ids.drw);
    const pressed = await g.evaluate((id) => Array.from(document.querySelectorAll(`[id="${id}_drawbar"] [aria-pressed="true"]`)).map((b) => b.dataset.drawTool || b.dataset.drawColor || b.dataset.drawWidth), A.ids.drw);
    await g.click(`[id="${A.ids.drw}_drawbar"] [data-draw-undo]`);
    await sleep(500);
    const un = await g.evaluate((id) => ({ live: (document.getElementById(id + '_drawlive') || {}).textContent || '', len: (document.getElementById(id + '-sig-data') || {}).value.length, row: (sendBack_emsFormBuilder_pub.find((x) => x.id_ === id) || {}).value || '' }), A.ids.drw);
    R.check('p2f-f10 board: a drawn line becomes the PNG answer; red and thick pressed after the click', l1 > 100 && l2 > 100 && JSON.stringify(pressed) === '["pen","#dc2626","10"]', { l1, l2, pressed });
    R.check('p2f-f10 board: Undo removes the last line (the live region says so; the answer follows)', /removed/i.test(un.live) && un.row.startsWith('data:image/png;base64,') && un.row.length === un.len, un.live);
    await g.$eval(byId(A.ids.fib + '-f'), (e) => e.scrollIntoView({ block: 'start' }));
    await g.screenshot({ path: SHOT('p2f-f10-en-1280'), fullPage: false });
    const ax = await axe(g, '.body_efb, [id^="body_efb"]');
    R.check('p2f-f10 axe (en 1280: PDF viewer, blanks, board): 0 serious / critical', ax.length === 0, ax);
    c21('mu');
    c21('mails', 'clear');
    await g.click('#btn_send_efb');
    await g.waitForFunction(() => /Confirmation Code|Thank you/i.test(document.body.innerText), null, { timeout: 25000 }).catch(() => null);
    await sleep(800);
    const mails = c21('mails') || [];
    S.wp('option', 'update', 'efb_e2e_f21_mailer', '0');
    R.check('p2f-f10 e-mail: the blanks answer is the sentence with the answers', mails.some((m) => String(m.html || '').includes('Paris is the capital of France and Rome of Italy.')), mails.map((m) => m.subject));
    const ents = ctl('entries', String(A.form_id));
    const e = ents[0] || {};
    let rows = [];
    try { rows = Array.isArray(e.content) ? e.content : JSON.parse(String(e.content || '[]').replace(/@efb@dq#/g, '"')); if (!Array.isArray(rows)) rows = Object.values(rows); } catch (x) { rows = []; }
    const rf = rows.find((r) => r && r.id_ === A.ids.fib) || {};
    const rd = rows.find((r) => r && r.id_ === A.ids.drw) || {};
    R.check('p2f-f10 stored: blanks value, the sentence (label) and the sentence with the answers (disp)', rf.value === 'France@efb!Italy' && rf.type === 'blanks' && /\[\[country\]\]/.test(rf.label || '') && rf.disp === 'Paris is the capital of France and Rome of Italy.', rf);
    R.check('p2f-f10 stored: the drawing as a PNG (esign), no row for the PDF viewer', /^data:image\/png;base64,/.test(rd.value || '') && rd.type === 'esign' && !rows.some((r) => r && (r.id_ === A.ids.pdf || r.id_ === A.ids.bad)), { t: rd.type, n: rows.length });

    // touch (a phone): draw with a finger; the page does not scroll
    const tp = await open(urlA, 'p2f-f10-touch', { viewport: { width: 375, height: 812 }, hasTouch: true, isMobile: true });
    const c = await tp.$(byId(A.ids.drw + '_'));
    await c.scrollIntoViewIfNeeded();
    const b = await c.boundingBox();
    const y0 = await tp.evaluate(() => scrollY);
    const cdp = await tp.context().newCDPSession(tp);
    const tpt = (x, y) => [{ x: b.x + b.width * x, y: b.y + b.height * y, id: 1 }];
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: tpt(0.1, 0.5) });
    for (let i = 1; i <= 8; i++) await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: tpt(0.1 + i * 0.1, 0.5 - i * 0.04) });
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    await sleep(500);
    const tl = await sigLen(tp, A.ids.drw);
    const y1 = await tp.evaluate(() => scrollY);
    const card = await tp.evaluate((id) => { const o = document.querySelector(`[id="${id}-f"] object`); const k = document.querySelector(`[id="${id}-f"] .efb-pdf-card`); return { obj: o ? getComputedStyle(o).display : null, card: k ? getComputedStyle(k).display : null, link: k ? !!k.querySelector('a[target="_blank"]') : false }; }, A.ids.pdf);
    R.check('p2f-f10 touch: a finger draws a line (the PNG answer) and the page does not scroll', tl > 100 && Math.abs(y1 - y0) < 2, { tl, y0, y1 });
    R.check('p2f-f10 PDF at 375 px: the card with "Open the PDF" instead of the viewer', card.obj === 'none' && card.card !== 'none' && card.link, card);

    // fa_IR and ar at 375 px: the toolbar reads right to left (tools first, at the right)
    for (const loc of ['fa_IR', 'ar']) {
      ctl('locale', loc);
      try {
        const m = await open(urlA, 'p2f-f10-' + loc, { viewport: { width: 375, height: 812 } });
        const lay = await m.evaluate((ids) => {
          const g3 = Array.from(document.querySelectorAll(`[id="${ids.drw}_drawbar"] .efb-draw-grp`)).map((x) => x.getBoundingClientRect());
          const bt = Array.from(document.querySelectorAll(`[id="${ids.drw}_drawbar"] button`)).map((x) => x.getBoundingClientRect()).filter((r) => r.width > 0);
          const ins = Array.from(document.querySelectorAll(`[id="${ids.fib}_fib"] input`)).map((x) => x.getBoundingClientRect());
          return { dir: getComputedStyle(document.getElementById(ids.drw + '_drawbar')).direction, toolsRight: g3.length === 3 && g3[0].right >= g3[1].right, min: Math.min(...bt.map((r) => Math.min(r.width, r.height))), ins: ins.map((r) => Math.round(r.height)), scroll: document.documentElement.scrollWidth <= innerWidth + 1 };
        }, A.ids);
        R.check(`p2f-f10 ${loc} 375 px: RTL toolbar (tools first, at the right), 44 px buttons, boxes at least 32 px high, no sideways scroll`, lay.dir === 'rtl' && lay.toolsRight && lay.min >= 44 && lay.ins.every((h) => h >= 32) && lay.scroll, lay);
        await m.$eval(byId(A.ids.fib + '-f'), (e) => e.scrollIntoView({ block: 'start' }));
        await m.screenshot({ path: SHOT(`p2f-f10-${loc}-375`) });
        const a2 = await axe(m, '.body_efb, [id^="body_efb"]');
        R.check(`p2f-f10 axe (${loc} 375): 0 serious / critical`, a2.length === 0, a2);
      } finally { ctl('locale', ''); }
    }

    // two forms on one page: each sends its own answers
    const B = form('P2 F10 tail B', [
      { key: 'fib', type: 'blanks', name: 'Colours', value: 'The sky is [[sky colour]].' },
      { key: 'drw', type: 'esign', name: 'Doodle', esign_board: '1', icon: 'bi-x-lg', icon_color: 'text-white', button_single_text: 'Clear', button_color: 'btn-primary' },
    ]);
    const pid = S.wp('post', 'create', '--post_type=page', '--post_status=publish', '--post_title=P2 F10 two forms', `--post_content=[EMS_Form_Builder id=${A.form_id}]\n\n[EMS_Form_Builder id=${B.form_id}]`, '--porcelain').trim();
    const two = await open(CFG.base + '/?page_id=' + pid, 'p2f-f10-two', {}, B.ids.fib);
    await two.fill(byId(B.ids.fib + '_'), 'blue');
    await sleep(500);
    await draw(two, B.ids.drw, [[0.2, 0.2], [0.7, 0.6]]);
    const tw = await two.evaluate(([a, b]) => ({
      fib: sendBack_emsFormBuilder_pub.filter((r) => r.id_ === b.fib).map((r) => String(r.form_id) + ':' + r.value),
      drw: sendBack_emsFormBuilder_pub.filter((r) => r.id_ === b.drw).map((r) => String(r.form_id)),
      aRows: sendBack_emsFormBuilder_pub.filter((r) => r.id_ === a.fib || r.id_ === a.drw).length,
      bars: document.querySelectorAll('.efb-draw-bar').length,
      ids: (() => { const own = [a.fib, a.drw, b.fib, b.drw]; const all = Array.from(document.querySelectorAll('[id]')).map((x) => x.id).filter((i) => own.some((o) => i.startsWith(o))); return all.length - new Set(all).size; })(),
    }), [A.ids, B.ids]);
    R.check('p2f-f10 two forms on one page: form B\'s blank and board send rows for form B only; two toolbars; no duplicate id in these fields', JSON.stringify(tw.fib) === JSON.stringify([B.form_id + ':blue']) && JSON.stringify(tw.drw) === JSON.stringify([String(B.form_id)]) && tw.aRows === 0 && tw.bars === 2 && tw.ids === 0, tw);
    S.wp('post', 'delete', pid, '--force');

    // another WordPress theme
    const theme = S.wp('theme', 'list', '--status=active', '--field=name').trim();
    const other = ['twentytwentythree', 'twentytwentyfour', 'twentytwentyfive'].find((t) => t !== theme);
    S.wp('theme', 'activate', other);
    try {
      const th = await open(urlA, 'p2f-f10-theme');
      const lk = await th.evaluate((ids) => {
        const ins = Array.from(document.querySelectorAll(`[id="${ids.fib}_fib"] input`)).map((x) => x.getBoundingClientRect());
        const bt = Array.from(document.querySelectorAll(`[id="${ids.drw}_drawbar"] button`)).map((x) => x.getBoundingClientRect());
        const cv = document.getElementById(ids.drw + '_').getBoundingClientRect();
        return { ins: ins.map((r) => Math.round(r.height)), inline: ins.length === 2 && Math.abs(ins[0].top - ins[1].top) < 80, btn: Math.min(...bt.map((r) => Math.min(r.width, r.height))), cv: Math.round(cv.width) };
      }, A.ids);
      R.check(`p2f-f10 theme ${other}: the boxes stay inline and readable, the toolbar keeps 44 px buttons, the board has a width`, lk.ins.every((h) => h >= 32) && lk.btn >= 44 && lk.cv > 200, lk);
      await th.$eval(byId(A.ids.fib + '-f'), (e) => e.scrollIntoView({ block: 'start' }));
      await th.screenshot({ path: SHOT('p2f-f10-theme-en-1280') });
    } finally { S.wp('theme', 'activate', theme); }

    // the entries screen: the sentence with the answers
    const admin = await adminPage();
    await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'load' });
    await admin.waitForFunction(() => typeof fun_get_messages_by_id === 'function', null, { timeout: 20000 });
    await admin.evaluate((id) => { form_type_emsFormBuilder = 'form'; fun_get_messages_by_id(Number(id)); }, A.form_id);
    await admin.waitForSelector('#efbEnt .efb-ent-table', { timeout: 20000 });
    await sleep(500);
    await admin.click(`#btn-m-${e.msg_id}`);
    await admin.waitForSelector('#resp_efb .efb-msg-blank', { timeout: 20000 }).catch(() => null);
    const vw = await admin.evaluate(() => ({ b: Array.from(document.querySelectorAll('#resp_efb .efb-msg-blank')).map((x) => x.textContent), img: !!document.querySelector('#resp_efb .efb-msg-esign-img, #resp_efb img[src^="data:image/png"]') }));
    R.check('p2f-f10 entries: the sentence with the answers in bold, the drawing as an image', JSON.stringify(vw.b) === '["France","Italy"]' && vw.img, vw);
    await admin.screenshot({ path: SHOT('p2f-f10-entry-en-1280') });
    const a3 = await axe(admin, '#resp_efb');
    R.check('p2f-f10 entries axe: 0 serious / critical', a3.length === 0, a3);

    // the builder: the three tiles
    await openNewForm(admin);
    const pv = await addTile(admin, 'pdfview');
    const bl = await addTile(admin, 'blanks');
    const dr = await addTile(admin, 'drawing');
    R.check('p2f-f10 builder: the tiles add a PDF viewer, a blanks field with a sample sentence and a board (an e-signature with esign_board)', pv.type === 'pdfview' && bl.type === 'blanks' && /\[\[/.test(bl.value || '') && dr.type === 'esign' && dr.esign_board === '1', [pv.type, bl.type, bl.value, dr.type, dr.esign_board]);
    await openField(admin, bl);
    await admin.fill('#fibSentenceEl', 'I live in [[city]], [[country]].');
    await admin.press('#fibSentenceEl', 'Tab');
    await sleep(600);
    const cv = await admin.evaluate((id) => ({ v: valj_efb.find((r) => r.id_ === id).value, n: document.querySelectorAll(`#dropZoneEFB [id="${id}_fib"] input`).length, note: (document.getElementById('fibCountEl') || {}).textContent }), bl.id_);
    R.check('p2f-f10 builder: the sentence box updates the field, the canvas (2 boxes) and the count', cv.v === 'I live in [[city]], [[country]].' && cv.n === 2 && /2/.test(cv.note || ''), cv);
    await admin.screenshot({ path: SHOT('p2f-f10-builder-en-1280') });
    const a4 = await axe(admin, '#sideBoxEfb');
    R.check('p2f-f10 builder axe (blanks settings): 0 serious / critical', a4.length === 0, a4);
    // The stand-in activation code goes (plan back to Free Plus), as pay-a does (P2 final).
    c21('off');
  });
};
