/**
 * The settings panel stores what the owner writes: a text with " < > is kept with the signs that look like them and the
 * box says so (it was refused with a fixed English message while the box showed the text), an address keeps them coded.
 * Needs Chromium (playwright) and no WordPress.
 *
 * Run: node tests/test-builder-boxes-kept.js
 */
'use strict';
const { openBuilder, makeChecker, blankForm } = require('./ap-builder-harness.js');
const c = makeChecker();

(async () => {
  const h = await openBuilder({ builder: true, pro: 1, packageType: 1, form: blankForm(), scripts: ['includes/admin/assets/js/form-limits-efb.js'] });
  const { page } = h;
  const ids = await page.evaluate(async () => {
    const f = efbBuilderApi.getForm();
    const out = {};
    for (const t of ['text', 'textarea', 'radio', 'link', 'heading', 'table_matrix', 'yesNo']) {
      const rows = efbBuilderApi.newItems(t);
      out[t] = rows[0].id_;
      f.push(...rows.map((r) => Object.assign(r, { step: 1 })));
    }
    f.forEach((r, i) => { if (i > 1) r.amount = i; });
    await efbBuilderApi.setForm(f, { render: true });
    return out;
  });
  const open = async (id) => { await page.evaluate((i) => (i === 'formSet' ? show_setting_window_efb('formSet') : efbBuilderApi.openSettings(i)), id); await page.waitForTimeout(500); };
  /** Types into box n of the selector; the stored form, the box and its note afterwards. */
  const type = async (sel, value, n) => {
    const r = await page.evaluate(async ([s, v, i]) => {
      const el = document.querySelectorAll('#sideMenuConEfb ' + s)[i || 0];
      if (!el) return { missing: s };
      el.value = v;
      el.dispatchEvent(new Event('change', { bubbles: true }));
      await new Promise((d) => setTimeout(d, 350));
      const m = el.nextElementSibling;
      return { box: el.value, note: m && m.classList.contains('efb-box-note') ? m.textContent : '', notes: el.parentNode.querySelectorAll('.efb-box-note').length, alert: document.getElementById('alert_efb').textContent };
    }, [sel, value, n || 0]);
    if (r.missing) missing.push(r.missing);
    r.rows = await page.evaluate(() => valj_efb);
    return r;
  };
  const row = (r, id) => r.rows.find((x) => x.id_ === id);
  const missing = [];
  const NOTE = 'T:signsReplaced';

  await open(ids.text);
  let r = await type('#labelEl', 'Size 5" (A < B > "C")');
  c.check('label: stored with the look-alike signs', row(r, ids.text).name === 'Size 5″ (A ＜ B ＞ “C”)', row(r, ids.text).name);
  c.check('label: the box shows the stored text', r.box === row(r, ids.text).name, r.box);
  c.check('label: one note stands below the box, no alert', r.note === NOTE && r.notes === 1 && r.alert.indexOf('forbidden') === -1, r);
  r = await type('#labelEl', 'Plain');
  c.check('a text without them: stored, the note is gone', row(r, ids.text).name === 'Plain' && r.notes === 0, r.note);
  r = await type('#desEl', 'Say "hello"');
  c.check('description', row(r, ids.text).message === 'Say “hello”' && r.note === NOTE, row(r, ids.text).message);
  r = await type('#placeholderEl', 'e.g. "Ann" <ann>');
  c.check('placeholder', row(r, ids.text).placeholder === 'e.g. “Ann” ＜ann＞', row(r, ids.text).placeholder);
  r = await type('#valueEl', '6" pipe');
  c.check('default value', row(r, ids.text).value === '6″ pipe', row(r, ids.text).value);
  r = await type('#customRequiredMsgEl', 'Please write "none"');
  c.check('required message', r.missing || row(r, ids.text).customRequiredMsg === 'Please write “none”', r.missing || row(r, ids.text).customRequiredMsg);
  r = await type('#labelEl', '<img src=x onerror=alert(1)>');
  c.check('a tag is text, no element in the canvas', await page.evaluate((i) => document.getElementById(i + '_lab').querySelectorAll('*').length === 0, ids.text) && !/[<>"]/.test(row(r, ids.text).name), row(r, ids.text).name);

  await page.evaluate(() => { efb_var.can_unfiltered_html = 1; });
  await open('formSet');
  const css = '.efb input[type="text"] { color: red; }\ndiv > input { content: "a"; }', cssOf = () => page.evaluate(() => efb_css_decode_efb(valj_efb[0].custom_css));
  await page.evaluate((v) => { document.getElementById('customCssEl').value = v; document.getElementById('customCssEl').dispatchEvent(new Event('input', { bubbles: true })); }, css);
  r = await type('#customCssEl', css);
  c.check('Custom CSS: the box and the form keep " and > as typed, no note', r.box === css && !r.notes && await cssOf() === css, [r.box, r.note, await cssOf()]);
  await page.evaluate(() => { valj_efb[0].custom_css = efb_css_encode_efb('input[type=“text”] { color: red; }\ndiv ＞ input { color: blue; }'); });
  await open(ids.text); await open('formSet');
  c.check('Custom CSS saved with changed signs: the box shows the right ones', await page.evaluate(() => document.getElementById('customCssEl').value) === 'input[type="text"] { color: red; }\ndiv > input { color: blue; }');
  const own = await page.evaluate(() => { const o = {}; for (const id of EFB_OWN_BOX_EFB) { const t = document.createElement('input'); t.type = 'text'; t.id = id; t.value = '["<>]'; document.getElementById('sideMenuConEfb').appendChild(t); t.dispatchEvent(new Event('change', { bubbles: true })); o[id] = t.value; t.remove(); } return o; });
  c.check('a pattern, a formula and other boxes with a language of their own are not touched', Object.keys(own).length > 8 && Object.values(own).every((v) => v === '["<>]'), own);

  await open(ids.textarea);
  r = await type('#valueEl', 'Dear "team",\n\nsecond <line>');
  c.check('default text of several lines', row(r, ids.textarea).value === 'Dear “team”,@n#@n#second ＜line＞', row(r, ids.textarea).value);

  await open(ids.radio);
  r = await type('#EditOption', '7" (large)');
  c.check('a choice', r.rows.some((x) => x.type === 'option' && x.parent === ids.radio && x.value === '7″ (large)') && r.note === NOTE, r);

  await open(ids.table_matrix);
  r = await type('#EditOption', 'Price < 5', 0);
  c.check('a matrix row', r.missing || r.rows.some((x) => x.value === 'Price ＜ 5'), r.missing || r.note);

  await open(ids.link);
  r = await type('#hrefEl', 'https://example.com/?q="a"<b>');
  c.check('an address keeps them coded', row(r, ids.link).href === 'https://example.com/?q=%22a%22%3Cb%3E', row(r, ids.link).href);

  await open('formSet');
  r = await type('#formNameEl', 'The "best" form');
  c.check('the form\'s name', r.missing || r.rows[0].formName === 'The “best” form', r.missing || r.rows[0].formName);
  r = await type('#thankYouMessageDoneEl', 'Done "well" 5 > 4');
  c.check('the thank-you text', r.missing || r.rows[0].thank_you_message.done === 'Done “well” 5 ＞ 4', r.missing || r.rows[0].thank_you_message.done);
  c.check('every box was there', missing.length === 0, missing);
  c.check('no page errors', h.errors.length === 0, h.errors.slice(0, 3));
  await h.browser.close();
  c.done();
})().catch((e) => { console.error(e); process.exit(1); });
