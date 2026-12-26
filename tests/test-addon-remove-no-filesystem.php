<?php
/**
 * QA fix (g1, bug 1): Remove on the Add-ons page answered HTTP 500 "Call to a member function dirlist() on null".
 * remove_folder() told the opcode cache through wp_opcache_invalidate_directory(), which walks the folder with the
 * global $wp_filesystem; only the install path had called WP_Filesystem() first. The flag and option were cleared
 * before the crash while the files (and the add-on's scheduled tasks) stayed, and the card kept its hourglass.
 *
 *  - remove_folder() works when $wp_filesystem was never set up (wp_opcache_invalidate_directory() behaves as in
 *    WordPress: it needs $wp_filesystem), and still tells the opcode cache when it is;
 *  - remove_addons_Emsfb() deletes the files first and answers a plain error (flag, option and files kept) when they
 *    cannot be deleted; it clears the add-on's own scheduled hooks (Access List: efb_acl_refresh / efb_acl_cleanup,
 *    with any arguments; Stripe: emsfb_stripe_reconcile_efb);
 *  - the card's script resets the button and shows a message when the request fails (no endless hourglass).
 *
 * Run: php tests/test-addon-remove-no-filesystem.php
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
$GLOBALS['opcache_dirs'] = array();
// As in WordPress (wp-admin/includes/file.php): the folder is listed through the global $wp_filesystem.
function wp_opcache_invalidate_directory($dir) {
	global $wp_filesystem;
	$wp_filesystem->dirlist($dir, false, true); // "Call to a member function dirlist() on null" without WP_Filesystem()
	$GLOBALS['opcache_dirs'][] = $dir;
}
require __DIR__ . '/../includes/class-Emsfb-addon-installer.php';
use Emsfb\Addon_Installer as I;

$root = sys_get_temp_dir() . '/efb-remove-' . getmypid();
register_shutdown_function(function () use ($root) { if (is_dir($root)) shell_exec('rm -rf ' . escapeshellarg($root)); });
$vendor = $root . '/vendor/';
@mkdir($vendor . 'googlesheet/sub', 0777, true);
file_put_contents($vendor . 'googlesheet/class-Emsfb-googlesheet.php', '<?php');
file_put_contents($vendor . 'googlesheet/sub/a.php', '<?php');

$GLOBALS['wp_filesystem'] = null;
try {
	$r = I::remove_folder($vendor, 'googlesheet');
	$err = '';
} catch (\Throwable $e) {
	$r = null;
	$err = get_class($e) . ': ' . $e->getMessage();
}
t('Remove without WP_Filesystem() does not crash', $err, '');
t('... and the add-on\'s folder is gone', array($r, file_exists($vendor . 'googlesheet')), array(true, false));

@mkdir($vendor . 'stripe', 0777, true);
file_put_contents($vendor . 'stripe/x.php', '<?php');
$GLOBALS['wp_filesystem'] = new class { public function dirlist() { return array(); } };
$GLOBALS['opcache_dirs'] = array();
t('with WP_Filesystem() ready the opcode cache is still told', array(I::remove_folder($vendor, 'stripe'), $GLOBALS['opcache_dirs']), array(true, array(rtrim($vendor, '/') . '/stripe')));

// The wiring of the Remove request.
$adm = (string) file_get_contents(__DIR__ . '/../includes/admin/class-Emsfb-admin.php');
$s = strpos($adm, 'public function remove_addons_Emsfb()');
$e = strpos($adm, 'public function update_message_state_Emsfb()');
$fn = substr($adm, $s, $e - $s);
$pRemove = strpos($fn, 'Addon_Installer::move_out('); // g1-A (round 2): one move out of vendor/, see test-addon-remove-atomic.php
$pFlag = strpos($fn, '$ac->{$post_value}=0;');
$pOpt = strpos($fn, 'delete_option($name_space);');
t('the files are deleted before the flag and option are cleared', $pRemove !== false && $pFlag !== false && $pOpt !== false && $pRemove < $pFlag && $pRemove < $pOpt, true);
t('a failed delete answers a plain error and keeps the add-on as it was', strpos($fn, "'code' => 'addon_remove_failed'") !== false, true);
t('Remove clears the add-on\'s scheduled hooks with any arguments (Access List)', strpos($fn, "'AdnACL' => array('efb_acl_refresh', 'efb_acl_cleanup')") !== false && strpos($fn, 'wp_unschedule_hook(') !== false, true);
t('... and Stripe\'s reconcile', strpos($fn, "'AdnSPF' => array('emsfb_stripe_reconcile_efb')") !== false, true);

$js = (string) file_get_contents(__DIR__ . '/../includes/admin/assets/js/admin-efb.js');
$s = strpos($js, 'function actionSendAddonsUn_efb(val)');
$e = strpos($js, 'function fun_report_error(');
$jf = substr($js, $s, $e - $s);
t('the card resets its button and says why when the request fails', strpos($jf, '.fail(function') !== false && substr_count($jf, 'addons_btn_reset_efb(val)') >= 3, true);
t('... no raw alert() of the response any more', strpos($jf, 'alert(res') === false, true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
