<?php
/**
 * PAY00: loads the payment framework (docs/payments/PAY00-payment-framework.fa.md) on every
 * request. The classes are small and only do work when a gateway is registered.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'EMSFB_PAYMENTS_API' ) ) {
	define( 'EMSFB_PAYMENTS_API', 1 );
}

foreach ( array(
	'class-Emsfb-payment-http.php',
	'class-Emsfb-payment-store.php',
	'class-Emsfb-payment-money.php',
	'class-Emsfb-payment-secrets.php',
	'class-Emsfb-payment-gateway.php',
	'class-Emsfb-payment-registry.php',
	'payment-field-functions-efb.php',
	'class-Emsfb-payment-pricing.php',
	'class-Emsfb-payment-coupons.php',
	'class-Emsfb-payment-receipt.php',
	// P2-PAY-B: recurring payments (subscriptions and their renewals).
	'class-Emsfb-payment-subscriptions.php',
	'class-Emsfb-payment-service.php',
	'class-Emsfb-payment-frontend.php',
	// PAY-OUT step 3: the deprecated members of the legacy_gateway contract (_Public uses the trait; one more release).
	'legacy-gateway-shim-efb.php',
	// PAY-OUT step 5: the forms of the older fields move to the add-ons' framework fields (backup, log, rollback).
	'class-Emsfb-payment-legacy-migration.php',
	// P2 review 2 S4: forms from before 4.4.0 with a leftover repeat setting keep taking one-time payments (backup, notice, restore).
	'class-Emsfb-payment-recur-leftover.php',
) as $efb_pay_file ) {
	require_once __DIR__ . '/' . $efb_pay_file;
}
unset( $efb_pay_file );

if ( is_admin() && is_readable( __DIR__ . '/class-Emsfb-payment-admin.php' ) ) {
	require_once __DIR__ . '/class-Emsfb-payment-admin.php';
	\Emsfb\Payments\Admin::register();
	// Phase 2: Payments → Discount codes, and the payments CSV.
	require_once __DIR__ . '/class-Emsfb-payment-admin-extra.php';
	\Emsfb\Payments\Admin_Coupons::register();
}

// Core ships no gateway: every gateway is an add-on that registers on efb_register_payment_gateways.
\Emsfb\Payments\Legacy_Migration::register();
\Emsfb\Payments\Recur_Leftover::register();

// Phase 2: a discount code's uses follow the payment's status; the payer's receipt once paid.
\Emsfb\Payments\Coupons::register();
\Emsfb\Payments\Receipt::register();
\Emsfb\Payments\Subscriptions::register();
add_action( 'emsfb_pmt_reconcile', array( '\Emsfb\Payments\Service', 'reconcile' ) );
// PAY00 §9: the webhook through the front door (?efb_pay_webhook=<gateway>) for hosts that block the REST API.
add_action( 'parse_request', array( '\Emsfb\Payments\Routes', 'fallback_webhook' ), 0 );
add_action( 'emsfb_pmt_finalize', array( '\Emsfb\Payments\Service', 'finalize_by_id' ) );
// Back-up run of the reconcile job, once a day, also when no single event is queued.
add_action( 'emsfb_daily_maintenance', array( '\Emsfb\Payments\Service', 'reconcile' ) );
// F13: entries deleted or anonymized → their payment rows are anonymized (amount and reference kept).
add_action( 'efb_entries_purged', array( '\Emsfb\Payments\Store', 'on_entries_purged' ), 10, 3 );
// Builder screens: efb_var.pay (gateways without secrets, default texts, panel labels).
add_filter( 'efb_admin_localize_vars', array( '\Emsfb\Payments\Frontend', 'localize_vars' ), 30, 2 );
// QA r21 O2: the entry viewer (Entries screen, Confirmation Code page) gets the names of the gateways, their methods
// and the statuses for a reader (Payment_Row::names_map()), just before its script.
$efb_pay_names = static function () {
	if ( ! wp_script_is( 'efb-response-viewer-js' ) ) return;
	if ( function_exists( 'get_efbFunction' ) ) get_efbFunction(); // functions.php: Payment_Row and the phrases
	if ( ! class_exists( '\Emsfb\Payment_Row' ) ) return;
	wp_add_inline_script( 'efb-response-viewer-js', 'window.efb_pay_names_efb=' . wp_json_encode( \Emsfb\Payment_Row::names_map(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . ';', 'before' );
};
add_action( 'admin_enqueue_scripts', $efb_pay_names, 99 );
add_action( 'wp_print_footer_scripts', $efb_pay_names, 1 );
unset( $efb_pay_names );
