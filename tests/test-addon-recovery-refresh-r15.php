<?php
/**
 * QA r15 A2: the add-on recovery card keeps itself up to date (decision 22).
 *  - after a Retry that restored everything, the card no longer says "did not finish" next to the old Missing list;
 *  - a second tab opened while another one restores the add-ons says so and refreshes itself (every 5 s while the other
 *    run works, and when the owner comes back to the tab: focus / visibilitychange) instead of asking for a click that
 *    can only answer "busy", and never refreshing;
 *  - the status request reads the files on disk only: nothing is downloaded, no backoff or stored reason changes,
 *    flags and settings stay (decision 23);
 *  - a focus ring that is easy to see on the yellow card (3 px, at least 3:1 against the card and the buttons).
 *
 * Every scenario runs in its own PHP process (recover_missing_addons_efb() caches its result per request).
 * Run: php tests/test-addon-recovery-refresh-r15.php
 */

$efb_scenarios = array( 'retry_done', 'second_tab_card', 'second_tab_script', 'second_tab_inline', 'other_run_failed', 'status_endpoint', 'focus_ring', 'done_r16' );

if ( empty( $argv[1] ) ) {
	$passed = 0;
	$failed = 0;
	foreach ( $efb_scenarios as $efb_scenario ) {
		$output = array();
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $efb_scenario ) . ' 2>&1', $output );
		$finished = false;
		foreach ( $output as $line ) {
			if ( '[DONE]' === trim( $line ) ) {
				$finished = true;
				continue;
			}
			echo $line, "\n";
			if ( 0 === strpos( $line, '[PASS]' ) ) {
				$passed++;
			} elseif ( 0 === strpos( $line, '[FAIL]' ) ) {
				$failed++;
			}
		}
		if ( ! $finished ) {
			echo "[FAIL] {$efb_scenario}: the scenario did not finish\n";
			$failed++;
		}
	}
	echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
	exit( $failed > 0 ? 1 : 0 );
}

$scenario = $argv[1];

define( 'ABSPATH', __DIR__ . '/' );
define( 'EMSFB_PLUGIN_DIRECTORY', dirname( __DIR__ ) . '/' );
define( 'EMSFB_PLUGIN_VERSION', '4.3.2' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$test_options    = array();
$test_transients = array();
$test_settings   = (object) array( 'emailSupporter' => 'owner@example.test' );
$test_json       = null;

function get_option( $key, $default = false ) {
	global $test_options;
	return array_key_exists( $key, $test_options ) ? $test_options[ $key ] : $default;
}
function update_option( $key, $value, $autoload = null ) {
	global $test_options;
	$test_options[ $key ] = $value;
	return true;
}
function delete_option( $key ) {
	global $test_options;
	unset( $test_options[ $key ] );
	return true;
}
function get_transient( $key ) {
	global $test_transients;
	return array_key_exists( $key, $test_transients ) ? $test_transients[ $key ] : false;
}
function set_transient( $key, $value, $ttl = 0 ) {
	global $test_transients;
	$test_transients[ $key ] = $value;
	return true;
}
function delete_transient( $key ) {
	global $test_transients;
	unset( $test_transients[ $key ] );
	return true;
}
function get_setting_Emsfb( $mode = 'decoded' ) { return $GLOBALS['test_settings']; }
function emsfb_is_email_sending_enabled_efb( $settings = null ) { return false; }
function current_user_can( $capability ) { return true; }
function wp_create_nonce( $action = -1 ) { return 'nonce'; }
function check_ajax_referer( $action = -1, $arg = false, $die = true ) { return true; }
function wp_json_encode( $data, $options = 0 ) { return json_encode( $data, $options ); }
function esc_html__( $text, $domain = '' ) { return $text; }
function __( $text, $domain = '' ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return $url; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function wp_strip_all_tags( $text ) { return strip_tags( (string) $text ); }
function wp_kses( $text, $allowed ) { return strip_tags( (string) $text, '<' . implode( '><', array_keys( $allowed ) ) . '>' ); }
function current_time( $type ) { return '2026-12-19 12:00:00'; }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function get_bloginfo( $what = 'name' ) { return 'Test'; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return is_string( $value ) ? trim( strip_tags( $value ) ) : ''; }
class Efb_Test_Json_Exit extends Exception {}
function wp_send_json_success( $data = null, $code = null ) { $GLOBALS['test_json'] = array( true, $data ); throw new Efb_Test_Json_Exit(); }
function wp_send_json_error( $data = null, $code = null ) { $GLOBALS['test_json'] = array( false, $data ); throw new Efb_Test_Json_Exit(); }

require_once dirname( __DIR__ ) . '/includes/functions.php';
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-addon-catalog.php';

class Efb_Progress_Test extends efbFunction {
	public $missing = array();
	public $requests = array();
	public $delivers = array();
	public $fail_message = 'addon_not_found';
	public function __construct() {}
	public function get_addon_local_health_efb( $settings = null, $scope = 'runtime' ) {
		return array( 'missing' => $this->missing, 'checked' => array_keys( $this->missing ) );
	}
	/** As the real one: a key with no files of its own (AdnATC) is never "installed locally". */
	public function is_addon_installed_locally_efb( $addon_key ) { return isset( \Emsfb\Addon_Catalog::required_files()[ $addon_key ] ) && ! isset( $this->missing[ $addon_key ] ); }
	public function addon_scope_files_present_efb( $addon_key ) { return ! isset( $this->missing[ $addon_key ] ); }
	public function addon_add_efb( $value ) {
		$this->requests[] = $value;
		if ( in_array( $value, $this->delivers, true ) ) {
			unset( $this->missing[ $value ] );
			return array( 'status' => true );
		}
		return array( 'status' => false, 'message' => $this->fail_message );
	}
	public function user_permission_efb_admin_dashboard() { return true; }
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) { return $value; }
}
function check( $label, $condition, $detail = '' ) {
	echo ( $condition ? '[PASS] ' : '[FAIL] ' ) . $label . ( ! $condition && $detail !== '' ? "\n       " . $detail : '' ) . "\n";
}
$src = function ( $rel ) { return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel ); };

/** 11 add-ons on and missing, as in the verifier's slow-server run. */
$eleven = array( 'AdnACL', 'AdnFIB', 'AdnPPF', 'AdnSMF', 'AdnHSH', 'AdnMOL', 'AdnCLC', 'AdnTSG', 'AdnGEO', 'AdnHCP', 'AdnDRW' );
$setup = function ( $fn ) use ( $eleven ) {
	global $test_settings;
	foreach ( $eleven as $c ) {
		$test_settings->$c = 1;
		update_option( 'emsfb_addon_' . $c, 1 );
		$fn->missing[ $c ] = array( 'vendor/' . strtolower( $c ) . '/x.php' );
	}
};
$tech = 'Error: server (https://whitestudio.team) responded with an invalid request. responded code: invalid_status';
$one = function ( $fn, $key ) {
	global $test_json;
	$_POST = array( 'addon' => $key, 'nonce' => 'nonce' );
	$test_json = null;
	try { $fn->ajax_recover_addons_efb(); } catch ( Efb_Test_Json_Exit $e ) {}
	return $test_json;
};

$card_run = function ( $html, $plan ) {
	if ( ! preg_match( '#<script>(.*?)</script>#s', $html, $m ) ) {
		return null;
	}
	$js  = file_get_contents( __DIR__ . '/addon-recovery-card-lib-r15.js' );
	$tmp = tempnam( sys_get_temp_dir(), 'efbr15' ) . '.js';
	file_put_contents( $tmp, $js . "\nrunCard(" . json_encode( $m[1] ) . ', ' . json_encode( $plan ) . ");\n" );
	$out = (string) shell_exec( ( getenv( 'EFB_NODE' ) ?: 'node' ) . ' ' . escapeshellarg( $tmp ) . ' 2>&1' );
	@unlink( $tmp );
	$pos = strrpos( $out, "\n[" );
	$res = json_decode( trim( (string) substr( $out, false !== $pos ? $pos : 0 ) ), true );
	if ( ! is_array( $res ) ) {
		echo "       node said: " . substr( $out, 0, 600 ) . "\n";
		return null;
	}
	$by = array();
	foreach ( $res as $v ) {
		$by[] = $v;
	}
	return $by;
};
$three = array( 'AdnACL' => array( 'x' ), 'AdnMOL' => array( 'x' ), 'AdnFIB' => array( 'x' ) );
$restored_t = 'All required add-ons were restored.';
$fail_t     = 'Automatic recovery was attempted but did not finish.';

/** WCAG relative luminance contrast of two #rrggbb colours. */
function efb_contrast( $a, $b ) {
	$l = function ( $hex ) {
		$hex = ltrim( $hex, '#' );
		$c   = array();
		foreach ( array( 0, 2, 4 ) as $i ) {
			$v   = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$c[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
	};
	$x = $l( $a );
	$y = $l( $b );
	return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
}

switch ( $scenario ) {
	case 'retry_done':
		// Mollie refused on the automatic run; the owner presses Retry once the server works again.
		$fn = new Efb_Progress_Test();
		$fn->missing = $three;
		update_option( 'emsfb_addons_reinstall_required', 1765000000 );
		$html = $fn->render_addon_recovery_ui_efb( 'block', 'admin' );
		$r    = $card_run( $html, array( 'restore' => array( 'AdnMOL' => false ), 'intro' => 'start', 'missing' => 'Access List, Mollie payments, Fill in the Blanks', 'steps' => array( 'retry_fixed' ) ) );
		check( 'the card script ran', is_array( $r ) && count( $r ) >= 3 );
		if ( ! is_array( $r ) || count( $r ) < 3 ) break;
		$fail = $r[1];
		$done = $r[2];
		check( 'the automatic run ends with "did not finish" and Mollie in the Missing list', 0 === strpos( $fail['intro'], $fail_t ) && 'Mollie payments' === $fail['missing'], json_encode( $fail ) );
		check( 'Retry asks for Mollie only', array( 'AdnACL', 'AdnMOL', 'AdnFIB', 'AdnMOL' ) === $done['asked'], json_encode( $done['asked'] ) );
		check( 'after a successful Retry the card no longer says "did not finish"', false === strpos( $done['intro'], $fail_t ) && $restored_t === $done['intro'], $done['intro'] );
		check( '... and the old Missing list is gone', true === $done['missing_row_hidden'], json_encode( $done ) );
		check( '... it says Installation complete and offers Activate, with focus on it', $done['activate'] && 'efb-recover-activate' === $done['focused'] && false !== strpos( $done['status'], 'Installation complete.' ), json_encode( $done ) );
		check( 'the card no longer polls once all are back', array() === $done['intervals'] );
		break;

	case 'second_tab_card':
		// Another tab is restoring right now (its run marker is fresh): this card waits and says so.
		$fn = new Efb_Progress_Test();
		$fn->missing = $three;
		update_option( 'emsfb_addons_reinstall_required', 1765000000 );
		set_transient( 'emsfb_addon_recovery_running', time(), 300 );
		$html = $fn->render_addon_recovery_ui_efb( 'block', 'admin' );
		check( 'the second tab does not start a run of its own', (bool) preg_match( '/auto:\s*false/', $html ) );
		check( '... it watches the other one instead', (bool) preg_match( '/watch:\s*true/', $html ) );
		check( '... and says the add-ons are being reinstalled (no "Click the button below")', false !== strpos( $html, 'are being reinstalled now' ) && false === strpos( $html, 'Click the button below to install them.' ) );
		check( '... in another tab or in the background, and that it updates by itself', (bool) preg_match( '#id="efb-recover-status"[^>]*>The add-ons are being reinstalled in another tab or in the background\. This card updates by itself when they are back\.<#', $html ) );
		check( 'the new sentence is a phrase with a translator comment', (bool) preg_match( "#/\\* translators:[^\\n]*\\*/\\s*'waiting'\\s*=>\\s*(esc_html)?__\\(#", file_get_contents( dirname( __DIR__ ) . '/includes/functions.php' ) ) );
		delete_transient( 'emsfb_addon_recovery_running' );
		check( 'with no other run, the card starts by itself as before (r14)', (bool) preg_match( '/auto:\s*true/', $fn->render_addon_recovery_ui_efb( 'block', 'admin' ) ) );
		break;

	case 'second_tab_script':
		$fn = new Efb_Progress_Test();
		$fn->missing = $three;
		update_option( 'emsfb_addons_reinstall_required', 1765000000 );
		set_transient( 'emsfb_addon_recovery_running', time(), 300 );
		$html = $fn->render_addon_recovery_ui_efb( 'block', 'admin' );
		$plan = array(
			'intro'   => 'x',
			'missing' => 'Access List, Mollie payments, Fill in the Blanks',
			'status'  => array(
				array( 'missing' => array( array( 'k' => 'AdnMOL', 'l' => 'Mollie payments' ), array( 'k' => 'AdnFIB', 'l' => 'Fill in the Blanks' ) ), 'running' => true, 'failed' => array() ),
				array( 'missing' => array( array( 'k' => 'AdnFIB', 'l' => 'Fill in the Blanks' ) ), 'running' => false, 'failed' => array() ),
				array( 'missing' => array(), 'running' => false, 'failed' => array() ),
			),
			'steps'   => array( 'tick', 'visible', 'focus', 'run_timeouts' ),
		);
		$r = $card_run( $html, $plan );
		check( 'the card script ran', is_array( $r ) && count( $r ) === 6 );
		if ( ! is_array( $r ) || count( $r ) !== 6 ) break;
		check( 'it downloads nothing itself', array() === array_values( array_filter( $r[5]['asked'], function ( $a ) { return 0 !== strpos( $a, 'status:' ); } ) ), json_encode( $r[5]['asked'] ) );
		check( 'it asks every 5 s while the other run works', array( 5000 ) === $r[1]['intervals'], json_encode( $r[1]['intervals'] ) );
		check( '... and when the owner comes back to the tab (focus, visibilitychange)', $r[1]['listeners']['focus'] >= 1 && $r[1]['listeners']['visibilitychange'] >= 1, json_encode( $r[1]['listeners'] ) );
		check( '... with the scope the card was drawn for', 'status:admin' === $r[2]['asked'][0], json_encode( $r[2]['asked'] ) );
		check( 'the Missing list follows the other tab (2 left)', 'Mollie payments, Fill in the Blanks' === $r[2]['missing'], $r[2]['missing'] );
		check( 'on coming back to the tab it asks again (1 left), and one quiet moment does not end the wait', 'Fill in the Blanks' === $r[3]['missing'] && 0 !== strpos( $r[3]['intro'], $fail_t ) && array( 5000 ) === $r[3]['intervals'], json_encode( $r[3] ) );
		check( 'when all are back it says Installation complete, without "did not finish" or the old list', $r[4]['activate'] && $restored_t === $r[4]['intro'] && $r[4]['missing_row_hidden'], json_encode( $r[4] ) );
		check( '... stops asking', array() === $r[4]['intervals'] );
		check( '... and the "Finish updating" screen opens the page by itself', 1 === $r[4]['reload_pending'] && 1 === $r[5]['reloads'], json_encode( $r[5] ) );
		check( '... without taking the focus from the owner', '' === $r[4]['focused'] );
		break;

	case 'second_tab_inline':
		// The banner on Create / Add-ons: the owner may be working there, so no reload, only Activate.
		$fn = new Efb_Progress_Test();
		$fn->missing = $three;
		set_transient( 'emsfb_addon_recovery_running', time(), 300 );
		$html = $fn->render_addon_recovery_ui_efb( 'inline', 'runtime' );
		$r    = $card_run( $html, array( 'status' => array( array( 'missing' => array(), 'running' => false, 'failed' => array() ) ), 'steps' => array( 'tick', 'run_timeouts' ) ) );
		check( 'the card script ran', is_array( $r ) && count( $r ) === 4 );
		if ( ! is_array( $r ) || count( $r ) !== 4 ) break;
		check( 'inline banner: when the other tab is done it offers Activate', $r[2]['activate'] && $restored_t === $r[2]['intro'], json_encode( $r[2] ) );
		check( '... and never reloads the page under the owner', 0 === $r[2]['reload_pending'] && 0 === $r[3]['reloads'] );
		check( '... with the runtime scope', 'status:runtime' === $r[2]['asked'][0], json_encode( $r[2]['asked'] ) );
		break;

	case 'other_run_failed':
		// The other tab ended and Mollie is still missing: the reason, and Recover is the owner's again.
		$fn = new Efb_Progress_Test();
		$fn->missing = $three;
		update_option( 'emsfb_addons_reinstall_required', 1765000000 );
		set_transient( 'emsfb_addon_recovery_running', time(), 300 );
		$html  = $fn->render_addon_recovery_ui_efb( 'block', 'admin' );
		$mol   = array( array( 'k' => 'AdnMOL', 'l' => 'Mollie payments' ) );
		$r     = $card_run( $html, array( 'status' => array( array( 'missing' => $mol, 'running' => false, 'failed' => array( 'Mollie payments' ) ), array( 'missing' => $mol, 'running' => false, 'failed' => array( 'Mollie payments' ) ) ), 'steps' => array( 'tick', 'tick' ) ) );
		check( 'the card script ran', is_array( $r ) && count( $r ) === 4 );
		if ( ! is_array( $r ) || count( $r ) !== 4 ) break;
		check( 'after the other run ended, the card names the add-on that could not be restored', 0 === strpos( $r[3]['status'], 'These add-ons could not be restored right now: Mollie payments.' ) && 0 === strpos( $r[3]['intro'], $fail_t ), json_encode( $r[3] ) );
		check( '... stops asking, and Recover retries only Mollie', array() === $r[3]['intervals'] && array( 'AdnMOL' ) === $r[3]['queue'] && false === $r[3]['btn_disabled'], json_encode( $r[3] ) );
		break;

	case 'status_endpoint':
		$fn = new Efb_Progress_Test();
		$setup( $fn );
		set_transient( 'emsfb_addons_dl_backoff', 1, 3600 );
		update_option( 'emsfb_addons_dl_failures', 2 );
		update_option( 'emsfb_addon_recovery_result', array( 'errors' => array( 'AdnMOL' => 'old reason' ), 'missing' => array( 'AdnMOL' ) ) );
		$before = json_encode( array( $test_settings, $test_options ) );
		$_POST  = array( 'status' => '1', 'scope' => 'admin', 'nonce' => 'nonce' );
		$test_json = null;
		try { $fn->ajax_recover_addons_efb(); } catch ( Efb_Test_Json_Exit $e ) {}
		$r = $test_json;
		check( 'the card can ask what is still missing', is_array( $r ) && true === $r[0] && isset( $r[1]['missing'] ), json_encode( $r ) );
		if ( ! is_array( $r ) || ! isset( $r[1]['missing'] ) ) break;
		check( '... the 11 add-ons with their names', 11 === count( $r[1]['missing'] ) && 'Access List' === $r[1]['missing'][0]['l'], json_encode( $r[1]['missing'][0] ) );
		check( '... whether another run works now', false === $r[1]['running'] );
		check( '... and which one failed last time', array( 'Mollie payments' ) === $r[1]['failed'], json_encode( $r[1]['failed'] ) );
		check( 'nothing is downloaded', array() === $fn->requests, implode( ',', $fn->requests ) );
		check( 'the backoff, the failure count, the stored reason, flags and settings are untouched', $before === json_encode( array( $test_settings, $test_options ) ) && 1 === get_transient( 'emsfb_addons_dl_backoff' ) );
		set_transient( 'emsfb_addon_recovery_running', time(), 300 );
		$test_json = null;
		try { $fn->ajax_recover_addons_efb(); } catch ( Efb_Test_Json_Exit $e ) {}
		check( 'it says when another run works now', true === ( $test_json[1]['running'] ?? null ) );
		break;

	case 'done_r16':
		// QA r16 V3 (r15 critic, low): once every add-on is back, the heading no longer says "Some add-on files are
		// missing" above "All required add-ons were restored.", and the Activate button is readable (white text on a
		// solid green of at least 4.5:1; the button at least 3:1 against the card). The admin style sheet's
		// ".btn-success.efb" gradient (#0fda31 → #77f5a7, !important) made it 1.4-1.9:1.
		$fn = new Efb_Progress_Test();
		$fn->missing = $three;
		$html = $fn->render_addon_recovery_ui_efb( 'banner', 'admin' );
		check( 'the heading has an id the card can update', false !== strpos( $html, 'id="efb-recover-title"' ) );
		$r = $card_run( $html, array( 'restore' => array( 'AdnMOL' => false ), 'title' => 'Some add-on files are missing', 'steps' => array( 'retry_fixed' ) ) );
		check( 'the card script ran', is_array( $r ) && count( $r ) >= 3 );
		if ( ! is_array( $r ) || count( $r ) < 3 ) break;
		$done = $r[2];
		check( 'while one is missing the heading still says files are missing', 'Some add-on files are missing' === $r[1]['title'], $r[1]['title'] );
		check( 'once all are back the heading says they were restored (existing translated phrase)', 'Add-ons restored successfully' === $done['title'], $done['title'] );
		check( '... and the restored line and Activate are shown', $restored_t === $done['intro'] && $done['activate'] );
		$ah = (string) $done['actions_html'];
		check( 'the Activate button paints a solid green over the style sheet gradient', false !== strpos( $ah, 'background:#157347!important' ) && false !== strpos( $ah, 'background-image:none!important' ), $ah );
		check( 'white text on it: at least 4.5:1', efb_contrast( '#ffffff', '#157347' ) >= 4.5, sprintf( '%.2f', efb_contrast( '#ffffff', '#157347' ) ) );
		check( 'the button against the yellow card: at least 3:1', efb_contrast( '#157347', '#fff9db' ) >= 3, sprintf( '%.2f', efb_contrast( '#157347', '#fff9db' ) ) );
		check( 'the old gradient start (#0fda31) would fail (proof the check is real)', efb_contrast( '#ffffff', '#0fda31' ) < 4.5, sprintf( '%.2f', efb_contrast( '#ffffff', '#0fda31' ) ) );
		break;

	case 'focus_ring':
		$fn = new Efb_Progress_Test();
		$fn->missing = $three;
		update_option( 'emsfb_addons_reinstall_required', 1765000000 );
		$html = $fn->render_addon_recovery_ui_efb( 'block', 'admin' );
		$ok   = preg_match( '/#efb-addon-recovery button:focus-visible[^{]*\{([^}]*)\}/', $html, $m );
		check( 'the card\'s buttons have their own focus ring', (bool) $ok );
		$rule = $ok ? $m[1] : '';
		check( '... a 3 px solid outline', (bool) preg_match( '/outline:\s*3px solid #[0-9a-f]{6}/i', $rule ), $rule );
		$ring = preg_match( '/outline:\s*3px solid (#[0-9a-f]{6})/i', $rule, $c ) ? $c[1] : '#ffffff';
		check( '... at least 3:1 against the yellow card (#fff9db)', efb_contrast( $ring, '#fff9db' ) >= 3, sprintf( '%.2f', efb_contrast( $ring, '#fff9db' ) ) );
		check( '... against the white "Continue without them for now" button', efb_contrast( $ring, '#ffffff' ) >= 3, sprintf( '%.2f', efb_contrast( $ring, '#ffffff' ) ) );
		check( '... and against the yellow Recover button (#e0b100)', efb_contrast( $ring, '#e0b100' ) >= 3, sprintf( '%.2f', efb_contrast( $ring, '#e0b100' ) ) );
		check( 'links and "Technical details" get it too', false !== strpos( $html, '#efb-addon-recovery a:focus-visible' ) && false !== strpos( $html, '#efb-addon-recovery summary:focus-visible' ) );
		break;
}
echo "[DONE]\n";
