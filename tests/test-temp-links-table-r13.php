<?php
/**
 * QA r13 A4: the register / password-recovery links live in wp_emsfb_temp_links, which was created only when an
 * administrator saved a login or register form in the builder (or imported one). A site whose table is missing (a
 * form copied from another site, a restored database, the option emsfb_temp_links_table_exists saying "yes" for a
 * table that is gone) sent the recovery e-mail with a link that could never work and logged "Table
 * 'wp_emsfb_temp_links' doesn't exist" on every request. The table is now created when it is needed.
 *
 * Uses the test site (tests/wp-env.php). Run: php tests/test-temp-links-table-r13.php
 */

require_once __DIR__ . '/wp-env.php';
$load = efb_test_wp_load();
if ( ! is_file( $load ) ) {
	echo "[SKIP] WordPress bootstrap was not found at {$load}\n";
	exit( 0 );
}
require_once $load;

$passed = 0;
$failed = 0;
function t( $name, $ok, $detail = '' ) {
	global $passed, $failed;
	if ( $ok ) { $passed++; echo "[PASS] {$name}\n"; return; }
	$failed++;
	echo "[FAIL] {$name}" . ( $detail !== '' ? "\n       {$detail}" : '' ) . "\n";
}

global $wpdb;
$table   = $wpdb->prefix . 'emsfb_temp_links';
$exists  = function () use ( $wpdb, $table ) { return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table; };
$saved   = $exists() ? $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A ) : null; // phpcs:ignore
$opt     = get_option( 'emsfb_temp_links_table_exists', null );
$wpdb->suppress_errors( true );

// The stale case: the option says the table is there, the table is gone.
$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore
update_option( 'emsfb_temp_links_table_exists', true );
t( 'set-up: the table is gone while the option says it exists', ! $exists() );

if ( ! class_exists( '\Emsfb\_Public' ) ) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-public.php';
$pub = ( new ReflectionClass( '\Emsfb\_Public' ) )->newInstanceWithoutConstructor();
$pub->ip = '127.0.0.1';
$wpdb->last_error = '';
$errors = array();
$r = null;
try {
	$r = $pub->fun_get_content_email_register_recovery_efb( 1, 'admin', 'admin@example.test', 1, 'recovery', 0 );
} catch ( \Throwable $e ) {
	$errors[] = get_class( $e ) . ': ' . $e->getMessage();
}
if ( $wpdb->last_error !== '' ) $errors[] = $wpdb->last_error;
t( 'the recovery e-mail path runs without a database error', array() === $errors, implode( ' | ', $errors ) );
t( 'the table exists afterwards', $exists() );
$sid = is_array( $r ) && preg_match( '/[?&]sc=([A-Za-z0-9]{32})/', (string) $r['url'], $m ) ? $m[1] : '';
$row = $sid !== '' && $exists() ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE code = %s", $sid ) ) : null; // phpcs:ignore
t( 'the link in the e-mail is stored, so it works when the visitor opens it', is_object( $row ) && (string) $row->username === 'admin' && (int) $row->status_ === 0 );

// Opening a recovery link and setting the password on a site without the table: no database error either.
$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore
$wpdb->last_error = '';
$errs2 = array();
try {
	$fn = get_efbFunction();
	if ( method_exists( $fn, 'ensure_temp_links_table_efb' ) ) $fn->ensure_temp_links_table_efb( true );
	else $errs2[] = 'no ensure_temp_links_table_efb()';
} catch ( \Throwable $e ) {
	$errs2[] = $e->getMessage();
}
t( 'the reading paths have the same guard', false !== strpos( (string) file_get_contents( EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-public.php' ), 'ensure_temp_links_table_efb' ) && substr_count( (string) file_get_contents( EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-public.php' ), 'ensure_temp_links_table_efb' ) >= 3 );
t( 'the guard creates the table again', $exists() && array() === $errs2, implode( ' | ', $errs2 ) );
t( 'the option tells the truth afterwards', (bool) get_option( 'emsfb_temp_links_table_exists' ) === true );

// Put the site back as it was (decision 23: the rows that were there come back).
$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore
if ( is_array( $saved ) ) {
	foreach ( $saved as $row ) $wpdb->insert( $table, $row );
} elseif ( $saved === null ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore
}
if ( $opt === null ) delete_option( 'emsfb_temp_links_table_exists' ); else update_option( 'emsfb_temp_links_table_exists', $opt );

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
