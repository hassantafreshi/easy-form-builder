<?php
/**
 * A visitor's phrases that are newer than the language pack (theme proof, item 20): "Format: ...", "Add another", "Open the
 * PDF", "Keep this order", "Open the form", "Choose how to pay" were English in a Persian form. An existing, already
 * translated phrase is shown instead (emsfb_phrase_or_existing_efb()); no translation files. An English screen and the
 * owner's own words are unchanged. The plugin's real fa_IR translations are used.
 *
 * Run: php tests/test-phrase-existing-visitor.php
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
// WordPress' own fa_IR (front end, "default" domain): human_time_diff()'s units.
$GLOBALS['efb_wp'] = array( 'fa_IR' => array( '%s hours' => '%s ساعت', '%s minutes' => '%s دقیقه' ), 'ar' => array( '%s hours' => '%s ساعة', '%s minutes' => '%s دقائق' ) );
$GLOBALS['efb_loc'] = 'fa_IR';
function determine_locale() { return $GLOBALS['efb_loc']; }
function get_locale() { return $GLOBALS['efb_loc']; }
function wp_get_list_item_separator() { return 'fa_IR' === $GLOBALS['efb_loc'] ? '، ' : ', '; }
function __( $t, $d = 'default' ) {
	$l = $GLOBALS['efb_loc'];
	if ( 'default' === $d ) return isset( $GLOBALS['efb_wp'][ $l ][ $t ] ) ? $GLOBALS['efb_wp'][ $l ][ $t ] : $t;
	return 'fa_IR' === $l && isset( $GLOBALS['efb_po'][ $t ] ) ? $GLOBALS['efb_po'][ $t ] : $t;
}
function _n( $s, $p, $n, $d = 'default' ) { return __( 1 === (int) $n ? $s : $p, $d ); }
class Efb_Wp_Translations_Stub { public function translate_plural( $s, $p, $n ) { return __( 1 === (int) $n ? $s : $p, 'default' ); } }
function get_translations_for_domain( $d ) { return new Efb_Wp_Translations_Stub(); }
function number_format_i18n( $n ) { return 'fa_IR' === $GLOBALS['efb_loc'] ? strtr( (string) $n, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴' ) ) : (string) $n; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $t, $d = 'default' ) { return esc_html( __( $t, $d ) ); }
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
function get_current_user_id() { return 1; }
function get_user_meta( $u, $k, $s = false ) { return 0; }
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
class Efb_Wpdb_Stub { public $prefix = 'wp_'; public $options = 'o'; public function prepare( $q ) { return $q; } public function get_var( $q ) { return null; } public function get_results( $q, $o = null ) { return array(); } public function get_row( $q ) { return null; } }
$GLOBALS['wpdb'] = new Efb_Wpdb_Stub();
function add_action() {} function add_filter() {} function wp_cache_get( $k, $g = '' ) { return false; } function wp_cache_set() { return true; } function is_admin() { return false; }
$GLOBALS['efb_text'] = (object) array();
require_once dirname( __DIR__ ) . '/includes/functions.php';

$pass = 0; $fail = 0;
function t( $name, $ok, $info = '' ) { global $pass, $fail; if ( $ok ) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name} " . json_encode( $info, JSON_UNESCAPED_UNICODE ) . "\n"; } }

// The block of text_efb() that swaps them, as it stands in the file.
$src = file_get_contents( dirname( __DIR__ ) . '/includes/functions.php' );
$block = preg_match( '/\n\t\tforeach \(array\(\n\t\t\tarray\(\'cal_format_hint\'.*?\n\t\t\) as \$p_efb\)[^\n]*\n/s', $src, $m ) ? $m[0] : '';
$EN = array( 'cal_format_hint' => 'Format: %s', 'addRow' => 'Add another', 'pdfOpen' => 'Open the PDF', 'rnkConfirm' => 'Keep this order', 'accUnlock' => 'Open the form', 'accContinue' => 'Continue', 'popupOpen' => 'Open the form' );
$run = function ( $loc, $rtrn ) use ( $block ) { $GLOBALS['efb_loc'] = $loc; eval( $block ); return $rtrn; };
$po = $GLOBALS['efb_po'];
$want = array( 'cal_format_hint' => $po['e.g.'] . ' %s', 'addRow' => $po['Add'], 'pdfOpen' => $po['View'] . ' PDF', 'rnkConfirm' => $po['Apply'], 'accUnlock' => $po['Next'], 'accContinue' => $po['Next'], 'popupOpen' => $po['Form'] );
$got = $run( 'fa_IR', $EN );
foreach ( $want as $k => $v ) t( "fa_IR {$k}: {$v}", $got[ $k ] === $v, $got[ $k ] );
t( 'nobody reads "saved" or "sent" where the form is neither', ! array_intersect( array( $got['rnkConfirm'], $got['accUnlock'] ), array( $po['Save'], $po['Send'], $po['Submit'] ) ), $got );
t( 'en_US: every phrase as before', $run( 'en_US', $EN ) === $EN );
t( 'a language without a pack: the English phrases stay whole', $run( 'sw', $EN ) === $EN );
$own = array( 'addRow' => 'Noch ein Kind', 'pdfOpen' => 'Terms' );
t( "the owner's own words stay", $run( 'fa_IR', $own ) === $own );
t( 'only the phrases that were asked for come back', array_keys( $run( 'fa_IR', array( 'addRow' => 'Add another' ) ) ) === array( 'addRow' ) );
$pay = file_get_contents( dirname( __DIR__ ) . '/includes/payments/class-Emsfb-payment-frontend.php' );
t( 'the gateway question uses "Method payment" until the pack has it', (bool) preg_match( "/'Choose how to pay', array\( array\( __\( 'Method payment'/", $pay ) );
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
