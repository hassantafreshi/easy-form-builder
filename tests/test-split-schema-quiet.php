<?php
/**
 * SPLIT-G: after Easy Form Builder Data Tools' "Remove" (or a manual DROP) while core stays active, core puts its tables
 * back the WordPress way once (Install::install(), then the upgrade steps), with the database errors of the check
 * suppressed, instead of "table doesn't exist" on every request; the check costs one SHOW TABLES per table at most every
 * 12 hours (5 minutes while something was missing). The method is lifted from includes/class-Emsfb.php.
 *
 * Run: php tests/test-split-schema-quiet.php
 */
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n"; $failed++;
}
define('MINUTE_IN_SECONDS', 60); define('HOUR_IN_SECONDS', 3600);
$GLOBALS['tr'] = array(); $GLOBALS['opt'] = array('Emsfb_db_version' => '1.11');
function get_transient($k) { return isset($GLOBALS['tr'][$k]) ? $GLOBALS['tr'][$k][0] : false; }
function set_transient($k, $v, $ttl = 0) { $GLOBALS['tr'][$k] = array($v, $ttl); return true; }
function delete_transient($k) { unset($GLOBALS['tr'][$k]); return true; }
function delete_option($k) { unset($GLOBALS['opt'][$k]); return true; }
class Split_Fake_Wpdb {
	public $prefix = 'wp_'; public $tables = array(); public $shows = 0; public $suppressed = array();
	public function suppress_errors($on = true) { $was = end($this->suppressed) ?: false; $this->suppressed[] = $on; return $was; }
	public function prepare($q, $a) { return str_replace('%s', $a, $q); }
	public function get_var($q) { $this->shows++; $name = substr($q, strlen('SHOW TABLES LIKE ')); return in_array($name, $this->tables, true) ? $name : null; }
	public function get_results($q) { $this->shows++; return strpos($q, 'SHOW COLUMNS FROM') === 0 && in_array('wp_emsfb_form', $this->tables, true) ? array((object) array('Field' => 'status')) : array(); }
}
$GLOBALS['wpdb'] = new Split_Fake_Wpdb();
$all = array('wp_emsfb_form', 'wp_emsfb_msg_', 'wp_emsfb_rsp_', 'wp_emsfb_stts_', 'wp_emsfb_setting');
eval('namespace Emsfb; class Install { public static $runs = 0; public static function install() { self::$runs++; $GLOBALS["wpdb"]->tables = ' . var_export($all, true) . '; } }');
$src = file_get_contents(__DIR__ . '/../includes/class-Emsfb.php');
preg_match('/    public (?:static )?function ensure_tables_efb\(\): void \{.*?\n    \}\n/s', $src, $m);
preg_match('/    public static function entries_table_back_efb\([^)]*\): bool \{.*?\n    \}\n/s', $src, $b);
eval('class SplitSchemaFixture { ' . ($m[0] ?? '') . ($b[0] ?? 'public static function entries_table_back_efb() { return false; }') . ' }');
$fx = new SplitSchemaFixture();

$GLOBALS['wpdb']->tables = $all;
$fx->ensure_tables_efb();
t('tables there: nothing installed, the check remembered for 12 hours', array(\Emsfb\Install::$runs, $GLOBALS['tr']['emsfb_tables_ok'][1], $GLOBALS['opt']['Emsfb_db_version']), array(0, 12 * 3600, '1.11'));
$n = $GLOBALS['wpdb']->shows;
$fx->ensure_tables_efb(); $fx->ensure_tables_efb();
t('…the next requests ask the database nothing', $GLOBALS['wpdb']->shows, $n);
// B6 (PERF-02): the same check keeps the two facts a form view asked for (statistics table, form status column).
t('…and records the facts Form_Status and Entries::bump() read instead of SHOW COLUMNS / SHOW TABLES', $GLOBALS['tr']['emsfb_tables_ok'][0], array('stats' => false, 'form_status' => true, 'entry_status' => true));
$fs = (string) file_get_contents(__DIR__ . '/../includes/class-Emsfb-form-status.php');
$en = (string) file_get_contents(__DIR__ . '/../includes/admin/class-Emsfb-entries.php');
t('Form_Status::column_ready() and Entries::bump() read emsfb_tables_ok first', array(strpos($fs, "get_transient('emsfb_tables_ok')") !== false, strpos($en, "get_transient('emsfb_tables_ok')") !== false), array(true, true));

// Data Tools' "Remove": every table dropped, core still active.
$GLOBALS['wpdb']->tables = array(); $GLOBALS['tr'] = array();
$fx->ensure_tables_efb();
t('tables removed: Install::install() once, the version forgotten so the upgrade steps run again', array(\Emsfb\Install::$runs, isset($GLOBALS['opt']['Emsfb_db_version']), count($GLOBALS['wpdb']->tables)), array(1, false, 5));
t('…the check ran with database errors suppressed, and looks again in 5 minutes', array($GLOBALS['wpdb']->suppressed[count($GLOBALS['wpdb']->suppressed) - 2], $GLOBALS['tr']['emsfb_tables_ok'][1]), array(true, 5 * 60));
$fx->ensure_tables_efb();
t('…not installed again meanwhile (no loop)', \Emsfb\Install::$runs, 1);
// Another request already rebuilding: this one waits.
$GLOBALS['wpdb']->tables = array(); $GLOBALS['tr'] = array('emsfb_schema_lock' => array(time(), 60));
$fx->ensure_tables_efb();
t('a request that finds the schema lock leaves the work to the one holding it', \Emsfb\Install::$runs, 1);
// A save that fails although the 12-hour note says "the tables are there": the entries table is looked at, put back, and the save tried again.
$GLOBALS['wpdb']->tables = $all; $GLOBALS['tr'] = array('emsfb_tables_ok' => array(1, 12 * 3600)); $runs = \Emsfb\Install::$runs;
t('a save that failed for another reason: nothing installed, the note stays', array(SplitSchemaFixture::entries_table_back_efb(), \Emsfb\Install::$runs - $runs, isset($GLOBALS['tr']['emsfb_tables_ok'])), array(false, 0, true));
$GLOBALS['wpdb']->tables = array('wp_emsfb_form');
t('the entries table is gone inside the 12 hours: put back at once', array(SplitSchemaFixture::entries_table_back_efb(), \Emsfb\Install::$runs - $runs, in_array('wp_emsfb_msg_', $GLOBALS['wpdb']->tables, true)), array(true, 1, true));
$GLOBALS['wpdb']->tables = array(); $GLOBALS['tr'] = array('emsfb_schema_lock' => array(time(), 60));
t('…another request is putting it back: this one says so', array(SplitSchemaFixture::entries_table_back_efb(), \Emsfb\Install::$runs - $runs), array(false, 1));
// A form that cannot be stored: the same, for the forms table (Create::insert_db()).
$GLOBALS['wpdb']->tables = array('wp_emsfb_msg_'); $GLOBALS['tr'] = array();
t('the forms table is gone: put back for the form being saved', array(SplitSchemaFixture::entries_table_back_efb('emsfb_form'), in_array('wp_emsfb_form', $GLOBALS['wpdb']->tables, true)), array(true, true));
t('insert_db() asks for it and tries once more', preg_match('/false === \$r [^\n]+entries_table_back_efb\(.emsfb_form.\)\) \$r = \$this->db->insert\(/', (string) file_get_contents(__DIR__ . '/../includes/admin/class-Emsfb-create.php')), 1);
$pb = (string) file_get_contents(__DIR__ . '/../includes/class-Emsfb-public.php');
t('insert_message_db() keeps the error, tries once more, then without uid, and only then gives the places and codes back', preg_match('/\$err_efb = [^\n]+\n[^\n]+entries_table_back_efb\(\)\) \$inserted = [^\n]+\n\s*if \(\$inserted === false && stripos\(\$err_efb, .uid.\).*?storage_failed/s', $pb), 1);
t('maybe_upgrade_schema_efb() runs the check first', strpos($src, "public function maybe_upgrade_schema_efb(): void {\n        // SPLIT-G") !== false && strpos($src, 'self::ensure_tables_efb();') !== false, true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
