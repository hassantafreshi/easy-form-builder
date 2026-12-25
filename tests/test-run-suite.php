<?php
/**
 * B10 QA-01: tests/run-suite.php, the one runner of the unit suite.
 *  - It sorts the files into pure and site-backed ones (a file, or a helper it requires, that names the test site).
 *  - Pure files run in parallel with EFB_WP_ROOT=none, so none of them can fall back to the shared site.
 *  - Site files run only while the runner holds the e2e lock; when another run holds it they are skipped with a
 *    [SKIP] line (no site test starts, the exit is 0), so a unit run never overlaps an e2e run (the coordinator saw
 *    21 false failures when they did).
 *  - EFB_WP_ROOT=none or --no-site skips the site files without touching the lock.
 * The checks use fixture tests in a temporary folder and a private lock file; the shared lock is never taken.
 *
 * Run: php tests/test-run-suite.php   (no WordPress)
 */
$root = dirname(__DIR__);
$pass = 0; $fail = 0;
function t($label, $ok, $info = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $label\n"; return; } $fail++; echo "[FAIL] $label" . ($info !== '' ? ": $info" : '') . "\n"; }

$runner = "$root/tests/run-suite.php";
t('tests/run-suite.php exists and lints', is_file($runner) && strpos((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($runner) . ' 2>&1'), 'No syntax errors') !== false);
if (!is_file($runner)) { echo "\nRESULTS: $pass passed, $fail failed\n"; exit(1); }

$tmp = sys_get_temp_dir() . '/efb-run-suite-test-' . getmypid();
@mkdir($tmp, 0777, true);
$lock = "$tmp/e2e.lock";
// (Variable names built from parts: this file must not name the test site itself, or the runner would class it as site-backed.)
$LOCK_VAR = 'EFB_' . 'E2E_LOCK';
$HELD_VAR = $LOCK_VAR . '_HELD';
/** Runs the runner with an environment; returns [exit code, output]. */
$run = function (array $args, array $env = array()) use ($runner, $root, $lock, $LOCK_VAR) {
	$env = array_merge(getenv(), array($LOCK_VAR => $lock), $env);
	foreach ($env as $k => $v) if ($v === null) unset($env[$k]);
	$p = proc_open(array_merge(array(PHP_BINARY, $runner), $args), array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, $root, $env);
	$out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
	fclose($pipes[1]); fclose($pipes[2]);
	return array(proc_close($p), $out);
};

/* The classification of real files. */
list($code, $list) = $run(array('--list'));
t('--list prints each file\'s kind and the totals', $code === 0 && (bool) preg_match('/^(\d+) pure, (\d+) site$/m', $list, $tot) && (int) $tot[1] > 300 && (int) $tot[2] > 100, isset($tot[0]) ? $tot[0] : substr($list, -200));
foreach (array('tests/test-human-shield-live.js' => 'site', 'tests/test-upload-multi-submit-http.php' => 'site', 'tests/test-pay-money.php' => 'pure', 'tests/test-repeater-calc.js' => 'pure', 'tests/test-release-readme.php' => 'pure') as $f => $k) {
	t("$f is $k", (bool) preg_match('#^' . $k . '\s+' . preg_quote($f, '#') . '$#m', $list));
}
t('tests/core-i18n is not part of the suite (its own batch runs it)', strpos($list, 'tests/core-i18n/') === false);

/* Fixtures: two pure files that sleep, report EFB_WP_ROOT and pass; one site file that would write a marker. */
$pure_a = "$tmp/test-fixture-a.php";
$pure_b = "$tmp/test-fixture-b.php";
$site_f = "$tmp/test-fixture-site.php";
$marker = "$tmp/site-ran.txt";
$pure_src = '<?php sleep(1); $r = getenv("EFB_WP_ROOT"); echo "EFB_WP_ROOT=$r\n"; echo $r === "none" ? "RESULTS: 1 passed, 0 failed\n" : "RESULTS: 0 passed, 1 failed\n"; exit($r === "none" ? 0 : 1);';
file_put_contents($pure_a, $pure_src);
file_put_contents($pure_b, $pure_src);
file_put_contents($site_f, '<?php $site = "http://127.0.0.1' . ':8088"; /* the test site */ file_put_contents(' . var_export($marker, true) . ', getenv("' . $HELD_VAR . '")); echo "RESULTS: 1 passed, 0 failed\n";');

$t0 = microtime(true);
list($code, $out) = $run(array('--jobs=2', '--no-site', $pure_a, $pure_b), array('EFB_WP_ROOT' => null));
$secs = microtime(true) - $t0;
t('pure files run with EFB_WP_ROOT=none even when the caller has it unset', $code === 0 && substr_count($out, '[PASS] ') === 2, $out);
t('--jobs=2 runs them side by side (two 1-second files in under 1.9 s)', $secs < 1.9, sprintf('%.2f s', $secs));
t('the summary counts files and checks', strpos($out, '2 files: 2 passed, 0 failed, 0 skipped; checks: 2 passed, 0 failed') !== false && strpos($out, 'RESULTS: 2 passed, 0 failed') !== false);

/* The lock: free → the site file runs under it; busy → skipped, nothing started. */
@unlink($marker);
list($code, $out) = $run(array($site_f), array('EFB_WP_ROOT' => null, $HELD_VAR => null));
t('with the lock free, the site file runs, one at a time, under the lock', $code === 0 && is_file($marker) && strpos($out, 'under the e2e lock (' . $lock . ')') !== false, $out);
t('the site file knows the runner holds the lock (' . $HELD_VAR . '=1)', is_file($marker) && file_get_contents($marker) === '1');

@unlink($marker);
$fh = fopen($lock, 'c');
$held = flock($fh, LOCK_EX | LOCK_NB);
$t0 = microtime(true);
list($code, $out) = $run(array($site_f, $pure_a), array('EFB_WP_ROOT' => null, $HELD_VAR => null));
$secs = microtime(true) - $t0;
t('(the test holds the private lock)', $held);
t('with the lock busy, the site file is skipped with a clear line and never started', strpos($out, '[SKIP] 1 site-backed tests not run: the e2e lock is held by another run (' . $lock . ')') !== false && !is_file($marker), $out);
t('...the pure files still run, and the run passes (a skip is not a failure)', $code === 0 && strpos($out, '[PASS] ' . $pure_a) !== false);
t('...and it does not wait for the lock by default', $secs < 6, sprintf('%.1f s', $secs));
list($code, $out) = $run(array('--lock-wait=2', $site_f), array('EFB_WP_ROOT' => null, $HELD_VAR => null));
t('--lock-wait waits that long, then skips', strpos($out, 'lock is held by another run') !== false && !is_file($marker));
flock($fh, LOCK_UN); fclose($fh);

/* EFB_WP_ROOT=none: no site file and no lock at all. */
$fh = fopen($lock, 'c'); flock($fh, LOCK_EX);
list($code, $out) = $run(array($site_f), array('EFB_WP_ROOT' => 'none', $HELD_VAR => null));
t('EFB_WP_ROOT=none skips the site files without asking for the lock', $code === 0 && strpos($out, '[SKIP] 1 site-backed tests not run (EFB_WP_ROOT=none)') !== false && !is_file($marker), $out);
flock($fh, LOCK_UN); fclose($fh);

/* A failing file fails the run and is named with its log. */
$bad = "$tmp/test-fixture-bad.php";
file_put_contents($bad, '<?php echo "[FAIL] something\nRESULTS: 3 passed, 1 failed\n";');
list($code, $out) = $run(array('--no-site', $bad));
t('a file with a failed check fails the run, with its log named', $code === 1 && strpos($out, '[FAIL] ' . $bad . '  (3 passed, 1 failed') !== false && strpos($out, '-- FAIL ' . $bad) !== false, $out);
$crash = "$tmp/test-fixture-crash.php";
file_put_contents($crash, '<?php echo "RESULTS: 2 passed, 0 failed\n"; exit(3);');
list($code, $out) = $run(array('--no-site', $crash));
t('a file that exits non-zero fails even when its count is clean', $code === 1 && strpos($out, 'exit 3') !== false, $out);

/* QA r15 T1: a file that needs longer than the run's timeout says so ("@suite-timeout SEC" in its first lines), and
 * gets that time; a file without it is still stopped. Over its time a file gets SIGTERM first (its exit handlers put
 * the test site's settings back, T3), SIGKILL only 20 s later. */
$long = "$tmp/test-fixture-long.php";
file_put_contents($long, "<?php\n/* a long matrix\n * @suite-timeout 6\n */\nsleep(3); echo \"RESULTS: 1 passed, 0 failed\\n\";");
$short = "$tmp/test-fixture-short.php";
file_put_contents($short, '<?php sleep(3); echo "RESULTS: 1 passed, 0 failed\n";');
list($code, $out) = $run(array('--no-site', '--timeout=1', $long));
t('a file with "@suite-timeout 6" may take 3 s under --timeout=1', $code === 0 && strpos($out, '[PASS] ' . $long) !== false, $out);
list($code, $out) = $run(array('--no-site', '--timeout=1', $short));
t('...a file without it is still stopped at the run\'s timeout', $code === 1 && strpos($out, '[FAIL] ' . $short) !== false && strpos($out, 'timed out') !== false, $out);
if (function_exists('pcntl_signal')) {
	$term = "$tmp/test-fixture-term.php";
	$tmark = "$tmp/term-ran.txt";
	@unlink($tmark);
	file_put_contents($term, '<?php pcntl_async_signals(true); pcntl_signal(SIGTERM, function () { exit(143); });'
		. ' register_shutdown_function(function () { file_put_contents(' . var_export($tmark, true) . ', "restored"); });'
		. ' sleep(30); echo "RESULTS: 1 passed, 0 failed\n";');
	$t0 = microtime(true);
	list($code, $out) = $run(array('--no-site', '--timeout=1', $term));
	$secs = microtime(true) - $t0;
	t('over its time a file gets SIGTERM first: its shutdown handler ran (the site put back), and the run counts it as timed out', $code === 1 && is_file($tmark) && strpos($out, 'timed out') !== false && $secs < 15, sprintf('%.1f s ', $secs) . $out);
} else {
	echo "(pcntl is not loaded: the SIGTERM check is left out)\n";
}
$real = (string) file_get_contents("$root/tests/test-spam-instant-send-r14.js", false, null, 0, 4096);
t('test-spam-instant-send-r14.js asks for more than the 1,200 s of a site test', preg_match('/@suite-timeout\s+(\d+)/', $real, $m) && (int) $m[1] > 1200, isset($m[1]) ? $m[1] : 'none');

/* QA round 4: a checkout without the add-ons in vendor/ (a fresh clone, CI) failed about 105 files that only load an
 * add-on's file. With no add-on in vendor/ such a file is a SKIP, with one line that says why and how to link them;
 * a real failure is still a failure, and with the add-ons there a missing add-on file still fails. */
$needs = "$tmp/test-needs-addon.php";
file_put_contents($needs, '<?php require_once __DIR__ . "/../vendor/calc/class-Emsfb-calc.php"; echo "RESULTS: 1 passed, 0 failed\n";');
$needs_js = "$tmp/test-needs-addon.js";
file_put_contents($needs_js, 'require("/nowhere/core/vendor/address/assets/js/address-efb.js"); console.log("RESULTS: 1 passed, 0 failed");');
@mkdir("$tmp/no-addons/composer", 0777, true);
list($code, $out) = $run(array('--no-site', $needs, $needs_js, $bad), array('EFB_SUITE_VENDOR' => "$tmp/no-addons"));
t('vendor/ without add-ons: a file that fails only for a missing add-on file is skipped, not failed', strpos($out, '[SKIP] ' . $needs) !== false && strpos($out, '[SKIP] ' . $needs_js) !== false, $out);
t('...one clear line says so and how to link the add-ons', substr_count($out, 'vendor/ has no add-on') === 1 && strpos($out, '2 files need the add-ons') !== false, $out);
t('...a real failure still fails the run', $code === 1 && strpos($out, '[FAIL] ' . $bad) !== false, $out);
list($code, $out) = $run(array('--no-site', $needs), array('EFB_SUITE_VENDOR' => $root . '/tests'));
t('with add-ons in vendor/, a missing add-on file is still a failure', $code === 1 && strpos($out, '[FAIL] ' . $needs) !== false && strpos($out, 'vendor/ has no add-on') === false, $out);

/* QA round 5: a file was a SKIP for ANY failure once it merely named a vendor/<addon> path, so a real core regression in
 * one of those ~105 files was hidden on a clean clone or in CI. Now a FAIL is a SKIP only when its log shows the missing
 * add-on as the cause (a file of it that could not be opened, or "add-on … not found"), and every failed check is about
 * an add-on. The verifier's demo: a failing core check plus one optional add-on check. */
$demo = "$tmp/test-core-and-optional-addon.php";
file_put_contents($demo, '<?php $a = __DIR__ . "/../vendor/address/class-Emsfb-address.php"; echo "[FAIL] core rule\n";'
	. ' if (is_file($a)) echo "[PASS] add-on check\n"; else echo "add-on check left out: vendor/address is not there\n";'
	. ' echo "RESULTS: 0 passed, 1 failed\n"; exit(1);');
$core_then_crash = "$tmp/test-core-then-addon-crash.php";
file_put_contents($core_then_crash, '<?php echo "[FAIL] the core escapes the label\n"; require __DIR__ . "/../vendor/calc/class-Emsfb-calc.php";');
$addon_checks = "$tmp/test-addon-checks.php";
file_put_contents($addon_checks, '<?php $d = __DIR__ . "/../vendor/drawing-board"; echo "[PASS] core part\n"; echo "[FAIL] the Drawing Board add-on is not at $d\n";'
	. ' echo "[FAIL] the Drawing Board add-on\'s screen uses its text domain: expected array (\n  0 => true,\n), got array (\n)\n"; echo "RESULTS: 1 passed, 2 failed\n"; exit(1);');
$silent = "$tmp/test-silent-addon-crash.php";
file_put_contents($silent, '<?php ini_set("error_log", ' . var_export("$tmp/silent-error.log", true) . '); require __DIR__ . "/../vendor/logic/class-Emsfb-logic-validator.php";');
@mkdir("$tmp/no-addons/composer", 0777, true);
list($code, $out) = $run(array('--no-site', $demo, $core_then_crash, $addon_checks, $silent, $needs), array('EFB_SUITE_VENDOR' => "$tmp/no-addons"));
t('vendor/ without add-ons: a failing core check plus an optional add-on check still FAILS (the demo)', $code === 1 && strpos($out, '[FAIL] ' . $demo) !== false, $out);
t('...a core check that fails before a missing add-on file stops the file still FAILS', strpos($out, '[FAIL] ' . $core_then_crash) !== false, $out);
t('...a file whose failed checks are all about the missing add-on is a SKIP', strpos($out, '[SKIP] ' . $addon_checks) !== false, $out);
t('...a file that hides its own errors and stops on a missing add-on file is a SKIP (the runner shows the error)', strpos($out, '[SKIP] ' . $silent) !== false && strpos($out, '[SKIP] ' . $needs) !== false, $out);
t('...the SKIP line counts only those', strpos($out, '3 files need the add-ons') !== false, $out);
list($code, $out) = $run(array('--no-site', $demo), array('EFB_SUITE_VENDOR' => $root . '/tests'));
t('...with an add-on folder in vendor/, the demo fails as well', $code === 1 && strpos($out, '[FAIL] ' . $demo) !== false, $out);

/* QA round 7 (D2): three more core failures were hidden as SKIP on a bare vendor/ (the round-5 verifier's demos 3, 4
 * and 6), and a checkout in a folder named like "core-novendor" made any missing core file look like an add-on's. */
$d3 = "$tmp/test-core-fail-no-brackets.php";
file_put_contents($d3, '<?php echo "human-shield add-on not found at vendor/human-shield: its checks are skipped\n"; echo "FAIL  core rule: score threshold -> got 3\n"; echo "\nRESULTS: 0 passed, 1 failed\n"; exit(1);');
$d4 = "$tmp/test-core-fatal.php";
file_put_contents($d4, '<?php echo "[SKIP] logic add-on not found at vendor/logic: its check is skipped\n"; efb_core_function_that_was_renamed();');
$d6 = "$tmp/test-core-addons-page.php";
file_put_contents($d6, '<?php echo "[SKIP] logic add-on not found at vendor/logic: its check is skipped\n"; echo "[FAIL] the Add-ons page (core) lists 3 cards, got 0\n"; echo "\nRESULTS: 0 passed, 1 failed\n"; exit(1);');
@mkdir("$tmp/core-novendor/tests", 0777, true);
$nv = "$tmp/core-novendor/tests/test-missing-core-helper.php";
file_put_contents($nv, '<?php require __DIR__ . "/helper-that-was-renamed.php"; echo "RESULTS: 1 passed, 0 failed\n";');
@mkdir("$tmp/no-addons/composer", 0777, true);
$helper = "$tmp/test-js-php-helper.js";
file_put_contents("$tmp/page-lib.php", '<?php require __DIR__ . "/../vendor/calc/class-Emsfb-calc.php";');
file_put_contents($helper, 'try { require("child_process").execFileSync(' . var_export(PHP_BINARY, true) . ', ["-d", "display_errors=stderr", ' . var_export("$tmp/page-lib.php", true) . '], { stdio: "pipe" }); }'
	. ' catch (e) { console.error(e); console.log("RESULTS: 0 passed, 1 failed"); process.exit(1); }');
list($code, $out) = $run(array('--no-site', $d3, $d4, $d6, $nv, $needs, $addon_checks, $helper), array('EFB_SUITE_VENDOR' => "$tmp/no-addons"));
t('D2 demo 3: "RESULTS: 0 passed, 1 failed" with no [FAIL] line (a core "FAIL  label") still FAILS', strpos($out, '[FAIL] ' . $d3) !== false, $out);
t('D2 demo 4: a core fatal error (the fatal line names no add-on) after a missing add-on note still FAILS', strpos($out, '[FAIL] ' . $d4) !== false, $out);
t('D2 demo 6: a core [FAIL] whose label mentions "Add-ons" still FAILS', strpos($out, '[FAIL] ' . $d6) !== false, $out);
t('D2: a missing core file in a folder named "core-novendor" is not an add-on\'s: FAILS', strpos($out, '[FAIL] ' . $nv) !== false, $out);
t('D2: ...while a missing add-on file and add-on-only failures are still SKIPs', strpos($out, '[SKIP] ' . $needs) !== false && strpos($out, '[SKIP] ' . $addon_checks) !== false && $code === 1, $out);
t('D2: ...also a JS file whose PHP helper stops on a missing add-on file (node\'s "Command failed" wrapper is not the fatal line)', strpos($out, '[SKIP] ' . $helper) !== false, $out);
/* QA round 8 (D2 edges): a core "FAIL  label" printed without brackets, then a fatal require of an add-on file (no
 * RESULTS line at all); and a core [FAIL] whose label names the singular "Add-on" next to a skipped add-on note. */
$e1 = "$tmp/test-core-fail-then-addon-fatal.php";
file_put_contents($e1, '<?php echo "FAIL  core rule: score threshold -> got 3\n"; require __DIR__ . "/../vendor/stripe/routes-efb.php";');
$e2 = "$tmp/test-core-addon-catalog.php";
file_put_contents($e2, '<?php echo "[SKIP] logic add-on not found at vendor/logic: its check is skipped\n"; echo "[FAIL] the Add-on catalog lists 40 entries, got 39\n"; echo "\nRESULTS: 0 passed, 1 failed\n"; exit(1);');
list($code, $out) = $run(array('--no-site', $e1, $e2, $addon_checks, $needs), array('EFB_SUITE_VENDOR' => "$tmp/no-addons"));
t('D2 edge 1: a core "FAIL  label" (no brackets) followed by a fatal require of an add-on file still FAILS', strpos($out, '[FAIL] ' . $e1) !== false, $out);
t('D2 edge 2: a core [FAIL] whose label names the singular "Add-on" (next to a skipped add-on note) still FAILS', strpos($out, '[FAIL] ' . $e2) !== false, $out);
t('D2 edges: ...while add-on-only failures ("the Drawing Board add-on\'s screen" after "add-on is not at vendor/…") are still SKIPs', strpos($out, '[SKIP] ' . $addon_checks) !== false && strpos($out, '[SKIP] ' . $needs) !== false, $out);
/* QA round 9 (B4): a core [FAIL] that says "Add-on" (a screen's name, capitalized) beside a failed check that names a
 * missing add-on was still a SKIP: the named one excused every generic "add-on" label of the file. */
$e3 = "$tmp/test-core-catalog-beside-addon.php";
file_put_contents($e3, '<?php $d = __DIR__ . "/../vendor/drawing-board"; echo "[FAIL] the Add-on catalog lists 40, got 39\n"; echo "[FAIL] the Drawing Board add-on is not at $d\n"; echo "\nRESULTS: 0 passed, 2 failed\n"; exit(1);');
list($code, $out) = $run(array('--no-site', $e3, $addon_checks), array('EFB_SUITE_VENDOR' => "$tmp/no-addons"));
t('r9 B4: a core [FAIL] about the "Add-on catalog" beside a failed check naming a missing add-on still FAILS', $code === 1 && strpos($out, '[FAIL] ' . $e3) !== false, $out);
t('r9 B4: ...while "the Drawing Board add-on\'s screen" beside "add-on is not at vendor/…" is still a SKIP', strpos($out, '[SKIP] ' . $addon_checks) !== false, $out);
/* QA round 10 (B4): the round-9 rule went by letter case only, so a lower-case core label ("the add-on catalog lists
 * 40, got 39") beside a missing add-on was still a SKIP. Now a failed check is excused only when it names which add-on
 * is missing (vendor/<addon>, an Adn… id, or "<Name> add-on"); a generic "the add-on …" fails in any case. */
$e4 = "$tmp/test-core-lower-catalog.php";
file_put_contents($e4, '<?php echo "[SKIP] logic add-on not found at vendor/logic: its check is skipped\n"; echo "[FAIL] the add-on catalog lists 40, got 39\n"; echo "\nRESULTS: 0 passed, 1 failed\n"; exit(1);');
$e5 = "$tmp/test-core-generic-addon-label.php";
file_put_contents($e5, '<?php $d = __DIR__ . "/../vendor/drawing-board"; echo "[FAIL] the Drawing Board add-on is not at $d\n"; echo "[FAIL] the add-on\'s screen uses its text domain\n"; echo "\nRESULTS: 0 passed, 2 failed\n"; exit(1);');
$e6 = "$tmp/test-addon-named-labels.php";
file_put_contents($e6, '<?php $d = __DIR__ . "/../vendor/drawing-board"; echo "[FAIL] the Drawing Board add-on is not at $d\n"; echo "[FAIL] the drawing-board add-on menu has 3 items\n"; echo "[FAIL] AdnDBF\'s screen is listed\n"; echo "\nRESULTS: 0 passed, 3 failed\n"; exit(1);');
list($code, $out) = $run(array('--no-site', $e4, $e5, $e6, $addon_checks), array('EFB_SUITE_VENDOR' => "$tmp/no-addons"));
t('r10 B4: a lower-case core label ("the add-on catalog lists 40, got 39") beside a missing add-on note still FAILS', $code === 1 && strpos($out, '[FAIL] ' . $e4) !== false, $out);
t('r10 B4: ...a generic "the add-on\'s screen" beside a failed check naming the missing add-on still FAILS', strpos($out, '[FAIL] ' . $e5) !== false, $out);
t('r10 B4: ...while failed checks that each name the missing add-on ("drawing-board add-on", AdnDBF, vendor/…) are SKIPs', strpos($out, '[SKIP] ' . $e6) !== false && strpos($out, '[SKIP] ' . $addon_checks) !== false, $out);
/* A file that checked nothing passed in silence: 0 of 0, no output at all, or an end before its own last line. */
$no = array('zero' => '<?php echo "%s: 0 passed, 0 failed\n";', 'empty' => '<?php $x = 1;', 'early' => '<?php echo "[PASS] one\n"; exit; echo "%s: 1 passed, 0 failed\n";');
$yes = array('said' => '<?php echo "[SKIP] no such thing here\n%s: 0 passed, 0 failed (skipped)\n";', 'words' => '<?php echo "all good\n%s: all passed\n";');
foreach ($no + $yes as $k => $src) file_put_contents($nf[$k] = "$tmp/test-nothing-$k.php", str_replace('%s', 'RESULTS', $src));
list($code, $out) = $run(array_merge(array('--no-site'), array_values($nf)));
t('a file that counted 0 checks without a [SKIP] line, printed nothing, or ended before its RESULTS line FAILS and says why', array($code, strpos($out, '[FAIL] ' . $nf['zero'] . '  (0 passed; checked nothing') !== false, strpos($out, '[FAIL] ' . $nf['empty'] . '  (no count; checked nothing') !== false, strpos($out, '[FAIL] ' . $nf['early'] . '  (no count; ended before') !== false) === array(1, true, true, true), $out);
t('...one that says why it was skipped is a SKIP with that reason, one without counts passes as before', strpos($out, '[SKIP] ' . $nf['said'] . '  (0 passed; no such thing here') !== false && strpos($out, '[PASS] ' . $nf['words']) !== false, $out);
array_map('unlink', $nf);
@unlink($nv); @unlink("$tmp/page-lib.php"); @rmdir("$tmp/core-novendor/tests"); @rmdir("$tmp/core-novendor");
@rmdir("$tmp/no-addons/composer"); @rmdir("$tmp/no-addons");

/* The lock path: run-suite and the e2e runner (run.js through its lock-path.js) resolve the same default. */
@mkdir("$tmp/batch/site", 0777, true);
$SITE_VAR = 'EFB_' . 'E2E_SITE_DIR';
$e2e_runner = $root . '/tests/e2e' . '-wp/run.js';
$node = getenv('EFB_NODE') ?: 'node';
$e2e_lock = function (array $env) use ($root, $node, $e2e_runner) {
	$env = array_merge(getenv(), $env);
	foreach ($env as $k => $v) if ($v === null) unset($env[$k]);
	$p = proc_open(array($node, $e2e_runner, '--lock-path'), array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, $root, $env);
	$out = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
	fclose($pipes[1]); fclose($pipes[2]); proc_close($p);
	return trim($out);
};
$cases = array(
	'the lock variable set' => array(array(), $lock),
	'a batch site (the e2e site variable): <folder>/e2e.lock' => array(array($LOCK_VAR => null, $SITE_VAR => "$tmp/batch/site", 'EFB_WP_ROOT' => null), "$tmp/batch/e2e.lock"),
	'EFB_WP_ROOT only: beside it' => array(array($LOCK_VAR => null, $SITE_VAR => null, 'EFB_WP_ROOT' => "$tmp/batch/site"), "$tmp/batch/e2e.lock"),
	'the e2e site variable wins over EFB_WP_ROOT' => array(array($LOCK_VAR => null, $SITE_VAR => "$tmp/batch/site", 'EFB_WP_ROOT' => '/nowhere/site'), "$tmp/batch/e2e.lock"),
	'nothing set (the shared default)' => array(array($LOCK_VAR => null, $SITE_VAR => null, 'EFB_WP_ROOT' => 'none'), null),
);
foreach ($cases as $label => $c) {
	list(, $php_out) = $run(array('--lock-path'), $c[0]);
	$php_out = trim($php_out);
	$js_out = $e2e_lock(array_merge(array($LOCK_VAR => $lock), $c[0]));
	t("lock path, $label: run-suite and the e2e runner agree", $php_out !== '' && $php_out === $js_out && ($c[1] === null || $php_out === $c[1]), "php=$php_out js=$js_out" . ($c[1] !== null ? " want={$c[1]}" : ''));
}
@rmdir("$tmp/batch/site"); @rmdir("$tmp/batch");

array_map('unlink', glob("$tmp/*"));
@rmdir($tmp);

echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
