<?php
/**
 * New confirmation codes (Emsfb\Track_Code): every style keeps its look, comes from random_int() and is long enough;
 * codes stored before are found as they are.
 *
 *  1. compose(): date, separator, tail, alphabet and length of the seven styles, with and without a local alphabet;
 *     every place of the tail takes every character.
 *  2. make(): as long as the column takes (20, or 12 while the ALTER of DB 1.15 has not run); a code in use is not
 *     given again.
 *  3. Install::upgrade_code_columns(): widens tc, then track; keeps the collation; stops when refused; once only.
 *  4. The example in Settings has the same shapes.
 *
 * Run: php tests/test-track-code.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
if (!defined('ARRAY_A')) define('ARRAY_A', 'ARRAY_A');
class WP_Error {}
function is_wp_error($v) { return $v instanceof WP_Error; }
function wp_date($f) { return $f === 'ymd' ? '261225' : gmdate($f); }
function get_locale_script_chars_efb() { return $GLOBALS['chars']; }
$root = dirname(__DIR__);
if (!is_file($root . '/includes/class-Emsfb-track-code.php')) { t('includes/class-Emsfb-track-code.php exists', false, true); echo "\nRESULTS: {$passed} passed, {$failed} failed\n"; exit(1); }
require $root . '/includes/class-Emsfb-track-code.php';
require $root . '/includes/class-Emsfb-install.php';
use Emsfb\Track_Code;
use Emsfb\Install;

/* ---------------------------------------------------------------- 1. styles */
$fa = array('alpha' => preg_split('//u', 'ابپتثجچحخدذرزژسشصضطظعغفقکگلمنوهی', -1, PREG_SPLIT_NO_EMPTY), 'digits' => preg_split('//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY));
$ru = array('alpha' => preg_split('//u', 'АБВГДЕЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ', -1, PREG_SPLIT_NO_EMPTY), 'digits' => null);
$en = '[A-HJ-NP-Z2-9]'; $faa = '[ابپتثجچحخدذرزژسشصضطظعغفقکگلمنوهی]'; $fad = '[۰-۹]'; $rua = '[А-Я]';
$shape = array(
	array(null, 'date_en_mix', "/^261225{$en}{8}\$/u"),
	array(null, 'date_num', '/^261225-\d{10}$/'),
	array(null, 'unique_num', '/^261225\d{9}$/'),
	array(null, 'date_local_mix', "/^261225{$en}{8}\$/u"),
	array(null, 'date_local_alpha', '/^261225[A-HJ-NP-Z]{8}$/'),
	array(null, 'date_local_num', '/^261225-\d{10}$/'),
	array(null, 'local_mix', "/^{$en}{12}\$/u"),
	array($fa, 'date_local_mix', "/^۲۶۱۲۲۵(?:{$faa}|{$fad}){8}\$/u"),
	array($fa, 'date_local_alpha', "/^261225{$faa}{8}\$/u"),
	array($fa, 'date_local_num', "/^۲۶۱۲۲۵-{$fad}{10}\$/u"),
	array($fa, 'local_mix', "/^(?:{$faa}|{$fad}){12}\$/u"),
	array($fa, 'date_en_mix', "/^261225{$en}{8}\$/u"),
	array($ru, 'date_local_mix', "/^261225(?:{$rua}|\d){8}\$/u"),
	array($ru, 'date_local_num', '/^261225-\d{10}$/'),
	array(null, 'a style of a later version', "/^261225{$en}{8}\$/u"),
);
foreach ($shape as $s) {
	$GLOBALS['chars'] = $s[0];
	$bad = array(); $seen = array(); $long = 0;
	for ($i = 0; $i < 300; $i++) {
		$c = Track_Code::compose($s[1]);
		if (!preg_match($s[2], $c)) $bad[] = $c;
		$seen[$c] = 1;
		$long = max($long, mb_strlen($c, 'UTF-8'));
	}
	t("{$s[1]}" . ($s[0] === $fa ? ' (fa)' : ($s[0] === $ru ? ' (ru)' : '')) . ': its look, 300 different codes, at most 20 characters', array(array_slice($bad, 0, 2), count($seen), $long <= Track_Code::LENGTH), array(array(), 300, true));
}
$GLOBALS['chars'] = null;
$places = array_fill(0, 10, array());
for ($i = 0; $i < 2000; $i++) foreach (str_split(substr(Track_Code::compose('date_num'), 7)) as $p => $d) $places[$p][$d] = 1;
t('numbers: every place takes every digit, the first one 0 too', array_map('count', $places), array_fill(0, 10, 10));
$rep = 0;
for ($i = 0; $i < 300; $i++) if (count(array_unique(str_split(substr(Track_Code::compose('date_en_mix'), 6)))) < 8) $rep++;
t('letters: a character may come twice (a draw, not a shuffled list)', $rep > 0, true);

/* ---------------------------------------------------------------- 2. make() */
class Code_Db {
	public $prefix = 'wp_'; public $len; public $used = array(); public $asked = 0; public $q = array(); public $cols = array(); public $refuse = '';
	function get_col_length($t, $c) { return $this->len; }
	function prepare($q, ...$a) { foreach ($a as $v) $q = preg_replace('/%s/', "'" . $v . "'", $q, 1); return $q; }
	function get_var($q) {
		if (preg_match("/^SHOW TABLES LIKE '(\w+)'/", $q, $m)) return isset($this->cols[$m[1]]) ? $m[1] : null;
		$this->asked++;
		return $this->asked <= count($this->used) ? '7' : null;
	}
	function get_results($q, $o = null) { return preg_match("/FROM `(\w+)` LIKE '(\w+)'/", $q, $m) && isset($this->cols[$m[1]][$m[2]]) ? array($this->cols[$m[1]][$m[2]]) : array(); }
	function query($q) {
		$this->q[] = $q;
		if ($this->refuse !== '' && strpos($q, $this->refuse) !== false) return false;
		if (preg_match('/ALTER TABLE `(\w+)` MODIFY `(\w+)` (varchar\(\d+\))/', $q, $m)) $this->cols[$m[1]][$m[2]]['Type'] = $m[3];
		return 0;
	}
}
$lens = array();
foreach (array('date_en_mix', 'date_num', 'unique_num', 'date_local_mix', 'date_local_alpha', 'date_local_num', 'local_mix') as $s) {
	foreach (array(array('type' => 'char', 'length' => 20), false, array('type' => 'char', 'length' => 12), new WP_Error()) as $i => $len) {
		$GLOBALS['wpdb'] = $db = new Code_Db(); $db->len = $len;
		$lens[$i][] = strlen(Track_Code::make($s));
	}
}
t('make(): the column takes 20', $lens[0], array(14, 17, 15, 14, 14, 17, 12));
t('make(): a database without a length (SQLite)', $lens[1], $lens[0]);
t('make(): the column still takes 12: no code is longer', $lens[2], array_fill(0, 7, 12));
t('make(): the length cannot be read: 12', $lens[3], array_fill(0, 7, 12));
$GLOBALS['wpdb'] = $db = new Code_Db(); $db->len = false; $db->used = array(1, 2);
Track_Code::make('date_num');
t('make(): a code in use is drawn again', $db->asked, 3);
$GLOBALS['wpdb'] = $db = new Code_Db(); $db->len = array('type' => 'char', 'length' => 12); $db->used = range(1, 9);
Track_Code::make('date_num');
t('... until a free one is found, also on a busy day with the shorter column', $db->asked, 10);

/* ---------------------------------------------------------------- 3. the columns */
$cols = function ($tc, $track, $coll = 'utf8mb4_unicode_ci') { return array('wp_emsfb_stts_' => array('tc' => array('Type' => $tc, 'Collation' => $coll)), 'wp_emsfb_msg_' => array('track' => array('Type' => $track, 'Collation' => $coll))); };
$GLOBALS['wpdb'] = $db = new Code_Db(); $db->cols = $cols('varchar(12)', 'varchar(12)', 'utf8mb4_unicode_520_ci');
t('upgrade: tc, then track', Install::upgrade_code_columns(), array('emsfb_stts_: MODIFY tc', 'emsfb_msg_: MODIFY track'));
t('... with the collation the column has', $db->q[1], 'ALTER TABLE `wp_emsfb_msg_` MODIFY `track` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL');
$db->q = array();
t('... once', array(Install::upgrade_code_columns(), $db->q), array(array(), array()));
$GLOBALS['wpdb'] = $db = new Code_Db(); $db->cols = $cols('varchar(12)', 'varchar(12)'); $db->refuse = '`tc`';
t('tc refused: track waits (its codes stay as long as before)', array(Install::upgrade_code_columns(), $db->cols['wp_emsfb_msg_']['track']['Type']), array(array(), 'varchar(12)'));
$GLOBALS['wpdb'] = $db = new Code_Db(); $db->cols = $cols('varchar(64)', 'varchar(191)');
t('a longer column is left alone', array(Install::upgrade_code_columns(), $db->q), array(array(), array()));
$src = file_get_contents($root . '/includes/class-Emsfb-install.php');
t('a new site gets 20', array(strpos($src, '`track` varchar(20)') !== false, strpos($src, '`tc` varchar(20)') !== false, strpos($src, 'varchar(12)')), array(true, true, false));
t('upgrade_schema() runs it before the session table\'s early return', strpos($src, 'self::upgrade_code_columns()') !== false && strpos($src, 'self::upgrade_code_columns()') < strpos($src, "\$table   = \$wpdb->prefix . 'emsfb_stts_';"), true);
t('EMSFB_DB_VERSION is 1.15 or later', (bool) preg_match('/define\("EMSFB_DB_VERSION",\s*\'1\.(1[5-9]|[2-9]\d)\'\)/', file_get_contents($root . '/emsfb.php')), true);
$pub = file_get_contents($root . '/includes/class-Emsfb-public.php');
t('the submit takes its codes here', array(strpos($pub, 'return \\Emsfb\\Track_Code::make($style);') !== false, strpos($pub, 'function generate_track_code_efb') !== false), array(true, true));

/* ---------------------------------------------------------------- 4. the example in Settings */
$js = file_get_contents($root . '/includes/admin/assets/js/list_form-efb.js');
$i = strpos($js, 'function efb_generate_track_preview(');
$f = substr($js, $i, strpos($js, "\n}\n", $i) + 3 - $i);
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
	foreach (array('en' => array('', ''), 'fa' => array('ابپتثج', '۰۱۲۳۴۵۶۷۸۹')) as $loc => $lc) {
		$file = tempnam(sys_get_temp_dir(), 'efb-js-');
		file_put_contents($file, 'const efb_var=' . json_encode(array('text' => array('trackCodeLocalChars' => $lc[0], 'trackCodeLocalDigits' => $lc[1]))) . ";\n{$f}\nconsole.log(['date_en_mix','date_num','unique_num','date_local_mix','date_local_alpha','date_local_num','local_mix'].map(s=>[...efb_generate_track_preview(s)].length).join(','));");
		t("example ({$loc}): the lengths of real codes", trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file))), '14,17,15,14,14,17,12');
		@unlink($file);
	}
} else {
	echo "[SKIP] node is missing: the example in Settings not run\n";
}

$css = file_get_contents($root . '/includes/admin/assets/css/response-viewer-efb.css');
t('a code that does not fit beside its label on a phone goes under it', (bool) preg_match('/\.efb-msg-meta-item \{[^}]*flex-wrap: wrap;[^}]*max-width: 100%;/', $css), true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
