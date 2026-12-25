<?php
/**
 * Plugin Name: EFB e2e F04 helpers (local test site only)
 * Description: For the e2e scenario "f04pay", through the plugin's own filter only (what a site owner could do):
 *              efb_calc_plan opens the Pro part of F04 (a calc result as the amount to pay) while the option
 *              efb_e2e_f04_plan is "open"; on this site a Pro plan without a licence falls back to Free Plus.
 *              Copied by ctl.php f04-mu.
 */
// QA r21 T1 (a test run is a guest on the site): this helper is there only for a test run's own processes
// (efb-e2e-0guard.php); for the owner and for visitors, and on a site without the guard, it does nothing.
if ( ! function_exists( 'efb_e2e_guest_free' ) && is_readable( __DIR__ . '/efb-e2e-0guard.php' ) ) require_once __DIR__ . '/efb-e2e-0guard.php';
if ( ! function_exists( 'efb_e2e_guest_free' ) || ! efb_e2e_guest_free() ) return;
add_filter(
	'efb_calc_plan',
	static function ( $need, $part ) {
		return get_option( 'efb_e2e_f04_plan' ) === 'open' && $need === 'pro' ? 'free_plus' : $need;
	},
	10,
	2
);
