<?php
/**
 * QA r19 T3 (decision 23 on test sites: a test run leaves the owner's site as it found it, also when it is killed).
 *
 *  a. test-addon-plan-gate.php put the settings back (its keep release) and then its own clean-up wrote the settings
 *     row and emsfb_settings again. A test that keeps the site inside WordPress releases it last (static check).
 *  b. A killed test-entry-edit.php left the plan-gate switches efb_e2e_f04/f05_plan = open and their mu-plugins: the
 *     site's Pro parts were open on Free Plus. A switch set through ctl.php set-option is put back, and a gate
 *     mu-plugin a run copied is removed, when the run ends or is stopped (only while still as the run left them).
 *  c. A killed test-entries-query-wp.php left its form and up to 20,000 entries; clean runs left test forms (and
 *     their submit records, efb_op_*). A form a helper call makes is recorded for the run and removed with its entries,
 *     pages and submit records when the run ends or is stopped, only while it still has its name.
 *  d. ctl user changed the role and the password of an account of the same name that the owner had made, and
 *     ctl-f12b user-del removed it. Such an account is never changed or removed: the test gets a new account of its
 *     own (removed with the run).
 *
 * Needs the e2e site (tests/e2e-wp/README.md); [SKIP] otherwise. Run under the e2e lock:
 *   php tests/test-tests-keep-site-r19.php
 */
$passed = 0;
$failed = 0;
function t($name, $ok, $detail = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($detail !== '' ? ': ' . $detail : '') . "\n";
	$failed++;
}

/* a. Static: an in-process keep releases last. */
foreach (glob(__DIR__ . '/test-*.php') as $file) {
	$src = (string) file_get_contents($file);
	$at = strpos($src, 'efb_e2e_site_release( getmypid() )');
	if ($at === false) continue;
	$line = substr($src, strrpos(substr($src, 0, $at), "\n") + 1, 300);
	$nested = strpos($line, 'register_shutdown_function( static function () { register_shutdown_function(') !== false;
	$later = substr_count(substr($src, $at), 'register_shutdown_function');
	t('a. ' . basename($file) . ': its keep release runs after its own clean-up', $nested || $later === 0, $later . ' shutdown function(s) registered after the release');
}

require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
$H->auto = false; // this guard plays the owner: only the runs it starts keep the site
if ($why = $H->unavailable()) { echo "[SKIP] the site part: {$why}\n\nRESULTS: {$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0); }
if (!function_exists('posix_kill') || !is_dir('/proc/self')) { echo "[SKIP] needs Linux with the posix extension\n\nRESULTS: {$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0); }
putenv('EFB_E2E_KEEP_PID'); // this guard plays the owner: its own writes are never a test run's
putenv('EFB_E2E_HELPER'); // …nor a test helper's (mu-plugins/efb-e2e-0guard.php)

$site = rtrim((string) getenv('EFB_E2E_SITE_DIR'), '/');
$mu = $site . '/wp-content/mu-plugins';
$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
$lib = __DIR__ . '/f12b-http-lib.php';
$tmp = sys_get_temp_dir() . '/efb-keep-r19-' . getmypid();
@mkdir($tmp, 0777, true);
$wp = function ($code) use ($cli, $site) {
	return trim((string) shell_exec($cli . ' eval ' . escapeshellarg($code) . ' --path=' . escapeshellarg($site) . ' --allow-root 2>/dev/null'));
};
$sw = 'efb_e2e_f05_plan';
$gateMu = 'efb-e2e-f05.php';
$owners = array('efb_r19_owner' => 'administrator', 'efb_r19_owner2' => 'subscriber');
/** How the site is: forms, entries, submit records, the switch, the gate mu-plugin, every account (name, password hash, roles). */
$state = function () use ($wp, $sw, $mu, $gateMu) {
	$j = json_decode($wp('global $wpdb; $p = $wpdb->prefix; $u = array(); foreach ($wpdb->get_results("SELECT ID, user_login, user_pass FROM {$wpdb->users} ORDER BY ID") as $x) { $d = get_userdata($x->ID); $u[] = $x->ID . ":" . $x->user_login . ":" . substr(md5($x->user_pass), 0, 8) . ":" . implode("+", (array) $d->roles); }'
		. ' $sw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", ' . var_export($sw, true) . '));'
		. ' echo wp_json_encode(array("forms" => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}emsfb_form"), "formsMd5" => md5(wp_json_encode($wpdb->get_results("SELECT * FROM {$p}emsfb_form ORDER BY form_id"))), "entries" => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}emsfb_msg_"), "ops" => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE \'efb\\\\_op\\\\_%\'"), "switch" => $sw, "users" => $u, "made" => $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE \'efb\\\\_e2e\\\\_made\\\\_%\' ORDER BY option_name")));'), true);
	if (!is_array($j)) return array();
	clearstatcache(); // PHP keeps what is_file() saw: another process removes the file
	$j['mu'] = is_file($mu . '/' . $gateMu);
	return $j;
};
$diff = function ($a, $b) {
	$o = array();
	foreach ($a as $k => $v) if (($b[$k] ?? null) != $v) $o[] = $k . ': ' . json_encode($v) . ' -> ' . json_encode($b[$k] ?? null);
	return substr(implode('; ', $o), 0, 900);
};

/** A test run: makes a form, 300 entries and a real submission, opens a plan gate, asks for two accounts whose names the owner uses. */
$stFile = "$tmp/run-state.json";
file_put_contents("$tmp/run.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $mode = $argv[1] ?? "keep";'
	. ' if ($mode !== "nokeep") $H->keep_site(array("WPLANG"));'
	. ' $F = $H->ctl("f03-form", "R19 guard form " . getmypid(), json_encode(array(array("key" => "nm", "type" => "text", "name" => "Name"))), "sendEmail=0");'
	. ' $H->ctl("f14-seed-bulk", $F["form_id"], 300);'
	. ' $A = EfbF11Http::answer($H->submit($F["form_id"], array(array("id_" => $F["ids"]["nm"], "name" => "Name", "type" => "text", "value" => "Guard"))));'
	. ' $H->ctl("f05-mu"); $H->ctl("set-option", ' . var_export($sw, true) . ', "open");'
	. ' $U = $H->ctl("user", "efb_r19_owner", "editor"); $B = $H->ctlb("user", "efb_r19_owner2"); $D = $H->ctlb("user-del", "efb_r19_owner2");'
	. ' file_put_contents(' . var_export($stFile, true) . ', json_encode(array("form" => $F["form_id"], "submit" => !empty($A["success"]), "U" => $U, "B" => $B, "D" => $D)));'
	. ' echo "READY\n"; if ($mode !== "kill") exit(0); sleep(120); echo "not stopped\n";');
$runCmd = function ($mode) use ($tmp) { return array(PHP_BINARY, "$tmp/run.php", $mode); };
$start = function (array $cmd) {
	$p = proc_open(array_merge(array('setsid'), $cmd), array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, __DIR__);
	stream_set_blocking($pipes[1], false);
	stream_set_blocking($pipes[2], false);
	$out = '';
	$end = microtime(true) + 120;
	while (microtime(true) < $end) {
		$out .= (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
		if (strpos($out, 'READY') !== false || !proc_get_status($p)['running']) break;
		usleep(50000);
	}
	return array('p' => $p, 'pid' => (int) proc_get_status($p)['pid'], 'pipes' => $pipes, 'out' => $out);
};
$kill = function (array $r) { posix_kill(-$r['pid'], 9); usleep(200000); };
$reap = function (array $r) { $o = (string) @stream_get_contents($r['pipes'][1]) . (string) @stream_get_contents($r['pipes'][2]); @fclose($r['pipes'][1]); @fclose($r['pipes'][2]); proc_close($r['p']); return $r['out'] . $o; };
file_put_contents("$tmp/next.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->keep_site(); echo "READY\n";');
$next = function () use ($tmp) { return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/next.php") . ' 2>&1'); };
$runState = function () use ($stFile) { $j = json_decode((string) @file_get_contents($stFile), true); @unlink($stFile); return is_array($j) ? $j : array(); };

// The owner's own accounts of the names the test asks for (made by the owner: not the helper's address).
$wp('foreach (' . var_export($owners, true) . ' as $l => $r) if (!username_exists($l)) wp_insert_user(array("user_login" => $l, "user_pass" => wp_generate_password(24), "user_email" => $l . "-owner@example.org", "role" => $r));');
$base = $state();
t('(the site can be read; the owner has the accounts efb_r19_owner and efb_r19_owner2; no record of made things)', isset($base['forms']) && strpos(json_encode($base['users']), 'efb_r19_owner2') !== false && empty($base['made']), json_encode($base));
$atBase = function ($label, $why = '') use ($state, $base, $diff) {
	$s = $state();
	t("$label: forms, entries, submit records, the plan-gate switch, its mu-plugin and every account are as before", $s == $base, $diff($base, $s) . ($why !== '' ? ' | ' . substr($why, -400) : ''));
};

/* b-d with two back-to-back SIGKILLs (the critic's case), then the next start. */
$r1 = $start($runCmd('kill'));
$s1 = $runState();
$mid = $state();
$kill($r1);
$r2 = $start($runCmd('kill'));
$s2 = $runState();
$kill($r2);
$o1 = $reap($r1);
$o2 = $reap($r2);
t('(two runs killed one after the other; each made its form, entries and a real submission, opened the plan gate)', strpos($o1 . $o2, 'READY') !== false && $mid['forms'] === $base['forms'] + 1 && $mid['entries'] >= $base['entries'] + 300 && $mid['switch'] === 'open' && $mid['mu'] && !empty($s1['submit']), json_encode(array($s1, $diff($base, $mid))));
t('d. the owner\'s account of the same name is not changed: the test got one of its own', ($s1['U']['login'] ?? '') !== 'efb_r19_owner' && strpos((string) ($s1['U']['login'] ?? ''), 'efb_r19_owner_') === 0 && ($s1['B']['login'] ?? '') !== 'efb_r19_owner2' && array_values(array_filter($mid['users'], function ($u) { return strpos($u, ':efb_r19_owner:') !== false || strpos($u, ':efb_r19_owner2:') !== false; })) == array_values(array_filter($base['users'], function ($u) { return strpos($u, ':efb_r19_owner:') !== false || strpos($u, ':efb_r19_owner2:') !== false; })), json_encode(array($s1['U'] ?? null, $s1['B'] ?? null, $mid['users'])));
t('d. …and user-del does not remove the owner\'s account', ($s1['D']['kept'] ?? null) === array('efb_r19_owner2'), json_encode($s1['D'] ?? null));
$out = $next();
$atBase('b-d. two killed runs, after the next start', $out);
t('…the next start says what it took away (the form with its entries, the switch)', strpos($out, 'removed the test form "R19 guard form') !== false && strpos($out, 'put back the plan-gate switch ' . $sw) !== false, substr(trim($out), -600));

/* The same when the run ends without keeping the site: the next helper call takes it away. */
$r = $start($runCmd('nokeep'));
$reap($r);
$runState();
$H->ctl('state');
$atBase('b-c. a run that ended without keeping the site, after any later helper call');

/* A run that keeps the site takes away what it set up when it ends. */
$r = $start($runCmd('keep'));
$reap($r);
$runState();
$atBase('b-c. a run that keeps the site, right after it ended (no other call)');

/* Decision 23: what the owner changed after the kill stays. */
$r = $start($runCmd('kill'));
$s = $runState();
$kill($r);
$reap($r);
$wp('global $wpdb; $wpdb->update($wpdb->prefix . "emsfb_form", array("form_name" => "Owner kept form"), array("form_id" => ' . (int) ($s['form'] ?? 0) . ')); update_option(' . var_export($sw, true) . ', "owner", false);');
$out = $next();
$after = $state();
t('decision 23: a test form the owner renamed after the run stopped stays (and is reported)', $after['forms'] === $base['forms'] + 1 && strpos($out, 'is now called "Owner kept form"') !== false, substr(trim($out), -400));
t('decision 23: a switch the owner changed after the run stopped stays (and is reported)', $after['switch'] === 'owner' && strpos($out, $sw . ' was set by a test run') !== false, json_encode($after['switch']));
$H->ctl('f12-delete-form', (string) (int) ($s['form'] ?? 0));
$wp('global $wpdb; if (null === ' . var_export($base['switch'], true) . ') delete_option(' . var_export($sw, true) . '); else update_option(' . var_export($sw, true) . ', ' . var_export($base['switch'], true) . ', false); foreach ($wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE \'efb\\\\_op\\\\_%\'") as $o) { $v = get_option($o); if (is_array($v) && (int) ($v["result"]["ID"] ?? 0) === ' . (int) ($s['form'] ?? 0) . ') delete_option($o); }');
$atBase('after the owner\'s own clean-up');

/* The site as it began. */
$wp('require_once ABSPATH . "wp-admin/includes/user.php"; foreach (' . var_export(array_keys($owners), true) . ' as $l) { $u = get_user_by("login", $l); if ($u && $u->user_email === $l . "-owner@example.org") wp_delete_user($u->ID, 1); }');
foreach (array('run.php', 'next.php', 'run-state.json') as $f) @unlink("$tmp/$f");
@rmdir($tmp);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
