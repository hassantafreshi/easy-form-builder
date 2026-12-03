<?php
/**
 * F02 phase 2 (P2-2): the server export's "Verified" column (CSV and XLSX share the rows), on the SQLite stand-in.
 *  - Entries::form_fields() marks the fields that ask for a code (vrf = sms / email); a mobile without a code and
 *    an e-mail with "type it twice" only are not marked (nothing to verify by code);
 *  - export_columns(): "<name> (verified)" right after the field's own column, for code fields only;
 *  - the cells: "Yes (YYYY-MM-DD HH:MM UTC)" for the server's mark with its time, "Yes" for an entry kept before
 *    the time was stored, "No" for a value without the mark (an entry kept before the field asked for a code),
 *    empty for an empty or privacy-removed answer; a browser-sent "verified" of another kind is not trusted.
 *
 * Run: php tests/test-entries-export-verified.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
require __DIR__ . '/entries-test-db.php';
if (!function_exists('emsfb_json_normalize_efb')) { function emsfb_json_normalize_efb($s) { return str_replace('\\"', '"', (string) $s); } }
if (!function_exists('esc_html')) { function esc_html($s) { return htmlspecialchars((string) $s); } }
if (!function_exists('admin_url')) { function admin_url($p = '') { return 'https://site.example/wp-admin/' . $p; } }
if (!function_exists('efb_plan_at_least_efb')) { function efb_plan_at_least_efb($need) { return true; } }
require_once __DIR__ . '/../includes/class-Emsfb-privacy.php';
require_once __DIR__ . '/../includes/class-Emsfb-upload-guard.php';
require_once __DIR__ . '/../includes/class-Emsfb-uploads.php';
require_once __DIR__ . '/../includes/admin/class-Emsfb-entries.php';
require_once __DIR__ . '/../includes/verification/interface-provider.php';
require_once __DIR__ . '/../includes/class-Emsfb-verification.php';
use Emsfb\Entries;

$db = $GLOBALS['wpdb'] = new EfbEntriesTestDb();
$db->create_f14_tables();
Entries::reset_ready();
Entries::register();
$GLOBALS['efb_uid'] = 1;

$fid = $db->add_form(array(
	array('type' => 'form', 'formName' => 'Sign-up'),
	array('id_' => 'nm', 'type' => 'text', 'name' => 'Name', 'step' => 1, 'amount' => 1),
	array('id_' => 'mob', 'type' => 'mobile', 'name' => 'Mobile', 'step' => 1, 'amount' => 2, 'otp_enabled' => '1'),
	array('id_' => 'eml', 'type' => 'email', 'name' => 'Email', 'step' => 1, 'amount' => 3, 'email_confirm_mode' => 'retype_otp'),
	array('id_' => 'eml2', 'type' => 'email', 'name' => 'Other email', 'step' => 1, 'amount' => 4, 'email_confirm_mode' => 'retype'),
	array('id_' => 'mob2', 'type' => 'mobile', 'name' => 'Office', 'step' => 1, 'amount' => 5),
));
$ff = array();
foreach (Entries::form_fields($fid) as $f) $ff[$f['id']] = isset($f['vrf']) ? $f['vrf'] : null;
t('form_fields(): the code fields are marked (sms / email); retype-only and plain fields are not', $ff, array('nm' => null, 'mob' => 'sms', 'eml' => 'email', 'eml2' => null, 'mob2' => null));

$db->add_entry($fid, array(
	array('id_' => 'nm', 'type' => 'text', 'name' => 'Name', 'value' => 'Sara'),
	array('id_' => 'mob', 'type' => 'mobile', 'name' => 'Mobile', 'value' => '+989121234567', 'verified' => 'sms', 'verified_at' => '2027-01-15 08:00:00'),
	array('id_' => 'eml', 'type' => 'email', 'name' => 'Email', 'value' => 'a@b.co', 'verified' => 'email', 'verified_via' => 'account', 'verified_at' => '2027-01-15 08:01:09'),
), '2027-01-15 08:02:00', array('track' => 'T-1'));
$db->add_entry($fid, array(
	array('id_' => 'mob', 'type' => 'mobile', 'name' => 'Mobile', 'value' => '+989120000000', 'verified' => 'sms'),
	array('id_' => 'eml', 'type' => 'email', 'name' => 'Email', 'value' => 'old@b.co'),
), '2026-01-01 10:00:00', array('track' => 'T-2'));
$db->add_entry($fid, array(
	array('id_' => 'mob', 'type' => 'mobile', 'name' => 'Mobile', 'value' => '@prv@', 'verified' => 'sms'),
	array('id_' => 'eml', 'type' => 'email', 'name' => 'Email', 'value' => 'x@b.co', 'verified' => 'yes'),
), '2026-01-02 10:00:00', array('track' => 'T-3'));

$a = Entries::export_args(array('form_id' => $fid));
$ids = Entries::export_ids($a);
$out = array();
Entries::export_rows($a, $ids, function ($cells) use (&$out) { $out[] = $cells; });
$h = $out[0];
$col = function ($name) use ($h) { return array_search($name, $h, true); };
t('"Mobile (verified)" right after "Mobile", "Email (verified)" right after "Email"', array($col('Mobile (verified)') - $col('Mobile'), $col('Email (verified)') - $col('Email')), array(1, 1));
t('no verified column for retype-only or plain fields', array($col('Other email (verified)'), $col('Office (verified)'), $col('Name (verified)')), array(false, false, false));
$by = array();
foreach (array_slice($out, 1) as $r) $by[$r[0]] = $r;
t('the server\'s mark with its time: Yes (… UTC)', $by['T-1'][$col('Mobile (verified)')], 'Yes (2027-01-15 08:00 UTC)');
t('with the account (P2-3): Yes with its time (the viewer names the account)', $by['T-1'][$col('Email (verified)')], 'Yes (2027-01-15 08:01 UTC)');
t('an entry kept before the time was stored: Yes', $by['T-2'][$col('Mobile (verified)')], 'Yes');
t('a value without the mark: No', $by['T-2'][$col('Email (verified)')], 'No');
t('removed for privacy: empty', $by['T-3'][$col('Mobile (verified)')], '');
t('a mark of another kind is not trusted: No', $by['T-3'][$col('Email (verified)')], 'No');
t('no answer at all: empty', Entries::verified_text(array(), 'mob'), '');
t('the field\'s own column is unchanged', $by['T-1'][$col('Mobile')], '+989121234567');

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
