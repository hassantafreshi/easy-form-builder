<?php
/**
 * QA round 7 (D4): the size work of round 6 re-encoded PNG and GIF files and reformatted the masks catalog to stay
 * under the core size ceiling. Nothing a visitor or an owner sees may change: every re-encoded image has the same
 * pixels as its original (fully transparent pixels compare equal whatever colour they hold; for a GIF, GD reads the
 * first frame — the whole animation was compared frame by frame when this test was written), and the catalog decodes
 * to the same data in the same order. The originals are read from git history, so each item is skipped when git or
 * that commit is not there (a release folder, a shallow clone).
 *
 * Run: php tests/test-size-reencode-same.php
 */
$root = dirname(__DIR__);
$pass = 0; $fail = 0; $skip = 0;
function t($label, $ok, $info = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $label\n"; return; } $fail++; echo "[FAIL] $label" . ($info !== '' ? ": $info" : '') . "\n"; }

/** The file at a commit, or null. */
function efb_git_blob($root, $rev, $path) {
	$p = proc_open(array('git', '-C', $root, 'show', "$rev:$path"), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	if (!is_resource($p)) return null;
	$out = stream_get_contents($pipes[1]); fclose($pipes[1]); fclose($pipes[2]);
	return proc_close($p) === 0 ? $out : null;
}

/** The pixels as one string (alpha 127 = fully transparent: colour dropped), or null. */
function efb_pixels($data) {
	$im = @imagecreatefromstring($data);
	if (!$im) return null;
	if (!imageistruecolor($im)) imagepalettetotruecolor($im);
	$w = imagesx($im); $h = imagesy($im); $s = "$w x $h:";
	for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) {
		$c = imagecolorat($im, $x, $y);
		$s .= pack('N', (($c >> 24) & 0x7F) === 127 ? 0x7F000000 : $c);
	}
	return $s;
}

// The original of each file: the commit before the first re-encode (round 6).
$images = array(
	'includes/admin/assets/image/logo.png' => '30b3d250^',
	'includes/admin/assets/image/header.png' => '4d4b23be^',
	'includes/admin/assets/image/reCaptcha.png' => 'b9e9da5a^',
	'public/assets/images/email_template1.png' => '807dc15d^',
	'public/assets/images/social/facebook.png' => 'b9e9da5a^',
	'public/assets/images/social/linkedin.png' => 'b9e9da5a^',
	'includes/admin/assets/image/efb-256.gif' => '189394f2^',
	'includes/admin/assets/image/move-button.gif' => '76e3aa13^',
);
foreach (array('behance', 'discord', 'dribbble', 'email', 'github', 'instagram', 'medium', 'pinterest', 'reddit', 'snapchat', 'spotify', 'telegram', 'tiktok', 'twitch', 'vimeo', 'website', 'whatsapp', 'youtube') as $n) {
	$images["public/assets/images/social/$n.png"] = 'f5b79bd5^';
}

if (!function_exists('imagecreatefromstring')) {
	echo "[SKIP] the GD extension is not loaded: the images are not compared\n";
	$images = array();
}
foreach ($images as $path => $rev) {
	$old = efb_git_blob($root, $rev, $path);
	if ($old === null) { echo "[SKIP] $path: no git history for $rev here\n"; $skip++; continue; }
	$new = (string) @file_get_contents("$root/$path");
	$a = efb_pixels($old); $b = efb_pixels($new);
	t("$path has the same pixels as before its re-encode (" . strlen($old) . ' -> ' . strlen($new) . ' bytes)', $a !== null && $a === $b);
}

$cat = 'includes/data/masks-catalog-efb.json';
$old = efb_git_blob($root, '33b01c40^', $cat);
if ($old === null) { echo "[SKIP] $cat: no git history for 33b01c40^ here\n"; $skip++; }
else {
	$a = json_decode($old, true); $b = json_decode((string) file_get_contents("$root/$cat"), true);
	// Changed on purpose since: the mask of a Jordanian IBAN takes all of its 30 characters.
	foreach (array(&$a, &$b) as &$side) array_walk_recursive($side, static function (&$v) { if (is_string($v) && strpos($v, 'JO99 aaaa 9999 ') === 0) $v = 'JO'; });
	unset($side);
	t("$cat decodes to the same data, in the same order, as before its reformat", is_array($a) && $a !== array() && serialize($a) === serialize($b));
}

// The same for the name and address formats, the calendar names and the builder's field templates (only the white space went).
foreach (array('includes/data/name-address-efb.json', 'public/assets/json/calendar-names.json', 'includes/data/field-templates-efb.json') as $f) {
	$old = efb_git_blob($root, 'd100b348', $f);
	if ($old === null) { echo "[SKIP] $f: no git history for d100b348 here\n"; $skip++; continue; }
	$now = efb_git_blob($root, (string) trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' log --diff-filter=M --format=%H --reverse d100b348..HEAD -- ' . escapeshellarg($f) . ' 2>/dev/null | head -1')), $f) ?? file_get_contents("$root/$f");
	t("$f decodes to the same data, in the same order, as before its reformat", json_decode($old) !== null && json_encode(json_decode($old)) === json_encode(json_decode((string) $now)));
}

// The icon font is there once, as .woff2 (its .woff copy went: same glyph names, codes and widths; a browser that runs the
// form's script, which has "?.", is years younger than .woff2). No style names a font file of the core that is not there.
$gone = array();
foreach (array_merge(glob("$root/includes/admin/assets/css/*.css"), glob("$root/public/assets/css/*.css"), array("$root/includes/class-Emsfb-public.php")) as $f) {
	preg_match_all('~(?:\./|EMSFB_PLUGIN_URL\.\'includes/admin/assets/css/)(fonts/[\w.-]+)~', (string) file_get_contents($f), $m);
	foreach ($m[1] as $u) if (!is_file("$root/includes/admin/assets/css/$u")) $gone[] = basename($f) . ": $u";
}
t('every font file a style of the core names is there', !$gone && is_file("$root/includes/admin/assets/css/fonts/bootstrap-icons.woff2"), implode(', ', $gone));

if ($pass + $fail === 0 && $skip) echo "[SKIP] no original in git history here\n";
echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
