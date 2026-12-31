/**
 * What the settings panel shows is what is stored: the CSS classes of every field type (total, matrix, section, PDF viewer
 * and group lost them), a default value or placeholder of one character, the default text of a text area, an address key
 * and a long suggestion. Needs Chromium (playwright) and no WordPress.
 *
 * Run: node tests/test-builder-classes-values.js
 */
'use strict';
const { openBuilder, makeChecker, blankForm } = require('./ap-builder-harness.js');
const c = makeChecker();
const J = 'includes/admin/assets/js/', P = 'public/assets/js/';

(async () => {
  const h = await openBuilder({ builder: true, pro: 1, packageType: 1, form: blankForm(), scripts: [P + 'smart-tags-efb.js', J + 'smart-tags-builder-efb.js', P + 'field-rules-efb.js', J + 'field-rules-builder-efb.js', P + 'repeater-efb.js', J + 'repeater-builder-efb.js', P + 'layout-efb.js', J + 'layout-builder-efb.js'], extraVar: { capabilities: { tier: 'pro', features: {} } } });
  const { page } = h;
  const TYPES = ['text', 'textarea', 'radio', 'table_matrix', 'ttlprc', 'section', 'pdfview', 'repeater', 'calc', 'heading', 'link'];
  const ids = await page.evaluate(async (types) => {
    const f = efbBuilderApi.getForm(), out = {};
    for (const t of types) { try { const rows = efbBuilderApi.newItems(t); out[t] = rows[0].id_; f.push(...rows.map((r) => Object.assign(r, { step: 1 }, r.type === 'calc' ? { formula: '1 + 1' } : {}))); } catch (e) { out[t] = 'ERR ' + (e.code || e.message); } }
    f.forEach((r, i) => { if (i > 1) r.amount = i; });
    await efbBuilderApi.setForm(f, { render: true });
    return out;
  }, TYPES);
  const open = async (id) => { await page.evaluate((i) => efbBuilderApi.openSettings(i), id); await page.waitForTimeout(450); };
  const type = (sel, value) => page.evaluate(async ([s, v]) => {
    const el = document.querySelector('#sideMenuConEfb ' + s);
    if (!el) return { missing: s };
    el.value = v; el.dispatchEvent(new Event('change', { bubbles: true })); await new Promise((d) => setTimeout(d, 300));
    const m = el.nextElementSibling;
    return { box: el.value, note: m && m.classList.contains('efb-box-note') ? m.textContent : '' };
  }, [sel, value]);
  const val = (sel) => page.evaluate((s) => { const e = document.querySelector('#sideMenuConEfb ' + s); return e ? e.value : 'NO BOX'; }, sel);
  const row = (id) => page.evaluate((i) => Object.assign({}, valj_efb.find((x) => x.id_ === i)), id);

  for (const t of TYPES) {
    if (/^ERR/.test(ids[t])) { c.check(t + ': a field of this type can be made', false, ids[t]); continue; }
    await open(ids[t]);
    const r = await type('#classesEl', 'my-a, my-b  md:w-1/2');
    const one = (await row(ids[t])).classes;
    await open(ids[t]);
    const again = await val('#classesEl');
    c.check(t + ': several classes are stored and shown again', !r.missing && one === 'my-a my-b md:w-1/2' && again === one && r.note === '', { r, one, again });
  }
  await open(ids.text);
  let r = await type('#classesEl', 'x"><img src=1 onerror=alert(1)>');
  c.check('signs that end the attribute go, and the box says so', (await row(ids.text)).classes === 'ximg src1 onerroralert(1)' && r.box === 'ximg src1 onerroralert(1)' && r.note === 'T:addrPlaceCharsX', r);
  await type('#classesEl', 'z');
  const cv = await page.evaluate((i) => { const e = document.querySelector(`[data-css="${i}"]`); return e ? e.className : ''; }, ids.text);
  c.check('the canvas follows: the new class is there, the old ones are not', / z$/.test(cv) && !/my-a|ximg/.test(cv), cv);

  for (const v of ['5', '0', 'x']) {
    await open(ids.text);
    await type('#valueEl', v); await type('#placeholderEl', v); await type('#classesEl', v === 'x' ? 'x' : 'a' + v);
    await open(ids.text);
    const a = [await val('#valueEl'), await val('#placeholderEl')];
    c.check('one character "' + v + '" is shown when the panel opens again', a[0] === v && a[1] === v, a);
  }
  await page.evaluate((i) => { valj_efb.find((x) => x.id_ === i).value = 7; }, ids.text);
  await open(ids.text);
  c.check('a number that is not a text is shown too', await val('#valueEl') === '7');
  await open(ids.textarea);
  await type('#valueEl', 'Dear team,\n\nsecond & <b>');
  await open(ids.textarea);
  c.check('the default text of a text area is shown with its lines', await val('#valueEl') === 'Dear team,\n\nsecond & ＜b＞', await val('#valueEl'));

  await open(ids.text);
  r = await type('#prefillKeyEl', ' my key! ');
  const msg = () => page.evaluate(() => document.getElementById('prefillMsgEl').textContent);
  c.check('an address key is put right at once: box and form agree, with a note', r.box === 'my-key' && (await row(ids.text)).prefill_key === 'my-key' && (await msg()) !== '', [r, await msg()]);
  r = await type('#prefillKeyEl', 'city_1');
  c.check('a good key stays as it is, without a note', (await row(ids.text)).prefill_key === 'city_1' && (await msg()) === '', r);
  r = await type('#prefillKeyEl', 'page');
  c.check('a reserved key is refused with a message at the box', (await row(ids.text)).prefill_key === 'city_1' && (await msg()) !== '' && await page.evaluate(() => document.getElementById('prefillKeyEl').getAttribute('aria-invalid')) === 'true', r);

  const L150 = 'w'.repeat(150), L230 = 'z'.repeat(230);
  r = await type('#datalistEl', 'one\n' + L150 + '\n' + L230);
  const dl = (await row(ids.text)).datalist || '';
  const cnt = await page.evaluate(() => document.getElementById('datalistCountEl').textContent);
  c.check('a suggestion of 150 letters is kept', dl.split('@efb!')[1] === L150, dl.length);
  c.check('a longer one is cut and the owner reads which line', dl.split('@efb!')[2] === L230.slice(0, 200) && /tvDatalistCut/.test(cnt), cnt);
  await type('#datalistEl', 'one\ntwo');
  c.check('…only then', !/tvDatalistCut/.test(await page.evaluate(() => document.getElementById('datalistCountEl').textContent)));
  const many = Array.from({ length: 550 }, (_, i) => 'City ' + i).join('\n');
  r = await type('#datalistEl', many);
  const over = await page.evaluate(() => document.getElementById('datalistCountEl').textContent);
  c.check('more suggestions than a list holds: said, the box keeps every line', (await row(ids.text)).datalist.split('@efb!').length === 500 && /bulkTooMany/.test(over) && r.box === many, [over, r.box.length]);
  await type('#datalistEl', many.split('\n').slice(0, 250).join('\n'));
  c.check('250 are stored, without a warning', (await row(ids.text)).datalist.split('@efb!').length === 250 && !/bulkTooMany/.test(await page.evaluate(() => document.getElementById('datalistCountEl').textContent)));
  c.check('no page errors', h.errors.length === 0, h.errors.slice(0, 3));
  await h.browser.close();
  c.done();
})().catch((e) => { console.error(e); process.exit(1); });
