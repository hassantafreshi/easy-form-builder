/**
 * P2 review of the builder, the page part of builder-bulk-efb.js on the real builder canvas (Chromium):
 *  B5  the compact row has no Delete for a login form's fixed fields, and a bulk delete keeps them with a note;
 *  B6  a version note does not follow into the next form opened in the same page;
 *  B7  in select mode the compact row's Edit / Duplicate / Delete buttons work (they do not toggle the selection);
 *  B8  bulk width in the Mobile view sets the phone width (mobile_size), not the desktop one;
 *  B9  a bulk delete that removes the last gateway turns the saved form type into 'form' as well;
 *  B11 a selected field says "Selected" to a screen reader (aria-describedby).
 *
 *   node tests/test-p2-review-builder-page-browser.js     (EFB_BULK_JS=<file> runs it against another copy)
 */
'use strict';
const path = require('path');
const { openBuilder, makeChecker, blankForm, ROOT } = require('./ap-builder-harness.js');

const BULK = process.env.EFB_BULK_JS ? path.relative(ROOT, path.resolve(process.env.EFB_BULK_JS)) : 'includes/admin/assets/js/builder-bulk-efb.js';
const c = makeChecker();

(async () => {
  const h = await openBuilder({ builder: true, form: blankForm(), pro: 1, scripts: ['includes/admin/assets/js/productivity-efb.js', BULK] });
  const { page } = h;
  await page.addStyleTag({ path: path.join(ROOT, 'includes/admin/assets/css/productivity-efb.css') });
  await page.evaluate(() => editFormEfb());
  await page.waitForTimeout(400);

  /** A fresh form of the given type with these palette items; returns the new rows' ids. */
  const build = (type, items, ids) => page.evaluate(async ({ type, items, ids }) => {
    valj_efb = valj_efb.slice(0, 2);
    valj_efb[0].type = type;
    form_type_emsFormBuilder = type;
    const out = [];
    for (let i = 0; i < items.length; i++) {
      const rows = efbBuilderApi.newItems(items[i]);
      if (ids && ids[i]) { const old = rows[0].id_; rows.forEach((r) => { if (r.id_ === old) { r.id_ = ids[i]; r.dataId = ids[i] + '-id'; } if (r.parent === old) r.parent = ids[i]; }); }
      out.push(efbBuilderApi.insertItems(rows).ids[0]);
    }
    await efbBuilderApi.render();
    EfbBulk.onBuilt();
    return out;
  }, { type, items, ids });

  /* B5: a login form's fixed fields */
  const [em, pw, other] = await build('login', ['email', 'password', 'text'], ['emaillogin', 'passwordlogin', null]);
  await page.waitForTimeout(300);
  if (!(await page.evaluate(() => EfbBulk.compactOn()))) await page.evaluate(() => EfbBulk.toggleCompact());
  await page.waitForTimeout(300);
  const trash = await page.evaluate((ids) => ids.map((id) => { const s = document.querySelector(`#dropZoneEFB section[data-id="${id}-id"] .efb-cmp-acts`); return s ? s.querySelectorAll('button').length : -1; }), [em, pw, other]);
  c.check('B5: compact view: the login e-mail and password rows have no Delete (2 buttons), another field has 3', JSON.stringify(trash) === JSON.stringify([2, 2, 3]), trash);
  await page.evaluate((ids) => { EfbBulk.select(ids); EfbBulk.askDelete(); }, [em, other]);
  await page.waitForSelector('#efbBulkDelDlg', { timeout: 4000 }).catch(() => null);
  const dlg = await page.evaluate(() => { const d = document.getElementById('efbBulkDelDlg'); return d ? { names: [...d.querySelectorAll('.efb-bulk-names li')].length, kept: !!d.querySelector('.efb-bulk-kept') } : null; });
  c.check('B5: bulk delete of the e-mail and another field asks about one field and says the e-mail stays', !!dlg && dlg.names === 1 && dlg.kept, dlg);
  await page.evaluate(() => { const b = document.getElementById('efbBulkDelYes'); if (b) b.click(); });
  await page.waitForTimeout(900);
  const left = await page.evaluate(() => valj_efb.slice(1).map((r) => r.id_));
  c.check('B5: after Delete the e-mail and password are still in the form, the other field is gone', left.includes('emaillogin') && left.includes('passwordlogin') && !left.includes(other), left);

  /* B11 and B7 */
  const [t1, t2] = await build('form', ['text', 'text']);
  await page.waitForTimeout(300);
  await page.evaluate((id) => EfbBulk.select([id]), t1);
  const desc = await page.evaluate((id) => { const s = document.querySelector(`#dropZoneEFB section[data-id="${id}-id"]`); const d = (s.getAttribute('aria-describedby') || '').split(/\s+/); const t = document.getElementById('efbMsSelTxt'); return { has: d.includes('efbMsSelTxt'), text: t ? t.textContent : null }; }, t1);
  c.check('B11: the selected field is described as "Selected"', desc.has && /Selected|msSelected/.test(String(desc.text)), desc);
  await page.evaluate(() => EfbBulk.clear());
  const undesc = await page.evaluate((id) => (document.querySelector(`#dropZoneEFB section[data-id="${id}-id"]`).getAttribute('aria-describedby') || '').includes('efbMsSelTxt'), t1);
  c.check('B11: cleared, the description goes', undesc === false, undesc);

  await page.evaluate(() => { window.__opened = []; const o = window.show_setting_window_efb; window.show_setting_window_efb = function (id) { window.__opened.push(id); return o && o.apply(this, arguments); }; EfbBulk.setSelectMode(true); });
  await page.waitForTimeout(200);
  await page.evaluate((id) => { const b = document.querySelector(`#dropZoneEFB section[data-id="${id}-id"] .efb-cmp-acts button`); b.click(); }, t2);
  await page.waitForTimeout(300);
  const s7 = await page.evaluate(() => ({ opened: window.__opened.slice(), sel: EfbBulk.selection() }));
  c.check('B7: select mode: the compact row\'s Edit opens the field\'s settings and selects nothing', s7.opened.length === 1 && s7.sel.length === 0, s7);
  await page.evaluate(() => { EfbBulk.setSelectMode(false); if (typeof sideMenuEfb === 'function') sideMenuEfb(0); });

  /* B8 */
  await page.evaluate((id) => { window.currentViewEfb = 'mobile'; try { currentViewEfb = 'mobile'; } catch (e) {} window.efbHasMobileProAccessEfb = () => true; EfbBulk.select([id]); return EfbBulk.act('width', '50'); }, t1);
  await page.waitForTimeout(700);
  const w = await page.evaluate((id) => { const r = valj_efb.find((x) => x.id_ === id); return { size: r.size, mobile: r.mobile_size }; }, t1);
  c.check('B8: Mobile view: bulk width sets the phone width, the desktop width stays', String(w.mobile) === '50' && String(w.size) !== '50', w);
  await page.evaluate(() => { try { currentViewEfb = 'desktop'; } catch (e) {} window.currentViewEfb = 'desktop'; });

  /* B9 */
  const pay = await page.evaluate(() => { try { addons_emsFormBuilder = Object.assign({}, typeof addons_emsFormBuilder === 'object' ? addons_emsFormBuilder : {}, { AdnSPF: 1 }); return efbBuilderApi.newItems('stripe').length > 0; } catch (e) { return false; } });
  if (pay) {
    const [st] = await build('payment', ['stripe', 'text']);
    await page.waitForTimeout(300);
    await page.evaluate((id) => { EfbBulk.select([id]); return EfbBulk.act('del'); }, st);
    await page.waitForTimeout(900);
    const ft = await page.evaluate(() => ({ row0: valj_efb[0].type, saved: form_type_emsFormBuilder }));
    c.check('B9: the last gateway deleted in bulk: row 0 and the saved form type are both "form"', ft.row0 === 'form' && ft.saved === 'form', ft);
  } else {
    c.check('B9: the stripe tile exists in this builder (needed for the check)', false, 'no stripe');
  }

  /* B6 */
  const n6 = await page.evaluate(() => {
    form_ID_emsFormBuilder = 41;
    efbSetVersionNoteEfb('Moved the address');
    const same = (EfbBulk.onBuilt(), efbVersionNoteEfb());
    form_ID_emsFormBuilder = 42;
    EfbBulk.onBuilt();
    return { same, next: efbVersionNoteEfb() };
  });
  c.check('B6: the note stays when the same form is drawn again, and is gone in the next form opened', n6.same === 'Moved the address' && n6.next === '', n6);

  c.check('no page errors', h.errors.length === 0, h.errors.slice(0, 3));
  await h.browser.close();
  c.done();
})().catch((e) => { console.error(e); process.exit(1); });
