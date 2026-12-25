<?php
/**
 * QA r20 T1 / T4 (decision 23 on test sites): loaded at the start of every helper command file (ctl-*.php). What the
 * command itself makes is recorded for the test run that called it, as in ctl.php, and goes when that run ends or by the
 * next helper call after a kill; never anything the command did not make itself:
 *   - accounts (made-users.php), forms, entries, pages (made-scaffold.php), by the id its own INSERT got;
 *   - a test mu-plugin (tests/e2e-wp/mu-plugins/) it copied where there was none, while it is still that file;
 *   - a settings write leaves the row's e-mail, edit_by and date as they are (site-owner.php).
 * Local test site only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/made-users.php';
require_once __DIR__ . '/made-scaffold.php';
efb_e2e_guest_install(); // QA r21 T1: the helpers' switches are there for the runs' own processes only (efb-e2e-0guard.php)
efb_e2e_guest_need_run();
foreach ( array_merge( efb_e2e_users_track(), efb_e2e_scaffold_track() ) as $efb_e2e_track_line ) {
	if ( defined( 'STDERR' ) ) fwrite( STDERR, $efb_e2e_track_line . "\n" );
}
efb_e2e_site_row_hold();

if ( ! function_exists( 'efb_e2e_helper_mu_files' ) ) {
	/** The test mu-plugins that are on the site now. */
	function efb_e2e_helper_mu_files() {
		$o = array();
		foreach ( (array) glob( __DIR__ . '/mu-plugins/*.php' ) as $f ) if ( is_file( WPMU_PLUGIN_DIR . '/' . basename( $f ) ) ) $o[] = basename( $f );
		return $o;
	}
	$GLOBALS['efb_e2e_helper_mu'] = efb_e2e_helper_mu_files();
	register_shutdown_function( static function () {
		clearstatcache();
		foreach ( array_diff( efb_e2e_helper_mu_files(), $GLOBALS['efb_e2e_helper_mu'] ) as $n ) {
			$sha = sha1_file( __DIR__ . '/mu-plugins/' . $n );
			if ( sha1_file( WPMU_PLUGIN_DIR . '/' . $n ) === $sha && ! is_file( efb_e2e_site_made_dir() . '/' . $n . '.json' ) ) efb_e2e_scaffold_mu_made( $n, $sha );
		}
	} );
}
