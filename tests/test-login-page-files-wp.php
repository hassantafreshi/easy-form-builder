<?php
/**
 * wp-login.php keeps WordPress's one combined style and script file: the plugin must not make WordPress prepare its
 * scripts before the login page begins. The form block is still there, on the login page and everywhere else.
 *
 * On the real site, one process per page: php tests/test-login-page-files-wp.php
 */
require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load();
if ( ! is_readable( $wp_load ) ) { echo "[SKIP] WordPress bootstrap was not found at {$wp_load}\n"; exit( 0 ); }
if ( isset( $argv[1] ) ) {
	$_SERVER['HTTP_HOST'] = $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
	$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'] = $_SERVER['REQUEST_URI'] = '/' . $argv[1];
	define( 'WP_USE_THEMES', false );
	require_once $wp_load;
	$has = static function () { foreach ( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) as $n ) if ( preg_match( '/emsfb|easy-form/i', $n ) ) return true; return false; };
	$set = isset( $GLOBALS['concatenate_scripts'] ) ? var_export( $GLOBALS['concatenate_scripts'], true ) : 'open';
	if ( 'wp-login.php' === $argv[1] ) do_action( 'login_init' );
	echo wp_json_encode( array( 'set' => $set, 'block' => $has() ) );
	exit;
}
$fail = 0;
foreach ( array( 'wp-login.php', 'index.php' ) as $page ) {
	$r = json_decode( (string) strrchr( "\n" . shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . $page ), '{' ), true );
	$rows = array( "{$page}: the form block is registered" => ! empty( $r['block'] ) );
	if ( 'wp-login.php' === $page ) $rows["{$page}: whether files are combined is still open when the page begins"] = isset( $r['set'] ) && 'open' === $r['set'];
	foreach ( $rows as $label => $ok ) { echo ( $ok ? '[PASS] ' : '[FAIL] ' ) . $label . ( $ok ? '' : ' ' . json_encode( $r ) ) . "\n"; $fail += $ok ? 0 : 1; }
}
echo 'RESULTS: ' . ( 3 - $fail ) . " passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
