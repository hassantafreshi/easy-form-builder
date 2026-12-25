<?php
/**
 * Test site only (tests/e2e-wp/scenario-p2-fixw1.js, P2 review fixes): the option efb_e2e_salt_postfix changes the
 * site's "secure_auth" security key as a move to a new wp-config.php would (SEC-05 R23 / R24). Only that scheme: the
 * login cookies of this plain-http site use the "auth" and "logged_in" keys, so the admin stays signed in.
 */
// QA r21 T1 (a test run is a guest on the site): this helper is there only for a test run's own processes
// (efb-e2e-0guard.php); for the owner and for visitors, and on a site without the guard, it does nothing.
if ( ! function_exists( 'efb_e2e_guest_free' ) && is_readable( __DIR__ . '/efb-e2e-0guard.php' ) ) require_once __DIR__ . '/efb-e2e-0guard.php';
if ( ! function_exists( 'efb_e2e_guest_free' ) || ! efb_e2e_guest_free() ) return;
add_filter('salt', function ($salt, $scheme) {
	$p = get_option('efb_e2e_salt_postfix', '');
	return ($scheme === 'secure_auth' && is_string($p) && $p !== '') ? $salt . $p : $salt;
}, 10, 2);
