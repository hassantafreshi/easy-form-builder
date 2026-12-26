<?php
/**
 * QA r21 T5 (decision 23 on test sites): what test runs still left on the site.
 *
 *  a. The first of two inserts in a row of a helper call was not recorded (wpdb::insert() empties insert_id before its
 *     statement), so "B4 older payment" stayed as a form with an entry and a completed payment in the add-ons' list; and
 *     ctl-b4.php older-pay said the Stripe add-on was off where its payments table is there already.
 *  b. A test that loads WordPress in its own process and was killed left its form and the entries on it
 *     (test-hidden-field-submit-http.php: "F08 hidden").
 *  c. A visitor's mail logged in a full e-mail log by a request that outlived the run left a note about the run.
 *
 * Needs the e2e site (tests/e2e-wp/README.md); [SKIP] otherwise. Run under the e2e lock: php tests/test-tests-left-r21.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
$H->auto = false; // only the runs this guard starts keep the site
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
if (!function_exists('posix_kill') || !function_exists('proc_open')) { echo "[SKIP] needs the posix extension\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
putenv('EFB_E2E_KEEP_PID');
putenv('EFB_E2E_HELPER');
$cli = getenv('EFB_E2E_WPCLI') ?: 'wp';
$lib = __DIR__ . '/f12b-http-lib.php';
$tmp = sys_get_temp_dir() . '/efb-left21' . getmypid() . 'x' . mt_rand(100, 999);
@mkdir($tmp, 0777, true);
$cmd = function ($code) use ($cli, $H) { return $cli . ' eval ' . escapeshellarg('global $wpdb; $p = $wpdb->prefix; ' . $code) . ' --path=' . escapeshellarg($H->site) . ' --allow-root'; };
$wp = function ($code) use ($cmd) {
	$l = array_values(array_filter(explode("\n", (string) shell_exec($cmd($code) . ' 2>/dev/null')), 'strlen'));
	return json_decode($l ? end($l) : '', true);
};
file_put_contents("$tmp/next.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); $H->keep_site(); echo "READY\n";');
$next = function () use ($tmp) { return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/next.php") . ' 2>&1'); };
/** The forms, the number of entries and of payments in the add-ons' own list. */
$look = function () use ($wp) { return $wp('$t = $wpdb->get_var("SHOW TABLES LIKE \'{$p}emsfb_pay_\'"); echo json_encode(array("forms" => $wpdb->get_col("SELECT CONCAT(form_id, \' \', form_name) FROM {$p}emsfb_form ORDER BY form_id"), "entries" => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}emsfb_msg_"), "older" => $t ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}emsfb_pay_") : 0));'); };
/** Starts $code as a test run (with $H, a run that keeps the site): its process, its number. */
$start = function ($name, $code) use ($tmp, $lib) {
	file_put_contents("$tmp/$name.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF12bHttp(); ' . $code);
	$p = proc_open(array('setsid', PHP_BINARY, "$tmp/$name.php", "$tmp/$name"), array(0 => array('file', '/dev/null', 'r'), 1 => array('file', "$tmp/$name.out", 'w'), 2 => array('file', "$tmp/$name.out", 'a')), $x, __DIR__);
	return array($p, proc_get_status($p)['pid']);
};
$read = function ($f, $s = 120) { for ($n = 0; $n < $s * 10 && !is_file($f); $n++) { usleep(100000); clearstatcache(); } return json_decode((string) @file_get_contents($f), true); };
$say = 'function say($f, $d) { file_put_contents("$f.t", json_encode($d)); rename("$f.t", $f); } ';
register_shutdown_function(static function () use ($tmp) { foreach ((array) glob("$tmp/*") as $x) @unlink($x); @rmdir($tmp); });
$next(); // what an earlier run left is not this guard's
$mine = (int) $wp('$wpdb->insert($p . "emsfb_form", array("form_name" => "Left21 the owner\'s", "form_structer" => "[]", "form_email" => "", "form_type" => "form", "form_created_by" => 1)); echo $wpdb->insert_id;');
register_shutdown_function(static function () use ($wp, $mine) { $wp('$wpdb->delete($p . "emsfb_form", array("form_id" => ' . $mine . ')); echo 1;'); });
$was = $look();
t('(the site has a form of its own)', $mine > 0 && is_array($was) && count($was['forms']) > 0, true);

/* a. Two forms, then two entries on a form that is not the test's, inserted one right after the other by a helper file. */
file_put_contents("$tmp/call-two.php", '<?php require ' . var_export(__DIR__ . '/e2e-wp/helper-track.php', true) . '; global $wpdb; $p = $wpdb->prefix; $own = ' . $mine . '; $a = array();'
	. ' foreach (array("A", "B") as $n) { $wpdb->insert($p . "emsfb_form", array("form_name" => "Left21 $n", "form_structer" => "[]", "form_email" => "", "form_type" => "form", "form_created_by" => 1)); $a[] = $wpdb->insert_id; }'
	. ' foreach (array("A", "B") as $n) { $wpdb->insert($p . "emsfb_msg_", array("form_title_x" => "Left21", "content" => "[]", "form_id" => $own, "track" => "LEFT21$n", "ip" => "", "read_" => 0, "date" => current_time("mysql"))); $a[] = $wpdb->insert_id; } echo "\n", json_encode($a);');
$code = $say . '$H->keep_site(); $o = (string) shell_exec(' . var_export($cli . ' eval-file ' . escapeshellarg("$tmp/call-two.php") . ' --path=' . escapeshellarg($H->site) . ' --allow-root 2>/dev/null', true) . '); $l = explode("\n", trim($o)); say($argv[1], json_decode(end($l), true)); ';
list($p) = $start('two', $code);
proc_close($p);
$a = $read("$tmp/two", 5);
t('(a helper call made two forms and two entries, each right after the other)', is_array($a) && count(array_filter($a)) === 4, true);
t('after the run none of them is on the site', $look(), $was);

$on = $wp('echo json_encode(is_readable(EMSFB_PLUGIN_DIRECTORY . "vendor/stripe/class-Emsfb-stripe-payment.php"));');
if (!$on) echo "[SKIP] the older payment: the Stripe add-on is not here\n";
else {
	$b4 = var_export($cli . ' eval-file ' . escapeshellarg(__DIR__ . '/e2e-wp/ctl-b4.php') . ' older-pay --path=' . escapeshellarg($H->site) . ' --allow-root 2>/dev/null', true);
	list($p) = $start('b4', $say . '$H->keep_site(); $H->ctl("addon-flag", "AdnSPF", "1"); $r = array(); for ($i = 0; $i < 2; $i++) { $l = explode("\n", trim((string) shell_exec(' . $b4 . '))); $r[] = json_decode(end($l), true); } say($argv[1], $r);'); // the second one finds the table there
	proc_close($p);
	$r = (array) $read("$tmp/b4", 5);
	t('ctl-b4.php older-pay makes an older payment, also when the payments table is there already', array(!empty($r[0]['id']), !empty($r[1]['id'])), array(true, true));
	t('after the run its forms, entries and payments are gone', $look(), $was);
}

/* b. A test that loads WordPress itself, killed while its form and an entry are on the site. */
list($p, $pid) = $start('hid', 'require ' . var_export(__DIR__ . '/test-hidden-field-submit-http.php', true) . ';');
$mid = array();
for ($i = 0; $i < 60 && proc_get_status($p)['running']; $i++) { $mid = (array) $look(); if (($mid['entries'] ?? 0) > $was['entries']) break; usleep(200000); }
posix_kill(-$pid, 9);
proc_close($p);
t('(the test was killed while its form and an entry were on the site)', array(count($mid['forms'] ?? array()) > count($was['forms']), ($mid['entries'] ?? 0) > $was['entries']), array(true, true));
$next();
t('after the next start its form and entries are gone', $look(), $was);

/* c. A full e-mail log; a process of the site's own that began during the run logs a mail when the run is over. */
$log = $wp('$l = get_option("efb_email_log", null); echo json_encode(base64_encode(serialize($l)));');
$wp('$l = array(); for ($i = 0; $i < 200; $i++) $l[] = array("to" => "left21@example.org", "subject" => "Left21 $i", "date" => "2026-01-01 00:00:00"); update_option("efb_email_log", $l, false); echo 1;');
register_shutdown_function(static function () use ($wp, $log) { $wp('$l = unserialize(base64_decode("' . $log . '")); if (null === $l) delete_option("efb_email_log"); else update_option("efb_email_log", $l, false); echo 1;'); });
list($p, $pid) = $start('run', $say . '$H->keep_site(); say($argv[1], 1); while (!is_file($argv[1] . ".go")) { usleep(100000); clearstatcache(); }');
$read("$tmp/run");
$late = proc_open('exec ' . $cmd('file_put_contents("' . $tmp . '/late", "1"); while (!is_file("' . $tmp . '/late.go")) { usleep(100000); clearstatcache(); } require_once EMSFB_PLUGIN_DIRECTORY . "includes/class-email-handler.php"; EmsfbEmailHandler::log_email_failure("visitor@example.org", "Left21 late"); echo 1;'), array(0 => array('file', '/dev/null', 'r'), 1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $x);
$read("$tmp/late");
touch("$tmp/run.go");
proc_close($p); // it waits at most 10 s for what is under way
touch("$tmp/late.go");
proc_close($late);
$r = $wp('$l = (array) get_option("efb_email_log"); $e = end($l); echo json_encode(array(count($l), $e["to"] ?? "", $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE \'efb\\\\_e2e\\\\_made\\\\_%\'")));');
t('a visitor\'s mail logged after the run has ended is in the log, and no note about the run is left', $r, array(200, 'visitor@example.org', array()));
efb_done();
