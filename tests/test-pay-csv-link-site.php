<?php
/**
 * P2 review R5 (BUGS-FOUND "P2 review"): the payments list's CSV link (Export::url()) carries the list's filters.
 * add_query_arg() does not encode the values it adds, so a search for "jane+shop@example.com" came back as
 * "jane shop@example.com", one with "&" was cut and one with "#" lost the rest (and the nonce) to the fragment.
 * Each filter must come back from the link exactly as typed, with the export action and its nonce.
 *
 * Run: php tests/test-pay-csv-link-site.php        (needs WordPress: tests/wp-env.php)
 */

require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load();
if ( ! is_readable( $wp_load ) ) {
	echo "[SKIP] WordPress bootstrap was not found at {$wp_load}\n";
	exit( 0 );
}
if ( ! defined( 'WP_ADMIN' ) ) define( 'WP_ADMIN', true );
require_once $wp_load;
if ( ! defined( 'EMSFB_PLUGIN_DIRECTORY' ) || ! class_exists( '\\Emsfb\\Payments\\Export' ) ) {
	foreach ( array( 'class-Emsfb-payment-admin.php', 'class-Emsfb-payment-admin-extra.php' ) as $f ) {
		if ( defined( 'EMSFB_PLUGIN_DIRECTORY' ) && is_readable( EMSFB_PLUGIN_DIRECTORY . 'includes/payments/' . $f ) ) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/payments/' . $f;
	}
}
if ( ! class_exists( '\\Emsfb\\Payments\\Export' ) ) {
	echo "[SKIP] Easy Form Builder's payments are not loaded in this WordPress installation.\n";
	exit( 0 );
}

$passed = 0;
$failed = 0;
function efb_csv_check( $label, $got, $want ) {
	global $passed, $failed;
	if ( $got === $want ) { $passed++; echo "[PASS] {$label}\n"; return; }
	$failed++;
	echo "[FAIL] {$label}: expected " . var_export( $want, true ) . ', got ' . var_export( $got, true ) . "\n";
}
wp_set_current_user( 1 );

$cases = array(
	'a "+" in an e-mail'        => array( 'q' => 'jane+shop@example.com' ),
	'an "&" and an "="'         => array( 'q' => 'Tom & Jerry=1', 'status' => 'paid' ),
	'a "#" and a "%"'           => array( 'q' => 'order #12 100%' ),
	'Persian text and a space'  => array( 'q' => 'پرداخت ماهانه', 'gateway' => 'efbmock' ),
);
foreach ( $cases as $label => $f ) {
	// The link is printed in an href (wp_nonce_url() gives "&amp;"): read it as the browser does.
	$url = html_entity_decode( \Emsfb\Payments\Export::url( $f ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$frag = (string) wp_parse_url( $url, PHP_URL_FRAGMENT );
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
	$back = array();
	foreach ( array_keys( $f ) as $k ) $back[ $k ] = $q[ $k ] ?? null;
	efb_csv_check( "R5: the CSV link with {$label}: every filter comes back as typed, with the export action and a valid nonce",
		array( $back, $q['action'] ?? null, $frag, (bool) wp_verify_nonce( $q['_wpnonce'] ?? '', \Emsfb\Payments\Export::ACTION ) ),
		array( $f, \Emsfb\Payments\Export::ACTION, '', true ) );
}

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
