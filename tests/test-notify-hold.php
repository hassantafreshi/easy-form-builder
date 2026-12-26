<?php
/**
 * Release 4.4.0 (decision 23): an entry sent while an update has taken the add-ons' files away (until they are
 * downloaded again) keeps its SMS, Telegram message and Google Sheets row: they wait in the notification queue's table
 * and go out once when the add-on is back (includes/class-Emsfb-notify-hold.php). The real classes on an in-memory
 * SQLite table; the calls in core that hand the sends over are read from the source.
 *
 * Run: php tests/test-notify-hold.php
 */
if (!extension_loaded('pdo_sqlite')) { echo "[SKIP] pdo_sqlite\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
define('ARRAY_A', 'ARRAY_A');
define('EMSFB_PLUGIN_DIRECTORY', sys_get_temp_dir() . '/efb-hold-' . getmypid());
$root = dirname(__DIR__);
$passed = 0; $failed = 0;
function t($name, $actual, $expected = true) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . json_encode($expected) . ', got ' . substr((string) json_encode($actual), 0, 500) . "\n"; $failed++;
}
$GLOBALS['F'] = array(); $GLOBALS['O'] = array('emsfb_notify_q_db' => '1'); $GLOBALS['cron'] = array(); $GLOBALS['sent'] = array();
function add_filter($h, $cb, $p = 10, $n = 1) { $GLOBALS['F'][$h][] = array($cb, $n); return true; }
function add_action($h, $cb, $p = 10, $n = 1) { return add_filter($h, $cb, $p, $n); }
function has_action($h) { return !empty($GLOBALS['F'][$h]); }
function apply_filters($h, $v, ...$a) { foreach ($GLOBALS['F'][$h] ?? array() as $f) $v = call_user_func_array($f[0], array_slice(array_merge(array($v), $a), 0, max(1, $f[1]))); return $v; }
function do_action($h, ...$a) { foreach ($GLOBALS['F'][$h] ?? array() as $f) call_user_func_array($f[0], $a); }
function get_option($k, $d = false) { return $GLOBALS['O'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['O'][$k] = $v; return true; }
function is_admin() { return false; }
function wp_json_encode($v) { return json_encode($v); }
function wp_using_ext_object_cache() { return true; }
function wp_next_scheduled($h) { return $GLOBALS['cron'][$h] ?? false; }
function wp_unschedule_event($at, $h) { unset($GLOBALS['cron'][$h]); return true; }
function wp_schedule_single_event($at, $h) { $GLOBALS['cron'][$h] = $at; return true; }
function emsfb_json_normalize_efb($raw) { return (string) $raw; }
function emsfb_json_decode_efb($raw, $assoc = false) { return json_decode((string) $raw, $assoc); }
function get_setting_Emsfb($m = 'decoded') { return (object) $GLOBALS['S']; }
class EfbHoldFn { public function sms_ready_for_send_efb(...$a) { $GLOBALS['sent'][] = array('sms', $a[5], $a[1]); return true; } }
function get_efbFunction() { static $f; return $f = $f ?: new EfbHoldFn(); }

class EfbHoldDb {
	public $prefix = 'wp_'; public $insert_id = 0; public $pdo;
	public function __construct() { $this->pdo = new PDO('sqlite::memory:'); $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
	public function prepare($q, ...$a) { if (isset($a[0]) && is_array($a[0])) $a = $a[0]; return preg_replace_callback('/%[dsi]/', function ($m) use (&$a) { $v = array_shift($a); return $m[0] === '%d' ? (string) (int) $v : ($m[0] === '%i' ? '`' . $v . '`' : $this->pdo->quote((string) $v)); }, $q); }
	public function insert($t, $d) { $s = $this->pdo->prepare("INSERT INTO $t (" . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')'); $ok = $s->execute(array_values($d)); $this->insert_id = (int) $this->pdo->lastInsertId(); return $ok ? 1 : false; }
	public function query($q) { return $this->pdo->exec($q); }
	public function get_results($q, $o = null) { return $this->pdo->query($q)->fetchAll(PDO::FETCH_ASSOC); }
	public function get_row($q, $o = null) { return $this->get_results($q)[0] ?? null; }
	public function get_col($q) { return $this->pdo->query($q)->fetchAll(PDO::FETCH_COLUMN); }
	public function get_var($q) { $r = $this->pdo->query($q)->fetchColumn(); return $r === false ? null : $r; }
}
$GLOBALS['wpdb'] = $wpdb = new EfbHoldDb();
$wpdb->query("CREATE TABLE wp_emsfb_notify_q (id INTEGER PRIMARY KEY, form_id INT, track TEXT DEFAULT '', channel TEXT, dest TEXT, idem TEXT, payload TEXT, state TEXT, attempts INT, next_at INT, created INT, updated INT, last_error TEXT DEFAULT '')");
$wpdb->query('CREATE TABLE wp_emsfb_msg_ (msg_id INTEGER PRIMARY KEY, track TEXT)');
$wpdb->query('CREATE TABLE wp_emsfb_form (form_id INT, form_structer TEXT)');
$form = array(array('type' => 'form', 'telegramnoti' => 1, 'smsnoti' => 1), array('id_' => 'a1', 'type' => 'text', 'name' => 'Name'));
$wpdb->insert('wp_emsfb_form', array('form_id' => 7, 'form_structer' => json_encode($form)));
foreach (array('T1', 'T2', 'T3') as $k) $wpdb->insert('wp_emsfb_msg_', array('track' => $k));

$src = array('hold' => $root . '/includes/class-Emsfb-notify-hold.php', 'public' => $root . '/includes/class-Emsfb-public.php', 'functions' => $root . '/includes/functions.php');
t('core hands Telegram and Google Sheets sends over', (bool) preg_match('/Notify_Hold::hold\(\$ch, \$context\)/', (string) file_get_contents($src['public'])));
t('and an SMS whose add-on files are gone', (bool) preg_match('/!file_exists\(\$path\)\)\{\s*if \(class_exists\([^\n]*Notify_Hold::hold\(\'sms\'/', (string) file_get_contents($src['functions'])));
if (!is_file($src['hold'])) { t('includes/class-Emsfb-notify-hold.php exists', false); echo "\nRESULTS: {$passed} passed, {$failed} failed\n"; exit(1); }
require_once $root . '/includes/class-Emsfb-spam.php';
require_once $root . '/includes/class-Emsfb-notify-queue.php';
\Emsfb\Notify_Queue::register();
use Emsfb\Notify_Hold as H;
use Emsfb\Notify_Queue as Q;
Q::$now = 1000000;
$ctx = function ($track, $type = 'form_submit') use ($form) { $v = array(array('id_' => 'a1', 'type' => 'text', 'value' => 'Ann')); return array('track_code' => $track, 'form_id' => 7, 'page_url' => 'https://site.test/p/', 'event_type' => $type, 'submitted_values' => $v, 'form_fields' => $form, 'enriched_submitted_values' => $v, 'submitted_values_raw' => $v, 'integration_values' => $v); };
$sms = function ($track) { return array(7, array(array('+100'), array('+200')), 'https://site.test/p/', 'fform', 'wpsms', $track); };
$waiting = function () use ($wpdb) { return (int) $wpdb->get_var("SELECT COUNT(*) FROM wp_emsfb_notify_q WHERE state = 'addon'"); };

$GLOBALS['S'] = array('AdnTLG' => 1, 'AdnGoS' => 1, 'AdnSS' => 0);
$GLOBALS['O'] += array('emsfb_addon_AdnTLG' => 1, 'emsfb_addon_AdnGoS' => 1, 'emsfb_addon_AdnSS' => 1, 'emsfb_telegram_enabled' => '0', 'emsfb_googlesheet_form_bindings' => array(7 => array('enabled' => 0)));
H::hold('telegram', $ctx('T1')); H::hold('googlesheet', $ctx('T1')); H::hold('sms', $sms('T1'));
t('nothing waits for an add-on that is off, or that the form does not use', $waiting(), 0);
$GLOBALS['S']['AdnSS'] = 1;
$GLOBALS['O']['emsfb_telegram_enabled'] = '1';
$GLOBALS['O']['emsfb_googlesheet_form_bindings'] = array(7 => array('enabled' => 1));
foreach (array('T1', 'T2') as $k) { H::hold('telegram', $ctx($k)); H::hold('googlesheet', $ctx($k)); H::hold('sms', $sms($k)); }
t('two entries: six sends wait', $waiting(), 6);
t('the form structure is not copied into the row', strpos(implode('', $wpdb->get_col('SELECT payload FROM wp_emsfb_notify_q')), 'telegramnoti') === false);
t('the queue looks again within a minute', $GLOBALS['cron'][Q::HOOK] ?? 0, 1000060);
unset($GLOBALS['cron'][Q::HOOK]);
Q::$now += 60; do_action(Q::HOOK);
t('still away: they wait, nothing is sent', array($waiting(), $GLOBALS['sent']), array(6, array()));
t('and the next look is planned', $GLOBALS['cron'][Q::HOOK] ?? 0, 1000120);
Q::$now += 4000;
t('they are no late or failed notification for the owner\'s notice', array(count(Q::overdue()), count(Q::failed()), Q::retry_overdue(), Q::retry_failed(false)), array(0, 0, 0, 0));

add_action('efb_3rd_party_telegram_notify', function ($c) { $GLOBALS['sent'][] = array('telegram', $c['track_code'], $c['submitted_values'][0]['value'], $c['form_fields'][0]['telegramnoti']); });
add_action('efb_3rd_party_google_sheet_sync', function ($c) { $GLOBALS['sent'][] = array('googlesheet', $c['track_code'], $c['integration_values'][0]['value']); if ($c['track_code'] === 'T1') throw new Exception('x'); });
$wpdb->query("DELETE FROM wp_emsfb_msg_ WHERE track = 'T2'");
do_action(Q::HOOK);
t('Telegram and Google Sheets are back: each gets the entry once, a deleted entry is not told, an error stops nothing', $GLOBALS['sent'], array(array('telegram', 'T1', 'Ann', 1), array('googlesheet', 'T1', 'Ann')));
t('the SMS wait on', $waiting(), 2);
$wpdb->insert('wp_emsfb_msg_', array('track' => 'T2'));
$GLOBALS['sent'] = array();
mkdir(EMSFB_PLUGIN_DIRECTORY . '/vendor/smssended', 0700, true); touch(EMSFB_PLUGIN_DIRECTORY . '/vendor/smssended/smsefb.php');
do_action(Q::HOOK); do_action(Q::HOOK); do_action('emsfb_daily_maintenance');
t('the SMS add-on is back: each SMS once, however often the queue runs', $GLOBALS['sent'], array(array('sms', 'T1', array(array('+100'), array('+200'))), array('sms', 'T2', array(array('+100'), array('+200')))));
t('nothing waits any more', $waiting(), 0);
H::hold('telegram', $ctx('T3')); H::hold('sms', $sms('T3'));
t('with the add-ons there nothing is kept back', $waiting(), 0);
unlink(EMSFB_PLUGIN_DIRECTORY . '/vendor/smssended/smsefb.php'); rmdir(EMSFB_PLUGIN_DIRECTORY . '/vendor/smssended'); rmdir(EMSFB_PLUGIN_DIRECTORY . '/vendor'); rmdir(EMSFB_PLUGIN_DIRECTORY);
H::hold('sms', $sms('T3'));
Q::$now += 31 * DAY_IN_SECONDS; do_action(Q::HOOK);
t('an add-on that never comes back: forgotten after 30 days', $waiting(), 0);

/* A Telegram message goes out once, whatever else the request does with the add-on (its class adds its listener when it is created). */
$GLOBALS['F']['efb_3rd_party_telegram_notify'] = array();
$GLOBALS['sent'] = array();
Q::$now = 5000000;
H::hold('telegram', $ctx('T3'));
$tg = EMSFB_PLUGIN_DIRECTORY . '/vendor/telegram';
mkdir($tg, 0700, true);
file_put_contents($tg . '/telegram-new-efb.php', '<?php namespace Emsfb;
class telegramsendefb {
	public function __construct() { \add_action("efb_3rd_party_telegram_notify", array($this, "told"), 10, 1); }
	public function told($c) { $GLOBALS["sent"][] = array("telegram", $c["track_code"]); }
	public function get_telegram_contact_efb($id) { return (object) array("id" => 1, "new_message_noti_user" => "m" . $id, "bot_token" => "", "admin_chat_ids" => ""); }
	public function add_telegram_contact_efb() { return 1; }
}
if (!defined("EMSFB_TELEGRAM_SEND_LOADED")) { define("EMSFB_TELEGRAM_SEND_LOADED", true); $GLOBALS["emsfb_telegram_sender"] = new telegramsendefb(); }');
require_once $root . '/includes/class-Emsfb-form-package.php';
$got = array();
foreach (array(7, 8, 9, 10) as $id) { // the move of older payment forms, in the same WP-Cron run
	$got[] = \Emsfb\Form_Package::fill_contacts(array(array('type' => 'payment', 'telegramnoti' => 1)), $id)[0]['telegram_msg_new_noti'] ?? '';
	\Emsfb\Form_Package::duplicate_extras($id, $id + 10);
}
do_action(Q::HOOK); do_action(Q::HOOK);
t('forms were moved in the same request: the texts come from the add-on, the message goes out once', array($got, $GLOBALS['sent'], $waiting()), array(array('m7', 'm8', 'm9', 'm10'), array(array('telegram', 'T3')), 0));
$GLOBALS['sent'] = array();
do_action('efb_3rd_party_telegram_notify', $ctx('T3'));
t('… and so does the message of the next entry', count($GLOBALS['sent']), 1);

/* A send waits only while an update has taken the add-on away: one that is there and cannot run keeps nothing back, and the owner is told. */
$GLOBALS['F']['efb_3rd_party_telegram_notify'] = array();
$GLOBALS['efb_bad'] = array('AdnGoS');
function emsfb_is_addon_compatible_efb($c) { return !in_array($c, $GLOBALS['efb_bad'] ?? array(), true); }
function emsfb_get_addon_unavailable_message_efb($c) { return $c . ' cannot run <b>here</b>.'; }
function current_user_can($c) { return $GLOBALS['efb_can'] ?? true; }
function esc_html__($s, $d = '') { return $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_url($s) { return $s; }
function admin_url($s = '') { return 'https://site.test/wp-admin/' . $s; }
$GLOBALS['F']['efb_3rd_party_google_sheet_sync'] = array();
$told = function () { if (!method_exists('\Emsfb\Notify_Hold', 'notice')) return ''; ob_start(); H::notice(); return (string) ob_get_clean(); };
Q::$now += 10;
H::hold('googlesheet', $ctx('T1'));
t('an add-on that this server cannot run: its sends do not wait', $waiting(), 0);
H::hold('telegram', $ctx('T1'));
t('its files came back while this request ran: the send waits', $waiting(), 1);
$_SERVER['REQUEST_TIME'] = time() + 3600;
H::hold('telegram', $ctx('T2'));
t('its files are there for an hour and it does not run: the send does not wait, what waited stays', $waiting(), 1);
$h = $told();
t('the owner is told, once for each add-on, with the reason and where to go', array(substr_count($h, 'cannot run'), substr_count($h, 'AdnTLG'), substr_count($h, 'AdnGoS'), strpos($h, '<b>here') === false, substr_count($h, 'page=Emsfb_addon')), array(2, 1, 1, true, 1));
$_GET['page'] = 'Emsfb_addon';
t('the Add-ons screen names the server\'s missing PHP functions itself', array(substr_count($told(), 'AdnGoS'), substr_count($told(), 'AdnTLG')), array(0, 1));
unset($_GET['page']); $GLOBALS['efb_can'] = false;
t('nobody else sees it', $told(), '');
$GLOBALS['efb_can'] = true; $GLOBALS['efb_bad'] = array(); $GLOBALS['S']['AdnTLG'] = 0;
rename($tg, $tg . '-away');
H::hold('googlesheet', $ctx('T1'));
t('an update took the files away: the send waits, and this notice says nothing', array($waiting(), $told()), array(2, ''));
rename($tg . '-away', $tg); $GLOBALS['S']['AdnTLG'] = 1;
$many = array();
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/includes', FilesystemIterator::SKIP_DOTS)) as $f) {
	if (substr((string) $f, -4) !== '.php') continue;
	foreach (file((string) $f) as $n => $l) if (preg_match('/new\s+[\\\\\w]*telegramsendefb\b/', $l) && strpos($l, "\$GLOBALS['emsfb_telegram_sender'] ??") === false) $many[] = basename((string) $f) . ':' . ($n + 1);
}
t('core never makes a second sender while there is one', $many, array());
unlink($tg . '/telegram-new-efb.php'); rmdir($tg); rmdir(EMSFB_PLUGIN_DIRECTORY . '/vendor'); rmdir(EMSFB_PLUGIN_DIRECTORY);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
