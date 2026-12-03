<?php
/**
 * Plugin Name: EFB e2e P2-PAY-A second test gateway
 * Description: Test site only (tests/e2e-wp/ctl-pay-a.php mock2 1): a second test gateway "efbmock2" beside "efbmock",
 * for a form with several gateways (the visitor chooses). Same fake provider, no network, placeholder keys.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( get_option( 'efb_e2e_payments_mock' ) && get_option( 'efb_e2e_mock2' ) ) {
	add_action(
		'plugins_loaded',
		static function () {
			$f = WP_PLUGIN_DIR . '/easy-form-builder/tests/e2e-wp/mock2-gateway.php';
			if ( class_exists( '\Emsfb\Payments\Mock_Gateway' ) && is_readable( $f ) ) {
				require_once $f;
				add_action( 'efb_register_payment_gateways', static function ( $registry ) {
					$registry->register( new \Emsfb\Payments\Mock2_Gateway() );
				} );
			}
		},
		2
	);
}
