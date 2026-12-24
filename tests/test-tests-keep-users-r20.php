<?php
/**
 * QA r20 T4 (decision 23 on test sites): a run that keeps a user meta key (every run keeps "locale", the language of the
 * users) puts back only what it changed itself, user by user.
 *
 * Before: the key was deleted for every user and written again from the snapshot. An account the owner or a visitor made
 * during the run lost its language, and an account whose language the owner changed meanwhile took the run's language of
 * all the others along (the administrator's screens stayed in the test's language).
 *
 * A run switches the administrator's language; the owner makes an account and changes another one's language, a visitor
 * registers; the run switches again and ends, or is killed (once, and twice in a row). Needs the e2e site
 * (tests/e2e-wp/README.md); [SKIP] otherwise. Run under the e2e lock:
 *   php tests/test-tests-keep-users-r20.php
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
putenv('EFB_E2E_KEEP_PID');
$site = rtrim((string) getenv('EFB_E2E_SITE_DIR'), '/');
$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
$tmp = sys_get_temp_dir() . '/efb-users-r20-' . getmypid();
@mkdir($tmp, 0777, true);
$cmd = function ($code) use ($cli, $site) { return $cli . ' eval ' . escapeshellarg('global $wpdb; ' . $code) . ' --path=' . escapeshellarg($site) . ' --allow-root 2>/dev/null'; };
$wp = function ($code) use ($cmd) { return trim((string) shell_exec($cmd($code))); };
$langs = function () use ($wp) { return (array) json_decode($wp('$o = array(); foreach ($wpdb->get_results("SELECT umeta_id, user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = \'locale\' ORDER BY user_id, umeta_id") as $r) $o["u" . $r->user_id][] = $r->umeta_id . "=" . $r->meta_value; echo wp_json_encode($o);'), true); };
$made = array();
$make = function ($login, $lang) use ($wp, &$made) { $id = (int) $wp('echo (int) wp_insert_user(array("user_login" => ' . var_export($login, true) . ', "user_pass" => wp_generate_password(24), "user_email" => ' . var_export($login . '@example.org', true) . ', "locale" => ' . var_export($lang, true) . '));'); if ($id) $made[] = $id; return $id; };
$clean = function () use (&$made, $wp) { if ($made) $wp('require_once ABSPATH . "wp-admin/includes/user.php"; foreach (' . var_export($made, true) . ' as $i) wp_delete_user($i);'); $made = array(); }; // the accounts this guard itself made, by their ids
register_shutdown_function($clean);

$swap = function ($l) use ($cmd) { return 'shell_exec(' . var_export($cmd('update_user_meta(1, "locale", ' . var_export($l, true) . ');'), true) . ');'; };
file_put_contents("$tmp/run.php", '<?php require ' . var_export(__DIR__ . '/f12b-http-lib.php', true) . '; $H = new EfbF12bHttp(); $H->keep_site(array("WPLANG", "usermeta:locale")); ' . $swap('ar')
	. ' echo "READY\n"; $end = time() + 90; while (!is_file($argv[2]) && time() < $end) { usleep(50000); clearstatcache(); } ' . $swap('fa_IR') . ' $H->ctl("plan", "3"); echo "AGAIN\n"; if ($argv[1] !== "kill") exit(0); sleep(120);');
file_put_contents("$tmp/next.php", '<?php require ' . var_export(__DIR__ . '/f12b-http-lib.php', true) . '; $H = new EfbF12bHttp(); $H->keep_site(); echo "READY\n";');
$n = 0;
$round = function ($mode, $lang) use ($tmp, $langs, $make, $wp, &$made, &$n, &$u1) {
	$go = "$tmp/go" . (++$n);
	$log = "$tmp/log$n";
	$p = proc_open(array('setsid', PHP_BINARY, "$tmp/run.php", $mode, $go), array(0 => array('file', '/dev/null', 'r'), 1 => array('file', $log, 'w'), 2 => array('file', $log, 'a')), $pp, __DIR__);
	$pid = (int) proc_get_status($p)['pid'];
	$until = function ($w) use ($log, $p) { $end = microtime(true) + 90; while (microtime(true) < $end && strpos((string) @file_get_contents($log), $w) === false && proc_get_status($p)['running']) usleep(50000); };
	$until('READY');
	$mid = $langs();
	// The owner: a new account, and another language for one that was there. A visitor registers (written past the hooks,
	// as a request the helpers do not see).
	$a = $make('r20-owner-new-' . $n . '-' . getmypid(), 'fr_FR');
	$wp('update_user_meta(' . (int) $u1 . ', "locale", ' . var_export($lang, true) . ');');
	$v = (int) $wp('$wpdb->insert($wpdb->users, array("user_login" => "r20-visitor-' . $n . '-' . getmypid() . '", "user_pass" => "x", "user_email" => "r20v' . $n . '@example.org", "user_registered" => gmdate("Y-m-d H:i:s"), "display_name" => "v")); $i = $wpdb->insert_id; $wpdb->insert($wpdb->usermeta, array("user_id" => $i, "meta_key" => "locale", "meta_value" => "es_ES")); echo $i;');
	if ($v) $made[] = $v;
	$own = array_intersect_key($langs(), array_flip(array("u$a", "u$u1", "u$v")));
	touch($go);
	$until('AGAIN');
	if ($mode === 'kill') { posix_kill(-$pid, 9); usleep(200000); }
	proc_close($p);
	return array($mid, $own, (string) @file_get_contents($log));
};
$next = function () use ($tmp) { return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/next.php") . ' 2>&1'); };

$u1 = $make('r20-owner-old-' . getmypid(), 'de_DE');
$base = $langs();
list($mid, $own, $log) = $round('clean', 'it_IT');
ok('(the run switched the administrator\'s language; the owner\'s and the visitor\'s accounts have theirs)', substr($mid['u1'][0] ?? '', -3) === '=ar' && count($own) === 3 && strpos(implode(',', array_merge(...array_values($own))), 'fr_FR') !== false, json_encode(array($mid['u1'] ?? null, $own)));
$want = array_merge($base, $own); ksort($want); $now = $langs(); ksort($now);
ok('a run that ends: the accounts made or changed meanwhile keep their language, the administrator has the one before the run', $now === $want, json_encode(array('want' => array_diff_assoc(array_map('json_encode', $want), array_map('json_encode', $now)), 'now' => array_diff_assoc(array_map('json_encode', $now), array_map('json_encode', $want)))));
$base = $now;
list(, $own) = $round('kill', 'pt_PT');
$out = $next();
$want = array_merge($base, $own); ksort($want); $now = $langs(); ksort($now);
ok('a killed run, after the next start: the same', $now === $want, json_encode(array('want' => array_diff_assoc(array_map('json_encode', $want), array_map('json_encode', $now)), 'now' => array_diff_assoc(array_map('json_encode', $now), array_map('json_encode', $want)), 'out' => substr($out, -300))));
$base = $now;
list(, $own) = $round('kill', 'nl_NL');
$base = array_merge($base, $own);
list(, $own) = $round('kill', 'sv_SE');
$out = $next();
$want = array_merge($base, $own); ksort($want); $now = $langs(); ksort($now);
ok('two runs killed one after the other, after the next start: the same', $now === $want, json_encode(array('want' => array_diff_assoc(array_map('json_encode', $want), array_map('json_encode', $now)), 'now' => array_diff_assoc(array_map('json_encode', $now), array_map('json_encode', $want)), 'out' => substr($out, -300))));
$clean();
foreach ((array) glob("$tmp/*") as $f) @unlink($f);
@rmdir($tmp);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
