<?php
/**
 * P2 review (batch P2-FIX-W1), the Access List add-on (AdnACL 1.0.1) on a real WordPress (the e2e site with the add-on
 * in vendor/access-list; tests/f11-http-lib.php, tests/e2e-wp/ctl-acl.php), over HTTP as a browser. BUGS-FOUND
 * "P2 review".
 *
 *  R14  e-mail + code: a listed and an unlisted address get the same answers — the code screen, then the resend wait
 *       after "use another address", and "this code has expired" once the code's time is over.
 *  S27  (review 2) a listed address whose code cannot be sent: the same code screen with a gentle line for everyone
 *       ("try again or contact us"), and the owner's alert e-mail.
 *  R21  one send session across "use another address" (core's per-session send limits count).
 *  R16  25 people behind one address open a shared-password form (only failures count towards the 20).
 *  R15  a row whose end date the owner moved into the past is refused at the submit (efb_access_expired).
 *  R19  bcrypt passwords: "not on the list" costs one bcrypt run, as "wrong password" does.
 *  R20  12/31/2001 and the list's date order (month first) for a date of birth; 12/31/2099 as an end date; a
 *       webhook's Unix "expires".
 *  R22  a sheet whose first read failed is read again at most once in 5 minutes; meanwhile "cannot check right now".
 *
 * Run (under the e2e lock): source the e2e env; php tests/test-p2r-acl-http.php
 */
require __DIR__ . '/f11-http-lib.php';
$passed = 0;
$failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . json_encode($expected, JSON_UNESCAPED_UNICODE) . ', got ' . json_encode($actual, JSON_UNESCAPED_UNICODE) . "\n";
	$failed++;
}
$H = new EfbF11Http();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->keep_site(array('WPLANG')); // QA r18 T2 (decision 23 on test sites): the owner's settings row, plan and language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
if (!is_dir($H->root . '/vendor/access-list')) { echo "[SKIP] the Access List add-on is not in vendor/access-list\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$cli = function ($file, $cmd, ...$args) use ($H) {
	$parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval-file', $H->root . '/tests/e2e-wp/' . $file, $cmd), array_map('strval', $args), array('--path=' . $H->site, '--allow-root'));
	$lines = array_values(array_filter(explode("\n", (string) shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null')), 'strlen'));
	return json_decode($lines ? end($lines) : '', true);
};
$A = function (...$a) use ($cli) { return $cli('ctl-acl.php', ...$a); };
$X = function (...$a) use ($cli) { return $cli('ctl-fxw1.php', ...$a); };
$H->ctl('f11-mu');
$H->ctl('f12-setting', 'spam_min_time=0'); // the submits come at once: as spam (a fresh site waits) they would not count
$A('mu');
$on = $A('on');
if (empty($on['acl'])) $on = $A('on');
if (empty($on['acl'])) { echo "[SKIP] the Access List add-on did not load\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->ctl('set-option', 'efb_e2e_capture_mail', '1');
$run = substr((string) time(), -6);
$form = function ($name) use ($H, $A) {
	$F = $H->ctl('f11-form', $name, 'acc_lock=acl');
	$A('reset', (string) $F['form_id']);
	return $F;
};
$ip = function () { return '198.51.' . mt_rand(1, 250) . '.' . mt_rand(1, 250); };
$IP = $ip();
$unlock = function ($fid, array $input, $step = '', $addr = null) use ($H, &$IP) {
	$r = $H->http('POST', '/wp-json/Emsfb/v1/forms/access/unlock', array('form_id' => $fid, 'step' => $step, 'input' => $input), array('X-Forwarded-For' => $addr ?: $IP));
	return is_array($r['json']) ? $r['json'] : array('status' => $r['status']);
};
$cookie = function ($fid) use ($H) {
	foreach (file($H->jar) ?: array() as $l) { $p = explode("\t", trim($l)); if (count($p) >= 7 && $p[5] === 'efb_acc_' . $fid) return $p[6]; }
	return '';
};

/* ------------------------------------------------------------ R14 / R21 */
$F = $form('P2R ACL otp');
$fid = $F['form_id'];
$A('cfg', (string) $fid, json_encode(array('source' => 'list', 'mode' => 'email_otp', 'map' => array('key' => 'Email'))));
$member = "m{$run}@example.test";
$member2 = "n{$run}@example.test";
$A('list', (string) $fid, base64_encode("Email\n{$member}\n{$member2}\n"));
$seq = function ($addr) use ($H, $unlock, $fid) {
	$H->fresh_jar();
	$a = $unlock($fid, array('ident' => $addr));
	$b = $unlock($fid, array(), 'restart');
	$c = $unlock($fid, array('ident' => $addr));
	return array($a['code'] ?? '', $b['code'] ?? '', $c['code'] ?? '');
};
$m = $seq($member);
$s = $seq("stranger{$run}@example.test");
t('R14: a listed address: the code screen, then after "use another address" the resend wait', $m, array('efb_access_next', 'efb_access_next', 'efb_access_wait'));
t('R14: an unlisted address answers exactly the same (no way to tell who is on the list)', $s, $m);
// The code's end: both say "expired" once its time is over.
$expired = function ($addr) use ($H, $unlock, $fid, $cookie, $X) {
	$H->fresh_jar();
	$unlock($fid, array('ident' => $addr));
	$X('acc-age', $fid, $cookie($fid), 3600);
	return $unlock($fid, array('code' => '000000'), 'code')['code'] ?? '';
};
$IP = $ip();
t('R14: after the code\'s time, a listed address: "this code has expired"', $expired($member2), 'efb_access_expired_code');
$IP = $ip();
t('R14: and an unlisted one too (no longer "wrong code" for ever)', $expired("other{$run}@example.test"), 'efb_access_expired_code');
// Review 2 S27: a listed address whose code cannot be sent (the site's e-mail is broken): the same code screen with
// the gentle line every visitor reads, and the owner gets core's "codes could not be sent" e-mail (at most once in 6 h).
$failing = "f{$run}@example.test";
$A('list', (string) $fid, base64_encode("Email\n{$member}\n{$member2}\n{$failing}\n"));
$wpe = function ($php) use ($H) { $parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', $php, '--path=' . $H->site, '--allow-root')); return trim((string) shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null')); };
$wpe('update_option("efb_e2e_acl_mail_fail", array("' . $failing . '"), false); delete_transient("efb_verify_alert_sent_send_failed_email"); update_option("efb_e2e_mails", array(), false); update_option("efb_e2e_capture_mail", 1, false);');
$H->fresh_jar();
$IP = $ip();
$fa = $unlock($fid, array('ident' => $failing));
$pg = $H->http('GET', $H->page($fid), null, array('X-Forwarded-For' => $IP), false);
$mails = (array) $H->ctl('mails');
$alert = array_values(array_filter($mails, function ($x) { return strpos((string) ($x['subject'] ?? ''), 'Verification codes need your attention') !== false; }));
t('S27: a listed address whose code cannot be sent sees the code screen (as before, R14)', $fa['code'] ?? '', 'efb_access_next');
t('S27: the code screen says, for everyone: no code after a minute? try again or contact us', (bool) preg_match('/efb-acc-note[^>]*>[^<]*try again or contact us/', $pg['body']), true);
t('S27: the owner gets one e-mail: verification codes need attention', count($alert), 1);
$H->fresh_jar();
$IP = $ip();
$unlock($fid, array('ident' => "stranger2{$run}@example.test"));
$pg2 = $H->http('GET', $H->page($fid), null, array('X-Forwarded-For' => $IP), false);
t('S27: an unlisted address reads the very same line (nothing revealed)', (bool) preg_match('/efb-acc-note[^>]*>[^<]*try again or contact us/', $pg2['body']), true);
$wpe('delete_option("efb_e2e_acl_mail_fail");');
// R21: one session of sends: a first address, "use another address", a second one.
$H->fresh_jar();
$IP = $ip();
$X('vrf-sids', $fid);
$F2 = $form('P2R ACL sid');
$A('cfg', (string) $F2['form_id'], json_encode(array('source' => 'list', 'mode' => 'email_otp', 'map' => array('key' => 'Email'))));
$A('list', (string) $F2['form_id'], base64_encode("Email\na{$run}@example.test\nb{$run}@example.test\n"));
$unlock($F2['form_id'], array('ident' => "a{$run}@example.test"));
$unlock($F2['form_id'], array(), 'restart');
$unlock($F2['form_id'], array('ident' => "b{$run}@example.test"));
$sids = $X('vrf-sids', $F2['form_id'])['sids'] ?? array();
t('R21: two sends of one visitor share one send session (core\'s per-session limits count them)', array(count($sids), count(array_unique($sids))), array(2, 1));

/* ------------------------------------------------------------ R16 */
$P = $form('P2R ACL shared');
$A('cfg', (string) $P['form_id'], json_encode(array('source' => 'list', 'mode' => 'pw_shared', 'shared_pw' => 'class-pass')));
$office = $ip();
$oks = 0;
for ($i = 0; $i < 25; $i++) { $H->fresh_jar(); if (!empty($unlock($P['form_id'], array('password' => 'class-pass'), '', $office)['ok'])) $oks++; }
t('R16: 25 people behind one address open the form with the right password', $oks, 25);
$A('reset', (string) $P['form_id']); // (the separate 30-a-minute request limit of the unlock route)
$codes = array();
for ($i = 0; $i < 6; $i++) { $H->fresh_jar(); $codes[] = $unlock($P['form_id'], array('password' => 'wrong-' . $i), '', $office)['code'] ?? ''; }
t('R16: wrong shared passwords still lock that address after 5 (as before)', array($codes[4], $codes[5]), array('efb_access_denied', 'efb_access_locked'));

/* ------------------------------------------------------------ R15 */
$E = $form('P2R ACL ends');
$A('cfg', (string) $E['form_id'], json_encode(array('source' => 'list', 'mode' => 'user_pw', 'pw_format' => 'plain', 'session_h' => 24, 'map' => array('key' => 'User', 'pw' => 'Password', 'exp' => 'Ends'))));
$A('list', (string) $E['form_id'], base64_encode("User,Password,Ends\nann{$run},pw-ann,\n"));
$H->fresh_jar();
$IP = $ip();
t('R15: set-up — the member opens the form (no end date)', $unlock($E['form_id'], array('ident' => "ann{$run}", 'password' => 'pw-ann'))['ok'] ?? null, true);
$A('list', (string) $E['form_id'], base64_encode("User,Password,Ends\nann{$run},pw-ann,2020-01-01\n"));
$a = EfbF11Http::answer($H->submit($E['form_id'], array(array('id_' => $E['email'], 'name' => 'Email', 'type' => 'email', 'value' => "ann{$run}@example.test")), array(), null));
t('R15: the owner ended the row since: the submit is refused ("access has ended")', array(!empty($a['success']), (bool) preg_match('/ended/i', json_encode($a))), array(false, true));

$codes = array();
$probe = $ip();
for ($i = 0; $i < 21; $i++) { $H->fresh_jar(); $codes[] = $unlock($E['form_id'], array('ident' => "nobody{$i}", 'password' => 'x'), '', $probe)['code'] ?? ''; }
t('R16: 20 failed tries from one address (other names each time) still lock it: the 21st waits', array($codes[19], $codes[20]), array('efb_access_denied', 'efb_access_locked'));

/* ------------------------------------------------------------ R19 */
$B = $form('P2R ACL bcrypt');
$A('cfg', (string) $B['form_id'], json_encode(array('source' => 'list', 'mode' => 'user_pw', 'pw_format' => 'bcrypt', 'map' => array('key' => 'User', 'pw' => 'Hash'))));
$A('list', (string) $B['form_id'], base64_encode("User,Hash\nbob,\"" . password_hash('pw-bob', PASSWORD_BCRYPT, array('cost' => 10)) . "\"\n"));
$wrong = $X('acl-time', $B['form_id'], json_encode(array('ident' => 'bob', 'password' => 'nope')), 5);
$none = $X('acl-time', $B['form_id'], json_encode(array('ident' => 'nobody', 'password' => 'nope')), 5);
t('R19: set-up — bob with a wrong password and an unknown name are both "not found"', array($wrong['found'] ?? null, $none['found'] ?? null), array(false, false));
t('R19: an unknown name costs a bcrypt run too (within half of a wrong password\'s time)', ($none['median_ms'] ?? 0) >= 0.5 * ($wrong['median_ms'] ?? 0), true);
echo '  (wrong password ' . ($wrong['median_ms'] ?? '?') . ' ms, unknown name ' . ($none['median_ms'] ?? '?') . " ms)\n";

/* ------------------------------------------------------------ R20 */
$D = $form('P2R ACL dates');
$A('cfg', (string) $D['form_id'], json_encode(array('source' => 'list', 'mode' => 'id_second', 'second' => 'dob', 'map' => array('key' => 'ID', 'second' => 'Born', 'exp' => 'Ends'))));
$A('list', (string) $D['form_id'], base64_encode("ID,Born,Ends\nU1,12/31/2001,12/31/2099\nU2,02/03/2001,\n"));
$H->fresh_jar();
$IP = $ip();
t('R20: a US date of birth (12/31/2001) and a US end date (12/31/2099) open the form', $unlock($D['form_id'], array('ident' => 'U1', 'second' => '2001-12-31'))['ok'] ?? null, true);
$H->fresh_jar();
t('R20: 02/03/2001 is day first by default (2 March)', $unlock($D['form_id'], array('ident' => 'U2', 'second' => '2001-03-02'))['ok'] ?? null, true);
$A('cfg', (string) $D['form_id'], json_encode(array('source' => 'list', 'mode' => 'id_second', 'second' => 'dob', 'date_order' => 'mdy', 'map' => array('key' => 'ID', 'second' => 'Born', 'exp' => 'Ends'))));
$H->fresh_jar();
t('R20: with "Month first" chosen in the wizard, 02/03/2001 is 3 February', $unlock($D['form_id'], array('ident' => 'U2', 'second' => '2001-02-03'))['ok'] ?? null, true);
$W = $form('P2R ACL hook dates');
$A('cfg', (string) $W['form_id'], json_encode(array('source' => 'hook', 'mode' => 'custom', 'hook' => array('url' => 'https://hooks.example.test/efb-check'))));
$A('secret', (string) $W['form_id']);
$A('hook-mode', 'ok');
$A('members', json_encode(array("k{$run}" => array('allow' => true, 'id' => 'K1', 'expires' => (string) (time() + 86400)), "o{$run}" => array('allow' => true, 'id' => 'O1', 'expires' => (string) (time() - 86400)))));
$H->fresh_jar();
t('R20: a webhook\'s "expires" as a Unix time in the future opens the form', $unlock($W['form_id'], array('ident' => "k{$run}"))['ok'] ?? null, true);
$H->fresh_jar();
t('R20: one in the past says the access has ended', $unlock($W['form_id'], array('ident' => "o{$run}"))['code'] ?? '', 'efb_access_expired');

/* ------------------------------------------------------------ R22 */
$S = $form('P2R ACL sheet down');
$A('sheet-rows', json_encode(array(array('Code'), array('T-1'))));
$A('cfg', (string) $S['form_id'], json_encode(array('source' => 'sheet', 'mode' => 'custom', 'sheet' => array('conn' => 'e2e-conn', 'id' => 'https://docs.google.com/spreadsheets/d/not-shared/edit', 'tab' => 'Members'), 'map' => array('key' => 'Code'))));
$A('sheet-reads', 'clear');
$H->fresh_jar();
$IP = $ip();
$c1 = $unlock($S['form_id'], array('ident' => 'T-1'));
$c2 = $unlock($S['form_id'], array('ident' => 'T-1'));
$c3 = $unlock($S['form_id'], array('ident' => 'T-1'));
t('R22: a sheet that could never be read: "cannot check right now", not "not on the list"', array($c1['code'] ?? '', $c3['code'] ?? ''), array('efb_access_unavailable', 'efb_access_unavailable'));
t('R22: three tries read Google once (not on every try)', $A('sheet-reads')['reads'] ?? -1, 1);
// The plan back to Free Plus (the e2e default): `on` left Pro with a stand-in code, which a later test's Settings
// save would send to the licence server (P2 final2).
$A('off');
$H->ctl('plan', '3');
t('teardown: Free Plus again and the stand-in code removed', array((int) $H->ctl('option', 'emsfb_pro'), (string) $H->ctl('option', 'emsfb_pro_activeCode')), array(3, ''));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
