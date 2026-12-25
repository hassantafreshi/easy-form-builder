<?php
/**
 * QA r13 N1 test helper (tests/test-notify-kill-r13.php): a mail server and a webhook endpoint that the test controls.
 * Inert unless the option efb_r13n is set (JSON or array):
 *  - every wp_mail() and every request to a URL with "r13n-hook" is recorded in efb_r13n_log (channel, recipient or
 *    idempotency key, process id) instead of being sent;
 *  - with 'hang' => N, the FIRST such send of the site hangs N seconds (a mail server that never answers), after it
 *    wrote its process id to efb_r13n_hung, so the test can kill -9 that process in the middle of the send;
 *  - with 'slow' => N, every send takes N seconds, then goes out (a slow mail server).
 * Local test site only.
 */

// QA r21 T1 (a test run is a guest on the site): this helper is there only for a test run's own processes
// (efb-e2e-0guard.php); for the owner and for visitors, and on a site without the guard, it does nothing.
if ( ! function_exists( 'efb_e2e_guest_free' ) && is_readable( __DIR__ . '/efb-e2e-0guard.php' ) ) require_once __DIR__ . '/efb-e2e-0guard.php';
if ( ! function_exists( 'efb_e2e_guest_free' ) || ! efb_e2e_guest_free() ) return;
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'efb_e2e_r13n_send' ) ) {
	function efb_e2e_r13n_send( $channel, $dest ) {
		$cfg = get_option( 'efb_r13n' );
		if ( is_string( $cfg ) ) $cfg = json_decode( $cfg, true );
		if ( ! is_array( $cfg ) ) return null;
		if ( ! empty( $cfg['hang'] ) && ! get_option( 'efb_r13n_hung' ) ) {
			update_option( 'efb_r13n_hung', array( 'pid' => getmypid(), 'ns' => efb_e2e_guest_ns(), 'channel' => $channel, 'dest' => $dest ), false );
			// Until it is killed, or the test lets it go (the option without "hang").
			for ( $end = time() + (int) $cfg['hang']; time() < $end; ) {
				sleep( 1 );
				wp_cache_delete( 'efb_r13n', 'options' );
				$now = get_option( 'efb_r13n' );
				if ( is_string( $now ) ) $now = json_decode( $now, true );
				if ( empty( $now['hang'] ) ) return false;
			}
			return false;
		}
		if ( ! empty( $cfg['slow'] ) ) sleep( (int) $cfg['slow'] );
		wp_cache_delete( 'efb_r13n_log', 'options' );
		$log   = get_option( 'efb_r13n_log', array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array( 'ch' => $channel, 'to' => $dest, 'pid' => getmypid() );
		update_option( 'efb_r13n_log', $log, false );
		return true;
	}

	add_filter(
		'pre_wp_mail',
		static function ( $pre, $atts ) {
			$to = is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'];
			$r  = efb_e2e_r13n_send( 'email', strtolower( $to ) );
			return null === $r ? $pre : $r;
		},
		PHP_INT_MAX,
		2
	);
	add_filter(
		'pre_http_request',
		static function ( $pre, $args, $url ) {
			if ( strpos( (string) $url, 'r13n-hook' ) === false ) return $pre;
			$key = isset( $args['headers']['Idempotency-Key'] ) ? (string) $args['headers']['Idempotency-Key'] : '';
			$r   = efb_e2e_r13n_send( 'webhook', $key );
			if ( null === $r ) return $pre;
			if ( ! $r ) return new WP_Error( 'http_request_failed', 'r13n: no answer' );
			return array( 'headers' => array(), 'body' => 'ok', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array() );
		},
		PHP_INT_MAX,
		3
	);
}
