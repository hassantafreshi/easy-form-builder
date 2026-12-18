/**
 * QA round 7 C6 (G1-1, decision 22). Two gaps left in round 6:
 * (a) with the payment field's Digits set to 0-9 (pf_digits=latn) on a Persian page, the summary used 0-9 but the
 *     option prices printed by PHP (Formbuilder::formatPrice_efb) stayed Persian: one page, two digit systems;
 * (b) once "%s Toman" is translated ("%s تومان"), a discount starts with ICU's LRM, so its <bdi> turned left-to-right
 *     and the line read with Toman before the number on a right-to-left page.
 * Checked the way a visitor sees it: the PHP and JS text is drawn in a right-to-left <bdi>, and the word تومان must
 * sit to the left of the number (after it, reading right to left), for a positive and a negative amount alike.
 *
 * Run: node tests/test-pay-money-rtl-r7.js (needs php with intl; the browser part needs Chromium)
 */
'use strict';
const path = require('path');
const { execFileSync } = require('child_process');
const core = require(path.join(__dirname, '..', 'public', 'assets', 'js', 'payment-core-efb.js'));
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const TOMAN_FA = '%s تومان';

const php = (code) => execFileSync('php', ['-r', code], { encoding: 'utf8' });
const PHP_HEAD = `define('ABSPATH', '${__dirname}/'); function get_locale() { return getenv('EFB_LOC') ?: 'en_US'; }
  function __($s, $d = null) { return $s === '%s Toman' && strpos(get_locale(), 'fa') === 0 ? '%s تومان' : $s; }
  require '${__dirname}/field-rules-render-lib.php';
  require_once '${__dirname}/../includes/payments/class-Emsfb-payment-money.php';`;
const phpOut = (expr, loc) => execFileSync('php', ['-r', PHP_HEAD + ' echo ' + expr + ';'], { encoding: 'utf8', env: Object.assign({}, process.env, { EFB_LOC: loc || 'fa_IR' }) });

/* (a) PHP option prices follow the Digits choice */
let a = phpOut("\\Emsfb\\Formbuilder::formatPrice_efb(450000, 'IRT', 'latn')");
t('(a) fa_IR, Digits 0-9: a PHP option price uses 0-9 (no Persian digit)', /450/.test(a) && !/[۰-۹]/.test(a), a);
a = phpOut("\\Emsfb\\Formbuilder::formatPrice_efb(450000, 'IRT')");
t('(a) fa_IR, Digits as the site language: Persian digits as before', /۴۵۰/.test(a), a);
a = phpOut("\\Emsfb\\Formbuilder::formatPrice_efb(12.5, 'EUR', 'latn')");
t('(a) fa_IR, Digits 0-9, EUR: 0-9', /12/.test(a) && !/[۰-۹]/.test(a), a);
const fb = require('fs').readFileSync(path.join(__dirname, '..', 'includes', 'class-Emsfb-formbuilder.php'), 'utf8');
t('(a) the option prices and the total pass the form\'s Digits choice', /formatPrice_efb\(\$prc, \$currency, \$this->pay_digits_efb\(\)\)/.test(fb) && /formatPrice_efb\(\$amount, \$currency, \$this->pay_digits_efb\(\)\)/.test(fb));
const jsLatn = core.format(45000000, 'IRT', 'fa_IR', 'latn', null, TOMAN_FA);
const phpLatn = phpOut("\\Emsfb\\Formbuilder::formatPrice_efb(450000, 'IRT', 'latn')");
const strip = (s) => String(s).replace(/[‎‏؜⁦-⁩]/g, '');
t('(a) PHP and JS print the same 0-9 amount', strip(jsLatn) === strip(phpLatn), [jsLatn, phpLatn]);

/* (b) the order on a right-to-left page */
const cases = [
  ['JS +', core.format(4500000, 'IRT', 'fa_IR', '', null, TOMAN_FA)],
  ['JS −', core.format(-4500000, 'IRT', 'fa_IR', '', null, TOMAN_FA)],
  ['PHP +', phpOut("\\Emsfb\\Payments\\Money::format(4500000, 'IRT', 'fa_IR')")],
  ['PHP −', phpOut("\\Emsfb\\Payments\\Money::format(-4500000, 'IRT', 'fa_IR')")],
];
(async () => {
  let b;
  try { b = await require('./wp-env').launch(); } catch (e) { console.log('[SKIP] no Chromium: ' + e.message); }
  if (b) {
    const p = await b.newPage();
    await p.setContent('<html dir="rtl" lang="fa"><body style="font-size:20px">' + cases.map((c, i) => `<p id="c${i}"><bdi>${c[1]}</bdi></p>`).join('') + '</body></html>');
    for (let i = 0; i < cases.length; i++) {
      const r = await p.evaluate((id) => {
        const bdi = document.querySelector('#' + id + ' bdi'), tn = bdi.firstChild, s = tn.textContent;
        const box = (from, to) => { const g = document.createRange(); g.setStart(tn, from); g.setEnd(tn, to); return g.getBoundingClientRect(); };
        const w = s.indexOf('تومان'), d = s.search(/[۰-۹]/), de = s.length - s.split('').reverse().join('').search(/[۰-۹]/);
        return { word: box(w, w + 5), num: box(d, de), text: s };
      }, 'c' + i);
      t(`(b) ${cases[i][0]}: تومان is drawn after the number (to its left) on a right-to-left page`, r.word.right <= r.num.left + 1, r);
    }
    await b.close();
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
