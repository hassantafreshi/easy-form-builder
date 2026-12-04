<?php
/**
 * P2 final-escape r3: tests/addon-source-lib.php and .js read the add-on files that are INSTALLED (what ships from
 * that checkout), on any branch, and say when that checkout is behind its upstream.
 *
 * Before: an add-on checkout only behind origin/dev4 was silently swapped for origin/dev4's blob (an [INFO] line
 * only), so a passing run said nothing about the installed add-on; the branch name was hard-coded (a release branch
 * was checked against dev4's code), and the PHP copy was rebuilt with implode("\n") (not byte-exact).
 *
 * A throw-away layout in the temp folder: <tmp>/core/tests/ holds copies of both libs, <tmp>/core/vendor/demo links
 * to <tmp>/clone/demo, and <tmp>/clone is a clone of <tmp>/origin.git on branch "release" (not dev4), one commit
 * behind its upstream for demo/. No network, no other checkout is touched.
 *
 * Run: php tests/test-addon-source-lib.php
 */
if (PHP_SAPI !== 'cli') exit(2);
$pass = 0; $fail = 0;
$check = function ($label, $ok, $detail = '') use (&$pass, &$fail) {
	if ($ok) { $pass++; echo "[PASS] $label\n"; } else { $fail++; echo "[FAIL] $label" . ($detail !== '' ? ' ' . $detail : '') . "\n"; }
};
$sh = function ($cmd) { exec($cmd . ' 2>&1', $o, $c); return $c === 0; };
if (!$sh('git --version')) { echo "[SKIP] git is not available\nRESULTS: 0 passed, 0 failed\n"; exit(0); }

$t = sys_get_temp_dir() . '/efb-addon-src-test-' . getmypid() . '-' . mt_rand();
$g = 'git -c user.name=t -c user.email=t@example.test -c init.defaultBranch=release -c commit.gpgsign=false';
mkdir("$t/work/demo", 0777, true);
/* No trailing newline and a CRLF inside: a byte-exact copy keeps both. */
$v1 = "old line\r\nend";
$v2 = "new line\r\nend";
file_put_contents("$t/work/demo/x.js", $v1);
$ok = $sh("cd " . escapeshellarg("$t/work") . " && $g init -q && $g add -A && $g commit -qm v1")
	&& $sh("$g clone -q --bare " . escapeshellarg("$t/work") . ' ' . escapeshellarg("$t/origin.git"))
	&& $sh("$g clone -q " . escapeshellarg("$t/origin.git") . ' ' . escapeshellarg("$t/clone"));
file_put_contents("$t/work/demo/x.js", $v2);
$ok = $ok && $sh("cd " . escapeshellarg("$t/work") . " && $g commit -qam v2 && $g push -q " . escapeshellarg("$t/origin.git") . ' release')
	&& $sh("cd " . escapeshellarg("$t/clone") . " && $g fetch -q origin");
mkdir("$t/core/tests", 0777, true);
mkdir("$t/core/vendor", 0777, true);
copy(__DIR__ . '/addon-source-lib.php', "$t/core/tests/addon-source-lib.php");
copy(__DIR__ . '/addon-source-lib.js', "$t/core/tests/addon-source-lib.js");
$ok = $ok && symlink("$t/clone/demo", "$t/core/vendor/demo");
$check('setup: a clone on branch "release", one commit behind its upstream', $ok);

if ($ok) {
	/* The PHP lib, in a child process (it reads getenv() and is defined once per process). */
	$php = function ($env) use ($t) {
		$code = 'require ' . var_export("$t/core/tests/addon-source-lib.php", true) . '; $r = efb_t_addon_source("demo", "", "x.js"); echo json_encode($r === null ? null : array("code" => file_get_contents($r["path"]), "from" => $r["from"], "warn" => $r["warn"] ?? null));';
		return json_decode((string) shell_exec($env . ' ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code)), true);
	};
	$node = function ($env) use ($t) {
		$code = 'const r = require(' . json_encode("$t/core/tests/addon-source-lib.js") . ').addonSource("demo", "", "x.js"); process.stdout.write(JSON.stringify(r === null ? null : { code: r.code, from: r.from, warn: r.warn === undefined ? null : r.warn }));';
		return json_decode((string) shell_exec($env . ' node -e ' . escapeshellarg($code)), true);
	};
	$has_node = $sh('node --version');
	foreach (array('PHP' => $php, 'JS' => $has_node ? $node : null) as $lang => $run) {
		if ($run === null) { echo "[SKIP] $lang: node is not available\n"; continue; }
		$r = $run('env -u EFB_ADDON_REF');
		$check("$lang: the installed file is tested, not the upstream copy", is_array($r) && $r['code'] === $v1, json_encode($r));
		$check("$lang: a checkout behind its upstream is named in the warning", is_array($r) && is_string($r['warn']) && strpos($r['warn'], '1 commit(s) behind origin/release') !== false, json_encode($r));
		$check("$lang: no branch name is hard-coded (dev4 never appears)", is_array($r) && strpos(json_encode($r), 'dev4') === false, json_encode($r));
		$r = $run('EFB_ADDON_REF=origin/release');
		$check("$lang: EFB_ADDON_REF reads that ref, byte for byte", is_array($r) && $r['code'] === $v2 && strpos($r['from'], 'origin/release') !== false, json_encode($r));
		$r = $run('EFB_ADDON_REF=origin/no-such-branch');
		$check("$lang: an unknown EFB_ADDON_REF finds nothing (the test skips, it never falls back silently)", $r === null, json_encode($r));
	}
	/* Up to date: no warning. */
	$sh("cd " . escapeshellarg("$t/clone") . " && $g merge -q --ff-only origin/release");
	$r = $php('env -u EFB_ADDON_REF');
	$check('PHP: an up-to-date checkout gives no warning', is_array($r) && $r['code'] === $v2 && $r['warn'] === '', json_encode($r));
}
/* Remove the throw-away layout (only below $t; links are removed, never followed). */
$rm = function ($p) use (&$rm, $t) {
	if (strpos($p, $t) !== 0) return;
	if (is_link($p) || is_file($p)) { @unlink($p); return; }
	if (!is_dir($p)) return;
	foreach (scandir($p) as $e) { if ($e !== '.' && $e !== '..') $rm("$p/$e"); }
	@rmdir($p);
};
$rm($t);
echo "RESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
