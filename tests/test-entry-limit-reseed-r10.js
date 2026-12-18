/**
 * QA r10 A2 (critic r9, decision 23; dev4 builds only): a build before r9 A1 started a form's entry-limit counter
 * (lt:<form>) with the answers held as spam in it. r9 A1 leaves held spam out of the start (Form_Gate::entry_count()),
 * but a counter already started keeps the old, too high number: the form said "reached its limit" with places left,
 * and "Not spam" said "full". Release 4.3.1 had no such counter, so only sites that ran a dev4 build are affected.
 * Now the lt: counters are dropped once (a versioned flag), so each one starts again from entry_count() on the next send.
 * Nothing else is touched: no entry is deleted or changed, the other limits (per person, per day…) keep their counters,
 * and a counter started after the flag is never dropped again.
 * Each step is a separate PHP run (a new request: the once-only step runs on init, as on a real site after the update).
 * Run: EFB_WP_ROOT=<site> node tests/test-entry-limit-reseed-r10.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
if (W.skipWithoutWp('entry limit counters started by an older dev build')) process.exit(0);

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const run = (code) => { const raw = W.wpEval(code).trim().split('\n').pop(); try { return JSON.parse(raw); } catch (e) { console.log('[FAIL] could not read the result: ' + raw.slice(-800)); process.exit(1); } };
const plan = ctl('state').emsfb_pro;
ctl('plan', '1');
const fields = JSON.stringify([{ key: 'nm', type: 'text', name: 'Name' }]);
const F = { a: ctl('f03-form', 'R10 A2 a', fields, 'sendEmail=0&lim_total=2').form_id, b: ctl('f03-form', 'R10 A2 b', fields, 'sendEmail=0&lim_total=2').form_id,
  c: ctl('f03-form', 'R10 A2 c', fields, 'sendEmail=0&lim_total=5&lim_ip=4').form_id };

const lib = `
global $wpdb;
add_filter('pre_wp_mail', function () { return true; }, 1);
add_filter('pre_http_request', function () { return array('headers' => array(), 'body' => '{"ok":true}', 'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array()); }, 1);
wp_set_current_user(1);
if (!class_exists('\\\\Emsfb\\\\Entries')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/class-Emsfb-entries.php';
$F = json_decode(${JSON.stringify(JSON.stringify(F))}, true);
$entry = function ($fid, $spam = false) use ($wpdb) {
  $rows = array(array('id_' => 'x', 'name' => 'Name', 'type' => 'text', 'value' => 'V', 'amount' => 2), array('type' => 'w_link', 'value' => home_url('/'), 'amount' => -1));
  $wpdb->insert($wpdb->prefix . 'emsfb_msg_', array('form_id' => $fid, 'track' => 'R10A2' . strtoupper(wp_generate_password(6, false, false)), 'ip' => '203.0.113.22', 'form_title_x' => 'e2e', 'content' => str_replace('"', '\\\\"', wp_json_encode($rows)), 'date' => wp_date('Y-m-d H:i:s'), 'read_date' => wp_date('Y-m-d H:i:s'), 'read_' => 0, 'read_by' => '', 'entry_status' => $spam ? 1 : 0));
  $id = (int) $wpdb->insert_id;
  if ($spam) \\Emsfb\\Spam::record($id, array('too_fast'));
  return $id;
};
$visit = function ($fid) use ($entry) {
  $r = \\Emsfb\\Form_Gate::reserve_for_submit(\\Emsfb\\Spam::form_rows($fid)[0], array(), $fid, array('cookie' => '', 'ip_key' => 'r10a2', 'fid' => $fid));
  if (is_wp_error($r)) return $r->get_error_code();
  $entry($fid);
  return 'in';
};
$lt = function ($fid) { return \\Emsfb\\Rate_Limit::peek_bucket(\\Emsfb\\Form_Gate::total_bucket($fid)); };
$n = function ($fid) use ($wpdb) { return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}emsfb_msg_ WHERE form_id = %d", $fid)); };
$others = function ($fid) use ($wpdb) { return (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(hits),0) FROM %i WHERE scope = %s', \\Emsfb\\Rate_Limit::table(), 'li:' . $fid)); };
`;

// 1) What a dev4 build before r9 A1 left: on forms a and b (limit 2) one answer held as spam, one real entry, and the
//    counter at 2 (the held answer counted in its start). Form c has a per-visitor (IP) counter of its own (li:), to keep.
//    Then the site is updated: the once-only flag is not there yet.
const S = run(lib + `
$out = array();
foreach (array('a', 'b') as $k) {
  $f = $F[$k];
  $out[$k . '_held'] = $entry($f, true);
  $entry($f);
  \\Emsfb\\Rate_Limit::reset_scopes(array('lt:' . $f));
  \\Emsfb\\Rate_Limit::reserve_bucket(\\Emsfb\\Form_Gate::total_bucket($f), 'lt:' . $f, \\Emsfb\\Rate_Limit::NEVER, 2, 1); // started at 1 + this send = 2
  $out[$k . '_lt'] = $lt($f);
  $out[$k . '_n'] = $n($f);
}
$out['c_v'] = $visit($F['c']);
$out['c_ld'] = $others($F['c']);
delete_option('emsfb_lt_reseed');
echo "\\n" . wp_json_encode($out) . "\\n";
`);
t('set-up: each form has 2 stored answers (1 held, 1 real) and its counter says 2 of 2', S.a_lt === 2 && S.b_lt === 2 && S.a_n === 2 && S.b_n === 2, S);

// 2) The first request after the update: the counters start again from the entries (1 real entry each).
const R = run(lib + `
$out = array('flag' => get_option('emsfb_lt_reseed'), 'a_lt_boot' => $lt($F['a']), 'c_ld' => $others($F['c']), 'a_n' => $n($F['a']), 'b_n' => $n($F['b']));
// Form a: a real visitor gets in (the old counter said full), then "Not spam" finds it full, truly (2 of 2).
$out['a_visit'] = $visit($F['a']);
$op = \\Emsfb\\Entries::apply_op($F['a'], 'unspam', array(${S.a_held}));
$out['a_note'] = isset($op['release_notes']) ? $op['release_notes'] : array();
$out['a_after'] = $visit($F['a']);
// Form b: "Not spam" first: it has its place (no "full" note), then the form is full.
$op = \\Emsfb\\Entries::apply_op($F['b'], 'unspam', array(${S.b_held}));
$out['b_note'] = isset($op['release_notes']) ? $op['release_notes'] : array();
$out['b_lt'] = \\Emsfb\\Form_Gate::total_used($F['b']);
$out['b_after'] = $visit($F['b']);
// A counter started now is kept by the next request.
$out['c_v2'] = $visit($F['c']);
$out['c_lt'] = $lt($F['c']);
echo "\\n" . wp_json_encode($out) . "\\n";
`);
t('the update drops the old counter once (a counter that a send starts again, not the stale 2)', R.a_lt_boot === null, R);
t('... and remembers it did (versioned flag)', R.flag === '1', R.flag);
t('no entry is deleted or changed by it (2 and 2)', R.a_n === 2 && R.b_n === 2, R);
t('the per-visitor (IP) counter of another limit is kept', R.c_ld === S.c_ld && R.c_ld > 0, { before: S.c_ld, after: R.c_ld });
t('form a (limit 2, 1 real entry): the next real visitor gets in (was "reached its limit")', R.a_visit === 'in', R.a_visit);
t('form a: "Not spam" then truly finds the form full and says so', R.a_note.length === 1, R.a_note);
t('form a: no one else gets in', R.a_after === 'efb_form_full', R.a_after);
t('form b: "Not spam" has its place: no "full" note (was "full")', R.b_note.length === 0, R.b_note);
t('form b: 2 of 2 used, then the form is full', R.b_lt === 2 && R.b_after === 'efb_form_full', R);

// 3) Later requests: the flag is there, a counter is never dropped again.
const L = run(lib + `echo "\\n" . wp_json_encode(array('c_lt' => $lt($F['c']), 'flag' => get_option('emsfb_lt_reseed'))) . "\\n";`);
t('a later request keeps the counters (once only)', L.c_lt === R.c_lt && L.c_lt !== null, { then: R.c_lt, now: L.c_lt });

W.wpEval(`global $wpdb; foreach (${JSON.stringify(Object.values(F))} as $f) { $wpdb->delete($wpdb->prefix . 'emsfb_msg_', array('form_id' => $f)); $wpdb->delete($wpdb->prefix . 'emsfb_form', array('form_id' => $f)); \\Emsfb\\Rate_Limit::reset_scopes(array('lt:' . $f, 'li:' . $f)); }`);
if (plan !== undefined && plan !== null) ctl('plan', String(plan));
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
