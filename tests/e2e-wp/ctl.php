<?php
/**
 * Site control for the real-WordPress end-to-end suite (tests/e2e-wp/run.js).
 *
 * Runs inside WordPress through WP-CLI, so every read below is the real database (SQLite or
 * MySQL) through $wpdb, and every write goes through the WordPress API:
 *
 *   wp eval-file tests/e2e-wp/ctl.php <command> [args]
 *
 * Every command prints one JSON document on its last line.
 *
 *   wipe                      remove everything Easy Form Builder stored (tables incl. F03 emsfb_uniq_, options, caps,
 *                             transients) plus the pages and users this suite created. Run between
 *                             `wp plugin deactivate` and `wp plugin activate` = a fresh install.
 *   state                     plan option, package_type in the settings, onboarding flags, locale
 *   forms                     every form: id, name, type
 *   form <id>                 one form, form_structer decoded
 *   entries <form_id>         stored entries of a form, content decoded
 *   page <form_id> [block]    publish a page with [EMS_Form_Builder id=N] (or the block); prints the URL
 *   user <login> <role> [cap,cap]   create (or reset) a user, password = login + "-pass-123"
 *   locale <locale|''>        site language (WPLANG); '' = English (United States)
 *   restrict-plan <0|1>       with 1, the e2e mu-plugin filters efb_can_change_plan to false for
 *                             users without manage_options (what a site owner can do with the filter)
 *   plan <n>                  set emsfb_pro and settings package_type (for running one scenario alone)
 *   constants                 EMSFB_API_VERSION, EMSFB_PLUGIN_VERSION, database driver
 *   option <name>             raw option value
 *   setting <key>             one key of the plugin's decoded settings (F13 prv_*)
 *   sessions <form_id>        visit rows of a form (emsfb_stts_): ip, os, browser, status
 *   f13-seed <form_id> <days_ago> [reply_days_ago] [file 0|1] [email]
 *                             an entry dated <days_ago> (email + name + an uploaded file stored with
 *                             wp_upload_bits() in uploads/YYYY/MM like a real upload), optionally a
 *                             reply; prints msg_id, file path and URL
 *   replies <msg_id>          replies of an entry
 *   file-exists <path>        whether a file is on disk
 *   PAY00 (scenario 9):
 *   pay-mock <0|1>            load the test gateway efbmock (mu-plugin, option efb_e2e_payments_mock)
 *   pay-keys <test|live>      store the test gateway's keys (test placeholders) and the mode
 *   pay-form <kind> [name]    a payment form (kind: fixed | donation | computed | date | file) saved through the
 *                             builder's sanitizer; prints form id and field ids
 *   payments [form_id]        payment rows (newest first)
 *   pay-events <payment_id>   the event log of a payment
 *   pay-provider <ref> <status> [amount]   the fake provider's state of a payment
 *   pay-webhook-secret        the test webhook secret (to sign a webhook like the provider)
 *   mails [clear]             e-mails recorded by the mu-plugin (efb_e2e_capture_mail)
 *   nq-park / nq-unpark       QA r13 N5: set aside / put back the other entries' notification retries (emsfb_notify_q)
 *                             while a test records e-mails (tests/e2e-wp/nq-park.php). QA r17 T1: the park records the
 *                             calling test's process; any later call puts the jobs back once that run is gone
 *   site-snap [opt,opt…]      QA r14 T3: the site owner's settings as stored (the newest emsfb_setting row, emsfb_settings,
 *                             emsfb_pro, emsfb_pro_activeCode, the mail recorder's options and the named ones), raw
 *   site-restore <file>       put back a site-snap (its JSON in <file>) byte for byte; prints {"same":true} when it holds
 *   site-keep <pid> [opt,…]   QA r15 T3: a site-snap kept on the site for process <pid> (an option ending in % is a
 *                             pattern); first puts back the snapshots of runs that were stopped (tests/e2e-wp/site-keep.php).
 *                             QA r17 T4: "!only" in the list keeps only the named items (not the settings row or plan)
 *   site-release <pid>        put back what <pid> kept, and forget it
 *   nq-jobs <track>           QA r13 N1: the notification jobs of an entry (no message bodies)
 *   nq-run <seconds>          QA r13 N1: one run of the notification queue, its clock that many seconds ahead
 *   spam-hold <msg_id>        QA r13 N3: an entry held as spam for being sent too fast (what "Not spam" releases)
 *   r13n-mu [off]             QA r13 N1: copy (or remove) tests/e2e-wp/mu-plugins/efb-e2e-r13n.php (a mail server and
 *                             a webhook the test controls; inert without the option efb_r13n)
 *   reconcile                 run the reconcile job now
 *   addon-flag <key> <0|1>    switch an add-on in the settings (its files must be in vendor/)
 *   F07 (test-upload-multi-submit-http.php, scenarios f07*): f07-mu (copy the mu-plugin), f07-reset (its options,
 *                             the probe result, the upload quota counters), f07-file <url> (a stored upload: path,
 *                             size, ledger row, Media Library attachment, EXIF GPS, image size)
 *   F02 (scenarios f02*): f02-mu (copy the mu-plugin), f02-wpsms <0|1> [ok|error|false] (the WP SMS
 *                             stand-in), f02-sms [clear] (messages it got), f02-settings [json] (verification
 *                             settings), f02-rows <form_id> [reset] (challenges; reset clears the F02 counters and every
 *                             challenge of earlier scenarios, i.e. the resend waits)
 *
 *   F12 (scenarios f12*, tests/test-spam-*.php, tests/test-captcha-*.php): f12-mu (copy the mu-plugin), f12-setting <k=v&…>
 *                             (site settings of F12; v "del" removes a key), f12-calls [clear] (the mocked CAPTCHA / Akismet
 *                             requests), f12-purge (the daily spam purge), f12-date <msg_id> <days_ago>
 *
 *   F14 (scenarios f14*): f14-schema (columns, keys, tables, DB version), f14-seed-bulk <form_id> <n> (many entries),
 *                             f14-entries <form_id> (with entry_status, starred, trashed_at, edited_at), f14-set <msg_id>
 *                             <k=v&k=v>, f14-notes / f14-log <msg_id>, f14-stats <form_id>, f14-run <trash|backfill>
 *
 * Local test site only. Nothing here is meant for a production site.
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run through WP-CLI: wp eval-file tests/e2e-wp/ctl.php <command>\n" );
	exit( 1 );
}

$efb_e2e_args = isset( $args ) && is_array( $args ) ? array_values( $args ) : array();
$efb_e2e_cmd  = isset( $efb_e2e_args[0] ) ? $efb_e2e_args[0] : 'state';
$efb_e2e_rest = array_slice( $efb_e2e_args, 1 );

// QA r16 T4: a run that keeps the site (EFB_E2E_KEEP_PID, set by keep_site() / W.keepSite()) records how it left the
// site after each command, so a later start puts its snapshot back only where nobody changed the site since.
if ( getenv( 'EFB_E2E_KEEP_PID' ) ) {
	require_once dirname( __FILE__ ) . '/site-keep.php';
	efb_e2e_site_touch_at_end();
}
// QA r18 T1: a helper call of a run that has stopped and whose snapshot was already put back (its shell went on after
// a kill) changes nothing: nobody waits for it, and what it wrote would stay as if the owner had done it.
if ( getenv( 'EFB_E2E_KEEP_PID' ) && efb_e2e_site_run_done( (int) getenv( 'EFB_E2E_KEEP_PID' ) ) ) {
	if ( defined( 'STDERR' ) ) fwrite( STDERR, 'site-keep: the test run ' . (int) getenv( 'EFB_E2E_KEEP_PID' ) . " that started this helper call has stopped and the site was put back; nothing is done.\n" );
	echo "\n" . wp_json_encode( array( 'error' => 'the test run that started this call has stopped' ) ) . "\n";
	exit( 1 );
}

function efb_e2e_out( $data, $code = 0 ) {
	echo "\n" . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR ) . "\n";
	exit( $code );
}

function efb_e2e_decode_json( $s ) {
	if ( ! is_string( $s ) ) {
		return $s;
	}
	$d = json_decode( $s, true );
	if ( null === $d ) {
		// The plugin stores some JSON with escaped quotes; try the unescaped form as the plugin reads it.
		$d = json_decode( str_replace( '\\"', '"', $s ), true );
	}
	return null === $d ? $s : $d;
}

global $wpdb;

// QA r17 T1 (decision 23: never lose a notification): the queued notifications a killed run had parked (nq-park) are
// queued again at the next helper call once that run is gone (tests/e2e-wp/nq-park.php efb_e2e_nq_sweep()).
if ( ! in_array( $efb_e2e_cmd, array( 'nq-park', 'nq-unpark', 'site-keep' ), true ) && false !== get_option( 'efb_e2e_nq_parked', false ) ) { // site-keep sweeps and reports it itself
	require_once dirname( __FILE__ ) . '/nq-park.php';
	$efb_e2e_nq_line = efb_e2e_nq_sweep();
	if ( '' !== $efb_e2e_nq_line && defined( 'STDERR' ) ) fwrite( STDERR, $efb_e2e_nq_line . "\n" );
}
// QA r17 T4: the same for the recorded mu-plugins of a killed run (a mail capture, a keep watcher, a temporary
// mu-plugin): removed while still exactly what the helper wrote (tests/e2e-wp/site-keep.php efb_e2e_site_mu_sweep()).
if ( 'site-keep' !== $efb_e2e_cmd && is_dir( WP_CONTENT_DIR . '/efb-e2e-made' ) ) {
	require_once dirname( __FILE__ ) . '/site-keep.php';
	foreach ( efb_e2e_site_mu_sweep() as $efb_e2e_mu_line ) {
		if ( 0 === strpos( $efb_e2e_mu_line, 'site-keep: removed' ) && defined( 'STDERR' ) ) fwrite( STDERR, $efb_e2e_mu_line . "\n" );
	}
}
// QA r18 T1: every account this call makes is recorded for the calling test run, and the accounts of runs that are
// gone are removed first (tests/e2e-wp/made-users.php); a keep start removes them itself, after the stopped runs' work.
require_once dirname( __FILE__ ) . '/made-users.php';
efb_e2e_guest_install(); // QA r21 T1: the helpers' switches are there for the runs' own processes only (efb-e2e-0guard.php)
efb_e2e_guest_need_run();
foreach ( efb_e2e_users_track( 0, 'site-keep' !== $efb_e2e_cmd ) as $efb_e2e_user_line ) {
	if ( defined( 'STDERR' ) ) fwrite( STDERR, $efb_e2e_user_line . "\n" );
}
// QA r19 T3: the plan-gate switches, gate mu-plugins and test forms this call sets up are recorded for the calling test
// run, and what runs that are gone set up is taken away first (tests/e2e-wp/made-scaffold.php).
require_once dirname( __FILE__ ) . '/made-scaffold.php';
efb_e2e_site_row_hold(); // QA r20 T4: a helper's settings write (plan, ...) leaves the row's e-mail, edit_by and date as they are
foreach ( efb_e2e_scaffold_track( 0, 'site-keep' !== $efb_e2e_cmd ) as $efb_e2e_scaffold_line ) {
	if ( defined( 'STDERR' ) ) fwrite( STDERR, $efb_e2e_scaffold_line . "\n" );
}

/**
 * Copies tests/e2e-wp/mu-plugins/<name> into the site's mu-plugins. QA r19 T3: one copied where there was none is
 * recorded for the calling test run (removed again when the run is gone); a changed file gives the server's opcache
 * (revalidate_freq) time to see it.
 */
if ( ! function_exists( 'efb_e2e_mu_copy' ) ) { function efb_e2e_mu_copy( $name ) {
	$dst = WPMU_PLUGIN_DIR . '/' . $name;
	if ( ! is_dir( WPMU_PLUGIN_DIR ) ) wp_mkdir_p( WPMU_PLUGIN_DIR );
	$src     = dirname( __FILE__ ) . '/mu-plugins/' . $name;
	$existed = is_file( $dst );
	$same    = is_readable( $dst ) && md5_file( $dst ) === md5_file( $src );
	if ( ! $existed ) efb_e2e_scaffold_mu_made( $name, sha1_file( $src ) ); // recorded before it is written
	$ok = $same || efb_e2e_site_copy( $src, $dst );
	if ( ! $same && $existed ) sleep( 3 );
	return array( 'copied' => $ok, 'changed' => ! $same, 'path' => $dst );
} }

switch ( $efb_e2e_cmd ) {
	case 'throwaway':
	case 'run-open':
	case 'run-close':
		// QA r21 T4: run.js, before it runs the fresh-install scenario: may this site be wiped (throwaway.php)? Then the run's
		// record (run-open <pid>, run-close <pid>): there is no snapshot to keep, but its requests must be known as its own.
		require_once dirname( __FILE__ ) . '/throwaway.php';
		$why = efb_e2e_throwaway_refusal( 'The whole e2e run (tests/e2e-wp/run.js without scenario names, or with scenario 1)' );
		if ( '' === $why && 'run-open' === $efb_e2e_cmd ) { efb_e2e_guest_sweep(); efb_e2e_guest_open( (int) ( $efb_e2e_rest[0] ?? 0 ) ); }
		if ( 'run-close' === $efb_e2e_cmd ) efb_e2e_guest_close( (int) ( $efb_e2e_rest[0] ?? 0 ) );
		efb_e2e_out( array( 'refused' => $why ) );
		break;

	case 'wipe':
		require_once dirname( __FILE__ ) . '/throwaway.php';
		$why = efb_e2e_throwaway_refusal( 'ctl.php wipe' ); // QA r21 T4: never an owner's site
		if ( '' !== $why ) efb_e2e_out( array( 'ok' => false, 'refused' => $why ), 1 );
		$dropped = array();
		foreach ( array( 'emsfb_form', 'emsfb_msg_', 'emsfb_rsp_', 'emsfb_setting', 'emsfb_stts_', 'emsfb_pmt_', 'emsfb_pmt_evt_', 'emsfb_pmt_rfd_', 'emsfb_coupon_', 'emsfb_vrfy_rl_', 'emsfb_draft_', 'emsfb_uniq_', 'emsfb_msg_notes_', 'emsfb_msg_log_', 'emsfb_stats_', 'emsfb_form_rev_' ) as $t ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$t}" ); // phpcs:ignore
			$dropped[] = $wpdb->prefix . $t;
		}
		$opts = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE LOWER(option_name) LIKE '%emsfb%' OR option_name LIKE 'efb\\_%' OR option_name LIKE '\\_transient%efb%' OR option_name LIKE '\\_site\\_transient%efb%'" );
		foreach ( $opts as $o ) {
			delete_option( $o );
		}
		$role = get_role( 'administrator' );
		if ( $role ) {
			foreach ( array_keys( $role->capabilities ) as $cap ) {
				if ( 0 === strpos( $cap, 'Emsfb' ) ) {
					$role->remove_cap( $cap );
				}
			}
		}
		$pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_efb_e2e', 'fields' => 'ids' ) );
		foreach ( $pages as $p ) {
			wp_delete_post( $p, true );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$users = get_users( array( 'search' => 'efb_e2e_*', 'search_columns' => array( 'user_login' ) ) );
		foreach ( $users as $u ) {
			wp_delete_user( $u->ID );
		}
		delete_user_meta( 1, 'locale' );
		update_option( 'WPLANG', '' );
		if ( efb_e2e_guest_run() ) efb_e2e_guest_open( efb_e2e_guest_run() ); // the run's own record went with the options
		efb_e2e_out( array( 'ok' => true, 'tables' => $dropped, 'options' => count( $opts ), 'pages' => count( $pages ), 'users' => count( $users ) ) );
		break;

	case 'state':
		$settings = efb_e2e_decode_json( get_option( 'emsfb_settings' ) );
		efb_e2e_out( array(
			'emsfb_pro'          => get_option( 'emsfb_pro', null ),
			'package_type'       => is_array( $settings ) && isset( $settings['package_type'] ) ? $settings['package_type'] : null,
			'onboarding_pending' => get_option( 'emsfb_onboarding_pending', null ),
			'locale'             => get_locale(),
			'is_rtl'             => is_rtl(),
		) );
		break;

	case 'forms':
		$rows = $wpdb->get_results( "SELECT form_id, form_name, form_type FROM {$wpdb->prefix}emsfb_form ORDER BY form_id", ARRAY_A ); // phpcs:ignore
		efb_e2e_out( $rows ? $rows : array() );
		break;

	case 'form':
		$id  = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", $id ), ARRAY_A ); // phpcs:ignore
		if ( ! $row ) {
			efb_e2e_out( null );
		}
		$row['raw']           = $row['form_structer'];
		$row['form_structer'] = efb_e2e_decode_json( $row['form_structer'] );
		efb_e2e_out( $row );
		break;

	case 'entries':
		$id   = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$cols = 'msg_id, form_id, track, content, read_, ip, date';
		foreach ( array( 'uid', 'prv_state' ) as $c ) { // F13 columns (DB 1.4)
			if ( $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM {$wpdb->prefix}emsfb_msg_ LIKE %s", $c ) ) ) { // phpcs:ignore
				$cols .= ', ' . $c;
			}
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM {$wpdb->prefix}emsfb_msg_ WHERE form_id = %d ORDER BY msg_id", $id ), ARRAY_A ); // phpcs:ignore
		foreach ( (array) $rows as $i => $r ) {
			$rows[ $i ]['raw']     = $r['content'];
			$rows[ $i ]['content'] = efb_e2e_decode_json( $r['content'] );
		}
		efb_e2e_out( $rows ? $rows : array() );
		break;

	case 'page':
		$id    = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$block = isset( $efb_e2e_rest[1] ) && 'block' === $efb_e2e_rest[1];
		$content = $block
			? '<!-- wp:easy-form-builder/form {"formId":"' . $id . '"} /-->'
			: '<!-- wp:shortcode -->[EMS_Form_Builder id=' . $id . ']<!-- /wp:shortcode -->';
		$post_id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'EFB e2e ' . ( $block ? 'block' : 'shortcode' ) . ' ' . $id,
			'post_content' => $content,
			'meta_input'   => array( '_efb_e2e' => 1 ),
		) );
		efb_e2e_out( array( 'id' => $post_id, 'url' => get_permalink( $post_id ) ) );
		break;

	case 'user':
		$asked = isset( $efb_e2e_rest[0] ) ? sanitize_user( $efb_e2e_rest[0] ) : 'efb_e2e_editor';
		// QA r19 T3: an account of that name that no test helper made (the owner's) is never changed: a new one is used.
		$login = efb_e2e_users_login( $asked );
		if ( '' === $login ) efb_e2e_out( array( 'error' => 'no free name for a test account like ' . $asked ) );
		$role  = isset( $efb_e2e_rest[1] ) ? $efb_e2e_rest[1] : 'editor';
		$caps  = isset( $efb_e2e_rest[2] ) && '' !== $efb_e2e_rest[2] ? explode( ',', $efb_e2e_rest[2] ) : array();
		$uid   = username_exists( $login );
		if ( ! $uid ) {
			$uid = wp_insert_user( array( 'user_login' => $login, 'user_pass' => $login . '-pass-123', 'user_email' => $login . '@example.test', 'role' => $role ) );
		} else {
			wp_set_password( $login . '-pass-123', $uid );
		}
		$u = new WP_User( $uid );
		$u->set_role( $role );
		foreach ( $caps as $c ) {
			$u->add_cap( trim( $c ) );
		}
		efb_e2e_out( array( 'id' => $uid, 'login' => $login, 'password' => $login . '-pass-123', 'caps' => array_keys( array_filter( $u->allcaps ) ), 'asked' => $asked ) );
		break;

	case 'locale':
		$loc = isset( $efb_e2e_rest[0] ) ? $efb_e2e_rest[0] : '';
		update_option( 'WPLANG', 'en_US' === $loc ? '' : $loc );
		efb_e2e_out( array( 'WPLANG' => get_option( 'WPLANG' ) ) );
		break;

	case 'restrict-plan':
		efb_e2e_scaffold_switch_before( 'efb_e2e_restrict_plan' ); // QA r19 T3
		update_option( 'efb_e2e_restrict_plan', isset( $efb_e2e_rest[0] ) && '1' === $efb_e2e_rest[0] ? 1 : 0 );
		efb_e2e_scaffold_switch_after( 'efb_e2e_restrict_plan' );
		efb_e2e_out( array( 'restrict' => (int) get_option( 'efb_e2e_restrict_plan' ), 'mu_plugin' => function_exists( 'efb_e2e_mu_loaded' ) ) );
		break;

	case 'plan':
		// Only so a scenario can run on its own; the suite itself changes plans through the UI.
		// TEST SET-UP ONLY: `plan 1` writes Pro (emsfb_pro = 1, package_type 1) WITHOUT an activation code, so a
		// scenario can show a Pro screen without the licence server. The plugin itself only sets 1 after a code
		// passes (settings save, licence check, restore). A site left on `plan 1` therefore says "Pro" with no
		// emsfb_pro_activeCode: that is this helper, not a product bug. Scenarios put the plan back (usually 3).
		$pkg = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 2;
		// Since Q58 (P2 close-ux) package_type 1 becomes Pro only when an activation code exists (else Free Plus), so
		// `plan 1` stores a stand-in code for this host when the site has none, and any other plan removes that
		// stand-in again (a later Settings save would send it to the licence server). A real code is never touched.
		$efb_e2e_code = (string) get_option( 'emsfb_pro_activeCode', '' );
		if ( 1 === $pkg && '' === trim( $efb_e2e_code ) ) {
			update_option( 'emsfb_pro_activeCode', md5( (string) wp_parse_url( get_option( 'siteurl' ), PHP_URL_HOST ) ) . '@E2EPLANPLACEHOLDER' );
		} elseif ( 1 !== $pkg && '@E2EPLANPLACEHOLDER' === substr( $efb_e2e_code, -19 ) ) {
			delete_option( 'emsfb_pro_activeCode' );
		}
		update_option( 'emsfb_pro', $pkg );
		// Through set_setting_Emsfb(), so the settings table row says the same: a later settings write syncs emsfb_pro
		// from that row's package_type, and a plan written only to the option came back on the next write.
		// QA r16 T5: package_type is written as a string ("3"), as the plugin's own settings save does.
		if ( class_exists( 'efbFunction' ) && method_exists( 'efbFunction', 'set_setting_Emsfb' ) && false !== \efbFunction::set_setting_Emsfb( (object) array( 'package_type' => (string) $pkg ) ) ) {
			update_option( 'emsfb_pro', $pkg );
		} else {
			$settings = efb_e2e_decode_json( get_option( 'emsfb_settings' ) );
			if ( is_array( $settings ) ) {
				$settings['package_type'] = (string) $pkg;
				update_option( 'emsfb_settings', wp_json_encode( $settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
			}
		}
		efb_e2e_out( array( 'emsfb_pro' => get_option( 'emsfb_pro' ) ) );
		break;

	case 'constants':
		efb_e2e_out( array(
			'EMSFB_API_VERSION'    => defined( 'EMSFB_API_VERSION' ) ? EMSFB_API_VERSION : null,
			'EMSFB_PLUGIN_VERSION' => defined( 'EMSFB_PLUGIN_VERSION' ) ? EMSFB_PLUGIN_VERSION : null,
			'db'                   => defined( 'DB_ENGINE' ) ? DB_ENGINE : ( defined( 'SQLITE_DB_DROPIN_VERSION' ) ? 'sqlite' : 'mysql' ),
		) );
		break;

	case 'option':
		efb_e2e_out( get_option( isset( $efb_e2e_rest[0] ) ? $efb_e2e_rest[0] : '', null ) );
		break;

	case 'set-option':
		// set-option <name> <value> | set-option <name> del
		$n = isset( $efb_e2e_rest[0] ) ? $efb_e2e_rest[0] : '';
		efb_e2e_scaffold_switch_before( $n ); // QA r19 T3: a plan-gate switch is put back when the run is gone
		if ( isset( $efb_e2e_rest[1] ) && 'del' === $efb_e2e_rest[1] ) delete_option( $n ); else update_option( $n, isset( $efb_e2e_rest[1] ) ? $efb_e2e_rest[1] : '1', false );
		efb_e2e_scaffold_switch_after( $n );
		efb_e2e_out( array( $n => get_option( $n, null ) ) );
		break;

	case 'f11-mu':
		// Copy tests/e2e-wp/mu-plugins/efb-e2e-f11.php into the site's mu-plugins (F11 tests).
		$dst = WPMU_PLUGIN_DIR . '/efb-e2e-f11.php';
		if ( ! is_dir( WPMU_PLUGIN_DIR ) ) wp_mkdir_p( WPMU_PLUGIN_DIR );
		$src = dirname( __FILE__ ) . '/mu-plugins/efb-e2e-f11.php';
		$same = is_readable( $dst ) && md5_file( $dst ) === md5_file( $src );
		$ok = $same || efb_e2e_site_copy( $src, $dst );
		// A changed file: give the server's opcache (revalidate_freq) time to see it.
		if ( ! $same ) sleep( 3 );
		efb_e2e_out( array( 'copied' => $ok, 'changed' => ! $same, 'path' => $dst ) );
		break;

	case 'f06-mu':
		// Copy tests/e2e-wp/mu-plugins/efb-e2e-f06.php into the site's mu-plugins (F06 tests).
		efb_e2e_out( efb_e2e_mu_copy( 'efb-e2e-f06.php' ) );
		break;

	case 'f04-mu':
		// Copy tests/e2e-wp/mu-plugins/efb-e2e-f04.php into the site's mu-plugins (F04 tests).
		efb_e2e_out( efb_e2e_mu_copy( 'efb-e2e-f04.php' ) );
		break;

	case 'f09-mu':
		// Copy tests/e2e-wp/mu-plugins/efb-e2e-f09.php into the site's mu-plugins (F09 tests).
		efb_e2e_out( efb_e2e_mu_copy( 'efb-e2e-f09.php' ) );
		break;

	case 'f10-mu':
		// Copy tests/e2e-wp/mu-plugins/efb-e2e-f10.php into the site's mu-plugins (F10 tests).
		efb_e2e_out( efb_e2e_mu_copy( 'efb-e2e-f10.php' ) );
		break;

	case 'f05-mu':
		// Copy tests/e2e-wp/mu-plugins/efb-e2e-f05.php into the site's mu-plugins (F05 tests).
		efb_e2e_out( efb_e2e_mu_copy( 'efb-e2e-f05.php' ) );
		break;

	case 'f05-stock':
		// F05: the capacity counts of a form (emsfb_stock_ rows); "reset" removes them first. Args: <form_id> [reset]
		$fid = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		if ( isset( $efb_e2e_rest[1] ) && 'reset' === $efb_e2e_rest[1] ) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}emsfb_stock_ WHERE form_id = %d", $fid ) ); // phpcs:ignore
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT field_id, option_id, used FROM {$wpdb->prefix}emsfb_stock_ WHERE form_id = %d ORDER BY option_id", $fid ), ARRAY_A ); // phpcs:ignore
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", $fid ) ); // phpcs:ignore
		efb_e2e_out( array( 'rows' => $rows ? $rows : array(), 'form_md5' => md5( (string) $raw ), 'left' => class_exists( '\Emsfb\Stock' ) ? \Emsfb\Stock::left( $fid, efb_e2e_decode_json( $raw ) ) : null ) );
		break;

	case 'f05-raw-form':
		// F05: replace a form's stored JSON as an older version stored it (no sanitizer). Args: <form_id> <json>
		$fid = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$json = isset( $efb_e2e_rest[1] ) ? (string) $efb_e2e_rest[1] : '';
		$wpdb->update( $wpdb->prefix . 'emsfb_form', array( 'form_structer' => str_replace( '"', '\\"', $json ) ), array( 'form_id' => $fid ) );
		wp_cache_flush();
		efb_e2e_out( array( 'form_id' => $fid ) );
		break;

	case 'f07-mu':
		// Copy tests/e2e-wp/mu-plugins/efb-e2e-f07.php into the site's mu-plugins (F07 tests).
		efb_e2e_out( efb_e2e_mu_copy( 'efb-e2e-f07.php' ) );
		break;

	case 'f07-reset':
		// F07: the helpers' options off, the probe result and the quota counters of earlier runs gone.
		foreach ( array( 'efb_e2e_f07_plan', 'efb_e2e_f07_quota', 'efb_e2e_f07_ip_quota', 'efb_e2e_f07_require', 'efb_e2e_f07_mail', 'efb_e2e_f07_mails', 'emsfb_private_dir_probe' ) as $o ) delete_option( $o );
		if ( class_exists( '\Emsfb\Rate_Limit' ) ) \Emsfb\Rate_Limit::reset_scopes( array( 'upq', 'upip', 'fdl' ) );
		efb_e2e_out( array( 'reset' => true ) );
		break;

	case 'f07-file':
		// F07: one stored upload by its address: path, size, the pending-ledger row, the Media Library
		// attachment (id, status, author, F07 metas), EXIF GPS (exif_read_data when available).
		$url = isset( $efb_e2e_rest[0] ) ? (string) $efb_e2e_rest[0] : '';
		$path = class_exists( '\Emsfb\Upload_Guard' ) ? \Emsfb\Upload_Guard::path_from_url( $url ) : '';
		$att = $path !== '' && class_exists( '\Emsfb\Uploads' ) ? \Emsfb\Uploads::attachment_for_path( $path ) : 0;
		$post = $att ? get_post( $att ) : null;
		$exif = null;
		if ( $path !== '' && function_exists( 'exif_read_data' ) && preg_match( '/\.jpe?g$/i', $path ) ) {
			$e = @exif_read_data( $path, 'ANY_TAG', true );
			$exif = array( 'gps' => is_array( $e ) && isset( $e['GPS'] ), 'any' => is_array( $e ) && ( isset( $e['IFD0'] ) || isset( $e['EXIF'] ) ) );
		}
		$dims = $path !== '' && function_exists( 'getimagesize' ) ? @getimagesize( $path ) : false;
		efb_e2e_out( array(
			'path' => $path, 'exists' => $path !== '' && is_file( $path ), 'size' => $path !== '' && is_file( $path ) ? filesize( $path ) : 0,
			'private' => strpos( $url, '/efb-private/' ) !== false, 'pending' => class_exists( '\Emsfb\Upload_Guard' ) ? \Emsfb\Upload_Guard::pending_entry( basename( $url ) ) : null,
			'attachment' => $att, 'att_status' => $post ? $post->post_status : '', 'att_author' => $post ? (int) $post->post_author : -1,
			'att_form' => $att ? get_post_meta( $att, '_efb_form_id', true ) : '', 'att_track' => $att ? get_post_meta( $att, '_efb_track', true ) : '',
			'exif' => $exif, 'dims' => is_array( $dims ) ? array( $dims[0], $dims[1] ) : null,
		) );
		break;

	case 'f06-reset':
		// F06: plan back to the site's own, no full dates, no bookings, an empty hook log.
		foreach ( array( 'efb_e2e_f06_plan', 'efb_e2e_f06_full', 'efb_e2e_f06_booking', 'efb_e2e_f06_taken', 'efb_e2e_f06_log' ) as $o ) delete_option( $o );
		efb_e2e_out( array( 'reset' => true ) );
		break;

	case 'f06-today':
		efb_e2e_out( array( 'today' => function_exists( 'efb_calendar_today' ) ? efb_calendar_today() : '', 'tz' => class_exists( '\Emsfb\Calendar' ) ? \Emsfb\Calendar::site_tz() : '' ) );
		break;

	case 'f06-schema':
		// F06: the contract's PHP functions efb_form_schema() / efb_date_field_schema() for a form (and field id).
		$fid = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$s   = function_exists( 'efb_form_schema' ) ? efb_form_schema( $fid ) : null;
		$one = null;
		if ( isset( $efb_e2e_rest[1] ) && function_exists( 'efb_date_field_schema' ) ) {
			$rows = \Emsfb\Calendar_Rest::form_rows( $fid );
			foreach ( is_array( $rows ) ? $rows : array() as $r ) {
				if ( is_array( $r ) && isset( $r['id_'] ) && $r['id_'] === $efb_e2e_rest[1] ) $one = efb_date_field_schema( $r, array( 'form_id' => $fid ) );
			}
		}
		efb_e2e_out( array( 'schema' => is_wp_error( $s ) ? array( 'error' => $s->get_error_code() ) : $s, 'field' => $one ) );
		break;

	case 'f06-set':
		// F06: f06-set <plan|full|booking|taken> <value>; full / taken take a comma list of ISO dates.
		$k = isset( $efb_e2e_rest[0] ) ? $efb_e2e_rest[0] : '';
		$v = isset( $efb_e2e_rest[1] ) ? $efb_e2e_rest[1] : '';
		if ( in_array( $k, array( 'full', 'taken' ), true ) ) update_option( 'efb_e2e_f06_' . $k, array_values( array_filter( explode( ',', $v ) ) ), false );
		elseif ( in_array( $k, array( 'plan', 'booking' ), true ) ) update_option( 'efb_e2e_f06_' . $k, $v, false );
		efb_e2e_out( array( $k => get_option( 'efb_e2e_f06_' . $k ), 'taken' => get_option( 'efb_e2e_f06_taken', array() ), 'log' => get_option( 'efb_e2e_f06_log', array() ) ) );
		break;

	case 'setting':
		$s = get_setting_Emsfb( 'decoded' );
		$k = isset( $efb_e2e_rest[0] ) ? $efb_e2e_rest[0] : '';
		efb_e2e_out( is_object( $s ) && isset( $s->$k ) ? $s->$k : null );
		break;

	case 'f13-seed':
		$fid   = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$ago   = isset( $efb_e2e_rest[1] ) ? (int) $efb_e2e_rest[1] : 100;
		$rago  = isset( $efb_e2e_rest[2] ) && '' !== $efb_e2e_rest[2] ? (int) $efb_e2e_rest[2] : null;
		$file  = isset( $efb_e2e_rest[3] ) && '1' === $efb_e2e_rest[3];
		$email = isset( $efb_e2e_rest[4] ) ? $efb_e2e_rest[4] : 'old-guest@example.test';
		$form  = efb_e2e_decode_json( $wpdb->get_var( $wpdb->prepare( "SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", $fid ) ) ); // phpcs:ignore
		$id_of = function ( $t ) use ( $form ) { foreach ( (array) $form as $r ) { if ( is_array( $r ) && isset( $r['type'] ) && $r['type'] === $t ) { return $r['id_']; } } return $t; };
		$rows  = array(
			array( 'id_' => $id_of( 'email' ), 'name' => 'Email', 'type' => 'email', 'value' => $email, 'amount' => 2 ),
			array( 'id_' => $id_of( 'text' ), 'name' => 'Name', 'type' => 'text', 'value' => 'Old Guest', 'amount' => 3 ),
		);
		$up = null;
		if ( $file ) {
			$name = 'efb-PLG-' . gmdate( 'ymd' ) . '-' . strtoupper( wp_generate_password( 8, false, false ) ) . '.pdf';
			$up   = wp_upload_bits( $name, null, '%PDF-1.4 e2e' );
			$rows[] = array( 'id_' => 'f13file', 'name' => 'CV', 'type' => 'file', 'value' => '@file@', 'url' => $up['url'], 'amount' => 4 );
		}
		$rows[] = array( 'type' => 'w_link', 'id_' => 'w_link', 'value' => home_url( '/?utm_source=e2e&email=' . rawurlencode( $email ) ), 'amount' => -1 );
		$date = wp_date( 'Y-m-d H:i:s', time() - $ago * DAY_IN_SECONDS );
		$wpdb->insert( $wpdb->prefix . 'emsfb_msg_', array( 'form_title_x' => 'E2E F13 privacy', 'content' => str_replace( '"', '\\"', wp_json_encode( $rows, JSON_UNESCAPED_UNICODE ) ), 'form_id' => $fid, 'track' => 'E2E' . wp_rand( 10000, 99999 ), 'ip' => '203.0.113.9', 'read_' => 0, 'read_by' => '', 'date' => $date ) );
		$msg_id = (int) $wpdb->insert_id;
		if ( null !== $rago ) {
			$wpdb->insert( $wpdb->prefix . 'emsfb_rsp_', array( 'msg_id' => $msg_id, 'ip' => '203.0.113.9', 'content' => str_replace( '"', '\\"', wp_json_encode( array( array( 'id_' => 'message', 'type' => 'text', 'value' => 'a reply with personal details' ) ) ) ), 'date' => wp_date( 'Y-m-d H:i:s', time() - $rago * DAY_IN_SECONDS ), 'read_by' => '', 'read_' => 0, 'reader_ip' => '', 'rsp_by' => 0 ) );
		}
		efb_e2e_out( array( 'msg_id' => $msg_id, 'file' => $up ? $up['file'] : null, 'url' => $up ? $up['url'] : null, 'date' => $date ) );
		break;

	case 'replies':
		$id = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		efb_e2e_out( $wpdb->get_results( $wpdb->prepare( "SELECT rsp_id, msg_id, ip, reader_ip, content, read_ FROM {$wpdb->prefix}emsfb_rsp_ WHERE msg_id = %d", $id ), ARRAY_A ) ); // phpcs:ignore
		break;

	case 'file-exists':
		efb_e2e_out( isset( $efb_e2e_rest[0] ) && file_exists( $efb_e2e_rest[0] ) );
		break;

	case 'sessions':
		$id = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		efb_e2e_out( $wpdb->get_results( $wpdb->prepare( "SELECT id, sid, fid, status, ip, os, browser, tc FROM {$wpdb->prefix}emsfb_stts_ WHERE fid = %d ORDER BY id", $id ), ARRAY_A ) ); // phpcs:ignore
		break;

	case 'pay-mock':
		update_option( 'efb_e2e_payments_mock', ( isset( $efb_e2e_rest[0] ) && '1' === $efb_e2e_rest[0] ) ? 1 : 0 );
		// The site's copy of the suite's mu-plugin registers the test gateway (tests/payments-mock): keep it current.
		if ( defined( 'WPMU_PLUGIN_DIR' ) && is_dir( WPMU_PLUGIN_DIR ) ) {
			efb_e2e_site_copy( __DIR__ . '/mu-plugins/efb-e2e.php', WPMU_PLUGIN_DIR . '/efb-e2e.php' );
		}
		efb_e2e_out( array( 'ok' => true ) );
		break;

	case 'pay-keys':
		if ( ! class_exists( '\Emsfb\Payments\Mock_Gateway' ) ) efb_e2e_out( array( 'error' => 'mock gateway not loaded (pay-mock 1 first)' ) );
		$gw = new \Emsfb\Payments\Mock_Gateway();
		$st = \Emsfb\Payments\Settings::load( 'efbmock' );
		// Local test placeholders of the fake provider, not real keys.
		$st->apply( $gw->settings_schema(), array( 'api_key__test' => 'mock_test_E2Ekey000', 'webhook_secret__test' => 'e2e-mock-webhook-secret', 'api_key__live' => 'mock_live_E2Ekey000', 'webhook_secret__live' => 'e2e-mock-webhook-secret-live' ), isset( $efb_e2e_rest[0] ) && 'live' === $efb_e2e_rest[0] ? 'live' : 'test' );
		efb_e2e_out( array( 'ok' => true, 'mode' => \Emsfb\Payments\Settings::load( 'efbmock' )->mode() ) );
		break;

	case 'pay-form':
		$kind = isset( $efb_e2e_rest[0] ) ? $efb_e2e_rest[0] : 'fixed';
		$name = isset( $efb_e2e_rest[1] ) ? $efb_e2e_rest[1] : 'Payment ' . $kind;
		$rid  = function () { return substr( str_shuffle( 'abcdefghijklmnopqrstuvwxyz0123456789' ), 0, 9 ); };
		$em = $rid(); $pf = $rid(); $rad = $rid(); $o1 = $rid(); $o2 = $rid(); $num = $rid(); $tot = $rid(); $fl = $rid();
		$base = array( 'step' => 1, 'amount' => 0, 'size' => 100, 'required' => 0, 'label_text_size' => 'fs-6', 'label_position' => 'up', 'el_text_size' => 'fs-6', 'label_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'el_height' => 'h-d-efb', 'label_align' => 'txt-left', 'message_align' => 'justify-content-start', 'el_align' => 'justify-content-start', 'classes' => '', 'message' => '', 'placeholder' => '', 'value' => '', 'icon_input' => '' );
		$row0 = array( 'type' => 'payment', 'steps' => 1, 'formName' => $name, 'email' => 'owner@example.test', 'trackingCode' => '1', 'EfbVersion' => 2, 'button_single_text' => 'Send', 'button_color' => 'btn-darkb', 'icon' => 'bi-ui-checks-grid', 'button_state' => 'single', 'email_to' => $em, 'show_icon' => '1', 'captcha' => '', 'sendEmail' => '1', 'stateForm' => 0, 'thank_you' => 'msg', 'thank_you_message' => array( 'icon' => 'bi-hand-thumbs-up', 'thankYou' => 'Thank you', 'done' => 'Done', 'trackingCode' => 'Confirmation Code', 'pleaseFillInRequiredFields' => 'Please fill in all required fields.' ), 'getway' => 'efbmock', 'currency' => 'EUR', 'paymentmethod' => 'charge', 'dShowBg' => '1', 'btns_align' => 'justify-content-center', 'label_text_color' => 'text-labelEfb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-white', 'el_height' => 'h-d-efb' );
		$rows = array( $row0, array( 'id_' => '1', 'type' => 'step', 'dataId' => '1', 'classes' => '', 'id' => '1', 'name' => 'Step', 'icon' => 'bi-ui-checks-grid', 'step' => 1, 'amount' => 1, 'EfbVersion' => 2, 'message' => '', 'label_text_size' => 'fs-5', 'el_text_size' => 'fs-5', 'label_text_color' => 'text-darkb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-darkb', 'visible' => 1 ) );
		$rows[] = array_merge( $base, array( 'id_' => $em, 'dataId' => $em . '-id', 'type' => 'email', 'elementId' => 'email', 'name' => 'Email', 'amount' => 2, 'required' => 1, 'noti' => 1 ) );
		$pf_row = array_merge( $base, array( 'id_' => $pf, 'dataId' => $pf . '-id', 'type' => 'efbmock', 'elementId' => 'efbmock', 'name' => 'Payment', 'amount' => 5 ) );
		if ( 'fixed' === $kind || 'file' === $kind || 'hidden' === $kind ) {
			// F07 ("file"): the fixed form plus a field of two files.
			if ( 'file' === $kind ) $rows[] = array_merge( $base, array( 'id_' => $fl, 'dataId' => $fl . '-id', 'type' => 'file', 'elementId' => 'file', 'name' => 'Documents', 'amount' => 2, 'required' => 1, 'file' => 'allformat', 'value' => 'allformat', 'max_files' => '2', 'max_fsize' => '2' ) );
			// F08 ("hidden"): a campaign hidden field (prefill key "campaign"), a hidden "Price" with 999 and an
			// attempt at a prefill key on the priced choice (the save drops it: an address never sets a price).
			if ( 'hidden' === $kind ) {
				$rows[] = array_merge( $base, array( 'id_' => $fl, 'dataId' => $fl . '-id', 'type' => 'hiddenField', 'elementId' => 'hiddenField', 'name' => 'Campaign', 'amount' => 2, 'value' => '{get:utm_source|none}', 'prefill_key' => 'campaign' ) );
				$rows[] = array_merge( $base, array( 'id_' => $tot, 'dataId' => $tot . '-id', 'type' => 'hiddenField', 'elementId' => 'hiddenField', 'name' => 'Price', 'amount' => 2, 'value' => '999' ) );
			}
			$rows[] = array_merge( $base, array( 'id_' => $rad, 'dataId' => $rad . '-id', 'type' => 'payRadio', 'elementId' => 'payRadio', 'name' => 'Ticket', 'amount' => 3, 'required' => 1 ), 'hidden' === $kind ? array( 'prefill_key' => 'ticket' ) : array() );
			$rows[] = array( 'id_' => $o1, 'dataId' => $o1 . '-id', 'parent' => $rad, 'type' => 'option', 'value' => 'Adult', 'id_op' => $o1, 'step' => 1, 'amount' => 4, 'price' => '25' );
			$rows[] = array( 'id_' => $o2, 'dataId' => $o2 . '-id', 'parent' => $rad, 'type' => 'option', 'value' => 'Child', 'id_op' => $o2, 'step' => 1, 'amount' => 4, 'price' => '12.5' );
			$pf_row['pf_fixed'] = '2';
			$pf_row['pf_fixed_label'] = 'Booking fee';
		} elseif ( 'donation' === $kind ) {
			$pf_row['pf_amount'] = 'donation';
			$pf_row['pf_presets'] = '10,25,50';
			$pf_row['pf_other'] = '1';
			$pf_row['pf_min'] = '5';
			$pf_row['pf_max'] = '500';
			$pf_row['pf_default'] = '25';
			$pf_row['pf_btn_text'] = 'Donate %amount%';
			$pf_row['pf_btn_bg'] = '#14532d';
			$pf_row['pf_btn_icon'] = 'bi-heart';
		} elseif ( 'date' === $kind ) {
			// F06: an advanced date that changes the price: a weekend night costs 20, a weekday 10 (Conditional Logic).
			$rows[] = array_merge( $base, array( 'id_' => $num, 'dataId' => $num . '-id', 'type' => 'advdate', 'elementId' => 'advdate', 'name' => 'Night', 'amount' => 3, 'required' => 1, 'cal_v' => 1, 'cal_default' => 'gregory', 'date_min' => array( 'type' => 'relative', 'value' => 1 ) ) );
			$rows[] = array_merge( $base, array( 'id_' => $tot, 'dataId' => $tot . '-id', 'type' => 'prcfld', 'elementId' => 'prcfld', 'name' => 'Total', 'amount' => 4, 'milen' => '0' ) );
			$rows[0]['logic'] = '1';
			$cond = function ( $days ) use ( $num ) { return array( 'type' => 'group', 'operator' => 'AND', 'items' => array( array( 'type' => 'condition', 'source' => 'field', 'field_id' => $num, 'compare' => 'date_weekday_is', 'value' => $days ) ) ); };
			$rows[0]['logic_rules'] = array(
				array( 'id' => 'weekend', 'enabled' => true, 'priority' => 1, 'conditions' => $cond( '6,7' ), 'actions' => array( array( 'type' => 'calculate', 'target' => $tot, 'value' => '20', 'decimals' => 2 ) ) ),
				array( 'id' => 'weekday', 'enabled' => true, 'priority' => 2, 'conditions' => $cond( '1,2,3,4,5' ), 'actions' => array( array( 'type' => 'calculate', 'target' => $tot, 'value' => '10', 'decimals' => 2 ) ) ),
			);
		} elseif ( 'computed' === $kind || 'computed-ro' === $kind ) {
			// BUG-04 ("computed-ro"): the total has its own "disabled" (read-only) setting; it is still charged.
			$rows[] = array_merge( $base, array( 'id_' => $num, 'dataId' => $num . '-id', 'type' => 'number', 'elementId' => 'number', 'name' => 'Guests', 'amount' => 3, 'required' => 1 ) );
			$rows[] = array_merge( $base, array( 'id_' => $tot, 'dataId' => $tot . '-id', 'type' => 'prcfld', 'elementId' => 'prcfld', 'name' => 'Total', 'amount' => 4, 'milen' => '0' ), 'computed-ro' === $kind ? array( 'disabled' => 1 ) : array() );
			$rows[0]['logic'] = '1';
			$rows[0]['logic_rules'] = array( array( 'id' => 'calc', 'enabled' => true, 'priority' => 1, 'conditions' => array( 'type' => 'group', 'operator' => 'AND', 'items' => array( array( 'type' => 'condition', 'source' => 'field', 'field_id' => $num, 'compare' => 'is_not_empty', 'value' => '' ) ) ), 'actions' => array( array( 'type' => 'calculate', 'target' => $tot, 'value' => '{' . $num . '} * 5', 'decimals' => 2 ) ) ) );
		} elseif ( 'calc' === $kind ) {
			// F04-G: the amount is a calc result ({room} × {guests}; a room's calculation value 40 / 65.5), Pro.
			$rows[] = array_merge( $base, array( 'id_' => $num, 'dataId' => $num . '-id', 'type' => 'number', 'elementId' => 'number', 'name' => 'Guests', 'amount' => 3, 'required' => 1, 'num_step' => '1', 'milen' => '1', 'mlen' => '9' ) );
			$rows[] = array_merge( $base, array( 'id_' => $rad, 'dataId' => $rad . '-id', 'type' => 'radio', 'elementId' => 'radio', 'name' => 'Room', 'amount' => 3, 'required' => 1 ) );
			$rows[] = array( 'id_' => $o1, 'dataId' => $o1 . '-id', 'parent' => $rad, 'type' => 'option', 'value' => 'Single', 'id_op' => $o1, 'step' => 1, 'amount' => 3, 'calc' => '40' );
			$rows[] = array( 'id_' => $o2, 'dataId' => $o2 . '-id', 'parent' => $rad, 'type' => 'option', 'value' => 'Double', 'id_op' => $o2, 'step' => 1, 'amount' => 3, 'calc' => '65.5' );
			$rows[] = array_merge( $base, array( 'id_' => $tot, 'dataId' => $tot . '-id', 'type' => 'calc', 'elementId' => 'calc', 'name' => 'Stay', 'amount' => 4, 'formula' => '{' . $rad . '}*{' . $num . '}', 'num_decimals' => '2', 'num_currency' => 'form', 'calc_show' => 'visible', 'calc_empty' => 'zero', 'calc_as_price' => '1' ) );
		} elseif ( 'repeater' === $kind ) {
			// F09: the amount comes from rows: a group of tickets (a choice with calculation values 30 / 50, a quantity,
			// a line = ticket × quantity) and the total sum({group.line}) as the amount to pay (Pro).
			$rows[] = array_merge( $base, array( 'id_' => $num, 'dataId' => $num . '-id', 'type' => 'repeater', 'elementId' => 'repeater', 'name' => 'Tickets', 'amount' => 3, 'min_rows' => '1', 'max_rows' => '4', 'default_rows' => '1', 'row_label' => 'Ticket {n}', 'collapsible' => '0', 'rmv_confirm' => '0' ) );
			$rows[] = array_merge( $base, array( 'id_' => $rad, 'dataId' => $rad . '-id', 'type' => 'radio', 'elementId' => 'radio', 'name' => 'Ticket', 'amount' => 4, 'required' => 1, 'group' => $num ) );
			$rows[] = array( 'id_' => $o1, 'dataId' => $o1 . '-id', 'parent' => $rad, 'type' => 'option', 'value' => 'Standard', 'id_op' => $o1, 'step' => 1, 'amount' => 4, 'calc' => '30' );
			$rows[] = array( 'id_' => $o2, 'dataId' => $o2 . '-id', 'parent' => $rad, 'type' => 'option', 'value' => 'VIP', 'id_op' => $o2, 'step' => 1, 'amount' => 4, 'calc' => '50' );
			$rows[] = array_merge( $base, array( 'id_' => $fl, 'dataId' => $fl . '-id', 'type' => 'number', 'elementId' => 'number', 'name' => 'Quantity', 'amount' => 5, 'required' => 1, 'num_step' => '1', 'milen' => '1', 'mlen' => '9', 'group' => $num ) );
			$line = $rid();
			$rows[] = array_merge( $base, array( 'id_' => $line, 'dataId' => $line . '-id', 'type' => 'calc', 'elementId' => 'calc', 'name' => 'Line', 'amount' => 6, 'formula' => '{' . $rad . '}*{' . $fl . '}', 'num_decimals' => '2', 'calc_show' => 'visible', 'calc_empty' => 'zero', 'group' => $num ) );
			$rows[] = array_merge( $base, array( 'id_' => $tot, 'dataId' => $tot . '-id', 'type' => 'calc', 'elementId' => 'calc', 'name' => 'Total', 'amount' => 7, 'formula' => 'sum({' . $num . '.' . $line . '})', 'num_decimals' => '2', 'num_currency' => 'form', 'calc_show' => 'visible', 'calc_empty' => 'zero', 'calc_as_price' => '1' ) );
		}
		if ( isset( $efb_e2e_rest[2] ) ) {
			foreach ( explode( '&', $efb_e2e_rest[2] ) as $kv ) {
				list( $k, $v ) = array_pad( explode( '=', $kv, 2 ), 2, '' );
				$rows[0][ $k ] = urldecode( $v );
			}
		}
		$rows[] = $pf_row;
		$fn = get_efbFunction();
		$clean = $fn->sanitize_obj_msg_efb( $rows );
		$json = str_replace( '"', '\\"', wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) );
		$wpdb->insert( $wpdb->prefix . 'emsfb_form', array( 'form_name' => $name, 'form_structer' => $json, 'form_email' => '', 'form_type' => 'payment', 'form_created_by' => '1', 'form_access_by' => '', 'form_create_date' => current_time( 'mysql' ), 'status' => 1 ) );
		$fid = (int) $wpdb->insert_id;
		do_action( 'efb_form_created', $fid, $clean, array( 'form_id' => $fid, 'source' => 'e2e', 'user_id' => 1 ) );
		efb_e2e_out( array( 'form_id' => $fid, 'email' => $em, 'pf' => $pf, 'radio' => $rad, 'o1' => $o1, 'o2' => $o2, 'guests' => $num, 'total' => $tot, 'file' => $fl, 'line' => isset( $line ) ? $line : '' ) );
		break;

	case 'jump-form':
		// Owner rule (Conditional Logic forward jump): three steps; "Plan" on step 1 = Express jumps to step 3 (id 3), so
		// step 2 (a required text, a required file, and in "pay": a priced choice and the payment field) is skipped.
		// Args: [form|pay|nested] [name]. "nested": five steps, Express 1 → 3 and "Rush" on step 3 → 5 (step 4 skipped).
		$kind = isset( $efb_e2e_rest[0] ) && '' !== $efb_e2e_rest[0] ? $efb_e2e_rest[0] : 'form';
		$name = isset( $efb_e2e_rest[1] ) && '' !== $efb_e2e_rest[1] ? $efb_e2e_rest[1] : 'Jump ' . $kind;
		$rid  = function () { return substr( str_shuffle( 'abcdefghijklmnopqrstuvwxyz0123456789' ), 0, 9 ); };
		$I = array();
		foreach ( array( 'em', 'plan', 'full', 'express', 'det', 'doc', 'ext', 'x1', 'x2', 'pf', 'last', 'rush', 'r1', 'r2', 'four', 'five' ) as $k ) $I[ $k ] = $rid();
		$steps = 'nested' === $kind ? 5 : 3;
		$base = array( 'amount' => 0, 'size' => 100, 'required' => 0, 'label_text_size' => 'fs-6', 'label_position' => 'up', 'el_text_size' => 'fs-6', 'label_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'el_height' => 'h-d-efb', 'label_align' => 'txt-left', 'message_align' => 'justify-content-start', 'el_align' => 'justify-content-start', 'classes' => '', 'message' => '', 'placeholder' => '', 'value' => '', 'icon_input' => '' );
		$f = function ( $id, $type, $label, $step, $extra = array() ) use ( $base ) { return array_merge( $base, array( 'id_' => $id, 'dataId' => $id . '-id', 'type' => $type, 'elementId' => $type, 'name' => $label, 'step' => $step, 'amount' => $step * 10 ), $extra ); };
		$o = function ( $id, $parent, $value, $step, $extra = array() ) { return array_merge( array( 'id_' => $id, 'dataId' => $id . '-id', 'parent' => $parent, 'type' => 'option', 'value' => $value, 'id_op' => $id, 'step' => $step, 'amount' => $step * 10 ), $extra ); };
		$step = function ( $n ) { return array( 'id_' => (string) $n, 'type' => 'step', 'dataId' => (string) $n, 'classes' => '', 'id' => (string) $n, 'name' => 'Step ' . $n, 'icon' => 'bi-ui-checks-grid', 'step' => $n, 'amount' => $n * 10 - 5, 'EfbVersion' => 2, 'message' => '', 'label_text_size' => 'fs-5', 'el_text_size' => 'fs-5', 'label_text_color' => 'text-darkb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-darkb', 'visible' => 1 ); };
		$ftype = 'pay' === $kind ? 'payment' : 'form';
		$cond = function ( $field, $opt ) { return array( 'type' => 'group', 'operator' => 'AND', 'items' => array( array( 'type' => 'condition', 'source' => 'field', 'field_id' => $field, 'compare' => 'is', 'value' => $opt ) ) ); };
		$row0 = array( 'type' => $ftype, 'steps' => $steps, 'formName' => $name, 'email' => 'owner@example.test', 'trackingCode' => '1', 'EfbVersion' => 2, 'button_single_text' => 'Send', 'button_Next_text' => 'Next', 'button_Previous_text' => 'Previous', 'button_Next_icon' => 'bi-chevron-right', 'button_Previous_icon' => 'bi-chevron-left', 'button_color' => 'btn-darkb', 'icon' => 'bi-ui-checks-grid', 'button_state' => 'multi', 'email_to' => $I['em'], 'show_icon' => '1', 'captcha' => '', 'sendEmail' => '0', 'stateForm' => 0, 'thank_you' => 'msg', 'thank_you_message' => array( 'icon' => 'bi-hand-thumbs-up', 'thankYou' => 'Thank you', 'done' => 'Done', 'trackingCode' => 'Confirmation Code', 'pleaseFillInRequiredFields' => 'Please fill in all required fields.' ), 'dShowBg' => '1', 'btns_align' => 'justify-content-center', 'label_text_color' => 'text-labelEfb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-white', 'el_height' => 'h-d-efb', 'logic' => '1' );
		$row0['logic_rules'] = array( array( 'id' => 'express', 'name' => 'Express skips step 2', 'scope' => 'field', 'enabled' => true, 'priority' => 10, 'stop_processing' => false, 'conditions' => $cond( $I['plan'], $I['express'] ), 'actions' => array( array( 'type' => 'jump_to_step', 'target' => '3' ) ) ) );
		if ( 'pay' === $kind ) { $row0['getway'] = 'efbmock'; $row0['currency'] = 'EUR'; $row0['paymentmethod'] = 'charge'; }
		$rows = array( $row0, $step( 1 ) );
		$rows[] = $f( $I['em'], 'email', 'Email', 1, array( 'required' => 1 ) );
		$rows[] = $f( $I['plan'], 'select', 'Plan', 1, array( 'required' => 1 ) );
		$rows[] = $o( $I['full'], $I['plan'], 'Full', 1 );
		$rows[] = $o( $I['express'], $I['plan'], 'Express', 1 );
		$rows[] = $step( 2 );
		$rows[] = $f( $I['det'], 'text', 'Details', 2, array( 'required' => 1 ) );
		$rows[] = $f( $I['doc'], 'dadfile', 'Document', 2, array( 'required' => 1, 'file' => 'allformat', 'value' => 'allformat', 'max_fsize' => '2' ) );
		if ( 'pay' === $kind ) {
			$rows[] = $f( $I['ext'], 'payCheckbox', 'Extras', 2 );
			$rows[] = $o( $I['x1'], $I['ext'], 'Insurance', 2, array( 'price' => '40' ) );
			$rows[] = $o( $I['x2'], $I['ext'], 'Breakfast', 2, array( 'price' => '15' ) );
			$rows[] = $f( $I['pf'], 'efbmock', 'Payment', 2, array( 'pf_fixed' => '2', 'pf_fixed_label' => 'Booking fee' ) );
		}
		$rows[] = $step( 3 );
		$rows[] = $f( $I['last'], 'text', 'Last', 3, array( 'required' => 1 ) );
		if ( 'nested' === $kind ) {
			$rows[] = $f( $I['rush'], 'radio', 'Speed', 3 );
			$rows[] = $o( $I['r1'], $I['rush'], 'Normal', 3 );
			$rows[] = $o( $I['r2'], $I['rush'], 'Rush', 3 );
			$rows[] = $step( 4 );
			$rows[] = $f( $I['four'], 'text', 'Four', 4, array( 'required' => 1 ) );
			$rows[] = $step( 5 );
			$rows[] = $f( $I['five'], 'text', 'Five', 5, array( 'required' => 1 ) );
			$rows[0]['logic_rules'][] = array( 'id' => 'rush', 'name' => 'Rush skips step 4', 'scope' => 'field', 'enabled' => true, 'priority' => 11, 'stop_processing' => false, 'conditions' => $cond( $I['rush'], $I['r2'] ), 'actions' => array( array( 'type' => 'jump_to_step', 'target' => '5' ) ) );
		}
		$fn = get_efbFunction();
		$clean = $fn->sanitize_obj_msg_efb( $rows );
		$json = str_replace( '"', '\\"', wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) );
		$wpdb->insert( $wpdb->prefix . 'emsfb_form', array( 'form_name' => $name, 'form_structer' => $json, 'form_email' => '', 'form_type' => $ftype, 'form_created_by' => '1', 'form_access_by' => '', 'form_create_date' => current_time( 'mysql' ), 'status' => 1 ) );
		$fid = (int) $wpdb->insert_id;
		do_action( 'efb_form_created', $fid, $clean, array( 'form_id' => $fid, 'source' => 'e2e', 'user_id' => 1 ) );
		efb_e2e_out( array_merge( array( 'form_id' => $fid ), $I ) );
		break;

	case 'f11-form':
		wp_set_current_user( 1 ); // custom_css is kept only for a user who may write unfiltered HTML
		// F11: a plain form (email, name, optionally a password and a second step) saved through the
		// builder's sanitizer and Form_Gate's save rules. Args: [name] [row-0 overrides k=v&k=v] [steps 1|2] [type]
		$name  = isset( $efb_e2e_rest[0] ) && '' !== $efb_e2e_rest[0] ? $efb_e2e_rest[0] : 'F11 form';
		$steps = isset( $efb_e2e_rest[2] ) ? max( 1, (int) $efb_e2e_rest[2] ) : 1;
		$ftype = isset( $efb_e2e_rest[3] ) && '' !== $efb_e2e_rest[3] ? $efb_e2e_rest[3] : 'form';
		$rid   = function () { return substr( str_shuffle( 'abcdefghijklmnopqrstuvwxyz0123456789' ), 0, 9 ); };
		$em = $rid(); $nm = $rid(); $pw = $rid(); $ph = $rid(); $tx = $rid(); $fl = $rid();
		$base = array( 'step' => 1, 'amount' => 0, 'size' => 100, 'required' => 0, 'label_text_size' => 'fs-6', 'label_position' => 'up', 'el_text_size' => 'fs-6', 'label_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'el_height' => 'h-d-efb', 'label_align' => 'txt-left', 'message_align' => 'justify-content-start', 'el_align' => 'justify-content-start', 'classes' => '', 'message' => '', 'placeholder' => '', 'value' => '', 'icon_input' => '' );
		$row0 = array( 'type' => $ftype, 'steps' => $steps, 'formName' => $name, 'email' => 'owner@example.test', 'trackingCode' => '1', 'EfbVersion' => 2, 'button_single_text' => 'Send', 'button_Next_text' => 'Next', 'button_Previous_text' => 'Previous', 'button_Next_icon' => 'bi-chevron-right', 'button_Previous_icon' => 'bi-chevron-left', 'button_color' => 'btn-darkb', 'icon' => 'bi-ui-checks-grid', 'button_state' => 'single', 'email_to' => $em, 'show_icon' => '1', 'captcha' => '', 'sendEmail' => '1', 'stateForm' => 0, 'thank_you' => 'msg', 'thank_you_message' => array( 'icon' => 'bi-hand-thumbs-up', 'thankYou' => 'Thank you', 'done' => 'Done', 'trackingCode' => 'Confirmation Code', 'pleaseFillInRequiredFields' => 'Please fill in all required fields.' ), 'dShowBg' => '1', 'btns_align' => 'justify-content-center', 'label_text_color' => 'text-labelEfb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-white', 'el_height' => 'h-d-efb' );
		$step = function ( $n ) { return array( 'id_' => (string) $n, 'type' => 'step', 'dataId' => (string) $n, 'classes' => '', 'id' => (string) $n, 'name' => 'Step ' . $n, 'icon' => 'bi-ui-checks-grid', 'step' => $n, 'amount' => $n === 1 ? 1 : 10, 'EfbVersion' => 2, 'message' => '', 'label_text_size' => 'fs-5', 'el_text_size' => 'fs-5', 'label_text_color' => 'text-darkb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-darkb', 'visible' => 1 ); };
		$rows = array( $row0, $step( 1 ) );
		$rows[] = array_merge( $base, array( 'id_' => $em, 'dataId' => $em . '-id', 'type' => 'email', 'elementId' => 'email', 'name' => 'Email', 'amount' => 2, 'required' => 1 ) );
		$rows[] = array_merge( $base, array( 'id_' => $nm, 'dataId' => $nm . '-id', 'type' => 'text', 'elementId' => 'text', 'name' => 'Name', 'amount' => 3 ) );
		if ( $steps > 1 ) {
			$rows[] = $step( 2 );
			$rows[] = array_merge( $base, array( 'id_' => $ph, 'dataId' => $ph . '-id', 'type' => 'text', 'elementId' => 'text', 'name' => 'City', 'amount' => 11, 'step' => 2 ) );
			$rows[] = array_merge( $base, array( 'id_' => $pw, 'dataId' => $pw . '-id', 'type' => 'password', 'elementId' => 'password', 'name' => 'Secret', 'amount' => 12, 'step' => 2 ) );
			$rows[] = array_merge( $base, array( 'id_' => $tx, 'dataId' => $tx . '-id', 'type' => 'textarea', 'elementId' => 'textarea', 'name' => 'Notes', 'amount' => 13, 'step' => 2 ) );
			$rows[] = array_merge( $base, array( 'id_' => $fl, 'dataId' => $fl . '-id', 'type' => 'file', 'elementId' => 'file', 'name' => 'Attachment', 'amount' => 14, 'step' => 2, 'file' => 'Document', 'max_fsize' => '2' ) );
		}
		if ( isset( $efb_e2e_rest[1] ) && '' !== $efb_e2e_rest[1] ) {
			foreach ( explode( '&', $efb_e2e_rest[1] ) as $kv ) {
				list( $k, $v ) = array_pad( explode( '=', $kv, 2 ), 2, '' );
				$v = urldecode( $v );
				$rows[0][ $k ] = '{email}' === $v ? $em : $v;
			}
		}
		$fn = get_efbFunction();
		$clean = $fn->sanitize_obj_msg_efb( $rows );
		if ( class_exists( '\Emsfb\Form_Gate' ) ) $clean = \Emsfb\Form_Gate::normalize_form_settings( $clean, null );
		$json = str_replace( '"', '\\"', wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) );
		$wpdb->insert( $wpdb->prefix . 'emsfb_form', array( 'form_name' => $name, 'form_structer' => $json, 'form_email' => '', 'form_type' => $ftype, 'form_created_by' => '1', 'form_access_by' => '', 'form_create_date' => current_time( 'mysql' ), 'status' => 1 ) );
		$fid = (int) $wpdb->insert_id;
		do_action( 'efb_form_created', $fid, $clean, array( 'form_id' => $fid, 'source' => 'e2e', 'user_id' => 1 ) );
		efb_e2e_out( array( 'form_id' => $fid, 'email' => $em, 'name' => $nm, 'city' => $ph, 'password' => $pw, 'notes' => $tx, 'file' => $fl, 'row0' => $clean[0] ) );
		break;

	case 'f03-form':
		// F03: a form whose fields are given as JSON, saved through the builder's sanitizer (and the
		// F03 save rules). Args: <name> <json: [{key, type, name, ...field keys}]> [row-0 k=v&k=v] [steps]
		// The field ids are fresh; the answer maps each key to its id_.
		wp_set_current_user( 1 );
		$name   = isset( $efb_e2e_rest[0] ) && '' !== $efb_e2e_rest[0] ? $efb_e2e_rest[0] : 'F03 form';
		$fields = isset( $efb_e2e_rest[1] ) ? json_decode( $efb_e2e_rest[1], true ) : array();
		$steps  = isset( $efb_e2e_rest[3] ) ? max( 1, (int) $efb_e2e_rest[3] ) : 1;
		$rid    = function () { return substr( str_shuffle( 'abcdefghijklmnopqrstuvwxyz0123456789' ), 0, 9 ); };
		$base = array( 'step' => 1, 'amount' => 0, 'size' => 100, 'required' => 0, 'label_text_size' => 'fs-6', 'label_position' => 'up', 'el_text_size' => 'fs-6', 'label_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'el_height' => 'h-d-efb', 'label_align' => 'txt-left', 'message_align' => 'justify-content-start', 'el_align' => 'justify-content-start', 'classes' => '', 'message' => '', 'placeholder' => '', 'value' => '', 'icon_input' => '' );
		$row0 = array( 'type' => 'form', 'steps' => $steps, 'formName' => $name, 'email' => 'owner@example.test', 'trackingCode' => '1', 'EfbVersion' => 2, 'button_single_text' => 'Send', 'button_Next_text' => 'Next', 'button_Previous_text' => 'Previous', 'button_Next_icon' => 'bi-chevron-right', 'button_Previous_icon' => 'bi-chevron-left', 'button_color' => 'btn-darkb', 'icon' => 'bi-ui-checks-grid', 'button_state' => 'single', 'email_to' => '', 'show_icon' => '1', 'captcha' => '', 'sendEmail' => '1', 'stateForm' => 0, 'thank_you' => 'msg', 'thank_you_message' => array( 'icon' => 'bi-hand-thumbs-up', 'thankYou' => 'Thank you', 'done' => 'Done', 'trackingCode' => 'Confirmation Code', 'pleaseFillInRequiredFields' => 'Please fill in all required fields.' ), 'dShowBg' => '1', 'btns_align' => 'justify-content-center', 'label_text_color' => 'text-labelEfb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-white', 'el_height' => 'h-d-efb' );
		$step = function ( $n ) { return array( 'id_' => (string) $n, 'type' => 'step', 'dataId' => (string) $n, 'classes' => '', 'id' => (string) $n, 'name' => 'Step ' . $n, 'icon' => 'bi-ui-checks-grid', 'step' => $n, 'amount' => $n === 1 ? 1 : 100, 'EfbVersion' => 2, 'message' => '', 'label_text_size' => 'fs-5', 'el_text_size' => 'fs-5', 'label_text_color' => 'text-darkb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-darkb', 'visible' => 1 ); };
		$rows = array( $row0, $step( 1 ) );
		$ids  = array();
		$amount = 2;
		foreach ( (array) $fields as $fd ) {
			if ( ! is_array( $fd ) ) continue;
			$id = $rid();
			$key = isset( $fd['key'] ) ? (string) $fd['key'] : $id;
			unset( $fd['key'] );
			$st = isset( $fd['step'] ) ? (int) $fd['step'] : 1;
			if ( $st > 1 && ! in_array( $st, array_column( array_filter( $rows, function ( $r ) { return isset( $r['type'] ) && 'step' === $r['type']; } ), 'step' ), true ) ) $rows[] = $step( $st );
			$type = isset( $fd['type'] ) ? $fd['type'] : 'text';
			$rows[] = array_merge( $base, array( 'id_' => $id, 'dataId' => $id . '-id', 'type' => $type, 'elementId' => $type, 'name' => $key, 'amount' => $amount++ ), $fd );
			$ids[ $key ] = $id;
			if ( 'email' === $type && '' === $rows[0]['email_to'] ) $rows[0]['email_to'] = $id;
		}
		if ( isset( $efb_e2e_rest[2] ) && '' !== $efb_e2e_rest[2] ) {
			foreach ( explode( '&', $efb_e2e_rest[2] ) as $kv ) {
				list( $k, $v ) = array_pad( explode( '=', $kv, 2 ), 2, '' );
				// F08: k[sub]=v sets one key of an array (thank_you_message[thankYou]=…).
				if ( preg_match( '/^(\w+)\[(\w+)\]$/', $k, $km ) ) { if ( ! isset( $rows[0][ $km[1] ] ) || ! is_array( $rows[0][ $km[1] ] ) ) $rows[0][ $km[1] ] = array(); $rows[0][ $km[1] ][ $km[2] ] = urldecode( $v ); continue; }
				$rows[0][ $k ] = urldecode( $v );
			}
		}
		// F08: an option row names its field with parent_key; any text may name a field id as @@key@@
		// (a {field:@@name@@} smart tag); a row-0 value may too (thank-you texts, subjects, redirects).
		$efb_e2e_walk = function ( $v ) use ( &$efb_e2e_walk, $ids ) {
			if ( is_array( $v ) ) { foreach ( $v as $k => $x ) $v[ $k ] = $efb_e2e_walk( $x ); return $v; }
			return is_string( $v ) ? preg_replace_callback( '/@@([^@]+)@@/', function ( $m ) use ( $ids ) { return isset( $ids[ $m[1] ] ) ? $ids[ $m[1] ] : $m[0]; }, $v ) : $v;
		};
		foreach ( $rows as $i => $r ) {
			if ( isset( $r['parent_key'] ) ) { $rows[ $i ]['parent'] = isset( $ids[ $r['parent_key'] ] ) ? $ids[ $r['parent_key'] ] : ''; $rows[ $i ]['id_op'] = $r['id_']; unset( $rows[ $i ]['parent_key'] ); }
			$rows[ $i ] = $efb_e2e_walk( $rows[ $i ] );
		}
		$fn = get_efbFunction();
		$clean = $fn->sanitize_obj_msg_efb( $rows );
		if ( class_exists( '\Emsfb\Form_Gate' ) ) $clean = \Emsfb\Form_Gate::normalize_form_settings( $clean, null );
		$json = str_replace( '"', '\\"', wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) );
		$wpdb->insert( $wpdb->prefix . 'emsfb_form', array( 'form_name' => $name, 'form_structer' => $json, 'form_email' => '', 'form_type' => 'form', 'form_created_by' => '1', 'form_access_by' => '', 'form_create_date' => current_time( 'mysql' ), 'status' => 1 ) );
		$fid = (int) $wpdb->insert_id;
		do_action( 'efb_form_created', $fid, $clean, array( 'form_id' => $fid, 'source' => 'e2e', 'user_id' => 1 ) );
		efb_e2e_out( array( 'form_id' => $fid, 'ids' => $ids, 'rows' => $clean ) );
		break;

	case 'f03-uniq':
		// F03: the unique-value claims of a form (hashes only) and the refusal counters reset with "reset".
		$fid = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		if ( isset( $efb_e2e_rest[1] ) && 'reset' === $efb_e2e_rest[1] ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}emsfb_vrfy_rl_ WHERE scope = %s", 'uqf' ) ); // phpcs:ignore
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, form_id, field_id, vhash, msg_id, date FROM {$wpdb->prefix}emsfb_uniq_ WHERE form_id = %d ORDER BY id", $fid ), ARRAY_A ); // phpcs:ignore
		efb_e2e_out( array( 'rows' => $rows ? $rows : array(), 'backfill' => get_option( 'emsfb_uniq_bf_' . $fid, null ) ) );
		break;

	case 'f03-field':
		// F03: change keys of one field of a stored form as a builder save would (sanitizer + efb_form_saved). Args: <form_id> <field id_> <k=v&k=v>
		wp_set_current_user( 1 );
		$fid  = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$rows = efb_e2e_decode_json( $wpdb->get_var( $wpdb->prepare( "SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", $fid ) ) ); // phpcs:ignore
		foreach ( $rows as $i => $r ) {
			if ( $i < 1 || ! is_array( $r ) || ! isset( $r['id_'] ) || $r['id_'] !== ( $efb_e2e_rest[1] ?? '' ) ) continue;
			foreach ( explode( '&', isset( $efb_e2e_rest[2] ) ? $efb_e2e_rest[2] : '' ) as $kv ) {
				if ( '' === $kv ) continue;
				list( $k, $v ) = array_pad( explode( '=', $kv, 2 ), 2, '' );
				$rows[ $i ][ $k ] = urldecode( $v );
			}
		}
		$clean = get_efbFunction()->sanitize_obj_msg_efb( $rows );
		$json = str_replace( '"', '\\"', wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) );
		$wpdb->update( $wpdb->prefix . 'emsfb_form', array( 'form_structer' => $json ), array( 'form_id' => $fid ) );
		wp_cache_flush();
		do_action( 'efb_form_saved', $fid, $clean, array( 'form_id' => $fid, 'source' => 'e2e', 'user_id' => 1 ) );
		efb_e2e_out( array( 'form_id' => $fid, 'backfill' => get_option( 'emsfb_uniq_bf_' . $fid, null ) ) );
		break;

	case 'f11-set':
		// F11: change row-0 keys of a stored form (as a builder save would, through the sanitizer). Args: <form_id> <k=v&k=v>
		wp_set_current_user( 1 );
		$fid  = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$raw  = $wpdb->get_var( $wpdb->prepare( "SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", $fid ) ); // phpcs:ignore
		$rows = efb_e2e_decode_json( $raw );
		foreach ( explode( '&', isset( $efb_e2e_rest[1] ) ? $efb_e2e_rest[1] : '' ) as $kv ) {
			if ( '' === $kv ) continue;
			list( $k, $v ) = array_pad( explode( '=', $kv, 2 ), 2, '' );
			$rows[0][ $k ] = urldecode( $v );
		}
		$clean = get_efbFunction()->sanitize_obj_msg_efb( $rows );
		if ( class_exists( '\Emsfb\Form_Gate' ) ) $clean = \Emsfb\Form_Gate::normalize_form_settings( $clean, $rows );
		$json = str_replace( '"', '\\"', wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) );
		$wpdb->update( $wpdb->prefix . 'emsfb_form', array( 'form_structer' => $json ), array( 'form_id' => $fid ) );
		wp_cache_flush();
		efb_e2e_out( array( 'form_id' => $fid, 'row0' => $clean[0] ) );
		break;

	case 'f11-counters':
		// F11: the counters of a form (scopes lt/lu/li/lc/le:<id>); never a raw key (buckets are HMACs).
		$fid  = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT bucket, scope, hits, window_end FROM {$wpdb->prefix}emsfb_vrfy_rl_ WHERE scope IN (%s,%s,%s,%s,%s) ORDER BY scope", 'lt:' . $fid, 'lu:' . $fid, 'li:' . $fid, 'lc:' . $fid, 'le:' . $fid ), ARRAY_A ); // phpcs:ignore
		efb_e2e_out( $rows ? $rows : array() );
		break;

	case 'f11-drafts':
		$fid  = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}emsfb_draft_ WHERE fid = %d ORDER BY id", $fid ), ARRAY_A ); // phpcs:ignore
		efb_e2e_out( $rows ? $rows : array() );
		break;

	case 'f11-drafts-op':
		// F11-E/F: expire <form_id> (every draft of the form ends now) | cleanup (the daily job) |
		// export <email> | erase <email> (WordPress' personal-data tools, the drafts part).
		$op  = isset( $efb_e2e_rest[0] ) ? $efb_e2e_rest[0] : '';
		$arg = isset( $efb_e2e_rest[1] ) ? $efb_e2e_rest[1] : '';
		$out = null;
		if ( 'expire' === $op ) $out = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}emsfb_draft_ SET expires_at = %s WHERE fid = %d", gmdate( 'Y-m-d H:i:s', time() - 60 ), (int) $arg ) ); // phpcs:ignore
		if ( 'cleanup' === $op ) $out = \Emsfb\Drafts::cleanup();
		if ( 'export' === $op ) $out = \Emsfb\Drafts::export( $arg, 1 );
		if ( 'erase' === $op ) $out = \Emsfb\Drafts::erase( $arg, 1 );
		efb_e2e_out( $out );
		break;

	case 'f11-delete-entry':
		$mid = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$out = class_exists( '\Emsfb\Privacy' ) ? \Emsfb\Privacy::delete_entries( array( $mid ) ) : null;
		efb_e2e_out( $out );
		break;

	case 'f11-tl':
		// F11 phase 2 (A9): a time-limit cookie that started <seconds> ago: <form_id> <seconds>. Prints {name, value}.
		$fid = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$ts  = time() - ( isset( $efb_e2e_rest[1] ) ? (int) $efb_e2e_rest[1] : 0 );
		$m   = new ReflectionMethod( '\Emsfb\Form_Access', 'tl_sign' );
		$m->setAccessible( true );
		efb_e2e_out( array( 'name' => 'efb_tl_' . $fid, 'value' => $ts . '.' . $m->invoke( null, $fid, $ts ) ) );
		break;

	case 'f11-draft-plain':
		// F11 phase 2 (A3): turn the newest draft of a form back into a draft saved before encryption (plain content),
		// with the resume token of its link: <form_id> <token>. Prints whether it was sealed and could be opened.
		$fid = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$tok = isset( $efb_e2e_rest[1] ) ? (string) $efb_e2e_rest[1] : '';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, content FROM {$wpdb->prefix}emsfb_draft_ WHERE fid = %d ORDER BY id DESC LIMIT 1", $fid ), ARRAY_A ); // phpcs:ignore
		$plain = $row ? \Emsfb\Drafts::unseal( $row['content'], $tok ) : null;
		if ( $row && null !== $plain ) $wpdb->update( $wpdb->prefix . 'emsfb_draft_', array( 'content' => $plain ), array( 'id' => (int) $row['id'] ) );
		efb_e2e_out( array( 'id' => $row ? (int) $row['id'] : 0, 'was_sealed' => $row ? \Emsfb\Drafts::is_sealed( $row['content'] ) : false, 'opened' => null !== $plain ) );
		break;

	case 'f11-draft-open':
		// F11 phase 2 (A3): the newest draft of a form as stored, opened with the resume token of its link (a guest
		// draft is sealed): <form_id> <token>. Prints {sealed, content} without changing the row.
		$fid = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$tok = isset( $efb_e2e_rest[1] ) ? (string) $efb_e2e_rest[1] : '';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, content FROM {$wpdb->prefix}emsfb_draft_ WHERE fid = %d ORDER BY id DESC LIMIT 1", $fid ), ARRAY_A ); // phpcs:ignore
		$sealed = $row ? \Emsfb\Drafts::is_sealed( $row['content'] ) : false;
		efb_e2e_out( array( 'sealed' => $sealed, 'content' => $row ? ( $sealed ? (string) \Emsfb\Drafts::unseal( $row['content'], $tok ) : (string) $row['content'] ) : '' ) );
		break;

	case 'payments':
		$fid = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$sql = $fid ? $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}emsfb_pmt_ WHERE form_id = %d ORDER BY id DESC", $fid ) : "SELECT * FROM {$wpdb->prefix}emsfb_pmt_ ORDER BY id DESC"; // phpcs:ignore
		efb_e2e_out( $wpdb->get_results( $sql, ARRAY_A ) ); // phpcs:ignore
		break;

	case 'pay-events':
		efb_e2e_out( $wpdb->get_results( $wpdb->prepare( "SELECT id, source, type, from_status, to_status, http_code, note FROM {$wpdb->prefix}emsfb_pmt_evt_ WHERE payment_id = %d ORDER BY id", isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0 ), ARRAY_A ) ); // phpcs:ignore
		break;

	case 'pay-provider':
		if ( ! class_exists( '\Emsfb\Payments\Mock_Provider' ) ) efb_e2e_out( array( 'error' => 'mock gateway not loaded' ) );
		$ok = \Emsfb\Payments\Mock_Provider::set_status( $efb_e2e_rest[0], $efb_e2e_rest[1], isset( $efb_e2e_rest[2] ) ? $efb_e2e_rest[2] : null );
		efb_e2e_out( array( 'ok' => $ok ) );
		break;

	case 'pay-webhook-secret':
		$s = \Emsfb\Payments\Settings::load( 'efbmock' );
		efb_e2e_out( array( 'secret' => $s->secret( 'webhook_secret', $s->mode() ) ) );
		break;

	case 'mails':
		if ( isset( $efb_e2e_rest[0] ) && 'clear' === $efb_e2e_rest[0] ) {
			update_option( 'efb_e2e_mails', array(), false );
			update_option( 'efb_e2e_capture_mail', 1, false );
		}
		efb_e2e_out( get_option( 'efb_e2e_mails', array() ) );
		break;

	case 'site-snap':
	case 'site-restore':
	case 'site-keep':
	case 'site-release':
		// QA r14 T3 / r15 T3 (decision 23 on test sites): a test that changes the owner's settings puts them back exactly
		// (a key it removed, a "3" it wrote as 3, the mail recorder left on), also after Ctrl-C or a kill: site-keep
		// first puts back what a stopped run kept (tests/e2e-wp/site-keep.php).
		require_once dirname( __FILE__ ) . '/site-keep.php';
		if ( 'site-snap' === $efb_e2e_cmd ) {
			$extra = isset( $efb_e2e_rest[0] ) && '' !== $efb_e2e_rest[0] ? explode( ',', $efb_e2e_rest[0] ) : array();
			efb_e2e_out( efb_e2e_site_snap( efb_e2e_site_names( $extra ) ) );
		}
		if ( 'site-keep' === $efb_e2e_cmd ) {
			$extra = isset( $efb_e2e_rest[1] ) && '' !== $efb_e2e_rest[1] ? explode( ',', $efb_e2e_rest[1] ) : array();
			// QA r17 T4: "!only" in the list keeps only the named items (no settings row, no plan): a run that only
			// switches the language (wp-env.js / f11-http-lib.php keep it on the first switch).
			// QA r21 T4: "!rec": what the run's own page loads insert is recorded too (efb_e2e_site_made_watch()).
			$rec = in_array( '!rec', $extra, true );
			$out = efb_e2e_site_keep( (int) ( $efb_e2e_rest[0] ?? 0 ), efb_e2e_site_names( array_diff( $extra, array( '!rec' ) ) ), ! in_array( '!only', $extra, true ) );
			if ( $rec ) efb_e2e_guest_write( (int) $efb_e2e_rest[0], array( 'rec' => 1 ) + (array) efb_e2e_guest_rec( (int) $efb_e2e_rest[0] ) );
			efb_e2e_out( $out );
		}
		if ( 'site-release' === $efb_e2e_cmd ) {
			efb_e2e_out( efb_e2e_site_release( (int) ( $efb_e2e_rest[0] ?? 0 ) ) );
		}
		$want = isset( $efb_e2e_rest[0] ) && is_readable( $efb_e2e_rest[0] ) ? json_decode( (string) file_get_contents( $efb_e2e_rest[0] ), true ) : null;
		if ( ! is_array( $want ) || ! isset( $want['options'] ) || ! is_array( $want['options'] ) ) efb_e2e_out( array( 'error' => 'no snapshot' ) );
		efb_e2e_out( array( 'same' => efb_e2e_site_put( $want ) ) );
		break;

	case 'nq-park':
	case 'nq-unpark':
		require_once dirname( __FILE__ ) . '/nq-park.php';
		efb_e2e_out( array( 'jobs' => 'nq-park' === $efb_e2e_cmd ? efb_e2e_nq_park( efb_e2e_nq_owner_pid() ) : efb_e2e_nq_unpark() ) ); // QA r17 T1: the park is the calling test run's
		break;

	case 'nq-jobs':
		$t = $wpdb->prefix . 'emsfb_notify_q';
		$tr = isset( $efb_e2e_rest[0] ) ? (string) $efb_e2e_rest[0] : '';
		$ok = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t;
		efb_e2e_out( $ok ? $wpdb->get_results( $wpdb->prepare( "SELECT id, channel, dest, state, attempts, next_at, idem FROM `{$t}` WHERE track = %s ORDER BY id", $tr ), ARRAY_A ) : array() ); // phpcs:ignore
		break;

	case 'nq-run':
		if ( ! class_exists( '\Emsfb\Notify_Queue' ) ) efb_e2e_out( array( 'error' => 'no queue' ) );
		\Emsfb\Notify_Queue::$now = time() + ( isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0 );
		efb_e2e_out( array( 'n' => \Emsfb\Notify_Queue::run() ) );
		break;

	case 'spam-hold':
		efb_e2e_out( array( 'ok' => (bool) \Emsfb\Spam::record( (int) $efb_e2e_rest[0], array( 'too_fast' ) ) ) );
		break;

	case 'r13n-mu':
		$dst = WPMU_PLUGIN_DIR . '/efb-e2e-r13n.php';
		if ( isset( $efb_e2e_rest[0] ) && 'off' === $efb_e2e_rest[0] ) {
			foreach ( array( 'efb_r13n', 'efb_r13n_log', 'efb_r13n_hung' ) as $o ) delete_option( $o );
			efb_e2e_out( array( 'removed' => ! is_file( $dst ) || unlink( $dst ) ) );
		}
		if ( ! is_dir( WPMU_PLUGIN_DIR ) ) wp_mkdir_p( WPMU_PLUGIN_DIR );
		$src  = dirname( __FILE__ ) . '/mu-plugins/efb-e2e-r13n.php';
		$same = is_readable( $dst ) && md5_file( $dst ) === md5_file( $src );
		$ok   = $same || efb_e2e_site_copy( $src, $dst );
		if ( ! $same ) sleep( 3 );
		efb_e2e_out( array( 'copied' => $ok, 'changed' => ! $same ) );
		break;

	case 'addon-flag':
		// An add-on switch in the plugin settings (the add-on's files must already be in vendor/).
		$s = get_setting_Emsfb( 'decoded' );
		$key = isset( $efb_e2e_rest[0] ) ? preg_replace( '/[^A-Za-z]/', '', $efb_e2e_rest[0] ) : '';
		if ( ! is_object( $s ) || '' === $key ) efb_e2e_out( array( 'error' => 'no settings' ) );
		$s->$key = ( isset( $efb_e2e_rest[1] ) && '1' === $efb_e2e_rest[1] ) ? 1 : 0;
		\efbFunction::set_setting_Emsfb( $s );
		efb_e2e_out( array( 'ok' => true, $key => get_setting_Emsfb( 'decoded' )->$key ) );
		break;

	case 'pay-clear-keys':
		// PAY00 readiness: the test gateway without any key (its settings option removed).
		delete_option( 'emsfb_pgw_efbmock' );
		efb_e2e_out( array( 'ok' => true, 'option' => get_option( 'emsfb_pgw_efbmock', null ) ) );
		break;

	case 'pay-form-retype':
		// PAY00 readiness: the payment field of a stored form becomes the field of another gateway
		// (e.g. one whose add-on is off), as a form built while that add-on was on.
		$id   = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$to   = isset( $efb_e2e_rest[1] ) ? preg_replace( '/[^a-z0-9]/', '', $efb_e2e_rest[1] ) : '';
		$raw  = $wpdb->get_var( $wpdb->prepare( "SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", $id ) ); // phpcs:ignore
		$rows = efb_e2e_decode_json( $raw );
		if ( ! is_array( $rows ) || '' === $to ) efb_e2e_out( array( 'error' => 'no form' ) );
		foreach ( $rows as $i => $r ) {
			if ( is_array( $r ) && isset( $r['type'] ) && 'efbmock' === $r['type'] ) { $rows[ $i ]['type'] = $to; $rows[ $i ]['elementId'] = $to; }
		}
		if ( is_array( $rows[0] ) ) $rows[0]['getway'] = $to;
		$wpdb->update( $wpdb->prefix . 'emsfb_form', array( 'form_structer' => str_replace( '"', '\\"', wp_json_encode( $rows, JSON_UNESCAPED_UNICODE ) ) ), array( 'form_id' => $id ) );
		efb_e2e_out( array( 'ok' => true, 'types' => array_values( array_filter( array_map( function ( $r ) { return is_array( $r ) && isset( $r['type'] ) ? $r['type'] : null; }, $rows ) ) ) ) );
		break;

	case 'f02-mu':
		// Copy tests/e2e-wp/mu-plugins/efb-e2e-f02.php into the site's mu-plugins (F02 scenarios).
		$dst = WPMU_PLUGIN_DIR . '/efb-e2e-f02.php';
		if ( ! is_dir( WPMU_PLUGIN_DIR ) ) wp_mkdir_p( WPMU_PLUGIN_DIR );
		$src = dirname( __FILE__ ) . '/mu-plugins/efb-e2e-f02.php';
		$same = is_readable( $dst ) && md5_file( $dst ) === md5_file( $src );
		$ok = $same || efb_e2e_site_copy( $src, $dst );
		if ( ! $same ) sleep( 3 );
		efb_e2e_out( array( 'copied' => $ok, 'changed' => ! $same ) );
		break;

	case 'f02-wpsms':
		// The WP SMS stand-in on / off and its answer: f02-wpsms <0|1> [ok|error|false]
		if ( isset( $efb_e2e_rest[0] ) && '1' === $efb_e2e_rest[0] ) update_option( 'efb_e2e_wpsms', 1, false ); else delete_option( 'efb_e2e_wpsms' );
		update_option( 'efb_e2e_wpsms_mode', isset( $efb_e2e_rest[1] ) ? $efb_e2e_rest[1] : 'ok', false );
		efb_e2e_out( array( 'wpsms' => (bool) get_option( 'efb_e2e_wpsms' ), 'mode' => get_option( 'efb_e2e_wpsms_mode' ) ) );
		break;

	case 'f02-sms':
		// Messages the WP SMS stand-in received: f02-sms [clear]
		if ( isset( $efb_e2e_rest[0] ) && 'clear' === $efb_e2e_rest[0] ) update_option( 'efb_e2e_sms', array(), false );
		efb_e2e_out( get_option( 'efb_e2e_sms', array() ) );
		break;

	case 'f02-settings':
		// Verification settings: f02-settings [json patch] (merged, clamped by the engine); prints them and the channels' state.
		if ( isset( $efb_e2e_rest[0] ) && '' !== $efb_e2e_rest[0] ) {
			$patch = json_decode( $efb_e2e_rest[0], true );
			if ( is_array( $patch ) ) \Emsfb\Verification::save_settings( array_replace_recursive( \Emsfb\Verification::settings(), $patch ) );
		}
		\Emsfb\Verification::reset_cache();
		efb_e2e_out( array( 'settings' => \Emsfb\Verification::settings(), 'email' => \Emsfb\Verification::channel_state( 'email' ), 'sms' => \Emsfb\Verification::channel_state( 'sms' ) ) );
		break;

	case 'f02-rows':
		// The challenge rows of a form (no code: only its HMAC exists) and, with "reset", every F02 counter cleared first.
		$fid = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		if ( isset( $efb_e2e_rest[1] ) && 'reset' === $efb_e2e_rest[1] ) {
			$wpdb->query( "DELETE FROM {$wpdb->prefix}emsfb_vrfy_rl_ WHERE scope LIKE 'v%'" ); // phpcs:ignore
			// The cooldown history of earlier scenarios and runs. QA r20 T1: a visitor's code for a form of the site stays
			// (only this form's and removed forms' rows go); the e2e runner's scenarios own the whole site.
			$wpdb->query( "DELETE FROM {$wpdb->prefix}emsfb_vrfy_" . ( efb_e2e_scaffold_is_runner( efb_e2e_scaffold_owner() ) ? '' : $wpdb->prepare( " WHERE fid = %d OR fid NOT IN (SELECT form_id FROM {$wpdb->prefix}emsfb_form)", $fid ) ) ); // phpcs:ignore
			foreach ( array( 'budget_80', 'budget_full', 'conversion', 'send_failed' ) as $k ) foreach ( array( 'sms', 'email' ) as $c ) delete_transient( 'efb_verify_alert_sent_' . $k . '_' . $c );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT challenge_id, field_id, channel, dest_hash, dest_mask, ip_hash, code_hash, attempts, status, msg_id, sid FROM {$wpdb->prefix}emsfb_vrfy_ WHERE fid = %d ORDER BY id", $fid ), ARRAY_A ); // phpcs:ignore
		efb_e2e_out( array( 'rows' => $rows ? $rows : array() ) );
		break;

	case 'reconcile':
		efb_e2e_out( \Emsfb\Payments\Service::reconcile() );
		break;

	/* ---- F14 entries management (scenarios f14*, tests/test-entries-*-wp.php) ---- */
	case 'f14-export-cell':
		// F10-E: the export cell of one answer: f14-export-cell <msg_id> <field id_>.
		$e = \Emsfb\Entries::entry( (int) ( $efb_e2e_rest[0] ?? 0 ) );
		$cell = null;
		if ( $e ) {
			foreach ( (array) \Emsfb\Privacy::decode_content( (string) $e['content'] ) as $r ) {
				if ( is_array( $r ) && isset( $r['id_'] ) && $r['id_'] === ( $efb_e2e_rest[1] ?? '' ) ) {
					$m = new ReflectionMethod( '\Emsfb\Entries', 'export_row_text' );
					$m->setAccessible( true );
					$cell = $m->invoke( null, $r, (int) $e['msg_id'], array( 'opt_val' => 'label', 'sep_multi' => ' | ' ) );
				}
			}
		}
		efb_e2e_out( $cell );
		break;

	case 'f14-schema':
		$cols = $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}emsfb_msg_" ); // phpcs:ignore
		$keys = array();
		foreach ( (array) $wpdb->get_results( "SHOW INDEX FROM {$wpdb->prefix}emsfb_msg_", ARRAY_A ) as $r ) $keys[ $r['Key_name'] ] = true; // phpcs:ignore
		$tables = array();
		foreach ( array( 'emsfb_msg_notes_', 'emsfb_msg_log_', 'emsfb_stats_' ) as $t ) $tables[ $t ] = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . $t ) ) === $wpdb->prefix . $t;
		efb_e2e_out( array( 'columns' => $cols, 'keys' => array_keys( $keys ), 'tables' => $tables, 'db_version' => get_option( 'Emsfb_db_version' ), 'backfill' => get_option( 'emsfb_stats_bf', null ), 'ready' => class_exists( '\Emsfb\Entries' ) && \Emsfb\Entries::ready() ) );
		break;

	case 'f14-seed-bulk':
		require_once dirname( __DIR__ ) . '/seed-entries-bulk.php';
		$t0 = microtime( true );
		$n  = efb_seed_entries_bulk( (int) $efb_e2e_rest[0], isset( $efb_e2e_rest[1] ) ? (int) $efb_e2e_rest[1] : 1000 );
		efb_e2e_out( array( 'inserted' => $n, 'seconds' => round( microtime( true ) - $t0, 2 ) ) );
		break;

	case 'f14-seed':
		// One entry as the plugin stores it: <form_id> <json rows> [k=v&k=v of date, read_, entry_status, starred, track].
		$fid = (int) $efb_e2e_rest[0];
		$rows = json_decode( (string) $efb_e2e_rest[1], true );
		array_walk_recursive( $rows, function ( &$v ) { if ( is_string( $v ) ) $v = str_replace( '"', '@efb@dq#', $v ); } );
		$rows[] = array( 'type' => 'w_link', 'value' => home_url( '/' ), 'amount' => -1 );
		$row = array( 'form_id' => $fid, 'track' => 'E2E' . strtoupper( wp_generate_password( 7, false, false ) ), 'ip' => '203.0.113.20', 'form_title_x' => 'e2e', 'content' => str_replace( '"', '\\"', wp_json_encode( $rows, JSON_UNESCAPED_UNICODE ) ), 'date' => wp_date( 'Y-m-d H:i:s' ), 'read_date' => wp_date( 'Y-m-d H:i:s' ), 'read_' => 0, 'read_by' => '' );
		foreach ( explode( '&', isset( $efb_e2e_rest[2] ) ? (string) $efb_e2e_rest[2] : '' ) as $kv ) {
			list( $k, $v ) = array_pad( explode( '=', $kv, 2 ), 2, '' );
			if ( in_array( $k, array( 'date', 'read_', 'entry_status', 'starred', 'track' ), true ) ) $row[ $k ] = urldecode( $v );
		}
		$wpdb->insert( $wpdb->prefix . 'emsfb_msg_', $row );
		efb_e2e_out( array( 'msg_id' => (int) $wpdb->insert_id, 'track' => $row['track'] ) );
		break;

	case 'f14-entries':
		$id = isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT msg_id, form_id, track, content, read_, ip, date, entry_status, starred, trashed_at, edited_at FROM {$wpdb->prefix}emsfb_msg_ WHERE form_id = %d ORDER BY msg_id", $id ), ARRAY_A ); // phpcs:ignore
		foreach ( (array) $rows as $i => $r ) {
			$rows[ $i ]['raw']     = $r['content'];
			$rows[ $i ]['content'] = efb_e2e_decode_json( $r['content'] );
		}
		efb_e2e_out( $rows ? $rows : array() );
		break;

	case 'f14-set':
		// Columns of one entry: <msg_id> <k=v&k=v> (entry_status, starred, read_, trashed_at, date, edited_at).
		$id = (int) $efb_e2e_rest[0];
		$data = array();
		foreach ( explode( '&', (string) $efb_e2e_rest[1] ) as $kv ) {
			list( $k, $v ) = array_pad( explode( '=', $kv, 2 ), 2, '' );
			if ( in_array( $k, array( 'entry_status', 'starred', 'read_', 'trashed_at', 'date', 'edited_at' ), true ) ) $data[ $k ] = urldecode( $v );
		}
		efb_e2e_out( array( 'updated' => $wpdb->update( $wpdb->prefix . 'emsfb_msg_', $data, array( 'msg_id' => $id ) ) ) );
		break;

	case 'f14-clear':
		// Every entry of a form, at once (the bulk seed's clean-up; no hooks).
		efb_e2e_out( array( 'deleted' => $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}emsfb_msg_ WHERE form_id = %d", (int) $efb_e2e_rest[0] ) ) ) ); // phpcs:ignore
		break;

	case 'f14-note':
		// A note on an entry, written as the administrator: <msg_id> <text>.
		$wpdb->insert( $wpdb->prefix . 'emsfb_msg_notes_', array( 'msg_id' => (int) $efb_e2e_rest[0], 'user_id' => 1, 'note' => (string) $efb_e2e_rest[1], 'date' => wp_date( 'Y-m-d H:i:s' ) ) );
		efb_e2e_out( array( 'note_id' => (int) $wpdb->insert_id ) );
		break;

	case 'f14-validate':
		// F14-E: the submit's field checks on rows, directly: <form_id> <json rows> [admin_edit 0|1].
		$fid = (int) $efb_e2e_rest[0];
		$pub = \Emsfb\_Public::$instance_efb ? \Emsfb\_Public::$instance_efb : new \Emsfb\_Public();
		$pub->prepare_validation_efb( $fid );
		$row = $wpdb->get_var( $wpdb->prepare( "SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", $fid ) ); // phpcs:ignore
		$form = json_decode( emsfb_json_normalize_efb( $row ), true );
		$r = $pub->validate_rows_efb( $form, (array) json_decode( (string) $efb_e2e_rest[1], true ), array( 'admin_edit' => ! empty( $efb_e2e_rest[2] ) ) );
		efb_e2e_out( array( 'ok' => $r['ok'], 'rows' => $r['rows'], 'm' => $r['m'], 'field_id' => $r['field_id'] ) );
		break;

	case 'f14-raw-option':
		// The text of one option of a stored form, changed in place (as if the choice the entries hold was removed):
		// <form_id> <option id> <new text>.
		$fid = (int) $efb_e2e_rest[0];
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", $fid ) ); // phpcs:ignore
		$rows = json_decode( str_replace( '\\"', '"', (string) $raw ), true );
		foreach ( $rows as $k => $r ) if ( isset( $r['id_'] ) && $r['id_'] === $efb_e2e_rest[1] ) $rows[ $k ]['value'] = (string) $efb_e2e_rest[2];
		$wpdb->update( $wpdb->prefix . 'emsfb_form', array( 'form_structer' => str_replace( '"', '\\"', wp_json_encode( $rows, JSON_UNESCAPED_UNICODE ) ) ), array( 'form_id' => $fid ) );
		if ( function_exists( 'wp_cache_flush' ) ) wp_cache_flush();
		efb_e2e_out( array( 'ok' => true ) );
		break;

	case 'f14-form-key':
		// One key of row 0 of a stored form set to a JSON value (notification rules and the like): <form_id> <key> <json>.
		// Saved as a builder save would (the sanitizer): a form stored past the save path held rules in a shape the
		// save never writes (no cc / bcc), and the F15 package round trip of every form of the site read it as a change.
		wp_set_current_user( 1 );
		$fid = (int) $efb_e2e_rest[0];
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", $fid ) ); // phpcs:ignore
		$rows = efb_e2e_decode_json( $raw );
		$rows[0][ preg_replace( '/[^A-Za-z0-9_]/', '', (string) $efb_e2e_rest[1] ) ] = json_decode( (string) $efb_e2e_rest[2], true );
		$rows = get_efbFunction()->sanitize_obj_msg_efb( $rows );
		foreach ( (array) ( $rows[0]['webhook_rules'] ?? array() ) as $efb_wh ) if ( method_exists( '\\Emsfb\\Notify_Queue', 'webhook_ok' ) ) \Emsfb\Notify_Queue::webhook_ok( $efb_wh['url'] ?? '' ); // as the save does for an administrator
		$wpdb->update( $wpdb->prefix . 'emsfb_form', array( 'form_structer' => str_replace( '"', '\\"', wp_json_encode( $rows, JSON_UNESCAPED_UNICODE ) ) ), array( 'form_id' => $fid ) );
		if ( function_exists( 'wp_cache_flush' ) ) wp_cache_flush();
		efb_e2e_out( array( 'ok' => true ) );
		break;

	case 'f14-setting':
		// One F14 site setting (trash_days, ai_entries_access) in the newest emsfb_setting row: <key> <value>.
		$k = isset( $efb_e2e_rest[0] ) ? (string) $efb_e2e_rest[0] : '';
		if ( ! \Emsfb\Entries::is_setting_key( $k ) ) efb_e2e_out( array( 'error' => 'unknown key' ) );
		$row = $wpdb->get_row( "SELECT id, setting FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1", ARRAY_A ); // phpcs:ignore
		$escaped = $row && strpos( (string) $row['setting'], '\\"' ) !== false;
		$settings = $row ? efb_e2e_decode_json( $row['setting'] ) : null;
		if ( is_array( $settings ) ) {
			$settings[ $k ] = \Emsfb\Entries::sanitize_setting( $k, isset( $efb_e2e_rest[1] ) ? $efb_e2e_rest[1] : '' );
			$json = wp_json_encode( $settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$wpdb->update( $wpdb->prefix . 'emsfb_setting', array( 'setting' => $escaped ? str_replace( '"', '\\"', $json ) : $json ), array( 'id' => (int) $row['id'] ) );
			delete_transient( 'emsfb_settings_transient' );
			delete_option( 'emsfb_settings' );
		}
		if ( function_exists( 'wp_cache_flush' ) ) wp_cache_flush();
		get_setting_Emsfb( '_clear_cache' );
		efb_e2e_out( array( $k => \Emsfb\Entries::setting( $k ) ) );
		break;

	case 'f14-upload':
		// A file in uploads/YYYY/MM with the plugin's name pattern (as a visitor's upload): prints url and path.
		$name = 'efb-PLG-' . gmdate( 'ymd' ) . '-' . strtoupper( wp_generate_password( 8, false, false ) ) . '.pdf';
		$up   = wp_upload_bits( $name, null, '%PDF-1.4 e2e f14' );
		efb_e2e_out( array( 'url' => $up['url'], 'file' => $up['file'] ) );
		break;

	case 'f14-pending':
		// The pending-upload ledger (names of uploads no entry has claimed yet).
		efb_e2e_out( array_keys( (array) get_option( 'emsfb_pending_uploads', array() ) ) );
		break;

	case 'f14-notes':
		efb_e2e_out( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}emsfb_msg_notes_ WHERE msg_id = %d ORDER BY note_id", (int) $efb_e2e_rest[0] ), ARRAY_A ) ); // phpcs:ignore
		break;

	case 'f14-log':
		efb_e2e_out( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}emsfb_msg_log_ WHERE msg_id = %d ORDER BY log_id", (int) $efb_e2e_rest[0] ), ARRAY_A ) ); // phpcs:ignore
		break;

	case 'f14-stats':
		efb_e2e_out( $wpdb->get_results( $wpdb->prepare( "SELECT form_id, day, views, submits, spam FROM {$wpdb->prefix}emsfb_stats_ WHERE form_id = %d ORDER BY day", (int) $efb_e2e_rest[0] ), ARRAY_A ) ); // phpcs:ignore
		break;

	case 'f14-run':
		// Runs a job now: trash (empty the trash past trash_days), backfill.
		$job = isset( $efb_e2e_rest[0] ) ? $efb_e2e_rest[0] : '';
		if ( 'trash' === $job ) efb_e2e_out( \Emsfb\Entries::purge_trash() );
		if ( 'backfill' === $job ) efb_e2e_out( \Emsfb\Entries::run_backfill() );
		efb_e2e_out( array( 'error' => 'unknown job' ) );
		break;

	case 'f12-mu':
		// Copy tests/e2e-wp/mu-plugins/efb-e2e-f12.php into the site's mu-plugins (F12 tests).
		$dst = WPMU_PLUGIN_DIR . '/efb-e2e-f12.php';
		if ( ! is_dir( WPMU_PLUGIN_DIR ) ) wp_mkdir_p( WPMU_PLUGIN_DIR );
		$src = dirname( __FILE__ ) . '/mu-plugins/efb-e2e-f12.php';
		$same = is_readable( $dst ) && md5_file( $dst ) === md5_file( $src );
		$ok = $same || efb_e2e_site_copy( $src, $dst );
		if ( ! $same ) sleep( 3 );
		efb_e2e_out( array( 'copied' => $ok, 'changed' => ! $same, 'path' => $dst ) );
		break;

	case 'f12-setting':
		// F12 site settings in the newest emsfb_setting row: <k=v&k=v> (v "del" removes the key: a site from before
		// F12). Values as typed in the settings screen (Spam::sanitize_setting()). Prints the F12 keys after.
		// QA r17 T3: with nothing to set (f12-setting '': a read) nothing is written. The row used to be stored again,
		// re-encoded ("\/" became "/"), and emsfb_settings removed, so a read changed the owner's row bytes. A read
		// prints the settings as the plugin reads them now (every writer here and the plugin's own save clear its cache).
		$efb_e2e_sets = array_values( array_filter( explode( '&', isset( $efb_e2e_rest[0] ) ? (string) $efb_e2e_rest[0] : '' ), 'strlen' ) );
		$row = $wpdb->get_row( "SELECT id, setting FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1", ARRAY_A ); // phpcs:ignore
		$escaped = $row && strpos( (string) $row['setting'], '\\"' ) !== false;
		$settings = $row ? efb_e2e_decode_json( $row['setting'] ) : null;
		if ( $efb_e2e_sets && is_array( $settings ) ) {
			foreach ( $efb_e2e_sets as $kv ) {
				list( $k, $v ) = array_pad( explode( '=', $kv, 2 ), 2, '' );
				$v = urldecode( $v );
				if ( 'del' === $v ) { unset( $settings[ $k ] ); continue; }
				$clean = \Emsfb\Spam::is_setting_key( $k ) ? \Emsfb\Spam::sanitize_setting( $k, $v ) : sanitize_text_field( $v );
				if ( null !== $clean ) $settings[ $k ] = $clean;
			}
			$json = wp_json_encode( $settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$wpdb->update( $wpdb->prefix . 'emsfb_setting', array( 'setting' => $escaped ? str_replace( '"', '\\"', $json ) : $json ), array( 'id' => (int) $row['id'] ) );
			delete_transient( 'emsfb_settings_transient' );
			delete_option( 'emsfb_settings' );
		}
		if ( function_exists( 'wp_cache_flush' ) ) wp_cache_flush();
		get_setting_Emsfb( '_clear_cache' );
		$out = array();
		$s2 = \Emsfb\Captcha::settings();
		foreach ( array_keys( \Emsfb\Spam::SETTING_DEFAULTS ) as $k ) $out[ $k ] = in_array( $k, \Emsfb\Spam::SECRET_SETTINGS, true ) ? ( isset( $s2[ $k ] ) && '' !== $s2[ $k ] ? 'set' : '' ) : ( array_key_exists( $k, $s2 ) ? $s2[ $k ] : null );
		$out['siteKey'] = isset( $s2['siteKey'] ) ? $s2['siteKey'] : null;
		$out['secretKey'] = isset( $s2['secretKey'] ) && '' !== $s2['secretKey'] ? 'set' : '';
		efb_e2e_out( $out );
		break;

	case 'f12-calls':
		// The CAPTCHA / Akismet requests the mu-plugin answered (f12-calls clear empties the list).
		if ( isset( $efb_e2e_rest[0] ) && 'clear' === $efb_e2e_rest[0] ) { update_option( 'efb_e2e_f12_calls', array(), false ); efb_e2e_out( array() ); }
		efb_e2e_out( get_option( 'efb_e2e_f12_calls', array() ) );
		break;

	case 'f12-query':
		// F14's list as the entries screen gets it (after efb_entries_rows): <form_id> <tab>.
		wp_set_current_user( 1 );
		$a = array( 'form_id' => (int) $efb_e2e_rest[0], 'tab' => isset( $efb_e2e_rest[1] ) ? $efb_e2e_rest[1] : 'all', 'page' => 1, 'per_page' => 50 );
		$r = \Emsfb\Entries::query( $a );
		$r['rows'] = apply_filters( 'efb_entries_rows', $r['rows'], $a );
		foreach ( $r['rows'] as $i => $row ) unset( $r['rows'][ $i ]['content'] );
		efb_e2e_out( $r );
		break;

	case 'f12-op':
		// F14's list operation (spam, unspam, trash, …) as an administrator: <form_id> <op> <msg_id,msg_id>.
		wp_set_current_user( 1 );
		efb_e2e_out( \Emsfb\Entries::apply_op( (int) $efb_e2e_rest[0], (string) $efb_e2e_rest[1], array_map( 'intval', explode( ',', (string) $efb_e2e_rest[2] ) ) ) );
		break;

	case 'form-note':
		// QA r20 T3: a form the site has just made for this test's own request (the builder's save, Duplicate), by the id
		// in the site's answer: recorded, so it goes with the run after a kill too. <form_id>
		efb_e2e_out( array( 'noted' => efb_e2e_scaffold_note_form( (int) ( $efb_e2e_rest[0] ?? 0 ) ) ) );
		break;

	case 'f12-delete-form':
		// A test form, its entries (with their history, notes and files) and the pages a helper call made for it (QA r20 T1:
		// known by their _efb_e2e meta; a page the owner put the form on stays).
		$fid = (int) $efb_e2e_rest[0];
		if ( class_exists( '\Emsfb\Privacy' ) ) \Emsfb\Privacy::delete_form_entries( $fid );
		$wpdb->delete( $wpdb->prefix . 'emsfb_form', array( 'form_id' => $fid ) );
		do_action( 'efb_form_deleted', $fid ); // QA r20 T1: as the plugin's own Delete (its revisions, unique-value claims, drafts)
		$wpdb->delete( $wpdb->prefix . 'emsfb_stts_', array( 'fid' => $fid ) );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'emsfb_stats_' ) ) ) $wpdb->delete( $wpdb->prefix . 'emsfb_stats_', array( 'form_id' => $fid ) );
		efb_e2e_scaffold_addon_rows_remove( $fid );
		foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'numberposts' => 50, 's' => 'EMS_Form_Builder id=' . $fid ) ) as $pg ) {
			if ( preg_match( '/\bid=' . $fid . '\b/', (string) $pg->post_content ) && get_post_meta( $pg->ID, '_efb_e2e', true ) ) wp_delete_post( $pg->ID, true );
		}
		wp_cache_flush();
		efb_e2e_out( array( 'deleted' => $fid ) );
		break;

	case 'f12-upgrade':
		// Runs the schema upgrade now (twice: the second must apply nothing) and prints what each run applied.
		$a1 = \Emsfb\Install::upgrade_schema();
		$a2 = \Emsfb\Install::upgrade_schema();
		efb_e2e_out( array( 'first' => $a1, 'second' => $a2, 'db_version' => get_option( 'Emsfb_db_version' ), 'const' => EMSFB_DB_VERSION, 'has_status' => \Emsfb\Entries::has_status_column() ) );
		break;

	case 'f12-log-add':
		// One history row of an entry (a seeded spam entry's reasons): <msg_id> <action> <meta>.
		efb_e2e_out( array( 'ok' => \Emsfb\Entries::log( (int) $efb_e2e_rest[0], (string) $efb_e2e_rest[1], '', null, null, isset( $efb_e2e_rest[2] ) ? (string) $efb_e2e_rest[2] : '' ) ) );
		break;

	case 'f12-page-multi':
		// One page with two forms (shortcodes one after the other): <form_id> <form_id>.
		$content = '';
		foreach ( $efb_e2e_rest as $fid ) $content .= '<!-- wp:shortcode -->[EMS_Form_Builder id=' . (int) $fid . ']<!-- /wp:shortcode -->';
		$post_id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'EFB e2e two forms ' . implode( ' ', array_map( 'intval', $efb_e2e_rest ) ), 'post_content' => $content, 'meta_input' => array( '_efb_e2e' => 1 ) ) );
		efb_e2e_out( array( 'id' => $post_id, 'url' => get_permalink( $post_id ) ) );
		break;

	case 'f12-page-tracker':
		// A page with the confirmation-code finder (the tracking box).
		$post_id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'EFB e2e tracker', 'post_content' => '<!-- wp:shortcode -->[Easy_Form_Builder_confirmation_code_finder]<!-- /wp:shortcode -->', 'meta_input' => array( '_efb_e2e' => 1 ) ) );
		efb_e2e_out( array( 'id' => $post_id, 'url' => get_permalink( $post_id ) ) );
		break;

	case 'f12-purge':
		// Runs the daily spam purge now: [form_id] (only that form's spam; the suite's other forms keep theirs).
		efb_e2e_out( \Emsfb\Spam::purge( 2000, 20, isset( $efb_e2e_rest[0] ) ? (int) $efb_e2e_rest[0] : 0 ) );
		break;

	case 'f12-date':
		// Moves an entry's date back: <msg_id> <days_ago> (the spam purge test).
		$wpdb->update( $wpdb->prefix . 'emsfb_msg_', array( 'date' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * (int) $efb_e2e_rest[1] ) ), array( 'msg_id' => (int) $efb_e2e_rest[0] ) );
		efb_e2e_out( array( 'ok' => true ) );
		break;

	case 'f15-revs':
		// F15: the versions of a form, newest first: <form_id> (rows without the form JSON; count of the table).
		$fid = (int) $efb_e2e_rest[0];
		// "clear": the form as one made before versions existed (none kept).
		if ( isset( $efb_e2e_rest[1] ) && 'clear' === $efb_e2e_rest[1] && class_exists( '\Emsfb\Revisions' ) ) \Emsfb\Revisions::delete_for_form( $fid );
		$rows = class_exists( '\Emsfb\Revisions' ) ? \Emsfb\Revisions::list_for_form( $fid ) : array();
		efb_e2e_out( array( 'n' => count( $rows ), 'revs' => $rows, 'keep' => class_exists( '\Emsfb\Revisions' ) ? \Emsfb\Revisions::keep() : null ) );
		break;

	case 'f15-setting':
		// F15: form_rev_keep in the newest emsfb_setting row: <value | del>.
		$row = $wpdb->get_row( "SELECT id, setting FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1", ARRAY_A ); // phpcs:ignore
		$escaped = $row && strpos( (string) $row['setting'], '\\"' ) !== false;
		$settings = $row ? efb_e2e_decode_json( $row['setting'] ) : null;
		if ( is_array( $settings ) ) {
			if ( 'del' === $efb_e2e_rest[0] ) unset( $settings['form_rev_keep'] ); else $settings['form_rev_keep'] = (string) $efb_e2e_rest[0];
			$json = wp_json_encode( $settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$wpdb->update( $wpdb->prefix . 'emsfb_setting', array( 'setting' => $escaped ? str_replace( '"', '\\"', $json ) : $json ), array( 'id' => (int) $row['id'] ) );
			delete_transient( 'emsfb_settings_transient' );
			delete_option( 'emsfb_settings' );
		}
		if ( function_exists( 'wp_cache_flush' ) ) wp_cache_flush();
		get_setting_Emsfb( '_clear_cache' );
		efb_e2e_out( array( 'keep' => class_exists( '\\Emsfb\\Revisions' ) ? \Emsfb\Revisions::keep() : null ) );
		break;

	case 'f15-schema':
		// F15: DB version, the table, a second upgrade applies nothing; with "drop" the table is dropped first. QA r20 T5: on
		// tables of this process alone: the site's table holds the earlier versions of the owner's forms.
		require_once __DIR__ . '/site-private.php';
		$scr = efb_e2e_site_scratch( array( 'emsfb_form' ) );
		if ( true !== $scr ) efb_e2e_out( array( 'error' => $scr ) );
		if ( isset( $efb_e2e_rest[0] ) && 'drop' === $efb_e2e_rest[0] ) $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}emsfb_form_rev_" );
		$a1 = \Emsfb\Install::upgrade_schema();
		$a2 = \Emsfb\Install::upgrade_schema();
		efb_e2e_out( array( 'first' => $a1, 'second' => $a2, 'db_version' => get_option( 'Emsfb_db_version' ), 'const' => EMSFB_DB_VERSION, 'table' => $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'emsfb_form_rev_' ) ) ) );
		break;

	case 'f15-pkg-export':
		// F15-D: the package of a form: <form_id> [with_emails 0|1] [context].
		wp_set_current_user( 1 );
		$r = \Emsfb\Form_Package::export( (int) $efb_e2e_rest[0], array( 'with_emails' => isset( $efb_e2e_rest[1] ) && '1' === $efb_e2e_rest[1], 'context' => isset( $efb_e2e_rest[2] ) ? $efb_e2e_rest[2] : 'export' ) );
		efb_e2e_out( is_wp_error( $r ) ? array( 'error' => $r->get_error_code() ) : $r );
		break;

	case 'f15-pkg-validate':
	case 'f15-pkg-import':
		// F15-D: <path of a JSON file> [name]; validate writes nothing, import makes a new form (as user 1).
		wp_set_current_user( 1 );
		$raw = (string) file_get_contents( (string) $efb_e2e_rest[0] );
		if ( 'f15-pkg-validate' === $efb_e2e_cmd ) { efb_e2e_out( \Emsfb\Form_Package::validate( $raw ) ); }
		$r = \Emsfb\Form_Package::import( $raw, isset( $efb_e2e_rest[1] ) ? array( 'name' => $efb_e2e_rest[1] ) : array() );
		efb_e2e_out( is_wp_error( $r ) ? array( 'error' => $r->get_error_code(), 'data' => $r->get_error_data() ) : $r );
		break;

	case 'f15-pkg-roundtrip':
		// F15-D: the forms <id,id…> (the test's own, QA r20 T3) exported and imported again; the imported copies are deleted.
		// Prints a summary: forms, refused (code), with drops / remapped ids, identical (stored JSON equal but the keys an
		// export never keeps).
		wp_set_current_user( 1 );
		$sum = array( 'forms' => 0, 'refused' => array(), 'dropped' => array(), 'remapped' => array(), 'repaired' => array(), 'identical' => 0, 'resaved' => array(), 'different' => array() );
		$norm = function ( $rows ) {
			foreach ( (array) $rows as $i => $r ) {
				if ( ! is_array( $r ) ) continue;
				if ( 0 === $i ) { foreach ( array( 'autofill_id', 'st_uses', 'email', 'acc_pw_set' ) as $k ) unset( $rows[0][ $k ] ); } // acc_pw_set: a form password never travels (P2 review R11)
				unset( $rows[ $i ]['registered_count'] );
			}
			return wp_json_encode( $rows, JSON_UNESCAPED_UNICODE );
		};
		foreach ( array_filter( array_map( 'intval', explode( ',', (string) ( $efb_e2e_rest[0] ?? '' ) ) ) ) as $fid ) {
			$pkg = \Emsfb\Form_Package::export( $fid, array( 'with_emails' => true ) );
			if ( is_wp_error( $pkg ) ) { $sum['refused'][ $fid ] = $pkg->get_error_code(); continue; }
			$sum['forms']++;
			$res = \Emsfb\Form_Package::import( wp_json_encode( $pkg ) );
			if ( is_wp_error( $res ) ) { $sum['refused'][ $fid ] = $res->get_error_code(); continue; }
			$new = (int) $res['form_id'];
			if ( $res['dropped'] ) $sum['dropped'][ $fid ] = array_values( array_unique( array_column( $res['dropped'], 'code' ) ) );
			if ( $res['id_map'] ) $sum['remapped'][ $fid ] = count( $res['id_map'] );
			if ( in_array( 'step_added', array_column( (array) $res['notices'], 'code' ), true ) ) { $sum['repaired'][ $fid ] = 'step_added'; $res['dropped'][] = array( 'code' => 'step_added' ); }
			$a = efb_e2e_decode_json( $wpdb->get_var( $wpdb->prepare( "SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", $fid ) ) ); // phpcs:ignore
			$b = efb_e2e_decode_json( $wpdb->get_var( $wpdb->prepare( "SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", $new ) ) ); // phpcs:ignore
			if ( ! $res['dropped'] && ! $res['id_map'] ) {
				if ( $norm( $a ) === $norm( $b ) ) $sum['identical']++;
				// A form stored past the save path (an older version, a test shortcut) in a shape the save never writes:
				// the import equals the original saved again (the same sanitizer), counted apart.
				elseif ( $norm( get_efbFunction()->sanitize_obj_msg_efb( $a ) ) === $norm( $b ) ) { $sum['identical']++; $sum['resaved'][] = $fid; }
				else {
					$diff = array();
					foreach ( (array) $a as $i => $r ) { if ( ! isset( $b[ $i ] ) || wp_json_encode( $r ) !== wp_json_encode( $b[ $i ] ) ) { foreach ( array_unique( array_merge( array_keys( (array) $r ), array_keys( (array) ( $b[ $i ] ?? array() ) ) ) ) as $k ) { if ( wp_json_encode( $r[ $k ] ?? null ) !== wp_json_encode( $b[ $i ][ $k ] ?? null ) ) $diff[] = $i . '.' . $k; } } }
					$sum['different'][ $fid ] = array_slice( array_values( array_diff( $diff, array( '0.autofill_id', '0.st_uses', '0.email', '0.acc_pw_set' ) ) ), 0, 8 );
					if ( ! $sum['different'][ $fid ] ) { unset( $sum['different'][ $fid ] ); $sum['identical']++; }
				}
			}
			if ( class_exists( '\\Emsfb\\Revisions' ) ) \Emsfb\Revisions::delete_for_form( $new );
			$wpdb->delete( $wpdb->prefix . 'emsfb_form', array( 'form_id' => $new ) );
			do_action( 'efb_form_deleted', $new );
		}
		wp_cache_flush();
		efb_e2e_out( $sum );
		break;

	case 'split-mu':
		// Copy tests/e2e-wp/mu-plugins/efb-e2e-split.php into the site's mu-plugins (SPLIT tests: the scan never downloads).
		$dst = WPMU_PLUGIN_DIR . '/efb-e2e-split.php';
		if ( ! is_dir( WPMU_PLUGIN_DIR ) ) wp_mkdir_p( WPMU_PLUGIN_DIR );
		$src = dirname( __FILE__ ) . '/mu-plugins/efb-e2e-split.php';
		$same = is_readable( $dst ) && md5_file( $dst ) === md5_file( $src );
		$ok = $same || efb_e2e_site_copy( $src, $dst );
		if ( ! $same ) sleep( 3 );
		efb_e2e_out( array( 'copied' => $ok, 'changed' => ! $same, 'path' => $dst ) );
		break;

	case 'addon-flags':
		// SPLIT: several add-on switches at once: <AdnXXX,AdnYYY> <0|1> (the add-ons' files must be in vendor/).
		$s = get_setting_Emsfb( 'decoded' );
		if ( ! is_object( $s ) ) efb_e2e_out( array( 'error' => 'no settings' ) );
		$on = isset( $efb_e2e_rest[1] ) && '1' === $efb_e2e_rest[1];
		$out = array();
		foreach ( explode( ',', isset( $efb_e2e_rest[0] ) ? $efb_e2e_rest[0] : '' ) as $key ) {
			$key = preg_replace( '/[^A-Za-z]/', '', $key );
			if ( '' === $key ) continue;
			$s->$key = $on ? 1 : 0;
			if ( $on ) update_option( 'emsfb_addon_' . $key, 1 ); else delete_option( 'emsfb_addon_' . $key );
			$out[ $key ] = $on ? 1 : 0;
		}
		\efbFunction::set_setting_Emsfb( $s );
		efb_e2e_out( array( 'ok' => true, 'flags' => $out ) );
		break;

	case 'split-scan':
		// SPLIT §13: the upgrade scan. <reset> a site from before SPLIT (no scan yet, nothing scheduled, no install
		// recorded); <state>; <cron> the scheduled event as WP-Cron runs it, batch after batch; <retry> "Try again";
		// <grandfather> <json list> the add-ons the site keeps on its plan.
		$op = isset( $efb_e2e_rest[0] ) ? $efb_e2e_rest[0] : 'state';
		$ev = \Emsfb\Split::EVENT;
		if ( 'reset' === $op ) {
			delete_option( \Emsfb\Split::OPTION );
			wp_clear_scheduled_hook( $ev );
			delete_option( 'efb_e2e_split_installs' );
			delete_metadata( 'user', 0, 'efb_split_notice_dismissed', '', true );
		} elseif ( 'cron' === $op ) {
			$n = 0;
			do {
				wp_clear_scheduled_hook( $ev );
				do_action( $ev );
				$st = \Emsfb\Split::scan_state();
			} while ( empty( $st['done'] ) && ++$n < 100 );
		} elseif ( 'retry' === $op ) {
			\Emsfb\Split::retry();
		} elseif ( 'grandfather' === $op ) {
			$st = \Emsfb\Split::scan_state();
			$st['grandfather'] = isset( $efb_e2e_rest[1] ) ? (array) json_decode( $efb_e2e_rest[1], true ) : array();
			update_option( \Emsfb\Split::OPTION, $st, false );
		}
		$st = \Emsfb\Split::scan_state();
		efb_e2e_out( array(
			'state'     => $st,
			'next'      => wp_next_scheduled( $ev ),
			'installs'  => get_option( 'efb_e2e_split_installs', array() ),
			'needing'   => \Emsfb\Split::forms_needing(),
			'moved'     => \Emsfb\Split::moved_codes(),
			'loaded'    => array_keys( \Emsfb\Addon_Catalog::loaded() ),
			'states'    => array_map( array( '\\Emsfb\\Split', 'addon_state' ), array_combine( \Emsfb\Split::AUTO_INSTALL, \Emsfb\Split::AUTO_INSTALL ) ),
			'flags'     => array_map( static function ( $c ) { $s = get_setting_Emsfb( 'decoded' ); return is_object( $s ) && ! empty( $s->$c ) ? 1 : 0; }, array_combine( \Emsfb\Split::AUTO_INSTALL, \Emsfb\Split::AUTO_INSTALL ) ),
		) );
		break;

	case 'split-geo':
		// SPLIT §10.6 (AdnGEO): <save> <json settings> through the add-on's own save (the key encrypted); <fake> <ip>
		// <answer json> the fake visitor address and provider (mu-plugin); <calls>; <off> the real address again.
		$op = isset( $efb_e2e_rest[0] ) ? $efb_e2e_rest[0] : 'calls';
		if ( 'save' === $op ) {
			if ( ! class_exists( '\\Emsfb\\Geo_Efb' ) ) efb_e2e_out( array( 'error' => 'AdnGEO not loaded' ) );
			$r = \Emsfb\Geo_Efb::save( (array) json_decode( isset( $efb_e2e_rest[1] ) ? $efb_e2e_rest[1] : '{}', true ) );
			efb_e2e_out( is_wp_error( $r ) ? array( 'error' => $r->get_error_code() ) : array( 'ok' => true, 'public' => $r, 'stored' => get_option( 'emsfb_geo_settings' ) ) );
		}
		if ( 'fake' === $op ) {
			update_option( 'efb_e2e_geo_ip', (string) $efb_e2e_rest[1], false );
			update_option( 'efb_e2e_geo_answer', isset( $efb_e2e_rest[2] ) ? (string) $efb_e2e_rest[2] : '{}', false );
			update_option( 'efb_e2e_geo_calls', 0, false );
			delete_option( 'efb_e2e_geo_last' );
			delete_option( 'emsfb_geo_failures' );
			$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient%efb\\_geo\\_%'" ); // phpcs:ignore
		}
		if ( 'off' === $op ) {
			foreach ( array( 'efb_e2e_geo_ip', 'efb_e2e_geo_answer', 'efb_e2e_geo_calls', 'efb_e2e_geo_last', 'emsfb_geo_settings', 'emsfb_geo_failures' ) as $o ) delete_option( $o );
			$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient%efb\\_geo\\_%'" ); // phpcs:ignore
		}
		$cache = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_efb\\_geo\\_%'", ARRAY_A ); // phpcs:ignore
		efb_e2e_out( array( 'calls' => (int) get_option( 'efb_e2e_geo_calls', 0 ), 'last' => get_option( 'efb_e2e_geo_last', '' ), 'failures' => (int) get_option( 'emsfb_geo_failures', 0 ), 'cache' => $cache ? $cache : array(), 'settings' => get_option( 'emsfb_geo_settings', null ) ) );
		break;

	case 'f15-usermeta':
		// F15: a builder preference of the admin (user 1): <meta key> [value | del].
		$k = (string) $efb_e2e_rest[0];
		if ( isset( $efb_e2e_rest[1] ) ) {
			if ( 'del' === $efb_e2e_rest[1] ) delete_user_meta( 1, $k ); else update_user_meta( 1, $k, (string) $efb_e2e_rest[1] );
		}
		efb_e2e_out( array( 'value' => get_user_meta( 1, $k, true ), 'exists' => metadata_exists( 'user', 1, $k ) ) );
		break;

	default:
		efb_e2e_out( array( 'error' => 'unknown command ' . $efb_e2e_cmd ) );
}
