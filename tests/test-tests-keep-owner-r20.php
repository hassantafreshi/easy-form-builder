<?php
/**
 * QA r20 T4 (decision 23 on test sites): what the owner changes while a test run keeps the site stays, and everything
 * the run changed goes back exactly.
 *
 *  a. The owner's Save in wp-admin (EFB settings, WordPress' General settings) during a run was put back with the run's
 *     own changes when the run ended: the owner's change was lost.
 *  b. A page load that met a test's plan wrote the licence state (emsfb_license_lapse_cause, the last check, emsfb_pro),
 *     which stayed after the run.
 *  c. ctl plan emptied the settings row's e-mail column and set edit_by to 0.
 *  d. The run's mails stayed in the site's e-mail log.
 *
 * A run sets a plan, settings, the site's tagline and logs a mail; visitors load pages all the time; the owner signs in
 * and saves EFB's settings and the tagline; then the run writes the same items again and ends, or is killed (once, and
 * twice in a row). Needs the e2e site (tests/e2e-wp/README.md); [SKIP] otherwise. Run under the e2e lock:
 *   php tests/test-tests-keep-owner-r20.php
 */
require __DIR__ . '/f12b-http-lib.php';
$passed = 0;
$failed = 0;
function ok($name, $ok, $detail = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($detail !== '' ? ': ' . $detail : '') . "\n";
	$failed++;
}
$H = new EfbF12bHttp();
$H->auto = false; // this guard plays the owner: only the runs it starts keep the site
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
if (!function_exists('posix_kill') || !is_dir('/proc/self')) { echo "[SKIP] needs Linux with the posix extension\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
putenv('EFB_E2E_KEEP_PID'); // this guard plays the owner: its own writes are never a test run's

$site = rtrim((string) getenv('EFB_E2E_SITE_DIR'), '/');
$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
$lib = __DIR__ . '/f12b-http-lib.php';
$tmp = sys_get_temp_dir() . '/efb-owner-r20-' . getmypid();
@mkdir($tmp, 0777, true);
$wp = function ($code) use ($cli, $site) {
	return trim((string) shell_exec($cli . ' eval ' . escapeshellarg('global $wpdb; $p = $wpdb->prefix; ' . $code) . ' --path=' . escapeshellarg($site) . ' --allow-root 2>/dev/null'));
};
$lic = array('emsfb_pro', 'emsfb_pro_activeCode', 'emsfb_pro_ac_date', 'emsfb_pro_confirmed', 'emsfb_pro_confirm', 'emsfb_license_info', 'emsfb_license_lapse_cause', 'emsfb_license_failed_since', 'emsfb_license_fail_reason');
/** The site's settings, plan, licence state, tagline, language, e-mail log and the helpers' own records. */
$state = function () use ($wp, $lic) {
	$j = json_decode($wp('$o = array(); $all = $wpdb->get_results("SELECT * FROM {$p}emsfb_setting ORDER BY id", ARRAY_A); $r = end($all); $n = function ($v) use (&$n) { return is_array($v) ? array_map($n, $v) : (null === $v ? "" : (is_bool($v) ? ($v ? "1" : "0") : ("true" === $v ? "1" : ("false" === $v ? "0" : (string) $v)))); }; foreach ((array) json_decode($r["setting"], true) as $k => $v) { $o["row:$k"] = md5(wp_json_encode($v)); $o["same"][$k] = md5(wp_json_encode($n($v))); }'
		. ' $o["rows"] = count($all); foreach (array("email", "edit_by", "date") as $c) $o["col:$c"] = (string) $r[$c]; $old = array_slice($all, 0, -1); $o["olderRows"] = md5(wp_json_encode($old));'
		. ' foreach ((array) json_decode((string) $wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name = \'emsfb_settings\'"), true) as $k => $v) $o["copy:$k"] = md5(wp_json_encode($v));'
		. ' foreach (' . var_export(array_merge($lic, array('blogdescription', 'WPLANG')), true) . ' as $n) $o["option:$n"] = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $n));'
		. ' $o["log"] = array_map(function ($x) { return ($x["to"] ?? "") . "|" . ($x["subject"] ?? "") . "|" . ($x["date"] ?? ""); }, (array) get_option("efb_email_log", array()));'
		. ' $o["records"] = $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE \'efb\\\\_e2e\\\\_site\\\\_owner%\' OR option_name LIKE \'efb\\\\_e2e\\\\_site\\\\_seen%\' OR option_name LIKE \'efb\\\\_e2e\\\\_made%\' OR option_name = \'efb_e2e_site_keeps\' ORDER BY option_name"); echo wp_json_encode($o);'), true);
	return is_array($j) ? $j : array();
};
$diff = function (array $want, array $now) {
	$o = array();
	foreach (array(&$want, &$now) as &$a) if (isset($a['same'])) ksort($a['same']); // which settings the row has, not in which order: the owner's Save adds those an older or small row did not have
	unset($a);
	foreach (array_unique(array_merge(array_keys($want), array_keys($now))) as $k) if (($want[$k] ?? null) !== ($now[$k] ?? null)) $o[] = $k . ': ' . substr(json_encode($want[$k] ?? null), 0, 90) . ' -> ' . substr(json_encode($now[$k] ?? null), 0, 90);
	return substr(implode('; ', $o), 0, 900);
};
/* A row in the site's e-mail log, as a mail that could not be sent writes it: mail.php <address> [tagline]. */
file_put_contents("$tmp/mail.php", '<?php if (!class_exists("EmsfbEmailHandler")) require_once ' . var_export(dirname(__DIR__) . '/includes/class-email-handler.php', true) . '; EmsfbEmailHandler::log_email_failure($args[0], "R20 mail"); if (isset($args[1])) update_option("blogdescription", $args[1]);');
$mail = $cli . ' eval-file ' . escapeshellarg("$tmp/mail.php") . ' %s --path=' . escapeshellarg($site) . ' --allow-root 2>/dev/null';

/* The run: a plan, two settings, the tagline and a logged mail; waits for the owner; writes them again. */
file_put_contents("$tmp/run.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $mode = $argv[1]; $H->keep_site(array("WPLANG", "blogdescription"));'
	. ' $w = function ($n) use ($H) { $H->ctl("plan", "0"); $H->ctlb("row-set", "spam_min_time", json_encode((string) $n)); $H->ctlb("row-set", "spam_retention_days", json_encode((string) (40 + $n))); shell_exec(sprintf(' . var_export($mail, true) . ', escapeshellarg("run@example.test") . " " . escapeshellarg("test run $n"))); for ($i = 0; $i < 3; $i++) $H->http("GET", "/", null, array(), false); };'
	. ' $w(7); echo "READY\n"; $end = time() + 90; while (!is_file($argv[2]) && time() < $end) { usleep(50000); clearstatcache(); } $w(8); echo "AGAIN\n"; if ($mode !== "kill") exit(0); sleep(120);');
$start = function ($mode) use ($tmp) {
	static $i = 0;
	$go = "$tmp/go" . (++$i);
	$p = proc_open(array('setsid', PHP_BINARY, "$tmp/run.php", $mode, $go), array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, __DIR__);
	stream_set_blocking($pipes[1], false);
	stream_set_blocking($pipes[2], false);
	return array('p' => $p, 'pid' => (int) proc_get_status($p)['pid'], 'pipes' => $pipes, 'out' => '', 'go' => $go);
};
$until = function (array &$r, $word) {
	$end = microtime(true) + 90;
	while (microtime(true) < $end) {
		$r['out'] .= (string) stream_get_contents($r['pipes'][1]) . (string) stream_get_contents($r['pipes'][2]);
		if (strpos($r['out'], $word) !== false || !proc_get_status($r['p'])['running']) return;
		usleep(50000);
	}
};
$kill = function (array $r) { posix_kill(-$r['pid'], 9); usleep(200000); };
$reap = function (array $r) { stream_set_blocking($r['pipes'][1], true); $o = (string) stream_get_contents($r['pipes'][1]) . (string) @stream_get_contents($r['pipes'][2]); fclose($r['pipes'][1]); fclose($r['pipes'][2]); proc_close($r['p']); @unlink($r['go']); return $r['out'] . $o; };
file_put_contents("$tmp/next.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->keep_site(); echo "READY\n";');
$next = function () use ($tmp) { return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/next.php") . ' 2>&1'); };
/* Visitors: page loads all the time, from this guard's side. */
$visitors = array();
for ($i = 0; $i < 3; $i++) $visitors[] = proc_open(array('sh', '-c', 'while :; do curl -s -m 30 -o /dev/null ' . escapeshellarg($H->base . '/?p=1') . '; curl -s -m 30 -o /dev/null ' . escapeshellarg($H->base . '/wp-login.php') . '; done'), array(0 => array('file', '/dev/null', 'r'), 1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $vp);
$stop = function () use (&$visitors) { foreach ($visitors as $v) { proc_terminate($v, 9); proc_close($v); } $visitors = array(); };
register_shutdown_function($stop);

$snap = $H->ctl('site-snap', 'blogdescription,WPLANG,efb_email_log,new_admin_email');
file_put_contents("$tmp/snap.json", json_encode($snap));
$nonce = $H->admin();
/** The owner in wp-admin: EFB's settings page (one value changed, all others as the page showed them) and the tagline. */
$owner = function ($days, $tag) use ($H, $nonce, $mail) {
	$page = $H->owner_settings();
	$page['spam_retention_days'] = (string) $days;
	$r = $H->ajax(array('action' => 'set_settings_Emsfb', 'nonce' => $nonce, 'message' => json_encode($page)));
	$g = $H->http('GET', '/wp-admin/options-general.php', null, array(), false);
	$b = '';
	if (preg_match('/<form[^>]*action="options\.php".*?<\/form>/s', $g['body'], $m)) {
		$f = array();
		$d = new DOMDocument();
		@$d->loadHTML('<?xml encoding="utf-8"?>' . $m[0]);
		foreach ($d->getElementsByTagName('input') as $e) if (!in_array($e->getAttribute('type'), array('radio', 'checkbox', 'submit', 'button'), true) || $e->hasAttribute('checked')) $f[$e->getAttribute('name')] = $e->getAttribute('value');
		foreach ($d->getElementsByTagName('select') as $e) foreach ($e->getElementsByTagName('option') as $x) if ($x->hasAttribute('selected')) { $f[$e->getAttribute('name')] = $x->getAttribute('value'); break; }
		$f['blogdescription'] = $tag;
		$b = $H->http('POST', '/wp-admin/options.php', http_build_query($f), array('Content-Type' => 'application/x-www-form-urlencoded'), false)['status'];
	}
	shell_exec(sprintf($mail, escapeshellarg('visitor@example.org'))); // a mail of the site itself, not of the run
	return array(!empty($r['json']['data']['success']) || !empty($r['json']['success']), $b);
};
$first = $state();
$last = (int) $wp('echo $wpdb->get_var("SELECT MAX(id) FROM {$p}emsfb_setting");');
$owner(90, 'Owner tagline'); // what a Save writes in its own form is there: only what he changes below is his change
$base = $state();
ok('(the site can be read; nothing kept or recorded)', isset($base['option:emsfb_pro']) && $base['records'] === array() && $nonce !== '', json_encode(array($base['records'] ?? null, $nonce)));

/**
 * What the site must be: as before, with the owner's own changes ($m, $s: the state right before and after they were
 * made). The Save stores all settings of the page: only the ones it changed are the owner's ("1" for true is not one).
 */
$with = function (array $was, array $m, array $s, $tag) {
	foreach ($s['same'] as $k => $h) if ($h !== ($m['same'][$k] ?? null)) { $was["row:$k"] = $s["row:$k"]; $was["copy:$k"] = $s["copy:$k"]; $was['same'][$k] = $h; }
	$was['option:blogdescription'] = $tag;
	foreach (array('col:email', 'col:edit_by', 'col:date') as $k) $was[$k] = $s[$k];
	$was['log'] = array_slice(array_merge($was['log'], array_slice($s['log'], -1)), -200); // the site's own mail came last; the log holds 200
	return $was;
};
$round = function ($mode, $days, $tag, array $was) use ($start, $until, $owner, $state, $with, $kill, $reap) {
	$r = $start($mode);
	$until($r, 'READY');
	$mid = $state();
	$did = $owner($days, $tag);
	$s = $state();
	touch($r['go']);
	$until($r, 'AGAIN');
	if ($mode === 'kill') $kill($r);
	$out = $reap($r);
	return array($with($was, $mid, $s, $tag), $mid, $did, $s, $out);
};

/* 1. A run that ends by itself. */
list($want, $mid, $did, $s) = $round('clean', 91, 'Owner tagline A', $base);
ok('(the run changed the plan, a setting and the tagline; the owner\'s two saves went through)', $mid['option:emsfb_pro'] === '0' && $mid['option:blogdescription'] === 'test run 7' && $did === array(true, 302) && $s['option:blogdescription'] === 'Owner tagline A' && $s['same']['spam_retention_days'] === md5(json_encode('91')) && $want['same']['package_type'] === $base['same']['package_type'], json_encode(array($mid['option:emsfb_pro'], $mid['option:blogdescription'], $did, $s['option:blogdescription'])));
$now = $state();
ok('ctl plan and row-set left the settings row\'s e-mail, edit_by and date as they were', $mid['col:email'] === $base['col:email'] && $mid['col:edit_by'] === $base['col:edit_by'] && $mid['col:date'] === $base['col:date'], $diff($base, $mid));
ok('a run that ends: the owner\'s saves stay, all else (plan, licence state, settings, e-mail log) is as before', $diff($want, $now) === '', $diff($want, $now));

/* 2. Killed once. */
list($want, , , , $o) = $round('kill', 92, 'Owner tagline B', $want);
$out = $next();
$now = $state();
ok('a killed run, after the next start: the owner\'s saves stay, all else is as before', $diff($want, $now) === '', $diff($want, $now) . ' | ' . substr($out, -400));

/* 3. Killed twice in a row, the owner saving during both. */
list($want) = $round('kill', 93, 'Owner tagline C', $want);
list($want) = $round('kill', 94, 'Owner tagline D', $want);
$out = $next();
$now = $state();
ok('two runs killed one after the other, after the next start: the owner\'s saves stay, all else is as before', $diff($want, $now) === '', $diff($want, $now) . ' | ' . substr($out, -400));

/* The owner's own changes go again (this guard made them). */
$stop();
$wp('$wpdb->query("DELETE FROM {$p}emsfb_setting WHERE id > ' . $last . '");'); // a Save adds a row on a site with fewer than three
$H->ctl('site-restore', "$tmp/snap.json");
$now = $state();
ok('(the site is as it began)', $diff($first, $now) === '', $diff($first, $now));
foreach (array('run.php', 'next.php', 'mail.php', 'snap.json') as $f) @unlink("$tmp/$f");
@rmdir($tmp);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
