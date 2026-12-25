<?php
/**
 * Plugin Name: EFB e2e pay-steps switch
 * Description: Test site only (tests/e2e-wp/ctl-pay-steps.php no-gateways 1): every payment gateway hidden from the
 * payment framework, as on a site whose gateway add-ons are all switched off (QA3-005).
 */
// QA r21 T1 (a test run is a guest on the site): this helper is there only for a test run's own processes
// (efb-e2e-0guard.php); for the owner and for visitors, and on a site without the guard, it does nothing.
if ( ! function_exists( 'efb_e2e_guest_free' ) && is_readable( __DIR__ . '/efb-e2e-0guard.php' ) ) require_once __DIR__ . '/efb-e2e-0guard.php';
if ( ! function_exists( 'efb_e2e_guest_free' ) || ! efb_e2e_guest_free() ) return;
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
add_filter(
	'efb_payment_gateways',
	static function ( $all ) {
		return get_option( 'efb_e2e_no_gateways' ) ? array() : $all;
	},
	999
);
