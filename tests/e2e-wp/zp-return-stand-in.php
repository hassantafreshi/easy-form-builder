<?php
/* Local test site only (f11-http-lib.php temp_mu(), wp-env.js tempMu): a stand-in for ZarinPal's request.json and
 * verify.json, used by the older Persia Pay field. An authority is paid when the test says so:
 * POST efb-e2e/v1/zp-return {pay: 1} pays the newest one and answers it, with the address the bank was given (url). */
namespace Emsfb;
if ( defined( 'ABSPATH' ) && ! function_exists( 'Emsfb\\curl_init' ) ) {
	function curl_init( $u = null ) { return (object) array( 'u' => (string) $u, 'b' => '' ); }
	function curl_setopt( $c, $o, $v ) { if ( \CURLOPT_POSTFIELDS === $o ) $c->b = (string) $v; return true; }
	function curl_error( $c ) { return ''; }
	function curl_close( $c ) {}
	function curl_exec( $c ) {
		$s = (array) get_option( 'efb_e2e_payout_zr', array() );
		$b = (array) json_decode( $c->b, true );
		if ( strpos( $c->u, 'request.json' ) ) {
			$a = 'A' . str_pad( (string) wp_rand( 1, 999999999 ), 35, '0', STR_PAD_LEFT );
			$s[ $a ] = 0;
			$s['last'] = $a;
			$s['url'] = (string) ( $b['callback_url'] ?? '' );
			update_option( 'efb_e2e_payout_zr', $s, false );
			return wp_json_encode( array( 'data' => array( 'code' => 100, 'message' => 'Success', 'authority' => $a ), 'errors' => array() ) );
		}
		if ( empty( $s[ $b['authority'] ?? '' ] ) ) return wp_json_encode( array( 'data' => array(), 'errors' => array( 'code' => -51, 'message' => 'Session is not valid, session is not active paid try.' ) ) );
		return wp_json_encode( array( 'data' => array( 'code' => 100, 'message' => 'Paid', 'card_pan' => '603799******5292', 'ref_id' => 35234721 ), 'errors' => array() ) );
	}
	add_action( 'rest_api_init', function () {
		register_rest_route( 'efb-e2e/v1', 'zp-return', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => function ( $r ) {
			$s = (array) get_option( 'efb_e2e_payout_zr', array() );
			$a = isset( $s['last'] ) ? $s['last'] : '';
			if ( $a !== '' && $r['pay'] ) { $s[ $a ] = 1; update_option( 'efb_e2e_payout_zr', $s, false ); }
			return array( 'authority' => $a, 'url' => isset( $s['url'] ) ? $s['url'] : '' );
		} ) );
	} );
}
