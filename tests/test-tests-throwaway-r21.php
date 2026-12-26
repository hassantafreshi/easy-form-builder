<?php
/**
 * QA r21 T4 (decision 23 on test sites): what the e2e runner (tests/e2e-wp/run.js) may do to a site.
 *
 *  a. "node tests/e2e-wp/run.js" without scenario names, scenario 1 and "ctl.php wipe" deleted every form, entry and
 *     setting of the site they were pointed at, without a question. They run only on a site marked as a throw-away test
 *     site (wp-content/efb-e2e-throwaway; GITHUB_ACTIONS=true on GitHub's own machines); on any other they change
 *     nothing, end with an error and say exactly how to mark the site.
 *  b. A scenario started by its name left its forms, pages, entries, accounts and switches on the site, and the site in
 *     English. It is a guest now: afterwards, and after a kill and the next start, the site is what it was.
 *
 * Needs the e2e site (tests/e2e-wp/README.md) and Node; [SKIP] otherwise. Run under the e2e lock:
 *   php tests/test-tests-throwaway-r21.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
$H->auto = false; // this guard looks at the site as its owner sees it: only the runs it starts keep it
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
if (!function_exists('posix_kill') || !function_exists('proc_open') || !trim((string) shell_exec('command -v node 2>/dev/null'))) { echo "[SKIP] needs the posix extension and Node\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }

$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
$dir = __DIR__ . '/e2e-wp';
$tmp = sys_get_temp_dir() . '/efb-throwaway-' . getmypid();
@mkdir($tmp, 0777, true);
$mark = rtrim($H->site, '/') . '/wp-content/efb-e2e-throwaway';
$had = is_file($mark);
register_shutdown_function(function () use ($tmp, $mark, &$had) {
	if ($had) touch($mark);
	foreach ((array) glob("$tmp/out/*") as $f) @unlink($f);
	@rmdir("$tmp/out");
	foreach ((array) glob("$tmp/*") as $f) @unlink($f);
	@rmdir($tmp);
});
if ($had) unlink($mark); // a site marked by its owner: without the mark while this looks

/* What a run of this guard starts knows nothing of a run around it, nor of GitHub's own machines. */
$env = array_merge(getenv(), array('EFB_E2E_LOCK_HELD' => '1', 'EFB_E2E_OUT' => "$tmp/out", 'EFB_E2E_SITE_DIR' => $H->site));
unset($env['EFB_E2E_KEEP_PID'], $env['EFB_E2E_HELPER'], $env['GITHUB_ACTIONS']);
$sh = function ($cmd, $timeout = 200) use ($env, $tmp) {
	$p = proc_open('exec timeout ' . (int) $timeout . ' ' . $cmd, array(0 => array('file', '/dev/null', 'r'), 1 => array('file', "$tmp/o", 'w'), 2 => array('file', "$tmp/o", 'a')), $x, dirname(__DIR__), $env);
	return array(proc_close($p), (string) file_get_contents("$tmp/o"));
};
$wpcli = $cli . ' --path=' . escapeshellarg($H->site) . ' --allow-root';
/* The owner's things, one hash each: every form, entry, answer, page and account, the settings row, the options of the site and of the plugin. */
file_put_contents("$tmp/look.php", <<<'P'
<?php
global $wpdb; $p = $wpdb->prefix; $o = array();
foreach (array('emsfb_form' => 'form_id', 'emsfb_msg_' => 'msg_id', 'emsfb_rsp_' => 'rsp_id', 'emsfb_setting' => 'id', 'posts' => 'ID', 'users' => 'ID') as $t => $k) {
	$name = 'users' === $t ? $wpdb->users : $p . $t;
	if (!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($name)))) continue;
	foreach ((array) $wpdb->get_results("SELECT * FROM {$name}", ARRAY_A) as $r) $o[$t . ' ' . reset($r)] = md5(json_encode($r));
}
$skip = '/^(efb_e2e_|_transient|_site_transient|cron$|emsfb_(cron_last_run$|server_host_cache|email_stats_enabled|review_)|efb_(op|fg|rl|lim|vr)_|.*(lock|_lk_)|rewrite_rules|can_compress_scripts|recently_edited|user_count)/';
foreach ((array) $wpdb->get_results("SELECT option_name n, option_value v FROM {$wpdb->options}", ARRAY_A) as $r) if (!preg_match($skip, $r['n'])) $o['option ' . $r['n']] = md5($r['v']);
$o['language'] = get_locale();
echo json_encode($o);
P
);
$look = function () use ($wpcli, $tmp) {
	$l = array_values(array_filter(explode("\n", (string) shell_exec($wpcli . ' eval-file ' . escapeshellarg("$tmp/look.php") . ' 2>/dev/null'))));
	return (array) json_decode($l ? end($l) : '[]', true);
};
$diff = function ($a, $b) {
	$o = array();
	foreach ($a + $b as $k => $v) if (!isset($a[$k])) $o[] = '+ ' . $k; elseif (!isset($b[$k])) $o[] = '- ' . $k; elseif ($a[$k] !== $b[$k]) $o[] = '* ' . $k;
	return $o;
};
$said = function ($r) use ($mark) { return array($r[0] !== 0, strpos($r[1], 'REFUSED') !== false, strpos($r[1], 'touch ' . escapeshellarg($mark)) !== false || strpos(stripslashes($r[1]), 'touch ' . escapeshellarg($mark)) !== false); };

$start = $look();
t('(the site has the owner\'s settings row, options and pages)', count($start) > 20, true);

/* a. Everything that wipes the site refuses, says how to mark it, and changes nothing. A site is not put at risk to prove it:
 *    this part runs only when the refusal itself is there (a checkout from before it would really wipe the site). */
$guarded = is_file("$dir/throwaway.php") && strpos((string) file_get_contents("$dir/ctl.php"), 'efb_e2e_throwaway_refusal') !== false;
t('the helpers that wipe a site ask for the mark first', $guarded, true);
if ($guarded) {
	$r = $sh($wpcli . ' eval-file ' . escapeshellarg("$dir/ctl.php") . ' wipe');
	t('"ctl.php wipe" on a site without the mark refuses, says how to mark it and ends with an error', $said($r), array(true, true, true));
	$r = $sh('node ' . escapeshellarg("$dir/run.js"));
	t('run.js without scenario names refuses, says how to mark the site and ends with an error', $said($r), array(true, true, true));
	$r = $sh('node ' . escapeshellarg("$dir/run.js") . ' 1 2');
	t('run.js with scenario 1 (the fresh install) refuses the same way', $said($r), array(true, true, true));
	$r = $sh('node -e ' . escapeshellarg('require(' . json_encode("$dir/lib.js") . ').freshInstall()'));
	t('freshInstall() of lib.js refuses the same way', $said($r), array(true, true, true));
	t('none of them changed a form, an entry, a setting, a page or an account', $diff($start, $look()), array());
}

/* b. One scenario by its name: a form, a page, entries, plan and language switches. */
$r = $sh('node ' . escapeshellarg("$dir/run.js") . ' f11f');
if (strpos($r[1], 'no Chromium') !== false || strpos($r[1], "Executable doesn't exist") !== false || strpos($r[1], "Cannot find module 'playwright'") !== false) {
	echo "[SKIP] a scenario by its name: no browser here\n";
	efb_done();
}
t('(a scenario by its name runs to its end)', (bool) preg_match('/^RESULTS: \d+ passed/m', $r[1]), true);
t('after it the owner\'s forms, entries, pages, accounts, settings and language are what they were', $diff($start, $look()), array());

/* Killed while its form and its page are on the site; then the next start. */
$p = proc_open(array('setsid', 'node', "$dir/run.js", 'f11f'), array(0 => array('file', '/dev/null', 'r'), 1 => array('file', "$tmp/k", 'w'), 2 => array('file', "$tmp/k", 'a')), $x, dirname(__DIR__), $env);
$pid = proc_get_status($p)['pid'];
$end = microtime(true) + 90;
while (strpos((string) @file_get_contents("$tmp/k"), '[PASS] f11f: ') === false && microtime(true) < $end && proc_get_status($p)['running']) { usleep(200000); clearstatcache(); }
posix_kill(-$pid, 9);
proc_close($p);
$mid = $diff($start, $look());
t('(the run was killed while its form was on the site)', (bool) preg_grep('/^\+ emsfb_form /', $mid), true);
file_put_contents("$tmp/next.php", '<?php putenv("EFB_E2E_KEEP_PID"); require ' . var_export(__DIR__ . '/f11-http-lib.php', true) . '; $H = new EfbF11Http(); $H->keep_site(); echo "READY\n";');
$sh(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/next.php"));
t('after the kill and the next start the site is what it was', $diff($start, $look()), array());

/* c. A script that shows another theme (scenarios p2va-qa, p2f-f10): the owner's theme and his widgets in it. */
$other = array_values(array_filter(array('twentytwentyfive', 'twentytwentyfour', 'twentytwentythree'), function ($s) use ($H, $wpcli) { return is_dir(rtrim($H->site, '/') . "/wp-content/themes/{$s}") && strpos((string) shell_exec($wpcli . ' option get stylesheet 2>/dev/null'), $s) === false; }));
if (!$other) { echo "[SKIP] c: the site has one theme\n"; efb_done(); }
$go = function ($end) use ($dir, $other, $H) {
	return 'node -e ' . escapeshellarg('const L = require(' . json_encode("$dir/lib.js") . '); (async () => { const see = async () => { for (let i = 0; i < 3; i++) await (await fetch(L.CFG.base + "/?theme=" + i)).text(); };'
		. ' L.ctl("state"); const was = L.wp("option", "get", "stylesheet").trim().split("\n").pop(); L.wp("theme", "activate", ' . json_encode($other[0]) . '); await see(); console.log("ON"); ' . $end . ' L.wp("theme", "activate", was); await see(); })();');
};
$r = $sh($go(''));
t('after a script that switched the theme and back the theme, its settings and the widgets are what they were', array(strpos($r[1], 'ON') !== false, $diff($start, $look())), array(true, array()));
$r = $sh($go('process.kill(process.pid, 9);'));
$mid = $diff($start, $look());
$sh(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/next.php"));
t('killed in the other theme: the next start puts the owner\'s back', array((bool) preg_grep('/option stylesheet/', $mid), $diff($start, $look())), array(true, array()));

efb_done();
