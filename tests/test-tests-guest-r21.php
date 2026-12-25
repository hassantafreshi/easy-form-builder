<?php
/**
 * QA r21 T1 / T2 (decision 23 on test sites): a test run is a guest on the site. While a run has its switches on ("fail
 * the save", mail capture), and after it was killed with them on, a visitor's send is stored and answered 200, its mails
 * go out once and stay in the owner's e-mail log; only the run's own requests see the switches; and the next start puts
 * every switch back.
 *
 *  a. The option efb_e2e_f11_fail_insert of a killed form-limits run made every visitor's send answer 500, and the next
 *     start did not clear it.
 *  b. While a test captured mail (efb_e2e_capture_mail) the visitors' mails were answered "sent" and never sent, and
 *     their addresses and texts stayed in efb_e2e_mails / efb_e2e_mail_bodies.
 *  c. A kept run took the visitors' rows out of efb_email_log: the mail goes out after the answer, the visitor's
 *     connection is closed by then, and "cannot tell whose" was the run's.
 *  d. A visitor's notification that waits in the queue was "sent" into the capture by a run's queue runner.
 *
 * This guard plays the visitor, over HTTP, on a form of its own; the runs are other processes. Needs the e2e site
 * (tests/e2e-wp/README.md); [SKIP] otherwise. Run under the e2e lock:
 *   php tests/test-tests-guest-r21.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
$H->auto = false; // this guard plays a visitor: only the runs it starts keep the site
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
if (!function_exists('posix_kill') || !function_exists('proc_open')) { echo "[SKIP] needs the posix extension\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
putenv('EFB_E2E_KEEP_PID');
putenv('EFB_E2E_HELPER');

$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
$lib = __DIR__ . '/f12b-http-lib.php';
$run = 'gr21' . getmypid() . 'x' . mt_rand(100, 999);
$tmp = sys_get_temp_dir() . '/efb-' . $run;
@mkdir($tmp, 0777, true);
/** WordPress as the site's owner has it (WP-CLI without a mark of a test run); $code's JSON. */
$wp = function ($code) use ($cli, $H) {
	$l = array_values(array_filter(explode("\n", (string) shell_exec($cli . ' eval ' . escapeshellarg('global $wpdb; $p = $wpdb->prefix; ' . $code) . ' --path=' . escapeshellarg($H->site) . ' --allow-root 2>/dev/null')), 'strlen'));
	return json_decode($l ? end($l) : '', true);
};

/* The site's mail server: it takes the mails of this guard's form (its address) and writes down each one, and whether another filter had answered for it first. */
$mu = rtrim($H->site, '/') . '/wp-content/mu-plugins/efb-guard-' . $run . '.php';
$src = "<?php\n/* TEST ONLY (tests/test-tests-guest-r21.php): takes the mails to {$run} addresses. Removed by the test. For everybody, not only for a run (no efb_e2e_guest_free()). */\nadd_filter('pre_wp_mail', static function (\$pre, \$a) {\n\tif (strpos(implode(',', (array) \$a['to']), '{$run}') === false) return \$pre;\n\tfile_put_contents(" . var_export("$tmp/mail.log", true) . ", (null !== \$pre ? 'caught ' : (is_file(" . var_export("$tmp/mail-down", true) . ") ? 'down ' : 'sent ')) . implode(',', (array) \$a['to']) . ' ' . (preg_match('/{$run}v\\d+/', (string) \$a['message'], \$m) ? \$m[0] : '-') . \"\\n\", FILE_APPEND | LOCK_EX);\n\treturn is_file(" . var_export("$tmp/mail-down", true) . ") ? false : true;\n}, 9999, 2);\n"
	// 3: a slow page load: it has read the plan and goes on when the guard says so.
	. "if (isset(\$_GET['slow-{$run}'])) { get_option('emsfb_pro'); touch(" . var_export("$tmp/slow.began", true) . "); for (\$i = 0; \$i < 3000 && !is_file(" . var_export("$tmp/slow.go", true) . "); \$i++) { usleep(100000); clearstatcache(); } }\n";
$H->temp_mu($mu, $src); // recorded: a killed guard's file goes with the next start. It names efb_e2e_guest_free: it sees everybody's mails, not only a run's
$F = null;
$tracks = array();
register_shutdown_function(function () use (&$F, &$tracks, $tmp, $wp, $run) {
	if ($F) $wp('foreach (' . var_export($tracks, true) . ' as $t) foreach ($wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE \'efb\\\\_op\\\\_%%\' AND option_value LIKE %s", "%" . $t . "%")) as $o) delete_option($o); $wpdb->delete("{$p}emsfb_notify_q", array("form_id" => ' . (int) $F['form_id'] . ')); $l = get_option("efb_email_log", null); if (is_array($l)) { $k = array_values(array_filter($l, function ($x) { return strpos(json_encode($x), "' . $run . '") === false; })); if ($k) update_option("efb_email_log", $k, false); else delete_option("efb_email_log"); } include ' . var_export(__DIR__ . '/e2e-wp/mu-plugins/efb-e2e-0guard.php', true) . '; echo 1;');
	foreach ((array) glob("$tmp/*") as $x) @unlink($x);
	@rmdir($tmp);
});

$F = $H->ctl('f11-form', 'Guest r21 ' . $run, 'spam_off=1&sendEmail=true&email=owner-' . $run . '@example.org');
$n = 0;
/** One visitor opens the form and sends it; the answer and what the site has of it afterwards. */
$visit = function ($wait = 6) use ($H, $F, $run, $tmp, $wp, &$n, &$tracks) {
	$V = new EfbF12bHttp();
	$V->auto = false;
	$who = $run . 'v' . (++$n);
	$r = $V->submit($F['form_id'], array(array('id_' => $F['email'], 'name' => 'Email', 'type' => 'email', 'value' => $who . '@visitor.example'), array('id_' => $F['name'], 'name' => 'Name', 'type' => 'text', 'value' => $who)));
	$a = EfbF11Http::answer($r);
	$track = (string) ($a['track'] ?? '');
	if ($track !== '') $tracks[] = $track;
	$o = array('status' => $r['status'], 'stored' => 0, 'sent' => 0, 'caught' => 0, 'log' => 0);
	$end = microtime(true) + $wait;
	do { // the mails go out after the answer
		usleep(300000);
		$m = (string) @file_get_contents("$tmp/mail.log");
		$o['sent'] = preg_match_all('/^sent .*' . $who . '\b/m', $m);
		$o['caught'] = preg_match_all('/^caught .*' . $who . '\b/m', $m);
	} while ($o['sent'] + $o['caught'] + preg_match_all('/^down .*' . $who . '\b/m', $m) < 2 && microtime(true) < $end);
	usleep(400000);
	$s = $wp('$t = ' . var_export($track, true) . '; $l = (array) get_option("efb_email_log", array()); echo json_encode(array((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}emsfb_msg_ WHERE track = %s AND entry_status = 0", $t)), count(array_filter($l, function ($x) use ($t) { return $t !== "" && strpos((string) ($x["subject"] ?? ""), $t) !== false; }))));');
	$o['stored'] = (int) ($s[0] ?? 0);
	$o['log'] = (int) ($s[1] ?? 0);
	return $o + array('track' => $track, 'who' => $who);
};
$log = function ($track) use ($wp) { return $track === '' ? 0 : (int) $wp('$l = (array) get_option("efb_email_log", array()); echo json_encode(count(array_filter($l, function ($x) { return strpos((string) ($x["subject"] ?? ""), ' . var_export($track, true) . ') !== false; })));'); };
$short = function ($o) { unset($o['track'], $o['who']); return $o; };
/** The helpers' switches, recorders and records on the site. */
$left = function () use ($wp) { return $wp('echo json_encode($wpdb->get_results("SELECT option_name AS n, option_value AS v FROM {$wpdb->options} WHERE option_name LIKE \'efb\\\\_e2e\\\\_%\' ORDER BY option_name", ARRAY_A));'); };
$names = function () use ($left) { return array_values(array_intersect(array_column((array) $left(), 'n'), array('efb_e2e_f11_fail_insert', 'efb_e2e_capture_mail', 'efb_e2e_mails', 'efb_e2e_mail_bodies', 'efb_e2e_f12b_mock'))); };

/* The run: its switches on, a send of its own; waits; ends or is killed. */
file_put_contents("$tmp/run.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->keep_site(array("WPLANG")); $H->ctl("f11-mu"); $H->ctl("mails", "clear"); $H->ctlb("mock", "1");'
	. ' $F = $H->ctl("f11-form", "Guest r21 run", "spam_off=1&sendEmail=true&email=run-' . $run . '@example.org"); $sub = function () use ($H, $F) { $H->fresh_jar(); $r = $H->submit($F["form_id"], array(array("id_" => $F["email"], "name" => "Email", "type" => "email", "value" => "run@example.org"), array("id_" => $F["name"], "name" => "Name", "type" => "text", "value" => "x"))); return $r["status"]; };'
	. ' $a = $sub(); for ($i = 0; $i < 25; $i++) { usleep(200000); $m = (array) $H->ctl("mails"); if (count($m) >= 2) break; } $H->ctl("set-option", "efb_e2e_f11_fail_insert", "1"); $b = $sub();'
	. ' file_put_contents($argv[2], json_encode(array($a, $b, count($m) >= 2, strpos(json_encode($m), "visitor.example") !== false))); $end = time() + 120; while (!is_file($argv[1]) && time() < $end) { usleep(100000); clearstatcache(); }'
	. ' if (is_file($argv[1] . ".q")) echo $H->ctl("nq-run") ? "" : ""; $m = $H->ctl("mails"); file_put_contents($argv[2] . ".end", json_encode($m)); exit(0);');
$start = function ($i) use ($tmp) {
	$p = proc_open(array('setsid', PHP_BINARY, "$tmp/run.php", "$tmp/go$i", "$tmp/ready$i"), array(0 => array('file', '/dev/null', 'r'), 1 => array('file', "$tmp/out$i", 'w'), 2 => array('file', "$tmp/out$i", 'a')), $x, __DIR__);
	$end = microtime(true) + 90;
	while (!is_file("$tmp/ready$i") && microtime(true) < $end && proc_get_status($p)['running']) { usleep(100000); clearstatcache(); }
	return array($p, proc_get_status($p)['pid'], json_decode((string) @file_get_contents("$tmp/ready$i"), true));
};
file_put_contents("$tmp/next.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->keep_site(); echo "READY\n";');
$good = array('status' => 200, 'stored' => 1, 'sent' => 2, 'caught' => 0, 'log' => 2);

shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/next.php") . ' 2>&1'); // what the helpers from before r21 caught and left on this site is not this guard's
$before = $names();
$v0 = $visit();
t('(without a run a visitor\'s send is stored, its 2 mails go out and are logged)', $short($v0), $good);

/* 1. During a run, and after its end. */
list($p, , $r) = $start(1);
t('the run\'s own requests see its switches (its mail caught, then the save fails)', $r, array(200, 500, true, false));
$v1 = $visit();
$v2 = $visit();
t('while the run has "fail the save" and the mail capture on, a visitor\'s send is stored, answered 200, its mails go out once and are logged', array($short($v1), $short($v2)), array($good, $good));
/* d. The mail server is down for one visitor: the 2 mails wait in the queue, and the run works the queue. */
touch("$tmp/mail-down");
$v5 = $visit();
$fid = (int) $F['form_id'];
$jobs = function () use ($wp, $fid, $run) { return $wp('echo json_encode($wpdb->get_results("SELECT state, attempts, dest FROM {$p}emsfb_notify_q WHERE form_id = ' . $fid . ' AND dest LIKE \'%' . $run . '%\' ORDER BY id", ARRAY_N));'); }; // a site that names an address of its own in the settings also mails that one
$wp('$wpdb->query("UPDATE {$p}emsfb_notify_q SET next_at = ' . (time() - 5) . ' WHERE form_id = ' . $fid . ' AND state = \'queued\'"); echo 1;');
$j0 = $jobs();
unlink("$tmp/mail-down"); // only now: the site's own retry would send them first on a slow machine
touch("$tmp/go1.q");
touch("$tmp/go1");
proc_close($p);
t('(a visitor\'s 2 mails the mail server refused wait in the queue)', array($v5['stored'], $v5['sent'], array_column((array) $j0, 0)), array(1, 0, array('queued', 'queued')));
$wp('add_filter("query", function ($q) { return str_replace("WHERE state = \'queued\' AND next_at <=", "WHERE form_id = ' . $fid . ' AND state = \'queued\' AND next_at <=", $q); }); echo json_encode(\Emsfb\Notify_Queue::run());'); // the site's WP-Cron, for this guard's form only
$m = (string) @file_get_contents("$tmp/mail.log");
t('the run\'s queue runner leaves a visitor\'s waiting mails alone: the site sends them, once', array(preg_match_all('/^sent .*' . $v5['who'] . '\b/m', $m), preg_match_all('/^caught .*' . $v5['who'] . '\b/m', $m)), array(2, 0));
$m = (string) @file_get_contents("$tmp/ready1.end");
t('what the run caught holds no visitor\'s address', array($m !== '', strpos($m, 'visitor.example')), array(true, false));
t('after the run the visitors\' rows are still in the e-mail log', array($log($v0['track']), $log($v1['track']), $log($v2['track'])), array(2, 2, 2));
t('…and the switches are again what they were', $names(), $before);

/* 2. Killed with its switches on: they stop by themselves, and the next start clears them. */
list($p, $pid, $r) = $start(2);
posix_kill(-$pid, 9);
proc_close($p);
$v3 = $visit();
t('after a kill with the switches on a visitor\'s send is stored, answered 200, its mails go out once and are logged', $short($v3), $good);
shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/next.php") . ' 2>&1');
t('the next start clears the switches and what was caught', $names(), $before);
$v4 = $visit();
t('a visitor\'s send after the next start', $short($v4), $good);
t('the rows of all visitors are still in the e-mail log', array($log($v1['track']), $log($v2['track']), $log($v3['track'])), array(2, 2, 2));
/* 3. A page load that began with the run's plan on and ends after the site was put back (a busy server) writes what follows from that plan last. */
$lic = function () use ($wp) { return $wp('echo json_encode($wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN (\'emsfb_pro\', \'emsfb_license_lapse_cause\', \'emsfb_license_failed_since\', \'emsfb_license_fail_reason\') ORDER BY option_name", ARRAY_N));'); };
$l0 = $lic();
file_put_contents("$tmp/plan.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->keep_site(array("WPLANG")); $H->ctl("plan", "0"); touch($argv[1]); for ($i = 0; $i < 3000 && !is_file($argv[1] . ".end"); $i++) { usleep(100000); clearstatcache(); }');
$null = array(0 => array('file', '/dev/null', 'r'), 1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w'));
$until = function ($f) { for ($i = 0; $i < 1800 && !is_file($f); $i++) { usleep(100000); clearstatcache(); } return is_file($f); };
$p = proc_open(array(PHP_BINARY, "$tmp/plan.php", "$tmp/plan.on"), $null, $x);
$until("$tmp/plan.on");
$q = proc_open(array(PHP_BINARY, '-r', '@file_get_contents($argv[1], false, stream_context_create(array("http" => array("timeout" => 600))));', $H->base . '/?slow-' . $run . '=1'), $null, $x);
$began = $until("$tmp/slow.began");
touch("$tmp/plan.on.end");
proc_close($p);
$l1 = $lic();
touch("$tmp/slow.go");
proc_close($q);
t('a page load that is slower than the run\'s end leaves the site\'s plan and licence state as the owner has them', array($began, $l1, $lic()), array(true, $l0, $l0));
t('no record of a run is left', array_values(preg_grep('/^efb_e2e_(run|made_mail)_/', array_column((array) $left(), 'n'))), array());

$H->ctl('f12-delete-form', (string) $F['form_id']);
efb_done();
