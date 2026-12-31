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
  // ^ selects all, < is Backspace, > Delete, ← the arrow, ⇤ Home, | leaves the box and comes back, * pastes the rest,
  // {12,5} a phone's keyboard that composes a word, {=12,5} one that gives all characters at once
  const cdp = await ctx.newCDPSession(page), KEYS = { '^': 'Control+A', '<': 'Backspace', '>': 'Delete', '←': 'ArrowLeft', '→': 'ArrowRight', '⇤': 'Home' };
  const type = async (id, s) => {
    const b = page.locator('#' + id);
    await b.evaluate((el) => { el.blur(); el.value = ''; window.log = []; });
    await b.click();
    if (s[0] === '*') { await b.evaluate((el, v) => { const d = new DataTransfer(); d.setData('text/plain', v); el.dispatchEvent(new InputEvent('beforeinput', { inputType: 'insertFromPaste', dataTransfer: d, bubbles: true, cancelable: true })); }, s.slice(1)); }
    else for (const c of s.match(/\{[^}]*\}|[^]/gu)) {
      if (KEYS[c]) await page.keyboard.press(KEYS[c]);
      else if (c === '|') { await b.evaluate((el) => el.blur()); await b.focus(); await page.keyboard.press('End'); }
      else if (c.slice(0, 2) === '{=') await cdp.send('Input.insertText', { text: c.slice(2, -1) });
      else if (c[0] === '{') { for (let i = 1; i < c.length - 1; i++) await cdp.send('Input.imeSetComposition', { text: c.slice(1, i + 1), selectionStart: i, selectionEnd: i }); await cdp.send('Input.insertText', { text: c.slice(1, -1) }); }
      else await page.keyboard.type(c);
    }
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
  // corrected while typing: the point stays where it was
  await run('en_US', 'n', [['12.5<7', '12.7'], ['12.50<<75', '12.75'], ['0.5<25', '0.25'], ['-1.5<7', '-1.7'], ['1,250.50<<75', '1250.75'], ['12,5<7', '12.7'], ['12,50<<<,75', '12.75'], ['۱۲٫۵<۷', '12.7'], ['12.5←>7', '12.7'], ['12.5|<7', '12.7'], ['12.5⇤>', '2.5'],
    ['1,500<', '150'], ['1,500<<<,250', '1250'], ['1.250<0,50', '1250.50'], ['1,250<0,5', '1250.5'], ['1250|,5', '1250.5'], ['1|,500', '1500'], ['1.250|,50', '1250.50'], ['1250⇤→,', '1250'], ['021⇤27,5', '27.5021'], [',5', '.5'], ['-,5', '-.5'], ['12.5^,5', '.5'], ['12.<5', '125'], ['12.←→5', '12.5'], ['1 250.5<7', '1250.7']]);
  await run('en_US', 'n', [['{12,5}', '12.5'], ['{12}{,}{5}', '12.5'], ['12|{,5}', '12.5'], ['{۱۲٫۵}<۷', '12.7'], ['{12.50}<<75', '12.75'], ['{=12,50}<<75', '12.75'], ['{=1,250.50}<<75', '1250.75']]);
  await run('en_US', 'p', [['12.5<7', '12.7'], ['19.99<<50', '19.50'], ['1,250.50<<75', '1250.75'], ['5e3', '53']]);
  await run('en_US', 'x', [['1.5', '1.5']]);
  await run('de_DE', 'p', [['1.250,50<<75', '1250.75'], ['1,250<5', '1.255'], ['1.25|0', '1.250'], ['1.500<', '150'], ['12.5<7', '12.7']]);
  // any keys: a box of the plugin ends as a plain box of the browser does
  let seed = 7, odd = [];
  const R = (n) => (seed = (seed * 1103515245 + 12345) % 2147483648) % n;
  for (let i = 0; i < 60; i++) {
    let k = '';
    for (let j = 4 + R(7); j > 0; j--) k += '12507125...<<<>←→⇤^-|'[R(22)];
    const w = await type('x', k), g = await type('n', k);
    if (Number(w) !== Number(g)) odd.push([k, w, g]);
  }
  check('60 rows of any keys end in the same number as in a box of the browser', odd.length === 0, odd);
  await run('de_DE', 'p', [['12,50', '12.50'], ['1.500', '1500'], ['1.500,50', '1500.50'], ['1.5', '1.5'], ['*1.500', '1500']]);
  await run('de_DE', 'n', [['12,50', '12.50'], ['1.250,50', '1250.50']]);
  await run('fa_IR', 'n', [['12/5', '12.5'], ['۱۲٫۵', '12.5']]);
  check('no script error', errs.length === 0, errs);
  await browser.close();
  done();
})();
