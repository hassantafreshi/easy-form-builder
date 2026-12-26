<?php
/**
 * P2 review 2 S4: a form from before 4.4.0 whose older Stripe/PayPal subscription field was replaced by hand with a
 * new gateway field kept row 0 paymentmethod (day|week|month|year). The versions before charged such a form once; the recurring
 * payments of PAY00 §26 would read the leftover and turn it into a subscription (or stop it taking payments).
 *
 * Once per site (option LOG), before such a form can take a payment: each form with a new gateway field (row 0 getway
 * = the type of one of its fields, not an older type) and a recurring paymentmethod that was not set with the recurring
 * settings (no pay_recur_count / pay_trial_days / pay_setup_fee key, no subscription payment, not a form the older-field
 * move made recurring) keeps taking one-time payments: paymentmethod 'charge', the old value in pay_recur_was. The form
 * text first goes to a non-autoloaded backup (BAK<id>, with the version and date; never overwritten). The owner sees
 * the forms on the plugin's screens, with "Make it a subscription" (one click, puts the interval back) and "Keep
 * one-time payments". A second run changes nothing (the flag, and a changed form no longer matches).
 */
namespace Emsfb\Payments;

defined( 'ABSPATH' ) || exit;

class Recur_Leftover {

	const LOG = 'emsfb_pay_recur_leftover';
	const BAK = 'emsfb_pay_recur_bak_';

	public static function register() {
		if ( ! function_exists( 'add_action' ) ) return;
		// init, not admin_init: an automatic update is followed by a visitor as often as by the owner.
		add_action( 'init', array( __CLASS__, 'maybe_run' ), 20 );
		add_action( 'admin_post_efb_pay_recur_leftover', array( __CLASS__, 'action' ) );
	}

	public static function maybe_run() {
		if ( get_option( self::LOG, null ) !== null ) return;
		if ( function_exists( 'get_transient' ) && get_transient( self::LOG . '_lock' ) ) return;
		if ( function_exists( 'set_transient' ) ) set_transient( self::LOG . '_lock', 1, 300 );
		self::run();
	}

	/** The scan (idempotent). Returns the ids it changed now. */
	public static function run() {
		global $wpdb;
		$log = self::log();
		$done = array();
		$moved = class_exists( __NAMESPACE__ . '\\Legacy_Migration' ) ? Legacy_Migration::moved_ids() : array();
		$t = $wpdb->prefix . 'emsfb_form';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$list = $wpdb->get_results( $wpdb->prepare( "SELECT form_id, form_name, form_structer FROM `{$t}` WHERE form_structer LIKE %s ORDER BY form_id ASC", '%' . $wpdb->esc_like( 'paymentmethod' ) . '%' ), ARRAY_A );
		foreach ( (array) $list as $f ) {
			$id = (int) $f['form_id'];
			if ( isset( $log['forms'][ $id ] ) || in_array( $id, $moved, true ) ) continue;
			$rows = Legacy_Migration::read_form( $id );
			$rows = $rows ? $rows['rows'] : null;
			$iv = is_array( $rows ) ? self::leftover( $rows ) : '';
			if ( $iv === '' || self::has_subscriptions( $id ) ) continue;
			$raw = (string) $f['form_structer'];
			$name = self::BAK . $id;
			if ( get_option( $name, null ) === null ) {
				add_option( $name, array( 'raw' => $raw, 'sha' => hash( 'sha256', $raw ), 'version' => defined( 'EMSFB_PLUGIN_VERSION' ) ? EMSFB_PLUGIN_VERSION : '', 'at' => gmdate( 'Y-m-d H:i:s' ) ), '', 'no' );
			}
			$bak = get_option( $name, null );
			if ( ! is_array( $bak ) || ! isset( $bak['raw'] ) ) continue; // no backup, no change
			$rows[0]['paymentmethod'] = 'charge';
			$rows[0]['pay_recur_was'] = $iv;
			if ( ! self::write( $id, $rows, $raw ) ) continue;
			$log['forms'][ $id ] = array( 'was' => $iv, 'name' => wp_strip_all_tags( str_replace( '@efb@dq#', '"', (string) $f['form_name'] ) ), 'at' => gmdate( 'Y-m-d H:i:s' ), 'state' => 'charge' );
			$done[] = $id;
		}
		$log['ran'] = gmdate( 'Y-m-d H:i:s' );
		update_option( self::LOG, $log, true ); // autoloaded: maybe_run() reads it on every request
		return $done;
	}

	/** The leftover interval of a form's rows, or '' (one-time, set with the recurring settings, or an older field). */
	public static function leftover( array $rows ) {
		$f0 = isset( $rows[0] ) && is_array( $rows[0] ) ? $rows[0] : array();
		$iv = isset( $f0['paymentmethod'] ) && is_string( $f0['paymentmethod'] ) ? $f0['paymentmethod'] : '';
		if ( ! in_array( $iv, Field::INTERVALS, true ) ) return '';
		foreach ( array( 'pay_recur_count', 'pay_trial_days', 'pay_setup_fee', 'pay_recur_coupon' ) as $k ) if ( isset( $f0[ $k ] ) && (string) $f0[ $k ] !== '' ) return '';
		$gw = isset( $f0['getway'] ) && is_string( $f0['getway'] ) ? $f0['getway'] : '';
		if ( $gw === '' || in_array( $gw, Legacy_Migration::TYPES, true ) ) return '';
		$has = false;
		foreach ( $rows as $i => $r ) {
			if ( ! $i || ! is_array( $r ) || ! isset( $r['type'] ) ) continue;
			if ( in_array( $r['type'], Legacy_Migration::TYPES, true ) ) return '';
			if ( $r['type'] === $gw ) $has = true;
		}
		return $has ? $iv : '';
	}

	private static function has_subscriptions( $id ) {
		global $wpdb;
		if ( ! Store::ready() ) return false;
		$t = Store::table( 'emsfb_pmt_' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE form_id = %d AND kind = 'subscription'", (int) $id ) ) > 0;
	}

	/** form_structer only if it is still $expect (no lost update), then the save hooks (form versions). */
	private static function write( $id, array $rows, $expect, $note = 'One-time payments kept (leftover recurring setting)' ) {
		global $wpdb;
		$json = wp_json_encode( $rows, JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $json ) ) return false;
		$raw = str_replace( '"', '\\"', $json );
		$n = $wpdb->update( $wpdb->prefix . 'emsfb_form', array( 'form_structer' => $raw ), array( 'form_id' => (int) $id, 'form_structer' => $expect ) );
		$f = Legacy_Migration::read_form( $id );
		if ( ! $n || ! $f || $f['raw'] !== $raw ) return false;
		if ( function_exists( 'do_action' ) ) do_action( 'efb_form_saved', (int) $id, $rows, array( 'form_id' => (int) $id, 'source' => 'api', 'user_id' => 0, 'rev_note' => $note ) );
		return true;
	}

	public static function log() {
		$v = get_option( self::LOG, array() );
		$v = is_array( $v ) ? $v : array();
		if ( ! isset( $v['forms'] ) || ! is_array( $v['forms'] ) ) $v['forms'] = array();
		return $v;
	}

	/** The forms still waiting for the owner's choice. */
	public static function pending() {
		$l = self::log();
		return empty( $l['dismissed'] ) ? array_filter( $l['forms'], function ( $e ) { return isset( $e['state'] ) && $e['state'] === 'charge'; } ) : array();
	}

	/**
	 * "Make it a subscription": the interval back on row 0 when the form still takes one-time payments with the leftover
	 * mark (the owner may have changed it since). Returns ok|changed|no_form.
	 */
	public static function restore( $id ) {
		$l = self::log();
		$f = Legacy_Migration::read_form( $id );
		if ( ! $f || ! is_array( $f['rows'] ) || ! isset( $l['forms'][ $id ] ) ) return 'no_form';
		if ( ( $l['forms'][ $id ]['state'] ?? '' ) === 'restored' ) return 'ok'; // a second click
		$rows = $f['rows'];
		$was = isset( $rows[0]['pay_recur_was'] ) ? (string) $rows[0]['pay_recur_was'] : '';
		$ok = $was !== '' && in_array( $was, Field::INTERVALS, true ) && ( $rows[0]['paymentmethod'] ?? '' ) === 'charge';
		if ( $ok ) {
			$rows[0]['paymentmethod'] = $was;
			unset( $rows[0]['pay_recur_was'] );
			$ok = self::write( $id, $rows, $f['raw'], 'Subscription turned on (leftover recurring setting)' );
		}
		$l['forms'][ $id ]['state'] = $ok ? 'restored' : 'changed';
		update_option( self::LOG, $l, true );
		return $ok ? 'ok' : 'changed';
	}

	/** admin-post: restore one form, or keep them all one-time (the box is not shown again). */
	public static function action() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'efb_pay_recur_leftover' ) ) wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'easy-form-builder' ), 403 );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
		$id = isset( $_POST['form'] ) ? absint( $_POST['form'] ) : 0;
		$r = 'kept';
		if ( $id ) {
			$r = self::restore( $id );
		} else {
			$l = self::log();
			$l['dismissed'] = gmdate( 'Y-m-d H:i:s' );
			update_option( self::LOG, $l, true );
		}
		wp_safe_redirect( add_query_arg( 'efb_recur', $r, wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=Emsfb' ) ) );
		exit;
	}

	/**
	 * The notice on the plugin's screens (notice manager), while forms wait for the owner's choice; on Payments it is
	 * printed in the page itself ($inline), so it is never hidden behind another notice there.
	 */
	public static function notice( $inline = false ) {
		if ( ! current_user_can( 'manage_options' ) ) return;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the screen
		if ( ! $inline && isset( $_GET['page'] ) && $_GET['page'] === Admin::SLUG ) return;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the message after the redirect
		$r = isset( $_GET['efb_recur'] ) ? sanitize_key( wp_unslash( $_GET['efb_recur'] ) ) : '';
		if ( $r === 'ok' ) echo '<div class="notice notice-success efb-notice" role="status"><p>' . esc_html__( 'The form is a subscription now. Check its recurring settings in the form\'s payment settings.', 'easy-form-builder' ) . '</p></div>';
		if ( $r === 'changed' ) echo '<div class="notice notice-warning efb-notice"><p>' . esc_html__( 'The form was changed since, so nothing was changed now. Turn on recurring payments in the form\'s payment settings.', 'easy-form-builder' ) . '</p></div>';
		$forms = self::pending();
		if ( ! $forms ) return;
		$n = count( $forms );
		$nonce = function_exists( 'wp_nonce_field' ) ? wp_nonce_field( 'efb_pay_recur_leftover', '_wpnonce', true, false ) : '';
		$post = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">' . $nonce . '<input type="hidden" name="action" value="efb_pay_recur_leftover">';
		echo '<div class="notice notice-warning ' . ( $inline ? 'inline ' : '' ) . 'efb-notice efb-pay-recur-left"><p><strong>'
			/* translators: %s: number of forms */
			. esc_html( sprintf( _n( '%s payment form still charges once', '%s payment forms still charge once', $n, 'easy-form-builder' ), number_format_i18n( $n ) ) ) . '</strong></p><p>'
			. esc_html__( 'These forms kept a repeat setting from an older payment field. Versions of Easy Form Builder before 4.4.0 charged them once, so they still charge once and nothing changed for your visitors. If a form should be a subscription, turn it on here.', 'easy-form-builder' ) . '</p><ul class="efb-pay-moved">';
		foreach ( $forms as $id => $e ) {
			$label = Subscriptions::interval_label( (string) $e['was'] );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $post is built from escaped parts (esc_url, the nonce field)
			echo '<li><a href="' . esc_url( admin_url( 'admin.php?page=Emsfb&state=edit-form&id=' . (int) $id ) ) . '"><bdi>' . esc_html( $e['name'] !== '' ? $e['name'] : __( 'Form', 'easy-form-builder' ) ) . '</bdi> <bdi>(#' . (int) $id . ')</bdi></a> ' . $post . '<input type="hidden" name="form" value="' . (int) $id . '"> <button class="button button-small" style="min-height:32px">'
				/* translators: %s: how often, e.g. "every month" */
				. esc_html( sprintf( __( 'Make it a subscription (%s)', 'easy-form-builder' ), $label ) ) . '</button></form></li>';
		}
		// A form cannot sit in a <p> (the parser would close the paragraph); 44 px buttons on a phone.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $post is built from escaped parts (esc_url, the nonce field)
		echo '</ul><div class="efb-pay-recur-keep" style="margin:.5em 0 1em">' . $post . '<button class="button" style="min-height:32px">' . esc_html__( 'Keep one-time payments', 'easy-form-builder' ) . '</button></form></div>'
			. '<style>@media (max-width:782px){.efb-pay-recur-left .button{min-height:44px!important}}</style></div>';
	}
}
