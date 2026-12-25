<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/*
 * F02 phase 2 (P2-5): Human Shield guards the code request route /Emsfb/v1/verify/send (an SMS or an e-mail each)
 * like a submission, on the real site (docs/feature-gaps/F02-verification-otp.fa.md, phase 2):
 *  - the route is the "verify_send" action when protect_verify_send is on (the default), not guarded when it is off;
 *  - soft block / strict: a missing or forged token is refused; a token minted for verify/send with a person's
 *    metrics passes; a bot's metrics (honeypot) are blocked; a token minted for another route is refused;
 *  - the per-IP budget verify_send_ip_per_minute (default 5): the sixth request of a minute is rate limited, other
 *    addresses are not;
 *  - the account probe (exempt_check: nothing sent) passes without a token and spends nothing;
 *  - monitor mode (the add-on's default) blocks nothing;
 *  - settings: the two keys have their defaults and are sanitized; the browser side marks the route protected
 *    (unless switched off) and lets the probe through without minting a token.
 *
 * Run: php tests/test-human-shield-verify-route.php   (EFB_WP_ROOT=<site>)
 */

define( 'WP_USE_THEMES', false );
define( 'EFB_HUMAN_SHIELD_RUNTIME', true );

require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load_or_skip();
require $wp_load;

global $wpdb;

efb_test_require_addon_dir( 'human-shield' );
$vendor = dirname( __DIR__ ) . '/vendor/human-shield/';
require_once $vendor . 'class-Emsfb-human-shield.php';
require_once $vendor . 'class-Emsfb-human-shield-rate-limiter.php';
require_once $vendor . 'class-Emsfb-human-shield-detector.php';
require_once $vendor . 'class-Emsfb-human-shield-rest.php';
require_once $vendor . 'class-Emsfb-human-shield-notification-gate.php';

$_SERVER['REMOTE_ADDR']     = '203.0.113.88';
$_SERVER['HTTP_USER_AGENT'] = 'EFB-Verify-Route-Test/1.0';

$shield = Emsfb\Emsfb_Human_Shield::instance();
$shield->maybe_create_tables(); // the add-on may never have run on this site
$original_settings = get_option( 'emsfb_human_shield_settings', null );
$original_server = $_SERVER;
$SID = '';
$stts = $wpdb->prefix . 'emsfb_stts_';
register_shutdown_function( static function () use ( $original_settings, $original_server, $wpdb, &$SID, $stts ) {
	if ( $SID !== '' ) $wpdb->delete( $stts, array( 'sid' => $SID ) );
	if ( $original_settings === null ) delete_option( 'emsfb_human_shield_settings' );
	else update_option( 'emsfb_human_shield_settings', $original_settings );
	$_SERVER = $original_server;
} );

$results = array();
$t = function ( $label, $ok, $detail = '' ) use ( &$results ) { $results[] = array( $label, (bool) $ok, is_string( $detail ) ? $detail : wp_json_encode( $detail ) ); };

/* ------------------------------------------------------------------ settings */
$d = $shield->defaults();
$t( 'defaults: protect_verify_send on, verify_send_ip_per_minute 5', array( $d['protect_verify_send'], $d['verify_send_ip_per_minute'] ) === array( 1, 5 ), array( $d['protect_verify_send'] ?? null, $d['verify_send_ip_per_minute'] ?? null ) );
$san = $shield->sanitize_settings( array_merge( $d, array( 'verify_send_ip_per_minute' => 'abc', 'protect_verify_send' => '0' ) ) );
$t( 'sanitize: a budget that is not a number → 0 (limit off), the switch kept as 0', array( $san['verify_send_ip_per_minute'], $san['protect_verify_send'] ) === array( 0, 0 ), array( $san['verify_send_ip_per_minute'], $san['protect_verify_send'] ) );
$old = $shield->sanitize_settings( array( 'enabled' => 1 ) );
$t( 'settings saved by an older version (without the keys) get the defaults', array( $old['protect_verify_send'], $old['verify_send_ip_per_minute'] ) === array( 1, 5 ) );

$s = $shield->get_settings();
$s['enabled'] = 1;
$s['ip_allowlist'] = '';
$s['ip_blocklist'] = '';
$s['protect_verify_send'] = 1;
$s['verify_send_ip_per_minute'] = 5;
$shield->update_settings( $s );

$sref = new ReflectionObject( $shield );
$restProp = $sref->getProperty( 'rest' );
$restProp->setAccessible( true );
$rest = $restProp->getValue( $shield );
if ( ! $rest ) { echo "SKIP: Human Shield runtime is off (enable the add-on / AdnHSH).\n"; exit( 0 ); }
$rref = new ReflectionObject( $rest );
$call = function ( $name, $args ) use ( $rest, $rref ) { $m = $rref->getMethod( $name ); $m->setAccessible( true ); return $m->invoke( $rest, ...$args ); };

$t( 'the route is the action "verify_send"', $call( 'protected_action_for_route', array( '/Emsfb/v1/verify/send' ) ) === 'verify_send' );
$t( 'verify/check is not guarded (a code typed, nothing sent)', $call( 'protected_action_for_route', array( '/Emsfb/v1/verify/check' ) ) === false );
$s['protect_verify_send'] = 0; $shield->update_settings( $s );
$t( 'switched off: the route is not guarded (the behaviour before this version)', $call( 'protected_action_for_route', array( '/Emsfb/v1/verify/send' ) ) === false );
$s['protect_verify_send'] = 1; $shield->update_settings( $s );

/* ------------------------------------------------------------------ a live session */
$FID = (int) $wpdb->get_var( "SELECT form_id FROM {$wpdb->prefix}emsfb_form ORDER BY form_id DESC LIMIT 1" );
if ( $FID < 1 ) $FID = 1;
$SID = 'vrfroute' . substr( md5( uniqid( '', true ) ), 0, 12 );
$wpdb->insert( $stts, array( 'sid' => $SID, 'fid' => $FID, 'type_' => 1, 'status' => 'open', 'ip' => '203.0.113.88', 'os' => 'x', 'browser' => 'x',
	'read_date' => date( 'Y-m-d H:i:s', current_time( 'timestamp' ) + 3600 ), 'uid' => 0, 'tc' => '', 'active' => 1 ) );

$human = array( 'durationMs' => 20000, 'firstInteractionDelayMs' => 800, 'focusCount' => 5, 'inputCount' => 6, 'keyCount' => 45, 'pointerMoveCount' => 30, 'pointerDistance' => 900, 'touchCount' => 0, 'clickCount' => 3, 'scrollCount' => 2, 'pasteCount' => 0, 'fieldsTouched' => 4, 'fieldCount' => 4, 'formFieldCount' => 4, 'visibilityChanges' => 0, 'touchCapable' => false, 'webdriver' => false, 'honeypotFilled' => false );
$bot = array( 'durationMs' => 4000, 'firstInteractionDelayMs' => 300, 'focusCount' => 1, 'inputCount' => 0, 'keyCount' => 0, 'pointerMoveCount' => 1, 'pointerDistance' => 5, 'touchCount' => 0, 'clickCount' => 2, 'scrollCount' => 0, 'pasteCount' => 0, 'fieldsTouched' => 0, 'fieldCount' => 6, 'formFieldCount' => 6, 'visibilityChanges' => 0, 'touchCapable' => false, 'webdriver' => false, 'honeypotFilled' => true );
$json_req = function ( $route, $body ) { $r = new WP_REST_Request( 'POST', $route ); $r->set_header( 'Content-Type', 'application/json' ); $r->set_body( wp_json_encode( $body ) ); return $r; };
$mint = function ( $route, $metrics ) use ( $rest, $json_req, $FID, &$SID ) {
	$ch = $rest->challenge( $json_req( '/EmsfbShield/v1/challenge', array( 'formId' => $FID, 'route' => $route, 'sid' => $SID ) ) )->get_data();
	if ( empty( $ch['success'] ) ) return array( 'err' => 'challenge:' . wp_json_encode( $ch ) );
	$at = $rest->attest( $json_req( '/EmsfbShield/v1/attest', array( 'challengeId' => $ch['challengeId'], 'formId' => $FID, 'route' => $route, 'sid' => $SID, 'metrics' => $metrics ) ) )->get_data();
	if ( empty( $at['success'] ) ) return array( 'err' => 'attest:' . wp_json_encode( $at ) );
	return array( 'token' => $at['token'], 'score' => (int) $at['score'] );
};
// The request as verify-efb.js sends it: form_id in the body, sid and form-id headers.
$send = function ( $token, $extra = array() ) use ( $FID, &$SID ) {
	$r = new WP_REST_Request( 'POST', '/Emsfb/v1/verify/send' );
	$r->set_header( 'Content-Type', 'application/json' );
	$r->set_body( wp_json_encode( array_merge( array( 'form_id' => $FID, 'field_id' => 'mob1', 'destination' => '+989121234567', 'runtime_token' => 'x' ), $extra ) ) );
	$r->set_header( 'sid', $SID );
	$r->set_header( 'form_id', (string) $FID );
	if ( $token !== '' ) $r->set_header( 'x_efb_human_token', $token );
	return $r;
};
$server = rest_get_server();
$guard = function ( $req ) use ( $call, $server ) { return $call( 'guard_efb_rest', array( null, $server, $req ) ); };
$ip = 10;
$fresh_ip = function () use ( &$ip ) { $_SERVER['REMOTE_ADDR'] = '198.51.100.' . ( ++$ip ); };

foreach ( array( 'soft_block', 'strict' ) as $mode ) {
	$s['mode'] = $mode; $shield->update_settings( $s );
	$fresh_ip();
	$g = $guard( $send( '' ) );
	$t( "[$mode] no token → refused", is_object( $g ), $g ? wp_json_encode( $g->get_data() ) : 'allowed' );
	$fresh_ip();
	$g = $guard( $send( 'eyJmb3JnZWQiOnRydWV9.' . str_repeat( 'a', 43 ) ) );
	$t( "[$mode] a forged token → refused", is_object( $g ) );
	$fresh_ip();
	$ok = $mint( '/Emsfb/v1/verify/send', $human );
	if ( isset( $ok['err'] ) ) $t( "[$mode] token for verify/send", false, $ok['err'] );
	else { $g = $guard( $send( $ok['token'] ) ); $t( "[$mode] a person's token for verify/send → allowed (score {$ok['score']})", null === $g, $g ? wp_json_encode( $g->get_data() ) : 'allowed' ); }
	$fresh_ip();
	$bad = $mint( '/Emsfb/v1/verify/send', $bot );
	if ( isset( $bad['err'] ) ) $t( "[$mode] bot token mint", false, $bad['err'] );
	else { $g = $guard( $send( $bad['token'] ) ); $t( "[$mode] a bot's token (honeypot, no typing) → blocked", is_object( $g ) ); }
	$fresh_ip();
	$other = $mint( '/Emsfb/v1/forms/message/add', $human );
	if ( isset( $other['err'] ) ) $t( "[$mode] submit token mint", false, $other['err'] );
	else { $g = $guard( $send( $other['token'] ) ); $t( "[$mode] a token minted for the submit route is not accepted for verify/send", is_object( $g ) ); }
	$fresh_ip();
	$g = $guard( $send( '', array( 'exempt_check' => 1 ) ) );
	$t( "[$mode] the account probe (exempt_check, nothing sent) passes without a token", null === $g );
}

/* ------------------------------------------------------------------ a long form, the code asked early */
// A person on a 20-field form asks for the code 8 seconds in: the whole form's fill-time floor (24 s) does not apply
// to the code request; the same metrics at the final submit are still "too fast".
$early = array_merge( $human, array( 'durationMs' => 8000, 'formFieldCount' => 20, 'fieldCount' => 20, 'fieldsTouched' => 1 ) );
$sc = $shield->detector->score( $early, array( 'route' => '/Emsfb/v1/verify/send', 'sid' => $SID, 'form_id' => $FID ) );
$ss = $shield->detector->score( $early, array( 'route' => '/Emsfb/v1/forms/message/add', 'sid' => $SID, 'form_id' => $FID ) );
$t( 'a code request 8 s into a 20-field form is not "too fast" (score at least the quarantine line)', ! in_array( 'too_fast', $sc['reasons'], true ) && $sc['score'] >= (int) $s['quarantine_score_below'], $sc );
$t( 'the same metrics at the final submit are still "too fast"', in_array( 'too_fast', $ss['reasons'], true ), $ss );

/* ------------------------------------------------------------------ the per-IP budget */
$fresh_ip();
$ctx = array( 'route' => '/Emsfb/v1/verify/send', 'action' => 'verify_send', 'form_id' => $FID, 'sid' => $SID, 'ip' => $_SERVER['REMOTE_ADDR'], 'ua' => 'x', 'payload_hash' => 'x', 'track' => '' );
$n = 0; $last = null;
for ( $i = 0; $i < 6; $i++ ) { $last = $shield->rate_limiter->evaluate_context( $ctx ); if ( ! empty( $last['allowed'] ) ) $n++; }
$t( 'five code requests a minute from one address, the sixth is rate limited (rate_limited_verify_send_ip_minute)', $n === 5 && ( $last['reason'] ?? '' ) === 'rate_limited_verify_send_ip_minute', array( $n, $last ) );
$fresh_ip();
$ctx['ip'] = $_SERVER['REMOTE_ADDR'];
$t( 'another address still has its own budget', ! empty( $shield->rate_limiter->evaluate_context( $ctx )['allowed'] ) );
$s['mode'] = 'soft_block'; $shield->update_settings( $s );
$fresh_ip();
for ( $i = 0; $i < 7; $i++ ) $guard( $send( '', array( 'exempt_check' => 1 ) ) );
$ctx['ip'] = $_SERVER['REMOTE_ADDR'];
$t( 'seven account probes from one address spend none of its budget', ! empty( $shield->rate_limiter->evaluate_context( $ctx )['allowed'] ) );

/* ------------------------------------------------------------------ monitor */
$s['mode'] = 'monitor'; $shield->update_settings( $s );
$fresh_ip();
$t( '[monitor] no token: logged only, the request goes on (the default mode)', null === $guard( $send( '' ) ) );

/* ------------------------------------------------------------------ the browser side and the settings screen */
$js = file_get_contents( $vendor . 'assets/js/human-shield-public-efb.js' );
$t( 'browser: verify/send is a protected address unless switched off', strpos( $js, "if (path.indexOf('/Emsfb/v1/verify/send') !== -1) return Number(cfg.protectVerifySend) !== 0;" ) !== false );
$t( 'browser: the account probe is sent without minting a token', strpos( $js, 'isFreeProbe(requestUrl, (init && init.body) || null)' ) !== false );
$main = file_get_contents( $vendor . 'class-Emsfb-human-shield.php' );
$t( 'the page gets protectVerifySend', strpos( $main, "'protectVerifySend' =>" ) !== false );
$adm = file_get_contents( $vendor . 'assets/js/human-shield-admin-efb.js' );
$t( 'settings screen: the switch and the budget field', strpos( $adm, "toggleField('protect_verify_send'" ) !== false && strpos( $adm, "numberField('verify_send_ip_per_minute'" ) !== false );

$fail = 0;
foreach ( $results as $r ) { list( $label, $ok, $detail ) = $r; if ( ! $ok ) $fail++; echo ( $ok ? '[PASS] ' : '[FAIL] ' ) . $label . ( $ok ? '' : ' -> ' . $detail ) . "\n"; }
echo "\nRESULTS: " . ( count( $results ) - $fail ) . " passed, {$fail} failed\n";
exit( $fail === 0 ? 0 : 1 );
