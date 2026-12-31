<?php
/**
 * QA r17 T-tests (decision 23 on test sites: keep the owner's data, never lose a notification).
 *
 *  T1. A test run killed with SIGKILL (or a suite timeout) after `ctl nq-park` left every queued owner notification
 *      parked for good: the keep sweep never put them back, only a later park did. The park now records the run
 *      (its process and start time) and the next start, or any later ctl call, queues them again once that run is
 *      gone, with their next try as it was; a park whose run is still alive is left alone. WP-Cron then sends each
 *      of them once.
 *  T2. A. A settings row that the killed run stored again with the same values in another byte form ("\/" became
 *      "/") was neither put back nor reported: its original bytes come back.
 *      B. A change the run made through HTTP (admin-ajax here) after its last ctl call was kept and reported as the
 *      owner's: while a run keeps the site a recorded watcher mu-plugin records how every request left it, so the
 *      run's own change is put back; a change made after the run stopped still stays as the owner's.
 *  T3. `ctl f12-setting ''` (a read) stored the row again, re-encoded ("\/" became "/"), and removed emsfb_settings:
 *      a read now writes nothing.
 *  T4. About 30 browser tests switch the site language and set it back to English (or not at all after a kill): an
 *      owner's Persian site was left in English. wp-env.js wpEval and f11-http-lib.php ctl('locale') keep the language
 *      (WPLANG, the users' "locale") from a run's first switch on; the tests that switch it through their own PHP call
 *      keep it themselves. Temporary mu-plugins (a slow-mail stand-in, a warning capture, an add-on server stand-in,
 *      a notice probe) are recorded (temp_mu / tempMu) and removed by any later ctl call once their run is gone.
 *
 * Needs the e2e site (tests/e2e-wp/README.md); [SKIP] otherwise. Run under the e2e lock:
 *   php tests/test-tests-keep-site-r17.php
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
putenv('EFB_E2E_KEEP_PID'); // this guard plays the owner: its own writes are never a test run's
require_once __DIR__ . '/e2e-wp/keeps-held-guard.php';
$heldRec = efb_e2e_held_begin($H); // QA r19 T2: the keep sweep's earlier report (efb_e2e_site_keeps_held) stays as it is

$site = rtrim((string) getenv('EFB_E2E_SITE_DIR'), '/');
$mu = $site . '/wp-content/mu-plugins';
$made = $site . '/wp-content/efb-e2e-made';
$opt = 'emsfb_r17_keep_probe';
$meta = 'emsfb_spam_notice_dismissed';
$tmp = sys_get_temp_dir() . '/efb-keep-r17-' . getmypid();
@mkdir($tmp, 0777, true);
$lib = __DIR__ . '/f12b-http-lib.php';
$wpenv = __DIR__ . '/wp-env.js';
$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
/** PHP code run in WordPress as a separate process (the owner, not a test run); returns what it printed. */
$wp = function ($code) use ($cli, $site) {
	return trim((string) shell_exec($cli . ' eval ' . escapeshellarg($code) . ' --path=' . escapeshellarg($site) . ' 2>/dev/null'));
};
$snap = function () use ($H, $opt, $meta) { $s = $H->ctl('site-snap', $opt . ',WPLANG,usermeta:' . $meta); return is_array($s) ? $s : array(); };
$same = function ($a, $b) { return isset($a['row'], $b['row']) && $a['row'] == $b['row'] && $a['options'] == $b['options'] && ($a['usermeta'] ?? null) == ($b['usermeta'] ?? null); };
$diff = function ($a, $b) {
	$out = array();
	if (($a['row'] ?? null) != ($b['row'] ?? null)) $out[] = 'the settings row';
	foreach ((array) ($a['options'] ?? array()) as $n => $v) if (($b['options'][$n] ?? null) != $v) $out[] = $n;
	if (($a['usermeta'] ?? null) != ($b['usermeta'] ?? null)) $out[] = 'user meta';
	return implode(', ', $out);
};
$rawRow = function () use ($H) { $s = $H->ctl('site-snap', ''); return isset($s['row']['setting']) ? base64_decode($s['row']['setting']) : ''; };
/** Starts a run, waits for READY, sends $sig (0: let it end) and waits for it to end; returns [exit code, output]. */
$run = function ($cmd, $sig, $whileUp = null) {
	$p = proc_open($cmd, array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, __DIR__);
	stream_set_blocking($pipes[1], false);
	stream_set_blocking($pipes[2], false);
	$out = '';
	$end = microtime(true) + 90;
	while (microtime(true) < $end && strpos($out, 'READY') === false) { $out .= (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]); if (!proc_get_status($p)['running']) break; usleep(100000); }
	if ($whileUp) $whileUp();
	if ($sig) proc_terminate($p, $sig);
	$end = microtime(true) + 60;
	while (microtime(true) < $end && proc_get_status($p)['running']) { $out .= (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]); usleep(100000); }
	$st = proc_get_status($p);
	if ($st['running']) proc_terminate($p, 9);
	stream_set_blocking($pipes[1], true);
	stream_set_blocking($pipes[2], true);
	$out .= (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
	fclose($pipes[1]); fclose($pipes[2]);
	proc_close($p);
	return array($st['running'] ? -1 : (int) $st['exitcode'], $out);
};
$next = array(PHP_BINARY, "$tmp/next.php");
file_put_contents("$tmp/next.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->keep_site(array(' . var_export($opt, true) . ')); echo "READY\n";');
$watchers = function () use ($mu) { return array_values(array_filter((array) @scandir($mu), function ($f) { return strpos($f, 'efb-e2e-keep-watch-') === 0; })); };
$muList = function () use ($mu) { $l = array_values(array_diff((array) @scandir($mu), array('.', '..'))); sort($l); return $l; };

/* The notification queue: every job's state and next try (the seeded ones apart). */
$track = 'R17PARK' . getmypid();
$queue = function ($seeded) use ($wp, $track) {
	$j = json_decode($wp('global $wpdb; $t = $wpdb->prefix . "emsfb_notify_q"; if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) !== $t) { echo "[]"; return; }'
		. ' echo wp_json_encode($wpdb->get_results($wpdb->prepare("SELECT id, track, state, next_at, attempts, last_error FROM `$t` WHERE track ' . ($seeded ? '=' : '<>') . ' %s ORDER BY id", ' . var_export($track, true) . '), ARRAY_A));'), true);
	return is_array($j) ? $j : array();
};

$base = $snap();
$baseMu = $muList();
$baseQ = $queue(false);
t('(the site\'s settings can be read; no keep watcher and no keep record is there now)', isset($base['row']) && !$watchers() && !glob($made . '/*.json'), json_encode($watchers()));

/* ---------------------------------------------------------------- T1: a killed run's parked notifications. */
$seed = $wp('global $wpdb; if (class_exists("\\\\Emsfb\\\\Notify_Queue")) \\Emsfb\\Notify_Queue::ready(true); $t = $wpdb->prefix . "emsfb_notify_q"; $now = time(); $ids = array();'
	. ' for ($i = 1; $i <= 3; $i++) { $wpdb->insert($t, array("form_id" => 0, "track" => ' . var_export($track, true) . ', "channel" => "webhook", "dest" => "https://r17-park.example.invalid/hook", "idem" => ' . var_export($track, true) . ' . "-" . $i,'
	. ' "payload" => wp_json_encode(array("url" => "https://r17-park.example.invalid/hook/" . $i, "method" => "POST", "args" => array("body" => "r17"))), "state" => "queued", "attempts" => 0, "next_at" => $now + 7200 + $i, "created" => $now, "updated" => $now)); $ids[] = (int) $wpdb->insert_id; }'
	. ' echo wp_json_encode($ids);');
$ids = json_decode($seed, true);
$seeded = $queue(true);
t('T1 (3 owner notifications are queued for later)', is_array($ids) && count($ids) === 3 && count($seeded) === 3 && array_unique(array_column($seeded, 'state')) === array('queued'), $seed);
$states = function () use ($queue) { return array_column($queue(true), 'state'); };
$asBefore = function () use ($queue, $seeded) {
	$now = $queue(true);
	return array_map(function ($r) { return array($r['id'], $r['state'], $r['next_at'], $r['attempts']); }, $now) === array_map(function ($r) { return array($r['id'], $r['state'], $r['next_at'], $r['attempts']); }, $seeded);
};
file_put_contents("$tmp/park.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->ctl("nq-park"); echo "READY\n"; sleep(120); echo "not stopped\n";');
$park = array(PHP_BINARY, "$tmp/park.php");

// a. killed, then the next test starts (keep_site).
$run($park, 9);
$mid = $states();
list($code, $out) = $run($next, 0);
t('T1 a. a run killed after nq-park leaves the notifications parked (what the next start must undo)', $mid === array('parked', 'parked', 'parked'), json_encode($mid));
t('T1 a. the next test start queues them again, each with its next try as it was', $asBefore(), json_encode($queue(true)));
t('T1 a. …and says so', stripos($out, 'nq-park') !== false && stripos($out, 'back as it was') !== false, substr(trim($out), -300));
t('T1 a. …and forgets the park', $H->ctl('option', 'efb_e2e_nq_parked') === null && $H->ctl('option', 'efb_e2e_nq_parked_by') === null, json_encode(array($H->ctl('option', 'efb_e2e_nq_parked_by'))));
// b. killed, then any helper call.
$run($park, 9);
$mid = $states();
$H->ctl('state');
t('T1 b. a run killed after nq-park: any later ctl call queues them again', $mid === array('parked', 'parked', 'parked') && $asBefore(), json_encode(array($mid, $states())));
// c. the park of a run that is still alive stays until that run ends.
$alive = null;
$run($park, 9, function () use ($H, $states, &$alive) { $H->ctl('state'); $alive = $states(); });
t('T1 c. while the run that parked is alive, another ctl call leaves its park alone', $alive === array('parked', 'parked', 'parked'), json_encode($alive));
$H->ctl('state');
t('T1 c. …and once it is gone they are queued again', $asBefore(), json_encode($states()));
// d. a node run (W.keepSite + nq-park through W.wpEval, as test-spam-min-time-browser.js does), killed.
file_put_contents("$tmp/park.js", 'const W = require(' . json_encode($wpenv) . '); const CTL = ' . json_encode(__DIR__ . '/e2e-wp/ctl.php') . '; W.keepSite([' . json_encode($opt) . ']);'
	. ' W.wpEval(\'$args=["nq-park"];include \' + JSON.stringify(CTL) + \';\'); console.log("READY"); setTimeout(() => console.log("not stopped"), 120000);');
$run(array(getenv('EFB_NODE') ?: 'node', "$tmp/park.js"), 9);
$mid = $states();
list($code, $out) = $run($next, 0);
t('T1 d. a killed node run (keepSite + nq-park): parked, then queued again by the next start', $mid === array('parked', 'parked', 'parked') && $asBefore(), json_encode(array($mid, $states())));
// e. queued again, WP-Cron's runner sends each once (the seeded ones only, through a stand-in for the network).
$sent = $wp('$n = array(); add_filter("efb_webhook_url_allowed", "__return_true"); add_filter("pre_http_request", function ($pre, $a, $url) use (&$n) { if (strpos($url, "r17-park.example.invalid") === false) return $pre; $n[$url] = ($n[$url] ?? 0) + 1; return array("headers" => array(), "body" => "ok", "response" => array("code" => 200, "message" => "OK"), "cookies" => array(), "filename" => null); }, 10, 3);'
	. ' global $wpdb; $t = $wpdb->prefix . "emsfb_notify_q"; $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM `$t` WHERE track = %s ORDER BY id", ' . var_export($track, true) . '));'
	. ' $send = new ReflectionMethod("\\\\Emsfb\\\\Notify_Queue", "send"); $send->setAccessible(true); $after = new ReflectionMethod("\\\\Emsfb\\\\Notify_Queue", "after_try"); $after->setAccessible(true);'
	. ' for ($pass = 0; $pass < 2; $pass++) foreach ($ids as $id) { if (!\\Emsfb\\Notify_Queue::claim($id)) continue; $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `$t` WHERE id = %d", $id), ARRAY_A); $err = null; $ok = $send->invokeArgs(null, array($row, &$err)); $after->invoke(null, $row, $ok, $err); }'
	. ' echo wp_json_encode($n);');
$n = json_decode($sent, true);
t('T1 e. queued again, the queue\'s runner sends each of the 3 exactly once (a second pass sends nothing)', is_array($n) && count($n) === 3 && array_values(array_unique($n)) === array(1) && $states() === array('done', 'done', 'done'), $sent . ' ' . json_encode($states()));
$wp('global $wpdb; $wpdb->delete($wpdb->prefix . "emsfb_notify_q", array("track" => ' . var_export($track, true) . '));');
// The site's other jobs: none lost, none left parked; any other change is WP-Cron's own work on them (a try more).
$byCron = function ($was, $now) {
	$w = array_column($was, null, 'id');
	$n = array_column($now, null, 'id');
	if (array_keys($w) !== array_keys($n)) return 'jobs added or lost';
	foreach ($n as $id => $r) {
		if ($r['state'] === 'parked') return "job $id is parked";
		if ($r != $w[$id] && (int) $r['attempts'] <= (int) $w[$id]['attempts']) return "job $id changed without a try";
	}
	return '';
};
$why = $byCron($baseQ, $queue(false));
t('T1 the site\'s other notifications are all there, none left parked', $why === '', $why);

/* ---------------------------------------------------------------- T3: a read writes nothing. */
// The owner's row as an older save stores it: with "\/" (JSON's default escape). This guard's own fixture, put back at the end.
$wp('global $wpdb; $r = $wpdb->get_row("SELECT id, setting FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1", ARRAY_A); $d = json_decode($r["setting"], true); if (!is_array($d)) return;'
	. ' $d["r17_owner_link"] = "https://example.test/r17/owner"; $wpdb->update($wpdb->prefix . "emsfb_setting", array("setting" => wp_json_encode($d)), array("id" => (int) $r["id"])); delete_transient("emsfb_settings_transient");');
$owner = $snap();
$raw0 = $rawRow();
t('(fixture: the owner\'s row carries "\/")', strpos($raw0, '\\/') !== false, substr($raw0, 0, 80));
$H->ctl('f12-setting', '');
$H->ctl('f12-setting', '');
$after = $snap();
t('T3 ctl f12-setting \'\' (a read) leaves the settings row byte for byte', $rawRow() === $raw0, 'escaped slashes before ' . substr_count($raw0, '\\/') . ', after ' . substr_count($rawRow(), '\\/'));
t('T3 …and emsfb_settings', ($after['options']['emsfb_settings'] ?? null) == ($owner['options']['emsfb_settings'] ?? null));
$f = $H->ctl('f12-setting', '');
t('T3 …and still prints the settings', is_array($f) && array_key_exists('spam_min_time', $f), json_encode($f));

/* ---------------------------------------------------------------- T2 A: same values, other bytes. */
file_put_contents("$tmp/kill-bytes.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->keep_site(array(' . var_export($opt, true) . '));'
	. ' $H->ctl("f12-setting", "r17_no_such_key=del"); echo "READY\n"; sleep(120); echo "not stopped\n";'); // stores the row again, values unchanged
$run(array(PHP_BINARY, "$tmp/kill-bytes.php"), 9);
$mid = $rawRow();
list($code, $out) = $run($next, 0);
t('T2 A. the killed run stored the row again with the same values in another byte form (what the next start must undo)', $mid !== $raw0 && json_decode($mid, true) == json_decode($raw0, true), substr($mid, 0, 60));
t('T2 A. the next start puts the original bytes back', $rawRow() === $raw0, 'escaped slashes now ' . substr_count($rawRow(), '\\/') . ', want ' . substr_count($raw0, '\\/'));
t('T2 A. …and says so', stripos($out, 'original bytes') !== false, substr(trim($out), -300));
if ($rawRow() !== $raw0) $H->restore_site($owner);

/* ---------------------------------------------------------------- T2 B: a change made through HTTP. */
file_put_contents("$tmp/kill-http.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->keep_site(array(' . var_export($opt, true) . ', "usermeta:' . $meta . '"));'
	. ' $nonce = $H->admin(); $H->ctl("state"); $r = $H->ajax(array("action" => "efb_spam_notice", "do" => "dismiss", "nonce" => $nonce)); echo "ajax ", $r["status"], "\n"; echo "READY\n"; sleep(120); echo "not stopped\n";');
$killHttp = array(PHP_BINARY, "$tmp/kill-http.php");
$before = $snap();
$upWatch = null;
list($code, $outK) = $run($killHttp, 9, function () use ($watchers, &$upWatch) { $upWatch = $watchers(); });
$mid = $snap();
t('(the run keeps a watcher while it is alive)', is_array($upWatch) && count($upWatch) === 1, json_encode($upWatch));
list($code, $out) = $run($next, 0);
$after = $snap();
t('T2 B. the killed run dismissed the notice through admin-ajax after its last ctl call (what the next start must undo)', strpos($outK, 'ajax 200') !== false && ($mid['usermeta'][$meta] ?? null) != ($before['usermeta'][$meta] ?? null), substr(trim($outK), -200));
t('T2 B. the next start puts that change back: it was the run\'s, not the owner\'s', ($after['usermeta'][$meta] ?? null) == ($before['usermeta'][$meta] ?? null), json_encode($after['usermeta'][$meta] ?? null));
t('T2 B. …and does not report it as changed after the run stopped', stripos($out, 'kept as it is now') === false, substr(trim($out), -300));
t('T2 B. …the watcher is removed, and its record', !$watchers() && !glob($made . '/*.json'), json_encode(array($watchers(), glob($made . '/*.json'))));
if (!$same($before, $after)) $H->restore_site($before);
// The owner dismisses the notice after the run was killed: that stays, and is reported.
$before = $snap();
$run($killHttp, 9);
$wp('delete_user_meta(1, ' . var_export($meta, true) . '); update_user_meta(1, ' . var_export($meta, true) . ', "owner-r17");');
list($code, $out) = $run($next, 0);
$um = $H->ctl('site-snap', 'usermeta:' . $meta);
$vals = array_map(function ($r) { return base64_decode($r[1]); }, (array) ($um['usermeta'][$meta] ?? array()));
t('T2 B. a change the owner makes after the run stopped stays as it is', in_array('owner-r17', $vals, true), json_encode($vals));
t('T2 B. …and is reported', stripos($out, 'kept as it is now') !== false && stripos($out, $meta) !== false, substr(trim($out), -300));
$H->restore_site($before);
efb_e2e_held_reset($H, $heldRec); // QA r19 T2: only this step's report goes; the record is as it was, never deleted
// SIGTERM: the run ends through its own release; the watcher goes with it.
$before = $snap();
$run($killHttp, 15);
$after = $snap();
t('T2 B. SIGTERM: the run puts its HTTP change back at once and removes its watcher', $same($before, $after) && !$watchers(), $diff($before, $after) . ' ' . json_encode($watchers()));
if (!$same($before, $after)) $H->restore_site($before);

/* ---------------------------------------------------------------- T4: the language and temporary mu-plugins of any run. */
// Static: every test that switches the language does it through W.wpEval / ctl (kept on the first switch) or keeps WPLANG
// itself; no test writes a temporary mu-plugin without a record (temp_mu / tempMu / captureMail).
$code = function ($f) {
	$src = (string) @file_get_contents(__DIR__ . '/' . $f);
	if (substr($f, -3) === '.js') return (string) preg_replace(array('#/\*.*?\*/#s', '#^\s*//.*$#m'), '', $src);
	$c = '';
	foreach (token_get_all($src) as $tk) $c .= is_array($tk) ? (in_array($tk[0], array(T_COMMENT, T_DOC_COMMENT), true) ? '' : $tk[1]) : $tk;
	return $c;
};
$langWrite = '/\b(?:update|add|delete)_option\(\s*\\\\?[\'"]WPLANG\\\\?[\'"]|_user_meta\([^;]*\\\\?[\'"]locale\\\\?[\'"]/';
$own = array();
$rawMu = array();
foreach (glob(__DIR__ . '/test-*.{js,php}', GLOB_BRACE) as $file) {
	$f = basename($file);
	if (strpos($f, 'test-tests-keep-site-') === 0) continue;
	// test-tests-guest-view-r21.php plays the owner: its file has to work for him and his visitors, temp_mu()'s only works for the run.
	$owners = $f === 'test-tests-guest-view-r21.php';
	$c = $code($f);
	$keeps = (bool) preg_match('/(?:keepSite|->keep_site)\(\s*(?:\[|array\()[^\])]*[\'"]WPLANG[\'"]/', $c);
	// A write that does not go through wp-env.js wpEval (its own `php -r` or `wp eval`) is not kept on the fly.
	if (preg_match($langWrite, $c) && !$keeps && (preg_match('/execFileSync\(\s*PHP\s*,\s*\[\s*[\'"]-r[\'"]/', $c) || preg_match('/\$eval\s*=\s*function|shell_exec\(/', $c))) $own[] = $f;
	if (!$owners && preg_match('/file_put_contents\(\s*\$mu\b|writeFileSync\(\s*MU_FILE/', $c)) $rawMu[] = $f;
}
t('T4 every test that switches the language through its own PHP call keeps WPLANG itself (the others are kept on the first switch)', !$own, json_encode($own));
t('T4 no test writes a temporary mu-plugin without a record (temp_mu / tempMu)', !$rawMu, json_encode($rawMu));
// Dynamic: a run that does not keep the site switches the language and ends (cleanly, or killed).
$lang0 = $snap()['options']['WPLANG'] ?? null;
file_put_contents("$tmp/lang.js", 'const W = require(' . json_encode($wpenv) . '); W.wpEval("update_option(\'WPLANG\', \'ar\'); update_user_meta(1, \'locale\', \'ar\');"); console.log("READY"); if (process.argv[2] === "wait") setTimeout(() => console.log("not stopped"), 120000);');
$um0 = $H->ctl('site-snap', 'usermeta:locale')['usermeta']['locale'] ?? null;
$langNow = function () use ($snap, $H) { return array($snap()['options']['WPLANG'] ?? null, $H->ctl('site-snap', 'usermeta:locale')['usermeta']['locale'] ?? null); };
$run(array(getenv('EFB_NODE') ?: 'node', "$tmp/lang.js"), 0);
t('T4 a run that switched the site and admin language (W.wpEval) and ends leaves both as they were', $langNow() == array($lang0, $um0), json_encode($langNow()));
$run(array(getenv('EFB_NODE') ?: 'node', "$tmp/lang.js", 'wait'), 9);
$mid = $langNow();
$run($next, 0);
t('T4 …killed with SIGKILL: the next start puts both back', $mid != array($lang0, $um0) && $langNow() == array($lang0, $um0), json_encode(array($mid, $langNow())));
file_put_contents("$tmp/lang.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->ctl("locale", "ar"); echo "READY\n"; if (($argv[1] ?? "") === "wait") { sleep(120); echo "not stopped\n"; }');
$run(array(PHP_BINARY, "$tmp/lang.php"), 0);
t('T4 a PHP run that switched the language (ctl locale) and ends leaves it as it was', $langNow() == array($lang0, $um0), json_encode($langNow()));
$run(array(PHP_BINARY, "$tmp/lang.php", 'wait'), 9);
$mid = $langNow();
$H->ctl('state');
$run($next, 0);
t('T4 …killed with SIGKILL: the next start puts it back', $mid != array($lang0, $um0) && $langNow() == array($lang0, $um0), json_encode(array($mid, $langNow())));
// A temporary mu-plugin of a killed run: any later ctl call removes it (it is still what was written).
$probe = $mu . '/efb-r17-temp-probe.php';
file_put_contents("$tmp/temp.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->temp_mu(' . var_export($probe, true) . ', "<?php\n/* r17 guard probe */\n"); echo "READY\n"; sleep(120);');
file_put_contents("$tmp/temp.js", 'const W = require(' . json_encode($wpenv) . '); W.tempMu(' . json_encode($probe) . ', "<?php\n/* r17 guard probe js */\n"); console.log("READY"); setTimeout(() => {}, 120000);');
foreach (array('PHP' => array(PHP_BINARY, "$tmp/temp.php"), 'node' => array(getenv('EFB_NODE') ?: 'node', "$tmp/temp.js")) as $kind => $cmd) {
	$run($cmd, 9);
	clearstatcache();
	$left = is_file($probe);
	$H->ctl('state');
	clearstatcache(); // the file was removed by another process: no cached stat
	t("T4 a $kind run's temporary mu-plugin: SIGKILL leaves it, the next ctl call removes it, and its record", $left && !is_file($probe) && !glob($made . '/*.json'), json_encode(array($left, is_file($probe), glob($made . '/*.json'))));
	@unlink($probe);
	$H->ctl('state');
}
foreach (array('lang.js', 'lang.php', 'temp.php', 'temp.js') as $f) @unlink("$tmp/$f");

/* ---------------------------------------------------------------- The site as it began. */
$H->restore_site($base);
$end = $snap();
t('the site ends as it began (settings row byte for byte, plan, options, language, user meta)', $same($base, $end), $diff($base, $end));
t('…the mu-plugins folder too (no watcher, no capture left), and no keep record', $muList() === $baseMu && !is_dir($made), json_encode(array_diff($muList(), $baseMu)));
$why = $byCron($baseQ, $queue(false));
t('…the notification queue too (every job there, none parked; on a site with WP-Cron off, exactly as before)', $why === '' && !$queue(true), $why);
t('…nothing is parked or kept', $H->ctl('option', 'efb_e2e_nq_parked') === null && empty($H->ctl('option', 'efb_e2e_site_keeps')));
foreach (array('next.php', 'park.php', 'park.js', 'kill-bytes.php', 'kill-http.php') as $f) @unlink("$tmp/$f");
@rmdir($tmp);
t('QA r19 T2: the keep sweep\'s earlier report (efb_e2e_site_keeps_held) is as the site had it' . (null === $heldRec['orig'] ? ' (none: the one this guard added for its run is gone again)' : ''), efb_e2e_held_end($H, $heldRec) && efb_e2e_held_get($H) == $heldRec['orig'], json_encode(efb_e2e_held_get($H)));
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
