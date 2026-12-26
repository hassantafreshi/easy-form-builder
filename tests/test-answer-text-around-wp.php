<?php
/**
 * A theme or a plugin that prints text or a PHP message before the answers of the site: the answer of a route of the plugin
 * is its JSON alone, with its status; another plugin's route is left as it is. Each request is a PHP process of its own
 * that runs WordPress to its end.
 *
 * Run: EFB_WP_ROOT=/path/to/wordpress php tests/test-answer-text-around-wp.php   (WordPress with the plugin active)
 */
$root = getenv( 'EFB_WP_ROOT' );
if ( ! $root || ! is_file( rtrim( $root, '/' ) . '/wp-load.php' ) ) { echo "SKIP: set EFB_WP_ROOT to a WordPress root\n"; exit( 0 ); }
$root = rtrim( $root, '/' );
if ( isset( $argv[1] ) ) {
	list( , $route, $where ) = $argv;
	$_SERVER = array_merge( $_SERVER, array( 'REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'localhost', 'SERVER_NAME' => 'localhost', 'SERVER_PROTOCOL' => 'HTTP/1.1', 'REMOTE_ADDR' => '127.0.0.1', 'REQUEST_URI' => '/index.php?rest_route=' . rawurlencode( $route ) ) );
	$_GET = $_REQUEST = array( 'rest_route' => $route );
	require $root . '/wp-includes/plugin.php';
	$say = static function ( $x = null ) { echo '<b>Notice</b>: {"theme"}: text of a theme '; return $x; };
	foreach ( explode( ',', $where ) as $hook ) if ( '' !== $hook ) add_filter( $hook, $say, 1 );
	if ( strpos( $where, 'open' ) !== false ) add_action( 'init', static function () { ob_start(); echo 'a buffer nobody closes '; } );
	register_shutdown_function( static function () { fwrite( STDERR, 'status ' . (int) http_response_code() ); } );
	define( 'WP_USE_THEMES', true );
	require $root . '/wp-blog-header.php';
	exit;
}
$passed = 0; $failed = 0;
function t( $name, $ok, $info = '' ) { global $passed, $failed; if ( $ok ) { $passed++; echo "[PASS] {$name}\n"; } else { $failed++; echo "[FAIL] {$name}: {$info}\n"; } }
$ask = static function ( $route, $where ) {
	$p = proc_open( array( PHP_BINARY, '-d', 'output_buffering=0', '-d', 'display_errors=0', __FILE__, $route, $where ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
	$out = stream_get_contents( $pipes[1] ); $err = stream_get_contents( $pipes[2] ); proc_close( $p );
	return array( $out, preg_match( '/status (\d+)/', $err, $m ) ? (int) $m[1] : 0 );
};
// A question to the code finder without a code is refused by the route itself; WordPress answers "no route" for GET.
$own = '/Emsfb/v1/forms/response/get';
foreach ( array( 'nothing' => '', 'text of the theme while it loads' => 'after_setup_theme', 'text at init and in rest_api_init' => 'init,rest_api_init', 'text while the answer is made' => 'rest_pre_dispatch,rest_post_dispatch', 'a buffer that stays open' => 'after_setup_theme,open' ) as $name => $where ) {
	list( $out, $status ) = $ask( $own, $where );
	$d = json_decode( $out, true );
	t( "{$name}: the answer is JSON alone", is_array( $d ) && isset( $d['code'] ), substr( $out, 0, 120 ) );
	t( "{$name}: with its status", 404 === $status, $status );
}
list( $out ) = $ask( '/wp/v2/types/nothing', 'after_setup_theme' );
t( 'a route of WordPress is left as it is', 0 === strpos( $out, '<b>Notice</b>' ), substr( $out, 0, 120 ) );
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
