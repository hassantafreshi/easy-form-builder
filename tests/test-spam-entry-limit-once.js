/**
 * QA r9 A1 (decision 23): every entry takes exactly one place of the form's entry limit, whatever way it came in.
 * An answer stored as spam takes no place; "Not spam" takes one (QA r8 B1). The counter of the limit starts from the
 * entries, so that start must leave out a spam answer that holds no place, or "Not spam" counts it twice and the next
 * real visitor reads "This form has reached its limit" too early. A released answer that found the form full holds
 * no place either, and a deleted entry gives back only what it held.
 * Each case: a form with a limit of N, a mix of held, released and deleted entries, then real visitors (the send's own
 * Form_Gate::reserve_for_submit) until the form is full; the number let in must be exactly N minus the places held.
 * Nothing leaves the site: wp_mail and HTTP are answered here.
 * Run: EFB_WP_ROOT=<site> node tests/test-spam-entry-limit-once.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
if (W.skipWithoutWp('entry limit counts each entry once')) process.exit(0);

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const plan = ctl('state').emsfb_pro;
ctl('plan', '1');

const fields = JSON.stringify([{ key: 'nm', type: 'text', name: 'Name' }]);
const forms = {};
for (const [k, n] of [['s1', 3], ['s2', 3], ['s3', 2], ['s4', 2], ['s5', 2], ['s6', 3]]) forms[k] = { n, id: ctl('f03-form', 'R9 A1 ' + k, fields, 'sendEmail=0&lim_total=' + n).form_id };

const php = `
global $wpdb;
$F = json_decode(${JSON.stringify(JSON.stringify(forms))}, true);
add_filter('pre_wp_mail', function () { return true; }, 1);
add_filter('pre_http_request', function () { return array('headers' => array(), 'body' => '{"ok":true}', 'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array()); }, 1);
wp_set_current_user(1);
if (!class_exists('\\\\Emsfb\\\\Entries')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/class-Emsfb-entries.php';
$rows0 = function ($fid) { return \\Emsfb\\Spam::form_rows($fid); };
// An entry as the plugin stores it; $spam = held as spam (too fast), with its reason in the history.
$entry = function ($fid, $spam = false) use ($wpdb) {
  $rows = array(array('id_' => 'x', 'name' => 'Name', 'type' => 'text', 'value' => 'V', 'amount' => 2), array('type' => 'w_link', 'value' => home_url('/'), 'amount' => -1));
  $wpdb->insert($wpdb->prefix . 'emsfb_msg_', array('form_id' => $fid, 'track' => 'R9A1' . strtoupper(wp_generate_password(6, false, false)), 'ip' => '203.0.113.21', 'form_title_x' => 'e2e', 'content' => str_replace('"', '\\\\"', wp_json_encode($rows)), 'date' => wp_date('Y-m-d H:i:s'), 'read_date' => wp_date('Y-m-d H:i:s'), 'read_' => 0, 'read_by' => '', 'entry_status' => $spam ? 1 : 0));
  $id = (int) $wpdb->insert_id;
  if ($spam) \\Emsfb\\Spam::record($id, array('too_fast'));
  return $id;
};
// A real visitor: the send takes its place first (refused when full), then the entry is stored.
$visit = function ($fid) use ($rows0, $entry) {
  $r = \\Emsfb\\Form_Gate::reserve_for_submit($rows0($fid)[0], array(), $fid, array('cookie' => ''));
  if (is_wp_error($r)) return $r->get_error_code();
  $entry($fid);
  return 'in';
};
$fill = function ($fid) use ($visit) { $n = 0; for ($i = 0; $i < 10; $i++) { if ($visit($fid) !== 'in') break; $n++; } return $n; };
$unspam = function ($fid, $id) { return \\Emsfb\\Entries::apply_op($fid, 'unspam', array($id)); };
$lt = function ($fid) { return \\Emsfb\\Rate_Limit::peek_bucket(\\Emsfb\\Form_Gate::total_bucket($fid)); };
$out = array();

// S1, the report: a bot is held, a real visitor sends (the counter starts), the owner clicks "Not spam".
$f = $F['s1']['id'];
$h = $entry($f, true);
$out['s1_first'] = $visit($f);
$op = $unspam($f, $h);
$out['s1_lt'] = $lt($f);
$out['s1_note'] = isset($op['release_notes']) ? $op['release_notes'] : array();
$out['s1_more'] = $fill($f);

// S2: two held, one active before the counter; one release takes the last place, the other finds it full;
// then an active entry is deleted (the counter is rebuilt from the entries).
$f = $F['s2']['id'];
$h1 = $entry($f, true); $h2 = $entry($f, true); $a1 = $entry($f);
$out['s2_v'] = $visit($f);
$unspam($f, $h1);
$op = $unspam($f, $h2);
$out['s2_full_note'] = isset($op['release_notes']) ? $op['release_notes'] : array();
$out['s2_lt_before'] = $lt($f);
\\Emsfb\\Privacy::purge_entries(array($a1), 'delete', false);
$out['s2_used'] = \\Emsfb\\Form_Gate::total_used($f);
$out['s2_more'] = $fill($f);

// S3: no counter yet when "Not spam" is clicked.
$f = $F['s3']['id'];
$h = $entry($f, true); $entry($f);
$op = $unspam($f, $h);
$out['s3_note'] = isset($op['release_notes']) ? $op['release_notes'] : array();
$out['s3_used'] = \\Emsfb\\Form_Gate::total_used($f);
$out['s3_more'] = $fill($f);

// S4: a held answer is deleted without being released; another stays held.
$f = $F['s4']['id'];
$entry($f); $h1 = $entry($f, true); $entry($f, true);
\\Emsfb\\Privacy::purge_entries(array($h1), 'delete', false);
$out['s4_used'] = \\Emsfb\\Form_Gate::total_used($f);
$out['s4_more'] = $fill($f);

// S5: a released answer that found the form full stays in the entries; a delete rebuilds the counter.
$f = $F['s5']['id'];
$a1 = $entry($f); $h = $entry($f, true);
$out['s5_v'] = $visit($f);
$op = $unspam($f, $h);
$out['s5_note'] = isset($op['release_notes']) ? $op['release_notes'] : array();
\\Emsfb\\Privacy::purge_entries(array($a1), 'delete', false);
$out['s5_used'] = \\Emsfb\\Form_Gate::total_used($f);
$out['s5_more'] = $fill($f);

// S6: an older site: an answer released before places were taken (active, spam reason, no "places" history)
// still counts as it always did; nothing is given back silently.
$f = $F['s6']['id'];
$old = $entry($f, true);
$wpdb->update($wpdb->prefix . 'emsfb_msg_', array('entry_status' => 0), array('msg_id' => $old));
$out['s6_used'] = \\Emsfb\\Form_Gate::total_used($f);
$out['s6_more'] = $fill($f);
echo "\\n" . wp_json_encode($out) . "\\n";
`;
const raw = W.wpEval(php).trim().split('\n').pop();
let R;
try { R = JSON.parse(raw); } catch (e) { console.log('[FAIL] could not read the result: ' + raw.slice(-800)); process.exit(1); }

t('S1 limit 3: the first real visitor gets in', R.s1_first === 'in', R.s1_first);
t('S1 "Not spam" takes one place (2 used of 3, not 3)', R.s1_lt === 2, R.s1_lt);
t('S1 no "full" note for a release that had a place', R.s1_note.length === 0, R.s1_note);
t('S1 exactly one more real visitor gets in (3 entries for a limit of 3)', R.s1_more === 1, R.s1_more);
t('S2 limit 3, two held and one entry: a real visitor gets in', R.s2_v === 'in', R.s2_v);
t('S2 limit 3: the second release finds the form full (3 of 3)', R.s2_full_note.length === 1 && /limit/i.test(R.s2_full_note[0]), R.s2_full_note);
t('S2 the counter holds 3 places for 3 entries that hold one', R.s2_lt_before === 3, R.s2_lt_before);
t('S2 after a delete, the rebuilt count leaves out the released-but-full answer (2)', R.s2_used === 2, R.s2_used);
t('S2 then exactly one real visitor gets in', R.s2_more === 1, R.s2_more);
t('S3 limit 2, no counter yet: "Not spam" has its place (no note)', R.s3_note.length === 0, R.s3_note);
t('S3 2 places used', R.s3_used === 2, R.s3_used);
t('S3 no more visitors (form full)', R.s3_more === 0, R.s3_more);
t('S4 limit 2: a held answer (deleted or not) takes no place (1 used)', R.s4_used === 1, R.s4_used);
t('S4 exactly one real visitor gets in', R.s4_more === 1, R.s4_more);
t('S5 limit 2, one held and one entry: a real visitor gets in', R.s5_v === 'in', R.s5_v);
t('S5 limit 2: the release into a full form is told so', R.s5_note.length === 1, R.s5_note);
t('S5 after the delete: 1 place used (the released-but-full answer holds none)', R.s5_used === 1, R.s5_used);
t('S5 exactly one real visitor gets in', R.s5_more === 1, R.s5_more);
t('S6 an answer released by an older version still counts (1 used, as before)', R.s6_used === 1, R.s6_used);
t('S6 limit 3: exactly two more visitors', R.s6_more === 2, R.s6_more);

if (plan !== undefined && plan !== null) ctl('plan', String(plan));
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
