/**
 * QA r8 B6 (3): the payments "Download CSV" plan dialog (R7 C8) read "… is included in Free Plus — free Free Plus
 * costs nothing. It also unlocks …": the bold line ran into the body and said "free" twice. The bold line is now a
 * line of its own, and the body leaves out its first sentence ("Free Plus costs nothing.") right after it, so it reads
 * "… is included in Free Plus — free" / "It also unlocks advanced fields, …". Translated phrases are used the same
 * way (fa, ar); a one-sentence (owner's) body is kept whole. The dialog stays described by both lines.
 * Run: EFB_WP_ROOT=<site> node tests/test-pay-csv-dialog-wording-r8.js
 */
'use strict';
const W = require('./wp-env');
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('payments CSV dialog wording')) done();
const html = (loc) => W.wpEval(`switch_to_locale(${JSON.stringify(loc)}); wp_set_current_user(1); if (!class_exists('Emsfb\\\\Payments\\\\Export')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/payments/class-Emsfb-payment-admin-extra.php'; $m = new ReflectionMethod('Emsfb\\\\Payments\\\\Export', 'plan_dialog'); $m->setAccessible(true); echo "\\n@@" . $m->invoke(null, array());`).split('\n@@').pop();
for (const loc of ['en_US', 'fa_IR', 'ar']) {
  const h = html(loc);
  const d = (h.match(/<dialog[^>]*aria-describedby="([^"]+)"/) || [])[1] || '';
  const strong = (h.match(/<strong>([^<]*)<\/strong>/) || [])[1] || '';
  const text = h.replace(/<p class="description"[\s\S]*?<\/p>/, '').replace(/<[^>]+>/g, '\n').split('\n').map((s) => s.trim()).filter(Boolean);
  const si = text.indexOf(strong.trim()), body = text[si + 1] || '';
  t(`${loc}: the bold "included in Free Plus" line is a paragraph of its own`, new RegExp('<p[^>]*><strong>[^<]*</strong></p>').test(h), h.slice(0, 900));
  t(`${loc}: the dialog is described by both lines`, d.split(/\s+/).length >= 2 && d.split(/\s+/).every((id) => h.indexOf(`id="${id}"`) !== -1), d);
  t(`${loc}: no "free Free Plus costs nothing": the body goes on with what Free Plus also unlocks`, !/free Free Plus|Free Plus costs nothing/.test(strong + ' ' + body) && body.length > 20 && (loc !== 'en_US' || /^It also unlocks/.test(body)), { strong, body });
}
done();
