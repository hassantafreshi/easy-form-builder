<?php
/**
 * F17 phase 2 (P2-4, owner decision 23 "keep existing data"): the review of the Saudi, Emirati and Egyptian data (the
 * optional unit part and the 5-digit postcode mask of a new Saudi group, the corrected Arabic names of the lists)
 * changes nothing that is already stored:
 *  - an answer stored by 4.3.2 (Saudi without a unit, an Emirati state "ابو ظبى" as the old list spelt it, an Egyptian
 *    "مطروخ") reads exactly as 4.3.2 showed it: the same groups and the same display lines, in English and Arabic;
 *  - a form saved by 4.3.2 (eight Saudi parts, mask sa.postal_code) still takes the answers it took (no unit part is
 *    asked for, its postcode mask stays), and a Saudi group without a unit gets no empty unit in its line;
 *  - nothing rewrites stored data: no migration, the old values stay as they were typed.
 * The 4.3.2 side runs the release's own class and data (read from git) in a separate PHP process; without that history
 * (a shallow clone) those checks are skipped.
 *
 * Run: php tests/test-address-old-data.php
 */
define('ABSPATH', __DIR__ . '/');
$root = dirname(__DIR__);
$pass = 0; $fail = 0;
function t($name, $got, $want) { global $pass, $fail; $ok = $got === $want; $ok ? $pass++ : $fail++; echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ($ok ? '' : "\n  got:  " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n  want: " . json_encode($want, JSON_UNESCAPED_UNICODE)) . "\n"; }

/* Stored rows as 4.3.2 wrote them (entry rows: id_, value, grp, part, cmp, sch). */
$row = function ($id, $grp, $part, $value, $sch) { return array('id_' => $id, 'type' => 'text', 'name' => ucfirst($part), 'value' => $value, 'grp' => $grp, 'part' => $part, 'cmp' => 'address', 'sch' => $sch); };
$rows = array(
	$row('s1', 's1', 'building_no', '2121', 'sa'), $row('s2', 's1', 'street', 'King Fahd Rd', 'sa'), $row('s3', 's1', 'district', 'Al Olaya', 'sa'),
	$row('s4', 's1', 'state', 'منطقة الرياض', 'sa'), $row('s5', 's1', 'city', 'الرياض', 'sa'), $row('s6', 's1', 'postal', '12211', 'sa'), $row('s7', 's1', 'additional_no', '3434', 'sa'),
	$row('a1', 'a1', 'state', 'ابو ظبى', 'ae'), $row('a2', 'a1', 'area', 'Al Bateen', 'ae'), $row('a3', 'a1', 'street', 'Street 32', 'ae'), $row('a4', 'a1', 'building', 'Villa 7', 'ae'),
	$row('e1', 'e1', 'state', 'مطروخ', 'eg'), $row('e2', 'e1', 'city', 'مرسى مطروح', 'eg'), $row('e3', 'e1', 'street', 'شارع الإسكندرية', 'eg'),
);
$probe = <<<'PHP'
<?php
define('ABSPATH', __DIR__ . '/');
function apply_filters($h, $v) { return $v; }
function add_filter() { return true; }
function add_action() { return true; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function determine_locale() { return 'en_US'; }
require $argv[1] . '/includes/class-Emsfb-address-schemes.php';
$rows = json_decode(file_get_contents($argv[2]), true);
$out = array();
foreach (array('en_US', 'ar') as $loc) foreach (\Emsfb\Address_Schemes::groups($rows) as $g) {
	$out[$loc][] = array('grp' => $g['grp'] ?? ($g['id'] ?? ''), 'text' => \Emsfb\Address_Schemes::group_text($g, $loc, false), 'lines' => \Emsfb\Address_Schemes::group_text($g, $loc, true));
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
PHP;
$tmp = sys_get_temp_dir() . '/efb-old-addr-' . getmypid();
@mkdir("$tmp/old/includes/data", 0777, true); @mkdir("$tmp/new", 0777, true);
file_put_contents("$tmp/probe.php", $probe);
file_put_contents("$tmp/rows.json", json_encode($rows, JSON_UNESCAPED_UNICODE));
$run = function ($dir) use ($tmp) { return json_decode((string) shell_exec('php ' . escapeshellarg("$tmp/probe.php") . ' ' . escapeshellarg($dir) . ' ' . escapeshellarg("$tmp/rows.json") . ' 2>&1'), true); };
$now = $run($root);
t('the stored answer is read today: three groups, each with a line', is_array($now) && count($now['en_US']) === 3 && count(array_filter(array_column($now['en_US'], 'text'))) === 3, true);
$txt = is_array($now) ? implode(' | ', array_column($now['en_US'], 'text')) . ' | ' . implode(' | ', array_column($now['ar'], 'text')) : '';
t('the old spellings stay as typed (ابو ظبى، مطروخ): the corrected lists rewrite no stored value', strpos($txt, 'ابو ظبى') !== false && strpos($txt, 'مطروخ') !== false && strpos($txt, 'أبو ظبي') === false, true);
t('a Saudi answer without a unit has no empty unit in its line (no "#", no doubled comma)', is_array($now) && !preg_match('/#|,\s*,|،\s*،/u', $now['en_US'][0]['text'] . $now['ar'][0]['text']), true);

// 4.3.2's own class and data, from git.
$rel = '4b572955';
$cls = shell_exec('cd ' . escapeshellarg($root) . ' && git show ' . $rel . ':includes/class-Emsfb-address-schemes.php 2>/dev/null');
$dat = shell_exec('cd ' . escapeshellarg($root) . ' && git show ' . $rel . ':includes/data/name-address-efb.json 2>/dev/null');
if (!$cls || !$dat) {
	echo "[SKIP] the git history of 4.3.2 is not here (the comparison with the release)\n";
} else {
	file_put_contents("$tmp/old/includes/class-Emsfb-address-schemes.php", $cls);
	file_put_contents("$tmp/old/includes/data/name-address-efb.json", $dat);
	$old = $run("$tmp/old");
	t('4.3.2 and today show the stored Saudi, Emirati and Egyptian answers the same way (English and Arabic, one line and several)', $now, $old);
	// A form saved by 4.3.2: its eight Saudi parts and their masks.
	$o = json_decode($dat, true); $n = json_decode((string) file_get_contents("$root/includes/data/name-address-efb.json"), true);
	$op = array_column($o['schemes']['sa']['parts'] ?? $o['sa']['parts'] ?? array(), null, 'p');
	$np = array_column($n['schemes']['sa']['parts'] ?? $n['sa']['parts'] ?? array(), null, 'p');
	t('the Saudi scheme only adds a part (unit, optional); every part 4.3.2 had is still there', count($op) > 0 && array_diff(array_keys($op), array_keys($np)) === array() && array_values(array_diff(array_keys($np), array_keys($op))) === array('unit') && (int) $np['unit']['r'] === 0, true);
}

// A form saved by 4.3.2 (no unit part, mask sa.postal_code): its answer still passes and keeps its mask.
$GLOBALS['F'] = array();
function apply_filters($h, $v) { $a = func_get_args(); if (isset($GLOBALS['F'][$h])) foreach ($GLOBALS['F'][$h] as $cb) $a[1] = call_user_func_array($cb, array_slice($a, 1)); return $a[1]; }
function add_filter($h, $cb, $p = 10, $n = 1) { $GLOBALS['F'][$h][] = $cb; return true; }
function add_action() { return true; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); }
function determine_locale() { return 'en_US'; }
function emsfb_json_normalize_efb($s) { return stripslashes((string) $s); }
class WP_Error { private $c; private $m; private $d; public function __construct($c = '', $m = '', $d = null) { $this->c = $c; $this->m = $m; $this->d = $d; } public function get_error_code() { return $this->c; } public function get_error_message() { return $this->m; } public function get_error_data() { return $this->d; } }
require $root . '/includes/class-Emsfb-address-schemes.php';
use Emsfb\Address_Schemes as A;
$f = function ($id, $p, $type = 'address_line', $extra = array()) { return array_merge(array('id_' => $id, 'type' => $type, 'name' => ucfirst($p), 'cmp_grp' => 'k1', 'cmp_kind' => 'address', 'addr_scheme' => 'sa', 'addr_part' => $p, 'required' => 0), $extra); };
$fields = array(array('type' => 'form'),
	$f('k1', 'building_no', 'address_line', array('required' => 1)), $f('k2', 'street', 'address_line', array('required' => 1)), $f('k3', 'district'),
	$f('k6', 'postal', 'postalcode', array('mask_postal' => 'sa.postal_code', 'required' => 1)), $f('k7', 'additional_no'));
$sent = array(array('id_' => 'k1', 'value' => '2121'), array('id_' => 'k2', 'value' => 'King Fahd Rd'), array('id_' => 'k3', 'value' => 'Al Olaya'), array('id_' => 'k6', 'value' => '12211'), array('id_' => 'k7', 'value' => '3434'));
$fields = A::prepare_form($fields, $sent, array());
$ok = true; $out = array();
foreach ($fields as $i => $fl) {
	if ($i < 1) continue;
	foreach ($sent as $s) if ($s['id_'] === $fl['id_']) { $r = A::check_row($fl, $s, $fields, array()); $ok = $ok && $r['ok']; if ($r['ok']) $out[] = $r['item']; }
}
$fin = A::finish_rows($fields, $out, array(), 'en_US');
t('a form saved by 4.3.2 (no unit part) still takes its answer; no unit is asked for', $ok && $fin['ok'] && count($fin['rows']) === 5, true);
t('its postcode part keeps the mask it was saved with (sa.postal_code)', $fields[4]['mask_postal'], 'sa.postal_code');

array_map('unlink', array_filter(array("$tmp/probe.php", "$tmp/rows.json", "$tmp/old/includes/class-Emsfb-address-schemes.php", "$tmp/old/includes/data/name-address-efb.json"), 'file_exists'));
@rmdir("$tmp/old/includes/data"); @rmdir("$tmp/old/includes"); @rmdir("$tmp/old"); @rmdir("$tmp/new"); @rmdir($tmp);
// Review 2 input B1: the Offline Forms add-on (vendor/offline) carries the same lists; the same corrections apply there.
$off = getenv('EFB_OFFLINE_DIR') ?: dirname(__DIR__) . '/vendor/offline';
if (is_dir("$off/json/states")) {
	$fx = json_decode((string) file_get_contents(dirname(__DIR__) . '/bin/geo-corrections.json'), true);
	$bad = array();
	foreach ($fx['fixes'] as $f) {
		$c = (string) @file_get_contents("$off/" . $f['file']);
		if (strpos($c, $f['from']) !== false || strpos($c, $f['to']) === false) $bad[] = $f['file'] . ': ' . $f['to'];
	}
	t('Offline Forms: the corrected Arabic names (أبو ظبي، دبي، بني سويف، مطروح, the city Abu Dhabi); no old spelling left', $bad, array());
} else {
	echo "[SKIP] Offline Forms is not in vendor/offline\n";
}
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
