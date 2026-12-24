<?php
/**
 * Site control for the e2e scenario "pay-b" (tests/e2e-wp/scenario-pay-b.js, P2-PAY-B: recurring payments with the
 * test gateway efbmock; no network, placeholder keys):
 *
 *   wp eval-file tests/e2e-wp/ctl-pay-b.php <command> [args]
 *
 *   form <interval|charge> [row-0 overrides k=v&k=v] [name]
 *                            a payment form of efbmock (EUR): an e-mail, a priced choice (Adult 25 / Child 12.5), the
 *                            payment field; row 0's paymentmethod = the interval (charge = one-time), saved through
 *                            the builder's sanitizer and Form_Gate's save rules (so acc_lock=acl locks it)
 *   recur-opts <json|->      the test gateway's recurring options (efb_mock_recur_opts; - = all)
 *   sub <payment id>         the subscription row, its state (next_json sub) and its renewals
 *   renew <payment id> <paid|failed> [event id]
 *                            the fake provider charges the subscription again; prints the signed webhook (body,
 *                            signature) for the scenario to post to the site
 *   cancel-at-provider <payment id>
 *                            the subscription is canceled at the fake provider (as from its dashboard); prints the
 *                            signed webhook
 *
 *   leftover <form id>...    P2 review 2 S4: these forms get a 4.3.2 leftover (row 0 paymentmethod kept, no recurring keys),
 *                            then the one-time scan runs again (its flag cleared); prints what it changed
 *   row0 <form id>           the stored row 0 of a form
 *   start-retry <payment id> P2 review 2 S10: a copy of this subscription's first payment whose subscription could not be
 *                            started yet (provider unreachable, try 2 of 6 planned in an hour); prints its id
 *
 * Every command prints one JSON document on its last line. Local test site only; no real keys.
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run through WP-CLI\n" );
	exit( 1 );
}
require_once __DIR__ . '/helper-track.php'; // QA r20 T1/T4: what this command makes is recorded for the calling test run

global $wpdb;
$efb_pb_args = isset( $args ) && is_array( $args ) ? array_values( $args ) : array();
$efb_pb_cmd  = isset( $efb_pb_args[0] ) ? $efb_pb_args[0] : '';
$efb_pb_rest = array_slice( $efb_pb_args, 1 );

function efb_pb_out( $d ) {
	echo "\n" . wp_json_encode( $d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
	exit( 0 );
}

/** The signed webhook of the test gateway (its e2e webhook secret, see ctl.php pay-keys). */
function efb_pb_hook( $sub, $charge, $event, $type ) {
	$body = wp_json_encode( array( 'id' => $event, 'type' => $type, 'data' => array( 'id' => $charge !== '' ? $charge : $sub, 'subscription' => $sub ) ) );
	return array( 'body' => $body, 'sig' => hash_hmac( 'sha256', $body, 'e2e-mock-webhook-secret' ), 'url' => rest_url( 'Emsfb/v1/payments/webhook/efbmock' ) );
}

switch ( $efb_pb_cmd ) {
	case 'form':
		wp_set_current_user( 1 );
		$iv   = isset( $efb_pb_rest[0] ) && in_array( $efb_pb_rest[0], array( 'day', 'week', 'month', 'year' ), true ) ? $efb_pb_rest[0] : 'charge';
		$name = isset( $efb_pb_rest[2] ) && '' !== $efb_pb_rest[2] ? $efb_pb_rest[2] : 'Recurring ' . $iv;
		$rid  = function () { return substr( str_shuffle( 'abcdefghijklmnopqrstuvwxyz0123456789' ), 0, 9 ); };
		$em = $rid(); $rad = $rid(); $o1 = $rid(); $o2 = $rid(); $pf = $rid();
		$base = array( 'amount' => 0, 'size' => 100, 'required' => 0, 'label_text_size' => 'fs-6', 'label_position' => 'up', 'el_text_size' => 'fs-6', 'label_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'el_height' => 'h-d-efb', 'label_align' => 'txt-left', 'message_align' => 'justify-content-start', 'el_align' => 'justify-content-start', 'classes' => '', 'message' => '', 'placeholder' => '', 'value' => '', 'icon_input' => '' );
		$row0 = array( 'type' => 'payment', 'steps' => 1, 'formName' => $name, 'email' => 'owner@example.test', 'trackingCode' => '1', 'EfbVersion' => 2, 'button_single_text' => 'Send', 'button_Next_text' => 'Next', 'button_Previous_text' => 'Previous', 'button_Next_icon' => 'bi-chevron-right', 'button_Previous_icon' => 'bi-chevron-left', 'button_color' => 'btn-darkb', 'icon' => 'bi-ui-checks-grid', 'button_state' => 'single', 'email_to' => $em, 'show_icon' => '1', 'captcha' => '', 'sendEmail' => '0', 'stateForm' => 0, 'thank_you' => 'msg', 'thank_you_message' => array( 'icon' => 'bi-hand-thumbs-up', 'thankYou' => 'Thank you', 'done' => 'Done', 'trackingCode' => 'Confirmation Code', 'pleaseFillInRequiredFields' => 'Please fill in all required fields.' ), 'getway' => 'efbmock', 'currency' => 'eur', 'paymentmethod' => $iv, 'dShowBg' => '1', 'btns_align' => 'justify-content-center', 'label_text_color' => 'text-labelEfb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-white', 'el_height' => 'h-d-efb', 'pay_receipt' => '1' );
		$rows = array(
			$row0,
			array( 'id_' => '1', 'type' => 'step', 'dataId' => '1', 'classes' => '', 'id' => '1', 'name' => 'Step 1', 'icon' => 'bi-ui-checks-grid', 'step' => 1, 'amount' => 1, 'EfbVersion' => 2, 'message' => '', 'label_text_size' => 'fs-5', 'el_text_size' => 'fs-5', 'label_text_color' => 'text-darkb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-darkb', 'visible' => 1 ),
			array_merge( $base, array( 'id_' => $em, 'dataId' => $em . '-id', 'type' => 'email', 'elementId' => 'email', 'name' => 'Email', 'step' => 1, 'amount' => 2, 'required' => 1 ) ),
			array_merge( $base, array( 'id_' => $rad, 'dataId' => $rad . '-id', 'type' => 'payRadio', 'elementId' => 'payRadio', 'name' => 'Plan', 'step' => 1, 'amount' => 3, 'required' => 1 ) ),
			array( 'id_' => $o1, 'dataId' => $o1 . '-id', 'parent' => $rad, 'type' => 'option', 'value' => 'Adult', 'id_op' => $o1, 'step' => 1, 'amount' => 4, 'price' => '25' ),
			array( 'id_' => $o2, 'dataId' => $o2 . '-id', 'parent' => $rad, 'type' => 'option', 'value' => 'Child', 'id_op' => $o2, 'step' => 1, 'amount' => 4, 'price' => '12.5' ),
			array_merge( $base, array( 'id_' => $pf, 'dataId' => $pf . '-id', 'type' => 'efbmock', 'elementId' => 'efbmock', 'name' => 'Pay by test card', 'step' => 1, 'amount' => 6 ) ),
		);
		if ( isset( $efb_pb_rest[1] ) && '' !== $efb_pb_rest[1] ) {
			foreach ( explode( '&', $efb_pb_rest[1] ) as $kv ) {
				list( $k, $v ) = array_pad( explode( '=', $kv, 2 ), 2, '' );
				$rows[0][ $k ] = urldecode( $v );
			}
		}
		$fn = get_efbFunction();
		$clean = $fn->sanitize_obj_msg_efb( $rows );
		if ( class_exists( '\Emsfb\Form_Gate' ) ) $clean = \Emsfb\Form_Gate::normalize_form_settings( $clean, null );
		$json = str_replace( '"', '\\"', wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) );
		$wpdb->insert( $wpdb->prefix . 'emsfb_form', array( 'form_name' => $name, 'form_structer' => $json, 'form_email' => '', 'form_type' => 'payment', 'form_created_by' => '1', 'form_access_by' => '', 'form_create_date' => current_time( 'mysql' ), 'status' => 1 ) ); // phpcs:ignore
		$fid = (int) $wpdb->insert_id;
		do_action( 'efb_form_created', $fid, $clean, array( 'form_id' => $fid, 'source' => 'e2e', 'user_id' => 1 ) );
		efb_pb_out( array( 'form_id' => $fid, 'email' => $em, 'radio' => $rad, 'o1' => $o1, 'o2' => $o2, 'pf' => $pf, 'row0' => $clean[0] ) );
		break;

	case 'leftover':
		foreach ( $efb_pb_rest as $fid ) {
			$f = \Emsfb\Payments\Legacy_Migration::read_form( (int) $fid );
			$rows = $f['rows'];
			foreach ( array( 'pay_recur_count', 'pay_trial_days', 'pay_setup_fee', 'pay_recur_coupon', 'pay_recur_was' ) as $k ) unset( $rows[0][ $k ] );
			$wpdb->update( $wpdb->prefix . 'emsfb_form', array( 'form_structer' => str_replace( '"', '\\"', wp_json_encode( $rows, JSON_UNESCAPED_UNICODE ) ) ), array( 'form_id' => (int) $fid ) );
		}
		delete_option( \Emsfb\Payments\Recur_Leftover::LOG );
		efb_pb_out( array( 'changed' => \Emsfb\Payments\Recur_Leftover::run(), 'log' => \Emsfb\Payments\Recur_Leftover::log() ) );
		break;

	case 'row0':
		$f = \Emsfb\Payments\Legacy_Migration::read_form( isset( $efb_pb_rest[0] ) ? (int) $efb_pb_rest[0] : 0 );
		efb_pb_out( array( 'row0' => $f ? $f['rows'][0] : null, 'backup' => (bool) get_option( \Emsfb\Payments\Recur_Leftover::BAK . (int) ( $efb_pb_rest[0] ?? 0 ) ) ) );
		break;

	case 'start-retry':
		$src = \Emsfb\Payments\Store::get( isset( $efb_pb_rest[0] ) ? (int) $efb_pb_rest[0] : 0 );
		if ( ! $src ) efb_pb_out( array( 'error' => 'no payment' ) );
		$row = \Emsfb\Payments\Store::insert( array( 'form_id' => $src['form_id'], 'field_id' => $src['field_id'], 'msg_id' => $src['msg_id'], 'track' => $src['track'], 'gateway' => $src['gateway'], 'mode' => $src['mode'], 'kind' => 'subscription',
			'amount_minor' => $src['amount_minor'], 'currency' => $src['currency'], 'quote' => $src['quote'], 'attempt_key' => wp_generate_uuid4(), 'gateway_ref' => 'mck_retry' . wp_rand( 1000, 99999 ) ) );
		$id = $row ? (int) $row['id'] : 0;
		$sub = array( 'status' => 'pending', 'start_tries' => 2, 'start_retry_at' => time() + 3600, 'start_error' => 'http_503' );
		$wpdb->update( \Emsfb\Payments\Store::table( 'emsfb_pmt_' ), array( 'status' => 'paid', 'paid_at' => gmdate( 'Y-m-d H:i:s' ), 'next_json' => wp_json_encode( array( 'sub' => $sub, 'sub_closed' => 0 ) ) ), array( 'id' => (int) $id ) );
		efb_pb_out( array( 'id' => (int) $id ) );
		break;

	case 'recur-opts':
		$v = isset( $efb_pb_rest[0] ) ? $efb_pb_rest[0] : '-';
		if ( '-' === $v ) delete_option( 'efb_mock_recur_opts' );
		else update_option( 'efb_mock_recur_opts', json_decode( $v, true ) );
		efb_pb_out( array( 'opts' => get_option( 'efb_mock_recur_opts', null ) ) );
		break;

	case 'sub':
		$p = \Emsfb\Payments\Store::get( isset( $efb_pb_rest[0] ) ? (int) $efb_pb_rest[0] : 0 );
		if ( ! $p ) efb_pb_out( array( 'error' => 'no payment' ) );
		$sp = \Emsfb\Payments\Subscriptions::of( $p );
		efb_pb_out( array(
			'id' => (int) $sp['id'], 'kind' => $sp['kind'], 'status' => $sp['status'], 'sub_ref' => $sp['gateway_sub_ref'], 'amount_minor' => (int) $sp['amount_minor'],
			'sub' => \Emsfb\Payments\Subscriptions::data( $sp ), 'plan' => \Emsfb\Payments\Subscriptions::plan( $sp ),
			'renewals' => array_map( function ( $r ) { return array( 'id' => (int) $r['id'], 'status' => $r['status'], 'amount_minor' => (int) $r['amount_minor'], 'ref' => $r['gateway_ref'] ); }, \Emsfb\Payments\Subscriptions::renewals( $sp['id'] ) ),
			'manage' => \Emsfb\Payments\Subscriptions::manage_link( $sp ),
		) );
		break;

	case 'renew':
		$p = \Emsfb\Payments\Store::get( isset( $efb_pb_rest[0] ) ? (int) $efb_pb_rest[0] : 0 );
		$sp = $p ? \Emsfb\Payments\Subscriptions::of( $p ) : null;
		if ( ! $sp ) efb_pb_out( array( 'error' => 'no subscription' ) );
		$st = isset( $efb_pb_rest[1] ) && 'failed' === $efb_pb_rest[1] ? 'failed' : 'paid';
		$ch = \Emsfb\Payments\Mock_Provider::renew( $sp['gateway_sub_ref'], $st );
		efb_pb_out( array( 'charge' => $ch ) + efb_pb_hook( $sp['gateway_sub_ref'], $ch, isset( $efb_pb_rest[2] ) ? $efb_pb_rest[2] : 'ev_e2e_' . $ch, $st === 'paid' ? 'charge.succeeded' : 'charge.failed' ) );
		break;

	case 'cancel-at-provider':
		$p = \Emsfb\Payments\Store::get( isset( $efb_pb_rest[0] ) ? (int) $efb_pb_rest[0] : 0 );
		$sp = $p ? \Emsfb\Payments\Subscriptions::of( $p ) : null;
		if ( ! $sp ) efb_pb_out( array( 'error' => 'no subscription' ) );
		\Emsfb\Payments\Mock_Provider::set_sub( $sp['gateway_sub_ref'], array( 'status' => 'canceled', 'canceled_at' => time() ) );
		efb_pb_out( efb_pb_hook( $sp['gateway_sub_ref'], '', 'ev_e2e_cancel_' . $sp['id'], 'subscription.deleted' ) );
		break;

	default:
		efb_pb_out( array( 'error' => 'unknown command ' . $efb_pb_cmd ) );
}
