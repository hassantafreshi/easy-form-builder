<?php
/**
 * QA r21 T1 / T3 / T4 (decision 23 on test sites): while a test run keeps the site, and after it was killed until the next
 * start, the visitors and the owner are shown the site's own language, plan, settings and payment keys, not the run's.
 *
 *  a. A scenario started by name (WPLANG '') made a Persian site English and left to right for every visitor.
 *  b. The payment page of a visitor carried the test's fake gateway key, also after a kill.
 *  c. The owner opened Settings while a payment test had his keys moved away, and saved after the kill: his keys were
 *     emptied and stayed so.
 *  d. His Save during a run leaves the run's own settings in place, for the run.
 *
 * This guard plays the owner and a visitor over HTTP and WP-CLI; the runs are other processes. Needs the e2e site
 * (tests/e2e-wp/README.md); [SKIP] otherwise. Run under the e2e lock:
 *   php tests/test-tests-guest-view-r21.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
$H->auto = false; // this guard plays the owner: only the runs it starts keep the site
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
if (!function_exists('posix_kill') || !function_exists('proc_open')) { echo "[SKIP] needs the posix extension\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
putenv('EFB_E2E_KEEP_PID');
putenv('EFB_E2E_HELPER');
$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
$lib = __DIR__ . '/f12b-http-lib.php';
$run = 'gv21' . getmypid() . 'x' . mt_rand(100, 999);
$tmp = sys_get_temp_dir() . '/efb-' . $run;
@mkdir($tmp, 0777, true);
/** WordPress as the site's owner has it (WP-CLI without a mark of a test run); $code's JSON. */
$wp = function ($code) use ($cli, $H) {
	$l = array_values(array_filter(explode("\n", (string) shell_exec($cli . ' eval ' . escapeshellarg('global $wpdb; $p = $wpdb->prefix; ' . $code) . ' --path=' . escapeshellarg($H->site) . ' --allow-root 2>/dev/null')), 'strlen'));
	return json_decode($l ? end($l) : '', true);
};
/** The stored settings row and options themselves, past WordPress' options and the plugin. */
$stored = function () use ($wp) {
	return $wp('$GLOBALS["efb_e2e_site_busy"] = true; $r = (array) json_decode((string) $wpdb->get_var("SELECT setting FROM {$p}emsfb_setting ORDER BY id DESC LIMIT 1"), true); $o = array_column((array) $wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN (\'WPLANG\', \'emsfb_pro\')", ARRAY_N), 1, 0);'
		. ' echo json_encode(array("lang" => $o["WPLANG"] ?? "", "plan" => $o["emsfb_pro"] ?? "", "key" => $r["stripePKey"] ?? null, "days" => (string) ($r["spam_retention_days"] ?? "")));');
};
/** What the plugin and WordPress say in a process of the owner's; and the language of a page a visitor opens. */
$seen = function () use ($wp, $H) {
	$V = new EfbF12bHttp();
	$V->auto = false;
	$b = $V->http('GET', '/', null, array(), false)['body'];
	return array('page' => preg_match('/<html[^>]*\blang="([^"]*)"/', $b, $m) ? $m[1] : '', 'rtl' => (int) preg_match('/<html[^>]*\bdir="rtl"/', $b)) + (array) $wp('$s = get_setting_Emsfb("decoded"); $r = (array) json_decode((string) $wpdb->get_var("SELECT setting FROM `{$p}emsfb_setting` ORDER BY id DESC LIMIT 1"), true); echo json_encode(array("lang" => (string) get_option("WPLANG"), "plan" => (string) get_option("emsfb_pro"), "key" => $s->stripePKey ?? null, "row" => $r["stripePKey"] ?? null));');
};

/* The owner's site: Persian, with a gateway key of his own. */
$before = $wp('$t = $wpdb->get_row("SELECT * FROM {$p}emsfb_setting ORDER BY id DESC LIMIT 1", ARRAY_A); echo json_encode(array("row" => base64_encode($t["setting"]), "id" => $t["id"], "lang" => get_option("WPLANG"), "plan" => get_option("emsfb_pro", null), "packs" => false !== strpos(json_encode(_get_cron_array()), "emsfb_language_packs"), "copy" => base64_encode((string) get_option("emsfb_settings", ""))));');
$back = function () use ($wp, $before, $tmp) {
	$wp('$wpdb->update("{$p}emsfb_setting", array("setting" => base64_decode("' . $before['row'] . '")), array("id" => ' . (int) $before['id'] . ')); $wpdb->query("DELETE FROM {$p}emsfb_setting WHERE id > ' . (int) $before['id'] . '"); update_option("WPLANG", ' . var_export((string) $before['lang'], true) . '); ' . (null === $before['plan'] ? 'delete_option("emsfb_pro");' : 'update_option("emsfb_pro", ' . var_export((string) $before['plan'], true) . ');') . ' update_option("emsfb_settings", base64_decode("' . $before['copy'] . '"), false); delete_transient("emsfb_settings_transient");'
		// The look for language packs that the plugin plans when the site's language changes: nothing is to come later.
		. ' if (!' . (int) $before['packs'] . ') foreach ((array) _get_cron_array() as $e) foreach (array_keys((array) $e) as $h) if (0 === strpos((string) $h, "emsfb_language_packs")) wp_unschedule_hook($h); echo 1;');
	foreach ((array) glob("$tmp/*") as $x) @unlink($x);
	@rmdir($tmp);
};
file_put_contents("$tmp/next.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->keep_site(); echo "READY\n";');
$next = function () use ($tmp) { return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/next.php") . ' 2>&1'); };
$next(); // what an earlier run left is not this guard's
register_shutdown_function($back);
// The owner's key of this guard has its older name: on a site whose keys were moved the plugin would move it to the add-on
// (tests/test-pay-keys-goback.php), not here. A file of the owner's own, not of a run: it holds for him and his visitors.
$mu = rtrim($H->site, '/') . '/wp-content/mu-plugins/efb-guest-view-' . $run . '.php';
register_shutdown_function(function () use ($mu) { @unlink($mu); });
file_put_contents($mu, '<?php add_action("init", function () { remove_action("init", array("Emsfb\\\\Payments\\\\Keys_Back", "sync"), 3); }, 2);');
$OWN = 'pk_test_OWNER' . $run;
$wp('update_option("WPLANG", "fa_IR"); $s = get_setting_Emsfb("decoded"); $s->stripePKey = "' . $OWN . '"; $s->spam_retention_days = "31"; get_efbFunction()->set_setting_Emsfb($s); echo 1;');
$nonce = $H->admin();
/** The owner's Settings page as he is shown it, and his Save of it with one value changed. */
$page = function () use ($H) { return $H->owner_settings(); };
$save = function (array $s, $days) use ($H, $nonce) { $s['spam_retention_days'] = $days; $r = $H->ajax(array('action' => 'set_settings_Emsfb', 'nonce' => $nonce, 'message' => json_encode($s))); return !empty($r['json']['data']['success']) || !empty($r['json']['success']); };
$save($page(), '31'); // the first Save of a new site settles its plan: not a change of the ones below
$plan = (string) ($stored()['plan'] ?? '');
$own = array('page' => 'fa-IR', 'rtl' => 1, 'lang' => 'fa_IR', 'plan' => $plan, 'key' => $OWN, 'row' => $OWN);
t('(the site is Persian, with the owner\'s key)', $seen(), $own);

/* The run: English, another plan, its own key ('' : the owner's is moved away); says what its own page and process see. */
$RUN = 'pk_test_RUN' . $run;
file_put_contents("$tmp/run.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->keep_site(array("WPLANG")); $H->ctl("locale", ""); $H->ctl("plan", "0"); $H->ctlb("row-set", "stripePKey", json_encode($argv[2]));'
	. ' $me = function () use ($H) { $b = $H->http("GET", "/", null, array(), false)["body"]; $s = $H->ctlb("settings-redacted"); return array(preg_match("/<html[^>]*\\blang=\"([^\"]*)\"/", $b, $m) ? $m[1] : "", json_encode($s["stripePKey"] ?? null)); };'
	. ' file_put_contents($argv[1] . ".t", json_encode($me())); rename($argv[1] . ".t", $argv[1]); $end = time() + 120; while (!is_file($argv[1] . ".go") && time() < $end) { usleep(100000); clearstatcache(); } file_put_contents($argv[1] . ".t", json_encode($me())); rename($argv[1] . ".t", $argv[1] . ".end"); if (is_file($argv[1] . ".stay")) sleep(120);');
$start = function ($i, $key) use ($tmp) {
	$p = proc_open(array('setsid', PHP_BINARY, "$tmp/run.php", "$tmp/r$i", $key), array(0 => array('file', '/dev/null', 'r'), 1 => array('file', "$tmp/out$i", 'w'), 2 => array('file', "$tmp/out$i", 'a')), $x, __DIR__);
	for ($n = 0; $n < 900 && !is_file("$tmp/r$i") && proc_get_status($p)['running']; $n++) { usleep(100000); clearstatcache(); }
	return array($p, proc_get_status($p)['pid'], json_decode((string) @file_get_contents("$tmp/r$i"), true));
};
$read = function ($f) { for ($n = 0; $n < 600 && !is_file($f); $n++) { usleep(100000); clearstatcache(); } return json_decode((string) @file_get_contents($f), true); };

/* 1. While the run is alive. */
list($p, , $r) = $start(1, $RUN);
$s = $stored();
t('(the run\'s own page and process see its language and its key)', array($r[0] ?? '', strpos((string) ($r[1] ?? ''), $run) !== false && strpos((string) $r[1], 'OWNER') === false, $s), array('en-US', true, array('lang' => '', 'plan' => '0', 'key' => $RUN, 'days' => '31')));
t('while the run has the site in English, on another plan and with its own key, the visitor and the owner have theirs', $seen(), $own);
t('…also a page load that writes the plugin\'s copies of the settings leaves the run its own', $stored(), $s);
$ok = $save($page(), '41');
t('the owner saves his Settings page during the run: the run still has its settings, and his change is stored', array($ok, $stored()), array(true, array_replace($s, array('days' => '41'))));
t('…he and the visitors still see his own', array($seen(), $page()['spam_retention_days'] ?? null), array($own, '41'));
touch("$tmp/r1.go");
$e = $read("$tmp/r1.end");
proc_close($p);
t('…the run\'s own page and process see what they saw before his Save', $e, $r);
t('after the run: his language, plan and key, with his change', array($seen(), $stored()), array($own, array('lang' => 'fa_IR', 'plan' => $plan, 'key' => $OWN, 'days' => '41')));

/* 2. Killed with the owner's key moved away; he had opened Settings during the run and saves before the next start. */
list($p, $pid) = $start(2, '');
$open = $page();
t('(the run has moved his key away)', array($stored()['key'], $page()['spam_retention_days'] ?? null), array('', '41'));
posix_kill(-$pid, 9);
proc_close($p);
t('after a kill, until the next start, the visitor and the owner have their own language, plan and key', $seen(), $own);
$ok = $save($open, '51');
t('he saves the page he opened during the run: his key is there', array($ok, $seen()), array(true, $own));
$next();
t('…and after the next start all is his, with his change', array($seen(), $stored()), array($own, array('lang' => 'fa_IR', 'plan' => $plan, 'key' => $OWN, 'days' => '51')));

/* 3. He changes the key and the language themselves while the run has its own. */
list($p, $pid) = $start(3, $RUN);
$s = $page();
$s['stripePKey'] = $OWN . 'B';
$ok = $save($s, '61');
$wp('update_option("WPLANG", "ar"); echo 1;');
$new = array('page' => 'ar', 'lang' => 'ar', 'key' => $OWN . 'B', 'row' => $OWN . 'B') + $own;
$w = $seen();
ksort($w); ksort($new);
t('he changes his key and the language during a run: he and the visitors see the new ones', array($ok, $w), array(true, $new));
posix_kill(-$pid, 9);
proc_close($p);
$w = $seen();
ksort($w);
t('…also after a kill', $w, $new);
$next();
$w = $seen();
ksort($w);
t('…and after the next start', array($w, $stored()), array($new, array('lang' => 'ar', 'plan' => $plan, 'key' => $OWN . 'B', 'days' => '61')));
efb_done();
