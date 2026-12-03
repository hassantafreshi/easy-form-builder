<?php
/**
 * PAY-2 (BUGS-FOUND row 142), on a test site: the submit validator (forms/message/add) gives a paySelect answer the
 * price of the stored option, as it does for payRadio. Before, the paySelect row lost its price (the attribute
 * allow-list drops it and nothing put the stored one back), so the entry, the e-mail and the CSV showed the choice
 * without its price while a payRadio answer kept it. A price the browser sends is never kept.
 *
 * Needs WordPress (tests/wp-env.php: EFB_WP_ROOT or EFB_E2E_SITE_DIR); [SKIP] without it. The form it makes and its
 * entries are deleted at the end.
 *
 * Run: EFB_WP_ROOT=/path/to/site php tests/test-pay2-payselect-price-site.php
 */
require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load();
if ( ! is_readable( $wp_load ) ) {
	echo "[SKIP] WordPress bootstrap was not found at {$wp_load}\n";
	exit( 0 );
}
define( 'WP_USE_THEMES', false );
require_once $wp_load;
global $wpdb;

$pass = 0;
$fail = 0;
function t( $label, $got, $want ) {
	global $pass, $fail;
	if ( $got === $want ) { $pass++; echo "[PASS] {$label}\n"; return; }
	$fail++;
	echo "[FAIL] {$label}\n  got:  " . var_export( $got, true ) . "\n  want: " . var_export( $want, true ) . "\n";
}

$fn = get_efbFunction();
$form_table = $wpdb->prefix . 'emsfb_form';
$msg_table  = $wpdb->prefix . 'emsfb_msg_';
$stts_table = $wpdb->prefix . 'emsfb_stts_';
$rest_url   = get_rest_url( null ) . 'Emsfb/v1/forms/message/add';

/* Human Shield rate-limits a run of submissions from one IP: off for the run, restored after. */
$hs_raw = get_setting_Emsfb( 'raw' );
$hs = is_string( $hs_raw ) ? json_decode( str_replace( '\\', '', $hs_raw ) ) : $hs_raw;
if ( is_object( $hs ) && isset( $hs->AdnHSH ) && $hs->AdnHSH ) {
	$hs_was = $hs->AdnHSH;
	$hs->AdnHSH = 0;
	$fn->set_setting_Emsfb( $hs, $hs->emailSupporter ?? '' );
	register_shutdown_function( function () use ( $fn, $hs_was ) {
		$raw = get_setting_Emsfb( 'raw' );
		$s = is_string( $raw ) ? json_decode( str_replace( '\\', '', $raw ) ) : $raw;
		if ( is_object( $s ) ) { $s->AdnHSH = $hs_was; $fn->set_setting_Emsfb( $s, $s->emailSupporter ?? '' ); }
	} );
}

$f = function ( $id, $type, $extra = array() ) {
	return array_merge( array( 'id_' => $id, 'dataId' => $id . '-id', 'type' => $type, 'id' => '', 'name' => 'Field ' . $id, 'required' => false, 'amount' => 2, 'step' => '1' ), $extra );
};
$o = function ( $id, $parent, $value, $price ) {
	return array( 'id_' => $id, 'dataId' => $id . '-id', 'parent' => $parent, 'type' => 'option', 'value' => $value, 'id_op' => $id, 'step' => '1', 'amount' => 2, 'price' => $price );
};
$wpdb->insert( $form_table, array(
	'form_name'        => 'PAY-2 paySelect',
	'form_structer'    => wp_json_encode( array(
		array( 'type' => 'form', 'steps' => 1, 'formName' => 'PAY-2 paySelect', 'captcha' => false, 'thank_you' => 'msg',
			'thank_you_message' => array( 'thankYou' => 'ok', 'done' => 'ok' ), 'email' => get_option( 'admin_email' ), 'sendEmail' => false, 'trackingCode' => true, 'currency' => 'usd' ),
		array( 'id_' => '1', 'type' => 'step', 'dataId' => '1', 'id' => '1', 'name' => 'Step', 'step' => '1', 'amount' => 1, 'visible' => 1 ),
		$f( 'ps1', 'paySelect', array( 'name' => 'Plan' ) ),
		$o( 'ps1o1', 'ps1', 'Gold', '30' ),
		$o( 'ps1o2', 'ps1', 'Silver', '12.5' ),
		$f( 'pr1', 'payRadio', array( 'name' => 'Size' ) ),
		$o( 'pr1o1', 'pr1', 'Large', '7' ),
	), JSON_UNESCAPED_UNICODE ),
	'form_email'       => get_option( 'admin_email' ),
	'form_created_by'  => get_current_user_id(),
	'form_type'        => 'form',
	'form_create_date' => current_time( 'mysql' ),
) );
$fid = (int) $wpdb->insert_id;
$sids = array();
register_shutdown_function( function () use ( $wpdb, $fid, &$sids, $form_table, $msg_table, $stts_table ) {
	$wpdb->query( $wpdb->prepare( "DELETE FROM `$msg_table` WHERE form_id = %d", $fid ) );
	$wpdb->delete( $form_table, array( 'form_id' => $fid ) );
	foreach ( $sids as $sid ) $wpdb->query( $wpdb->prepare( "DELETE FROM `$stts_table` WHERE sid = %s", $sid ) );
} );

/** Posts the rows; returns the stored rows (or null when refused). */
$submit = function ( $rows ) use ( $wpdb, $fn, $fid, $rest_url, $msg_table, &$sids ) {
	$before = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(msg_id),0) FROM `$msg_table` WHERE form_id = %d", $fid ) );
	$sid = $fn->efb_code_validate_create( $fid, 0, 'visit', 0 );
	$sids[] = $sid;
	$res = wp_remote_post( $rest_url, array( 'timeout' => 30, 'sslverify' => false,
		'headers' => array( 'Content-Type' => 'application/json', 'X-WP-Nonce' => wp_create_nonce( 'wp_rest' ), 'sid' => $sid, 'form-id' => (string) $fid ),
		'body' => wp_json_encode( array( 'id' => (string) $fid, 'sid' => $sid, 'page_id' => '0', 'url' => home_url( '/' ), 'value' => wp_json_encode( $rows ), 'type' => 'form', 'name' => 'test' ) ) ) );
	if ( is_wp_error( $res ) ) { echo '[INFO] ' . $res->get_error_message() . "\n"; return null; }
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT content FROM `$msg_table` WHERE form_id = %d AND msg_id > %d ORDER BY msg_id DESC LIMIT 1", $fid, $before ) );
	if ( ! $row ) { echo '[INFO] ' . substr( (string) wp_remote_retrieve_body( $res ), 0, 300 ) . "\n"; return null; }
	$c = json_decode( str_replace( '\\', '', $row->content ), true );
	return is_array( $c ) ? $c : null;
};
$row_of = function ( $stored, $id ) {
	foreach ( (array) $stored as $r ) if ( is_array( $r ) && ( $r['id_'] ?? '' ) === $id ) return $r;
	return null;
};

$s = $submit( array(
	array( 'id_' => 'ps1', 'name' => 'Plan', 'type' => 'paySelect', 'value' => 'Gold', 'id_ob' => 'ps1o1' ),
	array( 'id_' => 'pr1', 'name' => 'Size', 'type' => 'payRadio', 'value' => 'Large', 'id_ob' => 'pr1o1' ),
) );
t( 'the submission is stored', is_array( $s ), true );
t( 'paySelect "Gold" without a price: the stored row has the option\'s price 30', (string) ( $row_of( $s, 'ps1' )['price'] ?? '' ), '30' );
t( 'payRadio "Large" (unchanged): the stored row has the option\'s price 7', (string) ( $row_of( $s, 'pr1' )['price'] ?? '' ), '7' );

$s = $submit( array( array( 'id_' => 'ps1', 'name' => 'Plan', 'type' => 'paySelect', 'value' => 'Silver', 'id_ob' => 'ps1o2', 'price' => '0.01' ) ) );
t( 'paySelect "Silver" with a browser price 0.01: the stored price is the option\'s 12.5', (string) ( $row_of( $s, 'ps1' )['price'] ?? '' ), '12.5' );

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
