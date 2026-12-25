<?php
/**
 * Plugin Name: EFB e2e helpers (local test site only)
 * Description: Lets tests/e2e-wp restrict plan changes through the documented efb_can_change_plan
 *              filter, the way a site owner would. Copied into wp-content/mu-plugins by the README setup.
 */

function efb_e2e_mu_loaded() {
	return true;
}

/**
 * QA r21 T1 (a test run is a guest on the site): whether this process is a test run's own (efb-e2e-0guard.php: a request
 * with a live run's mark, a helper call). The plan restriction, the test gateway and the mail recorder below are there
 * for those alone; for the owner and for visitors, and on a site without the guard, they do nothing, so a visitor's
 * mail goes out and a switch a killed run left stops by itself.
 */
function efb_e2e_mu_run() {
	if ( ! function_exists( 'efb_e2e_guest_free' ) && is_readable( __DIR__ . '/efb-e2e-0guard.php' ) ) {
		require_once __DIR__ . '/efb-e2e-0guard.php';
	}
	return function_exists( 'efb_e2e_guest_free' ) && efb_e2e_guest_free();
}

add_filter(
	'efb_can_change_plan',
	static function ( $ok ) {
		if ( efb_e2e_mu_run() && get_option( 'efb_e2e_restrict_plan' ) && ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		return $ok;
	}
);

/*
 * QA r21 T5: on a site with some entries the plugin asks its owner for a review; the window covered the buttons a
 * scenario clicks. Not asked while a scenario of run.js looks (option efb_e2e_no_review, lib.js keepForRun()).
 */
add_filter(
	'emsfb_review_should_ask_efb',
	static function ( $ask ) {
		return efb_e2e_mu_run() && get_option( 'efb_e2e_no_review' ) ? false : $ask;
	}
);

/*
 * PAY-OUT step 5: forms of the older Stripe / PayPal / Persia Pay fields are not moved in the background on the test site
 * (the documented filter efb_legacy_migration_auto), so the tests of those fields keep their forms; the PAY-OUT tests
 * move them through the admin's REST routes. The option efb_e2e_legacy_auto turns the background move on (for a test
 * run's own processes: QA r21 T1). This one is a property of a site that carries this file, not a switch of a run:
 * tests/e2e-wp/README.md, "A test run is a guest".
 */
add_filter(
	'efb_legacy_migration_auto',
	static function ( $on ) {
		return get_option( 'efb_e2e_legacy_auto' ) ? $on : false;
	}
);

/*
 * PAY00 (scenario 9): the test gateway "efbmock" and its fake provider are not part of the plugin;
 * they live in tests/payments-mock and are registered here, like a gateway add-on, only when the
 * suite switches them on (option efb_e2e_payments_mock). E-mails are recorded instead of sent
 * while efb_e2e_capture_mail is set, so the scenario can see when a notification goes out.
 */
if ( efb_e2e_mu_run() && get_option( 'efb_e2e_payments_mock' ) ) {
	add_action(
		'plugins_loaded',
		static function () {
			$f = WP_PLUGIN_DIR . '/easy-form-builder/tests/payments-mock/mock-efb.php';
			if ( is_readable( $f ) ) {
				require_once $f;
			}
		},
		1
	);
}
add_filter(
	'pre_wp_mail',
	static function ( $pre, $atts ) {
		if ( ! efb_e2e_mu_run() || ! get_option( 'efb_e2e_capture_mail' ) ) {
			return $pre; // QA r21 T1: the owner's and the visitors' mail is sent, and none of it is kept here
		}
		$log   = get_option( 'efb_e2e_mails', array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			'to'      => $atts['to'],
			'subject' => (string) $atts['subject'],
			'time'    => time(),
		);
		update_option( 'efb_e2e_mails', $log, false );
		return true;
	},
	10,
	2
);
