<?php
/**
 * LOAD-01: what the plugin with every add-on that is there adds to the database queries of a page without a form, of a
 * page with a simple form and of wp-admin > Pages, on a site without an object cache: whole requests, once with the
 * plugin and once without it (each a PHP process of its own; the site's settings are not changed: the add-ons are on in
 * the memory of these requests only). 4.3.1 added 3 and 10 (core alone), 4.4.0 before this 14, 21 and 41.
 * Also: no translation of the plugin is asked for before init, when a theme uses the schedules in its functions.php.
 *
 * Run (under the e2e lock): php tests/test-request-queries-wp.php
 */
require_once __DIR__ . '/wp-env.php';
const LOAD01_MAX = array( 'plain' => 2, 'form' => 7, 'pages' => 8 ); // measured 0, 3 and 5; a query more needs a reason
const LOAD01_TEXTS = 2500; // phrases a request translates: measured 1,550 and 700; the whole list is 3,900 (built six times on wp-admin's screens before)
$wp_load = efb_test_wp_load();

if ( isset( $argv[1] ) && '--child' === $argv[1] ) {
	list( , , $what, $on, $url, $cookie ) = $argv;
	$GLOBALS['l01'] = array( 'n' => 0, 'by' => array(), 'early' => array(), 'texts' => 0 );
	$plugins = static function ( $a ) use ( $on ) { return $on ? $a : array_values( array_filter( (array) $a, static function ( $p ) { return substr( $p, -9 ) !== 'emsfb.php'; } ) ); };
	$keep = static function ( $v, $old ) { return $old; };
	$adn = static function ( $v ) {
		$d = is_string( $v ) ? json_decode( $v, true ) : null;
		if ( ! is_array( $d ) || ! class_exists( '\Emsfb\Addon_Catalog' ) ) return $v;
		foreach ( array_keys( \Emsfb\Addon_Catalog::all() ) as $c ) if ( \Emsfb\Addon_Catalog::files_present( $c ) ) $d[ $c ] = 1;
		return wp_json_encode( $d );
	};
	$count = static function ( $q ) {
		if ( strpos( $q, 'efb_e2e_' ) ) return $q; // the test helpers' own switches: a real site has none
		++$GLOBALS['l01']['n'];
		$by = ''; foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 30 ) as $t ) if ( isset( $t['file'] ) && preg_match( '#(?:Emsfb[^/]*|-efb|/functions|/emsfb)\.php$#', $t['file'] ) && false === strpos( $t['file'], '/wp-includes/' ) ) { $by = basename( $t['file'] ) . ':' . $t['line']; break; }
		if ( $by ) $GLOBALS['l01']['by'][] = $by . ' ' . substr( preg_replace( '/\s+/', ' ', $q ), 0, 120 );
		return $q;
	};
	$early = static function ( $t, $x, $d ) { if ( ! preg_match( '/^(easy-form-builder|efb-)/', $d ) ) return $t; ++$GLOBALS['l01']['texts']; if ( ! did_action( 'init' ) ) $GLOBALS['l01']['early'][] = $x; return $t; };
	$h = static function ( $f, $n ) { return array( 10 => array( array( 'function' => $f, 'accepted_args' => $n ) ) ); };
	$GLOBALS['wp_filter'] = array( 'query' => $h( $count, 1 ), 'option_active_plugins' => $h( $plugins, 1 ), 'pre_update_option_active_plugins' => $h( $keep, 2 ), 'option__transient_emsfb_settings_transient' => $h( $adn, 1 ), 'gettext' => $h( $early, 3 ), 'setup_theme' => $h( 'wp_get_schedules', 0 ) );
	if ( $on ) { // a Pro site: the plan and a code for this address (Pro without a code is a lapse, which the plugin writes down)
		foreach ( array( 'option_emsfb_pro', 'default_option_emsfb_pro' ) as $o ) $GLOBALS['wp_filter'][ $o ] = $h( static function () { return 1; }, 1 );
		$GLOBALS['wp_filter']['pre_option_emsfb_pro_activeCode'] = $h( static function () { return md5( (string) parse_url( $GLOBALS['argv'][4], PHP_URL_HOST ) ) . '@0'; }, 1 );
	}
	$p = parse_url( $url ); $dir = dirname( $wp_load ); $script = 'pages' === $what ? '/wp-admin/edit.php' : '/index.php';
	$_SERVER = array( 'HTTP_HOST' => $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' ), 'REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '127.0.0.1', 'SERVER_PROTOCOL' => 'HTTP/1.1', 'HTTP_USER_AGENT' => 'Mozilla/5.0', 'SERVER_NAME' => $p['host'], 'SERVER_PORT' => (string) ( $p['port'] ?? 80 ), 'REQUEST_TIME' => time(), 'REQUEST_TIME_FLOAT' => microtime( true ),
		'REQUEST_URI' => ( $p['path'] ?? '/' ) . ( isset( $p['query'] ) ? '?' . $p['query'] : '' ), 'QUERY_STRING' => $p['query'] ?? '', 'SCRIPT_NAME' => $script, 'PHP_SELF' => $script, 'SCRIPT_FILENAME' => $dir . $script ) + $_SERVER;
	parse_str( $p['query'] ?? '', $_GET ); $_REQUEST = $_GET;
	if ( '' !== $cookie ) foreach ( explode( '; ', $cookie ) as $c ) { list( $k, $v ) = explode( '=', $c, 2 ); $_COOKIE[ $k ] = $v; }
	define( 'DISABLE_WP_CRON', true );
	ob_start(); $GLOBALS['l01_lv'] = ob_get_level();
	register_shutdown_function( static function () { $html = ''; while ( ob_get_level() ) $html .= ob_get_clean(); $g = $GLOBALS['l01']; echo "\n@@" . json_encode( array( 'n' => $g['n'], 'by' => $g['by'], 'early' => $g['early'], 'texts' => $g['texts'], 'len' => strlen( $html ), 'form' => false !== strpos( $html, 'body_efb_' ), 'menu' => false !== strpos( $html, 'admin.php?page=Emsfb' ), 'end' => false !== strpos( $html, '</html>' ) ), JSON_PARTIAL_OUTPUT_ON_ERROR ) . "\n"; } );
	chdir( dirname( $dir . $script ) );
	require $dir . $script;
	exit( 0 );
}

$pass = 0; $fail = 0;
function t( $label, $ok, $detail = '' ) { global $pass, $fail; if ( $ok ) { $pass++; echo "[PASS] {$label}\n"; } else { $fail++; echo "[FAIL] {$label}" . ( '' !== $detail ? "\n       {$detail}" : '' ) . "\n"; } }
if ( ! is_readable( $wp_load ) ) { echo "[SKIP] WordPress bootstrap was not found at {$wp_load}\n\nRESULTS: 0 passed, 0 failed\n"; exit( 0 ); }
$_SERVER['HTTP_HOST'] = '127.0.0.1'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require_once $wp_load;
global $wpdb;
if ( wp_using_ext_object_cache() ) { echo "[SKIP] this site has an object cache\n\nRESULTS: 0 passed, 0 failed\n"; exit( 0 ); }

$el = array( 'step' => 1, 'required' => '0', 'label_text_color' => 'text-labelEfb', 'el_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d', 'el_height' => 'h-d-efb', 'label_position' => 'up', 'classes' => '', 'message' => '', 'size' => '100' );
$rows = array( array( 'type' => 'form', 'steps' => 1, 'formName' => 'load01', 'email' => '', 'trackingCode' => '1', 'EfbVersion' => 2, 'sendEmail' => '0', 'captcha' => '', 'stateForm' => 0, 'thank_you' => 'msg', 'button_single_text' => 'Send', 'button_color' => 'btn-primary', 'el_text_color' => 'text-white', 'icon' => 'bi-send', 'show_icon' => '1', 'button_Next_text' => 'Next', 'button_Previous_text' => 'Previous', 'button_Next_icon' => 'bi-chevron-right', 'button_Previous_icon' => 'bi-chevron-left', 'icon_color' => 'text-white', 'el_height' => 'h-d-efb', 'label_text_color' => 'text-darkb', 'message_text_color' => 'text-muted' ),
	array( 'id_' => '1', 'type' => 'step', 'step' => 1, 'name' => 'Step 1', 'amount' => 1, 'icon' => 'bi-ui-checks-grid', 'label_text_color' => 'text-darkb', 'message' => '' ),
	array( 'id_' => 'nm', 'dataId' => 'nm-id', 'type' => 'text', 'name' => 'Name', 'amount' => 2 ) + $el, array( 'id_' => 'em', 'dataId' => 'em-id', 'type' => 'email', 'name' => 'E-mail', 'amount' => 3 ) + $el, array( 'id_' => 'ms', 'dataId' => 'ms-id', 'type' => 'textarea', 'name' => 'Message', 'amount' => 4 ) + $el );
$wpdb->insert( $wpdb->prefix . 'emsfb_form', array( 'form_name' => 'load01', 'form_structer' => str_replace( '"', '\\"', wp_json_encode( $rows ) ), 'form_email' => '', 'form_type' => 'form', 'form_created_by' => '1', 'form_access_by' => '' ) );
$fid = (int) $wpdb->insert_id;
$page = static function ( $title, $body ) { return (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $body, 'post_author' => 1 ) ); };
$ids = array( $page( 'load01 plain', '<p>Text.</p>' ), $page( 'load01 form', '[EMS_Form_Builder id=' . $fid . ']' ) );
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]; $exp = time() + 3600; $tok = WP_Session_Tokens::get_instance( $admin->ID ); $token = $tok->create( $exp );
register_shutdown_function( static function () use ( $wpdb, $fid, $ids, $tok, $token ) {
	foreach ( $ids as $i ) wp_delete_post( $i, true );
	$tok->destroy( $token );
	if ( $fid ) foreach ( array( 'emsfb_form' => 'form_id', 'emsfb_stats_' => 'form_id', 'emsfb_stts_' => 'fid' ) as $t => $c ) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}{$t} WHERE {$c} = %d", $fid ) );
} );
$cookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie( $admin->ID, $exp, 'logged_in', $token ) . '; ' . AUTH_COOKIE . '=' . wp_generate_auth_cookie( $admin->ID, $exp, 'auth', $token );
$urls = array( 'plain' => get_permalink( $ids[0] ), 'form' => get_permalink( $ids[1] ), 'pages' => admin_url( 'edit.php?post_type=page' ) );
$run = static function ( $what, $on ) use ( $urls, $cookie ) {
	$best = null;
	for ( $i = 0; $i < 3; $i++ ) { // the smallest of three: the first may write what the next ones read
		$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=0 ' . escapeshellarg( __FILE__ ) . ' --child ' . $what . ' ' . (int) $on . ' ' . escapeshellarg( $urls[ $what ] ) . ' ' . escapeshellarg( 'pages' === $what ? $cookie : '' ) . ' 2>/dev/null' );
		$r = preg_match( '/@@(\{.*\})/', $out, $m ) ? json_decode( $m[1], true ) : null;
		if ( $r && ( ! $best || $r['n'] < $best['n'] ) ) $best = $r;
	}
	return $best ?: array( 'n' => 0, 'by' => array(), 'early' => array( 'no answer' ), 'texts' => PHP_INT_MAX, 'len' => 0, 'form' => false, 'menu' => false, 'end' => false );
};
foreach ( array( 'plain' => 'a page without a form', 'form' => 'a page with a simple form', 'pages' => 'wp-admin > Pages' ) as $k => $name ) {
	$off = $run( $k, false ); $on = $run( $k, true ); $more = $on['n'] - $off['n'];
	$real = $off['end'] && $on['end'] && $off['n'] > 5 && ( 'plain' === $k || ( 'form' === $k ? $on['form'] && ! $off['form'] : $on['menu'] && ! $off['menu'] ) );
	t( "{$name}: both requests really drew it ({$off['n']} queries without the plugin, {$on['n']} with it)", $real, json_encode( array( array_diff_key( $off, array( 'by' => 1 ) ), array_diff_key( $on, array( 'by' => 1 ) ) ) ) );
	t( "{$name}: at most " . LOAD01_MAX[ $k ] . " queries more with the plugin ({$more})", $real && $more <= LOAD01_MAX[ $k ], implode( "\n       ", $on['by'] ) );
	t( "{$name}: no translation is asked for before init", ! $on['early'], implode( ' | ', array_unique( $on['early'] ) ) );
	t( "{$name}: only the phrases it needs are translated ({$on['texts']} asked for)", $on['texts'] <= LOAD01_TEXTS );
}
// Settings that do not name the add-ons (a new site, or one updated and not saved since): each has an option of its own.
add_filter( 'efb_addon_catalog', static function ( $m ) { foreach ( array( 'AdnZZA', 'AdnZZB', 'AdnZZC', 'AdnZZD', 'AdnZZE' ) as $c ) $m[ $c ] = array( 'dir' => 'none', 'name' => $c, 'loader' => 'routes' ); return $m; } );
\Emsfb\Addon_Catalog::reset_loaded();
wp_cache_flush(); $asked = array(); $see = static function ( $q ) use ( &$asked ) { if ( strpos( $q, 'emsfb_addon_Adn' ) ) $asked[] = substr( $q, 0, 200 ); return $q; };
add_filter( 'query', $see ); \Emsfb\Addon_Catalog::load( (object) array(), '/nowhere' ); remove_filter( 'query', $see );
t( "settings that do not name the add-ons yet: their options are read together (queries: " . count( $asked ) . '; one each before)', 1 === count( $asked ), implode( "\n       ", $asked ) );
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
