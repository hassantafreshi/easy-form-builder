<?php
/**
 * Plugin Name: EFB e2e F09 helpers (local test site only)
 * Description: For the e2e scenarios f09*, through the plugin's own filters only (what a site owner could do):
 *              efb_repeater_plan opens the Pro part of F09 (repeating rows) and efb_calc_plan the calc price while
 *              the option efb_e2e_f09_plan is "open"; on this site a Pro plan without a licence falls back to Free
 *              Plus. Copied by ctl.php f09-mu.
 */
// QA r21 T1 (a test run is a guest on the site): this helper is there only for a test run's own processes
// (efb-e2e-0guard.php); for the owner and for visitors, and on a site without the guard, it does nothing.
if ( ! function_exists( 'efb_e2e_guest_free' ) && is_readable( __DIR__ . '/efb-e2e-0guard.php' ) ) require_once __DIR__ . '/efb-e2e-0guard.php';
if ( ! function_exists( 'efb_e2e_guest_free' ) || ! efb_e2e_guest_free() ) return;
add_filter(
	'efb_repeater_plan',
	static function ( $need, $part ) {
		return get_option( 'efb_e2e_f09_plan' ) === 'open' && $need === 'pro' ? 'free_plus' : $need;
	},
	10,
	2
);
add_filter(
	'efb_calc_plan',
	static function ( $need, $part ) {
		return get_option( 'efb_e2e_f09_plan' ) === 'open' && $need === 'pro' ? 'free_plus' : $need;
	},
	11,
	2
);
