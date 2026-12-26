<?php
/**
 * QA r18 U2 (r17 critic, item 4; decision 22): the older Persia Pay field's note on a Toman form, "ZarinPal charges
 * this form in rials (10 rials = 1 Toman).", is newer than the add-on's language pack: a Persian visitor read it in
 * English. Until the pack has it, existing translated phrases say it: "زرین‌پال: مبلغ (ریال) = 10 × مبلغ (تومان)"
 * (the add-on's "ZarinPal", core's "Amount in Rial" / "Amount in Toman"). en: as before; ar (no translation): the
 * English sentence whole. The note stays the Pay button's description. The real fa_IR translations are used.
 * Needs the Persia Pay add-on (vendor/persiapay or EFB_VENDORES_DIR/persiapay); skipped without it.
 *
 * Run: php tests/test-persiapay-note-r18.php
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'EMSFB_PLUGIN_DIRECTORY', dirname( __DIR__ ) . '/' );
define( 'EMSFB_PLUGIN_VERSION', '4.4.0' );
$dir = '';
foreach ( array( dirname( __DIR__ ) . '/vendor/persiapay', ( getenv( 'EFB_VENDORES_DIR' ) ? getenv( 'EFB_VENDORES_DIR' ) . '/persiapay' : '' ) ) as $d ) {
	if ( '' !== $d && is_readable( $d . '/class-Emsfb-persiapay-legacy.php' ) && is_readable( $d . '/languages/efb-persiapay-fa_IR.po' ) ) { $dir = $d; break; }
}
if ( '' === $dir ) { echo "[SKIP] the Persia Pay add-on is not here (vendor/persiapay or EFB_VENDORES_DIR)\n\nRESULTS: 0 passed, 0 failed\n"; exit( 0 ); }

$GLOBALS['efb_po'] = array();
foreach ( array( 'easy-form-builder' => dirname( __DIR__ ) . '/languages/easy-form-builder-fa_IR.po', 'efb-persiapay' => $dir . '/languages/efb-persiapay-fa_IR.po' ) as $dom => $file ) {
	preg_match_all( '/\nmsgid "((?:[^"\\\\]|\\\\.)*)"\n(?:msgid_plural "(?:[^"\\\\]|\\\\.)*"\n)?msgstr(?:\[0\])? "((?:[^"\\\\]|\\\\.)*)"/', file_get_contents( $file ), $mm, PREG_SET_ORDER );
	foreach ( $mm as $m ) { if ( '' !== $m[2] ) $GLOBALS['efb_po'][ $dom ][ stripcslashes( $m[1] ) ] = stripcslashes( $m[2] ); }
}
$GLOBALS['efb_loc'] = 'fa_IR';
function determine_locale() { return $GLOBALS['efb_loc']; }
function __( $t, $d = 'default' ) { return 'fa_IR' === $GLOBALS['efb_loc'] && isset( $GLOBALS['efb_po'][ $d ][ $t ] ) ? $GLOBALS['efb_po'][ $d ][ $t ] : $t; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $t, $d = 'default' ) { return esc_html( __( $t, $d ) ); }
function esc_attr( $t ) { return esc_html( $t ); }
function has_action( $h ) { return false; }
function number_format_i18n( $n ) { return (string) $n; }
require_once dirname( __DIR__ ) . '/includes/functions.php';
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-form-gate.php';
require_once $dir . '/class-Emsfb-persiapay-legacy.php';

$pass = 0; $fail = 0;
function t( $name, $ok, $info = '' ) { global $pass, $fail; if ( $ok ) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ( '' !== $info ? "\n       " . ( is_string( $info ) ? $info : json_encode( $info, JSON_UNESCAPED_UNICODE ) ) : '' ) . "\n"; } }
$ctx = array( 'rndm' => 'pp1', 'form_id' => '9', 'texts' => array( 'payAmount' => 'Amount', 'onetime' => 'One time', 'payment' => 'Pay' ), 'currency' => 'IRT' );
$note = function ( $loc, $cur = 'IRT' ) use ( $ctx ) {
	$GLOBALS['efb_loc'] = $loc;
	$ctx['currency'] = $cur;
	$h = \Emsfb\PersiaPay_Legacy_Efb::render( null, 'persiaPay', array(), $ctx );
	return array( 'note' => preg_match( '/<p class="efb efb-pp-note[^"]*" id="pp1-ppnote" dir="auto">([^<]*)<\/p>/', $h, $m ) ? html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) : null, 'described' => false !== strpos( $h, 'aria-describedby="pp1-ppnote"' ) );
};
$fa = $GLOBALS['efb_po'];
$r = $note( 'fa_IR' );
$ten = class_exists( '\\Emsfb\\Form_Gate' ) ? '۱۰' : '10'; // in the page's digits where core's Form_Gate is loaded
$want = $fa['efb-persiapay']['ZarinPal'] . ': ' . $fa['easy-form-builder']['Amount in Rial'] . ' = ' . $ten . ' × ' . $fa['easy-form-builder']['Amount in Toman'];
t( 'fa: the note reads in Persian ("' . $want . '")', $r['note'] === $want, $r );
t( 'fa: no English left in the note, and it still says 10 to 1', null !== $r['note'] && ! preg_match( '/[A-Za-z]/', $r['note'] ) && false !== strpos( $r['note'], $ten ), $r );
t( 'fa: the note still describes the Pay button', $r['described'] );
$r = $note( 'en_US' );
t( 'en: the note as before', 'ZarinPal charges this form in rials (10 rials = 1 Toman).' === $r['note'] && $r['described'], $r );
$r = $note( 'ar' );
t( 'ar (no translation yet): the English sentence whole', 'ZarinPal charges this form in rials (10 rials = 1 Toman).' === $r['note'], $r );
$r = $note( 'fa_IR', 'IRR' );
t( 'a rial (IRR) form: no note, as before', null === $r['note'] && ! $r['described'], $r );
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
