/**
 * F16 phase 2 "I": the accessibility check of the builder (includes/admin/assets/js/a11y-check-efb.js) in Node —
 * every rule A1…A12 on a form that breaks it and on one that does not, the order (problems first), and the one-click
 * fixes (a copy is changed, the form given is not; an issue without a fix gives null).
 *
 *   node tests/test-a11y-audit.js
 */
'use strict';
const path = require('path');
const C = require(path.join(__dirname, '..', 'includes', 'admin', 'assets', 'js', 'a11y-check-efb.js'));

let pass = 0, fail = 0;
function t(label, actual, expected) {
  const ok = JSON.stringify(actual) === JSON.stringify(expected);
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + '  got ' + JSON.stringify(actual) + ' want ' + JSON.stringify(expected)); }
}
const base = (rows, r0) => [Object.assign({ type: 'form', steps: 2, val_timing: 'blur', thank_you: 'msg', captcha: '0' }, r0 || {}), { type: 'step', id_: '1', step: 1 }].concat(rows);
const rules = (list, o) => C.audit(list, o).map((i) => i.rule);
const one = (list, rule) => C.audit(list).find((i) => i.rule === rule);

/* a clean form */
const clean = base([
  { type: 'text', id_: 'a1', name: 'Full name', step: 1, placeholder: 'Sara' },
  { type: 'email', id_: 'a2', name: 'E-mail', step: 1, autocomplete: '' },
  { type: 'html', id_: 'a3', name: '', step: 1, value: '<h2>Hi</h2><h3>More</h3><img src="x.png" alt="Logo">' },
  { type: 'link', id_: 'a4', step: 1, value: 'Read the privacy policy' },
]);
t('a clean form: nothing', rules(clean), []);

/* A1 / A2 */
t('A1: hidden label and no label text → error', [one(base([{ type: 'text', id_: 'b1', name: '', hflabel: '1', step: 1 }]), 'A1').severity, rules(base([{ type: 'text', id_: 'b1', name: '', hflabel: '1', step: 1 }]))], ['error', ['A1']]);
t('A1: an HTML block needs no label', rules(base([{ type: 'html', id_: 'b2', name: '', hflabel: '1', step: 1 }])), []);
const a2 = base([{ type: 'text', id_: 'b3', name: 'City', hflabel: 1, placeholder: 'Your city', step: 1 }]);
t('A2: hidden label, only a placeholder → warning with a fix', [one(a2, 'A2').severity, one(a2, 'A2').fix], ['warning', 'show_label']);
const a2b = base([{ type: 'text', id_: 'b4', name: '', hflabel: '1', placeholder: 'Your city', step: 1 }]);
t('A1 wins over A2 (no label text at all)', rules(a2b), ['A1']);
const f2 = C.fix(a2, one(a2, 'A2'));
t('A2 fix: the label is shown; the original is not changed', [f2[2].hflabel, a2[2].hflabel], ['0', 1]);
const a2c = base([{ type: 'text', id_: 'b5', name: '', hflabel: '1', placeholder: 'Your city', step: 1 }]);
t('A2 fix with no label text: the placeholder becomes the label', C.fix(a2c, { rule: 'A2', fix: 'show_label', field_id: 'b5' })[2].name, 'Your city');

/* A3 */
const a3 = base([{ type: 'text', id_: 'c1', name: 'Name', step: 1 }, { type: 'text', id_: 'c2', name: ' name ', step: 1 }, { type: 'text', id_: 'c3', name: 'Name', step: 2 }]);
t('A3: the same label twice in one step (case and spaces ignored); another step is fine', C.audit(a3).filter((i) => i.rule === 'A3').map((i) => [i.field_id, i.other]), [['c2', 'c1']]);

/* A4 */
const long = 'Please type your full postal address including the postcode';
const a4 = base([{ type: 'text', id_: 'd1', name: 'Address', placeholder: long, step: 1 }]);
t('A4: a placeholder over 40 characters → info, fix moves it', [one(a4, 'A4').severity, one(a4, 'A4').fix], ['info', 'move_placeholder']);
const f4 = C.fix(a4, one(a4, 'A4'));
t('A4 fix: placeholder → help text', [f4[2].message, f4[2].placeholder], [long, '']);
t('A4: no fix when there is help text already', one(base([{ type: 'text', id_: 'd2', name: 'A', placeholder: long, message: 'Help', step: 1 }]), 'A4').fix, null);
t('A4: 40 characters is fine', rules(base([{ type: 'text', id_: 'd3', name: 'A', placeholder: 'x'.repeat(40), step: 1 }])), []);

/* A5 */
const a5 = base([{ type: 'imgRadio', id_: 'e1', name: 'Pick', step: 1 }, { type: 'option', id_: 'e2', parent: 'e1', value: 'Cat' }, { type: 'option', id_: 'e3', parent: 'e1', value: '' }]);
t('A5: a picture choice without a text → error (count)', [one(a5, 'A5').severity, one(a5, 'A5').count], ['error', 1]);

/* A6 */
t('A6: vague link texts in en, fa, ar', ['Click here', 'اینجا', 'اضغط هنا', 'Read more…'].map((v) => rules(base([{ type: 'link', id_: 'f1', value: v, step: 1 }]))), [['A6'], ['A6'], ['A6'], ['A6']]);

/* A7 */
const a7 = base([{ type: 'text', id_: 'g1', name: 'A', step: 1, label_text_color: 'colorDEfb-bbbbbb', el_text_color: 'text-labelEfb' }]);
t('A7: a light custom colour on white → warning with the contrast', [one(a7, 'A7').ratio, one(a7, 'A7').keys], [1.9, ['label_text_color']]);
t('A7: dark enough is fine', rules(base([{ type: 'text', id_: 'g2', name: 'A', step: 1, label_text_color: 'colorDEfb-333333' }])), []);
const a7s = base([{ type: 'text', id_: 'g3', name: 'A', step: 1, label_text_color: 'colorDEfb-333333' }]);
a7s[1].step_bg_type = 'solid'; a7s[1].step_bg_color = '#202020';
t('A7: read on the step\'s own background (F19)', rules(a7s), ['A7']);
t('A7 fix: the default colour classes', C.fix(a7, one(a7, 'A7'))[2].label_text_color, 'text-labelEfb');
t('contrast: black on white is 21', Math.round(C.contrast('#000000', '#ffffff')), 21);

/* A8, A11, A12 (row 0) */
t('A8: a timed redirect → warning', rules(base([], { thank_you: 'rdrct' })), ['A8']);
t('A11: a picture CAPTCHA → info', rules(base([], { captcha: '1' }), { captcha: 'recaptcha_v2' }), ['A11']);
t('A11: not when the page says the CAPTCHA has another way', rules(base([], { captcha: '1' }), { captcha: 'other' }), []);
const a12 = base([], { val_timing: 'change' });
t('A12: errors while typing (an older form) → info with "Switch to recommended"', [one(a12, 'A12').severity, one(a12, 'A12').fix], ['info', 'timing_blur']);
t('A12: no val_timing at all counts as the old way', rules([{ type: 'form' }]), ['A12']);
t('A12 fix: val_timing blur', C.fix(a12, one(a12, 'A12'))[0].val_timing, 'blur');

/* A9 */
const a9 = base([{ type: 'email', id_: 'h1', name: 'E-mail', autocomplete: 'off', step: 1 }]);
t('A9: autofill off on a personal field → warning with a fix', one(a9, 'A9').fix, 'autocomplete_on');
t('A9 fix: autofill back to automatic', C.fix(a9, one(a9, 'A9'))[2].autocomplete, '');
t('A9: a non-personal field may turn it off', rules(base([{ type: 'number', id_: 'h2', name: 'Qty', autocomplete: 'off', step: 1 }])), []);

/* A10 */
t('A10: an image without alt', one(base([{ type: 'html', id_: 'i1', value: '<p><img src="a.png"></p>', step: 1 }]), 'A10').images, 1);
t('A10: a skipped heading level (h2 → h4)', one(base([{ type: 'html', id_: 'i2', value: '<h2>A</h2><h4>B</h4>', step: 1 }]), 'A10').skip, true);
t('A10: the stored quote marks are read', rules(base([{ type: 'html', id_: 'i3', value: '<img src=@efb@dq#a.png@efb@dq# alt=@efb@dq#A@efb@dq#>', step: 1 }])), []);

/* order and safety */
const mixed = base([{ type: 'text', id_: 'j1', name: '', hflabel: '1', step: 2 }, { type: 'email', id_: 'j2', name: 'E', autocomplete: 'off', step: 1 }], { val_timing: 'change' });
t('problems first, then checks, then tips', C.audit(mixed).map((i) => i.severity), ['error', 'warning', 'info']);
t('an issue without a fix gives null', C.fix(mixed, C.audit(mixed)[0]), null);
t('no rows, no crash', [C.audit(null), C.audit([])], [[], []]);
t('a field label with markup is read as text', one(base([{ type: 'text', id_: 'k1', name: '<b></b>', hflabel: '1', step: 1 }]), 'A1').rule, 'A1');

console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
