<?php
/**
 * QA r15 T3 (decision 23 on test sites): every site test that changes the site owner's settings puts them back
 * exactly, also when it is stopped part way.
 *
 *  1. Each test below keeps the site (EfbF11Http::keep_site() or W.keepSite() in JavaScript) before it changes
 *     anything: before round 15, test-spam-runtime-http, -spam-notice, -spam-coexistence, -spam-disallowed-keys,
 *     -captcha-verify, -email-confirm-default-http, -php-warnings-r13, -spam-release-places.js,
 *     -captcha-addon-settings-http (Pro became Free Plus, hCaptcha off) and -addon-smssended-tables (the SMS add-on
 *     switched on) left the owner's spam settings, plan type, add-on switches or test options changed.
 *  2. On the e2e site, a small run that keeps the site and then changes the plan, a spam setting and an option:
 *     stopped with Ctrl-C (SIGINT) or SIGTERM (the suite's timeout) it puts them back as it ends, in PHP and in
 *     JavaScript; killed with SIGKILL it cannot, its snapshot stays kept on the site, and the next run that keeps the
 *     site puts it back first.
 * In every case the settings row and the options are compared byte for byte with what they were before.
 *
 * Part 1 needs no WordPress; part 2 needs the e2e site (tests/e2e-wp/README.md) and is [SKIP]ped otherwise.
 * Run under the e2e lock: php tests/test-tests-keep-site-r15.php
 */
$passed = 0;
$failed = 0;
function t($name, $ok, $detail = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($detail !== '' ? ': ' . $detail : '') . "\n";
	$failed++;
}

/* 1. The tests keep the site before their first change. */
$changes = '/ctlb?\(\s*\'(?:plan|f12-setting|set-option|setting|addon-flag|cpv|cpv-legacy|f02-wpsms|pay-mock|pay-keys|mails)\'|siteState\(|update_option\("emsfb_addon_AdnSS"/';
foreach (array(
	'test-spam-runtime-http.php', 'test-spam-notice.php', 'test-spam-coexistence.php', 'test-spam-disallowed-keys.php',
	'test-captcha-verify.php', 'test-email-confirm-default-http.php', 'test-php-warnings-r13.php', 'test-spam-release-places.js',
	'test-captcha-addon-settings-http.php', 'test-addon-smssended-tables.php',
	'test-spam-akismet.php', 'test-spam-entry-status.php', 'test-entry-resend.php', 'test-spam-min-time-browser.js', 'test-spam-instant-send-r14.js',
) as $f) {
	$src = (string) @file_get_contents(__DIR__ . '/' . $f);
	// The code without its comments (a comment may name siteState() or a ctl command).
	if (substr($f, -3) === '.js') $src = (string) preg_replace(array('#/\*.*?\*/#s', '#^\s*//.*$#m', '#\s//[^\n\'"`]*$#m'), '', $src);
	else { $c = ''; foreach (token_get_all($src) as $tk) $c .= is_array($tk) ? (in_array($tk[0], array(T_COMMENT, T_DOC_COMMENT), true) ? '' : $tk[1]) : $tk; $src = $c; }
	$keep = preg_match('/->keep_site\(|W\.keepSite\(/', $src, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : -1;
	$first = preg_match($changes, $src, $m2, PREG_OFFSET_CAPTURE) ? $m2[0][1] : -1;
	t("$f keeps the site before its first change", $keep >= 0 && ($first < 0 || $keep < $first), $keep < 0 ? 'no keep_site()/keepSite()' : 'first change at byte ' . $first . ', keep at ' . $keep);
}

/* 2. Stopped runs. */
require __DIR__ . '/f11-http-lib.php';
$H = new EfbF11Http();
$H->auto = false; // this guard plays the owner: only the runs it starts keep the site
if ($why = $H->unavailable()) { echo "[SKIP] the stopped-run part: {$why}\n\nRESULTS: {$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0); }

$opt = 'emsfb_r15_keep_probe'; // an option of the owner (QA r21 T1: every efb_e2e_ option is a helper's switch)
$tmp = sys_get_temp_dir() . '/efb-keep-r15-' . getmypid();
@mkdir($tmp, 0777, true);
$lib = __DIR__ . '/f11-http-lib.php';
$wpenv = __DIR__ . '/wp-env.js';
// The run: keeps the site (and the probe option), then changes the plan ("3" → 1 or the other way), removes
// spam_min_time, sets the probe option, says READY and waits to be stopped.
file_put_contents("$tmp/run.php", '<?php require ' . var_export($lib, true) . '; $H = new EfbF11Http(); $H->keep_site(array(' . var_export($opt, true) . '));'
	. ' if (in_array("ready-only", $argv, true)) { echo "READY\n"; exit(0); }'
	. ' $H->ctl("plan", $H->ctl("option", "emsfb_pro") == 1 ? "3" : "1"); $H->ctl("f12-setting", "spam_min_time=del&spam_honeypot=del"); $H->ctl("set-option", ' . var_export($opt, true) . ', "changed");'
	. ' echo "READY\n"; sleep(120); echo "not stopped\n";');
file_put_contents("$tmp/run.js", 'const W = require(' . json_encode($wpenv) . '); const path = require("path");'
	. ' const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(' . json_encode(__DIR__ . '/e2e-wp/ctl.php') . ')};`).trim().split("\n"); return JSON.parse(o[o.length - 1]); };'
	. ' W.keepSite([' . json_encode($opt) . ']); W.siteState({ plan: 1 }); ctl("f12-setting", "spam_min_time=del&spam_honeypot=del"); ctl("set-option", ' . json_encode($opt) . ', "changed");'
	. ' console.log("READY"); setTimeout(() => console.log("not stopped"), 120000);');

$snap = function () use ($H, $opt) { $s = $H->ctl('site-snap', $opt); return is_array($s) ? $s : array(); };
$same = function ($a, $b) { return isset($a['row'], $b['row']) && $a['row'] == $b['row'] && $a['options'] == $b['options']; };
$diff = function ($a, $b) {
	$out = array();
	if (($a['row'] ?? null) != ($b['row'] ?? null)) $out[] = 'the settings row';
	foreach ((array) ($a['options'] ?? array()) as $n => $v) if (($b['options'][$n] ?? null) != $v) $out[] = $n;
	return implode(', ', $out);
};
/** Starts a run, waits for READY, sends $sig (0: let it end) and waits for it to end; returns [exit code, output]. */
$run = function ($cmd, $sig) {
	$p = proc_open($cmd, array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, __DIR__);
	stream_set_blocking($pipes[1], false);
	$out = '';
	$end = microtime(true) + 90;
	while (microtime(true) < $end && strpos($out, 'READY') === false) { $out .= (string) stream_get_contents($pipes[1]); if (!proc_get_status($p)['running']) break; usleep(100000); }
	if ($sig) proc_terminate($p, $sig);
	$end = microtime(true) + 60;
	while (microtime(true) < $end && proc_get_status($p)['running']) { $out .= (string) stream_get_contents($pipes[1]); usleep(100000); }
	$st = proc_get_status($p);
	if ($st['running']) proc_terminate($p, 9);
	stream_set_blocking($pipes[1], true);
	$out .= (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
	fclose($pipes[1]); fclose($pipes[2]);
	$code = proc_close($p);
	return array($st['running'] ? -1 : (int) $st['exitcode'], $out);
};
$php = array(PHP_BINARY, "$tmp/run.php");
$node = array(getenv('EFB_NODE') ?: 'node', "$tmp/run.js");
// QA r18 T1: a run killed just before this guard that nobody has put back yet (a kill -9, twice in a row) is put back
// first, as any run that keeps the site starts; otherwise its changes would be read here as the owner's settings.
$run(array_merge($php, array('ready-only')), 0);
$base = $snap();
t('(the site\'s settings can be read)', isset($base['row']) && isset($base['options']));

foreach (array(array('PHP', $php), array('JavaScript', $node)) as $k) {
	list($lang, $cmd) = $k;
	foreach (array(2 => 'Ctrl-C (SIGINT)', 15 => 'SIGTERM (the suite\'s timeout)') as $sig => $label) {
		$before = $snap();
		list($code, $out) = $run($cmd, $sig);
		$after = $snap();
		t("$lang: a run stopped with $label puts the owner's settings back exactly", strpos($out, 'READY') !== false && strpos($out, 'not stopped') === false && $same($before, $after), "exit $code; changed: " . $diff($before, $after) . '; ' . substr(trim($out), -300));
		if (!$same($before, $after)) $H->restore_site($before);
	}
	$before = $snap();
	list($code, $out) = $run($cmd, 9);
	$mid = $snap();
	$kept = $H->ctl('option', 'efb_e2e_site_keeps');
	t("$lang: a run killed with SIGKILL could not put them back, and its snapshot stays kept on the site", strpos($out, 'READY') !== false && !$same($before, $mid) && is_array($kept) && count($kept) >= 1, 'kept: ' . (is_array($kept) ? count($kept) : 'none') . '; changed: ' . $diff($before, $mid));
	list($code, $out) = $run(array_merge($php, array('ready-only')), 0);
	$after = $snap();
	$left = $H->ctl('option', 'efb_e2e_site_keeps');
	t("$lang: ...the next run that keeps the site puts them back first (byte for byte), and nothing stays kept", $code === 0 && $same($before, $after) && empty($left), "exit $code; changed: " . $diff($before, $after) . '; kept left: ' . (is_array($left) ? count($left) : 0));
	if (!$same($before, $after)) $H->restore_site($before);
}
$end = $snap();
t('the site ends as it began (settings row, plan, options)', $same($base, $end), $diff($base, $end));
if (!$same($base, $end)) $H->restore_site($base);
@unlink("$tmp/run.php");
@unlink("$tmp/run.js");
@rmdir($tmp);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
