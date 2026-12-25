<?php
/**
 * Site control for the e2e scenario "pay-a" (tests/e2e-wp/scenario-pay-a.js, P2-PAY-A: discount codes, tax and fees,
 * receipts, several gateways on one form, the payments CSV):
 *
 *   wp eval-file tests/e2e-wp/ctl-pay-a.php <command> [args]
 *
 *   mu                       copy mu-plugins/efb-e2e-pay-a.php into the site
 *   mock2 <0|1>              the second test gateway "efbmock2" on / off (placeholder keys set when on)
 *   form <single|multi> [name]
 *                            single: a payment form of efbmock (EUR) with an e-mail, a priced choice (Adult 25 /
 *                            Child 12.5), the discount code box, 10 % tax, a 1.00 fee and the receipt;
 *                            multi: the same choice with two payment fields, efbmock and efbmock2
 *   coupon <code> <percent|fixed> <value> [max_uses] [min]
 *                            a discount code (fixed: EUR), saved through Coupons::save()
 *   coupon-get <code>        the stored code (used, held)
 *   coupon-del <code>...     delete these codes if they exist (the codes the scenario types on the screen)
 *   refund <payment id>      a full refund recorded through Service::record_external_refund()
 *
 * Every command prints one JSON document on its last line. Local test site only; no real keys.
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run through WP-CLI\n" );
	exit( 1 );
}
require_once __DIR__ . '/helper-track.php'; // QA r20 T1/T4: what this command makes is recorded for the calling test run

global $wpdb;
$efb_pa_args = isset( $args ) && is_array( $args ) ? array_values( $args ) : array();
$efb_pa_cmd  = isset( $efb_pa_args[0] ) ? $efb_pa_args[0] : '';
$efb_pa_rest = array_slice( $efb_pa_args, 1 );

function efb_pa_out( $d ) {
	echo "\n" . wp_json_encode( $d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
	exit( 0 );
}

switch ( $efb_pa_cmd ) {
	case 'mu':
		if ( ! is_dir( WPMU_PLUGIN_DIR ) ) wp_mkdir_p( WPMU_PLUGIN_DIR );
		efb_pa_out( array( 'ok' => efb_e2e_site_copy( __DIR__ . '/mu-plugins/efb-e2e-pay-a.php', WPMU_PLUGIN_DIR . '/efb-e2e-pay-a.php' ) ) );
		break;

	case 'mock2':
		$on = isset( $efb_pa_rest[0] ) && '1' === $efb_pa_rest[0];
		update_option( 'efb_e2e_mock2', $on ? 1 : 0 );
		if ( $on && class_exists( '\Emsfb\Payments\Mock_Gateway' ) ) {
			require_once __DIR__ . '/mock2-gateway.php';
			$gw = new \Emsfb\Payments\Mock2_Gateway();
			// Local test placeholders of the fake provider, not real keys.
			\Emsfb\Payments\Settings::load( 'efbmock2' )->apply( $gw->settings_schema(), array( 'api_key__test' => 'mock_test_E2Ekey002', 'webhook_secret__test' => 'e2e-mock2-webhook-secret' ), 'test' );
		}
		efb_pa_out( array( 'mock2' => (int) get_option( 'efb_e2e_mock2' ) ) );
		break;

	case 'form':
		$kind = isset( $efb_pa_rest[0] ) && 'multi' === $efb_pa_rest[0] ? 'multi' : 'single';
		$name = isset( $efb_pa_rest[1] ) ? $efb_pa_rest[1] : 'Payment ' . $kind;
		$rid  = function () { return substr( str_shuffle( 'abcdefghijklmnopqrstuvwxyz0123456789' ), 0, 9 ); };
		$em = $rid(); $rad = $rid(); $o1 = $rid(); $o2 = $rid(); $pf = $rid(); $pf2 = $rid();
		$base = array( 'amount' => 0, 'size' => 100, 'required' => 0, 'label_text_size' => 'fs-6', 'label_position' => 'up', 'el_text_size' => 'fs-6', 'label_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'el_height' => 'h-d-efb', 'label_align' => 'txt-left', 'message_align' => 'justify-content-start', 'el_align' => 'justify-content-start', 'classes' => '', 'message' => '', 'placeholder' => '', 'value' => '', 'icon_input' => '' );
		$row0 = array( 'type' => 'payment', 'steps' => 1, 'formName' => $name, 'email' => 'owner@example.test', 'trackingCode' => '1', 'EfbVersion' => 2, 'button_single_text' => 'Send', 'button_Next_text' => 'Next', 'button_Previous_text' => 'Previous', 'button_Next_icon' => 'bi-chevron-right', 'button_Previous_icon' => 'bi-chevron-left', 'button_color' => 'btn-darkb', 'icon' => 'bi-ui-checks-grid', 'button_state' => 'single', 'email_to' => $em, 'show_icon' => '1', 'captcha' => '', 'sendEmail' => '0', 'stateForm' => 0, 'thank_you' => 'msg', 'thank_you_message' => array( 'icon' => 'bi-hand-thumbs-up', 'thankYou' => 'Thank you', 'done' => 'Done', 'trackingCode' => 'Confirmation Code', 'pleaseFillInRequiredFields' => 'Please fill in all required fields.' ), 'getway' => 'efbmock', 'currency' => 'eur', 'paymentmethod' => 'charge', 'dShowBg' => '1', 'btns_align' => 'justify-content-center', 'label_text_color' => 'text-labelEfb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-white', 'el_height' => 'h-d-efb',
			'pay_coupon' => '1', 'pay_tax_rate' => '10', 'pay_tax_label' => 'VAT', 'pay_fee_fixed' => '1', 'pay_fee_label' => 'Service fee', 'pay_receipt' => '1' );
		if ( 'multi' === $kind ) $row0 = array_merge( $row0, array( 'pay_tax_rate' => '', 'pay_fee_fixed' => '' ) );
		$rows = array(
			$row0,
			array( 'id_' => '1', 'type' => 'step', 'dataId' => '1', 'classes' => '', 'id' => '1', 'name' => 'Step 1', 'icon' => 'bi-ui-checks-grid', 'step' => 1, 'amount' => 5, 'EfbVersion' => 2, 'message' => '', 'label_text_size' => 'fs-5', 'el_text_size' => 'fs-5', 'label_text_color' => 'text-darkb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-darkb', 'visible' => 1 ),
			array_merge( $base, array( 'id_' => $em, 'dataId' => $em . '-id', 'type' => 'email', 'elementId' => 'email', 'name' => 'Email', 'step' => 1, 'amount' => 2, 'required' => 1, 'noti' => 1 ) ),
			array_merge( $base, array( 'id_' => $rad, 'dataId' => $rad . '-id', 'type' => 'payRadio', 'elementId' => 'payRadio', 'name' => 'Ticket', 'step' => 1, 'amount' => 3, 'required' => 1 ) ),
			array( 'id_' => $o1, 'dataId' => $o1 . '-id', 'parent' => $rad, 'type' => 'option', 'value' => 'Adult', 'id_op' => $o1, 'step' => 1, 'amount' => 4, 'price' => '25' ),
			array( 'id_' => $o2, 'dataId' => $o2 . '-id', 'parent' => $rad, 'type' => 'option', 'value' => 'Child', 'id_op' => $o2, 'step' => 1, 'amount' => 4, 'price' => '12.5' ),
			array_merge( $base, array( 'id_' => $pf, 'dataId' => $pf . '-id', 'type' => 'efbmock', 'elementId' => 'efbmock', 'name' => 'Pay by test card', 'step' => 1, 'amount' => 6 ) ),
		);
		if ( 'multi' === $kind ) $rows[] = array_merge( $base, array( 'id_' => $pf2, 'dataId' => $pf2 . '-id', 'type' => 'efbmock2', 'elementId' => 'efbmock2', 'name' => 'Pay by the second gateway', 'step' => 1, 'amount' => 7 ) );
		$json = str_replace( '"', '\\"', wp_json_encode( $rows, JSON_UNESCAPED_UNICODE ) );
		$wpdb->insert( $wpdb->prefix . 'emsfb_form', array( 'form_name' => $name, 'form_structer' => $json, 'form_email' => '', 'form_created_by' => 1, 'form_type' => 'payment' ) ); // phpcs:ignore
		efb_pa_out( array( 'form_id' => (int) $wpdb->insert_id, 'email' => $em, 'radio' => $rad, 'o1' => $o1, 'o2' => $o2, 'pf' => $pf, 'pf2' => 'multi' === $kind ? $pf2 : '' ) );
		break;

	case 'coupon':
		$code = isset( $efb_pa_rest[0] ) ? $efb_pa_rest[0] : 'SAVE10';
		$k = isset( $efb_pa_rest[1] ) && 'fixed' === $efb_pa_rest[1] ? 'fixed' : 'percent';
		$v = isset( $efb_pa_rest[2] ) ? $efb_pa_rest[2] : '10';
		$old = \Emsfb\Payments\Coupons::find( $code );
		if ( $old ) \Emsfb\Payments\Coupons::delete( $old['id'] );
		$in = array( 'code' => $code, 'kind' => $k, 'percent' => $v, 'amounts' => array( 'EUR' => $v ), 'max_uses' => isset( $efb_pa_rest[3] ) ? $efb_pa_rest[3] : '0', 'active' => 1 );
		if ( isset( $efb_pa_rest[4] ) && $efb_pa_rest[4] !== '' ) $in['min_amounts'] = array( 'EUR' => $efb_pa_rest[4] );
		efb_pa_out( \Emsfb\Payments\Coupons::save( $in ) );
		break;

	case 'coupon-get':
		efb_pa_out( \Emsfb\Payments\Coupons::find( isset( $efb_pa_rest[0] ) ? $efb_pa_rest[0] : '' ) );
		break;

	case 'coupon-del':
		$gone = array();
		foreach ( $efb_pa_rest as $code ) {
			$old = \Emsfb\Payments\Coupons::find( $code );
			if ( $old ) { \Emsfb\Payments\Coupons::delete( $old['id'] ); $gone[] = $code; }
		}
		efb_pa_out( array( 'deleted' => $gone ) );
		break;

	case 'refund':
		$p = \Emsfb\Payments\Store::get( isset( $efb_pa_rest[0] ) ? (int) $efb_pa_rest[0] : 0 );
		if ( ! $p ) efb_pa_out( array( 'error' => 'no payment' ) );
		efb_pa_out( \Emsfb\Payments\Service::record_external_refund( $p, (int) $p['amount_minor'] - (int) $p['refunded_minor'], 'e2e', 1 ) );
		break;

	default:
		efb_pa_out( array( 'error' => 'unknown command ' . $efb_pa_cmd ) );
}
