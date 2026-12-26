<?php
/**
 * QA r21 O3 (r20 critic, item 7): the notice about notifications that could not be delivered, or that wait for more
 * than an hour, counted at most 50 (the size of the list it reads). It now says how many there are. The list still
 * holds 50 at most; the count is asked only when that list is full, and only from the index (state, next_at): 22-31 ms
 * on 100,000 rows (MariaDB 10.11, 4 KB messages) where a count with the list's own condition took 1.3 to 3.6 s.
 *
 * Run: php tests/test-notify-count-r21.php   (needs pdo_sqlite: the notice's own queries on a small table)
 */
if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) { echo "[SKIP] pdo_sqlite is not here\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
define('ABSPATH', __DIR__ . '/');
define('EMSFB_PLUGIN_DIRECTORY', dirname(__DIR__) . '/');
define('EMSFB_PLUGIN_VERSION', '4.4.0');
define('MINUTE_IN_SECONDS', 60); define('HOUR_IN_SECONDS', 3600); define('DAY_IN_SECONDS', 86400);
if (!defined('ARRAY_A')) define('ARRAY_A', 'ARRAY_A');
$GLOBALS['efb_loc'] = 'en_US';
$GLOBALS['efb_po'] = array();
preg_match_all('/\nmsgid "((?:[^"\\\\]|\\\\.)*)"\n(?:msgid_plural "(?:[^"\\\\]|\\\\.)*"\n)?msgstr(?:\[0\])? "((?:[^"\\\\]|\\\\.)*)"/', file_get_contents(dirname(__DIR__) . '/languages/easy-form-builder-fa_IR.po'), $mm, PREG_SET_ORDER);
foreach ($mm as $m) if ($m[2] !== '') $GLOBALS['efb_po'][stripcslashes($m[1])] = stripcslashes($m[2]);
function determine_locale() { return $GLOBALS['efb_loc']; }
function get_locale() { return $GLOBALS['efb_loc']; }
function get_user_locale() { return $GLOBALS['efb_loc']; }
function __($t, $d = 'default') { return $GLOBALS['efb_loc'] === 'fa_IR' && $d !== 'default' && isset($GLOBALS['efb_po'][$t]) ? $GLOBALS['efb_po'][$t] : $t; }
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); }
function _n($s, $p, $n, $d = 'default') { return __((int) $n === 1 ? $s : $p, $d); }
function number_format_i18n($n) { return number_format((float) $n); }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); }
function esc_attr($t) { return esc_html($t); }
function esc_js($t) { return addcslashes((string) $t, "'\\\n"); }
function esc_url($u) { return $u; }
function esc_url_raw($u) { return $u; }
function get_option($k, $d = false) { return $k === 'emsfb_notify_q_db' ? '1' : $d; }
function update_option($k, $v, $a = null) { return true; }
function get_transient($k) { return false; }
function apply_filters($h, $v) { return $v; }
function current_user_can($c) { return true; }
function get_current_user_id() { return 1; }
function wp_create_nonce($a = -1) { return 'nonce'; }
function wp_json_encode($d, $o = 0) { return json_encode($d, $o); }
function admin_url($p = '') { return 'https://example.test/wp-admin/' . $p; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function wp_next_scheduled($h) { return 1; }
function wp_print_inline_script_tag($js) { echo '<script>' . $js . '</script>'; }
function wp_strip_all_tags($t) { return strip_tags((string) $t); }
function get_setting_Emsfb($m = 'decoded') { return (object) array(); }
class Efb_R21_Text { public function text_efb($keys) { return array(); } }
function get_efbFunction() { require_once dirname(__DIR__) . '/includes/functions.php'; return new Efb_R21_Text(); }
/** $wpdb over a small SQLite table: the plugin's own SQL runs; every query is kept. */
class Efb_R21_Wpdb {
	public $prefix = 'wp_', $log = array(), $pdo;
	public function __construct() {
		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec("CREATE TABLE wp_emsfb_notify_q (id INTEGER PRIMARY KEY, form_id INT, track TEXT, channel TEXT, dest TEXT, idem TEXT, payload TEXT, state TEXT, attempts INT, next_at INT, created INT, updated INT, last_error TEXT)");
		$this->pdo->exec("CREATE TABLE wp_emsfb_form (form_id INTEGER PRIMARY KEY, form_name TEXT, form_type TEXT)");
		$this->pdo->exec("INSERT INTO wp_emsfb_form VALUES (5, 'Contact', 'form')");
	}
	public function prepare($q, ...$a) { return vsprintf(str_replace(array('%s', '%i'), array("'%s'", '`%s`'), $q), $a); }
	private function run($q) { $this->log[] = $q; $s = $this->pdo->query($q); return $s ? $s->fetchAll(PDO::FETCH_ASSOC) : array(); }
	public function get_results($q, $o = null) { return $this->run($q); }
	public function get_row($q, $o = null) { $r = $this->run($q); return $r ? (object) $r[0] : null; }
	public function get_var($q) { $r = $this->run($q); return $r ? reset($r[0]) : null; }
	public function rows($n, $state, $next, $upd, $ch = 'email') {
		$s = $this->pdo->prepare("INSERT INTO wp_emsfb_notify_q (form_id, track, channel, dest, state, attempts, next_at, created, updated) VALUES (5, 'T', ?, 'owner@example.test', ?, 4, ?, 1, ?)");
		$this->pdo->beginTransaction(); for ($i = 0; $i < $n; $i++) $s->execute(array($ch, $state, $next, $upd)); $this->pdo->commit();
	}
	public function clear() { $this->pdo->exec('DELETE FROM wp_emsfb_notify_q'); $this->log = array(); }
	public function counts() { return count(array_filter($this->log, function ($q) { return stripos($q, 'COUNT(') !== false; })); }
}
$db = $GLOBALS['wpdb'] = new Efb_R21_Wpdb();
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/class-Emsfb-form-gate.php';
require_once dirname(__DIR__) . '/includes/class-Emsfb-notify-queue.php';

$passed = 0; $failed = 0;
function t($name, $got, $want) { global $passed, $failed; if ($got === $want) { $passed++; echo "[PASS] $name\n"; return; } $failed++; echo "[FAIL] $name\n   expected " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n   got      " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n"; }
/** The notice: its paragraphs as text, its items, the late count it carries. */
$notice = function ($loc = 'en_US') use ($db) {
	$GLOBALS['efb_loc'] = $loc; $db->log = array(); ob_start(); \Emsfb\Notify_Queue::render_notice(); $h = ob_get_clean();
	preg_match_all('~<p style="unicode-bidi:plaintext"[^>]*>(.*?)</p>~s', $h, $m); preg_match('~data-efb-nq-late="(\d+)"~', $h, $l);
	return array('p' => array_map(function ($x) { return trim(strip_tags($x)); }, $m[1]), 'li' => substr_count($h, '<li'), 'late' => isset($l[1]) ? (int) $l[1] : null, 'html' => $h);
};
$first = function ($s) { return preg_match('/^[\d,]+/', $s, $m) ? $m[0] : $s; };
$now = time(); $old = $now - 2 * 3600;

t('nothing waits: no notice', $notice()['html'], '');
$db->rows(3, 'failed', $old, $old); $r = $notice();
t('3 failed: 3, and no count is asked', array($first($r['p'][0]), $r['li'], $db->counts()), array('3', 3, 0));
$db->rows(46, 'failed', $old, $old); $r = $notice();
t('49 failed: 49, and no count is asked', array($first($r['p'][0]), $db->counts()), array('49', 0));
$db->rows(1, 'failed', $old, $old); $r = $notice();
t('exactly 50 failed: 50', array($first($r['p'][0]), $r['li']), array('50', 5));
$db->rows(1184, 'failed', $old, $old); $db->rows(7, 'done', $old, $old); $db->rows(9, 'dismissed', $old, $old); $db->rows(4, 'queued', $now + 60, $now); $r = $notice();
t('1,234 failed (beside delivered, dismissed and waiting ones): 1,234, one count', array($first($r['p'][0]), count($r['p']), $r['li'], $db->counts()), array('1,234', 1, 5, 1));
t('the whole sentence stays as it was', $r['p'][0], '1,234 notifications could not be delivered, even after several tries. The entries are saved; you can try again or contact the people yourself.');
$fa = $notice('fa_IR');
t('fa: the page\'s digits and thousands separator', strpos($fa['p'][0], ': ۱٬۲۳۴.') !== false, true);
$n = function ($loc, $x) { $GLOBALS['efb_loc'] = $loc; return emsfb_notice_count_efb($x) . ' ' . \Emsfb\Form_Gate::fmt_number($x); };
t('a count in fa, ar, en, de: digits and separator of the page', array($n('fa_IR', 5000), $n('ar', 1234567), $n('fa_IR', 999), $n('en_US', 5000), $n('de_DE', 5000)), array('۵٬۰۰۰ ۵٬۰۰۰', '١٬٢٣٤٬٥٦٧ ١٬٢٣٤٬٥٦٧', '۹۹۹ ۹۹۹', '5,000 5,000', '5,000 5,000'));
t('a count in an English sentence on a Persian screen stays 5,000', (function () { $GLOBALS['efb_loc'] = 'fa_IR'; return emsfb_notice_count_efb(5000, false); })(), '5,000');

$db->clear(); $db->rows(300, 'queued', $old, $old); $db->rows(20, 'sending', $old - 600, $old); $db->rows(40, 'queued', $now - 60, $now); $db->rows(6, 'sending', $now + 300, $now); $r = $notice();
t('320 late (300 waiting, 20 cut off; not the 46 that are on time): 320', array($first($r['p'][0]), $r['late'], $r['li'], $db->counts()), array('320', 320, 5, 1));
$db->rows(75, 'failed', $old, $old); $r = $notice();
t('failed and late together: each its own number', array($first($r['p'][0]), $first($r['p'][1]), $r['late'], $db->counts()), array('75', '320', 320, 2));
$db->clear(); $db->rows(12, 'queued', $old, $old); $r = $notice();
t('12 late: 12, and no count is asked', array($first($r['p'][0]), $r['late'], $db->counts()), array('12', 12, 0));

// a site whose database does not answer the count: what the list holds, never less
$db->clear(); $db->rows(80, 'failed', $old, $old);
class Efb_R21_NoCount extends Efb_R21_Wpdb { public function get_var($q) { return null; } }
$n = new Efb_R21_NoCount(); $n->pdo = $db->pdo; $GLOBALS['wpdb'] = $n; $db = $n;
ob_start(); $GLOBALS['efb_loc'] = 'en_US'; \Emsfb\Notify_Queue::render_notice(); $h = ob_get_clean();
t('no answer to the count: the 50 of the list', (bool) preg_match('/>50 notifications could not/', $h), true);
// the count reads the index only: no column beside state and next_at (updated is not in it: 1.3 s on 100,000 rows)
$src = file_get_contents(dirname(__DIR__) . '/includes/class-Emsfb-notify-queue.php');
preg_match('/SELECT COUNT\(\*\) FROM [^;]*/', $src, $m);
t('the count reads only what the index (state, next_at) holds', array((bool) $m, (bool) preg_match('/updated|payload|channel/', $m[0] ?? 'x updated')), array(true, false));

echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
