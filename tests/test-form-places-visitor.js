/**
 * A form in places where a script or a calendar used to look at the wrong thing (real renderer + shipped scripts,
 * tests/a11y-page-lib.js):
 *  1 two forms on a page, one with a phone field: the field reads its own row, no script error, its own list of countries;
 *  2 a Persian date in a pop-up form (<dialog>): the calendar opens above the dialog, below its field, inside the window
 *    also on a phone, and a day can be clicked (needs the Persian date picker add-on, else skipped);
 *  3 the Back button of an error has words also for a form without a text of its own for it.
 *
 * Run: node tests/test-form-places-visitor.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const PRO = 'includes/admin/assets/js/pro_els-efb.js';
const PICKER = [path.join(L.ROOT, 'vendor'), process.env.EFB_ADDONS_REPO || ''].map((d) => path.join(d, 'persiadatepicker/assets/js/persiandatepicker.js')).find((f) => fs.existsSync(f));

(async () => {
  const b = await L.launch();

  const phone = { id_: 'ph', type: 'mobile', name: 'Phone', c_c: ['de', 'fr'] };
  let o = await L.open(b, { 41: { fields: [phone] }, 42: { fields: [{ id_: 'nm', type: 'text', name: 'Name' }] } }, { scripts: ['includes/admin/assets/js/intlTelInput.min-efb.js', PRO], ajax: { images: { utilsJs: '/none.js' } } });
  const list = await o.page.evaluate(async () => {
    const el = document.getElementById('ph_'), real = window.intlTelInput; let got = null;
    window.intlTelInput = (e, opt) => { got = opt.onlyCountries; return real(e, opt); };
    const old = real.getInstance && real.getInstance(el); if (old) old.destroy();
    valj_efb = get_structure_by_form_id_efb(42); // the other form was set up last
    load_intlTelInput_efb('ph', 2);
    await new Promise((r) => setTimeout(r, 1500));
    return got;
  });
  check('1 two forms: the phone field reads its own countries', JSON.stringify(list) === '["de","fr"]', list);
  check('1 ... and no script error', !o.page.errors.length, o.page.errors);
  await o.ctx.close();

  if (!PICKER) console.log('[SKIP] 2 the Persian date picker add-on is not here');
  for (const [w, h] of PICKER ? [[1280, 900], [375, 700]] : []) {
    const js = "var d = document.createElement('dialog'); d.className = 'efb efb-popup'; d.id = 'dlg'; document.body.appendChild(d); d.appendChild(document.getElementById('body_efb_41')); d.style.overflow = 'auto';";
    o = await L.open(b, { 41: { fields: [{ id_: 'nm', type: 'text', name: 'Name' }, { id_: 'pd', type: 'pdate', name: 'Date' }] } }, {
      dir: 'rtl', viewport: { width: w, height: h }, scripts: [PRO, 'picker.js', 'dialog.js'],
      route: (rt, u) => { const f = u.pathname === '/r/picker.js' ? fs.readFileSync(PICKER) : u.pathname === '/r/dialog.js' ? js : null; if (f === null) return false; rt.fulfill({ status: 200, contentType: 'application/javascript', body: f }); return true; },
    });
    const p = o.page;
    await p.addStyleTag({ content: '.efb.pdp-default{position:absolute;width:205px;z-index:99999;background:#fff}' });
    await p.evaluate(() => document.getElementById('dlg').showModal());
    await p.waitForTimeout(300);
    await p.click('#pd_'); await p.waitForTimeout(300);
    const s = await p.evaluate(() => {
      const el = document.getElementById('pd_'), c = document.getElementById(el.getAttribute('pdp-id')); if (!c) return { none: 1 };
      const r = c.getBoundingClientRect(), e = el.getBoundingClientRect(), d = document.getElementById('dlg').getBoundingClientRect(), day = c.querySelector('.day'), q = day && day.getBoundingClientRect();
      const top = q && document.elementFromPoint(q.left + q.width / 2, q.top + q.height / 2);
      return { reach: !!(top && c.contains(top)), below: Math.round(r.top - e.bottom), inside: r.left >= d.left && r.right <= d.right };
    });
    check(`2 ${w}: the calendar is above the dialog, below its field and inside it`, s.reach && s.below >= 0 && s.below < 12 && s.inside, s);
    await p.locator('.pdp-default:visible .day').first().click({ timeout: 3000 }).catch(() => {});
    await p.waitForTimeout(300);
    check(`2 ${w}: a day that is clicked fills the field`, /^1[34]\d\d-\d\d-\d\d$/.test(await p.inputValue('#pd_')), await p.inputValue('#pd_'));
    check(`2 ${w}: no script error`, !p.errors.length, p.errors);
    await o.ctx.close();
  }

  o = await L.open(b, { 41: { fields: [{ id_: 'nm', type: 'text', name: 'Name' }] } }, { text: { previous: 'Go back' } });
  const back = await o.page.evaluate(() => [{ }, { button_Previous_text: 'Return' }].map((r) => { const d = document.createElement('div'); d.innerHTML = efb_error_prev_button_efb([r], ''); return d.textContent + (/undefined/.test(d.innerHTML) ? ' (undefined)' : ''); }));
  check('3 the Back button of an error has words', JSON.stringify(back) === '["Go back","Return"]', back);
  await o.ctx.close();
  await b.close();
  done();
})().catch((e) => { console.error(e); process.exit(1); });
