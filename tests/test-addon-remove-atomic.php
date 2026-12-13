<?php
/**
 * QA round 2 (g1-A): Remove on the Add-ons page must be all or nothing.
 *
 * Before: the add-on's files were deleted in place. When one file could not be deleted the others were already gone,
 * the answer said "Nothing was changed", the add-on stayed on, and the next admin view downloaded the released add-on
 * over the owner's folder. Now the whole folder leaves vendor/ in one rename (into temp/), the add-on is switched off,
 * and only then is the moved copy deleted; a copy that cannot be deleted stays in temp/ and is reported.
 *
 * Real files, real failures: `chattr +i` (immutable) on the folder (it cannot be moved: full failure) or on one file
 * inside it (the folder moves, the file cannot be deleted: partial failure). Root can still not delete or move an
 * immutable entry. Without chattr the two real-failure checks are reported as skipped (and fail the run).
 *
 * Run: php tests/test-addon-remove-atomic.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . json_encode($expected) . ', got ' . json_encode($actual) . "\n";
	$failed++;
}
class WP_Error { public $c; public $m; public function __construct($c = '', $m = '') { $this->c = $c; $this->m = $m; } public function get_error_code() { return $this->c; } public function get_error_message() { return $this->m; } }
function is_wp_error($x) { return $x instanceof WP_Error; }
function esc_html__($s, $d = '') { return $s; }
function wp_normalize_path($p) { return str_replace('\\', '/', (string) $p); }
function wp_delete_file($f) { @unlink($f); }
function wp_mkdir_p($d) { return is_dir($d) || @mkdir($d, 0777, true); }
require __DIR__ . '/../includes/class-Emsfb-addon-installer.php';
use Emsfb\Addon_Installer as I;

$root = sys_get_temp_dir() . '/efb-remove-atomic-' . getmypid();
$locked = array();
function lock_efb($p) { global $locked; exec('chattr +i ' . escapeshellarg($p) . ' 2>&1', $o, $rc); if ($rc === 0) $locked[] = $p; return $rc === 0; }
function unlock_all_efb() { global $locked; foreach ($locked as $p) { exec('chattr -i ' . escapeshellarg($p) . ' 2>/dev/null'); } $locked = array(); }
register_shutdown_function(function () use ($root) { unlock_all_efb(); exec('find ' . escapeshellarg($root) . ' -exec chattr -i {} + 2>/dev/null'); if (is_dir($root)) shell_exec('rm -rf ' . escapeshellarg($root)); });

function make_addon_efb($vendor) {
	@mkdir($vendor . 'googlesheet/sub', 0777, true);
	file_put_contents($vendor . 'googlesheet/class-Emsfb-googlesheet.php', '<?php // main');
	file_put_contents($vendor . 'googlesheet/sub/a.php', '<?php // a');
	file_put_contents($vendor . 'googlesheet/z-last.php', '<?php // z');
}
function files_efb($dir) {
	if (!is_dir($dir)) return array();
	$out = array();
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
	foreach ($it as $f) $out[] = substr($f->getPathname(), strlen($dir));
	sort($out);
	return $out;
}
$all = array('/class-Emsfb-googlesheet.php', '/sub/a.php', '/z-last.php');

// 1. Partial failure: one file inside the folder cannot be deleted.
$vendor = $root . '/p/vendor/'; $temp = $root . '/p/temp/';
@mkdir($vendor, 0777, true);
make_addon_efb($vendor);
$GLOBALS['wp_filesystem'] = null;
if (lock_efb($vendor . 'googlesheet/sub/a.php')) {
	$gone = I::remove_folder($vendor, 'googlesheet', $temp);
	$left = files_efb($vendor . 'googlesheet');
	t('partial failure: the add-on folder is either whole or out of vendor/ (never half deleted)', $left === $all || !file_exists($vendor . 'googlesheet'), true);
	t('partial failure: vendor/googlesheet is gone (moved out in one step)', file_exists($vendor . 'googlesheet'), false);
	t('partial failure: remove_folder() does not claim the folder is fully gone', $gone, false);
	$r = method_exists('Emsfb\\Addon_Installer', 'remove_addon_folder') ? 'ok' : 'missing';
	t('remove_addon_folder() exists', $r, 'ok');
	$moved = glob($temp . 'removed-googlesheet-*');
	t('partial failure: the undeletable copy stays in temp/ (one removed-googlesheet-* folder)', is_array($moved) ? count($moved) : 0, 1);
	t('... holding only the file that could not be deleted', $moved ? files_efb($moved[0]) : null, array('/sub/a.php'));
	unlock_all_efb();
} else {
	t('partial failure (needs chattr, root)', 'skipped', 'run');
}

// 1b. The same through remove_addon_folder(): the state and the leftover path are reported.
$vendor = $root . '/p2/vendor/'; $temp = $root . '/p2/temp/';
@mkdir($vendor, 0777, true);
make_addon_efb($vendor);
if (method_exists('Emsfb\\Addon_Installer', 'remove_addon_folder') && lock_efb($vendor . 'googlesheet/z-last.php')) {
	$r = I::remove_addon_folder($vendor, 'googlesheet', $temp);
	t('remove_addon_folder(): state leftover', $r['state'], 'leftover');
	t('... with the leftover path in temp/', strpos($r['leftover'], $temp . 'removed-googlesheet-') === 0 && is_dir($r['leftover']), true);
	unlock_all_efb();
} else {
	t('remove_addon_folder() leftover (needs the method and chattr)', 'skipped', 'run');
}

// 2. Full failure: the folder itself cannot be moved: nothing changes.
$vendor = $root . '/f/vendor/'; $temp = $root . '/f/temp/';
@mkdir($vendor, 0777, true);
make_addon_efb($vendor);
if (lock_efb($vendor . 'googlesheet')) {
	$gone = I::remove_folder($vendor, 'googlesheet', $temp);
	t('full failure: remove_folder() answers false', $gone, false);
	t('full failure: every file is still in vendor/googlesheet', files_efb($vendor . 'googlesheet'), $all);
	t('full failure: nothing left in temp/', is_dir($temp) ? count(glob($temp . 'removed-*')) : 0, 0);
	if (method_exists('Emsfb\\Addon_Installer', 'move_out')) {
		t('move_out(): state failed', I::move_out($vendor, 'googlesheet', $temp)['state'], 'failed');
	} else {
		t('move_out() exists', 'missing', 'ok');
	}
	unlock_all_efb();
} else {
	t('full failure (needs chattr, root)', 'skipped', 'run');
}

// 3. Nothing in the way: the folder is gone and temp/ is clean.
$vendor = $root . '/o/vendor/'; $temp = $root . '/o/temp/';
@mkdir($vendor, 0777, true);
make_addon_efb($vendor);
t('success: remove_folder() answers true', I::remove_folder($vendor, 'googlesheet', $temp), true);
t('success: no folder in vendor/ nor in temp/', array(file_exists($vendor . 'googlesheet'), is_dir($temp) ? count(glob($temp . 'removed-*')) : 0), array(false, 0));
// A link (development checkout) is never moved or followed.
@mkdir($root . '/o/dev/googlesheet', 0777, true);
file_put_contents($root . '/o/dev/googlesheet/x.php', '<?php');
symlink($root . '/o/dev/googlesheet', $vendor . 'googlesheet');
t('a linked folder is left alone', array(I::remove_folder($vendor, 'googlesheet', $temp), is_link($vendor . 'googlesheet'), file_exists($root . '/o/dev/googlesheet/x.php')), array(false, true, true));
t('purge_moved() refuses a folder it did not make', method_exists('Emsfb\\Addon_Installer', 'purge_moved') ? I::purge_moved($root . '/o/dev') : 'missing', false);

// 4. The Remove request: move first, switch off, then delete the moved copy; truthful answers.
$adm = (string) file_get_contents(__DIR__ . '/../includes/admin/class-Emsfb-admin.php');
$s = strpos($adm, 'public function remove_addons_Emsfb()');
$e = strpos($adm, 'public function update_message_state_Emsfb()');
$fn = substr($adm, $s, $e - $s);
$pMove = strpos($fn, 'Addon_Installer::move_out(');
$pFail = strpos($fn, "'code' => 'addon_remove_failed'");
$pFlag = strpos($fn, '$ac->{$post_value}=0;');
$pOpt = strpos($fn, 'delete_option($name_space);');
$pSave = strpos($fn, 'set_setting_Emsfb( $ac');
$pPurge = strpos($fn, 'Addon_Installer::purge_moved(');
t('Remove moves the folder out before anything else changes', $pMove !== false && $pFail !== false && $pMove < $pFail && $pFail < $pFlag && $pFail < $pOpt, true);
t('... and deletes the moved copy only after the flag and option are cleared', $pPurge !== false && $pPurge > $pFlag && $pPurge > $pOpt && $pPurge > $pSave, true);
t('the in-place delete is gone from Remove', strpos($fn, 'Addon_Installer::remove_folder(') === false, true);
t('a failed move says nothing was changed', strpos($fn, 'Nothing was changed and the add-on is still installed') !== false, true);
t('a leftover copy is reported as such (code addon_remove_leftover)', strpos($fn, "'addon_remove_leftover'") !== false && strpos($fn, 'leftover copy of its files could not be deleted') !== false, true);

$js = (string) file_get_contents(__DIR__ . '/../includes/admin/assets/js/admin-efb.js');
t('the reloaded Add-ons page shows the leftover warning (path in a <bdi>, sentence dir=auto)', strpos($js, "sessionStorage.setItem('efb_addon_leftover'") !== false && strpos($js, '<bdi dir="ltr">') !== false && strpos($js, 'function addons_leftover_notice_efb()') !== false, true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
