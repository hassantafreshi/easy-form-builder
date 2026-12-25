<?php
/**
 * Plugin Name: EFB e2e Access List helpers (local test site only)
 * Description: For the e2e scenario "acl" (F22). Copied by `ctl.php acl-mu`. No request leaves the machine:
 *  (1) a fake webhook at https://hooks.example.test/efb-check: it checks the signature (X-EFB-Signature, the secret
 *      of the form read back through the add-on), answers from the option efb_e2e_acl_members (identifier => answer)
 *      and records each request (the keys of the body, never the secret's value) in efb_e2e_acl_hook_log. The option
 *      efb_e2e_acl_hook_mode = down | bad | slow500 makes it fail.
 *  (2) a fake Google Sheets API for the Google Sheets add-on: a token is put in its cache by the scenario (ctl), the
 *      spreadsheet "e2e-sheet" has one tab "Members" whose rows are the option efb_e2e_acl_sheet_rows; every read is
 *      counted in efb_e2e_acl_sheet_reads. Nothing reaches oauth2.googleapis.com or sheets.googleapis.com.
 *  (3) review 2 S27: an e-mail to an address listed in the option efb_e2e_acl_mail_fail "fails" (wp_mail() answers
 *      false), after the suite's own capture recorded it.
 */
// QA r21 T1 (a test run is a guest on the site): this helper is there only for a test run's own processes
// (efb-e2e-0guard.php); for the owner and for visitors, and on a site without the guard, it does nothing.
if ( ! function_exists( 'efb_e2e_guest_free' ) && is_readable( __DIR__ . '/efb-e2e-0guard.php' ) ) require_once __DIR__ . '/efb-e2e-0guard.php';
if ( ! function_exists( 'efb_e2e_guest_free' ) || ! efb_e2e_guest_free() ) return;
add_filter(
	'pre_wp_mail',
	static function ( $pre, $atts ) {
		$fail = get_option( 'efb_e2e_acl_mail_fail', array() );
		$to   = is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'];
		return is_array( $fail ) && in_array( strtolower( trim( $to ) ), $fail, true ) ? false : $pre;
	},
	99,
	2
);
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( 'hooks.example.test' === $host ) {
			$log  = get_option( 'efb_e2e_acl_hook_log', array() );
			$log  = is_array( $log ) ? $log : array();
			$body = isset( $args['body'] ) ? (string) $args['body'] : '';
			$j    = json_decode( $body, true );
			$h    = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array();
			$ts   = isset( $h['X-EFB-Timestamp'] ) ? (string) $h['X-EFB-Timestamp'] : '';
			$sig  = isset( $h['X-EFB-Signature'] ) ? (string) $h['X-EFB-Signature'] : '';
			$fid  = is_array( $j ) && isset( $j['form_id'] ) ? (int) $j['form_id'] : 0;
			$secret = class_exists( '\Emsfb\Acl_Store' ) ? \Emsfb\Acl_Store::hook_secret( \Emsfb\Acl_Store::cfg( $fid ) ) : '';
			$ok_sig = '' !== $secret && hash_equals( 'sha256=' . hash_hmac( 'sha256', $ts . '.' . $body, $secret ), $sig );
			$log[]  = array( 'keys' => is_array( $j ) ? array_keys( $j ) : array(), 'identifier' => is_array( $j ) && isset( $j['identifier'] ) ? $j['identifier'] : null, 'has_secret' => is_array( $j ) && isset( $j['secret'] ) && '' !== $j['secret'], 'sig' => $ok_sig, 'test' => ! empty( $j['test'] ) );
			update_option( 'efb_e2e_acl_hook_log', array_slice( $log, -40 ), false );
			$mode = get_option( 'efb_e2e_acl_hook_mode', 'ok' );
			if ( 'down' === $mode ) {
				return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
			}
			if ( 'slow500' === $mode ) {
				return array( 'headers' => array(), 'body' => 'oops', 'response' => array( 'code' => 500, 'message' => 'Error' ), 'cookies' => array(), 'filename' => null );
			}
			if ( ! $ok_sig ) {
				return array( 'headers' => array(), 'body' => '{"error":"bad signature"}', 'response' => array( 'code' => 401, 'message' => 'Unauthorized' ), 'cookies' => array(), 'filename' => null );
			}
			if ( 'bad' === $mode ) {
				return array( 'headers' => array(), 'body' => '<html>not json</html>', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
			}
			$members = get_option( 'efb_e2e_acl_members', array() );
			$members = is_array( $members ) ? $members : array();
			if ( ! empty( $j['test'] ) ) {
				$ans = array( 'allow' => false, 'message' => 'test ok' );
			} else {
				$key = (string) ( $j['identifier'] ?? '' );
				$ans = isset( $members[ $key ] ) ? $members[ $key ] : array( 'allow' => false );
				// A password check on the owner's server: the member's "secret" must match.
				if ( isset( $ans['_secret'] ) ) {
					if ( ! isset( $j['secret'] ) || ! hash_equals( (string) $ans['_secret'], (string) $j['secret'] ) ) $ans = array( 'allow' => false, 'message' => 'Wrong password for the member list.' );
					unset( $ans['_secret'] );
				}
			}
			return array( 'headers' => array( 'content-type' => 'application/json' ), 'body' => wp_json_encode( $ans ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
		}
		if ( 'oauth2.googleapis.com' === $host ) {
			return array( 'headers' => array(), 'body' => '{"access_token":"e2e-fake-token","expires_in":3600}', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
		}
		if ( 'sheets.googleapis.com' === $host ) {
			update_option( 'efb_e2e_acl_sheet_reads', (int) get_option( 'efb_e2e_acl_sheet_reads', 0 ) + 1, false );
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			$res  = function ( $code, $data ) {
				return array( 'headers' => array( 'content-type' => 'application/json' ), 'body' => wp_json_encode( $data ), 'response' => array( 'code' => $code, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
			};
			if ( strpos( $path, '/v4/spreadsheets/e2e-sheet' ) !== 0 ) {
				return $res( 404, array( 'error' => array( 'message' => 'Requested entity was not found.' ) ) );
			}
			if ( strpos( $path, '/values/' ) !== false ) {
				if ( isset( $args['method'] ) && 'GET' !== strtoupper( (string) $args['method'] ) ) {
					return $res( 403, array( 'error' => array( 'message' => 'read-only test sheet' ) ) );
				}
				$rows = get_option( 'efb_e2e_acl_sheet_rows', array() );
				return $res( 200, array( 'range' => 'Members!A1:ZZ', 'majorDimension' => 'ROWS', 'values' => is_array( $rows ) ? $rows : array() ) );
			}
			return $res( 200, array( 'properties' => array( 'title' => 'E2E members' ), 'sheets' => array( array( 'properties' => array( 'title' => 'Members' ) ), array( 'properties' => array( 'title' => 'Old list' ) ) ) ) );
		}
		return $pre;
	},
	5,
	3
);
