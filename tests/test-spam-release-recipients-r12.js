/**
 * QA r12 S2 (decision 23): "Not spam" on an answer held for being sent too fast notifies exactly who a normal submit
 * of that answer would have notified, once:
 *  - the owner's copy to the form's own address(es) AND the site's support address (Settings › emailSupporter),
 *    as the submit does (it adds the support address to every form notification);
 *  - a form WITHOUT its own address: the support address (the r11 release mailed nobody: history "held:0");
 *  - the visitor's copy to the e-mail field the form sends to (email_to) and to every e-mail field marked "notify";
 *  - a matching notification rule replaces the owner's copy (form address and support address), as on submit;
 *  - marking it spam and "Not spam" again sends nothing more;
 *  - the manual "Resend notification" (original) is unchanged: the form's address and the visitor's copy.
 * Nothing leaves the site: wp_mail and HTTP are answered here.
 * Run: EFB_WP_ROOT=<site> node tests/test-spam-release-recipients-r12.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
if (W.skipWithoutWp('spam release recipients')) process.exit(0);

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };

const SUPPORT = 'support-r12s@example.test';
const fields = JSON.stringify([
  { key: 'nm', type: 'text', name: 'Name' },
  { key: 'em', type: 'email', name: 'E-mail' },
  { key: 'em2', type: 'email', name: 'Second e-mail', noti: '1' },
]);
const cases = [
  { label: 'form WITH its own address', row0: 'sendEmail=1&email=' + encodeURIComponent('owner-r12s@example.test') },
  { label: 'form WITHOUT its own address', row0: 'sendEmail=1&email=' },
];

const run = (fid, held, rows) => {
  const php = `
$fid = ${Number(fid)}; $held = ${Number(held)};
$st0 = get_setting_Emsfb('decoded'); $old_sup = is_object($st0) && isset($st0->emailSupporter) ? $st0->emailSupporter : null;
$fn = get_efbFunction(); $st0->emailSupporter = ${JSON.stringify(SUPPORT)}; $fn->set_setting_Emsfb($st0, ${JSON.stringify(SUPPORT)});
\\Emsfb\\Spam::record($held, array('too_fast'));
$to = array();
add_filter('pre_wp_mail', function ($p, $a) use (&$to) { foreach ((array) $a['to'] as $x) $to[] = strtolower(trim($x)); return true; }, 0, 2);
add_filter('pre_http_request', function () { return array('headers' => array(), 'body' => '{}', 'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array()); }, 0);
wp_set_current_user(1);
if (!class_exists('\\\\Emsfb\\\\Entries')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/class-Emsfb-entries.php';
\\Emsfb\\Entries::apply_op($fid, 'unspam', array($held)); $first = $to; $to = array();
\\Emsfb\\Entries::apply_op($fid, 'spam', array($held));
\\Emsfb\\Entries::apply_op($fid, 'unspam', array($held)); $again = $to; $to = array();
\\Emsfb\\Entries::resend(array($held), 'original'); $manual = $to;
global $wpdb;
$log = $wpdb->get_col($wpdb->prepare("SELECT meta FROM {$wpdb->prefix}emsfb_msg_log_ WHERE msg_id = %d AND action = 'resend'", $held));
$st1 = get_setting_Emsfb('decoded'); $st1->emailSupporter = $old_sup; $fn->set_setting_Emsfb($st1, (string) $old_sup);
echo "\\n" . wp_json_encode(array('first' => $first, 'again' => $again, 'manual' => $manual, 'log' => $log)) . "\\n";`;
  const out = W.wpEval(php).trim().split('\n').pop();
  return JSON.parse(out);
};

for (const c of cases) {
  const F = ctl('f03-form', 'R12 S2 ' + c.label, fields, c.row0);
  const own = /email=([^&]+)/.exec(c.row0) ? decodeURIComponent(/email=([^&]*)/.exec(c.row0)[1]) : '';
  const rows = JSON.stringify([
    { id_: F.ids.nm, name: 'Name', type: 'text', value: 'Held Visitor', amount: 2 },
    { id_: F.ids.em, name: 'E-mail', type: 'email', value: 'visitor-r12s@example.test', amount: 3 },
    { id_: F.ids.em2, name: 'Second e-mail', type: 'email', value: 'copy-r12s@example.test', amount: 4 },
  ]);
  const held = ctl('f14-seed', F.form_id, rows, 'entry_status=1').msg_id;
  let R;
  try { R = run(F.form_id, held, rows); } catch (e) { t(c.label + ': result readable', false, String(e).slice(0, 400)); ctl('f14-purge-form', F.form_id); continue; }
  const got = [...R.first].sort();
  const want = [own, SUPPORT, 'visitor-r12s@example.test', 'copy-r12s@example.test'].filter(Boolean).sort();
  t(`${c.label}: "Not spam" notifies exactly who a normal submit would (${want.join(', ')})`, JSON.stringify(got) === JSON.stringify(want), got);
  t(`${c.label}: the site's support address gets the owner's copy`, got.includes(SUPPORT), got);
  t(`${c.label}: each address once`, new Set(got).size === got.length, got);
  t(`${c.label}: spam and "Not spam" again sends nothing more`, R.again.length === 0, R.again);
  t(`${c.label}: the history says how many were notified, once`, R.log.filter((m) => /^held:\d+$/.test(m)).length === 1 && R.log.includes('held:' + want.length), R.log);
  const manualWant = [own, 'visitor-r12s@example.test'].filter(Boolean).sort();
  t(`${c.label}: the manual "Resend notification" (original) is unchanged`, JSON.stringify([...R.manual].sort()) === JSON.stringify(manualWant), R.manual);
  ctl('f14-purge-form', F.form_id);
}

/* A matching notification rule replaces the owner's copy, as on submit (the support address too). */
{
  const F = ctl('f03-form', 'R12 S2 rule', fields, 'sendEmail=1&email=' + encodeURIComponent('owner-r12s@example.test'));
  const rule = [{ id: 'nr_sales', name: 'Sales', enabled: true, priority: 10, recipient: 'sales-r12s@example.test', subject: 'Sales', template: 'default',
    conditions: { type: 'group', operator: 'AND', items: [{ type: 'condition', source: 'field', field_id: F.ids.nm, compare: 'is', value: 'Held Visitor' }] } }];
  ctl('f14-form-key', F.form_id, 'notification_rules', JSON.stringify(rule));
  const rows = JSON.stringify([
    { id_: F.ids.nm, name: 'Name', type: 'text', value: 'Held Visitor', amount: 2 },
    { id_: F.ids.em, name: 'E-mail', type: 'email', value: 'visitor-r12s@example.test', amount: 3 },
  ]);
  const held = ctl('f14-seed', F.form_id, rows, 'entry_status=1').msg_id;
  const R = run(F.form_id, held, rows);
  const got = [...R.first].sort();
  t('a matching notification rule: its address and the visitor, not the owner\'s nor the support address (as on submit)', got.includes('sales-r12s@example.test') && !got.includes('owner-r12s@example.test') && !got.includes(SUPPORT) && got.includes('visitor-r12s@example.test'), got);
  ctl('f14-purge-form', F.form_id);
}

console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
