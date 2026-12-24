<?php
/**
 * Site control for the F22 scenario (tests/e2e-wp/scenario-acl.js, the Access List add-on AdnACL):
 *
 *   wp eval-file tests/e2e-wp/ctl-acl.php <command> [args]
 *
 *   mu                         copy mu-plugins/efb-e2e-acl.php (fake webhook, fake Google Sheets API) into mu-plugins
 *   on                         Pro, the add-ons AdnACL and AdnGoS on, a stand-in Google connection "e2e-conn" (no key:
 *                              its token is put in the add-on's cache, so nothing is signed or sent to Google)
 *   off                        AdnACL off (the add-on's files stay)
 *   cfg <fid> <json>           Acl_Store::save() (what the wizard sends); prints the public settings or the error
 *   list <fid> <base64 csv>    the built-in list (save_src)
 *   secret <fid>               a new webhook secret (printed only as its last 4 characters)
 *   refresh <fid>              read the sheet now
 *   test-row <fid> <json>      the wizard's "Test with one row"
 *   members <json>             the fake webhook's members (identifier => answer)
 *   hook-mode <ok|down|bad|slow500>
 *   hook-log [clear]           what the fake webhook received (keys only)
 *   sheet-rows <json>          the rows of the fake sheet tab "Members" (first row = header)
 *   sheet-reads [clear]        how many requests reached the fake Sheets API
 *   logs <fid>                 the attempt log
 *   rows <fid>                 raw rows of the cache table (to check that no clear password is kept)
 *   reset <fid>                forget the counters of the form (tries, failures, once per row) and the unlock limit
 *   age <fid> <seconds>        make the cache older (stats.at - seconds), for the background refresh
 *   cron                       run due WP-Cron events now (efb_acl_refresh)
 *
 * Every command prints one JSON document on its last line. Local test site only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run through WP-CLI\n" );
	exit( 1 );
}
require_once __DIR__ . '/site-keep.php'; // QA r20 T4: a settings write here leaves the row's e-mail, edit_by and date as they are
efb_e2e_site_row_hold();

$acl_args = isset( $args ) && is_array( $args ) ? array_values( $args ) : array();
$acl_cmd  = isset( $acl_args[0] ) ? $acl_args[0] : 'state';
$acl_rest = array_slice( $acl_args, 1 );

function efb_acl_out( $d ) {
	echo "\n" . wp_json_encode( $d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR ) . "\n";
	exit( 0 );
}

$fid = isset( $acl_rest[0] ) ? (int) $acl_rest[0] : 0;
switch ( $acl_cmd ) {
	case 'mu':
		$dst = WPMU_PLUGIN_DIR . '/efb-e2e-acl.php';
		if ( ! is_dir( WPMU_PLUGIN_DIR ) ) wp_mkdir_p( WPMU_PLUGIN_DIR );
		$src  = dirname( __FILE__ ) . '/mu-plugins/efb-e2e-acl.php';
		$same = is_readable( $dst ) && md5_file( $dst ) === md5_file( $src );
		$ok   = $same || copy( $src, $dst );
		if ( ! $same ) sleep( 3 );
		efb_acl_out( array( 'copied' => $ok, 'changed' => ! $same ) );
		break;

	case 'on':
		// TEST SET-UP ONLY: Pro (emsfb_pro = 1) with a stand-in activation code for this host, so the ACL / Google
		// Sheets screens open without the licence server (see ctl.php `plan`). Since Q58 (P2 close-ux) Pro without
		// any code becomes Free Plus on the next settings write, which turned the Access List off (P2 final2).
		if ( '' === trim( (string) get_option( 'emsfb_pro_activeCode', '' ) ) ) {
			update_option( 'emsfb_pro_activeCode', md5( (string) wp_parse_url( get_option( 'siteurl' ), PHP_URL_HOST ) ) . '@E2EPLANPLACEHOLDER' );
		}
		update_option( 'emsfb_pro', 1 );
		$s = get_setting_Emsfb( 'decoded' );
		if ( is_object( $s ) ) {
			$s->package_type = 1;
			$s->AdnACL = 1;
			$s->AdnGoS = 1;
			\efbFunction::set_setting_Emsfb( $s );
		}
		update_option( 'emsfb_pro', 1 );
		update_option( 'emsfb_addon_AdnACL', 1 );
		update_option( 'emsfb_addon_AdnGoS', 1 );
		$gs = get_option( 'emsfb_googlesheet_settings', array() );
		$gs = is_array( $gs ) ? $gs : array();
		$gs['connections'] = isset( $gs['connections'] ) && is_array( $gs['connections'] ) ? $gs['connections'] : array();
		// A stand-in connection: the private key is a placeholder, never used (the token below is in the cache).
		$gs['connections']['e2e-conn'] = array( 'id' => 'e2e-conn', 'label' => 'E2E test account', 'client_email' => 'e2e@example.test', 'private_key' => 'e2e-placeholder-not-a-key', 'project_id' => 'e2e', 'added_at' => current_time( 'mysql' ), 'last_test' => null );
		update_option( 'emsfb_googlesheet_settings', $gs );
		set_transient( 'emsfb_gs_token_' . md5( 'e2e-conn' ), 'e2e-fake-token', DAY_IN_SECONDS );
		efb_acl_out( array( 'emsfb_pro' => (int) get_option( 'emsfb_pro' ), 'acl' => class_exists( '\Emsfb\Access_List_Efb' ) ) );
		break;

	case 'off':
		$s = get_setting_Emsfb( 'decoded' );
		if ( is_object( $s ) ) { $s->AdnACL = 0; \efbFunction::set_setting_Emsfb( $s ); }
		delete_option( 'emsfb_addon_AdnACL' );
		efb_acl_out( array( 'ok' => true ) );
		break;

	case 'cfg':
		$in = json_decode( isset( $acl_rest[1] ) ? $acl_rest[1] : '{}', true );
		$r  = \Emsfb\Acl_Store::save( $fid, is_array( $in ) ? $in : array() );
		efb_acl_out( is_wp_error( $r ) ? array( 'error' => $r->get_error_message() ) : \Emsfb\Acl_Store::public_cfg( $fid ) );
		break;

	case 'list':
		$r = \Emsfb\Acl_Store::save_src( $fid, base64_decode( isset( $acl_rest[1] ) ? $acl_rest[1] : '' ) );
		efb_acl_out( $r );
		break;

	case 'secret':
		$s = \Emsfb\Acl_Store::new_secret( $fid );
		efb_acl_out( is_wp_error( $s ) ? array( 'error' => $s->get_error_message() ) : array( 'tail' => substr( $s, -4 ) ) );
		break;

	case 'refresh':
		efb_acl_out( \Emsfb\Acl_Store::refresh( $fid ) );
		break;

	case 'test-row':
		$in = json_decode( isset( $acl_rest[1] ) ? $acl_rest[1] : '{}', true );
		efb_acl_out( \Emsfb\Acl_Provider::test_row( $fid, is_array( $in ) ? $in : array() ) );
		break;

	case 'members':
		$m = json_decode( isset( $acl_rest[0] ) ? $acl_rest[0] : '{}', true );
		update_option( 'efb_e2e_acl_members', is_array( $m ) ? $m : array(), false );
		efb_acl_out( array( 'ok' => true, 'n' => is_array( $m ) ? count( $m ) : 0 ) );
		break;

	case 'hook-mode':
		update_option( 'efb_e2e_acl_hook_mode', isset( $acl_rest[0] ) ? $acl_rest[0] : 'ok', false );
		efb_acl_out( array( 'mode' => get_option( 'efb_e2e_acl_hook_mode' ) ) );
		break;

	case 'hook-log':
		if ( isset( $acl_rest[0] ) && 'clear' === $acl_rest[0] ) delete_option( 'efb_e2e_acl_hook_log' );
		efb_acl_out( get_option( 'efb_e2e_acl_hook_log', array() ) );
		break;

	case 'sheet-rows':
		$rows = json_decode( isset( $acl_rest[0] ) ? $acl_rest[0] : '[]', true );
		update_option( 'efb_e2e_acl_sheet_rows', is_array( $rows ) ? $rows : array(), false );
		efb_acl_out( array( 'ok' => true, 'n' => is_array( $rows ) ? count( $rows ) : 0 ) );
		break;

	case 'sheet-reads':
		if ( isset( $acl_rest[0] ) && 'clear' === $acl_rest[0] ) update_option( 'efb_e2e_acl_sheet_reads', 0, false );
		efb_acl_out( array( 'reads' => (int) get_option( 'efb_e2e_acl_sheet_reads', 0 ) ) );
		break;

	case 'logs':
		efb_acl_out( \Emsfb\Acl_Store::logs( $fid, 40 ) );
		break;

	case 'rows':
		global $wpdb;
		efb_acl_out( $wpdb->get_results( $wpdb->prepare( 'SELECT gen, k, data FROM `' . $wpdb->prefix . 'emsfb_acl_row_` WHERE fid = %d ORDER BY id', $fid ), ARRAY_A ) );
		break;

	case 'reset':
		$n = class_exists( '\Emsfb\Rate_Limit' ) ? \Emsfb\Rate_Limit::reset_scopes( array( 'aq:' . $fid, 'ai:' . $fid, 'la:' . $fid, 'acx' ) ) : 0;
		efb_acl_out( array( 'removed' => $n ) );
		break;

	case 'age':
		$c = get_option( 'emsfb_acl_form_' . $fid, array() );
		if ( is_array( $c ) && isset( $c['stats']['at'] ) ) { $c['stats']['at'] = (int) $c['stats']['at'] - ( isset( $acl_rest[1] ) ? (int) $acl_rest[1] : 3600 ); update_option( 'emsfb_acl_form_' . $fid, $c, false ); }
		efb_acl_out( array( 'at' => isset( $c['stats']['at'] ) ? $c['stats']['at'] : null, 'scheduled' => (bool) wp_next_scheduled( 'efb_acl_refresh', array( $fid ) ) ) );
		break;

	case 'cron':
		$crons = _get_cron_array();
		$ran   = 0;
		foreach ( (array) $crons as $ts => $hooks ) {
			if ( ! isset( $hooks['efb_acl_refresh'] ) ) continue;
			foreach ( $hooks['efb_acl_refresh'] as $sig => $ev ) {
				wp_unschedule_event( $ts, 'efb_acl_refresh', $ev['args'] );
				do_action_ref_array( 'efb_acl_refresh', $ev['args'] );
				$ran++;
			}
		}
		efb_acl_out( array( 'ran' => $ran ) );
		break;

	default:
		efb_acl_out( array( 'error' => 'unknown command ' . $acl_cmd ) );
}
