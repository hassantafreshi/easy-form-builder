<?php
/**
 * QA r18 T-tests (decision 23 on test sites: keep the owner's data; never leave a test's change or account behind).
 *
 *  T1. Two back-to-back SIGKILLs (`timeout -s KILL`, which kills the run and its helper calls) left the killed runs'
 *      captcha keys, spam settings, emsfb_settings, a dismissed notice and two test accounts (one an administrator
 *      whose password is in the repository) on the site. Causes:
 *      - a run killed this way stays a zombie for a few seconds (nobody has collected it yet), and a zombie counted as
 *        alive: the second run's start skipped the first run, took its own snapshot of the first run's changes, and
 *        the next start then put those back as "the owner's";
 *      - a helper call or an HTTP request of the run that was still running when the run died finished after the
 *        next start had already put the site back, or counted as the owner's;
 *      - the accounts a test makes were never recorded, so nothing removed them after a kill.
 *      Now a zombie counts as gone; the next start waits (bounded) until the stopped run's helper calls and requests
 *      are done; a request that the stopped run sent after it died is refused; and every account a test helper makes
 *      is recorded and removed once its run has ended (an account that was there before is never touched).
 *  T2. A request that ended after the run released left its efb_e2e_site_seen_<pid> option behind: such leftovers
 *      are now removed by the next start.
 *  QA r19 T2: the guard's own tidy-up deleted every efb_e2e_site_* option, also the keep sweep's report of an earlier
 *      killed run (efb_e2e_site_keeps_held), and failed when the site had one. That record is kept as it was (the
 *      guard adds a marked one for its run when the site has none, so it always proves this).
 *
 * Needs the e2e site (tests/e2e-wp/README.md); [SKIP] otherwise. Run under the e2e lock:
 *   php tests/test-tests-keep-site-r18.php
 */
$passed = 0;
$failed = 0;
function t($name, $ok, $detail = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($detail !== '' ? ': ' . $detail : '') . "\n";
	$failed++;
}

require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
$H->auto = false; // this guard plays the owner: only the runs it starts keep the site
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
if (!function_exists('posix_kill') || !is_dir('/proc/self')) { echo "[SKIP] needs Linux with the posix extension (process groups, /proc)\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
putenv('EFB_E2E_KEEP_PID'); // this guard plays the owner: its own writes are never a test run's
require_once __DIR__ . '/e2e-wp/keeps-held-guard.php';
$held = efb_e2e_held_begin($H); // QA r19 T2: an earlier sweep's report stays as it is

$site = rtrim((string) getenv('EFB_E2E_SITE_DIR'), '/');
$mu = $site . '/wp-content/mu-plugins';
$made = $site . '/wp-content/efb-e2e-made';
$opt = 'emsfb_r18_keep_probe';
$meta = 'emsfb_spam_notice_dismissed';
$tmp = sys_get_temp_dir() . '/efb-keep-r18-' . getmypid();
@mkdir($tmp, 0777, true);
$lib = __DIR__ . '/f12b-http-lib.php';
$ctlFile = __DIR__ . '/e2e-wp/ctl.php';
$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
/** PHP code run in WordPress as a separate process (the owner, not a test run); returns what it printed. */
$wp = function ($code) use ($cli, $site) {
	return trim((string) shell_exec($cli . ' eval ' . escapeshellarg($code) . ' --path=' . escapeshellarg($site) . ' --allow-root 2>/dev/null'));
};
// What the plugin noted about its language packs follows from the site's language (efb_e2e_site_follows()): putting the language back
// plans one more look, which writes its time at any later page load. It is no setting of the owner's.
$snap = function () use ($H, $opt, $meta) {
	$s = $H->ctl('site-snap', 'efb_e2e_r18%,WPLANG,usermeta:' . $meta);
	if (!is_array($s)) return array();
	foreach (array_keys((array) ($s['options'] ?? array())) as $n) if (strpos((string) $n, 'emsfb_language_packs_') === 0) unset($s['options'][$n]);
	return $s;
};
$same = function ($a, $b) { return isset($a['row'], $b['row']) && $a['row'] == $b['row'] && $a['options'] == $b['options'] && ($a['usermeta'] ?? null) == ($b['usermeta'] ?? null); };
$diff = function ($a, $b) {
	$out = array();
	if (($a['row'] ?? null) != ($b['row'] ?? null)) $out[] = 'the settings row';
	foreach (array_unique(array_merge(array_keys((array) ($a['options'] ?? array())), array_keys((array) ($b['options'] ?? array())))) as $n) if (($b['options'][$n] ?? null) != ($a['options'][$n] ?? null)) $out[] = $n;
	if (($a['usermeta'] ?? null) != ($b['usermeta'] ?? null)) $out[] = 'user meta';
	return implode(', ', $out);
};
$users = function () use ($wp) { return $wp('global $wpdb; echo implode(",", array_map(function ($u) { return $u->ID . ":" . $u->user_login; }, $wpdb->get_results("SELECT ID, user_login FROM {$wpdb->users} ORDER BY ID")));'); };
$books = function () use ($wp) { return $wp('global $wpdb; echo implode(",", $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE (option_name LIKE \'efb\\\\_e2e\\\\_site\\\\_%\' AND option_name <> \'efb_e2e_site_keeps_held\') OR option_name LIKE \'efb\\\\_e2e\\\\_made\\\\_%\' ORDER BY option_name"));'); };
$watchers = function () use ($mu) { return array_values(array_filter((array) @scandir($mu), function ($f) { return strpos($f, 'efb-e2e-keep-watch-') === 0; })); };
$muList = function () use ($mu) { $l = array_values(array_diff((array) @scandir($mu), array('.', '..'))); sort($l); return $l; };

/** Starts a process (its own process group when $group), waits until $ready (READY in its output, or a file); returns [proc, pid]. */
$start = function (array $cmd, $ready = 'READY', $group = true) {
	$p = proc_open($group ? array_merge(array('setsid'), $cmd) : $cmd, array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, __DIR__);
	stream_set_blocking($pipes[1], false);
	stream_set_blocking($pipes[2], false);
	$out = '';
	$end = microtime(true) + 90;
	while (microtime(true) < $end) {
		$out .= (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
		clearstatcache();
		if ($ready[0] === '/' ? is_file($ready) : strpos($out, $ready) !== false) break;
		if (!proc_get_status($p)['running']) break;
		usleep(50000);
	}
	return array('p' => $p, 'pid' => (int) proc_get_status($p)['pid'], 'pipes' => $pipes, 'out' => $out);
};
/** SIGKILL: the whole process group (as `timeout -s KILL` does: the run and its helper calls) or only the run. Not collected: it stays a zombie until $reap. */
$kill = function (array $r, $group = true) { posix_kill($group ? -$r['pid'] : $r['pid'], 9); usleep(200000); };
$reap = function (array $r) { $o = (string) @stream_get_contents($r['pipes'][1]) . (string) @stream_get_contents($r['pipes'][2]); @fclose($r['pipes'][1]); @fclose($r['pipes'][2]); proc_close($r['p']); return $r['out'] . $o; };
$state = function ($pid) { $s = @file_get_contents("/proc/{$pid}/stat"); return false === $s ? '' : substr($s, strrpos($s, ')') + 2, 1); };
/** The next test start (keep_site): returns [output, seconds]. */
file_put_contents("$tmp/next.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->keep_site(array(' . var_export($opt, true) . ')); echo "READY\n";');
$next = function () use ($tmp) { $t = microtime(true); $o = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/next.php") . ' 2>&1'); return array($o, microtime(true) - $t); };

// The run: keeps the site, then changes it the way test-spam-notice.php does (settings row, an option, a dismissed
// notice through a helper process) and makes two accounts (ctl user, ctl-f12b user).
$cliPhp = var_export($cli, true);
$sitePhp = var_export($site, true);
file_put_contents("$tmp/run.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $mode = $argv[1] ?? "basic"; $up = $argv[2] ?? "";'
	. ' $ev = function ($c) { return shell_exec(' . $cliPhp . ' . " eval " . escapeshellarg($c) . " --path=" . escapeshellarg(' . $sitePhp . ') . " --allow-root 2>/dev/null"); };'
	. ' if ($mode === "nokeep") { $H->ctl("user", "efb_r18_nokeep", "editor"); $H->ctl("user", "efb_r18_pre", "subscriber"); echo "READY\n"; if ($up === "exit") exit(0); sleep(120); exit(0); }'
	. ' $H->keep_site(array("efb_e2e_r18%", "usermeta:' . $meta . '"));'
	. ' $H->ctl("f12-setting", "siteKey=r18-site-" . getmypid() . "&captcha_provider=recaptcha_v2&spam_min_time=7");'
	. ' $H->ctl("set-option", ' . var_export($opt, true) . ', "run-" . getmypid());'
	. ' $H->ctl("user", "efb_r18_admin", "administrator"); $H->ctlb("user", "efb_r18_sub");'
	. ' $ev("update_user_meta(1, \"' . $meta . '\", \"run-' . '\" . getmypid());");'
	. ' if ($mode === "child") $ev("file_put_contents(" . var_export($up, true) . ", \"1\"); sleep(3); update_option(\"efb_e2e_r18_late\", \"child\", false); update_user_meta(1, \"' . $meta . '\", \"late-child\"); \$args = array(\"f12-setting\", \"siteKey=late-child\"); include ' . str_replace('"', '\"', var_export($ctlFile, true)) . ';");'
	. ' if ($mode === "http") $H->http("GET", "/?efb_r18_slow=" . rawurlencode($up), null, array(), false);'
	. ' echo "READY\n"; sleep(120); echo "not stopped\n";');
$runCmd = function ($mode, $up = '') use ($tmp) { return array(PHP_BINARY, "$tmp/run.php", $mode, $up); };

$next(); // what the helpers of before QA r21 had caught of the site's mails goes with any start: not this guard's change
$base = $snap();
$baseUsers = $users();
$baseMu = $muList();
$baseBooks = $books();
t('(the site can be read; no test account of this guard and no keep record is there now)', isset($base['row']) && strpos($baseUsers, 'efb_r18_') === false && !$watchers() && $baseBooks === '', $baseUsers . ' / ' . $baseBooks);
$atBase = function ($label) use ($snap, $base, $same, $diff, $users, $baseUsers, $watchers, $books, $H, $held) {
	$s = $snap();
	$u = $users();
	$b = $books();
	t("$label: the settings row, the option, the dismissed notice and the language are as before", $same($base, $s), $diff($base, $s));
	t("$label: the run's accounts are gone (the site's own are all there)", $u === $baseUsers, $u);
	t("$label: no keep record, watcher or bookkeeping option is left", !$watchers() && $b === '', json_encode(array($watchers(), $b)));
	t("$label: the keep sweep's earlier report (efb_e2e_site_keeps_held) is kept as it was", efb_e2e_held_same($H, $held), json_encode(efb_e2e_held_get($H)));
};
$fixBase = function () use ($H, $base, $wp, $snap, $same, $held) {
	if (!$same($base, $snap())) $H->restore_site($base);
	$wp('require_once ABSPATH . "wp-admin/includes/user.php"; foreach (get_users(array("search" => "efb_r18_*", "search_columns" => array("user_login"))) as $u) wp_delete_user($u->ID, 1);'
		. ' global $wpdb; foreach ($wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE (option_name LIKE \'efb\\\\_e2e\\\\_site\\\\_%\' AND option_name <> \'efb_e2e_site_keeps_held\') OR option_name LIKE \'efb\\\\_e2e\\\\_made\\\\_%\'") as $o) delete_option($o);');
	efb_e2e_held_reset($H, $held); // QA r19 T2: never deleted; as it was before the step
};

/* ---------------------------------------------------------------- T1 a: the critic's double SIGKILL, deterministic. */
// Both runs are killed with their helper calls and left uncollected (zombies), as `timeout -s KILL` leaves them for a while.
$r1 = $start($runCmd('basic'));
$kill($r1);
$z1 = $state($r1['pid']);
$r2 = $start($runCmd('basic'));
$kill($r2);
$z2 = $state($r2['pid']);
$mid = $snap();
list($out, $sec) = $next();
t('T1 a. (two runs killed one after the other, both still zombies, the site changed)', $z1 === 'Z' && $z2 === 'Z' && strpos($r1['out'] . $r2['out'], 'READY') !== false && !$same($base, $mid), json_encode(array($z1, $z2)) . ' ' . $diff($base, $mid));
t('T1 a. the second run\'s start already put the first run\'s changes back (a zombie is a stopped run)', strpos($r2['out'], 'process ' . $r1['pid']) !== false, substr(trim($r2['out']), 0, 300));
$reap($r1);
$reap($r2);
$atBase('T1 a. after the next start');
t('T1 a. …and nothing was reported as the owner\'s', stripos($out, 'kept as it is now') === false, substr(trim($out), -300));
t('T1 a. …the accounts the runs made are removed and reported (the first run\'s by the second run\'s start)', stripos($r2['out'], 'removed the test account efb_r18_admin') !== false, substr(trim($r2['out']), 0, 600));
$fixBase();

/* ---------------------------------------------------------------- T1 b: the same with `timeout -s KILL`. */
$tk = function ($s) use ($runCmd) { return 'timeout -s KILL ' . (int) $s . ' ' . implode(' ', array_map('escapeshellarg', $runCmd('basic'))) . ' 2>&1'; };
$tkr = function () use ($tk) { for ($s = 6, $o = ''; $s <= 48 && strpos($o, 'READY') === false; $s *= 2) $o = (string) shell_exec($tk($s)); return $o; }; // a busy machine: longer, so the run has changed the site
$o1 = $tkr();
$o2 = $tkr();
list($out) = $next();
t('T1 b. (two runs killed by `timeout -s KILL` after they changed the site)', strpos($o1, 'READY') !== false && strpos($o2, 'READY') !== false, substr($o1 . ' | ' . $o2, -300));
$atBase('T1 b. after the next start');
$fixBase();

/* ---------------------------------------------------------------- T1 c: a helper call still running when the run dies. */
$up = "$tmp/child-up";
@unlink($up);
$r = $start($runCmd('child', $up), $up);
$kill($r, false); // only the run: its helper call goes on and writes 3 s later
$reap($r);
list($out, $sec) = $next();
sleep(4); // a write that came after the start would be here now
t('T1 c. (the run was killed while a helper call of it was running)', is_file($up), '');
$atBase('T1 c. a helper call that finished after the run died');
t('T1 c. …the next start waited for that call (bounded), so its change is the run\'s', $sec >= 1.5 && stripos($out, 'kept as it is now') === false, sprintf('%.1f s; %s', $sec, substr(trim($out), -300)));
$fixBase();

/* ---------------------------------------------------------------- T1 d: an HTTP request still running when the run dies. */
$slow = $mu . '/efb-r18-slow-probe.php';
$H->temp_mu($slow, '<?php' . "\n/* TEST ONLY (tests/test-tests-keep-site-r18.php): a slow request that changes the site. */\n"
	. 'add_action("init", function () { if (!isset($_GET["efb_r18_slow"])) return; @file_put_contents((string) $_GET["efb_r18_slow"], "1"); sleep(3); update_option("efb_e2e_r18_http", "late-http", false); update_user_meta(1, ' . var_export($meta, true) . ', "late-http"); echo "ok"; exit; });' . "\n");
$up = "$tmp/http-up";
@unlink($up);
$r = $start($runCmd('http', $up), $up);
$kill($r, false);
$reap($r);
list($out, $sec) = $next();
sleep(4);
t('T1 d. (the run was killed while its HTTP request was running)', is_file($up), '');
$atBase('T1 d. a request that finished after the run died');
t('T1 d. …not reported as the owner\'s', stripos($out, 'kept as it is now') === false, substr(trim($out), -300));
$fixBase();
// A request the stopped run's client still sends (it carries the run's mark) is refused.
$r = $start($runCmd('basic'));
$kill($r);
$reap($r);
$late = $H->http('GET', '/?efb_r18_slow=' . rawurlencode("$tmp/late-up"), null, array('X-EFB-E2E-Run' => (string) $r['pid']), false);
clearstatcache();
t('T1 d. a request sent in the name of a run that has stopped is refused before it changes anything', $late['status'] === 503 && !is_file("$tmp/late-up"), $late['status'] . ' ' . substr($late['body'], 0, 120));
$next();
$atBase('T1 d. after that');
$fixBase();
@unlink($slow);
@unlink($made . '/' . basename($slow) . '.json');
@rmdir($made);

/* ---------------------------------------------------------------- T1 e: accounts of a run that does not keep the site. */
$wp('wp_insert_user(array("user_login" => "efb_r18_pre", "user_pass" => wp_generate_password(20), "user_email" => "owner-r18@example.test", "role" => "subscriber"));');
$withPre = $users();
$r = $start($runCmd('nokeep'));
$kill($r);
$reap($r);
$mid = $users();
$wp('wp_insert_user(array("user_login" => "efb_r18_owner", "user_pass" => wp_generate_password(20), "user_email" => "owner2-r18@example.test", "role" => "editor"));'); // the owner, after the kill
$H->ctl('state');
$u = $users();
t('T1 e. (a run that does not keep the site made an account, then was killed)', strpos($mid, 'efb_r18_nokeep') !== false, $mid);
t('T1 e. any later helper call removes the account the run made', strpos($u, 'efb_r18_nokeep') === false, $u);
t('T1 e. …an account that was there before the run stays (never removed)', strpos($u, 'efb_r18_pre') !== false, $u);
t('T1 e. …and one the owner made after the kill stays', strpos($u, 'efb_r18_owner') !== false, $u);
$r = $start($runCmd('nokeep', 'exit'));
$reap($r);
$H->ctl('state');
t('T1 e. a run that ended without removing its account: the next helper call removes it', strpos($users(), 'efb_r18_nokeep') === false, $users());
$wp('require_once ABSPATH . "wp-admin/includes/user.php"; foreach (array("efb_r18_pre", "efb_r18_owner") as $l) { $x = get_user_by("login", $l); if ($x) wp_delete_user($x->ID, 1); }');
$atBase('T1 e. after that');
$fixBase();

/* ---------------------------------------------------------------- T2: a seen option left by a request that ended late. */
$dead = 999999; // no such process
$wp('update_option("efb_e2e_site_seen_' . $dead . '", array("seen" => array(), "t" => microtime(true)), false);');
$next();
t('T2 a run\'s leftover bookkeeping (efb_e2e_site_seen_<pid> of a run that is gone, kept by nobody) is removed by the next start', $books() === '', $books());
$fixBase();

/* ---------------------------------------------------------------- The site as it began. */
$atBase('the end');
t('…the mu-plugins folder too, and no record of made files or accounts', $muList() === $baseMu && !is_dir($made), json_encode(array(array_diff($muList(), $baseMu), glob($made . '/*'))));
t('…the keep sweep\'s earlier report (efb_e2e_site_keeps_held) is as the site had it' . (null === $held['orig'] ? ' (none: the one this guard added for its run is gone again)' : ''), efb_e2e_held_end($H, $held) && efb_e2e_held_get($H) == $held['orig'], json_encode(efb_e2e_held_get($H)));
foreach (array('next.php', 'run.php', 'child-up', 'http-up', 'late-up') as $f) @unlink("$tmp/$f");
@rmdir($tmp);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
