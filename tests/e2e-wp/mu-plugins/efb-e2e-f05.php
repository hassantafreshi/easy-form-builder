<?php
/**
 * Plugin Name: EFB e2e F05 helpers (local test site only)
 * Description: For tests/test-choices-*-http.php, tests/test-stock-concurrency-wp.php and the e2e scenarios
 *              "f05*", through the plugin's own filter only (what a site owner could do): efb_choices_plan
 *              opens the Pro parts of F05 (per-choice capacity, dynamic choices) while the option
 *              efb_e2e_f05_plan is "open"; on this site a Pro plan without a licence falls back to Free Plus.
 *              With "free" every F05 part needs Free (the Free Plus ranking too), with "locked" the Pro parts
 *              stay locked (the default rule). Copied by ctl.php f05-mu.
 */
// QA r21 T1 (a test run is a guest on the site): this helper is there only for a test run's own processes
// (efb-e2e-0guard.php); for the owner and for visitors, and on a site without the guard, it does nothing.
if ( ! function_exists( 'efb_e2e_guest_free' ) && is_readable( __DIR__ . '/efb-e2e-0guard.php' ) ) require_once __DIR__ . '/efb-e2e-0guard.php';
if ( ! function_exists( 'efb_e2e_guest_free' ) || ! efb_e2e_guest_free() ) return;
add_filter(
	'efb_choices_plan',
	static function ( $need, $part ) {
		$o = get_option( 'efb_e2e_f05_plan' );
		if ( $o === 'open' && $need === 'pro' ) return 'free_plus';
		if ( $o === 'free' ) return 'free';
		return $need;
	},
	10,
	2
);
