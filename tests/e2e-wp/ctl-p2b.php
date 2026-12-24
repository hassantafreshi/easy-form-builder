<?php
/**
 * Site control for the phase-2 builder scenarios (tests/e2e-wp/scenario-p2-builder.js):
 *
 *   wp eval-file tests/e2e-wp/ctl-p2b.php <command> [args]
 *
 *   fav-on               Pro (with a placeholder activation code for this host), the add-on AdnFAV (My fields) on
 *   fav-off              AdnFAV off (the add-on's files stay)
 *   fav-items            what My fields holds (the option emsfb_favorite_fields)
 *   fav-clear            empties My fields
 *   fav-clean <json>     Favorite_Fields_Efb::clean() of {"rows":[...],"rules":[...]} (what a save would keep)
 *   page2 <f1> <f2> [block] [classic]  a page with two forms
 *   theme <slug>         switch_theme() to a theme already installed (the theme matrix)
 *   setting <key> [json] read (or write, through set_setting_Emsfb) one site setting
 *
 * Every command prints one JSON document on its last line. Local test site only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run through WP-CLI\n" );
	exit( 1 );
}
require_once __DIR__ . '/site-keep.php'; // QA r20 T4: a settings write here leaves the row's e-mail, edit_by and date as they are
efb_e2e_site_row_hold();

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
		// Pro needs an activation code for this host (is_efb_pro() drops a Pro plan without one); a test placeholder.
		$code = md5( (string) wp_parse_url( get_option( 'siteurl' ), PHP_URL_HOST ) ) . '@E2EP2BPLACEHOLDER';
		$s    = get_setting_Emsfb( 'decoded' );
		if ( is_object( $s ) ) {
			if ( $on ) { $s->package_type = 1; $s->activeCode = $code; }
			// Off: the placeholder code goes too (a Settings save checks the stored code and would refuse it).
			if ( ! $on && isset( $s->activeCode ) && substr( (string) $s->activeCode, -18 ) === '@E2EP2BPLACEHOLDER' ) { $s->activeCode = ''; }
			$s->AdnFAV = $on;
			\efbFunction::set_setting_Emsfb( $s );
		}
		if ( $on ) {
			update_option( 'emsfb_pro', 1 );
			update_option( 'emsfb_pro_activeCode', $code );
			update_option( 'emsfb_addon_AdnFAV', 1 );
		} else {
			delete_option( 'emsfb_addon_AdnFAV' );
			if ( substr( (string) get_option( 'emsfb_pro_activeCode', '' ), -18 ) === '@E2EP2BPLACEHOLDER' ) { delete_option( 'emsfb_pro_activeCode' ); }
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

	case 'page2':
		// A page with two forms (shortcodes, or the block with "block"); args: <fid1> <fid2> [block] [classic].
		$a = isset( $p2b_rest[0] ) ? (int) $p2b_rest[0] : 0;
		$b = isset( $p2b_rest[1] ) ? (int) $p2b_rest[1] : 0;
		$blk = in_array( 'block', $p2b_rest, true );
		$one = function ( $id ) use ( $blk ) {
			return $blk ? '<!-- wp:easy-form-builder/form {"formId":"' . $id . '"} /-->' : '<!-- wp:shortcode -->[EMS_Form_Builder id=' . $id . ']<!-- /wp:shortcode -->';
		};
		// "classic": the content as the classic editor stores it (no block comments; wpautop runs on it).
		$content = in_array( 'classic', $p2b_rest, true ) ? "Intro text.\n\n[EMS_Form_Builder id=$a]\n\nBetween.\n\n[EMS_Form_Builder id=$b]" : $one( $a ) . "\n" . $one( $b );
		$pid = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'EFB p2b two forms', 'post_content' => $content, 'meta_input' => array( '_efb_e2e' => 1 ) ) );
		efb_p2b_out( array( 'id' => $pid, 'url' => get_permalink( $pid ) ) );
		break;

	case 'theme':
		// Activates a theme (its slug); prints the active one. Only themes already in wp-content/themes.
		if ( isset( $p2b_rest[0] ) && wp_get_theme( $p2b_rest[0] )->exists() ) switch_theme( $p2b_rest[0] );
		efb_p2b_out( array( 'theme' => get_stylesheet() ) );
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

	case 'img':
		// A 320x200 picture in uploads/efb-e2e/ (a sky-to-hill gradient) for the step background tests; prints its URL.
		$up = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'efb-e2e';
		wp_mkdir_p( $dir );
		$file = $dir . '/p2b-hill.png';
		if ( function_exists( 'imagecreatetruecolor' ) ) {
			$im = imagecreatetruecolor( 320, 200 );
			for ( $y = 0; $y < 200; $y++ ) { $c = imagecolorallocate( $im, 60 + (int) ( $y * 0.5 ), 120 + (int) ( $y * 0.4 ), 200 - (int) ( $y * 0.6 ) ); imageline( $im, 0, $y, 319, $y, $c ); }
			imagefilledellipse( $im, 220, 230, 360, 160, imagecolorallocate( $im, 40, 110, 50 ) );
			imagepng( $im, $file );
			imagedestroy( $im );
		} else {
			file_put_contents( $file, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) );
		}
		efb_p2b_out( array( 'url' => trailingslashit( $up['baseurl'] ) . 'efb-e2e/p2b-hill.png', 'file' => $file ) );
		break;

	case 'usermeta':
		// The admin's high-contrast choice (user 1); "del" removes it.
		if ( isset( $p2b_rest[0] ) && 'del' === $p2b_rest[0] ) delete_user_meta( 1, 'efb_admin_hc' );
		efb_p2b_out( array( 'efb_admin_hc' => get_user_meta( 1, 'efb_admin_hc', true ) ) );
		break;

	default:
		efb_p2b_out( array( 'error' => 'unknown command' ) );
}
