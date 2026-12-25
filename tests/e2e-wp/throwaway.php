<?php
/**
 * Not a test. QA r21 T4 (decision 23 on test sites): a helper that wipes or rewrites a whole site on purpose (ctl.php
 * wipe, the whole run of run.js, its fresh-install scenario 1) does it only on a site marked as a throw-away test site.
 * The mark is the empty file wp-content/efb-e2e-throwaway in that site (it stays with the site, not with a shell), or
 * GITHUB_ACTIONS=true, which GitHub sets on its own machines: each CI job installs its site and drops it at the end.
 * Loaded inside WordPress. tests/e2e-wp/README.md, "A test run is a guest".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'efb_e2e_throwaway_refusal' ) ) {
	/** Why $what is not done here, and how to mark the site; '' when the site is marked. */
	function efb_e2e_throwaway_refusal( $what ) {
		$mark = WP_CONTENT_DIR . '/efb-e2e-throwaway';
		if ( is_file( $mark ) || 'true' === getenv( 'GITHUB_ACTIONS' ) ) return '';
		$n = array();
		foreach ( array( 'emsfb_form' => 'form(s)', 'emsfb_msg_' => 'entry(ies)' ) as $t => $l ) {
			$was = $GLOBALS['wpdb']->suppress_errors( true );
			$n[] = (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->prefix}{$t}" ) . ' ' . $l; // phpcs:ignore
			$GLOBALS['wpdb']->suppress_errors( $was );
		}
		return 'REFUSED: ' . $what . ' deletes everything Easy Form Builder stored on ' . home_url() . ' (now ' . implode( ' and ', $n ) . ', the settings, the plan). Nothing was changed. '
			. 'It runs only on a site marked as a throw-away test site. If nothing on this site is needed, mark it and run again: touch ' . escapeshellarg( $mark );
	}
}
