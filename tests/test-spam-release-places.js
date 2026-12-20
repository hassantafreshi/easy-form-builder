/**
 * QA r8 B1 (G3-6): "Not spam" on an answer stored as spam.
 *  - The integrations of a released answer get the page the visitor sent the form from (the w_link stored with the
 *    entry) as page_url, not the owner's wp-admin page (HTTP_REFERER of the click).
 *  - A released answer takes its places as a normal send does: its unique values, one place of the form's entry
 *    limit and one place of each chosen choice with a capacity (a booking slot); only once.
 *  - When a place is full or the value is taken now: the entry is kept (moved back), nothing is booked twice, nothing
 *    is sent, the history says why, and the owner reads it in the answer of the action (notes).
 * Nothing leaves the site: wp_mail and HTTP are answered here. Runs on Pro (set here, the plan put back after).
 * Run: EFB_WP_ROOT=<site> node tests/test-spam-release-places.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
if (W.skipWithoutWp('spam release takes its places')) process.exit(0);

/* QA r9 B4: inventory (slots) and unique values are plan features: the test runs on Pro whatever the site's plan is,
   and puts the plan back at the end.
   QA r15 T3: exactly as stored (siteState() wrote the plan "3" back as the number 3), also when the run is stopped
   (W.keepSite, decision 23 on test sites). */
W.keepSite();
W.siteState({ plan: 1 });

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };

const fields = JSON.stringify([
  { key: 'nm', type: 'text', name: 'Name' },
  { key: 'em', type: 'email', name: 'E-mail', unique: '1' },
  { key: 'sl', type: 'select', name: 'Slot', inv_on: '1' },
  { key: 'oa', type: 'option', parent_key: 'sl', value: 'Monday 9:00', inv_cap: '1' },
  { key: 'ob', type: 'option', parent_key: 'sl', value: 'Tuesday 9:00', inv_cap: '5' },
]);
const A = ctl('f03-form', 'R8 B1 release free', fields, 'sendEmail=1&lim_total=5');
const B = ctl('f03-form', 'R8 B1 release full', fields, 'sendEmail=1&lim_total=1');
const rowsOf = (F, email, slot, opt) => JSON.stringify([
  { id_: F.ids.nm, name: 'Name', type: 'text', value: 'Held Visitor', amount: 2 },
  { id_: F.ids.em, name: 'E-mail', type: 'email', value: email, amount: 3 },
  { id_: F.ids.sl, name: 'Slot', type: 'select', value: slot, id_ob: F.ids[opt], amount: 4 },
]);
const a1 = ctl('f14-seed', A.form_id, rowsOf(A, 'free@example.test', 'Tuesday 9:00', 'ob'), 'entry_status=1').msg_id;
const b1 = ctl('f14-seed', B.form_id, rowsOf(B, 'taken@example.test', 'Monday 9:00', 'oa'), 'entry_status=1').msg_id;
const b0 = ctl('f14-seed', B.form_id, rowsOf(B, 'taken@example.test', 'Monday 9:00', 'oa'), '').msg_id;
/* QA r10 B4: the run removes what it made, the way the Forms screen deletes a form (its entries with their history and
   files, then efb_form_deleted: slots, unique values, drafts...), plus the two entry-limit counters. Also after a crash. */
let cleaned = false;
const cleanup = () => {
  if (cleaned) return;
  cleaned = true;
  W.wpEval(`global $wpdb; foreach (array(${Number(A.form_id)}, ${Number(B.form_id)}) as $f) {
  $wpdb->delete($wpdb->prefix . 'emsfb_form', array('form_id' => $f), array('%d'));
  \\Emsfb\\Privacy::delete_form_entries($f);
  do_action('efb_form_deleted', $f);
  \\Emsfb\\Rate_Limit::reset_scopes(array('lt:' . $f));
}`);
};
process.on('exit', () => { try { cleanup(); } catch (e) { console.log('[FAIL] the test forms could not be removed'); } });

const php = `
$fa = ${Number(A.form_id)}; $fb = ${Number(B.form_id)}; $a1 = ${Number(a1)}; $b1 = ${Number(b1)}; $b0 = ${Number(b0)};
$em = ${JSON.stringify(A.ids.em)}; $emb = ${JSON.stringify(B.ids.em)};
global $wpdb;
$page = home_url('/r8-contact-page/');
foreach (array($a1, $b1) as $id) {
  $c = $wpdb->get_var($wpdb->prepare("SELECT content FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id = %d", $id));
  $wpdb->update($wpdb->prefix . 'emsfb_msg_', array('content' => str_replace(str_replace('/', '\\\\/', home_url('/')) . '\\\\"', str_replace('/', '\\\\/', $page) . '\\\\"', $c)), array('msg_id' => $id));
  \\Emsfb\\Spam::record($id, array('too_fast'));
}
// Form A: the entry-limit counter exists (1 used of 5). Form B: full (1 of 1, b0 took it), b0 took Monday (1 of 1) and its e-mail.
\\Emsfb\\Rate_Limit::reserve_bucket(\\Emsfb\\Form_Gate::total_bucket($fa), 'lt:' . $fa, \\Emsfb\\Rate_Limit::NEVER, 5, 0);
\\Emsfb\\Rate_Limit::reserve_bucket(\\Emsfb\\Form_Gate::total_bucket($fb), 'lt:' . $fb, \\Emsfb\\Rate_Limit::NEVER, 1, 0);
$rowsB = json_decode(str_replace('\\\\"', '"', $wpdb->get_var($wpdb->prepare("SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", $fb))), true);
$itB = \\Emsfb\\Privacy::decode_content($wpdb->get_var($wpdb->prepare("SELECT content FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id = %d", $b0)));
$r = \\Emsfb\\Stock::reserve($fb, \\Emsfb\\Stock::claims($rowsB, $itB));
$ufB = \\Emsfb\\Unique_Values::unique_fields($rowsB);
\\Emsfb\\Unique_Values::claim($fb, array(array('f' => $emb, 'h' => \\Emsfb\\Unique_Values::vhash($fb, $emb, \\Emsfb\\Unique_Values::key($ufB[$emb], 'taken@example.test')))), $b0);
$n = array('mail' => 0, 'webhook' => 0, 'pages' => array());
add_filter('pre_wp_mail', function () use (&$n) { $n['mail']++; return true; }, 1);
add_filter('pre_http_request', function () { return array('headers' => array(), 'body' => '{"ok":true}', 'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array()); }, 1);
add_filter('efb_shield_side_effect_has_work', function () { return true; }, 99);
add_action('efb_after_form_integration', function ($c) use (&$n) { $n['webhook']++; $n['pages'][] = is_array($c) && isset($c['page_url']) ? $c['page_url'] : null; });
$_SERVER['HTTP_REFERER'] = admin_url('admin.php?page=Emsfb&entries=1');
wp_set_current_user(1);
if (!class_exists('\\\\Emsfb\\\\Entries')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/class-Emsfb-entries.php';
$stock = function ($fid) use ($wpdb) { return $wpdb->get_results($wpdb->prepare("SELECT option_id, used FROM {$wpdb->prefix}emsfb_stock_ WHERE form_id = %d ORDER BY option_id", $fid), ARRAY_A); };
$uq = function ($fid) use ($wpdb) { return $wpdb->get_results($wpdb->prepare("SELECT field_id, msg_id FROM {$wpdb->prefix}emsfb_uniq_ WHERE form_id = %d ORDER BY id", $fid), ARRAY_A); };
$opA = \\Emsfb\\Entries::apply_op($fa, 'unspam', array($a1));
$na = $n;
$ltA = \\Emsfb\\Rate_Limit::peek_bucket(\\Emsfb\\Form_Gate::total_bucket($fa));
$stA = $stock($fa); $uqA = $uq($fa);
\\Emsfb\\Entries::apply_op($fa, 'spam', array($a1));
$opA2 = \\Emsfb\\Entries::apply_op($fa, 'unspam', array($a1));
$ltA2 = \\Emsfb\\Rate_Limit::peek_bucket(\\Emsfb\\Form_Gate::total_bucket($fa));
$stA2 = $stock($fa); $uqA2 = $uq($fa);
$n0 = $n;
$opB = \\Emsfb\\Entries::apply_op($fb, 'unspam', array($b1));
$nb = array('mail' => $n['mail'] - $n0['mail'], 'webhook' => $n['webhook'] - $n0['webhook']);
$ltB = \\Emsfb\\Rate_Limit::peek_bucket(\\Emsfb\\Form_Gate::total_bucket($fb));
$stB = $stock($fb); $uqB = $uq($fb);
$st = $wpdb->get_var($wpdb->prepare("SELECT entry_status FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id = %d", $b1));
$logB = $wpdb->get_col($wpdb->prepare("SELECT CONCAT(action, ':', meta) FROM {$wpdb->prefix}emsfb_msg_log_ WHERE msg_id = %d ORDER BY log_id", $b1));
echo "\\n" . wp_json_encode(array('page' => $page, 'na' => $na, 'ltA' => $ltA, 'stA' => $stA, 'uqA' => $uqA, 'opA' => $opA, 'ltA2' => $ltA2, 'stA2' => $stA2, 'uqA2' => $uqA2, 'opA2' => $opA2,
  'nb' => $nb, 'ltB' => $ltB, 'stB' => $stB, 'uqB' => $uqB, 'st' => $st, 'logB' => $logB, 'opB' => $opB, 'a1' => $a1, 'b0' => $b0, 'b1' => $b1)) . "\\n";
`;
const out = W.wpEval(php).trim().split('\n').pop();
let R;
try { R = JSON.parse(out); } catch (e) { console.log('[FAIL] could not read the result: ' + out.slice(-600)); process.exit(1); }

// Free places (form A).
t('the released answer is sent (webhook once)', R.na.webhook === 1, R.na);
t('its integrations get the form page as page_url, not wp-admin', R.na.pages.length === 1 && R.na.pages[0] === R.page, R.na.pages);
t('it takes one place of the entry limit (1 -> 2 of 5)', R.ltA === 2, R.ltA);
t('it takes one place of the chosen slot (Tuesday 0 -> 1)', R.stA.length === 1 && Number(R.stA[0].used) === 1, R.stA);
t('it claims its unique e-mail for this entry', R.uqA.length === 1 && Number(R.uqA[0].msg_id) === Number(R.a1), R.uqA);
t('a free release has no note for the owner', !(R.opA.release_notes && R.opA.release_notes.length), R.opA);
t('spam and "Not spam" again take nothing twice (limit)', R.ltA2 === 2, R.ltA2);
t('... (slot)', R.stA2.length === 1 && Number(R.stA2[0].used) === 1, R.stA2);
t('... (unique value)', R.uqA2.length === 1, R.uqA2);
// Full places (form B).
t('a release into a full form keeps the entry (moved back, not deleted)', String(R.st) === '0', R.st);
t('the entry limit is not passed (1 of 1)', R.ltB === 1, R.ltB);
t('the full slot is not booked twice (Monday stays 1 of 1)', R.stB.length === 1 && Number(R.stB[0].used) === 1, R.stB);
t('the e-mail stays with the entry that had it', R.uqB.length === 1 && Number(R.uqB[0].msg_id) === Number(R.b0), R.uqB);
t('nothing is sent for it (no confirmation of a place it does not have)', R.nb.mail === 0 && R.nb.webhook === 0, R.nb);
t('the history says what was full', R.logB.some((l) => /^places:full/.test(l)), R.logB);
const notes = (R.opB && R.opB.release_notes) || [];
t('the owner reads a note in the answer of the action', notes.length === 1 && typeof notes[0] === 'string', R.opB);
t('... that names the full slot, the limit and the taken e-mail', notes.length === 1 && /Monday 9:00/.test(notes[0]) && /E-mail/.test(notes[0]) && /limit/i.test(notes[0]), notes);
cleanup();
/* QA r10 B4: the run leaves nothing behind: its two forms, their entries (with history), slots, unique values and
   entry-limit counters are removed (each run used to leave 2 forms and 3 entries on the site). */
const left = JSON.parse(W.wpEval(`global $wpdb; $f = array(${Number(A.form_id)}, ${Number(B.form_id)}); $in = implode(',', $f); $n = array();
foreach (array('emsfb_form' => 'form_id', 'emsfb_msg_' => 'form_id', 'emsfb_stock_' => 'form_id', 'emsfb_uniq_' => 'form_id') as $tb => $col) $n[$tb] = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}{$tb}'") ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}{$tb} WHERE {$col} IN ($in)") : 0;
$n['log'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}emsfb_msg_log_ WHERE msg_id IN (" . implode(',', array(${Number(a1)}, ${Number(b1)}, ${Number(b0)})) . ")");
$n['lt'] = 0; foreach ($f as $x) $n['lt'] += (int) \\Emsfb\\Rate_Limit::peek_bucket(\\Emsfb\\Form_Gate::total_bucket($x));
echo "\\n" . wp_json_encode($n);`).trim().split('\n').pop());
t('the test removes its forms, entries, history, slots, unique values and limit counters', Object.values(left).every((v) => v === 0), left);
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
