<?php
/**
 * QA r15 A1: a fresh Install whose zip is older than the version this core knows.
 * r14 told the owner "The update server still offers version 1.0.1; this site has 1.0.1" after any install that brought
 * an older version, a fresh Install included, and the card kept showing Install until a manual reload (the answer said
 * no_newer and asked for no reload). Only an Update (the add-on was on the site before) gets that sentence; a fresh
 * Install answers as a normal install (reload, the card shows it installed) and the sentence does not come after a
 * reload either. Update stays hidden for that version in both cases (no loop, owner round 14). Decision 22.
 *
 * The install's own block (from `$no_newer = '';` to the answer) is run here with the catalogue and stand-ins.
 * Run: php tests/test-addon-fresh-install-r15.php
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'EMSFB_PLUGIN_VERSION', '4.3.2' );
$test_options = array();
function get_option( $key, $default = false ) { global $test_options; return array_key_exists( $key, $test_options ) ? $test_options[ $key ] : $default; }
function update_option( $key, $value, $autoload = null ) { global $test_options; $test_options[ $key ] = $value; return true; }
function delete_option( $key ) { global $test_options; unset( $test_options[ $key ] ); return true; }
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-addon-catalog.php';

$passed = 0;
$failed = 0;
function check( $label, $ok, $detail = '' ) {
	global $passed, $failed;
	if ( $ok ) { $passed++; echo "[PASS] {$label}\n"; } else { $failed++; echo "[FAIL] {$label}" . ( $detail !== '' ? " -- {$detail}" : '' ) . "\n"; }
}

$admin = (string) file_get_contents( dirname( __DIR__ ) . '/includes/admin/class-Emsfb-admin.php' );
$i     = strpos( $admin, 'public function add_addons_Emsfb' );
$body  = substr( $admin, $i, strpos( $admin, 'public function remove_addons_Emsfb' ) - $i );

// Whether the add-on was on the site is read before anything is downloaded.
$dl = strpos( $body, 'wp_remote_get(' );
$wi = strpos( $body, '$was_installed =' );
check( 'the install notes whether the add-on was on the site before it downloads anything', false !== $wi && false !== $dl && $wi < $dl, 'was_installed at ' . var_export( $wi, true ) . ', wp_remote_get at ' . var_export( $dl, true ) );

// The block that decides "no newer version" (from `$no_newer = '';` up to the request_completed log).
$a = strpos( $body, "\$no_newer = '';" );
$b = strpos( $body, "\$this->addon_install_log_efb('request_completed'" );
$block = ( false !== $a && false !== $b ) ? substr( $body, $a, $b - $a ) : '';
check( 'the "no newer version" block is found', '' !== $block );

$tmp = sys_get_temp_dir() . '/efb-r15-fresh-' . getmypid() . '/';
$e   = \Emsfb\Addon_Catalog::get( 'AdnFIB' );
$latest = \Emsfb\Addon_Catalog::latest_version( 'AdnFIB' );
@mkdir( dirname( $tmp . $e['version_file'] ), 0777, true );
foreach ( $e['files'] as $f ) { @mkdir( dirname( $tmp . $f ), 0777, true ); file_put_contents( $tmp . $f, "<?php\n" ); }
// The server sent 1.0.1, older than the catalogue's latest.
file_put_contents( $tmp . $e['version_file'], "<?php\nclass X { const VERSION = '1.0.1'; }\n" );
check( 'the catalogue knows a newer version than the zip (the case)', '' !== $latest && version_compare( '1.0.1', $latest, '<' ), $latest );

/** Runs the install's block with the add-on files in $tmp (installed_version() reads EMSFB_PLUGIN_DIRECTORY). */
function efb_run_block( $block, $post_value, $was_installed ) {
	$no_newer = null;
	$code = str_replace( '\\Emsfb\\Addon_Catalog::installed_version($post_value)', '\\Emsfb\\Addon_Catalog::installed_version($post_value, $GLOBALS[\'tmp\'])', $block );
	eval( $code );
	return $no_newer;
}

if ( '' !== $block ) {
	// An Update: the add-on was on the site; the server still gives 1.0.1.
	$test_options = array();
	$nn = efb_run_block( $block, 'AdnFIB', true );
	check( 'Update that brought no newer version: the answer says no_newer = 1.0.1 (r14 A1 kept)', '1.0.1' === $nn, var_export( $nn, true ) );
	check( '... the card says so after a reload too', '1.0.1' === \Emsfb\Addon_Catalog::no_newer_version( 'AdnFIB', $tmp ) );
	check( '... and Update stays hidden (no loop)', false === \Emsfb\Addon_Catalog::update_available( 'AdnFIB', $tmp ) );

	// A fresh Install: the add-on was not there before.
	$test_options = array();
	$nn = efb_run_block( $block, 'AdnFIB', false );
	check( 'fresh Install of an older zip: no "the update server still offers..." (no no_newer in the answer)', '' === $nn, var_export( $nn, true ) );
	check( '... nor after a reload (the card shows it installed, no sentence)', '' === \Emsfb\Addon_Catalog::no_newer_version( 'AdnFIB', $tmp ), \Emsfb\Addon_Catalog::no_newer_version( 'AdnFIB', $tmp ) );
	check( '... and no Update right after installing it (the server has nothing newer)', false === \Emsfb\Addon_Catalog::update_available( 'AdnFIB', $tmp ) );

	// A newer core that knows a newer version offers Update again after a fresh Install as well.
	$tried = get_option( 'emsfb_addon_update_tried', array() );
	$tried['AdnFIB']['latest'] = '0.0.1';
	update_option( 'emsfb_addon_update_tried', $tried );
	check( 'a later core that knows a newer version offers Update again', true === \Emsfb\Addon_Catalog::update_available( 'AdnFIB', $tmp ) );

	// A fresh Install that brought the current version: nothing stored.
	$test_options = array();
	file_put_contents( $tmp . $e['version_file'], "<?php\nclass X { const VERSION = '{$latest}'; }\n" );
	$nn = efb_run_block( $block, 'AdnFIB', false );
	check( 'fresh Install of the current version: plain install, nothing stored', '' === $nn && false === get_option( 'emsfb_addon_update_tried', false ) );
}
exec( 'rm -rf ' . escapeshellarg( rtrim( $tmp, '/' ) ) );

// The answer for a fresh Install is a normal one: the page reloads and the card shows it installed.
check( 'only no_newer stops the reload (a fresh Install keeps requires_reload)', (bool) preg_match( "/if \\(\\\$no_newer !== ''\\) \\{[^}]*\\\$response\\['requires_reload'\\] = false;/s", $body ) );

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
