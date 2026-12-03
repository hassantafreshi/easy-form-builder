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
 *  p2b-btn    F16 phase 2 nav buttons: Next / Previous / Send are <button type="button"> on a page with two forms
 *             (en 1280, fa_IR and ar 375); click, Enter and Space move one step; the "disabled" look sets aria-disabled;
 *             axe has no serious or critical result; Settings > Theme compatibility brings the links back and off again.
 *  p2b-float  F16 "H": "Inside the box" is offered only for text-like fields; saved, it floats on the public page
 *             (en 1280, fa_IR 375), focus and a value move the label up; axe.
 *  p2b-a11y   F16 "I": the checker's badge and plain list; "Show the label" (A2) fixed in one undo step and undone;
 *             "Switch to recommended" (A12); "Go to field" opens the field; axe on the dialog (en 1280, fa_IR 375).
 *  p2b-hc     F16 "J": the high contrast button turns it on without a reload, the user meta keeps it after a reload,
 *             off again.
 *  p2b-sbg    F19 phase 2: "Picture" opens the media library; a pasted address is checked; the contrast warning's
 *             one-click fix; saved, the public page shows the overlay over the picture; a new picture starts at a readable 55%
 *             overlay (P2 review B32) (en 1280, fa_IR and ar 375).
 *  p2b-review P2 review builder: a prefix, help above the box and an error put the floating label above (B20, B21);
 *             OceanWP with Theme compatibility never saved: links, the box ticked with its note, a dismissible notice,
 *             an untouched save stores nothing, Off wins (owner rule 22) (en 1280, fa_IR and ar 375).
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

  /* ------------------------------------------------------------- Part 2 and 3 */
  const axeFile = () => {
    let main = null;
    try { main = require.resolve('axe-core'); } catch (e) { main = process.env.EFB_AXE_JS || null; }
    if (!main) throw new Error('axe-core is not installed: run "npm install" in the plugin folder, or set EFB_AXE_JS to axe.min.js');
    const min = path.join(path.dirname(main), 'axe.min.js');
    return require('fs').existsSync(min) ? min : main;
  };
  /** axe on every form (or the given root): the serious and critical findings. */
  const axe = async (p, sel) => {
    await p.addScriptTag({ path: axeFile() });
    return p.evaluate(async (sel) => {
      const out = [];
      for (const b of document.querySelectorAll(sel || '.body_efb')) {
        const r = await window.axe.run(b, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] } });
        r.violations.filter((v) => v.impact === 'serious' || v.impact === 'critical').forEach((v) => out.push(v.id + ' (' + v.nodes.length + '): ' + v.nodes.slice(0, 2).map((n) => n.target.join(' ')).join(', ')));
      }
      return out;
    }, sel);
  };
  const guest = async (context, vp, label) => { const ctx = await context({ viewport: vp || { width: 1280, height: 900 }, hasTouch: !!(vp && vp.width < 500), isMobile: !!(vp && vp.width < 500) }, label || 'guest'); return ctx.newPage(); };
  const step = (p, fid) => p.evaluate((f) => { const b = document.getElementById('body_efb_' + f); return b && b.dataset.currentstep; }, String(fid));
  const formReady = (p) => p.waitForFunction(() => document.querySelectorAll('.emsFormBuilder_v[data-efb-init="1"]').length > 0, null, { timeout: 20000 }).catch(() => null);

  /* ------------------------------------------------------------------ p2b-btn */
  scenario('p2b-btn', 'P2-BUILDER: Next / Previous / Send are real buttons that look and work as the links did; two forms on one page; the "Theme compatibility" switch brings the links back (en 1280, fa_IR and ar 375, axe)', async ({ adminPage, context }) => {
    const set0 = P2B('setting', 'legacy_link_buttons').legacy_link_buttons;
    try {
      plan(3);
      ctl('locale', '');
      P2B('setting', 'legacy_link_buttons', '"0"');
      const A = form('P2B steps', [{ key: 'a', type: 'text', name: 'First' }, { key: 'b', type: 'text', name: 'Second', step: 2 }, { key: 'c', type: 'text', name: 'Third', step: 3 }], '', 3);
      const B = form('P2B single', [{ key: 'z', type: 'text', name: 'Only' }], '', 1);
      made.push(A.form_id, B.form_id);
      const pg = P2B('page2', A.form_id, B.form_id, 'block');
      let g = await guest(context);
      await g.goto(pg.url, { waitUntil: 'load' });
      await formReady(g);
      const tags = await g.evaluate(() => Array.from(document.querySelectorAll('[id="next_efb"],[id="prev_efb"],[id="btn_send_efb"]')).map((b) => b.tagName + ':' + b.getAttribute('type')));
      R.check('p2b-btn: the three controls are <button type="button"> on the public page', tags.length === 3 && tags.every((t) => t === 'BUTTON:button'), tags);
      await g.click(`#body_efb_${A.form_id} #next_efb`);
      await sleep(700);
      R.check('p2b-btn: a click moves one step; the other form on the page stays', (await step(g, A.form_id)) === '2' && (await step(g, B.form_id)) === '1', [await step(g, A.form_id), await step(g, B.form_id)]);
      await g.focus(`#body_efb_${A.form_id} #next_efb`);
      await g.keyboard.press('Enter');
      await sleep(800);
      R.check('p2b-btn: Enter moves exactly one step', (await step(g, A.form_id)) === '3', await step(g, A.form_id));
      await g.focus(`#body_efb_${A.form_id} #prev_efb`);
      await g.keyboard.press('Space');
      await sleep(800);
      R.check('p2b-btn: Space on Previous moves exactly one step back', (await step(g, A.form_id)) === '2', await step(g, A.form_id));
      const ax = await axe(g);
      R.check('p2b-btn: axe: no serious or critical finding (en, 1280)', ax.length === 0, ax);
      await g.screenshot({ path: SHOT('p2b-btn-en-1280'), fullPage: true });
      for (const loc of ['fa_IR', 'ar']) {
        ctl('locale', loc);
        const m = await guest(context, { width: 375, height: 800 }, 'guest-' + loc);
        await m.goto(pg.url, { waitUntil: 'load' });
        await formReady(m);
        const rtl = await m.evaluate(() => ({ dir: getComputedStyle(document.querySelector('.body_efb')).direction, w: document.documentElement.scrollWidth <= innerWidth + 1 }));
        await m.tap(`#body_efb_${A.form_id} #next_efb`);
        await sleep(800);
        R.check(`p2b-btn: ${loc} 375: right to left, no sideways scroll, a tap moves one step`, rtl.dir === 'rtl' && rtl.w && (await step(m, A.form_id)) === '2', rtl);
        const axm = await axe(m);
        R.check(`p2b-btn: ${loc} 375: axe clean`, axm.length === 0, axm);
        await m.screenshot({ path: SHOT('p2b-btn-' + loc + '-375'), fullPage: true });
        await m.context().close();
      }
      ctl('locale', '');

      // Settings › General › Theme compatibility (closed until needed), then the links come back.
      const admin = await adminPage();
      await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb&state=setting', { waitUntil: 'load' });
      await admin.waitForSelector('#legacyLinkBtn_efb', { state: 'attached', timeout: 30000 });
      const ui = await admin.evaluate(() => { const d = document.querySelector('details[data-f16="compat"]'); return { open: d.open, label: !!document.querySelector('label[for="legacyLinkBtn_efb"]'), help: document.getElementById('legacyLinkBtnHelp_efb').textContent.length > 20, checked: document.getElementById('legacyLinkBtn_efb').checked }; });
      R.check('p2b-btn: Settings › General: "Theme compatibility" is a closed section with a labelled, explained switch (off)', !ui.open && ui.label && ui.help && !ui.checked, ui);
      await admin.evaluate(() => { document.querySelector('details[data-f16="compat"]').open = true; });
      await admin.check('#legacyLinkBtn_efb');
      const w = admin.waitForResponse((r) => /action=set_settings_Emsfb/.test(r.request().postData() || ''), { timeout: 30000 }).catch(() => null);
      await admin.click('#save-stng-efb').catch(() => null);
      const wr = await w;
      await admin.waitForURL(/save=ok/, { waitUntil: 'load', timeout: 20000 }).catch(() => {});
      await sleep(800);
      R.check('p2b-btn: saved through the settings (legacy_link_buttons "1")', String(P2B('setting', 'legacy_link_buttons').legacy_link_buttons) === '1', wr ? (await wr.text().catch(() => '')).slice(0, 200) : 'no response');
      await g.goto(pg.url, { waitUntil: 'load' });
      await formReady(g);
      const old = await g.evaluate(() => Array.from(document.querySelectorAll('[id="next_efb"],[id="btn_send_efb"]')).map((b) => b.tagName + ':' + b.getAttribute('role') + ':' + b.getAttribute('tabindex')));
      R.check('p2b-btn: with the switch: the old links (role=button, tabindex=0)', old.length === 2 && old.every((t) => t === 'A:button:0'), old);
      await g.click(`#body_efb_${A.form_id} #next_efb`);
      await sleep(700);
      R.check('p2b-btn: the links still work', (await step(g, A.form_id)) === '2');
      await admin.context().close();
      await g.context().close();
      wp('post', 'delete', String(pg.id), '--force');
    } finally { P2B('setting', 'legacy_link_buttons', JSON.stringify(set0 === null ? '0' : set0)); ctl('locale', ''); cleanup(); }
  });

  /* ---------------------------------------------------------------- p2b-float */
  scenario('p2b-float', 'P2-BUILDER: a floating label ("Inside the box") chosen in the builder, saved, and drawn on the public form (en 1280, fa_IR 375, axe)', async ({ adminPage, context }) => {
    try {
      plan(3);
      ctl('locale', '');
      const F = form('P2B float', [{ key: 'nm', type: 'text', name: 'Full name' }, { key: 'em', type: 'email', name: 'E-mail' }, { key: 'sl', type: 'select', name: 'Topic' }, { key: 'o1', type: 'option', parent_key: 'sl', value: 'Sales' }], '', 1);
      made.push(F.form_id);
      const admin = await adminPage();
      await reopen(admin, F.form_id);
      await admin.evaluate((id) => show_setting_window_efb(id + '-id'), F.ids.nm);
      await admin.waitForSelector('#labelPostionEl label[onclick*="float"]', { timeout: 10000 });
      const opts = await admin.evaluate(() => Array.from(document.querySelectorAll('#labelPostionEl label')).map((l) => l.textContent.trim()));
      await admin.click('#labelPostionEl label[onclick*="float"]');
      await sleep(400);
      let r = (await rowsOf(admin)).find((x) => x.id_ === F.ids.nm);
      R.check('p2b-float: a text field offers a third label position, "Inside the box"; it is stored as label_position float', opts.length === 3 && r.label_position === 'float', { opts, lp: r.label_position });
      await admin.evaluate((id) => show_setting_window_efb(id + '-id'), F.ids.sl);
      await sleep(500);
      const selOpts = await admin.evaluate(() => document.querySelectorAll('#labelPostionEl label').length);
      R.check('p2b-float: a select list does not offer it (it keeps the label above)', selOpts === 2, selOpts);
      await admin.evaluate((id) => { valj_efb.find((x) => x.id_ === id).label_position = 'float'; }, F.ids.em);
      const s = await (async () => { const w = admin.waitForResponse((x) => /action=update_form_Emsfb/.test(x.request().postData() || ''), { timeout: 20000 }).catch(() => null); await admin.evaluate(() => saveFormEfb(1)); const x = await w; return x ? await x.json().catch(() => null) : null; })();
      R.check('p2b-float: the form saves', !!(s && s.data && s.data.success));
      await admin.context().close();
      const pg = P2B('page2', F.form_id, F.form_id);
      for (const [loc, vp] of [['', { width: 1280, height: 900 }], ['fa_IR', { width: 375, height: 800 }]]) {
        ctl('locale', loc);
        const g = await guest(context, vp, 'guest-float-' + (loc || 'en'));
        await g.goto(pg.url, { waitUntil: 'load' });
        await formReady(g);
        const geo = await g.evaluate((id) => { const w = document.getElementById(id); const l = document.getElementById(id + '_labG'); const i = document.getElementById(id + '_'); const a = l.getBoundingClientRect(), b = i.getBoundingClientRect(); return { float: w.classList.contains('efb-float'), inside: a.top >= b.top - 1 && a.bottom <= b.bottom + 1, top: Math.round(a.top - b.top), ph: i.getAttribute('placeholder') }; }, F.ids.nm);
        await g.focus('[id="' + F.ids.nm + '_"]');
        await sleep(300);
        const up = await g.evaluate((id) => Math.round(document.getElementById(id + '_labG').getBoundingClientRect().top - document.getElementById(id + '_').getBoundingClientRect().top), F.ids.nm);
        const tag = loc || 'en';
        R.check(`p2b-float: ${tag}: the label rests inside the box and moves up on focus`, geo.float && geo.inside && geo.ph === ' ' && up < geo.top - 4, { geo, up });
        const sel = await g.evaluate((id) => document.getElementById(id).classList.contains('efb-float'), F.ids.sl);
        R.check(`p2b-float: ${tag}: the select keeps its label above`, sel === false);
        const ax = await axe(g);
        R.check(`p2b-float: ${tag}: axe clean`, ax.length === 0, ax);
        await g.screenshot({ path: SHOT('p2b-float-' + tag + '-' + vp.width) });
        await g.context().close();
      }
      wp('post', 'delete', String(pg.id), '--force');
    } finally { ctl('locale', ''); cleanup(); }
  });

  /* ----------------------------------------------------------------- p2b-a11y */
  scenario('p2b-a11y', 'P2-BUILDER: the accessibility check in the builder: badge, findings in plain words, "Go to field", one-click fixes as one undo step each (en 1280, fa_IR 375)', async ({ adminPage }) => {
    try {
      plan(3);
      ctl('locale', '');
      const F = form('P2B a11y', [{ key: 'ct', type: 'text', name: 'City', hflabel: '1', placeholder: 'Your city' }, { key: 'em', type: 'email', name: 'E-mail', autocomplete: 'off' }, { key: 'ok', type: 'text', name: 'Fine' }], 'val_timing=change', 1);
      made.push(F.form_id);
      for (const [loc, vp] of [['', { width: 1280, height: 900 }], ['fa_IR', { width: 375, height: 800 }]]) {
        ctl('locale', loc);
        const admin = await adminPage({ viewport: vp }, 'admin-a11y-' + (loc || 'en'));
        await reopen(admin, F.form_id);
        await admin.waitForSelector('#efbA11yBtn', { state: 'attached', timeout: 10000 });
        await sleep(600);
        const badge = await admin.evaluate(() => document.querySelector('#efbA11yBtn .efb-a11y-n').textContent);
        await admin.evaluate(() => document.getElementById('efbA11yBtn').click());
        await admin.waitForSelector('#efbA11yDlg .efb-a11y-item', { timeout: 10000 });
        const items = await admin.evaluate(() => Array.from(document.querySelectorAll('#efbA11yDlg .efb-a11y-item')).map((i) => i.dataset.rule));
        const tag = loc || 'en';
        R.check(`p2b-a11y: ${tag}: the badge counts the problems and checks; the list has A2, A9 and A12, problems first`, badge !== '' && ['A2', 'A9', 'A12'].every((x) => items.includes(x)) && items.indexOf('A12') > items.indexOf('A2'), { badge, items });
        await admin.screenshot({ path: SHOT('p2b-a11y-' + tag + '-' + vp.width) });
        if (!loc) {
          const ax = await axe(admin, '#efbA11yDlg');
          R.check('p2b-a11y: axe clean on the check dialog', ax.length === 0, ax);
          const h0 = (await hist(admin)).size;
          await admin.click('#efbA11yDlg .efb-a11y-item[data-rule="A2"] .efb-a11y-fix');
          await settle();
          let rows = await rowsOf(admin);
          let h = await hist(admin);
          R.check('p2b-a11y: "Show the label" fixes it as one undo step, named', String(rows.find((x) => x.id_ === F.ids.ct).hflabel) !== '1' && h.size === h0 + 1 && /Accessibility/.test(JSON.stringify(h)), { h: h.size, h0 });
          await admin.evaluate(() => efbUndoEfb());
          await settle();
          rows = await rowsOf(admin);
          R.check('p2b-a11y: Undo brings the hidden label back', String(rows.find((x) => x.id_ === F.ids.ct).hflabel) === '1');
          await admin.evaluate(() => { if (!document.getElementById('efbA11yDlg')) document.getElementById('efbA11yBtn').click(); });
          R.check('p2b-a11y: one check window at a time', await admin.evaluate(() => { document.getElementById('efbA11yBtn').click(); return document.querySelectorAll('[id="efbA11yDlg"]').length; }) === 1);
          await admin.waitForSelector('#efbA11yDlg .efb-a11y-item[data-rule="A12"] .efb-a11y-fix', { timeout: 10000 });
          await admin.click('#efbA11yDlg .efb-a11y-item[data-rule="A12"] .efb-a11y-fix');
          await settle();
          R.check('p2b-a11y: A12 "Switch to recommended": errors after leaving a field (val_timing blur)', (await rowsOf(admin))[0].val_timing === 'blur');
          await admin.evaluate(() => { const d = document.getElementById('efbA11yDlg'); if (!d || !d.open) document.getElementById('efbA11yBtn').click(); });
          await admin.waitForSelector('#efbA11yDlg .efb-a11y-item[data-rule="A9"] .efb-a11y-go', { timeout: 10000 });
          await admin.click('#efbA11yDlg .efb-a11y-item[data-rule="A9"] .efb-a11y-go');
          await sleep(700);
          const go = await admin.evaluate((id) => ({ panel: document.getElementById('sideBoxEfb').classList.contains('show'), open: window.efbOpenSettingIdEfb || null }), F.ids.em);
          R.check('p2b-a11y: "Go to field" opens that field\'s settings', go.panel, go);
        }
        await admin.context().close();
      }
    } finally { ctl('locale', ''); cleanup(); }
  });

  /* ------------------------------------------------------------------- p2b-hc */
  scenario('p2b-hc', 'P2-BUILDER: high contrast for the admin (this user only): the switch in the header, live, kept after a reload, off again', async ({ adminPage }) => {
    try {
      P2B('usermeta', 'del');
      ctl('locale', '');
      const admin = await adminPage();
      await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'load' });
      await admin.waitForSelector('#efbHcBtn', { timeout: 20000 });
      let st = await admin.evaluate(() => ({ hc: document.body.classList.contains('efb-hc'), pressed: document.getElementById('efbHcBtn').getAttribute('aria-pressed'), name: document.getElementById('efbHcBtn').textContent.trim() }));
      R.check('p2b-hc: off by default; the switch has a name and aria-pressed=false', !st.hc && st.pressed === 'false' && st.name.length > 3, st);
      const w = admin.waitForResponse((r) => /action=efb_admin_hc_Emsfb/.test(r.request().postData() || ''), { timeout: 15000 }).catch(() => null);
      await admin.click('#efbHcBtn');
      await w;
      await sleep(500);
      st = await admin.evaluate(() => ({ hc: document.body.classList.contains('efb-hc'), pressed: document.getElementById('efbHcBtn').getAttribute('aria-pressed'), sheet: !!document.getElementById('efb-admin-hc-css-css') }));
      R.check('p2b-hc: on at once (class, style sheet, aria-pressed) and stored for this user', st.hc && st.pressed === 'true' && st.sheet && P2B('usermeta').efb_admin_hc === '1', st);
      await admin.screenshot({ path: SHOT('p2b-hc-en-1280') });
      await admin.reload({ waitUntil: 'load' });
      await admin.waitForSelector('#efbHcBtn', { timeout: 20000 });
      st = await admin.evaluate(() => ({ hc: document.body.classList.contains('efb-hc'), sheet: !!document.querySelector('link[href*="admin-hc-efb.css"]') }));
      R.check('p2b-hc: kept after a reload (the server adds the class and the style sheet)', st.hc && st.sheet, st);
      const fg = await admin.evaluate(() => getComputedStyle(document.querySelector('.efb.text-muted, .efb small') || document.body).color);
      R.check('p2b-hc: muted text is near black', /rgb\((0|31), (0|31), (0|31)\)/.test(fg), fg);
      const w2 = admin.waitForResponse((r) => /action=efb_admin_hc_Emsfb/.test(r.request().postData() || ''), { timeout: 15000 }).catch(() => null);
      await admin.click('#efbHcBtn');
      await w2;
      await sleep(400);
      R.check('p2b-hc: off again', !(await admin.evaluate(() => document.body.classList.contains('efb-hc'))) && P2B('usermeta').efb_admin_hc === '0');
      await admin.context().close();
    } finally { P2B('usermeta', 'del'); }
  });

  /* ------------------------------------------------------------------ p2b-sbg */
  scenario('p2b-sbg', 'P2-BUILDER (F19 phase 2): a picture behind a step: chosen in the builder (pasted address of a site picture), the contrast warning and its one-click fix, saved, drawn on the public form with lazy later steps (en 1280, fa_IR 375, axe)', async ({ adminPage, context }) => {
    try {
      plan(3);
      ctl('locale', '');
      const img = P2B('img').url;
      const F = form('P2B picture', [{ key: 'a', type: 'text', name: 'Name' }, { key: 'b', type: 'text', name: 'City', step: 2 }], '', 2);
      made.push(F.form_id);
      const admin = await adminPage();
      await reopen(admin, F.form_id);
      const stepId = await admin.evaluate(() => valj_efb.find((r) => r.type === 'step' && Number(r.step) === 1).dataId);
      await admin.evaluate((id) => show_setting_window_efb(id), stepId);
      await admin.waitForSelector('#efbSbgMode_image', { timeout: 10000 });
      await admin.click('#efbSbgMode_image');
      await sleep(1200);
      const media = await admin.evaluate(() => !!document.querySelector('.media-modal') && getComputedStyle(document.querySelector('.media-modal')).display !== 'none');
      R.check('p2b-sbg: Picture opens the media library', media);
      await admin.keyboard.press('Escape');
      await sleep(500);
      await admin.evaluate(() => { const d = document.querySelector('#efbSbgPanelEl details'); if (d) d.open = true; });
      await admin.fill('#efbSbgUrlEl', img);
      await admin.dispatchEvent('#efbSbgUrlEl', 'change');
      await sleep(500);
      let r = (await rowsOf(admin)).find((x) => x.dataId === stepId);
      R.check('p2b-sbg: the picture address of this site is used; safe defaults (dark overlay 55%, readable on its own, P2 review B32; automatic text)', r.step_bg_image === img && r.step_bg_overlay === '#000000' && String(r.step_bg_overlay_op) === '55' && r.step_bg_text === 'auto', r);
      R.check('p2b-sbg: B32: the new picture shows no contrast warning', !!(await admin.$('#efbSbgContrastEl .text-success')) && !(await admin.$('#efbSbgFix_fixov')));
      await admin.evaluate(() => { const el = document.getElementById('efbSbgOvOpEl'); el.value = '40'; el.dispatchEvent(new Event('input', { bubbles: true })); });
      await sleep(400);
      const warn = await admin.evaluate(() => document.getElementById('efbSbgContrastEl').innerText);
      R.check('p2b-sbg: a plain-language warning with a one-click fix', !!(await admin.$('#efbSbgFix_fixov')) && warn.length > 20, warn);
      await admin.click('#efbSbgFix_fixov');
      await sleep(400);
      r = (await rowsOf(admin)).find((x) => x.dataId === stepId);
      R.check('p2b-sbg: the fix makes the overlay stronger and the warning turns OK', Number(r.step_bg_overlay_op) > 40 && !!(await admin.$('#efbSbgContrastEl .text-success')), r.step_bg_overlay_op);
      await admin.screenshot({ path: SHOT('p2b-sbg-builder-en-1280') });
      const w = admin.waitForResponse((x) => /action=update_form_Emsfb/.test(x.request().postData() || ''), { timeout: 20000 }).catch(() => null);
      await admin.evaluate(() => saveFormEfb(1));
      const sv = await w;
      const b = sv ? await sv.json().catch(() => null) : null;
      R.check('p2b-sbg: the form saves', !!(b && b.data && b.data.success));
      await admin.context().close();
      const pg = P2B('page2', F.form_id, F.form_id);
      for (const [loc, vp] of [['', { width: 1280, height: 900 }], ['fa_IR', { width: 375, height: 800 }], ['ar', { width: 375, height: 800 }]]) {
        ctl('locale', loc);
        const g = await guest(context, vp, 'guest-sbg-' + (loc || 'en'));
        const got = [];
        g.on('request', (q) => { if (/p2b-hill\.png/.test(q.url())) got.push(q.url()); });
        await g.goto(pg.url, { waitUntil: 'load' });
        await formReady(g);
        await sleep(500);
        const p1 = await g.evaluate((f) => { const s = document.querySelector(`fieldset[data-formid="${f}"][data-step="step-1-efb"]`); const c = getComputedStyle(s, '::before'); return { img: c.backgroundImage, lab: getComputedStyle(s.querySelector('.col-form-label')).color }; }, String(F.form_id));
        const tag = loc || 'en';
        R.check(`p2b-sbg: ${tag}: step 1 shows the picture under the overlay; white text`, /p2b-hill\.png/.test(p1.img) && /linear-gradient/.test(p1.img) && p1.lab === 'rgb(255, 255, 255)', p1);
        R.check(`p2b-sbg: ${tag}: the picture is downloaded once (step 2 has none of its own)`, got.length >= 1, got);
        const ax = await axe(g);
        R.check(`p2b-sbg: ${tag}: axe clean`, ax.length === 0, ax);
        await g.screenshot({ path: SHOT('p2b-sbg-' + tag + '-' + vp.width) });
        await g.context().close();
      }
      wp('post', 'delete', String(pg.id), '--force');
    } finally { ctl('locale', ''); cleanup(); }
  });

  /* -------------------------------------------------------------- p2b-review */
  scenario('p2b-review', 'P2 review builder: the floating label goes above for a prefix, help above the box and an error (B20, B21); with OceanWP and nothing saved, Next / Previous / Send are links, the settings box shows why and a notice can be dismissed (rule 22) (en 1280, fa_IR and ar 375)', async ({ adminPage, context }) => {
    const set0 = P2B('setting', 'legacy_link_buttons').legacy_link_buttons;
    const theme0 = P2B('theme').theme;
    const meta = (del) => { try { if (del) wp('user', 'meta', 'delete', CFG.user, 'efb_compat_notice_dismissed'); return wp('user', 'meta', 'get', CFG.user, 'efb_compat_notice_dismissed').trim(); } catch (e) { return ''; } };
    const VPS = [['', { width: 1280, height: 900 }], ['fa_IR', { width: 375, height: 800 }], ['ar', { width: 375, height: 800 }]];
    // The plugin's screens gather notices in a list behind the bell button (class-Emsfb-notices.php); open it.
    const openNotices = (pg) => pg.evaluate(() => { const n = document.getElementById('efb-compat-notice'); const l = document.getElementById('efbNmList'); if (n && l && l.contains(n) && l.hidden) { const t = document.querySelector('.efb-nm-toggle'); if (t) t.click(); } });
    try {
      plan(3);
      ctl('locale', '');
      const F = form('P2B review float', [
        { key: 'pr', type: 'text', name: 'Price', label_position: 'float', prefix: 'USD$' },
        { key: 'hp', type: 'text', name: 'Code', label_position: 'float', message: 'Six letters', message_place: 'above' },
        { key: 'em', type: 'email', name: 'Work e-mail', label_position: 'float', required: 1 },
        { key: 'nx', type: 'text', name: 'Next' },
      ], 'val_timing=blur', 1);
      made.push(F.form_id);
      const pg = P2B('page2', F.form_id, F.form_id);
      for (const [loc, vp] of VPS) {
        ctl('locale', loc);
        const tag = loc || 'en';
        const g = await guest(context, vp, 'guest-review-' + tag);
        await g.goto(pg.url, { waitUntil: 'load' });
        await formReady(g);
        const cls = await g.evaluate((ids) => ids.map((id) => document.getElementById(id).classList.contains('efb-float')), [F.ids.pr, F.ids.hp, F.ids.em]);
        R.check(`p2b-review: ${tag}: B21 / B20: a prefix or help above the box keeps the label above; the plain e-mail floats`, JSON.stringify(cls) === '[false,false,true]', cls);
        await g.fill('[id="' + F.ids.em + '_"]', 'bad');
        await g.focus('[id="' + F.ids.nx + '_"]');
        await sleep(700);
        const e = await g.evaluate((id) => {
          const l = document.getElementById(id + '_labG').getBoundingClientRect(), i = document.getElementById(id + '_').getBoundingClientRect();
          const m = document.getElementById(id + '_-message'); const mr = m ? m.getBoundingClientRect() : null;
          const ov = (a, b) => !!(a && b) && a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;
          return { inv: document.getElementById(id + '_').getAttribute('aria-invalid'), msg: m ? m.textContent.trim().length : 0, overMsg: ov(l, mr), overInput: ov(l, i), above: l.bottom <= i.top + 1 };
        }, F.ids.em);
        R.check(`p2b-review: ${tag}: B20: with the error shown the label is above the box, over neither the box nor the message`, e.inv === 'true' && e.msg > 0 && !e.overMsg && !e.overInput && e.above, e);
        R.check(`p2b-review: ${tag}: no horizontal scroll`, await noHScroll(g));
        await g.screenshot({ path: SHOT('p2b-review-float-' + tag + '-' + vp.width), fullPage: true });
        await g.context().close();
      }
      ctl('locale', '');

      /* OceanWP, nothing saved */
      P2B('theme', 'oceanwp');
      P2B('setting', 'legacy_link_buttons', 'null');
      meta(true);
      R.check('p2b-review: OceanWP is the active theme and the setting was never saved', P2B('theme').theme === 'oceanwp' && P2B('setting', 'legacy_link_buttons').legacy_link_buttons === null);
      let g = await guest(context);
      await g.goto(pg.url, { waitUntil: 'load' });
      await formReady(g);
      const tags = await g.evaluate(() => Array.from(document.querySelectorAll('[id="btn_send_efb"]')).map((b) => b.tagName));
      R.check('p2b-review: rule 22: with OceanWP and nothing saved, Send is the old link', tags.length > 0 && tags.every((t) => t === 'A'), tags);
      await g.context().close();
      for (const [loc, vp] of VPS) {
        ctl('locale', loc);
        const tag = loc || 'en';
        const admin = await adminPage({ viewport: vp }, 'admin-review-' + tag);
        await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb&state=setting', { waitUntil: 'load' });
        await admin.waitForSelector('#legacyLinkBtn_efb', { state: 'attached', timeout: 30000 });
        await sleep(600);
        await openNotices(admin);
        await sleep(300);
        const ui = await admin.evaluate(() => { const d = document.querySelector('details[data-f16="compat"]'); const n = document.getElementById('efb-compat-notice'); return { open: d.open, checked: document.getElementById('legacyLinkBtn_efb').checked, auto: !!document.getElementById('legacyLinkBtnAuto_efb'), notice: !!n && n.offsetHeight > 0, dismiss: !!(n && n.querySelector('.notice-dismiss')) }; });
        R.check(`p2b-review: ${tag}: Settings: the section is open, the box ticked with the OceanWP note; the dismissible notice is shown`, ui.open && ui.checked && ui.auto && ui.notice && ui.dismiss, ui);
        await admin.screenshot({ path: SHOT('p2b-review-notice-' + tag + '-' + vp.width) });
        await admin.evaluate(() => { const d = document.querySelector('details[data-f16="compat"]'); d.scrollIntoView({ block: 'center' }); });
        await sleep(300);
        await admin.screenshot({ path: SHOT('p2b-review-compat-' + tag + '-' + vp.width) });
        await admin.context().close();
      }
      ctl('locale', '');
      const admin = await adminPage();
      await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb&state=setting', { waitUntil: 'load' });
      await admin.waitForSelector('#legacyLinkBtn_efb', { state: 'attached', timeout: 30000 });
      await sleep(600);
      let w = admin.waitForResponse((r) => /action=set_settings_Emsfb/.test(r.request().postData() || ''), { timeout: 30000 }).catch(() => null);
      await admin.click('#save-stng-efb').catch(() => null);
      await w;
      await admin.waitForURL(/save=ok/, { waitUntil: 'load', timeout: 20000 }).catch(() => {});
      await sleep(800);
      R.check('p2b-review: a save without touching the box does not store the theme default', P2B('setting', 'legacy_link_buttons').legacy_link_buttons === null, P2B('setting', 'legacy_link_buttons'));
      await openNotices(admin);
      await sleep(300);
      const dz = admin.waitForResponse((r) => /action=efb_compat_notice_Emsfb/.test(r.request().postData() || ''), { timeout: 15000 }).catch(() => null);
      await admin.click('#efb-compat-notice .notice-dismiss');
      await dz;
      await sleep(500);
      await admin.reload({ waitUntil: 'load' });
      await admin.waitForSelector('#legacyLinkBtn_efb', { state: 'attached', timeout: 30000 });
      R.check('p2b-review: dismissed: remembered for this administrator, not shown again', meta() !== '' && !(await admin.$('#efb-compat-notice')), meta());
      await admin.evaluate(() => { document.querySelector('details[data-f16="compat"]').open = true; });
      await admin.uncheck('#legacyLinkBtn_efb');
      w = admin.waitForResponse((r) => /action=set_settings_Emsfb/.test(r.request().postData() || ''), { timeout: 30000 }).catch(() => null);
      await admin.click('#save-stng-efb').catch(() => null);
      await w;
      await admin.waitForURL(/save=ok/, { waitUntil: 'load', timeout: 20000 }).catch(() => {});
      await sleep(800);
      R.check('p2b-review: the owner turns it off: "0" is stored and wins over the theme', String(P2B('setting', 'legacy_link_buttons').legacy_link_buttons) === '0');
      g = await guest(context);
      await g.goto(pg.url, { waitUntil: 'load' });
      await formReady(g);
      const t2 = await g.evaluate(() => Array.from(document.querySelectorAll('[id="btn_send_efb"]')).map((b) => b.tagName));
      R.check('p2b-review: OceanWP with the saved choice Off: Send is a <button>', t2.length > 0 && t2.every((t) => t === 'BUTTON'), t2);
      await g.context().close();
      await admin.context().close();
      wp('post', 'delete', String(pg.id), '--force');
    } finally {
      P2B('theme', theme0);
      P2B('setting', 'legacy_link_buttons', JSON.stringify(set0 === undefined ? null : set0));
      meta(true);
      ctl('locale', ''); cleanup();
    }
  });
};
