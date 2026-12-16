/**
 * P2 review of the builder, the accessibility check (includes/admin/assets/js/a11y-check-efb.js, pure audit / fix):
 *  B23 button text is judged on its button, its fix never makes text unreadable; B24 the fix changes only the reported
 *  colours; B25 / B34 the background is the step's as drawn (type none, gradient, picture, the step's own text colour);
 *  B27 the CAPTCHA tip only for a picture puzzle. And the page parts read as text: B26 (high-contrast switch words),
 *  B28 ("Go to field" keeps the panel open), B0 (Theme compatibility for a non-administrator, the OceanWP default).
 *
 *   node tests/test-p2-review-builder-a11y.js     (EFB_A11Y_JS=<file> runs it against another copy)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const file = process.env.EFB_A11Y_JS || path.join(__dirname, '..', 'includes', 'admin', 'assets', 'js', 'a11y-check-efb.js');
const C = require(file);

let pass = 0, fail = 0;
function t(label, actual, expected) {
  const ok = JSON.stringify(actual) === JSON.stringify(expected);
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + '  got ' + JSON.stringify(actual) + ' want ' + JSON.stringify(expected)); }
}
const base = (rows, r0, step) => [Object.assign({ type: 'form', steps: 1, val_timing: 'blur', thank_you: 'msg', captcha: '0' }, r0 || {}), Object.assign({ type: 'step', id_: '1', step: 1 }, step || {})].concat(rows);
const a7 = (rows, opts) => C.audit(rows, opts).filter((i) => i.rule === 'A7');

/* B23: yesNo text on its button */
{
  const yes = base([{ type: 'yesNo', id_: 'y1', name: 'OK?', step: 1, button_color: 'btn-darkb', el_text_color: 'text-colorDEfb-f8f8f8' }]);
  t('B23: near-white text on a dark button is fine', a7(yes).length, 0);
  const bad = base([{ type: 'yesNo', id_: 'y2', name: 'OK?', step: 1, button_color: 'btn-warning', el_text_color: 'text-colorDEfb-ffffff' }]);
  const i = a7(bad)[0];
  t('B23: white text on a yellow button is reported', [i && i.keys, i && i.fix], [['el_text_color'], 'default_colors']);
  const fixed = C.fix(bad, i);
  const to = fixed[2].el_text_color;
  t('B23: the fix gives a colour readable on that button', [to, a7(fixed).length], ['text-dark', 0]);
  const unknown = base([{ type: 'yesNo', id_: 'y3', name: 'OK?', step: 1, button_color: 'btn-somethingnew', el_text_color: 'text-colorDEfb-ffffff' }]);
  t('B23: an unknown button colour: no guess, no warning', a7(unknown).length, 0);
  const box = base([{ type: 'text', id_: 't1', name: 'A', step: 1, el_text_color: 'text-colorDEfb-333333' }], null, { step_bg_type: 'solid', step_bg_color: '#111111' });
  t('B23: text typed in a box is read on the white box, not the dark step', a7(box).length, 0);
}

/* B24: only the reported colour changes */
{
  const r = base([{ type: 'text', id_: 'c1', name: 'A', step: 1, label_text_color: 'colorDEfb-000000', message_text_color: 'colorDEfb-cccccc' }]);
  const i = a7(r)[0];
  const f = C.fix(r, i);
  t('B24: the compliant black label stays, the faint help text changes', [i.keys, f[2].label_text_color, f[2].message_text_color], [['message_text_color'], 'colorDEfb-000000', 'text-muted']);
}

/* B25 / B34: the step background as drawn */
{
  const white = base([{ type: 'text', id_: 'w1', name: 'A', step: 1, label_text_color: 'colorDEfb-ffffff' }], null, { step_bg_type: 'none', step_bg_color: '#1e3a8a' });
  t('B25: type none (an old dark colour kept): white labels on white are reported', a7(white).length, 1);
  const dark = base([{ type: 'text', id_: 'w2', name: 'A', step: 1, label_text_color: 'colorDEfb-ffffff' }], null, { step_bg_type: 'solid', step_bg_color: '#1e3a8a' });
  t('B25: a solid dark step: white labels are fine', a7(dark).length, 0);
  const auto = base([{ type: 'text', id_: 'w3', name: 'A', step: 1, label_text_color: 'colorDEfb-777777' }], null, { step_bg_type: 'solid', step_bg_color: '#1e3a8a', step_bg_text: 'auto' });
  t('B25: the step sets the text colour (step_bg_text): the label colour is not judged', a7(auto).length, 0);
  const pic = base([{ type: 'text', id_: 'w4', name: 'A', step: 1, label_text_color: 'colorDEfb-333333' }], null,
    { step_bg_type: 'image', step_bg_color: '#fef9c3', step_bg_image: 'https://example.com/a.jpg', step_bg_overlay: '#000000', step_bg_overlay_op: '55' });
  t('B34: a picture step (old light colour kept): dark labels on the dark overlay are reported', a7(pic).length, 1);
  const grad = base([{ type: 'text', id_: 'w5', name: 'A', step: 1, label_text_color: 'colorDEfb-333333' }], null,
    { step_bg_type: 'linear', step_bg_color: '#ffffff', step_bg_stops: '#ffffff 0,#000000 100' });
  t('B34: a gradient step is judged by its colours, not the stored solid colour', a7(grad).length, 1);
  const inherit = base([{ type: 'text', id_: 'w6', name: 'A', step: 1, label_text_color: 'colorDEfb-ffffff' }], { step_bg_type: 'solid', step_bg_color: '#000000' });
  t('B34: a step without its own background takes the form\'s', a7(inherit).length, 0);
  const mid = base([{ type: 'text', id_: 'w7', name: 'A', step: 1, label_text_color: 'colorDEfb-777777' }], null, { step_bg_type: 'solid', step_bg_color: '#808080' });
  const im = a7(mid)[0];
  t('B23: no readable colour on a mid grey: no one-click fix (only "Go to field")', [im.fix, C.fix(mid, Object.assign({}, im, { fix: 'default_colors' }))], [null, null]);
}

/* B27: the CAPTCHA tip */
{
  // captchaPicture: the add-on picture providers the server names (efb_var.captcha_picture)
  const cp = (kind, own) => C.audit(base([], Object.assign({ captcha: '1' }, own ? { captcha_provider: own } : {})), { captcha: kind, captchaPicture: ['hcaptcha'] }).filter((i) => i.rule === 'A11').length;
  t('B27: reCAPTCHA v2 and hCaptcha → tip', [cp('recaptcha_v2'), cp('hcaptcha')], [1, 1]);
  t('B27: Turnstile, reCAPTCHA v3, ALTCHA, the question, Friendly → no tip', ['turnstile', 'recaptcha_v3', 'altcha', 'question', 'friendly'].map((k) => cp(k)), [0, 0, 0, 0, 0]);
  t('B27: a form\'s own provider wins over the site\'s', [cp('recaptcha_v2', 'turnstile'), cp('turnstile', 'hcaptcha')], [0, 1]);
}

/* page parts, read as text */
{
  const js = fs.readFileSync(file, 'utf8');
  t('B28: "Go to field" opens the panel with refresh (an open panel of the field stays open)', /show_setting_window_efb\(issue\.field_id \+ '-id', \{ refresh: true \}\)/.test(js), true);
  t('B0: the box is disabled with a note for a non-administrator', /compatCan\(\)/.test(js) && /' disabled[ ']/.test(js) && /compatAdminOnly/.test(js), true);
  t('OceanWP: an untouched, never-saved box sends nothing (the theme default is not stored)', /if \(!compatCan\(\) \|\| v === \(auto \? '1' : '0'\)\) return \{\};/.test(js), true);
  const css = fs.readFileSync(path.join(__dirname, '..', 'includes', 'admin', 'assets', 'css', 'admin-hc-efb.css'), 'utf8');
  t('B26: high contrast: no attr(data-efb-on) (nothing sets it), the words come from --efb-hc-on / --efb-hc-off', [/attr\(data-efb-o/.test(css), /var\(--efb-hc-on, none\) \/ ""/.test(css), /--efb-hc-on'/.test(js)], [false, true, true]);
}

console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
