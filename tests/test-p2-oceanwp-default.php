<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * P2 review builder, owner rule 22: on a site whose active (parent) theme is OceanWP, Next / Previous / Send are the
 * old link buttons until the owner saves Theme compatibility (a saved choice, on or off, always wins); a dismissible
 * notice says why. Real WordPress; the settings are given through the object cache (nothing is written to the
 * settings table) and the theme through the 'template' filter.
 *
 *   php tests/test-p2-oceanwp-default.php
 */
require_once __DIR__ . '/wp-env.php';
require efb_test_wp_load_or_skip();

$passed = 0; $failed = 0;
$check = static function ($ok, $label, $got = null) use (&$passed, &$failed) {
	if ($ok) { $passed++; echo "[PASS] $label\n"; } else { $failed++; echo "[FAIL] $label" . ($got !== null ? '  got ' . wp_json_encode($got) : '') . "\n"; }
};
$real = get_setting_Emsfb('decoded');
$base = is_object($real) ? json_decode(wp_json_encode($real)) : new stdClass();
unset($base->legacy_link_buttons);
$with = static function ($key) use ($base) {
	$s = clone $base;
	if ($key !== null) $s->legacy_link_buttons = $key;
	get_setting_Emsfb('_clear_cache');
	wp_cache_set('settings:decoded', $s, 'emsfb');
};
$theme = 'twentytwentyfour';
$tf = static function () use (&$theme) { return $theme; };
add_filter('template', $tf, 999);
$user_before = get_current_user_id();
$get_before = $_GET;
$admin = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));
$admin = $admin ? (int) $admin[0] : 0;
$meta_before = $admin ? get_user_meta($admin, 'efb_compat_notice_dismissed', true) : '';
$notice = static function () { ob_start(); efb_theme_compat_notice_efb(); return (string) ob_get_clean(); };

try {
	$check(function_exists('efb_theme_compat_auto_efb') && function_exists('efb_theme_compat_notice_efb'), 'the theme default and its notice exist');

	$theme = 'oceanwp'; $with(null);
	$check(efb_theme_compat_auto_efb() === true && efb_legacy_link_buttons_efb() === true, 'OceanWP, never saved: the link buttons');
	$vars = apply_filters('efb_admin_localize_vars', array());
	$check(isset($vars['legacy_btn_auto']) && $vars['legacy_btn_auto'] === 1, 'OceanWP, never saved: the settings screen is told (legacy_btn_auto 1), so the box shows ticked', $vars['legacy_btn_auto'] ?? null);

	$with('0');
	$check(efb_theme_compat_auto_efb() === false && efb_legacy_link_buttons_efb() === false, 'OceanWP, the owner saved Off: buttons (the saved choice wins)');
	$with('1');
	$check(efb_legacy_link_buttons_efb() === true, 'OceanWP, saved On: links');

	$theme = 'twentytwentyfour'; $with(null);
	$check(efb_theme_compat_auto_efb() === false && efb_legacy_link_buttons_efb() === false, 'another theme, never saved: buttons (the F16 default)');
	$with('1');
	$check(efb_legacy_link_buttons_efb() === true, 'another theme, saved On: links');
	$theme = 'OceanWP'; $with(null);
	$check(efb_theme_compat_auto_efb() === true, 'the theme folder in another letter case is still OceanWP');

	/* the notice */
	$theme = 'oceanwp'; $with(null);
	if ($admin) {
		wp_set_current_user($admin);
		delete_user_meta($admin, 'efb_compat_notice_dismissed');
		$_GET['page'] = 'Emsfb';
		$h = $notice();
		$check(strpos($h, 'id="efb-compat-notice"') !== false && strpos($h, 'is-dismissible') !== false && strpos($h, 'OceanWP') !== false, 'an administrator on the plugin\'s screen sees the dismissible notice');
		$_GET['page'] = 'plugins';
		$check($notice() === '', 'not on other admin screens');
		$_GET['page'] = 'Emsfb';
		$with('0');
		$check($notice() === '', 'no notice once the owner saved a choice');
		$with(null);
		update_user_meta($admin, 'efb_compat_notice_dismissed', (string) time());
		$check($notice() === '', 'no notice once dismissed');
		delete_user_meta($admin, 'efb_compat_notice_dismissed');

		/* the dismiss request */
		$out = '';
		$die = static function () { return static function () { throw new RuntimeException('efb-die'); }; };
		add_filter('wp_doing_ajax', '__return_true');
		add_filter('wp_die_ajax_handler', $die);
		$_REQUEST['nonce'] = 'bad';
		ob_start(); try { efb_theme_compat_dismiss_efb(); } catch (RuntimeException $e) {} $out = (string) ob_get_clean();
		$check(!get_user_meta($admin, 'efb_compat_notice_dismissed', true) && strpos($out, '"success":false') !== false, 'dismiss with a bad nonce: nothing stored', $out);
		$_REQUEST['nonce'] = wp_create_nonce('wp_rest');
		ob_start(); try { efb_theme_compat_dismiss_efb(); } catch (RuntimeException $e) {} $out = (string) ob_get_clean();
		$check((bool) get_user_meta($admin, 'efb_compat_notice_dismissed', true), 'dismiss: remembered for this administrator', $out);
		remove_filter('wp_doing_ajax', '__return_true');
		remove_filter('wp_die_ajax_handler', $die);
		unset($_REQUEST['nonce']);
	} else {
		echo "[SKIP] no administrator on this site: notice checks\n";
	}
	wp_set_current_user(0);
	$check($notice() === '', 'a visitor (no manage_options): no notice');

	/* the save keeps an unsaved key unsaved for a non-administrator (read as text: the handler needs a whole request) */
	$src = (string) file_get_contents(dirname(__DIR__) . '/includes/admin/class-Emsfb-admin.php');
	$check((bool) preg_match("/key == 'legacy_link_buttons'.{0,600}else unset\\(\\\$m\\[\\\$key\\]\\)/s", $src), 'a non-administrator\'s save does not store the theme default (the key stays unsaved)');
} finally {
	remove_filter('template', $tf, 999);
	get_setting_Emsfb('_clear_cache');
	wp_cache_delete('settings:decoded', 'emsfb');
	$_GET = $get_before;
	if ($admin) { if ($meta_before === '') delete_user_meta($admin, 'efb_compat_notice_dismissed'); else update_user_meta($admin, 'efb_compat_notice_dismissed', $meta_before); }
	wp_set_current_user($user_before);
}
echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
