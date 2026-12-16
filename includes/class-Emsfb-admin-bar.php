<?php
/**
 * Easy Form Builder development-mode control for the WordPress admin bar.
 *
 * This is intentionally separate from the large admin controller because the
 * WordPress toolbar can also be shown on the front end.
 */

namespace Emsfb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Bar_Development_Mode {

	/**
	 * Register only lightweight hooks. Assets are loaded only when the toolbar
	 * control is actually visible to an authorized user.
	 */
	public function __construct() {
		add_action( 'admin_bar_menu', array( $this, 'add_node' ), 100 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_efb_toggle_development_mode', array( $this, 'toggle_development_mode' ) );
	}

	/**
	 * QA4-002: Development Mode puts the site's payments on sandbox (PayPal, Persia Pay), so it is the
	 * administrator's (manage_options); the Emsfb capability alone builds forms and reads entries.
	 *
	 * @return bool
	 */
	private function current_user_can_manage_mode() {
		return is_user_logged_in() && current_user_can( 'manage_options' );
	}

	/**
	 * Add the compact status/action item to the right side of the toolbar.
	 * JavaScript intercepts the link for the one-click action; its URL remains
	 * a useful fallback to the plugin panel when JavaScript is unavailable.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The WordPress admin-bar object.
	 * @return void
	 */
	public function add_node( $wp_admin_bar ) {
		if ( ! $this->current_user_can_manage_mode() ) {
			return;
		}

		$enabled = '1' === (string) get_option( 'emsfb_dev_mode', '0' );
		// Raw text, escaped once where it is printed: the label by esc_html() below, the tooltip by
		// WP_Admin_Bar (it runs esc_attr() on meta['title']). Escaping here too showed &#039; in the bar.
		$label   = $enabled
			? __( 'Sandbox: On', 'easy-form-builder' )
			: __( 'Sandbox: Off', 'easy-form-builder' );
		$tooltip = $enabled
			? __( 'Development Mode is on. Click to turn it off.', 'easy-form-builder' )
			: __( 'Development Mode is off. Click to turn it on.', 'easy-form-builder' );
		$logo_url = EMSFB_PLUGIN_URL . 'includes/admin/assets/image/logo-gray.png';

		$title = sprintf(
			'<span class="efb-admin-bar-dev-mode__content"><img class="efb-admin-bar-dev-mode__logo" src="%1$s" alt="" title="%2$s" aria-hidden="true" /><span class="efb-admin-bar-dev-mode__indicator" aria-hidden="true"></span><span class="efb-admin-bar-dev-mode__label">%3$s</span></span>',
			esc_url( $logo_url ),
			esc_attr__( 'Easy Form Builder', 'easy-form-builder' ),
			esc_html( $label )
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'efb-development-mode',
				'parent' => 'top-secondary',
				'title'  => $title,
				'href'   => admin_url( 'admin.php?page=Emsfb' ),
				'meta'   => array(
					'class' => 'efb-admin-bar-dev-mode' . ( $enabled ? ' is-enabled' : ' is-disabled' ),
					'title' => $tooltip,
				),
			)
		);
	}

	/**
	 * Load one small, dependency-free asset pair only for users who can use the
	 * toolbar item. This keeps public requests and unrelated admin pages lean.
	 *
	 * @param string $hook Current admin page hook, when applicable.
	 * @return void
	 */
	public function enqueue_assets( $hook = '' ) {
		if ( ! $this->current_user_can_manage_mode() || ! is_admin_bar_showing() ) {
			return;
		}

		wp_enqueue_style(
			'efb-admin-bar-dev-mode',
			EMSFB_PLUGIN_URL . 'includes/admin/assets/css/admin-bar-dev-mode-efb.css',
			array(),
			EMSFB_PLUGIN_VERSION
		);

		wp_enqueue_script(
			'efb-admin-bar-dev-mode',
			EMSFB_PLUGIN_URL . 'includes/admin/assets/js/admin-bar-dev-mode-efb.js',
			array(),
			EMSFB_PLUGIN_VERSION,
			true
		);

		// The labels sit one level down, which is past the entity decoding
		// WP_Scripts::localize() does, and the script writes them with
		// textContent - so they go over as plain text (__(), not esc_html__(),
		// which turned an apostrophe into a visible &#039;) and &hellip; is
		// resolved before it is handed over. JSON encoding keeps them inert.
		wp_localize_script(
			'efb-admin-bar-dev-mode',
			'efbAdminBarDevMode',
			emsfb_decode_typographic_entities_efb(
				array(
					'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
					'nonce'       => wp_create_nonce( 'efb_toggle_development_mode' ),
					'labels'      => array(
						'on'       => __( 'Sandbox: On', 'easy-form-builder' ),
						'off'      => __( 'Sandbox: Off', 'easy-form-builder' ),
						'updating' => __( 'Updating&hellip;', 'easy-form-builder' ),
						'reload'   => __( 'Reload now', 'easy-form-builder' ),
						'close'    => __( 'Close notification', 'easy-form-builder' ),
						'error'    => __( 'Unable to change Development Mode. Please try again.', 'easy-form-builder' ),
						/* translators: G4-8: title of the question before Sandbox (Development Mode) is turned on */
						'confirmTitle' => __( 'Turn on Sandbox?', 'easy-form-builder' ),
						/* translators: G4-8: the question before Sandbox (Development Mode) is turned on */
						'confirmText'  => __( 'Payments on this site then go to the test (sandbox) servers of PayPal and the other services, so visitors cannot make real payments until you turn Sandbox off.', 'easy-form-builder' ),
						/* translators: G4-8: button; turns Sandbox (Development Mode) on */
						'confirmYes'   => __( 'Turn on Sandbox', 'easy-form-builder' ),
						'cancel'       => __( 'Cancel', 'easy-form-builder' ),
					),
				)
			)
		);
	}

	/**
	 * Toggle the persisted state. The server determines the next state rather
	 * than trusting a browser-provided value, which prevents stale tabs from
	 * setting an unexpected mode.
	 *
	 * @return void
	 */
	public function toggle_development_mode() {
		if ( ! check_ajax_referer( 'efb_toggle_development_mode', 'nonce', false ) || ! $this->current_user_can_manage_mode() ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to change Development Mode.', 'easy-form-builder' ),
				),
				403
			);
		}

		$current = '1' === (string) get_option( 'emsfb_dev_mode', '0' );
		$enabled = ! $current;

		// G4-8: turning Sandbox on (payments go to test servers) needs the toolbar's confirmation; off does not.
		if ( $enabled && ( ! isset( $_POST['confirm'] ) || '1' !== sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) ) ) {
			wp_send_json_error(
				array(
					/* translators: G4-8: the request to turn Sandbox on came without the confirmation */
					'message' => __( 'Confirm before turning on Sandbox.', 'easy-form-builder' ),
				),
				400
			);
		}

		if ( ! update_option( 'emsfb_dev_mode', $enabled ? '1' : '0' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Unable to change Development Mode. Please try again.', 'easy-form-builder' ),
				),
				500
			);
		}

		$message = $enabled
			? __( 'Development Mode is enabled. Reload this page to use sandbox services.', 'easy-form-builder' )
			: __( 'Development Mode is disabled. Reload this page to use production services.', 'easy-form-builder' );

		wp_send_json_success(
			array(
				'enabled' => $enabled,
				'message' => $message,
			)
		);
	}
}
