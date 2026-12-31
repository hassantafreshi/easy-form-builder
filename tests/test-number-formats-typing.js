/**
 * A number typed into a box with the owner's signs (a number format of the Numbers add-on, a number mask), key by key:
 * the point where "," is the decimal sign and the other way round. 12.50 became 1250 there and 12,50 became 1250 the other
 * way, without a word. What can only mean decimals is read as decimals, "1.250" stays a thousand, and what is no number
 * (5-3) stays in the box and is said. The page's reading and the server's (Calc::parse_input(), Masks::num_parse()) agree.
 *
 * Run: node tests/test-number-formats-typing.js (EFB_CALC_DIR: the Numbers add-on, default vendor/calc)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const ROOT = path.join(__dirname, '..');
const CALC = process.env.EFB_CALC_DIR || path.join(ROOT, 'vendor/calc');
const C = require(path.join(CALC, 'assets/js/calc-efb.js')), M = require(path.join(ROOT, 'public/assets/js/masks-efb.js'));
const KEYS = { '|': 'End', '^': 'Control+A', '<': 'Backspace', '←': 'ArrowLeft' };
const DE = { num_format: 'group', num_dec_sep: ',', num_grp_sep: '.' }, EN = { num_format: 'group', num_dec_sep: '.', num_grp_sep: ',' };
const box = (o, x) => C.config(Object.assign({ type: 'number' }, o, x), { locale: 'en_US' });
const CFG = { de: box(DE), de2: box(DE, { num_decimals: '2' }), de0: box(DE, { num_decimals: '0' }), en: box(EN), en2: box(EN, { num_decimals: '2' }), plain2: box({ num_dec_sep: '.', num_grp_sep: ',', num_decimals: '2' }), fa: C.config(Object.assign({ type: 'number', num_digits: 'native', num_format: 'group' }), { locale: 'fa_IR' }) };
const MASK = { mde: { num_group: '.', num_radix: ',', num_digits: '2' }, men: { num_group: ',', num_radix: '.', num_digits: '2' }, msp: { num_group: ' ', num_radix: ',', num_digits: '2', num_suffix: ' €' }, m0: { num_group: ',', num_radix: '.', num_digits: '0' } };
// typed (^ all, < Backspace, ← arrow, {…} composed by a phone's keyboard, * pasted), the number kept ('!' said, not kept)
const de = [['12.50', '12.5'], ['12,50', '12.5'], ['1.5', '1.5'], ['0.5', '0.5'], ['.5', '0.5'], ['1.250', '1250'], ['1.250,5', '1250.5'], ['1.250.5', '1250.5'], ['1250.5', '1250.5'], ['1.250.000', '1250000'], ['12.5<7', '12.7'], ['12.50<<75', '12.75'], ['12,5<7', '12.7'], ['1.500<', '150'], ['1.500<<<.25', '1.25'], ['12500<', '1250'], ['12.500<<', '125'], ['12.5^30', '30'], ['12.', '12'], ['-12.5', '-12.5'],
  ['5-3', '!'], ['{12.5}', '12.5'], ['{12}{.}{5}', '12.5'], ['{1.250}', '1250'], ['{12,5}', '12.5'], ['*12.50', '12.5'], ['*1.250', '1250'], ['*1.250,50', '1250.5'], ['*1,250.50', '1250.5'], ['*EUR 12.50', '12.5'], ['*5 x 10', '!'], ['*5-3', '!'], ['1,250.5', '1250.5']];
de.push([',5', '0.5'], [',25<5', '0.25'], ['-,5', '-0.5'], ['12,5^,75', '0.75']);
const en = de.map(([k, w]) => [k.replace(/[.,]/g, (c) => (c === '.' ? ',' : '.')), w]);
const SETS = { de: de, de2: de, en: en, en2: en, plain2: en, mde: de, men: en,
  de0: [['12.5', '!'], ['12,5', '!'], ['1.250', '1250'], ['1250', '1250'], ['12,00', '12']], m0: [['12,5', '!'], ['12.5', '!'], ['1,250', '1250']],
  msp: [['12,5<7', '12.7'], ['1250,50<<75', '1250.75'], ['12<<8', '8'], ['1250|<', '125'], ['12.50', '12.5'], ['1250.5', '1250.5'], ['1 250,5', '1250.5'], ['*12.50', '12.5']],
  fa: [['۱۲٫۵', '12.5'], ['۱۲/۵', '12.5'], ['12.5', '12.5'], ['12,5', '12.5'], ['۱۲،۵', '12.5'], ['۱٬۲۵۰٫۵', '1250.5'], ['1250.5<7', '1250.7'], ['٫۵', '0.5'], ['5-3', '!']] };
(async () => {
  const b = await L.launch(), ctx = await b.newContext(), page = await ctx.newPage(), cdp = await ctx.newCDPSession(page), errs = [];
  page.on('pageerror', (e) => errs.push(e.message));
  await page.setContent(`<html lang="en"><body class="efb">${Object.keys(SETS).map((k) => `<input id="${k}" class="efb" type="text">`).join('')}<script>window.efb_var = { wp_lan: 'en_US' }; window.kept = {};</script></body></html>`);
  for (const f of [path.join(ROOT, 'public/assets/js/inline-efb.js'), path.join(ROOT, 'public/assets/js/masks-efb.js'), path.join(CALC, 'assets/js/calc-efb.js')]) await page.addScriptTag({ content: fs.readFileSync(f, 'utf8') });
  await page.evaluate(([cfg, mask]) => { // what core-efb.js does with a change
    for (const k in cfg) { const e = document.getElementById(k); EFBCalc.bindNumber(e, cfg[k]); e.addEventListener('change', () => { const r = EFBCalc.checkInput(e.value, cfg[k], {}, k); kept[k] = r.ok ? r.canon : r.empty ? '' : '!'; if (r.ok) e.value = EFBCalc.formatBare(r.canon, cfg[k]); }); }
    for (const k in mask) { const e = document.getElementById(k), fd = { kind: 'numeric', def: EfbMasks.numDef(Object.assign({ num_negative: '1' }, mask[k])) }; EfbMasks.bindField(e, fd); e.addEventListener('change', () => { const r = EfbMasks.fieldCheck(fd, e.value); kept[k] = r.ok ? r.stored : '!'; }); }
  }, [CFG, MASK]);
  for (const id in SETS) {
    if (id === 'fa') await page.evaluate(() => { efb_var.wp_lan = 'fa_IR'; });
    for (const [s, w] of SETS[id]) {
      await page.evaluate((i) => { const e = document.getElementById(i); e.blur(); e.value = ''; kept[i] = ''; e.focus(); }, id);
      if (s[0] === '*') await page.evaluate(([i, v]) => { const e = document.getElementById(i); e.dispatchEvent(new Event('paste')); e.value = v; e.setSelectionRange(v.length, v.length); e.dispatchEvent(new InputEvent('input', { bubbles: true, inputType: 'insertFromPaste', data: v })); }, [id, s.slice(1)]);
      else for (const c of s.match(/\{[^}]*\}|[^]/gu)) {
        if (KEYS[c]) await page.keyboard.press(KEYS[c]);
        else if (c[0] === '{') { for (let i = 1; i < c.length - 1; i++) await cdp.send('Input.imeSetComposition', { text: c.slice(1, i + 1), selectionStart: i, selectionEnd: i }); await cdp.send('Input.insertText', { text: c.slice(1, -1) }); }
        else await page.keyboard.type(c);
      }
      await page.keyboard.press('Tab');
      if (s[0] === '*') await page.evaluate((i) => document.getElementById(i).dispatchEvent(new Event('change')), id);
      const [v, k] = await page.evaluate((i) => [document.getElementById(i).value, kept[i]], id);
      const back = CFG[id] ? C.checkInput(v, CFG[id], {}, '') : M.numParse(M.numDef(Object.assign({ num_negative: '1' }, MASK[id])), v);
      check(`${id} "${s}" is ${w}`, k === w && (w === '!' || (back.canon || back.value) === w), [v, k]);
    }
  }
  check('no script error', errs.length === 0, errs);
  await b.close();

  /* ---------- the server reads the same */
  const T = ['12.50', '12,50', '1.250', '1,250', '1.250,5', '1,250.5', '1.250.5', '1,250,5', '1250.125', '1250,125', '0.125', '0,125', '.5', ',5', '1.25.5', '1,2,3', '12.', '12,', '1.2505', '1 250,5', '5-3', '-12.50', '12 50', '۱۲٫۵', '۱۲،۵', '1.250.000', '12.34.567'];
  const jobs = [];
  for (const k in CFG) for (const t of T) { const r = C.parseInput(t, CFG[k]); jobs.push(['c', CFG[k], t, r.ok ? r.canon : r.err]); }
  for (const k in MASK) for (const t of T) { const d = M.numDef(MASK[k]), r = M.numParse(d, t); jobs.push(['m', d, t, r.code || r.value]); }
  const php = `define('ABSPATH', '/'); require $argv[1] . '/class-Emsfb-calc.php'; require $argv[2] . '/includes/class-Emsfb-masks.php'; $o = array();
    foreach (json_decode(stream_get_contents(STDIN), true) as $j) { if ($j[0] === 'c') { $r = \\Emsfb\\Calc::parse_input($j[2], $j[1]); $g = $r['ok'] ? $r['canon'] : $r['err']; } else { $r = \\Emsfb\\Masks::num_parse($j[1], $j[2]); $g = $r['code'] === null ? $r['value'] : $r['code']; } if ($g !== $j[3]) $o[] = array($j, $g); } echo json_encode($o);`;
  const out = JSON.parse(execFileSync('php', ['-d', 'error_reporting=1', '-r', php, CALC, ROOT], { input: JSON.stringify(jobs) }).toString() || 'null');
  check(`${jobs.length} readings are the same on the server`, Array.isArray(out) && out.length === 0, out);
  done();
})();
