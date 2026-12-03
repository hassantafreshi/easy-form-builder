/**
 * Phase 2, batch P2-BUILDER, on the real site, in Chromium, as the owner (docs/feature-gaps/F15-builder-productivity.fa.md
 * "Phase 2"). Every form these scenarios make is deleted at their end; plan, locale and My fields are put back.
 *
 *  p2b-ms     Several fields at once (en_US, 1280 px): Shift / Ctrl-click (the field open in the panel joins, the panel
 *             closes), width, required (an HTML block is left as it was), duplicate, move to step 2 and delete are one
 *             undo step each and fire efb:builder-mutate (source "bulk"); the delete question names the fields and warns
 *             about the Conditional Logic rule that uses them (the single delete warns too); Shift+Space, Ctrl+A (the
 *             step), Esc; efbBuilderApi (AutoPilot) still one "AutoPilot: …" entry after bulk actions; undo of the
 *             delete brings the options and the rule's field back.
 *  p2b-touch  The "Select fields" mode on a phone (fa_IR and ar, 375 px, touch): taps select, the bar is inside the
 *             screen, right to left, 44 px buttons, no horizontal scroll; the compact view on the phone.
 *  p2b-note   The version note and the compact view (en_US, 1280 px): "Note" → "Save now with this note" keeps the
 *             note with the version (Versions shows it as text, markup typed stays text); efbSetVersionNoteEfb()
 *             (AutoPilot) the same; the note is cleared after the save; 190 characters at most. Compact view: one line
 *             per field, remembered after a reload, a palette tile dropped on a compact row lands after it, the row's
 *             edit button opens the settings panel.
 *  p2b-fav    My fields (add-on AdnFAV, Pro): on Free the tab and the bar's star open the upgrade dialog; on Pro with
 *             the add-on a selection with a rule and a secret-like key is saved (the key and the payment field are not
 *             stored, the option is not autoloaded), added to step 2 of another form with new ids and the rule remapped
 *             as one undo step, kept by the form's save; rename and delete.
 *
 * Wired in tests/e2e-wp/run.js.
 */
'use strict';

module.exports = function (S) {
  const { scenario, R, ctl, wp, CFG, sleep, SHOT, builderReady, canvasDrawn } = S;
  const path = require('path');
  const P2B = (...a) => { const out = wp('eval-file', path.join(__dirname, 'ctl-p2b.php'), ...a).trim().split('\n'); return JSON.parse(out[out.length - 1]); };
  const plan = (n) => { if (String(ctl('state').emsfb_pro) !== String(n)) ctl('plan', n); };
  const form = (name, fields, row0, steps) => ctl('f03-form', name, JSON.stringify(fields), row0 || '', String(steps || 1));
  const made = [];
  const cleanup = () => { while (made.length) { try { ctl('f12-delete-form', String(made.pop())); } catch (e) { /* gone */ } } };
  const FIELDS = [
    { key: 'nm', type: 'text', name: 'Full name' },
    { key: 'em', type: 'email', name: 'E-mail' },
    { key: 'sel', type: 'select', name: 'Topic' },
    { key: 'o1', type: 'option', parent_key: 'sel', value: 'Sales' },
    { key: 'o2', type: 'option', parent_key: 'sel', value: 'Help' },
    { key: 'ta', type: 'textarea', name: 'Message' },
    { key: 'hb', type: 'html', name: 'Note block', value: '<p>Hi</p>' },
    { key: 'ph', type: 'tel', name: 'Phone', step: 2 },
  ];

  async function reopen(admin, fid) {
    await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'load' });
    await admin.waitForFunction(() => typeof fun_get_form_by_id === 'function', null, { timeout: 20000 });
    const btn = await admin.$(`.efb-act-edit[data-id="${fid}"]`);
    if (btn) await btn.click(); else await admin.evaluate((id) => fun_get_form_by_id(Number(id)), fid);
    await builderReady(admin);
    await canvasDrawn(admin);
    await sleep(500);
  }
  const sec = (id) => `#dropZoneEFB > section.efbField[data-id="${id}-id"]`;
  const hist = (p) => p.evaluate(() => efbHistStateEfb());
  const rowsOf = (p) => p.evaluate(() => JSON.parse(JSON.stringify(valj_efb)));
  const noHScroll = (p) => p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1);
  const settle = () => sleep(1400);
  const rule = (ids) => ({ id: 'rE2E', name: 'Show message for Help', scope: 'field', enabled: true, priority: 10, stop_processing: false,
    conditions: { type: 'group', operator: 'AND', items: [{ type: 'condition', source: 'field', field_id: ids.sel, compare: 'is', value: 'Help' }] }, actions: [{ type: 'show_field', target: ids.ta }] });

  /* ------------------------------------------------------------------ p2b-ms */
  scenario('p2b-ms', 'P2-BUILDER: several fields at once (en 1280): select, width, required, duplicate, move, delete (one undo step each, the logic warning), keyboard, AutoPilot after', async ({ adminPage }) => {
    try {
      plan(3);
      ctl('locale', '');
      const F = form('P2B multi-select', FIELDS, '', 2);
      made.push(F.form_id);
      const ids = F.ids;
      const admin = await adminPage();
      await reopen(admin, F.form_id);
      await admin.evaluate((r) => { valj_efb[0].logic_rules = [r]; }, rule(ids));
      await admin.evaluate(() => { window.__mut = []; document.addEventListener('efb:builder-mutate', (e) => window.__mut.push(e.detail)); });
      const h0 = (await hist(admin)).size;

      await admin.click(sec(ids.nm), { position: { x: 30, y: 8 } });
      await sleep(400);
      const panel1 = await admin.evaluate(() => document.getElementById('sideBoxEfb').classList.contains('show'));
      await admin.click(sec(ids.em), { position: { x: 30, y: 8 }, modifiers: ['Shift'] });
      await sleep(300);
      await admin.click(sec(ids.ta), { position: { x: 30, y: 8 }, modifiers: ['Control'] });
      await sleep(300);
      let st = await admin.evaluate(() => ({ sel: EfbBulk.selection(), bar: !document.getElementById('efbBulkBar').hidden, count: document.getElementById('efbBulkCount').textContent, panel: document.getElementById('sideBoxEfb').classList.contains('show'), marked: document.querySelectorAll('#dropZoneEFB section.efb-ms-sel').length }));
      R.check('p2b-ms: plain click opens the panel; Shift-click adds the range with the open field, Ctrl-click adds one; the panel closes', panel1 && st.sel.join() === [ids.nm, ids.em, ids.ta].join() && st.bar && /3/.test(st.count) && !st.panel && st.marked === 3, st);
      await admin.screenshot({ path: SHOT('p2b-ms-en-1280') });

      await admin.selectOption('#efbBulkWidth', '50');
      await settle();
      let rows = await rowsOf(admin);
      let h = await hist(admin);
      R.check('p2b-ms: width 50% on three fields is one undo step, named', [ids.nm, ids.em, ids.ta].every((i) => String(rows.find((r) => r.id_ === i).size) === '50') && h.size === h0 + 1 && /50%/.test(h.undoLabel), { h, sizes: rows.map((r) => r.size) });

      await admin.evaluate((id) => EfbBulk.select([id.nm, id.hb]), ids);
      await admin.click('#efbBulkReq');
      await settle();
      rows = await rowsOf(admin);
      R.check('p2b-ms: required on: the text field yes, the HTML block left as it was', Number(rows.find((r) => r.id_ === ids.nm).required) === 1 && !Number(rows.find((r) => r.id_ === ids.hb).required) && (await hist(admin)).size === h0 + 2, rows.filter((r) => r.id_ === ids.hb));

      await admin.evaluate((id) => EfbBulk.select([id.nm, id.sel]), ids);
      await admin.click('#efbBulkDup');
      await settle();
      rows = await rowsOf(admin);
      const names = rows.filter((r, i) => i > 0 && !['option', 'step'].includes(r.type)).map((r) => r.name);
      const copySel = rows.find((r) => r.type === 'select' && r.id_ !== ids.sel);
      R.check('p2b-ms: duplicate: each copy right after its original, the select copy has its own two options',
        names.indexOf('Full name') + 1 === names.findIndex((n) => /^Full name - /.test(n)) && !!copySel && rows.filter((r) => r.type === 'option' && r.parent === copySel.id_).length === 2 && (await hist(admin)).size === h0 + 3, names);
      await admin.evaluate(() => efbUndoEfb());
      await settle();
      R.check('p2b-ms: one undo removes both copies', (await rowsOf(admin)).filter((r) => r.type === 'select').length === 1);

      await admin.evaluate((id) => EfbBulk.select([id.nm, id.em]), ids);
      await sleep(200);
      R.check('p2b-ms: "Move to step" lists the two steps', await admin.evaluate(() => !document.getElementById('efbBulkMove').closest('.efb-bulk-ctl').hidden && document.querySelectorAll('#efbBulkMove option').length === 3));
      await admin.selectOption('#efbBulkMove', '2');
      await settle();
      rows = await rowsOf(admin);
      R.check('p2b-ms: move to step 2: step keys and order (after the step-2 row)', Number(rows.find((r) => r.id_ === ids.nm).step) === 2 && Number(rows.find((r) => r.id_ === ids.em).step) === 2 && rows.findIndex((r) => r.id_ === ids.nm) > rows.findIndex((r) => r.type === 'step' && Number(r.step) === 2), rows.map((r) => r.type + ':' + r.step));
      await admin.evaluate(() => efbUndoEfb());
      await settle();
      R.check('p2b-ms: undo puts them back in step 1', Number((await rowsOf(admin)).find((r) => r.id_ === ids.nm).step) === 1);

      // keyboard
      await admin.evaluate(() => EfbBulk.clear(true));
      await admin.focus(sec(ids.em));
      await admin.keyboard.press('Shift+Space');
      await sleep(200);
      const k1 = await admin.evaluate(() => EfbBulk.selection());
      await admin.keyboard.press('Control+a');
      await sleep(200);
      const k2 = await admin.evaluate(() => EfbBulk.selection());
      await admin.keyboard.press('Escape');
      await sleep(200);
      const k3 = await admin.evaluate(() => EfbBulk.selection());
      R.check('p2b-ms: Shift+Space selects the focused field, Ctrl+A the fields of its step, Esc clears', k1.join() === ids.em && k2.length === 5 && !k2.includes(ids.ph) && k3.length === 0, { k1, k2, k3 });

      // delete with the logic warning
      await admin.evaluate((id) => EfbBulk.select([id.sel, id.hb]), ids);
      await admin.focus(sec(ids.sel));
      await admin.keyboard.press('Delete');
      await admin.waitForSelector('#efbBulkDelDlg', { timeout: 5000 });
      const dlg = await admin.evaluate(() => { const d = document.getElementById('efbBulkDelDlg'); return { text: d.innerText, warn: !!d.querySelector('.efb-bulk-refs'), role: d.getAttribute('role') }; });
      R.check('p2b-ms: Delete asks first, names the fields and warns that a rule uses them', /Topic/.test(dlg.text) && /Note block/.test(dlg.text) && dlg.warn && /rule/i.test(dlg.text) && dlg.role === 'dialog', dlg);
      await admin.click('#efbBulkDelYes');
      await settle();
      rows = await rowsOf(admin);
      R.check('p2b-ms: deleted with the options; the rule itself is kept (it stops working, as warned)', !rows.some((r) => r.id_ === ids.sel || r.parent === ids.sel || r.id_ === ids.hb) && rows[0].logic_rules.length === 1);
      await admin.evaluate(() => efbUndoEfb());
      await settle();
      rows = await rowsOf(admin);
      R.check('p2b-ms: one undo brings the select, its two options and the block back', rows.some((r) => r.id_ === ids.sel) && rows.filter((r) => r.parent === ids.sel).length === 2 && rows.some((r) => r.id_ === ids.hb));
      const mut = await admin.evaluate(() => window.__mut);
      R.check('p2b-ms: every bulk action fired efb:builder-mutate with source "bulk"', mut.length >= 5 && mut.every((m) => m.source === 'bulk' && m.label), mut.map((m) => m.label));

      // the single delete warns too
      await admin.evaluate((id) => { const i = valj_efb.findIndex((r) => r.id_ === id); show_delete_window_efb(id + '-id', i); }, ids.sel);
      await sleep(700);
      const single = await admin.evaluate(() => { const m = document.querySelector('#settingModalEfb'); return m ? { warn: !!m.querySelector('.efb-bulk-refs'), text: m.innerText.slice(0, 300) } : null; });
      R.check('p2b-ms: the single delete of a field a rule uses shows the same warning', single && single.warn, single);
      await admin.evaluate(() => { if (typeof state_modal_show_efb === 'function') state_modal_show_efb(0); });
      await sleep(400);

      // AutoPilot after bulk actions
      await admin.evaluate(async () => { efbBuilderApi.insertItems(efbBuilderApi.newItems('tel', { label: 'AP phone' })); await efbBuilderApi.render(); });
      await settle();
      h = await hist(admin);
      R.check('p2b-ms: efbBuilderApi after bulk actions: still one "AutoPilot: …" undo entry', /^AutoPilot/.test(h.undoLabel), h);
      R.check('p2b-ms: no horizontal scroll at 1280 px', await noHScroll(admin));
      await admin.context().close();
    } finally { cleanup(); }
  });

  /* ------------------------------------------------------------------ p2b-touch */
  scenario('p2b-touch', 'P2-BUILDER: "Select fields" mode and the compact view on a phone (fa_IR and ar, 375 px, touch)', async ({ adminPage }) => {
    try {
      plan(3);
      const F = form('P2B touch', FIELDS, '', 2);
      made.push(F.form_id);
      for (const loc of ['fa_IR', 'ar']) {
        ctl('locale', loc);
        const admin = await adminPage({ viewport: { width: 375, height: 800 }, hasTouch: true, isMobile: true }, 'admin-' + loc);
        await reopen(admin, F.form_id);
        await admin.evaluate(() => document.getElementById('efbSelectModeBtn').scrollIntoView({ block: 'center' }));
        await admin.tap('#efbSelectModeBtn');
        await sleep(300);
        await admin.tap(sec(F.ids.nm), { position: { x: 40, y: 10 } });
        await sleep(300);
        await admin.tap(sec(F.ids.ta), { position: { x: 40, y: 10 } });
        await sleep(400);
        const st = await admin.evaluate(() => {
          const bar = document.getElementById('efbBulkBar');
          const r = bar.getBoundingClientRect();
          const small = Array.from(bar.querySelectorAll('button, select')).filter((b) => b.offsetParent && (b.getBoundingClientRect().height < 44 || b.getBoundingClientRect().width < 44)).map((b) => b.id);
          return { sel: EfbBulk.selection().length, pressed: document.getElementById('efbSelectModeBtn').getAttribute('aria-pressed'), inside: r.left >= 0 && r.right <= innerWidth && r.bottom <= innerHeight, dir: getComputedStyle(bar).direction, small, panel: document.getElementById('sideBoxEfb').classList.contains('show') };
        });
        R.check(`p2b-touch: ${loc} 375: select mode on, two taps select two fields (no panel), the bar inside the screen, right to left, 44 px targets`, st.sel === 2 && st.pressed === 'true' && st.inside && st.dir === 'rtl' && st.small.length === 0 && !st.panel, st);
        R.check(`p2b-touch: ${loc} 375: no horizontal scroll`, await noHScroll(admin));
        await admin.screenshot({ path: SHOT(`p2b-touch-${loc}-375`) });
        await admin.selectOption('#efbBulkWidth', '50');
        await settle();
        R.check(`p2b-touch: ${loc} 375: a bulk action from the bar works`, (await rowsOf(admin)).filter((r) => String(r.size) === '50').length === 2);
        await admin.evaluate(() => efbUndoEfb());
        await settle();
        await admin.tap('#efbSelectModeBtn');
        await sleep(200);
        await admin.tap('#efbCompactBtn');
        await sleep(500);
        const c = await admin.evaluate(() => Array.from(document.querySelectorAll('#dropZoneEFB .efb-cmp-row')).filter((r) => r.offsetParent).map((r) => ({ h: Math.round(r.getBoundingClientRect().height), w: r.getBoundingClientRect().right <= innerWidth })));
        R.check(`p2b-touch: ${loc} 375: compact rows, one line each, inside the screen`, c.length >= 6 && c.every((x) => x.h <= 56 && x.w), c);
        await admin.screenshot({ path: SHOT(`p2b-compact-${loc}-375`) });
        await admin.tap('#efbCompactBtn');
        await admin.context().close();
      }
    } finally { ctl('locale', 'en_US'); cleanup(); }
  });

  /* ------------------------------------------------------------------ p2b-note */
  scenario('p2b-note', 'P2-BUILDER: the version note (UI and AutoPilot, kept as text, 190 characters) and the compact view (remembered, drop, edit)', async ({ adminPage }) => {
    try {
      plan(3);
      ctl('locale', '');
      const F = form('P2B note', FIELDS.filter((f) => !f.step));
      made.push(F.form_id);
      const admin = await adminPage();
      await reopen(admin, F.form_id);
      const saveNow = async (how) => {
        const w = admin.waitForResponse((r) => /action=update_form_Emsfb/.test(r.request().postData() || ''), { timeout: 20000 }).catch(() => null);
        await how();
        const r = await w;
        const b = r ? await r.json().catch(() => null) : null;
        await sleep(900);
        await admin.evaluate(() => { if (typeof state_modal_show_efb === 'function') state_modal_show_efb(0); });
        await sleep(400);
        return { ok: !!(b && b.data && b.data.success), post: r ? r.request().postData() : '' };
      };
      await admin.evaluate(() => fun_efb_add_el('tel'));
      await settle();
      await admin.click('#efbNoteBtn');
      await admin.waitForSelector('#efbVerNoteTa');
      const note = 'Spring launch <b>Q3</b> & “copy” — نسخه ۲';
      await admin.fill('#efbVerNoteTa', note);
      const cnt = await admin.evaluate(() => document.getElementById('efbVerNoteCount').textContent);
      let s = await saveNow(() => admin.click('#efbVerNoteDlg .btn-primary'));
      let revs = ctl('f15-revs', String(F.form_id));
      const kept = note.replace(/<[^>]*>/g, ''); // the server keeps plain text (sanitize_text_field): tags typed are dropped
      R.check('p2b-note: "Save now with this note" saves; the version keeps the note (plain text)', s.ok && revs.revs[0] && revs.revs[0].note === kept, { s: s.ok, rev: revs.revs[0], cnt });
      R.check('p2b-note: the note is cleared after the save (the dot is gone)', await admin.evaluate(() => efbVersionNoteEfb() === '' && !document.getElementById('efbNoteBtn').classList.contains('efb-bulk-has-note')));
      await admin.click('#efbRevBtn');
      await admin.waitForSelector('#efbRevDlg .efb-pd-revtable tbody tr', { timeout: 10000 });
      const shown = await admin.evaluate((n) => { const d = document.getElementById('efbRevDlg'); return { has: d.innerText.includes(n), b: !!d.querySelector('.efb-pd-revtable b') }; }, kept);
      R.check('p2b-note: Versions shows the note (no markup from what was typed)', shown.has && !shown.b, shown);
      await admin.keyboard.press('Escape');
      await sleep(300);

      await admin.evaluate(() => { efbSetVersionNoteEfb('AP: added the phone field'); fun_efb_add_el('url'); });
      await settle();
      s = await saveNow(() => admin.evaluate(() => saveFormEfb(1)));
      revs = ctl('f15-revs', String(F.form_id));
      R.check('p2b-note: efbSetVersionNoteEfb() (AutoPilot) gives the next version its note', s.ok && revs.revs[0].note === 'AP: added the phone field', revs.revs[0]);
      await admin.evaluate(() => { efbSetVersionNoteEfb('x'.repeat(400)); fun_efb_add_el('text'); });
      await settle();
      s = await saveNow(() => admin.evaluate(() => saveFormEfb(1)));
      revs = ctl('f15-revs', String(F.form_id));
      R.check('p2b-note: a long note is cut to 190 characters (never refused)', s.ok && String(revs.revs[0].note).length === 190, String(revs.revs[0].note).length);
      await admin.evaluate(() => fun_efb_add_el('text'));
      await settle();
      s = await saveNow(() => admin.evaluate(() => saveFormEfb(1)));
      R.check('p2b-note: without a note no rev_note is sent', s.ok && !/rev_note=[^&]/.test(s.post), s.post.match(/rev_note=[^&]*/));

      // compact view
      await admin.click('#efbCompactBtn');
      await sleep(600);
      let c = await admin.evaluate(() => ({ on: document.getElementById('dropZoneEFB').classList.contains('efb-builder-compact'), pressed: document.getElementById('efbCompactBtn').getAttribute('aria-pressed'), rows: Array.from(document.querySelectorAll('#dropZoneEFB .efb-cmp-row')).filter((r) => r.offsetParent).map((r) => ({ h: r.getBoundingClientRect().height, label: r.querySelector('.efb-cmp-label').textContent, req: !!r.querySelector('.efb-cmp-req') })) }));
      R.check('p2b-compact: one line per field (label, type icon; at most 56 px), pressed', c.on && c.pressed === 'true' && c.rows.length >= 6 && c.rows.every((r) => r.h <= 56) && c.rows.some((r) => r.label === 'Full name'), c);
      await admin.screenshot({ path: SHOT('p2b-compact-en-1280') });
      await reopen(admin, F.form_id);
      R.check('p2b-compact: remembered after a reload', await admin.evaluate(() => document.getElementById('dropZoneEFB').classList.contains('efb-builder-compact')));
      const before = await rowsOf(admin);
      await admin.evaluate((id) => {
        const tile = document.getElementById('number');
        const target = document.querySelector(`#dropZoneEFB > section.efbField[data-id="${id}-id"] .efb-cmp-row`);
        const r = target.getBoundingClientRect();
        const dt = new DataTransfer();
        tile.dispatchEvent(new DragEvent('dragstart', { dataTransfer: dt, bubbles: true }));
        const o = { dataTransfer: dt, bubbles: true, cancelable: true, clientX: r.left + 20, clientY: r.bottom - 3 };
        target.dispatchEvent(new DragEvent('dragover', o));
        target.dispatchEvent(new DragEvent('drop', o));
      }, F.ids.nm);
      await settle();
      let after = await rowsOf(admin);
      const added = after.find((r) => r.type === 'number' && !before.some((b) => b.id_ === r.id_));
      const order = after.filter((r, i) => i > 0 && r.type !== 'option').map((r) => r.id_);
      R.check('p2b-compact: a palette tile dropped on a compact row lands right after it', !!added && order.indexOf(added.id_) === order.indexOf(F.ids.nm) + 1, after.filter((r, i) => i > 0 && r.type !== 'option').map((r) => r.type + ':' + r.amount));
      await admin.click(`${sec(F.ids.em)} .efb-cmp-acts button`);
      await admin.waitForFunction(() => document.getElementById('sideBoxEfb').classList.contains('show'), null, { timeout: 8000 });
      R.check('p2b-compact: the row\'s edit button opens the settings panel of that field', await admin.evaluate(() => document.getElementById('sideBoxEfb').classList.contains('show')));
      await admin.evaluate(() => sideMenuEfb(0));
      await admin.click('#efbCompactBtn');
      await sleep(400);
      R.check('p2b-compact: off again shows the full fields', await admin.evaluate(() => !document.getElementById('dropZoneEFB').classList.contains('efb-builder-compact') && !document.querySelector('#dropZoneEFB .efb-cmp-row:not([hidden])')?.offsetParent));
      await admin.context().close();
    } finally { cleanup(); }
  });

  /* ------------------------------------------------------------------ p2b-fav */
  scenario('p2b-fav', 'P2-BUILDER: My fields (add-on AdnFAV, Pro): locked on Free; save a selection (no secret, no payment field), add it to another form (new ids, rule remapped, one undo step), rename, delete', async ({ adminPage }) => {
    const p0 = String(ctl('state').emsfb_pro);
    try {
      ctl('locale', '');
      P2B('fav-off');
      plan(2);
      const F = form('P2B fav source', FIELDS.filter((f) => !f.step).concat([{ key: 'pay', type: 'stripe', name: 'Card' }]));
      made.push(F.form_id);
      const G = form('P2B fav target', [{ key: 'a', type: 'text', name: 'Only field' }, { key: 'b', type: 'text', name: 'Second step', step: 2 }], '', 2);
      made.push(G.form_id);
      let admin = await adminPage();
      await reopen(admin, F.form_id);
      await admin.click('#efbFavTab');
      await admin.waitForSelector('#settingModalEfb.show', { timeout: 8000 }).catch(() => null);
      R.check('p2b-fav: Free: the "My fields" tab opens the upgrade dialog (Pro)', await admin.evaluate(() => !!document.querySelector('#settingModalEfb.show') && /Pro/.test(document.querySelector('#settingModalEfb').innerText)));
      await admin.screenshot({ path: SHOT('p2b-fav-locked-en-1280') });
      await admin.context().close();

      P2B('fav-clear');
      P2B('fav-on');
      admin = await adminPage();
      await reopen(admin, F.form_id);
      R.check('p2b-fav: Pro with the add-on: its builder file is loaded', await admin.evaluate(() => typeof efbFavOpenEfb === 'function' && typeof efbFavSaveSelectionEfb === 'function'));
      await admin.evaluate(([r, id]) => { valj_efb[0].logic_rules = [r]; const em = valj_efb.find((x) => x.id_ === id); em.api_key = 'SECRET-E2E'; em.smsnoti = 1; }, [rule(F.ids), F.ids.em]);
      await admin.evaluate((i) => EfbBulk.select([i.sel, i.ta, i.em, i.pay]), F.ids);
      await sleep(200);
      await admin.click('#efbBulkFav');
      await admin.waitForSelector('#efbFavSaveDlg');
      const sd = await admin.evaluate(() => document.getElementById('efbFavSaveDlg').innerText);
      R.check('p2b-fav: the save dialog counts 3 fields and 1 rule and says what was left out', /3 fields/.test(sd) && /1 rules/.test(sd) && /left out/.test(sd), sd);
      await admin.fill('#efbFavName', 'Support <i>block</i>');
      await admin.click('#efbFavSaveYes');
      await sleep(1500);
      const st = P2B('fav-items');
      const it = st.items[0] || {};
      const em = (it.rows || []).find((r) => r.type === 'email') || {};
      R.check('p2b-fav: stored: plain label, no payment field, no secret-like key, no notification flag, the rule, not autoloaded',
        st.items.length === 1 && it.label === 'Support block' && !(it.rows || []).some((r) => r.type === 'stripe') && !('api_key' in em) && !('smsnoti' in em) && (it.rules || []).length === 1 && st.autoload === false, { label: it.label, em, rules: (it.rules || []).length, autoload: st.autoload });
      await admin.context().close();

      admin = await adminPage();
      await reopen(admin, G.form_id);
      const before = await rowsOf(admin);
      const h0 = (await hist(admin)).size;
      await admin.click('#efbFavTab');
      await admin.waitForSelector('#efbFavDlg .efb-fav-insert', { timeout: 10000 });
      await admin.selectOption('#efbFavStep', '2');
      await admin.screenshot({ path: SHOT('p2b-fav-list-en-1280') });
      await admin.click('#efbFavDlg .efb-fav-insert');
      await settle();
      let rows = await rowsOf(admin);
      const fresh = rows.filter((r, i) => i > 0 && !before.some((b) => b.id_ === r.id_));
      const old = [F.ids.sel, F.ids.ta, F.ids.em, F.ids.o1, F.ids.o2];
      const sel = fresh.find((r) => r.type === 'select');
      const ta = fresh.find((r) => r.type === 'textarea');
      const nr = rows[0].logic_rules && rows[0].logic_rules[rows[0].logic_rules.length - 1];
      R.check('p2b-fav: added to step 2 with new ids (fields and options), selected', fresh.length === 5 && fresh.every((r) => !old.includes(r.id_) && Number(r.step) === 2) && (await admin.evaluate(() => EfbBulk.selection().length)) === 3, fresh.map((r) => r.type + ':' + r.id_ + ':' + r.step));
      R.check('p2b-fav: the rule follows the new ids', !!nr && nr.conditions.items[0].field_id === sel.id_ && nr.actions[0].target === ta.id_, nr);
      const h = await hist(admin);
      R.check('p2b-fav: one undo step', h.size === h0 + 1, h);
      const w = admin.waitForResponse((r) => /action=update_form_Emsfb/.test(r.request().postData() || ''), { timeout: 20000 }).catch(() => null);
      await admin.evaluate(() => saveFormEfb(1));
      const sr = await w;
      const sb = sr ? await sr.json().catch(() => null) : null;
      R.check('p2b-fav: the form saves with the added fields', !!(sb && sb.data && sb.data.success));
      await sleep(800);
      await admin.evaluate(() => { if (typeof state_modal_show_efb === 'function') state_modal_show_efb(0); });
      await reopen(admin, G.form_id);
      rows = await rowsOf(admin);
      R.check('p2b-fav: after a reload the form holds them and the rule', fresh.every((f) => rows.some((r) => r.id_ === f.id_)) && rows[0].logic_rules.some((r) => r.actions && r.actions[0] && r.actions[0].target === ta.id_));
      await admin.click('#efbFavTab');
      await admin.waitForSelector('#efbFavDlg .efb-fav-rename', { timeout: 10000 });
      await admin.click('#efbFavDlg .efb-fav-rename');
      await admin.fill('#efbFavDlg .efb-fav-inline input', 'Support');
      await admin.keyboard.press('Enter');
      await sleep(1500);
      R.check('p2b-fav: rename', P2B('fav-items').items[0].label === 'Support');
      await admin.click('#efbFavDlg .efb-fav-delete');
      await admin.click('#efbFavDlg .efb-fav-inline .btn-danger');
      await sleep(1500);
      R.check('p2b-fav: delete (asked first); the form keeps its fields', P2B('fav-items').items.length === 0 && (await rowsOf(admin)).some((r) => r.id_ === sel.id_));
      await admin.context().close();
    } finally { P2B('fav-clear'); P2B('fav-off'); plan(p0 === 'null' ? 3 : p0); cleanup(); }
  });
};
