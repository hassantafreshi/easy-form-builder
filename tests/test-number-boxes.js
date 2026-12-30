/**
 * QA of every field type, "numbers": one way to read a number a person writes, in the number and price boxes of a form's
 * page and of the builder (window.EFBInline: readNumber() and the typing handler).
 *
 * A number box drops what the browser does not know: 12,50 became 1250 (a price a hundred times too high), ۱۲٫۵ became 125
 * or 5, "1.250,50" 1.25050. Here in Chromium, key by key: the box holds the number that was typed, the caret and what is
 * selected count, pasting reads the whole text, a German page writes "1.500" for 1500 in a price box, "1e1" is no price,
 * and boxes of other plugins are left alone. The message of a mask names a real example, not the field's own name.
 *
 * Run: node tests/test-number-boxes.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const ROOT = path.join(__dirname, '..');
const I = require(path.join(ROOT, 'public/assets/js/inline-efb.js'));
const M = require(path.join(ROOT, 'public/assets/js/masks-efb.js'));

/* ---------- reading */
[['12,50', {}, '12.50'], ['12.50', {}, '12.50'], ['۱۲٫۵', {}, '12.5'], ['١٢٫٥', {}, '12.5'], ['۱۲/۵', {}, '12.5'], ['12/5', {}, null], ['１２', {}, '12'],
  ['1,500', {}, '1500'], ['1,500', { ask: 1 }, null], ['1,500', { comma: true }, '1.500'], ['1.500', {}, '1.500'], ['1.500', { money: 1, comma: true }, '1500'], ['1.500', { money: 1, comma: true, ask: 1 }, null],
  ['1.250,50', {}, '1250.50'], ['1,250.50', {}, '1250.50'], ['1 250,5', {}, '1250.5'], ["1'250.5", {}, '1250.5'], ['12,34,567', {}, '1234567'], ['۱٬۲۵۰٫۵', {}, '1250.5'], ['1.250.000', {}, '1250000'],
  ['0,125', {}, '0.125'], ['-3,5', {}, '-3.5'], ['−3.5', {}, '-3.5'], ['€ 12,50', {}, '12.50'], ['12.50 €', {}, '12.50'], ['21%', { ask: 1 }, '21'], ['2,9 %', { ask: 1 }, '2.9'], ['۲۱٪', { ask: 1 }, '21'],
  ['abc', {}, null], ['1.2.3', {}, null], ['1,2,3', {}, null], ['1,250,5', {}, null], ['1e5', {}, null], ['12abc', {}, null], ['<b>1</b>', {}, null], ['-', {}, null], [',', {}, null], ['', {}, ''], ['  ', {}, ''], ['.5', {}, '0.5'], ['5,', {}, '5'], ['007', {}, '7'], ['-0', {}, '0'],
].forEach(([a, o, w]) => check(`readNumber "${a}" ${JSON.stringify(o)} is ${w}`, I.readNumber(a, o) === w, I.readNumber(a, o)));

/* ---------- the example of a mask's message */
const num = { kind: 'numeric', def: M.numDef({ num_group: '.', num_radix: ',', num_digits: '2', num_suffix: ' €' }) };
check('a numeric mask names its own example when the placeholder is the field\'s name', M.fieldExample(num, 'Prix') === '1.234,5 €', M.fieldExample(num, 'Prix'));
check('the owner\'s placeholder with a digit stays the example', M.fieldExample(num, 'e.g. ۹٫۵') === 'e.g. ۹٫۵');
check('a preset without an example of its own keeps the placeholder', M.fieldExample({ kind: 'preset', def: {} }, 'Code') === 'Code');

/* ---------- typing */
const html = (lang) => `<!doctype html><html lang="${lang}"><head><meta charset="utf-8"></head><body><div class="efb"><input id="n" class="efb" type="number" step="any"><input id="p" class="efb payefb" type="number" step="any"></div>
<input id="x" type="number" step="any"><script>window.efb_var = { wp_lan: '${lang}' }; window.log = [];['input', 'change'].forEach((k) => document.addEventListener(k, (e) => log.push(k + ' ' + e.target.id + ' ' + e.target.value)));</script><script src="/inline-efb.js"></script></body></html>`;
(async () => {
  const browser = await L.launch();
  const ctx = await browser.newContext();
  const page = await ctx.newPage();
  const errs = [];
  page.on('pageerror', (e) => errs.push(e.message));
  let lang = 'en_US';
  await page.route('**/*', (rt) => (/inline-efb\.js$/.test(rt.request().url()) ? rt.fulfill({ status: 200, contentType: 'application/javascript', body: fs.readFileSync(path.join(ROOT, 'public/assets/js/inline-efb.js')) }) : rt.fulfill({ status: 200, contentType: 'text/html', body: html(lang) })));
  // ^ selects all, < is Backspace, ← the arrow, * pastes the rest
  const type = async (id, s) => {
    const b = page.locator('#' + id);
    await b.evaluate((el) => { el.blur(); el.value = ''; window.log = []; });
    await b.click();
    if (s[0] === '*') { await b.evaluate((el, v) => { const d = new DataTransfer(); d.setData('text/plain', v); el.dispatchEvent(new InputEvent('beforeinput', { inputType: 'insertFromPaste', dataTransfer: d, bubbles: true, cancelable: true })); }, s.slice(1)); }
    else for (const c of s) { if (c === '^') await page.keyboard.press('Control+A'); else if (c === '<') await page.keyboard.press('Backspace'); else if (c === '←') await page.keyboard.press('ArrowLeft'); else await page.keyboard.type(c); }
    await page.keyboard.press('Tab');
    return b.inputValue();
  };
  const run = async (l, id, list) => {
    if (l !== lang || page.url() === 'about:blank') { lang = l; await page.goto('http://efb.test/'); }
    for (const [s, w] of list) { const g = await type(id, s); check(`${l} ${id === 'p' ? 'price' : id === 'n' ? 'number' : 'other'} box "${s}" is ${w}`, g === w, g); const lg = await page.evaluate(() => window.log); check(`${l} "${s}" a change with that value is told`, w === '' || lg.some((x) => x === `change ${id} ${w}`), lg); }
  };
  await run('en_US', 'n', [['12,50', '12.50'], ['12.5', '12.5'], ['۱۲٫۵', '12.5'], ['١٢٫٥', '12.5'], ['۰٫۷۵', '0.75'], ['-۵', '-5'], ['−۳٫۲۵', '-3.25'], ['-3,5', '-3.5'], ['۱۲/۵', '12.5'], ['۱٬۵۰۰٫۲۵', '1500.25'], ['۱،۵', '1.5'],
    ['1,500', '1500'], ['1,500,000', '1500000'], ['1,500.25', '1500.25'], ['1.250,50', '1250.50'], ['0,125', '0.125'], ['12^۳۰', '30'], ['125<<3', '13'], ['125←,', '12.5'], ['*12,50', '12.50'], ['*1.250,50', '1250.50'], ['*۱۲٬۵۰۰٫۵', '12500.5']]);
  await run('en_US', 'p', [['12,50', '12.50'], ['1,500', '1500'], ['1.500', '1.500'], ['۱۲٫۵۰', '12.50'], ['1e', '1']]);
  await run('en_US', 'x', [['1.5', '1.5']]);
  await run('de_DE', 'p', [['12,50', '12.50'], ['1.500', '1500'], ['1.500,50', '1500.50'], ['1.5', '1.5'], ['*1.500', '1500']]);
  await run('de_DE', 'n', [['12,50', '12.50'], ['1.250,50', '1250.50']]);
  await run('fa_IR', 'n', [['12/5', '12.5'], ['۱۲٫۵', '12.5']]);
  check('no script error', errs.length === 0, errs);
  await browser.close();
  done();
})();
