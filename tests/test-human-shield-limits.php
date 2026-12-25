<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/*
 * Human Shield: which requests it looks at, and what its limits count, on the real site:
 *  - a protected route is the same route in every spelling WordPress accepts;
 *  - the limits "per IP" of the confirmation code box, the reply box and the code requests count the address, whatever
 *    form number a request names; the limit per confirmation code counts the entry, however its code is written;
 *  - the submit limit stays per form (an office that sends two forms is not one visitor), and all requests of one
 *    address to a route stay within "All protected requests per IP/min";
 *  - the form a request counts for is the one the form handler reads from it, however its number is written;
 *  - payments/create stores an entry like message/add, so it needs a token too; payments/retry goes on with a stored
 *    payment (its signature proves it) after that form's session has ended: it is looked at (address lists, limit of all requests), no token;
 *  - a person's own request with a valid token passes.
 *
 * Run: php tests/test-human-shield-limits.php   (EFB_WP_ROOT=<site>)
 */

define( 'WP_USE_THEMES', false );
define( 'EFB_HUMAN_SHIELD_RUNTIME', true );

require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load_or_skip();
require $wp_load;

global $wpdb;

efb_test_require_addon_dir( 'human-shield' );
foreach ( array( '', '-rate-limiter', '-detector', '-rest', '-notification-gate' ) as $part ) require_once dirname( __DIR__ ) . '/vendor/human-shield/class-Emsfb-human-shield' . $part . '.php';

$_SERVER['HTTP_USER_AGENT'] = 'EFB-Shield-Limits-Test/1.0';
$shield   = Emsfb\Emsfb_Human_Shield::instance();
$original = get_option( 'emsfb_human_shield_settings', null );
$server0  = $_SERVER;
$SID      = 'hslimit' . substr( md5( uniqid( '', true ) ), 0, 12 );
$TRACK    = 'HSL' . strtoupper( substr( md5( uniqid( '', true ) ), 0, 8 ) );
$stts     = $wpdb->prefix . 'emsfb_stts_';
$msg      = $wpdb->prefix . 'emsfb_msg_';
$FORM     = 987654001; // no such form: only the counters see it
register_shutdown_function( static function () use ( $original, $server0, $wpdb, $SID, $TRACK, $stts, $msg ) {
	$wpdb->delete( $stts, array( 'sid' => $SID ) );
	$wpdb->delete( $msg, array( 'track' => $TRACK ) );
	if ( $original === null ) delete_option( 'emsfb_human_shield_settings' );
	else update_option( 'emsfb_human_shield_settings', $original );
	$_SERVER = $server0;
} );

$pass = 0; $fail = 0;
$t = function ( $label, $ok, $detail = '' ) use ( &$pass, &$fail ) {
	$ok ? $pass++ : $fail++;
	echo ( $ok ? '[PASS] ' : '[FAIL] ' ) . $label . ( $ok ? '' : ' -> ' . ( is_string( $detail ) ? $detail : wp_json_encode( $detail ) ) ) . "\n";
};

$shield->maybe_create_tables();
$s = array_merge( $shield->defaults(), array( 'enabled' => 1, 'mode' => 'soft_block', 'ip_allowlist' => '', 'ip_blocklist' => '', 'trusted_proxy_headers' => 0 ) );
$shield->update_settings( $s );
$prop = ( new ReflectionObject( $shield ) )->getProperty( 'rest' );
$prop->setAccessible( true );
$rest = $prop->getValue( $shield );
if ( ! $rest ) { echo "SKIP: Human Shield runtime is off (enable the add-on / AdnHSH).\n"; exit( 0 ); }

$net = wp_rand( 1, 250 );
$ip = 0;
$fresh_ip = function () use ( &$ip, $net ) { $_SERVER['REMOTE_ADDR'] = '10.77.' . $net . '.' . ( ++$ip ); };
$req = function ( $route, $body, $headers = array() ) {
	$r = new WP_REST_Request( 'POST', $route );
	$r->set_header( 'Content-Type', 'application/json' );
	$r->set_body( wp_json_encode( $body ) );
	foreach ( $headers as $k => $v ) $r->set_header( $k, $v );
	return $r;
};
$server = rest_get_server();
$code = function ( $r ) use ( $rest, $server ) {
	$g = $rest->guard_efb_rest( null, $server, $r );
	if ( ! is_object( $g ) ) return 'pass';
	$h = $g->get_headers();
	return empty( $h['Retry-After'] ) ? 'refused' : 'limited';
};
$passes = function ( $n, $make ) use ( $code ) { $ok = 0; for ( $i = 0; $i < $n; $i++ ) if ( $code( $make( $i ) ) === 'pass' ) $ok++; return $ok; };

/* ---------------------------------------------------------------- one route, every spelling */
foreach ( array(
	'/Emsfb/v1/forms/message/add', '/Emsfb/v1/forms/Message/add', '/emsfb/V1/FORMS/MESSAGE/ADD', "/Emsfb/v1/forms/message/add\n",
	'/Emsfb/v1/Forms/file/upload', '/Emsfb/v1/Verify/Send', '/Emsfb/v1/forms/Payment/stripe/card/add', '/EMSFB/v1/forms/payment/paypal/capture',
	'/Emsfb/v1/payments/create', '/emsfb/v1/Payments/Create',
) as $route ) {
	$fresh_ip();
	$t( 'no token: refused on ' . wp_json_encode( $route ), $code( $req( $route, array( 'form_id' => $FORM ) ) ) === 'refused' );
}
$fresh_ip();
$t( 'the public key of Stripe is not looked at, in any spelling', $code( $req( '/Emsfb/v1/forms/payment/stripe/pkey', array() ) ) === 'pass' && $code( $req( '/Emsfb/v1/forms/payment/Stripe/PKey', array() ) ) === 'pass' );
$t( 'other routes are not looked at', $code( $req( '/Emsfb/v1/verify/check', array() ) ) === 'pass' && $code( $req( '/wp/v2/posts', array() ) ) === 'pass' && $code( $req( '/Emsfb/v1/forms/session/prepare', array() ) ) === 'pass' );

$t( 'the other payment routes are not looked at', $code( $req( '/Emsfb/v1/payments/poll', array() ) ) === 'pass' && $code( $req( '/Emsfb/v1/payments/quote', array() ) ) === 'pass' && $code( $req( '/Emsfb/v1/payments/webhook/stripe', array() ) ) === 'pass' );

/* ---------------------------------------------------------------- the limits per address */
$get = '/Emsfb/v1/forms/response/get';
$fresh_ip();
$n = $passes( 14, function ( $i ) use ( $req, $get ) { return $req( $get, array( 'value' => 'X' . $i ) ); } );
$t( 'code lookups: 10 a minute from one address', $n === 10, (string) $n );
$fresh_ip();
$n = $passes( 14, function ( $i ) use ( $req, $get ) { return $req( $get, array( 'value' => 'X' . $i, 'form_id' => 1 + $i ) ); } );
$t( 'code lookups: still 10 when each names another form', $n === 10, (string) $n );
$fresh_ip();
$n = $passes( 14, function ( $i ) use ( $req, $get ) { return $req( $get, array( 'value' => 'X' . $i ), array( $i % 2 ? 'form_id' : 'x_efb_form_id' => (string) ( 1 + $i ) ) ); } );
$t( 'code lookups: still 10 when the form is named in a header', $n === 10, (string) $n );
$fresh_ip();
$n = $passes( 14, function ( $i ) use ( $req, $get ) { return $req( substr( $get, 0, -3 ) . ( $i & 1 ? 'G' : 'g' ) . ( $i & 2 ? 'E' : 'e' ) . ( $i & 4 ? 'T' : 't' ), array( 'value' => 'X' . $i ) ); } );
$t( 'code lookups: still 10 with the route in other letters', $n === 10, (string) $n );
$fresh_ip();
$t( 'code lookups: another address has its own budget', $code( $req( $get, array( 'value' => 'X' ) ) ) === 'pass' );

$limiter = $shield->rate_limiter;
$allowed = function ( $n, $action, $ctx ) use ( $limiter ) {
	$ok = 0; $last = '';
	for ( $i = 0; $i < $n; $i++ ) { $r = $limiter->evaluate_context( array_merge( array( 'action' => $action, 'route' => '/Emsfb/v1/' . $action, 'ip' => $_SERVER['REMOTE_ADDR'] ), $ctx( $i ) ) ); if ( ! empty( $r['allowed'] ) ) $ok++; else $last = $r['reason']; }
	return array( $ok, $last );
};
$fresh_ip();
$t( 'code requests (SMS, e-mail): 5 a minute from one address over all forms', $allowed( 8, 'verify_send', function ( $i ) use ( $FORM ) { return array( 'form_id' => $FORM + $i ); } ) === array( 5, 'rate_limited_verify_send_ip_minute' ) );
$fresh_ip();
$t( 'replies: 2 a minute from one address over all entries', $allowed( 5, 'response_add', function ( $i ) use ( $FORM ) { return array( 'form_id' => $FORM + $i, 'track' => 'none' . $i ); } ) === array( 2, 'rate_limited_response_add_ip_minute' ) );

$fresh_ip();
$n = $passes( 5, function ( $i ) use ( $req, $FORM ) { return $req( '/Emsfb/v1/payments/retry', array( 'uid' => 'u' . $i, 'sig' => 's' ), array( 'form_id' => (string) ( $FORM + $i ) ) ); } );
$t( 'trying a payment again: no token (the form handler counts the attempts)', $n === 5, (string) $n );
$bc = new ReflectionMethod( $rest, 'build_context' ); $bc->setAccessible( true );
$form_of = function ( $route, $action, $body ) use ( $bc, $rest, $req ) { return $bc->invoke( $rest, $req( $route, $body, array( 'form_id' => '77' ) ), $route, $action )['form_id']; };
$got = array();
foreach ( array( 12, '12', '012', ' 12', '+12', '12.9', '12x', '1e1' ) as $id ) $got[] = $form_of( '/Emsfb/v1/forms/message/add', 'submit', array( 'id' => $id ) );
$t( 'a submit counts for the form it is stored in, however the number is written', $got === array( 12, 12, 12, 12, 12, 12, 12, 10 ), $got );
$t( 'the same for a payment', $form_of( '/Emsfb/v1/payments/create', 'payment', array( 'id' => '012' ) ) === 12 && $form_of( '/Emsfb/v1/forms/payment/stripe/card/add', 'payment', array( 'id' => '012' ) ) === 12 );
$t( 'an upload: id is the field, fid the form', $form_of( '/Emsfb/v1/forms/file/upload', 'file_upload', array( 'id' => '7abc', 'fid' => '012' ) ) === 12 && $form_of( '/Emsfb/v1/forms/file/upload', 'file_upload', array( 'id' => '7abc', 'fid' => '12' ) ) === 12 );
$t( 'no number in the body: the form named in the header', $form_of( '/Emsfb/v1/verify/send', 'verify_send', array() ) === 77 && $form_of( '/Emsfb/v1/forms/message/add', 'submit', array( 'id' => '' ) ) === 77 );

/* ---------------------------------------------------------------- the limit per confirmation code */
$wpdb->insert( $msg, array( 'form_title_x' => 'hs limits', 'content' => '[]', 'form_id' => 0, 'track' => $TRACK, 'ip' => '10.77.0.1', 'read_' => 0, 'read_date' => current_time( 'mysql' ), 'date' => current_time( 'mysql' ) ) );
$spell = function ( $i ) use ( $TRACK ) { $o = strtolower( $TRACK ); for ( $b = 0; $b < 3; $b++ ) if ( $i >> $b & 1 ) $o[ $b ] = strtoupper( $o[ $b ] ); return $o; };
$found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT msg_id FROM `$msg` WHERE track = %s", strtolower( $TRACK ) ) ); // phpcs:ignore
if ( ! $found ) echo "NOTE: this database compares codes letter by letter; the spelling part needs one that does not.\n";
$s['response_add_track_per_hour'] = 4; $shield->update_settings( $s );
$r = $allowed( 7, 'response_add', function ( $i ) use ( $fresh_ip, $spell, $found, $TRACK, $FORM ) { $fresh_ip(); return array( 'ip' => $_SERVER['REMOTE_ADDR'], 'form_id' => $FORM + $i, 'track' => $found ? $spell( $i ) : $TRACK ); } );
$t( 'replies to one confirmation code: 4 an hour (as set here) over all addresses, form numbers and spellings', $r === array( 4, 'rate_limited_track_response_hour' ), $r );
$fresh_ip();
$t( 'another confirmation code has its own budget', $allowed( 1, 'response_add', function () { return array( 'form_id' => 1, 'track' => 'HSLother' . wp_rand() ); } )[0] === 1 );

/* ---------------------------------------------------------------- submits stay per form, all together have a cap */
$fresh_ip();
$one = $allowed( 5, 'submit', function () use ( $FORM ) { return array( 'form_id' => $FORM ); } );
$two = $allowed( 3, 'submit', function () use ( $FORM ) { return array( 'form_id' => $FORM + 1 ); } );
$t( 'submits: 3 a minute per form and address, a second form keeps its own 3', $one === array( 3, 'rate_limited_submit_ip_minute' ) && $two[0] === 3, array( $one, $two ) );
$fresh_ip();
$r = $allowed( 40, 'submit', function ( $i ) use ( $FORM ) { return array( 'form_id' => $FORM + 100 + $i ); } );
$t( 'submits: at most 30 a minute from one address over all forms (All protected requests per IP/min)', $r === array( 30, 'rate_limited_api_ip_minute' ), $r );

/* ---------------------------------------------------------------- a person passes */
$FID = (int) $wpdb->get_var( "SELECT form_id FROM {$wpdb->prefix}emsfb_form ORDER BY form_id DESC LIMIT 1" ); // phpcs:ignore
if ( $FID < 1 ) $FID = 1;
$wpdb->insert( $stts, array( 'sid' => $SID, 'fid' => $FID, 'type_' => 1, 'status' => 'open', 'ip' => '10.77.0.1', 'os' => 'x', 'browser' => 'x', 'read_date' => date( 'Y-m-d H:i:s', current_time( 'timestamp' ) + 3600 ), 'uid' => 0, 'tc' => '', 'active' => 1 ) );
$human = array( 'durationMs' => 20000, 'firstInteractionDelayMs' => 800, 'focusCount' => 5, 'inputCount' => 6, 'keyCount' => 45, 'pointerMoveCount' => 30, 'pointerDistance' => 900, 'touchCount' => 0, 'clickCount' => 3, 'scrollCount' => 2, 'pasteCount' => 0, 'fieldsTouched' => 4, 'fieldCount' => 4, 'formFieldCount' => 4, 'visibilityChanges' => 0, 'touchCapable' => false, 'webdriver' => false, 'honeypotFilled' => false );
$mint = function ( $route ) use ( $rest, $req, $FID, $SID, $human ) {
	$c = $rest->challenge( $req( '/EmsfbShield/v1/challenge', array( 'formId' => $FID, 'route' => $route, 'sid' => $SID ) ) )->get_data();
	$a = empty( $c['challengeId'] ) ? $c : $rest->attest( $req( '/EmsfbShield/v1/attest', array( 'challengeId' => $c['challengeId'], 'formId' => $FID, 'route' => $route, 'sid' => $SID, 'metrics' => $human ) ) )->get_data();
	return empty( $a['token'] ) ? wp_json_encode( $a ) : $a['token'];
};
foreach ( array( '/Emsfb/v1/forms/message/add', '/Emsfb/v1/forms/payment/stripe/card/add', '/Emsfb/v1/payments/create', '/Emsfb/v1/forms/file/upload', '/Emsfb/v1/verify/send' ) as $route ) {
	$fresh_ip();
	$token = $mint( $route );
	$again = $req( $route, array( 'id' => (string) $FID, 'sid' => $SID ), array( 'x_efb_human_token' => $token ) );
	if ( strpos( $route, 'upload' ) ) $again->set_body( wp_json_encode( array( 'id' => 'f1', 'fid' => (string) $FID, 'sid' => $SID ) ) ); // id: the field
	$t( "a person's request to $route passes once with its token", $code( $again ) === 'pass' && $code( $again ) === 'refused', $token );
}

echo "\nRESULTS: $pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
