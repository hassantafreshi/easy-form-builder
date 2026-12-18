/**
 * QA round 6 G1-1: the amounts a visitor sees use one digit system per page and put the minus sign where the language
 * puts it; Toman (IRT) reads "… تومان" and Rial (IRR) "ریال …" without ".00" (both have no minor unit in practice).
 * The stored amount (minor units at exponent 2) is not reinterpreted: only the display changes.
 *
 * Run: node tests/test-pay-money-display.js
 */
'use strict';
const path = require('path');
const fs = require('fs');
const core = require(path.join(__dirname, '..', 'public', 'assets', 'js', 'payment-core-efb.js'));
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const strip = (s) => String(s).replace(/[‎‏؜⁦-⁩]/g, '');
const TOMAN_FA = '%s تومان';

// Toman and Rial: no decimals, the language's digits, the word instead of the code.
let s = core.format(45000000, 'IRT', 'fa_IR', '', null, TOMAN_FA);
t('fa_IR IRT 450,000: "۴۵۰٬۰۰۰ تومان", no IRT, no decimals', strip(s) === '۴۵۰٬۰۰۰ تومان', s);
s = core.format(45000000, 'IRR', 'fa_IR', '');
t('fa_IR IRR 450,000: the word ریال, Persian digits, no decimals', /ریال/.test(s) && strip(s).indexOf('۴۵۰٬۰۰۰') !== -1 && !/[٫.]/.test(s), s);
s = core.format(45000000, 'IRR', 'ar', '');
t('ar IRR 450,000: Arabic-Indic digits, no decimals', strip(s).indexOf('٤٥٠٬٠٠٠') !== -1 && !/[٫.]\s*[٠0]/.test(strip(s).replace('ر.إ.', '')), s);
s = core.format(45000000, 'IRT', 'en_US', '');
t('en_US IRT: "450,000 Toman" (the phrase, Latin digits)', s === '450,000 Toman', s);
s = core.format(12345, 'IRR', 'fa_IR', '');
t('IRR with a fraction (old data, 123.45): the fraction is still shown, nothing hidden', strip(s).indexOf('۱۲۳٫۴۵') !== -1, s);
s = core.format(-45000000, 'IRT', 'fa_IR', '', null, TOMAN_FA);
t('fa_IR IRT negative: the minus sign comes before the number as Persian writes it, inside one isolate', /^⁨?[‎]?−/.test(s.replace(/^\u200F?⁨/, '')) && strip(s) === '−۴۵۰٬۰۰۰ تومان', s);

// One digit system per page: by default the site language decides; an owner's choice still wins.
s = core.format(1250, 'USD', 'fa_IR', '');
t('fa_IR USD by default: Persian digits (as the rest of a Persian page)', /[۰-۹]/.test(s) && !/[0-9]/.test(s), s);
s = core.format(1250, 'USD', 'ar', 'auto');
t('ar USD "auto": Arabic-Indic digits', /[٠-٩]/.test(s) && !/[0-9]/.test(s), s);
s = core.format(1250, 'USD', 'en_US', '');
t('en_US USD by default: $12.50', s === '$12.50', s);
s = core.format(1250, 'USD', 'fa_IR', 'latn');
t('fa_IR with the owner\'s explicit 0-9: Latin digits', /12\.50/.test(strip(s)), s);
s = core.format(1250, 'USD', 'de_DE', 'locale');
t('de_DE with "locale": the language\'s own (Latin) digits', /12,50/.test(s), s);
s = core.format(-500, 'EUR', 'fa_IR', '');
t('fa_IR EUR negative: minus from the locale (U+2212), not a hand-made prefix', strip(s).indexOf('−') !== -1 && strip(s).indexOf('-') === -1, s);

// The field resolves to "auto" when the owner never chose, so the page follows the site language.
t('resolve(): pf_digits unset -> "auto"', core.resolve({ id_: 'x', type: 'efbmock' }, {}, {}).digits === 'auto');
t('resolve(): pf_digits "latn" kept as the owner\'s override', core.resolve({ id_: 'x', type: 'efbmock', pf_digits: 'latn' }, {}, {}).digits === 'latn');

// The runtime uses that default and the locale's minus sign (no hand-made "−" before the amount).
const rt = fs.readFileSync(path.join(__dirname, '..', 'public', 'assets', 'js', 'payment-runtime-efb.js'), 'utf8');
t('runtime: data-digits other than latn/locale is the site default (no forced "latn")', !/=== 'locale' \? 'locale' : 'latn'/.test(rt) && !/!== 'locale'\) return String\(n\)/.test(rt));
t('runtime: the discount line passes a negative amount to the formatter', !/\(neg \? '\\u2212' : ''\) \+ fmt/.test(rt));
t('runtime: the Toman phrase reaches the formatter', /T\('toman'\)/.test(rt));
const fe = fs.readFileSync(path.join(__dirname, '..', 'includes', 'payments', 'class-Emsfb-payment-frontend.php'), 'utf8');
t('frontend: the runtime gets the existing "%s Toman" phrase', /'toman'\s*=>\s*\/\*[^*]*\*\/\s*__\( '%s Toman'/.test(fe));

console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
