<?php
/**
 * QA r14 A1: an add-on Update that brought no newer version (the add-on server still serves the old zip).
 * The card lost its Update button after the reload and nothing said why, so the owner believed the add-on was updated.
 * Addon_Catalog::no_newer_version() names the version the server still offers; the Add-ons page mirror carries it
 * (efb_var.addon_catalog[code].no_newer) and the install answer says it (no_newer, no reload), so the card and the toast
 * can tell the owner (decision 22). Update stays hidden until this core knows a newer version (owner, round 14).
 *
 * Run: php tests/test-addon-no-newer-r14.php
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'EMSFB_PLUGIN_VERSION', '4.3.2' );
$test_options = array();
function get_option( $key, $default = false ) { global $test_options; return array_key_exists( $key, $test_options ) ? $test_options[ $key ] : $default; }
function update_option( $key, $value, $autoload = null ) { global $test_options; $test_options[ $key ] = $value; return true; }
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-addon-catalog.php';

$passed = 0;
$failed = 0;
function check( $label, $ok, $detail = '' ) {
	global $passed, $failed;
	if ( $ok ) { $passed++; echo "[PASS] {$label}\n"; } else { $failed++; echo "[FAIL] {$label}" . ( $detail !== '' ? " -- {$detail}" : '' ) . "\n"; }
}

$cat = '\\Emsfb\\Addon_Catalog';
check( 'Addon_Catalog::no_newer_version() exists', method_exists( $cat, 'no_newer_version' ) );
$tmp = sys_get_temp_dir() . '/efb-r14-nonewer-' . getmypid() . '/';
$e = \Emsfb\Addon_Catalog::get( 'AdnFIB' );
$latest = \Emsfb\Addon_Catalog::latest_version( 'AdnFIB' );
@mkdir( dirname( $tmp . $e['version_file'] ), 0777, true );
foreach ( $e['files'] as $f ) { @mkdir( dirname( $tmp . $f ), 0777, true ); file_put_contents( $tmp . $f, "<?php\n" ); }
file_put_contents( $tmp . $e['version_file'], "<?php\nclass X { const VERSION = '1.0.1'; }\n" );
if ( method_exists( $cat, 'no_newer_version' ) ) {
	check( 'no Update tried yet: nothing to say', '' === \Emsfb\Addon_Catalog::no_newer_version( 'AdnFIB', $tmp ) );
	update_option( 'emsfb_addon_update_tried', array( 'AdnFIB' => array( 'latest' => $latest, 'got' => '1.0.1' ) ) );
	check( 'the server gave 1.0.1 again: the card can say "still offers 1.0.1"', '1.0.1' === \Emsfb\Addon_Catalog::no_newer_version( 'AdnFIB', $tmp ) );
	check( '... and Update stays hidden (no loop)', false === \Emsfb\Addon_Catalog::update_available( 'AdnFIB', $tmp ) );
	file_put_contents( $tmp . $e['version_file'], "<?php\nclass X { const VERSION = '{$latest}'; }\n" );
	check( 'once the add-on is current (a later update, an upload) the sentence goes', '' === \Emsfb\Addon_Catalog::no_newer_version( 'AdnFIB', $tmp ) );
	file_put_contents( $tmp . $e['version_file'], "<?php\nclass X { const VERSION = '1.0.1'; }\n" );
	update_option( 'emsfb_addon_update_tried', array( 'AdnFIB' => array( 'latest' => '0.0.9', 'got' => '1.0.1' ) ) );
	check( 'a newer core that knows a newer version offers Update again instead', '' === \Emsfb\Addon_Catalog::no_newer_version( 'AdnFIB', $tmp ) );
}
exec( 'rm -rf ' . escapeshellarg( rtrim( $tmp, '/' ) ) );

$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-Emsfb-addon-catalog.php' );
check( 'the Add-ons page mirror carries it (no_newer)', (bool) preg_match( "/\\\$out\\[\\\$code\\]\\['no_newer'\\]\\s*=\\s*\\\$nn/", $src ) );
$admin = (string) file_get_contents( dirname( __DIR__ ) . '/includes/admin/class-Emsfb-admin.php' );
$i = strpos( $admin, 'public function add_addons_Emsfb' );
$body = substr( $admin, $i, strpos( $admin, 'public function remove_addons_Emsfb' ) - $i );
check( 'the install answer says no_newer when the server gave an older version', (bool) preg_match( "/\\\$no_newer = \\\$got;.*\\\$response\\['no_newer'\\] = \\\$no_newer;/s", $body ) );
check( '... and asks for no reload', false !== strpos( $body, "\$response['requires_reload'] = false;" ) );

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
