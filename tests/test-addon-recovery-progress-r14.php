<?php
/**
 * QA r14 A2: "Finish updating" with a slow add-on server.
 *
 * With 11 add-ons missing and an add-on server that takes 4 s per request, the Panel (block screen) took 22 s to load
 * and Recover 32 s with only "Installing add-ons…" on screen; the reason was the server's technical text, shown twice.
 * Now (decision 22):
 *  - Panel, Create and Add-ons never download while the page loads; the card restores the add-ons from the browser;
 *  - one add-on per request (emsfb_recover_addons with `addon`), so the card shows "3 of 11 restored";
 *  - the reason once in plain words, the server's words in a closed "Technical details";
 *  - "Continue without them for now" stays; flags, settings and data are untouched (decision 23).
 *
 * Every scenario runs in its own PHP process (recover_missing_addons_efb() caches its result per request).
 * Run: php tests/test-addon-recovery-progress-r14.php
 */

$efb_scenarios = array( 'page_load', 'one_ok', 'one_fail', 'one_keeps_others', 'card_first', 'card_after_fail', 'card_script' );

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

switch ( $scenario ) {
	case 'page_load':
		foreach ( array( 'class-Emsfb-panel.php', 'class-Emsfb-create.php', 'class-Emsfb-addon.php' ) as $page ) {
			$code = preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', $src( 'includes/admin/' . $page ) );
			check( "{$page}: the page no longer downloads add-ons while it loads", false === strpos( $code, 'recover_missing_addons_efb(' ) );
		}
		check( 'Panel and Create keep their post-update gate', false !== strpos( $src( 'includes/admin/class-Emsfb-panel.php' ), "'block' === \$addon_recovery_state" ) && false !== strpos( $src( 'includes/admin/class-Emsfb-create.php' ), "'block' === \$addon_recovery_state" ) );
		break;

	case 'one_ok':
		$fn = new Efb_Progress_Test();
		$setup( $fn );
		$fn->delivers = $eleven;
		$before = json_encode( $test_settings );
		$r = $one( $fn, 'AdnFIB' );
		check( 'Recover can be asked for one add-on', is_array( $r ) && true === $r[0], json_encode( $r ) );
		check( '... and asks the server for that add-on only', array( 'AdnFIB' ) === $fn->requests, implode( ',', $fn->requests ) );
		check( '... which is restored', ! empty( $r[1]['restored'] ) && empty( $r[1]['detail'] ) );
		check( '... the answer names it for the card', 'Fill in the Blanks' === ( $r[1]['label'] ?? '' ) );
		check( '... and says 10 are still to restore', 10 === ( $r[1]['remaining'] ?? null ) && empty( $r[1]['done'] ) );
		check( 'the others are not counted as failures (no backoff, no stored reason)', false === get_transient( 'emsfb_addons_dl_backoff' ) && false === get_option( 'emsfb_addon_recovery_result' ) );
		check( 'flags and settings are untouched', $before === json_encode( $test_settings ) && 1 === get_option( 'emsfb_addon_AdnACL' ) );
		break;

	case 'one_fail':
		$fn = new Efb_Progress_Test();
		$setup( $fn );
		$fn->delivers = array();
		$fn->fail_message = $tech;
		$r = $one( $fn, 'AdnMOL' );
		check( 'a failed add-on answers restored = false', is_array( $r ) && true === $r[0] && empty( $r[1]['restored'] ), json_encode( $r ) );
		check( '... with the server\'s words as plain text for "Technical details"', isset( $r[1]['detail'] ) && false !== strpos( $r[1]['detail'], 'invalid_status' ) && false === strpos( $r[1]['detail'], '<' ), $r[1]['detail'] ?? '' );
		check( '... only that add-on was asked', array( 'AdnMOL' ) === $fn->requests );
		$stored = get_option( 'emsfb_addon_recovery_result' );
		check( 'its reason is kept for the next page view', isset( $stored['errors']['AdnMOL'] ) );
		check( 'the add-on stays on', 1 === get_option( 'emsfb_addon_AdnMOL' ) && 1 === $test_settings->AdnMOL );
		break;

	case 'one_keeps_others':
		$fn = new Efb_Progress_Test();
		$setup( $fn );
		update_option( 'emsfb_addon_recovery_result', array( 'errors' => array( 'AdnMOL' => 'old reason', 'AdnFIB' => 'old reason' ), 'missing' => array( 'AdnMOL', 'AdnFIB' ) ) );
		$fn->delivers = array( 'AdnFIB' );
		$r = $one( $fn, 'AdnFIB' );
		$stored = get_option( 'emsfb_addon_recovery_result' );
		check( 'restoring one add-on drops its own old reason', ! empty( $r[1]['restored'] ) && ! isset( $stored['errors']['AdnFIB'] ), json_encode( $stored ) );
		check( '... and keeps the reason of another that is still missing', 'old reason' === ( $stored['errors']['AdnMOL'] ?? '' ) );
		$_POST = array( 'addon' => 'AdnXXX' );
		break;

	case 'card_first':
		$fn = new Efb_Progress_Test();
		$setup( $fn );
		update_option( 'emsfb_addons_reinstall_required', 1765000000 );
		$html = $fn->render_addon_recovery_ui_efb( 'block', 'admin' );
		check( 'the card starts restoring by itself once shown (no recent failure)', (bool) preg_match( '/auto:\s*true/', $html ) );
		preg_match( '/queue:\s*(\[.*?\]),\n/s', $html, $m );
		$queue = isset( $m[1] ) ? json_decode( $m[1], true ) : null;
		check( 'it gets the 11 add-ons to restore, with their names', is_array( $queue ) && 11 === count( $queue ) && 'Access List' === $queue[0]['l'], $m[1] ?? 'none' );
		check( 'it shows progress as "%1$s of %2$s restored"', false !== strpos( $html, trim( json_encode( 'Restoring add-ons… %1$s of %2$s restored' ), '"' ) ) );
		check( 'each add-on is its own request', false !== strpos( $html, "body.append('addon', item.k)" ) );
		check( 'it says the add-ons are being reinstalled now (no "click the button" while it works by itself)', false !== strpos( $html, 'are being reinstalled now. This page opens by itself when they are back.' ) && false === strpos( $html, 'Click the button below to install them.' ) );
		check( '"Continue without them for now" is still there', (bool) preg_match( '/<button[^>]*id="efb-recover-skip"/', $html ) );
		check( 'the status line is a polite live region', (bool) preg_match( '/id="efb-recover-status"[^>]*role="status"[^>]*aria-live="polite"/', $html ) );
		set_transient( 'emsfb_addons_dl_backoff', 1, 3600 );
		check( 'inside the backoff the card waits for the owner (Recover)', (bool) preg_match( '/auto:\s*false/', $fn->render_addon_recovery_ui_efb( 'block', 'admin' ) ) );
		break;

	case 'card_after_fail':
		$fn = new Efb_Progress_Test();
		$setup( $fn );
		update_option( 'emsfb_addons_reinstall_required', 1765000000 );
		$long = $tech . '<br>To fix this, sign in to your <a href="https://whitestudio.team/login">WhiteStudio dashboard</a>, download the Add-ons Handler plugin';
		update_option( 'emsfb_addon_recovery_result', array( 'errors' => array( 'AdnMOL' => $long, 'AdnFIB' => $long ) ) );
		set_transient( 'emsfb_addons_dl_backoff', 1, 3600 );
		$html = $fn->render_addon_recovery_ui_efb( 'block', 'admin' );
		check( 'the server\'s technical words appear once per add-on, not twice', 2 === substr_count( $html, 'responded code: invalid_status' ), (string) substr_count( $html, 'responded code: invalid_status' ) );
		check( '... inside a closed "Technical details"', (bool) preg_match( '#<details[^>]*id="efb-recover-details"(?![^>]*\bopen\b)[^>]*>\s*<summary[^>]*>Technical details</summary>.*?invalid_status#s', $html ) );
		check( 'the reason in plain words names the add-ons', false !== strpos( $html, 'These add-ons could not be restored right now: Fill in the Blanks, Mollie payments' ) || false !== strpos( $html, 'These add-ons could not be restored right now: Mollie payments, Fill in the Blanks' ) );
		check( '... and says the data is safe', false !== strpos( $html, 'Your forms, entries and settings are safe' ) );
		check( 'no "Why the recovery failed" box any more (it repeated the status line)', false === strpos( $html, 'Why the recovery failed' ) );
		check( '"Continue without them for now" is still there', (bool) preg_match( '/<button[^>]*id="efb-recover-skip"/', $html ) );
		break;

	case 'card_script':
		// The card's own script, run in node with a stand-in fetch: 3 add-ons, the second refused.
		$fn = new Efb_Progress_Test();
		$fn->missing = array( 'AdnACL' => array( 'x' ), 'AdnMOL' => array( 'x' ), 'AdnFIB' => array( 'x' ) );
		update_option( 'emsfb_addons_reinstall_required', 1765000000 );
		$html = $fn->render_addon_recovery_ui_efb( 'block', 'admin' );
		if ( ! preg_match( '#<script>(.*?)</script>#s', $html, $m ) ) {
			check( 'the card has its script', false );
			break;
		}
		$js = file_get_contents( __DIR__ . '/addon-recovery-card-lib.js' );
		$tmp = tempnam( sys_get_temp_dir(), 'efbr14' ) . '.js';
		file_put_contents( $tmp, $js . "\nrunCard(" . json_encode( $m[1] ) . ");\n" );
		$out = (string) shell_exec( ( getenv( 'EFB_NODE' ) ?: 'node' ) . ' ' . escapeshellarg( $tmp ) . ' 2>&1' );
		@unlink( $tmp );
		$res = json_decode( trim( (string) substr( $out, strrpos( $out, "\n{" ) !== false ? strrpos( $out, "\n{" ) : 0 ) ), true );
		check( 'the script ran', is_array( $res ), $out );
		if ( ! is_array( $res ) ) break;
		check( 'one request per add-on, in order', array( 'AdnACL', 'AdnMOL', 'AdnFIB' ) === $res['asked'], json_encode( $res['asked'] ) );
		check( 'the progress is shown as each add-on finishes (0, 1, 1, 2 of 3)', array( 'Restoring add-ons… 0 of 3 restored', 'Restoring add-ons… 1 of 3 restored', 'Restoring add-ons… 1 of 3 restored', 'Restoring add-ons… 2 of 3 restored' ) === array_slice( $res['statuses'], 0, 4 ), json_encode( $res['statuses'] ) );
		check( 'the end: one plain sentence naming the add-on that failed', 0 === strpos( (string) end( $res['statuses'] ), 'These add-ons could not be restored right now: Mollie payments.' ), (string) end( $res['statuses'] ) );
		check( '... its server words in the details list, once', 1 === $res['details_items'] && false !== strpos( $res['details_text'], 'invalid_status' ) );
		check( '... the details stay closed', false === $res['details_open'] && false === $res['details_hidden'] );
		check( 'Recover is given back and retries only the failed add-on', false === $res['btn_disabled'] && array( 'AdnMOL' ) === $res['queue_after'] );
		break;
}
echo "[DONE]\n";
