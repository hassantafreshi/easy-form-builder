<?php
/**
 * Who may change the add-ons' files, and what else the add-on and settings requests keep, on a WordPress site.
 *  A. File changes switched off (DISALLOW_FILE_MODS / WordPress' filter file_mod_allowed) or a network where the user is
 *     not its administrator: an add-on is not downloaded or replaced and Remove leaves its files; one that is already
 *     there can still be switched on and off, and the owner is told what to do. Putting back the missing files of an
 *     add-on that is on keeps working, unless the site refuses the context emsfb_addon_restore.
 *  B. An ordinary site: install and Remove as before.
 *  C. Saving the settings screen leaves the add-ons' switches as they are stored.
 *  D. The e-mail check: the notification address becomes the one the check was started with, never one of an answer.
 *
 * A made-up add-on (AdnZZT, folder vendor/efb-rights-test/) stands in, so no real add-on is touched; everything is put
 * back. Nothing leaves the machine (pre_http_request, pre_wp_mail).
 *
 * Run: php tests/test-addon-files-rights.php        (needs WordPress: tests/wp-env.php)
 */
require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load();
if (!is_readable($wp_load)) { echo "[SKIP] WordPress bootstrap was not found at {$wp_load}\n"; exit(0); }
if (!defined('DOING_AJAX')) define('DOING_AJAX', true);
if (!defined('WP_ADMIN')) define('WP_ADMIN', true);
require_once $wp_load;
require_once ABSPATH . 'wp-admin/includes/file.php';
if (!defined('EMSFB_PLUGIN_DIRECTORY') || !function_exists('get_efbFunction')) { echo "[SKIP] Easy Form Builder is not active in this WordPress installation.\n"; exit(0); }
if (!class_exists('ZipArchive')) { echo "[SKIP] ZipArchive is not available\n"; exit(0); }
if (is_multisite() || !wp_is_file_mod_allowed('emsfb_addons')) { echo "[SKIP] needs a single site whose files may be changed\n"; exit(0); }
if (!class_exists('\Emsfb\Admin')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/class-Emsfb-admin.php';

$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . wp_json_encode($expected) . ', got ' . wp_json_encode($actual) . "\n";
	$failed++;
}
$admins = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));
if (!$admins) { echo "[SKIP] No administrator account.\n"; exit(0); }
wp_set_current_user((int) $admins[0]);

$fn = get_efbFunction();
$folder = EMSFB_PLUGIN_DIRECTORY . 'vendor/efb-rights-test';
$rm = function () use ($folder) { if (is_dir($folder)) { foreach (glob($folder . '/*') as $f) unlink($f); rmdir($folder); } clearstatcache(); };
$rm();
$zip = tempnam(sys_get_temp_dir(), 'efbrt');
$z = new ZipArchive(); $z->open($zip, ZipArchive::OVERWRITE); $z->addFromString('efb-rights-test/main.php', "<?php\nconst VERSION = '1.0.0';\n"); $z->close();
$locked = false; $restore = true; $http = array(); $lost = array(); $answers = array();
add_filter('efb_addon_catalog', function ($m) { $m['AdnZZT'] = array('dir' => 'efb-rights-test', 'name' => 'Rights test', 'package' => 0, 'files' => array('vendor/efb-rights-test/main.php'), 'version' => '1.0.0', 'version_file' => 'vendor/efb-rights-test/main.php'); return $m; });
add_filter('file_mod_allowed', function ($ok, $context) use (&$locked, &$restore) { return $context === 'emsfb_addon_restore' ? $restore : ($locked ? false : $ok); }, 10, 2);
add_filter('pre_http_request', function ($pre, $args, $url) use (&$http, &$answers, $zip) {
	$http[] = $url;
	$body = '';
	if (strpos($url, '/addons-link/') !== false) $body = wp_json_encode(array('status' => true, 'v' => '4.0.0', 'download' => true, 'link' => EMSFB_SERVER_URL . '/x/efb-rights-test.zip'));
	elseif (strpos($url, 'efb-rights-test.zip') !== false) $body = file_get_contents($zip);
	else foreach ($answers as $part => $a) if (strpos($url, $part) !== false) $body = wp_json_encode($a);
	if ($body === '') return new WP_Error('efb_test_offline', 'offline (test)');
	if (!empty($args['stream'])) { file_put_contents($args['filename'], $body); $body = ''; }
	return array('headers' => array(), 'body' => $body, 'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array(), 'filename' => isset($args['filename']) ? $args['filename'] : null);
}, PHP_INT_MAX, 3);
add_filter('pre_wp_mail', '__return_true', PHP_INT_MAX);
$thrower = function () { return function () { throw new Exception('wp_die'); }; };
add_filter('wp_die_ajax_handler', $thrower);
add_filter('wp_die_handler', $thrower);

$admin = (new ReflectionClass('\Emsfb\Admin'))->newInstanceWithoutConstructor();
$call = function ($method, array $post) use ($admin, &$http) {
	$http = array();
	$_POST = $_REQUEST = $post + array('nonce' => wp_create_nonce('wp_rest'));
	ob_start();
	try { $admin->$method(); } catch (Exception $e) { /* the end of wp_send_json_*() */ }
	$j = json_decode(ob_get_clean(), true);
	if (!is_array($j)) return array('ok' => null);
	$d = isset($j['data']) && is_array($j['data']) ? $j['data'] : array();
	return array('ok' => !empty($j['success']) && !empty($d['success'])) + $d;
};
$settings = function () { \Emsfb::get_setting_Emsfb('_clear_cache'); $s = get_setting_Emsfb('decoded'); return is_object($s) ? $s : new stdClass(); };
$on = function ($code = 'AdnZZT') use ($settings) { $s = $settings(); return isset($s->$code) ? (int) $s->$code : 0; };
$there = function () use ($folder) { clearstatcache(); return is_file($folder . '/main.php'); };
global $wpdb;
$table = $wpdb->prefix . 'emsfb_setting';
$row0 = $wpdb->get_row("SELECT * FROM `$table` ORDER BY id DESC LIMIT 1", ARRAY_A);
$opt0 = array();
foreach (array('emsfb_addon_AdnZZT', 'emsfb_addon_update_tried', 'emsfb_email_status', 'emsfb_addons_renew_required', 'emsfb_onboarding_pending', 'emsfb_onboarding_initial_install', 'emsfb_onboarding_completed_at', 'emsfb_onboarding_dismissed_at', 'emsfb_pro', 'emsfb_pro_activeCode') as $o) $opt0[$o] = get_option($o, null);

try {
	$locked = true;
	$r = $call('add_addons_Emsfb', array('value' => 'AdnZZT'));
	t('A1 file changes off: an add-on that is not there is not downloaded, and the owner reads why', array($r['ok'], isset($r['code']) ? $r['code'] : '', isset($r['m']) && strpos($r['m'], 'DISALLOW_FILE_MODS') !== false, $http, $there(), $on()), array(false, 'addon_files_locked', true, array(), false, 0));
	mkdir($folder); file_put_contents($folder . '/main.php', "<?php\nconst VERSION = '0.5.0'; // the site's own copy\n");
	$r = $call('add_addons_Emsfb', array('value' => 'AdnZZT'));
	t('A2 ... one whose files are there is switched on, without a request', array($r['ok'], $http, $on(), strpos((string) file_get_contents($folder . '/main.php'), 'own copy') !== false), array(true, array(), 1, true));
	$r = $call('add_addons_Emsfb', array('value' => 'AdnZZT'));
	t('A3 ... Update does not replace it, and it stays on', array($r['ok'], $http, $on(), strpos((string) file_get_contents($folder . '/main.php'), 'own copy') !== false), array(false, array(), 1, true));
	$r = $call('remove_addons_Emsfb', array('value' => 'AdnZZT'));
	t('A4 ... Remove switches it off and leaves its files', array($r['ok'], $on(), $there()), array(true, 0, true));
	$rm(); $http = array();
	$r = $fn->addon_add_efb('AdnZZT');
	t('A5 ... the missing files of an add-on are still put back (its forms would stay paused)', array(!empty($r['status']) || $r === true, $there()), array(true, true));
	$rm(); $http = array(); $restore = false;
	$r = $fn->addon_add_efb('AdnZZT');
	t('A6 ... unless the site refuses that with WordPress\' own filter', array(is_array($r) ? $r['status'] : $r, $http, $there()), array(false, array(), false));
	$restore = true;
	t('A7 ... and language files are not downloaded', array(update_option('emsfb_addon_i18n_refetch', array('AdnZZT' => array())), $fn->process_addon_i18n_refetch_efb()['attempted'], $http), array(true, array(), array()));
	delete_option('emsfb_addon_i18n_refetch');

	$locked = false;
	$r = $call('add_addons_Emsfb', array('value' => 'AdnZZT'));
	t('B1 an ordinary site: the administrator installs it', array($r['ok'], $there(), $on(), count($http)), array(true, true, 1, 2));
	$r = $call('remove_addons_Emsfb', array('value' => 'AdnZZT'));
	t('B2 ... and Remove deletes its files', array($r['ok'], $there(), $on()), array(true, false, 0));

	$s = $settings(); $s->AdnZZT = 1; $s->AdnATC = 0; $fn->set_setting_Emsfb($s, isset($s->emailSupporter) ? $s->emailSupporter : '');
	$post = json_decode((string) wp_json_encode($settings()), true);
	$post = array_merge($post, array('AdnZZT' => 0, 'AdnATC' => 1, 'emailSupporter' => 'saved@example.test'));
	$r = $call('set_settings_Emsfb', array('message' => wp_slash(wp_json_encode($post))));
	t('C1 saving the settings screen keeps the add-ons\' switches and saves the rest', array($on('AdnZZT'), $on('AdnATC'), isset($settings()->emailSupporter) ? $settings()->emailSupporter : ''), array(1, 0, 'saved@example.test'));

	$hash = str_repeat('b', 64);
	$answers = array('/result/' => array('success' => true, 'status' => 'analyzed', 'analysis_stage' => 'full', 'can_send_email' => true, 'score' => 95, 'admin_email' => 'other@example.org'));
	$call('check_email_server_admin', array('mode' => 'result', 'test_hash' => $hash, 'admin_email' => 'other@example.org'));
	$s = $settings();
	t('D1 the answer of the e-mail check switches sending on, without changing the notification address', array(!empty($s->smtp), $s->emailSupporter), array(true, 'saved@example.test'));
	$answers['/start'] = array('success' => true, 'recipient_email' => 'inbox@example.org', 'email_subject' => 'Check', 'test_hash' => str_repeat('c', 64), 'short_hash' => 'c');
	$call('check_email_server_admin', array('mode' => 'start', 'email' => 'owner@example.test', 'sender_email' => 'no-reply@example.test'));
	$call('check_email_server_admin', array('mode' => 'result', 'test_hash' => str_repeat('c', 64)));
	t('D2 ... and becomes the address the owner started the check with', $settings()->emailSupporter, 'owner@example.test');
} catch (Throwable $e) {
	$failed++;
	echo '[FAIL] unexpected ' . get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
} finally {
	$rm();
	@unlink($zip);
	foreach (array('b', 'c') as $c) foreach (array('emsfb_email_test_to_', 'emsfb_email_ready_marked_') as $k) delete_transient($k . md5(str_repeat($c, 64)));
	foreach ($opt0 as $o => $v) { if ($v === null) delete_option($o); else update_option($o, $v); }
	if ($row0) { $wpdb->query($wpdb->prepare("DELETE FROM `$table` WHERE id > %d", $row0['id'])); $wpdb->update($table, $row0, array('id' => $row0['id'])); }
	else $wpdb->query("DELETE FROM `$table`");
	delete_transient('emsfb_settings_transient');
	\Emsfb::get_setting_Emsfb('_clear_cache');
	$row1 = $wpdb->get_row("SELECT * FROM `$table` ORDER BY id DESC LIMIT 1", ARRAY_A);
	t('Z the settings row, the options and the folder are as they were', array($row1 === $row0, is_dir($folder)), array(true, false));
}
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
