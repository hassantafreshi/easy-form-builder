/**
 * QA r9 A2 (decision 23, never double-book): a deleted entry gives back only the choice places it holds.
 * An answer stored as spam took no place of its choices (insert_message_db()); "Not spam" takes them (QA r8 B1) or,
 * when a choice is full by then, keeps the answer without a place. Deleting such an answer gave a place back anyway
 * (Stock::on_message_deleted() worked the places out from the answers), so the slot could be booked twice.
 * An owner's edit of an answer held as spam neither takes nor gives back places either: "Not spam" takes them later.
 * Run: EFB_WP_ROOT=<site> node tests/test-spam-stock-delete-once.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
if (W.skipWithoutWp('a deleted spam answer gives back only what it holds')) process.exit(0);

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const plan = ctl('state').emsfb_pro;
ctl('plan', '1');

const fields = JSON.stringify([
  { key: 'nm', type: 'text', name: 'Name' },
  { key: 'sl', type: 'select', name: 'Slot', inv_on: '1', inv_release: '1' },
  { key: 'oa', type: 'option', parent_key: 'sl', value: 'Monday 9:00', inv_cap: '1' },
  { key: 'ob', type: 'option', parent_key: 'sl', value: 'Tuesday 9:00', inv_cap: '5' },
]);
const F = ctl('f03-form', 'R9 A2 slots', fields, 'sendEmail=0');

const php = `
global $wpdb;
$fid = ${Number(F.form_id)}; $I = json_decode(${JSON.stringify(JSON.stringify(F.ids))}, true);
add_filter('pre_wp_mail', function () { return true; }, 1);
add_filter('pre_http_request', function () { return array('headers' => array(), 'body' => '{"ok":true}', 'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array()); }, 1);
wp_set_current_user(1);
if (!class_exists('\\\\Emsfb\\\\Entries')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/class-Emsfb-entries.php';
if (!\\Emsfb\\_Public::$instance_efb) new \\Emsfb\\_Public();
$form = \\Emsfb\\Spam::form_rows($fid);
$items = function ($day) use ($I) {
  $o = $day === 'mon' ? 'oa' : 'ob'; $v = $day === 'mon' ? 'Monday 9:00' : 'Tuesday 9:00';
  return array(array('id_' => $I['nm'], 'name' => 'Name', 'type' => 'text', 'value' => 'V', 'amount' => 2), array('id_' => $I['sl'], 'name' => 'Slot', 'type' => 'select', 'value' => $v, 'id_ob' => $I[$o], 'amount' => 3), array('type' => 'w_link', 'value' => home_url('/'), 'amount' => -1));
};
$store = function ($day, $spam) use ($wpdb, $fid, $items) {
  $wpdb->insert($wpdb->prefix . 'emsfb_msg_', array('form_id' => $fid, 'track' => 'R9A2' . strtoupper(wp_generate_password(6, false, false)), 'ip' => '203.0.113.22', 'form_title_x' => 'e2e', 'content' => str_replace('"', '\\\\"', wp_json_encode($items($day))), 'date' => wp_date('Y-m-d H:i:s'), 'read_date' => wp_date('Y-m-d H:i:s'), 'read_' => 0, 'read_by' => '', 'entry_status' => $spam ? 1 : 0));
  $id = (int) $wpdb->insert_id;
  if ($spam) \\Emsfb\\Spam::record($id, array('too_fast'));
  return $id;
};
// A bot held as spam takes nothing; a real visitor takes the places of its choices first (the send's order).
$held = function ($day) use ($store) { return $store($day, true); };
$visit = function ($day) use ($fid, $form, $items, $store) {
  $r = \\Emsfb\\Stock::reserve($fid, \\Emsfb\\Stock::claims($form, $items($day)));
  return $r['ok'] ? $store($day, false) : 0;
};
$used = function () use ($wpdb, $fid, $I) {
  $o = array('mon' => 0, 'tue' => 0);
  foreach ($wpdb->get_results($wpdb->prepare("SELECT option_id, used FROM {$wpdb->prefix}emsfb_stock_ WHERE form_id = %d", $fid), ARRAY_A) as $r) $o[$r['option_id'] === $I['oa'] ? 'mon' : 'tue'] = (int) $r['used'];
  return $o;
};
$del = function ($id) { \\Emsfb\\Privacy::purge_entries(array($id), 'delete', false); };
$unspam = function ($id) use ($fid) { return \\Emsfb\\Entries::apply_op($fid, 'unspam', array($id)); };
$out = array();

// T1, the report: a held bot chose Monday, a real visitor then took Monday (1 of 1); "Not spam" finds it full;
// the owner deletes the bot's answer, as the note suggests; a new visitor tries Monday.
$h1 = $held('mon');
$v1 = $visit('mon');
$op = $unspam($h1);
$out['t1_note'] = isset($op['release_notes']) ? count($op['release_notes']) : 0;
$out['t1_before'] = $used();
$del($h1);
$out['t1_after'] = $used();
$out['t1_next'] = $visit('mon');

// T2: a held answer that was never released is deleted (a real visitor holds one Tuesday place).
$v2 = $visit('tue');
$h2 = $held('tue');
$b = $used(); $del($h2); $out['t2'] = array($b, $used());
$del($v2);

// T3: a released answer that took its place gives it back on delete.
$h3 = $held('tue');
$unspam($h3);
$b = $used(); $del($h3); $out['t3'] = array($b, $used());

// T4: an ordinary entry gives its place back (unchanged).
$v4 = $visit('tue');
$b = $used(); $del($v4); $out['t4'] = array($b, $used());

// T5: the owner edits a held answer from Monday to Tuesday: nothing is taken or given back now; "Not spam" then takes Tuesday.
$h5 = $held('mon');
$c = $wpdb->get_var($wpdb->prepare("SELECT content FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id = %d", $h5));
$b = $used();
$r = \\Emsfb\\Entries::update($h5, md5((string) $c), array(array('id_' => $I['sl'], 'value' => $I['ob'])), 'fix');
$out['t5_edit_ok'] = !empty($r['ok']) || !empty($r['success']);
$out['t5_edit_raw'] = isset($r['code']) ? $r['code'] : '';
$out['t5'] = array($b, $used());
$unspam($h5);
$out['t5_release'] = $used();
echo "\\n" . wp_json_encode($out) . "\\n";
`;
const raw = W.wpEval(php).trim().split('\n').pop();
let R;
try { R = JSON.parse(raw); } catch (e) { console.log('[FAIL] could not read the result: ' + raw.slice(-800)); process.exit(1); }

t('T1 "Not spam" into the full Monday keeps the answer without a place (one note)', R.t1_note === 1, R.t1_note);
t('T1 Monday is 1 of 1 (the real visitor) before the delete', R.t1_before.mon === 1, R.t1_before);
t('T1 deleting the released-but-full answer gives nothing back (Monday stays 1)', R.t1_after.mon === 1, R.t1_after);
t('T1 so a new visitor cannot book Monday twice', R.t1_next === 0, R.t1_next);
t('T2 deleting a held answer never released gives nothing back (Tuesday stays 1)', R.t2[0].tue === 1 && R.t2[1].tue === 1, R.t2);
t('T3 a released answer that took Tuesday gives it back on delete', R.t3[1].tue === R.t3[0].tue - 1, R.t3);
t('T4 an ordinary entry gives its place back on delete', R.t4[1].tue === R.t4[0].tue - 1, R.t4);
t('T5 the owner can edit a held answer', R.t5_edit_ok, R.t5_edit_raw);
t('T5 the edit gives back no Monday place it never took (Monday stays 1)', R.t5[1].mon === R.t5[0].mon, R.t5);
t('T5 the edit takes no Tuesday place for a held answer', R.t5[1].tue === R.t5[0].tue, R.t5);
t('T5 "Not spam" then takes Tuesday once', R.t5_release.tue === R.t5[1].tue + 1 && R.t5_release.mon === R.t5[1].mon, [R.t5, R.t5_release]);

if (plan !== undefined && plan !== null) ctl('plan', String(plan));
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
