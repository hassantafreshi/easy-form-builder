/**
 * QA r7 B2: "Not spam" on an answer held only for being sent fast (too_fast) sends everything its held send
 * skipped - the e-mail, the SMS, Telegram, Google Sheets and the webhook / other add-on hooks - and only once:
 * marking it spam and "Not spam" again sends nothing more. An answer held for another reason (a trap field)
 * sends nothing, as before. Nothing really leaves the site: wp_mail, HTTP and the SMS gate are answered here.
 * Run: EFB_WP_ROOT=<site> node tests/test-spam-release-held.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
if (W.skipWithoutWp('spam release of held answers')) process.exit(0);

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };

const F = ctl('f03-form', 'R7 B2 release', JSON.stringify([
  { key: 'nm', type: 'text', name: 'Name' },
  { key: 'em', type: 'email', name: 'E-mail' },
  { key: 'mb', type: 'mobile', name: 'Mobile', smsnoti: '1' },
]), 'smsnoti=1&sendEmail=1');
const FID = F.form_id;
const rows = JSON.stringify([
  { id_: F.ids.nm, name: 'Name', type: 'text', value: 'Held Visitor', amount: 2 },
  { id_: F.ids.em, name: 'E-mail', type: 'email', value: 'held@example.test', amount: 3 },
  { id_: F.ids.mb, name: 'Mobile', type: 'mobile', value: '+15555550123', amount: 4 },
]);
const held = ctl('f14-seed', FID, rows, 'entry_status=1').msg_id;
const trap = ctl('f14-seed', FID, rows, 'entry_status=1').msg_id;

const php = `
$fid = ${Number(FID)}; $held = ${Number(held)}; $trap = ${Number(trap)};
\\Emsfb\\Spam::record($held, array('too_fast'));
\\Emsfb\\Spam::record($trap, array('honeypot', 'too_fast'));
$sms = EMSFB_PLUGIN_DIRECTORY . 'vendor/smssended/smsefb.php';
if (is_readable($sms)) { require_once $sms; (new \\Emsfb\\smssendefb())->add_sms_contact_efb($fid, '+15555550100', 'Got it [confirmation_code]', 'New answer [confirmation_code]', 'New answer', 'Reply'); }
$n = array('mail' => 0, 'sms' => 0, 'telegram' => 0, 'sheets' => 0, 'webhook' => 0, 'http' => 0);
add_filter('pre_wp_mail', function () use (&$n) { $n['mail']++; return true; }, 1);
add_filter('pre_http_request', function () use (&$n) { $n['http']++; return array('headers' => array(), 'body' => '{"ok":true}', 'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array()); }, 1);
add_filter('efb_shield_side_effect_has_work', function () { return true; }, 99);
add_filter('efb_shield_allow_side_effect', function ($ok, $c) use (&$n) { if (is_array($c) && ($c['channel'] ?? '') === 'sms') { $n['sms']++; return false; } return $ok; }, 99, 2);
add_action('efb_3rd_party_telegram_notify', function () use (&$n) { $n['telegram']++; });
add_action('efb_3rd_party_google_sheet_sync', function () use (&$n) { $n['sheets']++; });
add_action('efb_after_form_integration', function () use (&$n) { $n['webhook']++; });
wp_set_current_user(1);
if (!class_exists('\\\\Emsfb\\\\Entries')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/class-Emsfb-entries.php';
$snap = function () use (&$n) { return $n; };
\\Emsfb\\Entries::apply_op($fid, 'unspam', array($trap)); $a = $snap();
\\Emsfb\\Entries::apply_op($fid, 'unspam', array($held)); $b = $snap();
\\Emsfb\\Entries::apply_op($fid, 'spam', array($held));
\\Emsfb\\Entries::apply_op($fid, 'unspam', array($held)); $c = $snap();
global $wpdb;
$st = $wpdb->get_col($wpdb->prepare("SELECT entry_status FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id IN (%d, %d) ORDER BY msg_id", $held, $trap));
$log = $wpdb->get_col($wpdb->prepare("SELECT meta FROM {$wpdb->prefix}emsfb_msg_log_ WHERE msg_id = %d AND action = 'resend'", $held));
if (is_readable($sms)) (new \\Emsfb\\smssendefb())->delete_sms_contact_efb($fid);
echo "\\n" . wp_json_encode(array('trap' => $a, 'held' => $b, 'again' => $c, 'st' => $st, 'log' => $log, 'smsaddon' => is_readable($sms))) . "\\n";
`;
const out = W.wpEval(php).trim().split('\n').pop();
let R;
try { R = JSON.parse(out); } catch (e) { console.log('[FAIL] could not read the result: ' + out.slice(-400)); process.exit(1); }
const d = (x, y) => Object.fromEntries(Object.keys(y).map((k) => [k, y[k] - x[k]]));
const zero = { mail: 0, sms: 0, telegram: 0, sheets: 0, webhook: 0, http: 0 };
const first = d(R.trap, R.held);
const second = d(R.held, R.again);

t('"Not spam" on a trap-field entry sends nothing (as before)', Object.values(d(zero, R.trap)).every((v) => v === 0), R.trap);
t('"Not spam" on a too-fast entry sends the e-mail', first.mail >= 1, first);
t('... and asks to send the SMS (the SMS add-on is there)', !R.smsaddon || first.sms >= 1, first);
t('... and Telegram', first.telegram === 1, first);
t('... and Google Sheets', first.sheets === 1, first);
t('... and the webhook / other add-on hook (efb_after_form_integration)', first.webhook === 1, first);
t('marking it spam and "Not spam" again sends nothing more (once only)', Object.values(second).every((v) => v === 0), second);
t('both entries are normal again, nothing deleted', JSON.stringify(R.st) === JSON.stringify(['0', '0']), R.st);
t('the history says the held notification was sent, once', R.log.filter((m) => /^held:\d+$/.test(m)).length === 1, R.log);
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
