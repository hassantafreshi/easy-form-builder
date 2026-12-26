<?php
/**
 * Not a test. QA r21 T1 (decision 23 on test sites): the mark of a test that loads WordPress in its own process
 * (wp-load.php) and sends requests to the site itself (wp_remote_post(), cURL). A test run is a guest on the site: the
 * helpers' switches, stand-ins and mail capture are there only for requests that carry the run's mark
 * (tests/e2e-wp/mu-plugins/efb-e2e-0guard.php); a request without it is a visitor's. One line, before wp-load.php:
 *
 *   require_once __DIR__ . '/run-mark.php';
 *
 *   - every request this process sends to the site through the HTTP API then carries the mark; a cURL handle of the
 *     test's own takes the header from efb_run_mark();
 *   - the switches this process changes are recorded with the value they had and go back when it ends, by the next
 *     helper start after a kill; until then only this run's requests see them;
 *   - its mails leave no rows in the site's e-mail log (efb_email_log);
 *   - what no stand-in answers never reaches a real payment, captcha or mail provider (it is refused, and said here).
 *   - the forms, entries and pages this process inserts are recorded as a helper call's are and go with the run, by the
 *     next helper start after a kill (QA r21 T5).
 * It does not keep the settings row or the plan: a test that changes them puts them back itself, or uses
 * tests/f11-http-lib.php, whose requests carry the mark anyway. Inside another run the mark is that run's.
 */

putenv( 'EFB_E2E_HELPER=1' );

if ( ! function_exists( 'efb_run_mark' ) ) {

	/** The header line that marks a request as this run's. */
	function efb_run_mark() {
		return 'X-EFB-E2E-Run: ' . (int) getenv( 'EFB_E2E_KEEP_PID' );
	}

	/** WordPress is there: the guard is on the site, what stopped runs left is off, this run has its record until it ends. */
	function efb_run_mark_open() {
		require_once __DIR__ . '/e2e-wp/site-keep.php';
		efb_e2e_guest_install();
		foreach ( efb_e2e_guest_sweep() as $line ) echo $line, "\n";
		$run = getmypid();
		efb_e2e_guest_open( $run, array( 'nolog' => 1 ) );
		register_shutdown_function( static function () use ( $run ) {
			if ( getmypid() !== $run ) return;
			foreach ( efb_e2e_guest_refusals( $run ) as $line ) echo $line, "\n";
			try { efb_e2e_scaffold_take(); efb_e2e_scaffold_sweep( $run ); } catch ( Throwable $e ) { /* the site is gone */ }
			efb_e2e_guest_close( $run );
		} );
		// Ctrl-C and the suite's timeout end the run through exit, so the function above runs.
		if ( function_exists( 'pcntl_signal' ) && function_exists( 'pcntl_async_signals' ) ) {
			pcntl_async_signals( true );
			foreach ( array( SIGINT, SIGTERM, SIGHUP ) as $sig ) pcntl_signal( $sig, static function ( $s ) { exit( 128 + $s ); } );
		}
	}

	/** What this process inserts is the run's from now on (made-scaffold.php). */
	function efb_run_mark_made() {
		require_once __DIR__ . '/e2e-wp/made-scaffold.php';
		efb_e2e_scaffold_track( (int) getenv( 'EFB_E2E_KEEP_PID' ), false, true );
	}

	$GLOBALS['wp_filter']['muplugins_loaded'][-999]['efb_run_mark_made'] = array( 'function' => 'efb_run_mark_made', 'accepted_args' => 0 );
	if ( ! getenv( 'EFB_E2E_KEEP_PID' ) ) {
		putenv( 'EFB_E2E_KEEP_PID=' . getmypid() );
		// A guard from an older checkout on the site would be the one this process loads: today's takes its place first.
		foreach ( array( getenv( 'EFB_WP_LOAD' ) ? dirname( (string) getenv( 'EFB_WP_LOAD' ) ) : '', (string) getenv( 'EFB_E2E_SITE_DIR' ) ) as $efb_dir ) {
			$efb_src = __DIR__ . '/e2e-wp/mu-plugins/efb-e2e-0guard.php';
			$efb_dst = rtrim( $efb_dir, '/' ) . '/wp-content/mu-plugins/efb-e2e-0guard.php';
			if ( '' !== $efb_dir && is_file( $efb_dst ) && sha1_file( $efb_dst ) !== sha1_file( $efb_src ) && copy( $efb_src, $efb_dst . '.tmp' ) ) rename( $efb_dst . '.tmp', $efb_dst );
		}
		unset( $efb_dir, $efb_src, $efb_dst );
		$GLOBALS['wp_filter']['muplugins_loaded'][-1000]['efb_run_mark'] = array( 'function' => 'efb_run_mark_open', 'accepted_args' => 0 ); // before WordPress: wp-includes/plugin.php takes it over
	}
}
