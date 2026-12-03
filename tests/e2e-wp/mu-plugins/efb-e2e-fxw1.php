<?php
/**
 * Test site only (tests/e2e-wp/scenario-p2-fixw1.js, P2 review fixes): the option efb_e2e_salt_postfix changes the
 * site's "secure_auth" security key as a move to a new wp-config.php would (SEC-05 R23 / R24). Only that scheme: the
 * login cookies of this plain-http site use the "auth" and "logged_in" keys, so the admin stays signed in.
 */
add_filter('salt', function ($salt, $scheme) {
	$p = get_option('efb_e2e_salt_postfix', '');
	return ($scheme === 'secure_auth' && is_string($p) && $p !== '') ? $salt . $p : $salt;
}, 10, 2);
