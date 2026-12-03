<?php
/**
 * Site control for the phase-2 builder scenarios (tests/e2e-wp/scenario-p2-builder.js):
 *
 *   wp eval-file tests/e2e-wp/ctl-p2b.php <command> [args]
 *
 *   fav-on               Pro, the add-on AdnFAV (My fields) on
 *   fav-off              AdnFAV off (the add-on's files stay)
 *   fav-items            what My fields holds (the option emsfb_favorite_fields)
 *   fav-clear            empties My fields
 *   fav-clean <json>     Favorite_Fields_Efb::clean() of {"rows":[...],"rules":[...]} (what a save would keep)
 *   revs <fid>           the versions of a form: id, source, note
 *   setting <key> [json] read (or write, through set_setting_Emsfb) one site setting
 *
 * Every command prints one JSON document on its last line. Local test site only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run through WP-CLI\n" );
	exit( 1 );
}

$p2b_args = isset( $args ) && is_array( $args ) ? array_values( $args ) : array();
$p2b_cmd  = isset( $p2b_args[0] ) ? $p2b_args[0] : 'state';
$p2b_rest = array_slice( $p2b_args, 1 );

function efb_p2b_out( $d ) {
	echo "\n" . wp_json_encode( $d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR ) . "\n";
	exit( 0 );
}

switch ( $p2b_cmd ) {
	case 'fav-on':
	case 'fav-off':
		$on = 'fav-on' === $p2b_cmd ? 1 : 0;
		$s  = get_setting_Emsfb( 'decoded' );
		if ( is_object( $s ) ) {
			if ( $on ) $s->package_type = 1;
			$s->AdnFAV = $on;
			\efbFunction::set_setting_Emsfb( $s );
		}
		if ( $on ) {
			update_option( 'emsfb_pro', 1 );
			update_option( 'emsfb_addon_AdnFAV', 1 );
		} else {
			delete_option( 'emsfb_addon_AdnFAV' );
		}
		efb_p2b_out( array( 'on' => $on, 'files' => is_readable( EMSFB_PLUGIN_DIRECTORY . '/vendor/favorite-fields/routes-efb.php' ) ) );
		break;

	case 'fav-items':
		$v = get_option( 'emsfb_favorite_fields', array() );
		efb_p2b_out( array( 'items' => is_array( $v ) ? $v : array(), 'autoload' => wp_load_alloptions() && array_key_exists( 'emsfb_favorite_fields', wp_load_alloptions() ) ) );
		break;

	case 'fav-clear':
		delete_option( 'emsfb_favorite_fields' );
		efb_p2b_out( array( 'ok' => true ) );
		break;

	case 'fav-clean':
		if ( ! class_exists( '\Emsfb\Favorite_Fields_Efb' ) ) {
			require_once EMSFB_PLUGIN_DIRECTORY . '/vendor/favorite-fields/favorite-fields-phrases-efb.php';
			require_once EMSFB_PLUGIN_DIRECTORY . '/vendor/favorite-fields/class-Emsfb-favorite-fields.php';
		}
		$in = json_decode( isset( $p2b_rest[0] ) ? $p2b_rest[0] : '{}', true );
		$in = is_array( $in ) ? $in : array();
		$r  = \Emsfb\Favorite_Fields_Efb::clean( isset( $in['rows'] ) && is_array( $in['rows'] ) ? $in['rows'] : array(), isset( $in['rules'] ) && is_array( $in['rules'] ) ? $in['rules'] : array() );
		efb_p2b_out( is_array( $r ) ? array( 'rows' => $r[0], 'rules' => $r[1] ) : array( 'error' => $r ) );
		break;

	case 'revs':
		global $wpdb;
		$fid = isset( $p2b_rest[0] ) ? (int) $p2b_rest[0] : 0;
		$t   = $wpdb->prefix . 'emsfb_form_revisions';
		$cols = $wpdb->get_col( "SHOW COLUMNS FROM `$t`" ); // phpcs:ignore WordPress.DB
		$want = array_values( array_intersect( array( 'id', 'rev_id', 'form_id', 'source', 'note', 'created_at' ), (array) $cols ) );
		$rows = $want ? $wpdb->get_results( $wpdb->prepare( 'SELECT `' . implode( '`,`', $want ) . "` FROM `$t` WHERE form_id = %d ORDER BY 1 DESC LIMIT 20", $fid ), ARRAY_A ) : array(); // phpcs:ignore WordPress.DB
		efb_p2b_out( array( 'cols' => $cols, 'rows' => $rows ) );
		break;

	case 'setting':
		$k = isset( $p2b_rest[0] ) ? (string) $p2b_rest[0] : '';
		$s = get_setting_Emsfb( 'decoded' );
		if ( isset( $p2b_rest[1] ) && is_object( $s ) ) {
			$s->$k = json_decode( $p2b_rest[1] );
			\efbFunction::set_setting_Emsfb( $s );
			$s = get_setting_Emsfb( 'decoded' );
		}
		efb_p2b_out( array( $k => is_object( $s ) && isset( $s->$k ) ? $s->$k : null ) );
		break;

	default:
		efb_p2b_out( array( 'error' => 'unknown command' ) );
}
