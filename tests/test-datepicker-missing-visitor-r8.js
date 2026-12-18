/**
 * QA r8 B6 (1): a Jalali or Hijri date field whose picker add-on is not loaded told the VISITOR "This field is
 * currently unavailable. Please contact the site administrator." (tfnapca), under an "Error" title. A visitor reads
 * the calm sentence of the other unavailable parts (partNaVis, "This part of the form is not available right now."),
 * sent with the form's texts; on a site whose partNaVis is not translated yet, the first sentence of the older one.
 * The console warning for the owner stays.
 * Run: node tests/test-datepicker-missing-visitor-r8.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const t = (name, ok, info) => { if (ok) pass++; else fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok || info === undefined ? '' : ' ' + JSON.stringify(info))); };
const js = fs.readFileSync(path.join(ROOT, 'public/assets/js/core-efb.js'), 'utf8');
const grab = (n) => (js.match(new RegExp('function ' + n + '\\([^)]*\\)\\s*\\{[\\s\\S]*?\\n\\}\\n')) || [''])[0];
const src = ['efb_na_text_efb', 'call_fun_jalali_datepicker_efb_v4', 'call_fun_hijri_datapicker_efb_v4'].map(grab).join('\n');
const php = fs.readFileSync(path.join(ROOT, 'includes/class-Emsfb-public.php'), 'utf8');
t('the form page sends partNaVis with its texts (next to tfnapca)', /\$this->text_ = \["addrInvalidX"[^\]]*"tfnapca","partNaVis"/.test(php));

const EN_OLD = 'This field is currently unavailable. Please contact the site administrator.';
const cases = [
  ['en site', { tfnapca: EN_OLD, partNaVis: 'This part of the form is not available right now.', error: 'Error' }, 'This part of the form is not available right now.'],
  ['fa site, both translated', { tfnapca: 'این فیلد در حال حاضر در دسترس نیست. لطفاً با مدیر سایت تماس بگیرید.', partNaVis: 'این بخش از فرم اکنون در دسترس نیست.', error: 'خطا' }, 'این بخش از فرم اکنون در دسترس نیست.'],
  ['fa site, partNaVis not translated yet', { tfnapca: 'این فیلد در حال حاضر در دسترس نیست. لطفاً با مدیر سایت تماس بگیرید.', partNaVis: 'This part of the form is not available right now.', error: 'خطا' }, 'این فیلد در حال حاضر در دسترس نیست.'],
  ['an older page without partNaVis', { tfnapca: EN_OLD, error: 'Error' }, 'This field is currently unavailable.'],
];
for (const [name, text, want] of cases) {
  for (const fn of ['call_fun_jalali_datepicker_efb_v4', 'call_fun_hijri_datapicker_efb_v4']) {
    const calls = [], warns = [];
    const ctx = { ajax_object_efm: { text }, alert_message_efb: (...a) => calls.push(a), console: { warn: (m) => warns.push(m) }, setTimeout: (f) => f() };
    vm.createContext(ctx);
    try { vm.runInContext(src + '\n' + fn + '();', ctx); } catch (e) { calls.push(['THREW', e.message]); }
    const c = calls[0] || [];
    t(`${name}, ${fn.indexOf('jalali') > 0 ? 'Jalali' : 'Hijri'}: the visitor reads "${want}", no "administrator", no "Error" title`, calls.length === 1 && c[1] === want && !/administrator|مدیر/.test(c[0] + c[1]) && c[0] === '' && warns.length === 1, calls);
  }
}
console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
