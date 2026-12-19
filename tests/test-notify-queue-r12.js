/**
 * QA r12 S4 (decision 23: never lose a notification, never send twice what went out). A form notification that
 * fails is kept and retried by WP-Cron with backoff (5 min, 30 min, 2 h; 3 retries), the entry's history says so,
 * and the owner is told when it finally failed. Through the real send paths (the release of a held answer sends
 * exactly what a submit sends: e-mails through send_email_Emsfb_ and the form's webhook rules), with wp_mail and
 * HTTP answered here; the queue's clock is moved (Notify_Queue::$now), nothing waits.
 *
 *  1. e-mail: the owner's copy fails → one job (queued, next try in 5 min), the visitor's copy went out (no job);
 *     before its time nothing is tried; the mail server is back → sent once, the job is done (message forgotten),
 *     the history says "queued" then "sent"; later runs send nothing more;
 *  2. backoff: 5 min, 30 min, 2 h, then "failed" (4 tries in all); the owner's notice lists it with Try again;
 *     Try again → one more try now;
 *  3. webhook: a refused endpoint → a job; the first send and every retry carry the same Idempotency-Key; a
 *     2xx answer → done; a 500 answer counts as failed;
 *  4. a job is taken by one runner only (claim), and a send cut off with its process ("sending" for > 10 min) is
 *     tried again;
 *  5. the manual "Resend notification" is not queued (the owner sees its result at once);
 *  6. a notification that went out the first time leaves nothing behind.
 * QA r13 N5: on a used site the other entries' jobs (retries left by earlier tests) are set aside first and put back
 * at the end (tests/e2e-wp/nq-park.php): a run here works only this test's jobs, whatever else the site has queued.
 * Run: EFB_WP_ROOT=<site> node tests/test-notify-queue-r12.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
if (W.skipWithoutWp('notification retry queue')) process.exit(0);

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
// QA r13 N5: only this test's jobs in the queue while it runs; the others are put back as they were at the end.
ctl('nq-park');
process.on('exit', () => { try { ctl('nq-unpark'); } catch (e) { /* the site is gone: nothing to put back */ } });
const run = (php) => { const out = W.wpEval(php).trim().split('\n').pop(); try { return JSON.parse(out); } catch (e) { return { error: out.slice(-600) }; } };

const OWNER = 'owner-r12nq@example.test', VISITOR = 'visitor-r12nq@example.test';
const HOOK = 'http://127.0.0.1:9/r12nq-hook';
const F = ctl('f03-form', 'R12 S4 queue', JSON.stringify([{ key: 'nm', type: 'text', name: 'Name' }, { key: 'em', type: 'email', name: 'E-mail' }]), 'sendEmail=1&email=' + encodeURIComponent(OWNER));
ctl('f14-form-key', F.form_id, 'webhook_rules', JSON.stringify([{ id: 'wr1', name: 'Hook', enabled: true, priority: 1, action: 'trigger', webhook_id: 'wh1', url: HOOK, method: 'POST', conditions: { type: 'group', operator: 'AND', items: [{ type: 'condition', source: 'field', field_id: F.ids.nm, compare: 'is', value: 'Queued Visitor' }] } }]));
const rows = JSON.stringify([
  { id_: F.ids.nm, name: 'Name', type: 'text', value: 'Queued Visitor', amount: 2 },
  { id_: F.ids.em, name: 'E-mail', type: 'email', value: VISITOR, amount: 3 },
]);

/* The PHP side: release a held answer (the submit's own send paths) with wp_mail / HTTP answered by the options
 * below, then work the queue. */
const prelude = `
$fid = ${Number(F.form_id)};
if (!class_exists('\\\\Emsfb\\\\Notify_Queue')) { echo "\\n" . wp_json_encode(array('error' => 'no queue')) . "\\n"; return; }
global $wpdb; $Q = $wpdb->prefix . 'emsfb_notify_q';
$sent = array(); $hooks = array();
$GLOBALS['nq_fail'] = array(); $GLOBALS['nq_http'] = 'refuse';
add_filter('pre_wp_mail', function ($p, $a) use (&$sent) { $to = is_array($a['to']) ? implode(',', $a['to']) : (string) $a['to']; if (in_array($to, $GLOBALS['nq_fail'], true)) return false; $sent[] = $to; return true; }, PHP_INT_MAX, 2); // last: this test decides, whatever a test site's own mail recorder says
add_filter('pre_http_request', function ($p, $args, $url) use (&$hooks) {
  if (strpos($url, 'r12nq-hook') === false) return $p;
  $hooks[] = array('key' => $args['headers']['Idempotency-Key'] ?? '', 'did' => $args['headers']['X-EFB-Delivery-Id'] ?? '', 'mode' => $GLOBALS['nq_http']);
  if ($GLOBALS['nq_http'] === 'refuse') return new WP_Error('http_request_failed', 'cURL error 7: Failed to connect');
  $c = $GLOBALS['nq_http'] === '500' ? 500 : 200;
  return array('headers' => array(), 'body' => 'ok', 'response' => array('code' => $c, 'message' => 'x'), 'cookies' => array());
}, PHP_INT_MAX, 3);
add_filter('efb_shield_side_effect_has_work', function () { return true; }, 99);
wp_set_current_user(1);
if (!class_exists('\\\\Emsfb\\\\Entries')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/class-Emsfb-entries.php';
$jobs = function ($msgtrack) use ($wpdb, $Q) { return $wpdb->get_results($wpdb->prepare("SELECT id, channel, dest, state, attempts, next_at, idem, payload IS NULL AS nopay FROM {$Q} WHERE track = %s ORDER BY id", $msgtrack), ARRAY_A); };
$hist = function ($id) use ($wpdb) { return $wpdb->get_col($wpdb->prepare("SELECT meta FROM {$wpdb->prefix}emsfb_msg_log_ WHERE msg_id = %d AND action = 'notify' ORDER BY log_id", $id)); };
`;
const seed = () => ctl('f14-seed', F.form_id, rows, 'entry_status=1').msg_id;

/* 1 + 3: the owner's e-mail and the webhook fail, then come back. */
{
  const held = seed();
  const R = run(prelude + `
$held = ${Number(held)};
\\Emsfb\\Spam::record($held, array('too_fast'));
$track = $wpdb->get_var($wpdb->prepare("SELECT track FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id = %d", $held));
$GLOBALS['nq_fail'] = array('${OWNER}');
$t0 = time(); \\Emsfb\\Notify_Queue::$now = $t0;
\\Emsfb\\Entries::apply_op($fid, 'unspam', array($held));
$a = array('sent' => $sent, 'jobs' => $jobs($track), 'hooks' => $hooks, 'event' => (int) wp_next_scheduled('emsfb_notify_retry'));
$sent = array(); $hooks = array();
\\Emsfb\\Notify_Queue::$now = $t0 + 120; $b = array('n' => \\Emsfb\\Notify_Queue::run(), 'sent' => $sent);
$GLOBALS['nq_fail'] = array(); $GLOBALS['nq_http'] = 'ok';
\\Emsfb\\Notify_Queue::$now = $t0 + 301; $c = array('n' => \\Emsfb\\Notify_Queue::run(), 'sent' => $sent, 'hooks' => $hooks, 'jobs' => $jobs($track));
$sent = array(); $hooks = array();
\\Emsfb\\Notify_Queue::$now = $t0 + 99999; $d = array('n' => \\Emsfb\\Notify_Queue::run(), 'sent' => $sent, 'hooks' => $hooks);
echo "\\n" . wp_json_encode(array('t0' => $t0, 'a' => $a, 'b' => $b, 'c' => $c, 'd' => $d, 'hist' => $hist($held))) . "\\n";`);
  if (R.error) t('the queue runs', false, R.error);
  else {
    const jobs = R.a.jobs;
    const mail = jobs.filter((j) => j.channel === 'email'), hook = jobs.filter((j) => j.channel === 'webhook');
    t('1. the visitor\'s copy went out the first time', R.a.sent.includes(VISITOR), R.a.sent);
    t('1. the owner\'s copy failed and is kept as one job, nothing for the visitor\'s', mail.length === 1 && mail[0].dest === OWNER && mail[0].state === 'queued' && Number(mail[0].attempts) === 1, mail);
    t('1. its next try is in 5 minutes', mail[0] && Number(mail[0].next_at) - R.t0 === 300, mail[0] && Number(mail[0].next_at) - R.t0);
    t('1. a WP-Cron event is scheduled for the retry', R.a.event > 0, R.a.event);
    t('3. the refused webhook is kept as one job with an idempotency key', hook.length === 1 && hook[0].state === 'queued' && /^[0-9a-f-]{36}$/.test(hook[0].idem), hook);
    t('3. the first webhook send already carried that key (Idempotency-Key and X-EFB-Delivery-Id)', R.a.hooks.length === 1 && R.a.hooks[0].key === (hook[0] || {}).idem && R.a.hooks[0].did === R.a.hooks[0].key, R.a.hooks);
    t('1. before its time nothing is tried', R.b.n === 0 && R.b.sent.length === 0, R.b);
    t('1. the mail server is back: the owner\'s copy is sent, once', JSON.stringify(R.c.sent) === JSON.stringify([OWNER]), R.c.sent);
    t('3. the endpoint is back: the webhook is sent again with the same key', R.c.hooks.length === 1 && R.c.hooks[0].key === (hook[0] || {}).idem, R.c.hooks);
    t('1+3. both jobs are done and their message is forgotten', R.c.jobs.length === 2 && R.c.jobs.every((j) => j.state === 'done' && String(j.nopay) === '1'), R.c.jobs);
    t('1+3. later runs send nothing more', R.d.n === 0 && R.d.sent.length === 0 && R.d.hooks.length === 0, R.d);
    t('the entry\'s history: queued, then sent on try 2 (e-mail and webhook), never an address', JSON.stringify([...R.hist].sort()) === JSON.stringify(['email:queued', 'email:sent:2', 'webhook:queued', 'webhook:sent:2']) && !JSON.stringify(R.hist).includes('@'), R.hist);
  }
}

/* 2: backoff to the end, the owner's notice, Try again. */
{
  const held = seed();
  const R = run(prelude + `
$held = ${Number(held)};
\\Emsfb\\Spam::record($held, array('too_fast'));
$track = $wpdb->get_var($wpdb->prepare("SELECT track FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id = %d", $held));
$GLOBALS['nq_fail'] = array('${OWNER}'); $GLOBALS['nq_http'] = '500';
$t0 = time(); \\Emsfb\\Notify_Queue::$now = $t0;
\\Emsfb\\Entries::apply_op($fid, 'unspam', array($held));
$steps = array(); $now = $t0;
for ($i = 0; $i < 4; $i++) {
  $j = $jobs($track); $next = max(array_map(function ($x) { return (int) $x['next_at']; }, $j));
  $steps[] = array('gap' => $next - $now, 'states' => array_column($j, 'state'), 'att' => array_column($j, 'attempts'));
  $now = $next; \\Emsfb\\Notify_Queue::$now = $now; \\Emsfb\\Notify_Queue::run();
}
$end = $jobs($track);
ob_start(); \\Emsfb\\Notify_Queue::render_notice(); $notice = ob_get_clean();
$sent = array(); $GLOBALS['nq_fail'] = array(); $GLOBALS['nq_http'] = 'ok';
$re = \\Emsfb\\Notify_Queue::retry_failed(); \\Emsfb\\Notify_Queue::run();
$after = array('re' => $re, 'sent' => $sent, 'jobs' => $jobs($track));
ob_start(); \\Emsfb\\Notify_Queue::render_notice(); $notice2 = ob_get_clean();
echo "\\n" . wp_json_encode(array('steps' => $steps, 'end' => $end, 'notice' => wp_strip_all_tags($notice), 'btn' => strpos($notice, 'data-efb-nq="retry"') !== false, 'live' => strpos($notice, 'aria-live="polite"') !== false, 'after' => $after, 'notice2' => $notice2, 'hist' => $hist($held))) . "\\n";`);
  if (R.error) t('the queue runs (backoff)', false, R.error);
  else {
    t('2. retries after 5 min, 30 min and 2 h', JSON.stringify(R.steps.slice(0, 3).map((s) => s.gap)) === JSON.stringify([300, 1800, 7200]), R.steps);
    t('2. after the 3rd retry (4 tries) the jobs are "failed", kept', R.end.length === 2 && R.end.every((j) => j.state === 'failed' && Number(j.attempts) === 4 && String(j.nopay) === '0'), R.end);
    t('2. a 500 answer of the webhook counts as failed', R.end.some((j) => j.channel === 'webhook' && j.state === 'failed'), R.end);
    t('2. the owner\'s notice says 2 notifications could not be delivered and names them', /2 notifications could not be delivered/.test(R.notice) && R.notice.includes(OWNER) && R.notice.includes('127.0.0.1'), R.notice);
    t('2. it offers Try again (a button) and a status line read by screen readers', R.btn && R.live, { btn: R.btn, live: R.live });
    t('2. Try again: one more try now, the owner\'s copy is sent, the jobs are done', R.after.re === 2 && JSON.stringify(R.after.sent) === JSON.stringify([OWNER]) && R.after.jobs.every((j) => j.state === 'done'), R.after);
    t('2. the notice is gone once they are delivered', R.notice2 === '', R.notice2.slice(0, 200));
    t('2. the history says failed after 4 tries, then sent', R.hist.includes('email:failed:4') && R.hist.includes('email:sent:5') && R.hist.includes('webhook:failed:4'), R.hist);
  }
}

/* 4, 5, 6. */
{
  const held = seed();
  const R = run(prelude + `
$held = ${Number(held)};
\\Emsfb\\Spam::record($held, array('too_fast'));
$track = $wpdb->get_var($wpdb->prepare("SELECT track FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id = %d", $held));
$GLOBALS['nq_http'] = 'ok';
$t0 = time(); \\Emsfb\\Notify_Queue::$now = $t0;
\\Emsfb\\Entries::apply_op($fid, 'unspam', array($held));
$clean = $jobs($track);
$GLOBALS['nq_fail'] = array('${OWNER}', '${VISITOR}');
$m = \\Emsfb\\Entries::resend(array($held), 'original');
$manual = $jobs($track);
/* a job left "sending" by a process that died, 11 minutes ago */
\\Emsfb\\Notify_Queue::$ctx = array('track' => $track, 'form_id' => $fid);
$id = \\Emsfb\\Notify_Queue::begin('email', '${OWNER}', array('to' => '${OWNER}', 'subject' => 'S', 'message' => '<p>M</p>', 'headers' => array()));
\\Emsfb\\Notify_Queue::$ctx = null;
$wpdb->update($Q, array('updated' => $t0 - 660), array('id' => $id));
$GLOBALS['nq_fail'] = array(); $sent = array();
\\Emsfb\\Notify_Queue::$now = $t0; \\Emsfb\\Notify_Queue::run();
$stale = array('sent' => $sent, 'job' => $wpdb->get_row($wpdb->prepare("SELECT state, attempts FROM {$Q} WHERE id = %d", $id), ARRAY_A));
/* claim: two runners, one job */
$wpdb->update($Q, array('state' => 'queued'), array('id' => $id));
$c1 = \\Emsfb\\Notify_Queue::claim($id); $c2 = \\Emsfb\\Notify_Queue::claim($id);
$wpdb->update($Q, array('state' => 'done'), array('id' => $id));
echo "\\n" . wp_json_encode(array('clean' => $clean, 'manual' => $manual, 'm' => $m, 'stale' => $stale, 'claims' => array($c1, $c2))) . "\\n";`);
  if (R.error) t('the queue runs (claim, stale, manual)', false, R.error);
  else {
    t('6. notifications that went out the first time leave no job', R.clean.length === 0, R.clean);
    t('5. a failed manual "Resend notification" is not queued (the owner sees "failed" now)', R.manual.length === 0, R.manual);
    t('4. a send cut off with its process is tried again, once', JSON.stringify(R.stale.sent) === JSON.stringify([OWNER]) && R.stale.job && R.stale.job.state === 'done', R.stale);
    t('4. one job is taken by one runner only', R.claims[0] === true && R.claims[1] === false, R.claims);
  }
}

/* 7. a send held for minutes by a hung mail server (PHPMailer waits up to 300 s for a greeting): its process read
 * the WP-Cron schedule when it started, and that copy is old by the time the send fails. The retry must still be
 * scheduled from the schedule as it is now (found in the e2e run: the job stayed queued with no event before it). */
{
  const R = run(prelude + `
wp_clear_scheduled_hook('emsfb_notify_retry');
$t0 = time(); \\Emsfb\\Notify_Queue::$now = $t0;
\\Emsfb\\Notify_Queue::$ctx = array('track' => 'R12NQSTALE', 'form_id' => $fid);
$id = \\Emsfb\\Notify_Queue::begin('email', '${OWNER}', array('to' => '${OWNER}', 'subject' => 'S', 'message' => '<p>M</p>', 'headers' => array()));
\\Emsfb\\Notify_Queue::$ctx = null;
/* this process's copy of the schedule: an event that another process has already run since */
$all = wp_load_alloptions(); $old = get_option('cron'); $old[$t0 - 5]['emsfb_notify_retry'][md5(serialize(array()))] = array('schedule' => false, 'args' => array());
uksort($old, 'strnatcasecmp');
$all['cron'] = $old; wp_cache_set('alloptions', $all, 'options');
\\Emsfb\\Notify_Queue::end($id, false, 'SMTP Error: Could not connect to SMTP host.');
wp_cache_delete('alloptions', 'options'); wp_cache_delete('cron', 'options');
$ev = (int) wp_next_scheduled('emsfb_notify_retry');
$job = $wpdb->get_row($wpdb->prepare("SELECT state, next_at FROM {$Q} WHERE id = %d", $id), ARRAY_A);
$wpdb->delete($Q, array('id' => $id)); wp_clear_scheduled_hook('emsfb_notify_retry');
echo "\\n" . wp_json_encode(array('t0' => $t0, 'ev' => $ev, 'job' => $job)) . "\\n";`);
  if (R.error) t('the queue runs (old schedule copy)', false, R.error);
  else t('7. a send that failed after minutes: its retry is on the schedule at its time (not later)', R.job && R.job.state === 'queued' && R.ev > 0 && R.ev <= Number(R.job.next_at), R);
}

ctl('f14-purge-form', F.form_id);
W.wpEval(`global $wpdb; $t = $wpdb->prefix . 'emsfb_notify_q'; if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) $wpdb->query("DELETE FROM {$t} WHERE form_id = ${Number(F.form_id)}"); echo "\\n1\\n";`);
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
