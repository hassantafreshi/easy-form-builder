<?php
/**
 * L10N-1: makes includes/data/l10n-legacy-defaults-efb.php, the defaults of 4.3.1 and 4.3.2 that this version words
 * differently (or no longer has), so that the move of a saved whole phrase object (\Emsfb\L10n_Overrides::migrate())
 * drops an entry that was only the default of the release that saved it.
 *
 * For each phrase key of text_efb() and includes/phrases.php in those releases (read from git) and in the working tree,
 * in English and in the bundled languages (languages/easy-form-builder-<locale>.l10n.php; an untranslated phrase is the
 * English text): when the release's text differs from this version's, its short hash (L10n_Overrides::hash()) is listed.
 *
 *   php tests/core-i18n/l10n-legacy-snapshot.php           write the file
 *   php tests/core-i18n/l10n-legacy-snapshot.php --check   exit 1 when the file is not what this version needs
 *                                                          (a phrase was reworded since: run it without --check)
 * Without the git history of those releases (a shallow clone) it says so and exits 0.
 */
if (PHP_SAPI !== 'cli') exit(2);
if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
$root = dirname(__DIR__, 2);
if (!function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($t) { return trim(strip_tags((string) preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $t))); } } // WordPress's own, for a run without WordPress
require_once $root . '/includes/class-Emsfb-l10n-overrides.php';

const EFB_L10N_RELEASES = array('4.3.1' => '682893cf', '4.3.2' => '4b572955');
const EFB_L10N_LOCALES = array('fa_IR', 'de_DE');
$out_file = $root . '/includes/data/l10n-legacy-defaults-efb.php';

function efb_l10n_src($root, $rev, $path) {
	if ($rev === null) return is_readable($root . '/' . $path) ? file_get_contents($root . '/' . $path) : null;
	$s = shell_exec('git -C ' . escapeshellarg($root) . ' show ' . escapeshellarg($rev . ':' . $path) . ' 2>/dev/null');
	return is_string($s) && $s !== '' ? $s : null;
}

function efb_l10n_lit($lit) {
	return $lit[0] === "'" ? str_replace(array("\\'", '\\\\'), array("'", '\\'), substr($lit, 1, -1)) : stripcslashes(substr($lit, 1, -1));
}

/**
 * key => [[msgid, context|null], …] of the phrase arrays: core's (a key given twice: the later one, as text_efb()
 * returns it) and each add-on group's of includes/phrases.php (used while that add-on is active).
 */
function efb_l10n_keys($functions, $phrases) {
	$a = strpos($functions, 'public function text_efb(');
	$b = strpos($functions, 'wp_cache_set($efb_ck_final', $a);
	$out = array();
	foreach (array(array($a !== false && $b !== false ? substr($functions, $a, $b - $a) : '', true), array((string) $phrases, false)) as $part) {
		foreach (efb_l10n_scan($part[0]) as $k => $p) {
			if ($part[1]) $out[$k] = array($p[0]);
			else foreach ($p as $x) if (!in_array($x, $out[$k] ?? array(), true)) $out[$k][] = $x;
		}
	}
	return $out;
}

/** key => [[msgid, context|null], …] in source order. */
function efb_l10n_scan($src) {
	$lit = '(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")';
	$fn = '(esc_html__|esc_attr__|__|esc_html_x|_x|esc_attr_x)';
	$found = array();
	$res = array(
		'/["\']([A-Za-z0-9_]+)["\']\s*=>\s*(?:\$state\s*&&\s*isset\s*\(\s*\$ac->text->\1\s*\)\s*\?\s*\$ac->text->\1\s*:|static fn\(\) =>)\s*((?:(?!=>).){0,400}?)' . $fn . '\s*\(\s*' . $lit . '\s*,\s*' . $lit . '?/s',
		'/["\']([A-Za-z0-9_]+)["\']\s*=>\s*()(?:\/\*(?:(?!\*\/).)*\*\/\s*)?' . $fn . '\s*\(\s*' . $lit . '\s*,\s*' . $lit . '?/s',
	);
	foreach ($res as $re) {
		preg_match_all($re, $src, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
		foreach ($m as $x) {
			$ctx = in_array($x[3][0], array('esc_html_x', '_x', 'esc_attr_x'), true) && !empty($x[5][0]) ? efb_l10n_lit($x[5][0]) : null;
			$found[$x[0][1]] = array($x[1][0], efb_l10n_lit($x[4][0]), $ctx);
		}
	}
	ksort($found);
	$out = array();
	foreach ($found as $f) $out[$f[0]] = array_merge(array(array($f[1], $f[2])), $out[$f[0]] ?? array());
	return $out;
}

/** locale => key => [the texts a site in that language showed by default, …]. */
function efb_l10n_texts($root, $rev) {
	$f = efb_l10n_src($root, $rev, 'includes/functions.php');
	if ($f === null) return null;
	$keys = efb_l10n_keys($f, efb_l10n_src($root, $rev, 'includes/phrases.php'));
	$t = array('en_US' => array());
	foreach ($keys as $k => $ps) foreach ($ps as $p) $t['en_US'][$k][] = $p[0];
	foreach (EFB_L10N_LOCALES as $loc) {
		$php = efb_l10n_src($root, $rev, "languages/easy-form-builder-{$loc}.l10n.php");
		$tr = array();
		if ($php !== null) {
			$tmp = tempnam(sys_get_temp_dir(), 'efbl10n');
			file_put_contents($tmp, $php);
			$d = include $tmp;
			unlink($tmp);
			$tr = is_array($d) && isset($d['messages']) && is_array($d['messages']) ? $d['messages'] : array();
		}
		foreach ($keys as $k => $ps) foreach ($ps as $p) {
			$id = $p[1] !== null ? $p[1] . "\4" . $p[0] : $p[0];
			$v = isset($tr[$id]) ? $tr[$id] : null;
			if (is_array($v)) $v = reset($v);
			if (is_string($v) && strpos($v, "\0") !== false) $v = explode("\0", $v)[0];
			$t[$loc][$k][] = is_string($v) && $v !== '' ? $v : $p[0];
		}
	}
	return $t;
}

$now = efb_l10n_texts($root, null);
$snap = array();
foreach (EFB_L10N_RELEASES as $ver => $rev) {
	$old = efb_l10n_texts($root, $rev);
	if ($old === null) { echo "[SKIP] the git history of {$ver} ({$rev}) is not here\n"; exit(0); }
	foreach ($old as $loc => $texts) {
		foreach ($texts as $k => $vs) {
			$cur = array_map(array('\\Emsfb\\L10n_Overrides', 'norm'), $now[$loc][$k] ?? array());
			foreach ($vs as $v) if (!in_array(\Emsfb\L10n_Overrides::norm($v), $cur, true)) $snap[$k][] = \Emsfb\L10n_Overrides::hash($v);
		}
	}
}
ksort($snap);
$body = '';
foreach ($snap as $k => $h) $body .= "\t'" . $k . "' => array('" . implode("', '", array_values(array_unique($h))) . "'),\n";
$file = "<?php\n/**\n * L10N-1: the defaults of 4.3.1 and 4.3.2 (en_US, fa_IR, de_DE) that this version words differently or no longer has,\n * as \\Emsfb\\L10n_Overrides::hash() values. Made by tests/core-i18n/l10n-legacy-snapshot.php: do not edit.\n */\nif (!defined('ABSPATH')) {\n\texit;\n}\n\nreturn array(\n" . $body . ");\n";

if (in_array('--check', $argv, true)) {
	$ok = is_readable($out_file) && file_get_contents($out_file) === $file;
	echo ($ok ? '[PASS] ' : '[FAIL] ') . 'includes/data/l10n-legacy-defaults-efb.php is up to date (' . count($snap) . " phrases)\n";
	exit($ok ? 0 : 1);
}
file_put_contents($out_file, $file);
echo 'wrote ' . count($snap) . " phrases\n";
