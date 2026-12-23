<?php
/**
 * QA r17 V3 (r16 critic, low; decision 22): the retry-queue notice (its two sentences, buttons and status lines) and
 * the add-on recovery card's "could not be restored right now" line are newer than the language packs: a Persian
 * (or any non-English) owner read them in English. Through the phrase system they now fall back to existing, already
 * translated phrases that say the same (emsfb_phrase_or_existing_efb()) until the pack has the newer ones. No new
 * translation files. The real fa_IR translations of the plugin (languages/) are used here.
 *  - fa_IR: notice, buttons, status lines and the card's failure line in Persian (the add-on name kept);
 *  - en_US: every sentence exactly as before;
 *  - ar (no translation at all): the English sentences whole, never half-translated;
 *  - the owner's own wording of a button is kept.
 *
 * Run: php tests/test-phrase-existing-r17.php
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'EMSFB_PLUGIN_DIRECTORY', dirname( __DIR__ ) . '/' );
define( 'EMSFB_PLUGIN_VERSION', '4.3.2' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
if ( ! defined( 'ARRAY_A' ) ) define( 'ARRAY_A', 'ARRAY_A' );

// The plugin's own fa_IR translations.
$GLOBALS['efb_po'] = array();
$po = file_get_contents( dirname( __DIR__ ) . '/languages/easy-form-builder-fa_IR.po' );
preg_match_all( '/\nmsgid "((?:[^"\\\\]|\\\\.)*)"\n(?:msgid_plural "(?:[^"\\\\]|\\\\.)*"\n)?msgstr(?:\[0\])? "((?:[^"\\\\]|\\\\.)*)"/', $po, $mm, PREG_SET_ORDER );
foreach ( $mm as $m ) { if ( '' !== $m[2] ) $GLOBALS['efb_po'][ stripcslashes( $m[1] ) ] = stripcslashes( $m[2] ); }
$GLOBALS['efb_loc'] = 'fa_IR';
function determine_locale() { return $GLOBALS['efb_loc']; }
function __( $t, $d = '' ) { return 'fa_IR' === $GLOBALS['efb_loc'] && isset( $GLOBALS['efb_po'][ $t ] ) ? $GLOBALS['efb_po'][ $t ] : $t; }
function _n( $s, $p, $n, $d = '' ) { return __( 1 === (int) $n ? $s : $p ); }
function number_format_i18n( $n ) { return 'fa_IR' === $GLOBALS['efb_loc'] ? strtr( (string) $n, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴' ) ) : (string) $n; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $t, $d = '' ) { return esc_html( __( $t, $d ) ); }
function esc_attr( $t ) { return esc_html( $t ); }
function esc_js( $t ) { return addcslashes( (string) $t, "'\\\n" ); }
function esc_url( $u ) { return $u; }
function esc_url_raw( $u ) { return $u; }
$GLOBALS['efb_opts'] = array( 'emsfb_notify_q_db' => '1' );
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['efb_opts'] ) ? $GLOBALS['efb_opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['efb_opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['efb_opts'][ $k ] ); return true; }
function get_transient( $k ) { return false; }
function set_transient( $k, $v, $t = 0 ) { return true; }
function delete_transient( $k ) { return true; }
function apply_filters( $h, $v ) { return $v; }
function current_user_can( $c ) { return true; }
function wp_create_nonce( $a = -1 ) { return 'nonce'; }
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_next_scheduled( $h ) { return 1; }
function wp_print_inline_script_tag( $js ) { echo '<script>' . $js . '</script>'; }
function get_setting_Emsfb( $m = 'decoded' ) { return (object) array(); }
function emsfb_is_email_sending_enabled_efb( $s = null ) { return false; }
function wp_strip_all_tags( $t ) { return strip_tags( (string) $t ); }
function wp_kses( $t, $a ) { return strip_tags( (string) $t ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $v ) ); }
function sanitize_text_field( $v ) { return is_string( $v ) ? trim( strip_tags( $v ) ) : ''; }
// The phrase system: the owner's own wording when set, else the phrase as WordPress translates it.
$GLOBALS['efb_custom'] = array();
class Efb_Text_Stub { public function text_efb( $keys ) { $o = array(); foreach ( $keys as $k ) if ( isset( $GLOBALS['efb_custom'][ $k ] ) ) $o[ $k ] = $GLOBALS['efb_custom'][ $k ]; return $o; } }
function get_efbFunction() { return new Efb_Text_Stub(); }
class Efb_Wpdb_Stub {
	public $prefix = 'wp_';
	public function prepare( $q ) { return $q; }
	public function get_results( $q, $o = null ) {
		if ( false !== strpos( $q, "state = 'failed'" ) ) return array( array( 'id' => 1, 'form_id' => 5, 'track' => 'EF1', 'channel' => 'email', 'dest' => 'owner@example.test', 'attempts' => 4, 'updated' => 1, 'last_error' => 'x' ), array( 'id' => 2, 'form_id' => 5, 'track' => 'EF2', 'channel' => 'webhook', 'dest' => 'https://hooks.example.test/a', 'attempts' => 4, 'updated' => 1, 'last_error' => 'x' ) );
		if ( false !== strpos( $q, "state = 'queued'" ) ) return array( array( 'id' => 3, 'form_id' => 5, 'track' => 'EF3', 'channel' => 'email', 'dest' => 'visitor@example.test', 'attempts' => 0, 'updated' => 1, 'last_error' => '' ) );
		return array();
	}
	public function get_row( $q ) { return (object) array( 'form_name' => 'Contact', 'form_type' => 'form' ); }
	public function get_var( $q ) { return null; }
}
$GLOBALS['wpdb'] = new Efb_Wpdb_Stub();
require_once dirname( __DIR__ ) . '/includes/functions.php';
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-addon-catalog.php';
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-notify-queue.php';

$pass = 0; $fail = 0;
function t( $name, $ok, $info = '' ) { global $pass, $fail; if ( $ok ) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ( '' !== $info ? "\n       " . ( is_string( $info ) ? $info : json_encode( $info, JSON_UNESCAPED_UNICODE ) ) : '' ) . "\n"; } }
$notice = function ( $loc ) { $GLOBALS['efb_loc'] = $loc; ob_start(); \Emsfb\Notify_Queue::render_notice(); return (string) ob_get_clean(); };
$fa = function ( $en ) { return $GLOBALS['efb_po'][ $en ]; };
$has_latin_sentence = function ( $s ) { return (bool) preg_match( '/\b(could not|has been waiting|Try again now|I have dealt|Trying again|That did not work|Done\. The entries)\b/', $s ); };

// fa_IR
$h = $notice( 'fa_IR' );
t( 'the notice is shown', false !== strpos( $h, 'efb-nq-notice' ), substr( $h, 0, 200 ) );
t( 'fa: the failed sentence reads in Persian ("Not delivered: 2. Everything is saved.")', false !== strpos( $h, esc_html( $fa( 'Not delivered' ) . ': ۲. ' . $fa( 'Everything is saved' ) . '.' ) ), substr( $h, 0, 600 ) );
// QA r19 U1: the late line also says why and what to do now (test-phrase-existing-r19.php); it still starts the same way.
t( 'fa: the late sentence reads in Persian, with the number', false !== strpos( $h, esc_html( $fa( 'Delivery is taking longer than expected' ) . ': ۱. ' ) ) && false !== strpos( $h, esc_html( $fa( 'Everything is saved' ) . '.' ) ), substr( $h, 0, 900 ) );
t( 'fa: "Try again now" button in Persian', false !== strpos( $h, '>' . esc_html( $fa( 'Try again' ) ) . '</button>' ) );
t( 'fa: "I have dealt with it" button in Persian', false !== strpos( $h, '>' . esc_html( $fa( 'Dismiss' ) ) . '</button>' ) );
t( 'fa: the status lines in Persian (sending, done, connection)', false !== strpos( $h, esc_js( html_entity_decode( $fa( 'Sending&hellip;' ), ENT_QUOTES, 'UTF-8' ) ) ) && false !== strpos( $h, esc_js( $fa( 'Done' ) . '. ' . $fa( 'Everything is saved' ) . '.' ) ) && false !== strpos( $h, esc_js( $fa( 'Please ensure that you have a stable internet connection and try again.' ) ) ), substr( $h, strpos( $h, '<script>' ), 300 ) );
t( 'fa: the e-mail jobs say "ایمیل"', false !== strpos( $h, '<bdi>' . esc_html( $fa( 'Email' ) ) . '</bdi>' ) );
t( 'fa: no English sentence left in the notice', ! $has_latin_sentence( $h ), $h );
t( 'fa: no entity shown as text (&hellip; decoded once)', false === strpos( $h, '&amp;hellip;' ) && false === strpos( $h, "\\'&hellip;" ), '' );
// The owner's own wording.
$GLOBALS['efb_custom'] = array( 'nqRetry' => 'Nochmal senden' );
$h2 = $notice( 'fa_IR' );
t( 'the owner\'s own wording of a button is kept', false !== strpos( $h2, '>Nochmal senden</button>' ) );
$GLOBALS['efb_custom'] = array();
// en_US: unchanged
$h = $notice( 'en_US' );
t( 'en: the sentences as before', false !== strpos( $h, '2 notifications could not be delivered, even after several tries.' ) && false !== strpos( $h, '1 notification has been waiting for more than an hour.' ) && false !== strpos( $h, '>Try again now</button>' ) && false !== strpos( $h, '>I have dealt with it</button>' ) && false !== strpos( $h, 'Trying again now. This notice goes away when they are delivered.' ) && false !== strpos( $h, '<bdi>E-mail</bdi>' ) );
// ar: no translation at all
$h = $notice( 'ar' );
t( 'ar (no translation yet): the English sentences whole, not half-translated', false !== strpos( $h, '2 notifications could not be delivered, even after several tries.' ) && false !== strpos( $h, '>Try again now</button>' ) );

// The add-on recovery card's failure line.
class Efb_Card_R17 extends efbFunction {
	public $missing = array( 'AdnACL' => array( 'x' ), 'AdnMOL' => array( 'x' ) );
	public function __construct() {}
	public function get_addon_local_health_efb( $settings = null, $scope = 'runtime' ) { return array( 'missing' => $this->missing, 'checked' => array_keys( $this->missing ) ); }
}
update_option( 'emsfb_addon_recovery_result', array( 'errors' => array( 'AdnMOL' => 'invalid_status' ), 'missing' => array( 'AdnMOL' ) ) );
$GLOBALS['efb_loc'] = 'fa_IR';
$card = ( new Efb_Card_R17() )->render_addon_recovery_ui_efb( 'block', 'admin' );
$name = ( new Efb_Card_R17() )->get_addon_recovery_label_efb( 'AdnMOL' );
$want = $fa( 'The missing add-on files could not be restored. Check the server connection and file permissions, then try again.' ) . ' ' . $fa( 'Missing add-ons:' ) . ' ' . $name;
t( 'fa: the card\'s failure line reads in Persian with the add-on\'s name', false !== strpos( $card, '>' . esc_html( $want ) . '</div>' ), substr( $card, strpos( $card, 'id="efb-recover-status"' ), 400 ) );
preg_match( '/t:\s*(\{.*?\}),\n/s', $card, $m );
$tjs = isset( $m[1] ) ? json_decode( $m[1], true ) : array();
t( 'fa: the script\'s failure line (after a retry) is the same Persian sentence, with %s for the names', isset( $tjs['failed'] ) && $tjs['failed'] === str_replace( $name, '%s', $want ), $tjs['failed'] ?? null );
$GLOBALS['efb_loc'] = 'en_US';
$card = ( new Efb_Card_R17() )->render_addon_recovery_ui_efb( 'block', 'admin' );
t( 'en: the card\'s failure line as before', false !== strpos( $card, '>These add-ons could not be restored right now: ' . esc_html( $name ) . '. The add-on server did not answer' ) );
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
