<?php
/**
 * QA r21 P2 (decision 22): an owner is offered the fix. PayPal (a paid form of the older field ended in an error after
 * the money was taken) and Google Sheets (the paid amount) had no version in the catalogue, so a site with the older
 * copy never got an Update button. Hardening round (2026-12-25): the same for the ten add-ons that declared no version
 * and whose files changed in it.
 *  1. The catalogue names a version of each, declared in a file every older copy of the add-on has too (a file only the
 *     new copy has reads as "not there": no Update).
 *  2. An older copy (the same files without a version) reads as 0.0.0 and is offered Update; the new copy is not; an
 *     older copy with one of its files missing is "missing", not Update.
 *  3. An Update that brought the older copy again is not offered in a loop.
 *  4. With the add-ons here (vendor/): each add-on of the catalogue that has a version declares exactly that one, so
 *     Update always ends (a catalogue above the add-on would offer it for ever, one below would never offer it).
 *
 * Run: php tests/test-addon-version-offer-r21.php
 */

$passed = 0;
$failed = 0;
function t( $name, $ok, $info = null ) {
	global $passed, $failed;
	if ( $ok ) $passed++; else $failed++;
	echo ( $ok ? '[PASS] ' : '[FAIL] ' ) . $name . ( $ok || $info === null ? '' : ': ' . json_encode( $info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . "\n";
}
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['efb_opt'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['efb_opt'] ) ? $GLOBALS['efb_opt'][ $k ] : $d; }
$root = dirname( __DIR__ );
require $root . '/includes/class-Emsfb-addon-catalog.php';
use Emsfb\Addon_Catalog as C;

// The files every published copy of the add-on has had (the add-ons repository's first release of it).
$old = array(
	'AdnPAP' => array( 'vendor/paypal/paypalefb.php', 'vendor/paypal/routes-efb.php', 'vendor/paypal/class-Emsfb-paypal.php' ),
	'AdnGoS' => array( 'vendor/googlesheet/class-Emsfb-googlesheet.php', 'vendor/googlesheet/googlesheet-send-efb.php' ),
	'AdnSPF' => array( 'vendor/stripe/class-Emsfb-stripe-payment.php' ),
	'AdnSS'  => array( 'vendor/smssended/smsefb.php' ),
	'AdnSMF' => array( 'vendor/logic/logic/class-Emsfb-logic-validator.php', 'vendor/logic/class-Emsfb-logic-validator.php' ),
	'AdnPDP' => array( 'vendor/persiadatepicker/persiandate.php' ),
	'AdnADP' => array( 'vendor/arabicdatepicker/arabicdate.php' ),
	'AdnATF' => array( 'vendor/autofill/autofillefb.php' ),
	'AdnTLG' => array( 'vendor/telegram/telegram-new-efb.php' ),
	'AdnADR' => array( 'vendor/address/routes-efb.php', 'vendor/address/class-Emsfb-address.php' ),
	'AdnALT' => array( 'vendor/altcha/routes-efb.php', 'vendor/altcha/class-Emsfb-altcha-provider.php' ),
	'AdnQCP' => array( 'vendor/question-captcha/routes-efb.php', 'vendor/question-captcha/class-Emsfb-question-captcha-provider.php' ),
	'AdnOF'  => array( 'vendor/offline/json/countries.js', 'vendor/offline/json/countries.json' ), // data only
	'AdnCLC' => array( 'vendor/calc/routes-efb.php', 'vendor/calc/class-Emsfb-calc-addon.php' ),
	'AdnTSG' => array( 'vendor/typed-signature/routes-efb.php', 'vendor/typed-signature/class-Emsfb-typed-signature.php' ),
	'AdnCTS' => array( 'vendor/turnstile/routes-efb.php', 'vendor/turnstile/class-Emsfb-turnstile-provider.php' ),
);
$tmp = rtrim( sys_get_temp_dir(), '/' ) . '/efb-r21-offer-' . getmypid();
foreach ( $old as $code => $files ) {
	$e = C::ADDONS[ $code ];
	$v = isset( $e['version'] ) ? $e['version'] : '';
	$vf = isset( $e['version_file'] ) ? $e['version_file'] : '';
	t( "1 {$code}: the catalogue names its version", (bool) preg_match( '/^\d+\.\d+\.\d+$/', $v ), $v );
	t( "1 {$code}: declared in a file every older copy has", in_array( $vf, $files, true ), $vf );
	$base = "{$tmp}/{$code}";
	foreach ( array_unique( array_merge( $files, $e['files'] ) ) as $f ) {
		if ( ! is_dir( dirname( "{$base}/{$f}" ) ) ) mkdir( dirname( "{$base}/{$f}" ), 0777, true );
		file_put_contents( "{$base}/{$f}", "<?php\nnamespace Emsfb;\nclass Efb_Old_Copy {}\n" );
	}
	t( "2 {$code}: an older copy reads as 0.0.0 and is offered Update", C::installed_version( $code, $base ) === '0.0.0' && C::update_available( $code, $base ), array( C::installed_version( $code, $base ), C::update_available( $code, $base ) ) );
	$GLOBALS['efb_opt']['emsfb_addon_update_tried'] = array( $code => array( 'latest' => $v, 'got' => '0.0.0' ) );
	t( "3 {$code}: an Update that brought the older copy again is not offered in a loop, and the card can say so", $v !== '' && ! C::update_available( $code, $base ) && C::no_newer_version( $code, $base ) === '0.0.0' );
	$GLOBALS['efb_opt'] = array();
	if ( $vf !== '' ) file_put_contents( "{$base}/{$vf}", "<?php\nnamespace Emsfb;\nclass Efb_New_Copy {\n\tconst VERSION = '{$v}';\n}\n" );
	t( "2 {$code}: the new copy is not", C::installed_version( $code, $base ) === $v && $v !== '' && ! C::update_available( $code, $base ) );
	if ( $vf !== '' ) unlink( "{$base}/{$vf}" );
	t( "2 {$code}: a copy with that file gone is not offered Update (it is missing)", ! C::update_available( $code, $base ) );
	foreach ( array_unique( array_merge( $files, $e['files'] ) ) as $f ) if ( is_file( "{$base}/{$f}" ) ) unlink( "{$base}/{$f}" );
	foreach ( array_unique( array_map( 'dirname', $files ) ) as $d ) @rmdir( "{$base}/{$d}" );
	@rmdir( "{$base}/vendor" );
	@rmdir( $base );
}
@rmdir( $tmp );

$here = 0;
foreach ( C::ADDONS as $code => $e ) {
	if ( empty( $e['version'] ) || ! is_file( $root . '/' . $e['version_file'] ) ) continue;
	$here++;
	t( "4 {$code}: vendor/{$e['dir']} declares the catalogue's version {$e['version']}", C::installed_version( $code, $root ) === $e['version'], C::installed_version( $code, $root ) );
}
if ( ! $here ) echo "[SKIP] 4: no add-on with a version is here\n";

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
