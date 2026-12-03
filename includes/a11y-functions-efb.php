<?php
/**
 * F16 phase 2 (docs/feature-gaps/F16-accessibility.fa.md "Phase 2"), helpers loaded everywhere (functions.php):
 *
 *  - efb_legacy_link_buttons_efb(): Next, Previous and Send are <button type="button"> unless the site keeps the old
 *    <a role="button" tabindex="0"> links (setting legacy_link_buttons, Settings › General › Theme compatibility; the
 *    filter efb_legacy_link_buttons decides last, per form);
 *  - J: the admin's high-contrast mode (user meta efb_admin_hc, admin-ajax efb_admin_hc_Emsfb, body class efb-hc,
 *    includes/admin/assets/css/admin-hc-efb.css).
 *
 * @package Emsfb
 */

if (!defined('ABSPATH')) {
	exit;
}

if (!function_exists('efb_legacy_link_buttons_efb')) {
	/**
	 * Whether a form's navigation buttons are the old links.
	 *
	 * @param int $form_id The form (0: the site's choice).
	 * @return bool
	 */
	function efb_legacy_link_buttons_efb($form_id = 0) {
		$s  = function_exists('get_setting_Emsfb') ? get_setting_Emsfb('decoded') : null;
		// The owner's saved choice; never saved: the theme's default (efb_theme_compat_auto_efb(): on with OceanWP).
		$on = is_object($s) && isset($s->legacy_link_buttons) ? in_array($s->legacy_link_buttons, array(1, '1', true, 'true'), true) : efb_theme_compat_auto_efb($s);
		/**
		 * Filters whether Next, Previous and Send are rendered as the old <a role="button"> links (true) or as
		 * <button type="button"> (false, the default). Ids and classes are the same either way.
		 *
		 * @param bool $legacy  The site setting.
		 * @param int  $form_id The form, 0 when not known.
		 */
		return (bool) apply_filters('efb_legacy_link_buttons', $on, (int) $form_id);
	}
}

/* ------------------------------------------------------------------ theme compatibility default (P2 review builder) */

if (!function_exists('efb_theme_compat_auto_efb')) {
	/**
	 * Whether Next, Previous and Send are links by default on this site: the active (parent) theme is OceanWP, which
	 * draws the new <button>s 0.8 to 1.5 px lower than the theme's own buttons, and the owner never saved the setting
	 * (a saved choice, on or off, always wins).
	 *
	 * @param object|null $s The decoded settings (null: read them).
	 * @return bool
	 */
	function efb_theme_compat_auto_efb($s = null) {
		if ($s === null) $s = function_exists('get_setting_Emsfb') ? get_setting_Emsfb('decoded') : null;
		if (is_object($s) && isset($s->legacy_link_buttons)) return false;
		$t = function_exists('get_template') ? strtolower((string) get_template()) : '';
		if ($t === 'oceanwp') return true;
		$th = $t !== '' && function_exists('wp_get_theme') ? wp_get_theme($t) : null;
		return is_object($th) && method_exists($th, 'get') && strtolower((string) $th->get('Name')) === 'oceanwp';
	}

	/** The notice that says why (once per administrator; dismissible), on the plugin's screens. */
	function efb_theme_compat_notice_efb() {
		if (!current_user_can('manage_options') || !efb_admin_hc_screen_efb() || !efb_theme_compat_auto_efb()) return;
		if (get_user_meta(get_current_user_id(), 'efb_compat_notice_dismissed', true)) return;
		$url = admin_url('admin.php?page=Emsfb&state=setting');
		echo '<div class="notice notice-info is-dismissible efb efb-compat-notice" id="efb-compat-notice" dir="auto"><p style="unicode-bidi:plaintext">'
			/* translators: P2 review builder: a notice on the plugin's screens when the OceanWP theme is active */
			. esc_html__('Your theme, OceanWP, draws the new form buttons a little lower than its own, so Easy Form Builder uses the classic link buttons for Next, Previous and Send. Your forms look as before.', 'easy-form-builder')
			. ' <a href="' . esc_url($url) . '">' . esc_html__('Change it in Settings › General › Theme compatibility', 'easy-form-builder') . '</a></p></div>';
		wp_print_inline_script_tag("document.addEventListener('click',function(e){var x=e.target.closest&&e.target.closest('#efb-compat-notice .notice-dismiss');if(!x)return;var f=new FormData();f.append('action','efb_compat_notice_Emsfb');f.append('nonce','" . esc_js(wp_create_nonce('wp_rest')) . "');fetch('" . esc_js(esc_url_raw(admin_url('admin-ajax.php'))) . "',{method:'POST',body:f,credentials:'same-origin'});});");
	}

	/** admin-ajax efb_compat_notice_Emsfb: the notice is not shown again to this administrator. */
	function efb_theme_compat_dismiss_efb() {
		if (!check_ajax_referer('wp_rest', 'nonce', false) || !current_user_can('manage_options')) wp_send_json_success(array('success' => false), 200);
		update_user_meta(get_current_user_id(), 'efb_compat_notice_dismissed', (string) time());
		wp_send_json_success(array('success' => true), 200);
	}

	if (function_exists('add_action')) {
		add_action('wp_ajax_efb_compat_notice_Emsfb', 'efb_theme_compat_dismiss_efb');
		if (class_exists('\\Emsfb\\Notices') || (is_readable(__DIR__ . '/class-Emsfb-notices.php') && (require_once __DIR__ . '/class-Emsfb-notices.php') && class_exists('\\Emsfb\\Notices'))) {
			\Emsfb\Notices::add('theme_compat', array('render' => 'efb_theme_compat_notice_efb', 'priority' => 20, 'severity' => 'info', 'screens' => 'efb', 'snooze' => false));
		} else {
			add_action('admin_notices', 'efb_theme_compat_notice_efb');
		}
		// The settings screen draws the box ticked while the theme's default applies (a11y-check-efb.js).
		add_filter('efb_admin_localize_vars', function ($vars) {
			if (is_array($vars)) $vars['legacy_btn_auto'] = efb_theme_compat_auto_efb() ? 1 : 0;
			return $vars;
		}, 34);
	}
}

/* ------------------------------------------------------------------ J: the admin's high-contrast mode */

if (!function_exists('efb_admin_hc_on_efb')) {
	/** Whether the signed-in user turned high contrast on for the plugin's screens (user meta efb_admin_hc = '1'). */
	function efb_admin_hc_on_efb() {
		return function_exists('get_current_user_id') && get_current_user_id() > 0 && get_user_meta(get_current_user_id(), 'efb_admin_hc', true) === '1';
	}

	/** The plugin's own admin screens (?page=Emsfb…). */
	function efb_admin_hc_screen_efb() {
		$page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- which screen, nothing is changed
		return $page !== '' && strpos($page, 'emsfb') === 0;
	}

	/** admin-ajax efb_admin_hc_Emsfb: on = 1 / 0 for the signed-in user only (nonce wp_rest, the plugin's capability). */
	function efb_admin_hc_ajax_efb() {
		$fn  = function_exists('get_efbFunction') ? get_efbFunction() : null;
		$can = $fn && method_exists($fn, 'user_permission_efb_admin_dashboard') ? $fn->user_permission_efb_admin_dashboard() : current_user_can('manage_options');
		if (!check_ajax_referer('wp_rest', 'nonce', false) || !$can) {
			wp_send_json_success(array('success' => false, 'code' => 'forbidden'), 200);
		}
		$on = isset($_POST['on']) && in_array((string) wp_unslash($_POST['on']), array('1', 'true'), true);
		update_user_meta(get_current_user_id(), 'efb_admin_hc', $on ? '1' : '0');
		wp_send_json_success(array('success' => true, 'on' => $on), 200);
	}

	if (function_exists('add_action')) {
		add_action('wp_ajax_efb_admin_hc_Emsfb', 'efb_admin_hc_ajax_efb');
		add_filter('admin_body_class', function ($classes) {
			return efb_admin_hc_screen_efb() && efb_admin_hc_on_efb() ? $classes . ' efb-hc' : $classes;
		});
	}
}

/** The high-contrast style sheet on every Easy Form Builder admin screen of a user who turned it on. */
function efb_admin_hc_enqueue_efb() {
	if ( ! efb_admin_hc_screen_efb() || ! efb_admin_hc_on_efb() ) return;
	$file = 'includes/admin/assets/css/admin-hc-efb.css';
	wp_enqueue_style( 'efb-admin-hc-css', EMSFB_PLUGIN_URL . $file, array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime( EMSFB_PLUGIN_DIRECTORY . $file ) );
}
if ( function_exists( 'add_action' ) ) add_action( 'admin_enqueue_scripts', 'efb_admin_hc_enqueue_efb', 30 );
