<?php
/**
 * PAY00 §25 (phase 2, P2-PAY-A): Payments → "Discount codes" (list, add, edit, delete; Pro) and the
 * payments CSV download with the list's current filters (Free Plus).
 *
 * Every action: nonce + capability Emsfb_payments (administrators; manage_options as fallback), like Admin.
 */
namespace Emsfb\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Coupons {

	const SAVE = 'efb_pay_coupon_save';
	const DELETE = 'efb_pay_coupon_delete';

	public static function register() {
		add_action( 'admin_post_' . self::SAVE, array( __CLASS__, 'save' ) );
		add_action( 'admin_post_' . self::DELETE, array( __CLASS__, 'delete' ) );
		add_action( 'admin_post_' . Export::ACTION, array( '\Emsfb\Payments\Export', 'download' ) );
	}

	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => Admin::SLUG, 'tab' => 'coupons' ), $args ), admin_url( 'admin.php' ) );
	}

	/** The currencies to offer: the registered gateways' own, else a common list. */
	public static function currencies() {
		$out = array();
		foreach ( Registry::all() as $g ) {
			$sup = array_merge( ( new Gateway_Defaults() )->supports(), (array) $g->supports() );
			foreach ( (array) $sup['currencies'] as $c ) {
				$c = Currency::code( $c );
				if ( $c !== '' ) $out[ $c ] = true;
			}
		}
		if ( ! $out ) foreach ( array( 'EUR', 'USD', 'GBP', 'CHF', 'SEK', 'NOK', 'DKK', 'PLN', 'AUD', 'CAD', 'JPY', 'AED', 'SAR', 'IRR', 'IDR', 'THB' ) as $c ) $out[ $c ] = true;
		$out = array_keys( $out );
		sort( $out );
		return $out;
	}

	/** The payment forms (id => name) for the "Only on these forms" list. */
	private static function forms() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table, read once on this screen
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT form_id, form_name FROM %i WHERE form_type = %s ORDER BY form_id DESC LIMIT 200', $wpdb->prefix . 'emsfb_form', 'payment' ), ARRAY_A );
		$out = array();
		foreach ( (array) $rows as $r ) $out[ (int) $r['form_id'] ] = wp_strip_all_tags( str_replace( '@efb@dq#', '"', (string) $r['form_name'] ) );
		return $out;
	}

	public static function error_text( $key ) {
		$l = array(
			'code'    => __( 'Enter a code of 1 to 40 characters: letters A to Z, digits, - or _.', 'easy-form-builder' ),
			'exists'  => __( 'Another discount code already uses this code. Choose a different one.', 'easy-form-builder' ),
			'percent' => __( 'Enter a percentage between 0.01 and 100.', 'easy-form-builder' ),
			'amounts' => __( 'Enter at least one amount, with its currency.', 'easy-form-builder' ),
			'starts'  => __( 'The first day is not a valid date.', 'easy-form-builder' ),
			'ends'    => __( 'The last day must be a valid date on or after the first day.', 'easy-form-builder' ),
			'missing' => __( 'This discount code no longer exists.', 'easy-form-builder' ),
			'code_used' => __( 'This code was already used or is waiting for a payment, so it cannot be renamed. Add a new code instead.', 'easy-form-builder' ),
			'plan'    => __( 'Discount codes are part of Pro.', 'easy-form-builder' ),
		);
		return isset( $l[ $key ] ) ? $l[ $key ] : __( 'The discount code could not be saved. Please try again.', 'easy-form-builder' );
	}

	/** "10%" or "€5.00 · $6.00". */
	public static function value_text( array $c ) {
		if ( $c['kind'] !== 'fixed' ) return rtrim( rtrim( number_format( $c['value'] / 100, 2, '.', '' ), '0' ), '.' ) . '%';
		$out = array();
		foreach ( (array) $c['amounts'] as $cur => $m ) $out[] = Money::format( (int) $m, $cur, get_user_locale() );
		return implode( ' · ', $out );
	}

	private static function state( array $c ) {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( ! $c['active'] ) return array( 'secondary', __( 'Off', 'easy-form-builder' ) );
		if ( ! empty( $c['ends_at'] ) && $now > $c['ends_at'] ) return array( 'secondary', __( 'Expired', 'easy-form-builder' ) );
		if ( ! empty( $c['starts_at'] ) && $now < $c['starts_at'] ) return array( 'info', __( 'Not started', 'easy-form-builder' ) );
		if ( $c['max_uses'] > 0 && $c['used'] >= $c['max_uses'] ) return array( 'warning', __( 'Used up', 'easy-form-builder' ) );
		return array( 'success', __( 'Active', 'easy-form-builder' ) );
	}

	/** A stored UTC time as the site's day (Y-m-d), for the date boxes and the list. */
	private static function day( $utc ) {
		if ( empty( $utc ) ) return '';
		$ts = strtotime( $utc . ' UTC' );
		return function_exists( 'wp_date' ) ? wp_date( 'Y-m-d', $ts ) : gmdate( 'Y-m-d', $ts );
	}

	/* --- screen */

	public static function tab() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- screen parameters and the message after a redirect
		$edit = isset( $_GET['coupon'] ) ? sanitize_key( wp_unslash( $_GET['coupon'] ) ) : '';
		$msg = isset( $_GET['efb_cmsg'] ) ? sanitize_key( wp_unslash( $_GET['efb_cmsg'] ) ) : '';
		// phpcs:enable
		$pro = Coupons::plan_ok();
		echo '<section class="efb-pay-coupons" aria-labelledby="efbPayCouponsH">';
		echo '<h2 id="efbPayCouponsH">' . esc_html__( 'Discount codes', 'easy-form-builder' ) . '</h2>';
		if ( $msg === 'saved' ) echo '<div class="efb-notice notice notice-success inline" role="status"><p>' . esc_html__( 'The discount code was saved.', 'easy-form-builder' ) . '</p></div>';
		if ( $msg === 'deleted' ) echo '<div class="efb-notice notice notice-success inline" role="status"><p>' . esc_html__( 'The discount code was deleted.', 'easy-form-builder' ) . '</p></div>';
		if ( $msg === 'open' ) echo '<div class="efb-notice notice notice-error inline" role="alert"><p>' . esc_html__( 'The discount code was not deleted: payments with it are still waiting. Turn it off instead, or delete it once they are done.', 'easy-form-builder' ) . '</p></div>';
		if ( ! $pro ) {
			echo '<div class="efb-notice notice notice-info inline" data-code="pay_coupons_pro"><p>' . esc_html__( 'Discount codes are part of Pro. Codes made before stay listed here; visitors cannot use them on this plan.', 'easy-form-builder' ) . '</p></div>';
		}
		if ( $pro && ( $edit === 'new' || absint( $edit ) > 0 ) ) {
			self::form( $edit === 'new' ? 0 : absint( $edit ) );
			echo '</section>';
			return;
		}
		echo '<p class="description">' . esc_html__( 'Visitors type a code in the payment field to lower the amount. Turn on "Show a discount code box" in the payment field of each form that takes codes. The server checks every code; a use counts once the payment is made and comes back if it fails or is refunded.', 'easy-form-builder' ) . '</p>';
		if ( $pro ) echo '<p><a class="button button-primary" href="' . esc_url( self::url( array( 'coupon' => 'new' ) ) ) . '">' . esc_html__( 'Add a discount code', 'easy-form-builder' ) . '</a></p>';
		$list = Coupons::all();
		if ( ! $list ) {
			echo '<p class="efb-pay-empty" data-code="pay_coupons_none">' . esc_html__( 'No discount codes yet.', 'easy-form-builder' ) . '</p></section>';
			return;
		}
		$forms = self::forms();
		$cols = array( 'code' => __( 'Code', 'easy-form-builder' ), 'value' => __( 'Discount', 'easy-form-builder' ), 'uses' => __( 'Uses', 'easy-form-builder' ), 'dates' => __( 'Valid', 'easy-form-builder' ), 'forms' => __( 'Forms', 'easy-form-builder' ), 'state' => __( 'Status', 'easy-form-builder' ), 'act' => __( 'Actions', 'easy-form-builder' ) );
		echo '<table class="wp-list-table widefat fixed striped table-view-list efb-pay-table efb-cpn-table"><caption class="screen-reader-text">' . esc_html__( 'Discount codes', 'easy-form-builder' ) . '</caption><thead><tr>';
		foreach ( $cols as $k => $h ) echo '<th scope="col" class="manage-column column-' . esc_attr( $k ) . ( $k === 'code' ? ' column-primary' : '' ) . '">' . esc_html( $h ) . '</th>';
		echo '</tr></thead><tbody>';
		$n = wp_create_nonce( self::DELETE );
		foreach ( $list as $c ) {
			$st = self::state( $c );
			/* translators: %1$s: times used, %2$s: the limit */
			$uses = $c['max_uses'] > 0 ? sprintf( __( '%1$s of %2$s', 'easy-form-builder' ), number_format_i18n( $c['used'] ), number_format_i18n( $c['max_uses'] ) ) : number_format_i18n( $c['used'] );
			/* translators: %s: number of payments not finished yet that hold a use of the code */
			if ( $c['held'] > 0 ) $uses .= ' · ' . sprintf( _n( '%s waiting for payment', '%s waiting for payment', $c['held'], 'easy-form-builder' ), number_format_i18n( $c['held'] ) );
			$dates = trim( self::day( $c['starts_at'] ?? '' ) . ' – ' . self::day( $c['ends_at'] ?? '' ), ' –' );
			$fl = array();
			foreach ( array_filter( explode( ',', (string) $c['forms'] ) ) as $f ) $fl[] = isset( $forms[ (int) $f ] ) && $forms[ (int) $f ] !== '' ? $forms[ (int) $f ] . ' (#' . (int) $f . ')' : '#' . (int) $f;
			$cell = array(
				'value' => '<bdi>' . esc_html( self::value_text( $c ) ) . '</bdi>',
				'uses'  => esc_html( $uses ),
				'dates' => $dates !== '' ? '<bdi>' . esc_html( $dates ) . '</bdi>' : esc_html__( 'Always', 'easy-form-builder' ),
				'forms' => $fl ? esc_html( implode( ', ', $fl ) ) : esc_html__( 'Every form', 'easy-form-builder' ),
				'state' => '<span class="efb-pay-badge efb-pay-' . esc_attr( $st[0] ) . '">' . esc_html( $st[1] ) . '</span>',
				'act'   => ( $pro ? '<a class="button button-small" href="' . esc_url( self::url( array( 'coupon' => (int) $c['id'] ) ) ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: the discount code */ __( 'Edit %s', 'easy-form-builder' ), $c['code'] ) ) . '">' . esc_html__( 'Edit', 'easy-form-builder' ) . '</a> ' : '' )
					. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="efb-cpn-del"><input type="hidden" name="action" value="' . esc_attr( self::DELETE ) . '"><input type="hidden" name="id" value="' . (int) $c['id'] . '"><input type="hidden" name="_wpnonce" value="' . esc_attr( $n ) . '">'
					/* translators: %s: the discount code */
					. '<button class="button button-small button-link-delete" data-efb-confirm="' . esc_attr( sprintf( __( 'Delete the discount code %s? Payments made with it keep its name.', 'easy-form-builder' ), $c['code'] ) ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: the discount code */ __( 'Delete %s', 'easy-form-builder' ), $c['code'] ) ) . '">' . esc_html__( 'Delete', 'easy-form-builder' ) . '</button></form>',
			);
			echo '<tr><td class="column-code column-primary" data-colname="' . esc_attr( $cols['code'] ) . '"><code><bdi>' . esc_html( $c['code'] ) . '</bdi></code>' . ( $c['note'] !== '' ? '<br><span class="description">' . esc_html( $c['note'] ) . '</span>' : '' )
				. '<button type="button" class="toggle-row"><span class="screen-reader-text">' . esc_html__( 'Show more details', 'easy-form-builder' ) . '</span></button></td>';
			foreach ( $cell as $k => $v ) echo '<td class="column-' . esc_attr( $k ) . '" data-colname="' . esc_attr( $cols[ $k ] ) . '">' . $v . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each cell escaped above
			echo '</tr>';
		}
		echo '</tbody></table></section>';
		wp_print_inline_script_tag( '(function(){document.querySelectorAll(".efb-cpn-del").forEach(function(f){f.addEventListener("submit",function(e){var b=f.querySelector("[data-efb-confirm]");if(b&&!window.confirm(b.getAttribute("data-efb-confirm")))e.preventDefault();});});})();' );
	}

	/**
	 * One money list (amounts or minimums): currency + amount rows, two empty rows to add more. A string in $vals is what the
	 * owner typed (after a refused save); $bad: the currency of the box to correct, its sentence stands below it.
	 */
	private static function money_rows( $name, $legend, $help, array $vals, array $curs, $bad = null ) {
		$rows = array();
		foreach ( $vals as $cur => $m ) $rows[] = array( (string) $cur, is_string( $m ) ? $m : Money::to_decimal_string( (int) $m, (string) $cur ), $bad === (string) $cur );
		$rows[] = array( '', '' );
		if ( count( $rows ) < 2 ) $rows[] = array( '', '' );
		$hid = 'efbCpn_' . $name . '_help';
		echo '<fieldset class="efb-cpn-money" id="efbCpn_' . esc_attr( $name ) . '" aria-describedby="' . esc_attr( $hid ) . '"><legend>' . esc_html( $legend ) . '</legend><p class="description" id="' . esc_attr( $hid ) . '">' . esc_html( $help ) . '</p>';
		foreach ( $rows as $i => $r ) {
			$cid = 'efbCpn_' . $name . '_c' . $i;
			$vid = 'efbCpn_' . $name . '_v' . $i;
			echo '<div class="efb-cpn-mrow"><label for="' . esc_attr( $cid ) . '">' . esc_html__( 'Currency', 'easy-form-builder' ) . '</label><select id="' . esc_attr( $cid ) . '" name="' . esc_attr( $name ) . '_cur[]"><option value="">—</option>';
			$list = $curs;
			if ( $r[0] !== '' && ! in_array( $r[0], $list, true ) ) $list[] = $r[0];
			foreach ( $list as $c ) echo '<option value="' . esc_attr( $c ) . '"' . selected( $r[0], $c, false ) . '>' . esc_html( $c ) . '</option>';
			echo '</select><label for="' . esc_attr( $vid ) . '">' . esc_html__( 'Amount', 'easy-form-builder' ) . '</label><input type="text" inputmode="decimal" dir="ltr" id="' . esc_attr( $vid ) . '" name="' . esc_attr( $name ) . '_val[]" value="' . esc_attr( $r[1] ) . '" size="10"' . ( empty( $r[2] ) ? '' : ' aria-invalid="true" aria-describedby="efbCpnErr"' ) . '></div>';
			if ( ! empty( $r[2] ) ) echo '<div class="efb-notice notice notice-error inline" role="alert" id="efbCpnErr"><p>' . esc_html( $r[0] === '' ? self::error_text( 'amounts' ) : Money::typed_error( $legend, $r[1], $r[0] ) ) . '</p></div>';
		}
		echo '</fieldset>';
	}

	private static function form( $id ) {
		$c = $id ? Coupons::get( $id ) : null;
		if ( $id && ! $c ) {
			echo '<div class="efb-notice notice notice-error inline"><p>' . esc_html( self::error_text( 'missing' ) ) . '</p></div><p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'All discount codes', 'easy-form-builder' ) . '</a></p>';
			return;
		}
		// The input sent back after a refused save (kept for five minutes, for this user only).
		$back = get_transient( 'efb_cpn_back_' . get_current_user_id() );
		if ( is_array( $back ) && (int) $back['id'] === (int) $id ) {
			delete_transient( 'efb_cpn_back_' . get_current_user_id() );
		} else {
			$back = null;
		}
		$in = $back ? $back['in'] : array();
		$v = function ( $k, $def = '' ) use ( $in ) { return isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? (string) $in[ $k ] : $def; };
		$kind = $v( 'kind', $c ? $c['kind'] : 'percent' );
		$amounts = $back ? ( is_array( $in['amounts'] ?? null ) ? $in['amounts'] : array() ) : ( $c ? $c['amounts'] : array() );
		$mins = $back ? ( is_array( $in['min_amounts'] ?? null ) ? $in['min_amounts'] : array() ) : ( $c ? $c['min_amounts'] : array() );
		$forms_on = array_filter( array_map( 'intval', explode( ',', $v( 'forms', $c ? (string) $c['forms'] : '' ) ) ) );
		$err = $back ? (string) $back['error'] : '';
		$at = $err === 'amount' && isset( $back['at'] ) ? explode( ':', (string) $back['at'] ) + array( '', '' ) : array( '', null );
		echo '<p><a href="' . esc_url( self::url() ) . '">← ' . esc_html__( 'All discount codes', 'easy-form-builder' ) . '</a></p>';
		echo '<h3>' . esc_html( $c ? sprintf( /* translators: %s: the discount code */ __( 'Edit %s', 'easy-form-builder' ), $c['code'] ) : __( 'Add a discount code', 'easy-form-builder' ) ) . '</h3>';
		if ( $err !== '' && $err !== 'amount' ) echo '<div class="efb-notice notice notice-error inline" role="alert" id="efbCpnErr"><p>' . esc_html( self::error_text( $err ) ) . '</p></div>';
		if ( $c ) {
			/* translators: %1$s: times used, %2$s: number of payments not finished yet */
			echo '<p class="description">' . esc_html( sprintf( __( 'Used %1$s times; %2$s payments not finished yet hold a use.', 'easy-form-builder' ), number_format_i18n( $c['used'] ), number_format_i18n( $c['held'] ) ) ) . '</p>';
		}
		$bad = function ( $k ) use ( $err ) { return $err === $k ? ' aria-invalid="true" aria-describedby="efbCpnErr"' : ''; };
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="efb-pay-card efb-cpn-form" novalidate>';
		wp_nonce_field( self::SAVE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::SAVE ) . '"><input type="hidden" name="id" value="' . (int) $id . '">';
		echo '<p><label for="efbCpnCode">' . esc_html__( 'Code', 'easy-form-builder' ) . '</label><br><input type="text" id="efbCpnCode" name="code" maxlength="40" dir="ltr" autocomplete="off" spellcheck="false" class="regular-text efb-cpn-code" required aria-describedby="efbCpnCodeHelp" value="' . esc_attr( $c && ( (int) $c['used'] > 0 || (int) $c['held'] > 0 ) ? $c['code'] : $v( 'code', $c ? $c['code'] : '' ) ) . '"' . ( $c && ( (int) $c['used'] > 0 || (int) $c['held'] > 0 ) ? ' readonly' : '' ) . ( $err === 'code' || $err === 'exists' ? ' aria-invalid="true"' : '' ) . '><br><span class="description" id="efbCpnCodeHelp">' . esc_html( $c && ( (int) $c['used'] > 0 || (int) $c['held'] > 0 ) ? __( 'This code was already used or is waiting for a payment, so it cannot be renamed.', 'easy-form-builder' ) : __( 'Letters A to Z, digits, - and _. Visitors may type it in small letters.', 'easy-form-builder' ) ) . '</span></p>';
		echo '<fieldset class="efb-cpn-kind"><legend>' . esc_html__( 'Type of discount', 'easy-form-builder' ) . '</legend>';
		echo '<p><input type="radio" id="efbCpnKindP" name="kind" value="percent"' . checked( $kind !== 'fixed', true, false ) . '> <label for="efbCpnKindP">' . esc_html__( 'A percentage of the items', 'easy-form-builder' ) . '</label></p>';
		echo '<p><input type="radio" id="efbCpnKindF" name="kind" value="fixed"' . checked( $kind === 'fixed', true, false ) . '> <label for="efbCpnKindF">' . esc_html__( 'A fixed amount', 'easy-form-builder' ) . '</label></p></fieldset>';
		echo '<p class="efb-cpn-pct" data-efb-kind="percent"><label for="efbCpnPct">' . esc_html__( 'Percentage off (%)', 'easy-form-builder' ) . '</label><br><input type="text" inputmode="decimal" dir="ltr" id="efbCpnPct" name="percent" size="8" value="' . esc_attr( $v( 'percent', $c && $c['kind'] !== 'fixed' ? rtrim( rtrim( number_format( $c['value'] / 100, 2, '.', '' ), '0' ), '.' ) : '' ) ) . '"' . $bad( 'percent' ) . '></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $bad() gives a fixed attribute string or ''
		$curs = self::currencies();
		echo '<div data-efb-kind="fixed">';
		self::money_rows( 'amounts', __( 'Amount off, per currency', 'easy-form-builder' ), __( 'The code works on forms in these currencies only.', 'easy-form-builder' ), $amounts, $curs, $at[0] === 'amounts' ? $at[1] : null );
		echo '</div>';
		self::money_rows( 'min_amounts', __( 'Smallest order (optional)', 'easy-form-builder' ), __( 'The code works when the items cost at least this much, before tax and fees.', 'easy-form-builder' ), $mins, $curs, $at[0] === 'min_amounts' ? $at[1] : null );
		echo '<div class="efb-cpn-grid">';
		echo '<p><label for="efbCpnStarts">' . esc_html__( 'First day (optional)', 'easy-form-builder' ) . '</label><br><input type="date" id="efbCpnStarts" name="starts" value="' . esc_attr( $v( 'starts', $c ? self::day( $c['starts_at'] ?? '' ) : '' ) ) . '"' . $bad( 'starts' ) . '></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $bad() gives a fixed attribute string or ''
		echo '<p><label for="efbCpnEnds">' . esc_html__( 'Last day (optional)', 'easy-form-builder' ) . '</label><br><input type="date" id="efbCpnEnds" name="ends" value="' . esc_attr( $v( 'ends', $c ? self::day( $c['ends_at'] ?? '' ) : '' ) ) . '"' . $bad( 'ends' ) . '></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $bad() gives a fixed attribute string or ''
		echo '<p><label for="efbCpnMax">' . esc_html__( 'Uses in total (0 = no limit)', 'easy-form-builder' ) . '</label><br><input type="number" min="0" max="1000000" id="efbCpnMax" name="max_uses" value="' . esc_attr( $v( 'max_uses', $c ? (string) $c['max_uses'] : '0' ) ) . '"></p>';
		echo '<p><label for="efbCpnPer">' . esc_html__( 'Uses per e-mail address (0 = no limit)', 'easy-form-builder' ) . '</label><br><input type="number" min="0" max="100" id="efbCpnPer" name="per_email" value="' . esc_attr( $v( 'per_email', $c ? (string) $c['per_email'] : '0' ) ) . '"></p>';
		echo '</div>';
		$forms = self::forms();
		echo '<fieldset class="efb-cpn-forms"><legend>' . esc_html__( 'Forms', 'easy-form-builder' ) . '</legend><p class="description">' . esc_html__( 'None ticked: every payment form that shows the discount code box.', 'easy-form-builder' ) . '</p>';
		foreach ( $forms_on as $f ) if ( ! isset( $forms[ $f ] ) ) $forms[ $f ] = '';
		echo '<div class="efb-cpn-forms-list">';
		foreach ( $forms as $fid => $name ) {
			echo '<p><input type="checkbox" id="efbCpnF' . (int) $fid . '" name="forms[]" value="' . (int) $fid . '"' . checked( in_array( (int) $fid, $forms_on, true ), true, false ) . '> <label for="efbCpnF' . (int) $fid . '"><bdi>' . esc_html( $name !== '' ? $name : __( 'Form', 'easy-form-builder' ) ) . '</bdi> <bdi>(#' . (int) $fid . ')</bdi></label></p>';
		}
		if ( ! $forms ) echo '<p>' . esc_html__( 'No payment form yet.', 'easy-form-builder' ) . '</p>';
		echo '</div></fieldset>';
		echo '<p><label for="efbCpnNote">' . esc_html__( 'Note for you (optional)', 'easy-form-builder' ) . '</label><br><input type="text" id="efbCpnNote" name="note" maxlength="190" class="regular-text" value="' . esc_attr( $v( 'note', $c ? $c['note'] : '' ) ) . '"></p>';
		echo '<p><input type="checkbox" id="efbCpnActive" name="active" value="1"' . checked( $back ? ! empty( $in['active'] ) : ( $c ? (bool) $c['active'] : true ), true, false ) . '> <label for="efbCpnActive">' . esc_html__( 'Visitors can use this code', 'easy-form-builder' ) . '</label></p>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Save the discount code', 'easy-form-builder' ) . '</button> <a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Cancel', 'easy-form-builder' ) . '</a></p></form>';
		// Only the boxes of the chosen type are shown (both stay in the page without script).
		wp_print_inline_script_tag( '(function(){var f=document.querySelector(".efb-cpn-form");if(!f)return;var s=function(){var k=(f.querySelector(\'input[name="kind"]:checked\')||{}).value||"percent";f.querySelectorAll("[data-efb-kind]").forEach(function(n){n.hidden=n.getAttribute("data-efb-kind")!==k;});};f.addEventListener("change",s);s();var e=document.getElementById("efbCpnErr");if(e){var b=f.querySelector("[aria-invalid=true]");if(b)b.focus();}})();' );
	}

	/* --- actions */

	/** The posted form as Coupons::sanitize() input. */
	public static function input( array $p ) {
		$s = function ( $k ) use ( $p ) { return isset( $p[ $k ] ) && is_scalar( $p[ $k ] ) ? sanitize_text_field( wp_unslash( (string) $p[ $k ] ) ) : ''; };
		$pairs = function ( $name ) use ( $p ) {
			$cur = isset( $p[ $name . '_cur' ] ) && is_array( $p[ $name . '_cur' ] ) ? array_values( $p[ $name . '_cur' ] ) : array();
			$val = isset( $p[ $name . '_val' ] ) && is_array( $p[ $name . '_val' ] ) ? array_values( $p[ $name . '_val' ] ) : array();
			$out = array();
			foreach ( $cur as $i => $c ) {
				$c = Currency::code( is_scalar( $c ) ? sanitize_text_field( wp_unslash( (string) $c ) ) : '' );
				$v = isset( $val[ $i ] ) && is_scalar( $val[ $i ] ) ? sanitize_text_field( wp_unslash( (string) $val[ $i ] ) ) : '';
				$v = trim( $v );
				if ( $v === '' || ( $out[ $c ] ?? '' ) === $v ) continue;
				$out[ isset( $out[ $c ] ) ? '' : $c ] = $v; // no currency, or one that has its amount already: Coupons::sanitize() asks for it
				if ( count( $out ) >= 20 ) break;
			}
			return $out;
		};
		$forms = isset( $p['forms'] ) && is_array( $p['forms'] ) ? implode( ',', array_map( 'absint', $p['forms'] ) ) : '';
		return array(
			'code' => $s( 'code' ), 'kind' => $s( 'kind' ) === 'fixed' ? 'fixed' : 'percent', 'percent' => $s( 'percent' ),
			'amounts' => $pairs( 'amounts' ), 'min_amounts' => $pairs( 'min_amounts' ), 'starts' => $s( 'starts' ), 'ends' => $s( 'ends' ),
			'max_uses' => $s( 'max_uses' ), 'per_email' => $s( 'per_email' ), 'forms' => $forms, 'active' => $s( 'active' ) === '1' ? 1 : 0, 'note' => $s( 'note' ),
		);
	}

	public static function save() {
		if ( ! Admin::can() || ! check_admin_referer( self::SAVE ) ) wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'easy-form-builder' ), 403 );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$in = self::input( $_POST );
		$r = Coupons::plan_ok() ? Coupons::save( $in, $id ) : array( 'ok' => false, 'error' => 'plan' );
		if ( empty( $r['ok'] ) ) {
			set_transient( 'efb_cpn_back_' . get_current_user_id(), array( 'id' => $id, 'in' => $in, 'error' => (string) $r['error'], 'at' => (string) ( $r['at'] ?? '' ) ), 300 );
			wp_safe_redirect( self::url( array( 'coupon' => $id ? $id : 'new' ) ) );
			exit;
		}
		Store::log_event( null, 'coupon', 'admin', array( 'type' => 'coupon_saved', 'note' => $in['code'] . ' by user ' . get_current_user_id() ) );
		wp_safe_redirect( self::url( array( 'efb_cmsg' => 'saved' ) ) );
		exit;
	}

	public static function delete() {
		if ( ! Admin::can() || ! check_admin_referer( self::DELETE ) ) wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'easy-form-builder' ), 403 );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$c = Coupons::get( $id );
		$ok = $c && Coupons::delete( $id );
		if ( $ok ) Store::log_event( null, 'coupon', 'admin', array( 'type' => 'coupon_deleted', 'note' => $c['code'] . ' by user ' . get_current_user_id() ) );
		wp_safe_redirect( self::url( array( 'efb_cmsg' => $c && ! $ok ? 'open' : 'deleted' ) ) );
		exit;
	}

	/** QA round 3: Delete under Discount codes is #b32d2e (WordPress's darker red), at least 5.8:1 on the grey button and the striped row; #d63638 gave 4.4:1 on WordPress 6.9. R4: Edit #135e96 (7.2 gave 4.26:1). */
	public static function style() {
		return '.efb-cpn-form{max-width:44rem;padding-block:1rem}.efb-cpn-form fieldset{border:1px solid #dcdcde;border-radius:6px;padding:.25rem 1rem .75rem;margin-block:1rem}.efb-cpn-form legend{font-weight:600;padding-inline:.25rem}'
			. '.efb-cpn-mrow{display:flex;flex-wrap:wrap;gap:.25rem .5rem;align-items:center;margin-block:.35rem}.efb-cpn-mrow select,.efb-cpn-mrow input{min-height:40px}.efb-cpn-code{text-transform:uppercase}'
			. '.efb-cpn-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(14rem,1fr));gap:0 1rem}.efb-cpn-form input[type=radio],.efb-cpn-form input[type=checkbox]{min-width:20px;min-height:20px}'
			. '.efb-cpn-form .button,.efb-cpn-table .button{min-height:40px;display:inline-flex;align-items:center}.efb-cpn-del{display:inline}.efb-cpn-table .efb-cpn-del .button-link-delete,.efb-cpn-table .efb-cpn-del .button-link-delete:hover,.efb-cpn-table .efb-cpn-del .button-link-delete:focus{color:#b32d2e}.efb-cpn-table .button:not(.button-link-delete),.efb-cpn-table .button:not(.button-link-delete):hover,.efb-cpn-table .button:not(.button-link-delete):focus{color:#135e96}.efb-cpn-forms-list{max-height:18rem;overflow-y:auto;padding-inline-end:.5rem}.efb-pay-csv{margin-inline-start:.5rem}.efb-pay-dlg{max-width:32rem;width:calc(100% - 32px);box-sizing:border-box;border:1px solid #dcdcde;border-radius:8px;padding:.5rem 1.25rem 1rem}.efb-pay-dlg::backdrop{background:rgba(0,0,0,.45)}.efb-pay-dlg-btns{display:flex;flex-wrap:wrap;gap:.5rem}.efb-pay-dlg .button{min-height:40px}';
	}
}

class Export {

	const ACTION = 'efb_pay_csv';
	/** Rows in one file (a larger list: narrow the dates). */
	const MAX = 20000;

	/** The list's filters from a request (the same keys as the Payments list). */
	public static function filters( array $g ) {
		$f = array();
		foreach ( array( 'gateway', 'status', 'mode', 'q', 'from', 'to', 'kind' ) as $k ) $f[ $k ] = isset( $g[ $k ] ) && is_scalar( $g[ $k ] ) ? sanitize_text_field( wp_unslash( (string) $g[ $k ] ) ) : '';
		$f['form_id'] = isset( $g['form_id'] ) ? absint( $g['form_id'] ) : 0;
		return $f;
	}

	/** The download link for these filters. */
	public static function url( array $f ) {
		// add_query_arg() does not encode new values ('+', '&', '#' in a search would change it).
		return wp_nonce_url( add_query_arg( array_merge( array_map( 'rawurlencode', array_map( 'strval', array_filter( $f ) ) ), array( 'action' => self::ACTION ) ), admin_url( 'admin-post.php' ) ), self::ACTION );
	}

	/**
	 * The list's button. Without the plan it stays in view, locked: it opens the list again with a note
	 * next to it that says what unlocks it (not a blank 403 page).
	 */
	public static function button( array $f ) {
		$ok = Service::plan_ok();
		$b = ' <a class="button efb-pay-csv" href="' . esc_url( $ok ? self::url( $f ) : self::locked( $f ) ) . '"' . ( $ok ? '>' : ' style="display:inline-flex;align-items:center;gap:4px"><span class="dashicons dashicons-lock" aria-hidden="true"></span>' ) . esc_html__( 'Download CSV', 'easy-form-builder' ) . ( $ok ? '' : ' (' . esc_html__( 'Free Plus', 'easy-form-builder' ) . ')' ) . '</a>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a note
		if ( ! $ok && isset( $_GET['efb_csv'] ) && $_GET['efb_csv'] === 'plan' ) $b .= '<div class="notice notice-info inline" role="status" id="efb-pay-csv-plan" data-code="pay_csv_plan" style="flex-basis:100%;margin:0"><p>' . esc_html__( 'Downloading payments is part of Free Plus.', 'easy-form-builder' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=Emsfb&efb_upgrade=setting:pay_csv' ) ) . '">' . esc_html__( 'Activate Free Plus', 'easy-form-builder' ) . '</a></p></div>';
		return $ok ? $b : str_replace( '<a class="button efb-pay-csv"', '<a class="button efb-pay-csv" data-efb-csv-plan aria-haspopup="dialog"', $b ) . self::plan_dialog( $f );
	}

	/**
	 * R7 C8: the plan dialog in place (the button's address stays the no-JS fallback): the Free Plus offer with the
	 * credit disclosure (the upgrade dialog's own phrases), "Activate Free Plus" through the plugin's plan request,
	 * "Not now" / Esc back to the button. Once on, the button is the download.
	 */
	private static function plan_dialog( array $f ) {
		$tx = function_exists( 'get_efbFunction' ) ? (array) get_efbFunction()->text_efb( array( 'upgFtrPayCsv', 'upgDialogTitle', 'upgInFreePlus', 'upgFreePlusBody', 'upgCreditDisclosure', 'upgActivateFreePlus', 'upgNotNow', 'upgReadyToast', 'upgFailed', 'upgAskAdmin' ) ) : array();
		$g = function ( $k, $fb ) use ( $tx ) { return isset( $tx[ $k ] ) && is_string( $tx[ $k ] ) && $tx[ $k ] !== '' ? html_entity_decode( $tx[ $k ], ENT_QUOTES, 'UTF-8' ) : $fb; };
		$name = "\u{2068}" . $g( 'upgFtrPayCsv', 'Download payments as CSV' ) . "\u{2069}"; // isolated: an English name keeps its order in RTL
		$can = ! function_exists( 'efb_can_change_plan_efb' ) || efb_can_change_plan_efb();
		$e = 'esc_html';
		$body = $can ? $g( 'upgFreePlusBody', 'Free Plus costs nothing. It also unlocks advanced fields, conditional logic, and Stripe and PayPal payments.' ) : $g( 'upgAskAdmin', 'Only a site administrator can change the plan. Ask them to activate Free Plus (free) or Pro.' );
		// Below the bold "… is included in Free Plus — free" line, the body's first sentence ("Free Plus costs
		// nothing.") only said it again ("free Free Plus costs nothing"): the body goes on from its second sentence.
		if ( $can && preg_match( '/^.+?[.!?\x{061F}\x{06D4}\x{3002}]\s+(\S.*)$/us', $body, $m ) ) $body = $m[1];
		$o = '<span id="efb-pay-csv-status" role="status" style="flex-basis:100%"></span><dialog id="efb-pay-csv-dlg" class="efb-pay-dlg" aria-labelledby="efb-pay-csv-dlg-h" aria-describedby="efb-pay-csv-dlg-d efb-pay-csv-dlg-b" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '" data-url="' . esc_url( self::url( $f ) ) . '" data-label="' . esc_attr__( 'Download CSV', 'easy-form-builder' ) . '" data-ok="' . esc_attr( sprintf( $g( 'upgReadyToast', 'Free Plus is on. %s is ready.' ), $name ) ) . '" data-fail="' . esc_attr( $g( 'upgFailed', 'Free Plus could not be activated. %s' ) ) . '">'
			. '<h2 id="efb-pay-csv-dlg-h" dir="auto">' . $e( sprintf( $g( 'upgDialogTitle', 'Unlock %s' ), $name ) ) . '</h2>'
			. '<p id="efb-pay-csv-dlg-d" dir="auto"><strong>' . $e( sprintf( $g( 'upgInFreePlus', '%s is included in Free Plus — free' ), $name ) ) . '</strong></p><p id="efb-pay-csv-dlg-b" dir="auto">' . $e( $body ) . '</p>'
			. ( $can ? '<p class="description" id="efb-pay-csv-dlg-c" dir="auto">' . $e( $g( 'upgCreditDisclosure', 'With Free Plus, pages that show a form also show a small “Powered by Easy Form Builder” credit with a link. You can change your plan at any time in Settings.' ) ) . '</p>' : '' )
			. '<p id="efb-pay-csv-dlg-s" role="alert"></p><p class="efb-pay-dlg-btns">'
			. ( $can ? '<button type="button" class="button button-primary" data-efb-csv-act="activate" aria-describedby="efb-pay-csv-dlg-c">' . $e( $g( 'upgActivateFreePlus', 'Activate Free Plus' ) ) . '</button> ' : '' )
			. '<button type="button" class="button" data-efb-csv-act="notnow">' . $e( $g( 'upgNotNow', 'Not now' ) ) . '</button></p></dialog>';
		$js = '(function(){var b=document.querySelector("a.efb-pay-csv[data-efb-csv-plan]"),d=document.getElementById("efb-pay-csv-dlg"),s=document.getElementById("efb-pay-csv-dlg-s");if(!b||!d||!d.showModal)return;'
			. 'b.addEventListener("click",function(e){if(!b.hasAttribute("data-efb-csv-plan"))return;e.preventDefault();s.textContent="";d.showModal();});d.addEventListener("close",function(){b.focus();});'
			. 'd.addEventListener("click",function(e){var a=e.target.closest("[data-efb-csv-act]");if(!a)return;if(a.getAttribute("data-efb-csv-act")!=="activate"){d.close();return;}a.disabled=true;var x=new FormData();x.append("action","efb_save_plan_selection");x.append("nonce",d.getAttribute("data-nonce"));'
			. 'x.append("plan_data",JSON.stringify({selected_plan:"free_plus",plan_data:{plan_name:"Free Plus Plan",show_credit:true},timestamp:Date.now(),downgrade_confirmed:false,source:"upgrade_prompt",feature:"setting:pay_csv",credit_ack:true}));'
			. 'fetch(window.ajaxurl||"admin-ajax.php",{method:"POST",credentials:"same-origin",body:x}).then(function(r){return r.json();}).then(function(j){if(!(j&&j.success&&j.data&&Number(j.data.package_type)===3))throw j;b.href=d.getAttribute("data-url");b.removeAttribute("data-efb-csv-plan");b.removeAttribute("aria-haspopup");b.textContent=d.getAttribute("data-label");document.getElementById("efb-pay-csv-status").textContent=d.getAttribute("data-ok");d.close();})'
			. '.catch(function(j){a.disabled=false;s.textContent=d.getAttribute("data-fail").replace("%s",(j&&j.data&&(j.data.message||j.data.m))||"");});});})();';
		return $o . ( function_exists( 'wp_get_inline_script_tag' ) ? wp_get_inline_script_tag( $js ) : '<script>' . $js . '</script>' );
	}

	/** The Payments list with these filters and the plan note. */
	public static function locked( array $f ) {
		return add_query_arg( array_merge( array_map( 'rawurlencode', array_map( 'strval', array_filter( $f ) ) ), array( 'page' => 'Emsfb_payments', 'efb_csv' => 'plan' ) ), admin_url( 'admin.php' ) ) . '#efb-pay-csv-plan';
	}

	public static function header() {
		return array( __( 'Date', 'easy-form-builder' ), __( 'Form', 'easy-form-builder' ), __( 'Status', 'easy-form-builder' ), __( 'Mode', 'easy-form-builder' ), __( 'Gateway', 'easy-form-builder' ),
			__( 'Amount', 'easy-form-builder' ), __( 'Currency', 'easy-form-builder' ), __( 'Refunded', 'easy-form-builder' ), __( 'Discount code', 'easy-form-builder' ), __( 'Discount', 'easy-form-builder' ),
			__( 'Tax', 'easy-form-builder' ), __( 'Fee', 'easy-form-builder' ), __( 'Payer', 'easy-form-builder' ), __( 'Transaction ID', 'easy-form-builder' ), __( 'Confirmation Code', 'easy-form-builder' ), __( 'Link', 'easy-form-builder' ),
			// One-time, subscription or renewal; a subscription's state and next payment date.
			__( 'Type', 'easy-form-builder' ), __( 'Subscription status', 'easy-form-builder' ), __( 'Next payment', 'easy-form-builder' ) );
	}

	/** One payment as CSV cells (amounts in the payment's own decimals, as the gateway counted them). */
	public static function cells( array $p, array $names = array() ) {
		$q = json_decode( (string) $p['quote'], true );
		$q = is_array( $q ) ? $q : array();
		$d = function ( $m ) use ( $p ) { return Money::to_decimal_string( (int) $m, $p['currency'], $p['gateway'] ); };
		$g = Registry::get( $p['gateway'] );
		$tax = ! empty( $q['tax_minor'] ) ? $q['tax_minor'] : ( ! empty( $q['tax_inclusive_minor'] ) ? $q['tax_inclusive_minor'] : 0 );
		$fid = (int) $p['form_id'];
		$sub = ( $p['kind'] ?? '' ) === 'subscription' && class_exists( __NAMESPACE__ . '\\Subscriptions' ) ? Subscriptions::data( $p ) : null;
		return array(
			Admin::local_time( $p['created_at'] ),
			isset( $names[ $fid ] ) && $names[ $fid ] !== '' ? $names[ $fid ] . ' (#' . $fid . ')' : '#' . $fid,
			Admin::status_label( $p['status'] ),
			$p['mode'] === 'live' ? 'live' : 'test',
			$g ? $g->label() : Readiness::addon_name( $p['gateway'] ),
			$d( $p['amount_minor'] ),
			$p['currency'],
			$p['refunded_minor'] ? $d( $p['refunded_minor'] ) : '',
			(string) ( $p['coupon_code'] ?? '' ),
			! empty( $q['discount_minor'] ) ? $d( $q['discount_minor'] ) : '',
			$tax ? $d( $tax ) : '',
			! empty( $q['fee_minor'] ) ? $d( $q['fee_minor'] ) : '',
			$p['payer_email'],
			$p['gateway_ref'],
			$p['track'],
			admin_url( 'admin.php?page=' . Admin::SLUG . '&payment=' . (int) $p['id'] ),
			(string) ( $p['kind'] ?? 'one_time' ),
			$sub ? Subscriptions::status_label( $sub['status'] ) : '',
			$sub && $sub['next_at'] && in_array( $sub['status'], Subscriptions::OPEN, true ) ? gmdate( 'Y-m-d', (int) $sub['next_at'] ) : '',
		);
	}

	private static function form_names() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table, once per download
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT form_id, form_name FROM %i', $wpdb->prefix . 'emsfb_form' ), ARRAY_A );
		$out = array();
		foreach ( (array) $rows as $r ) $out[ (int) $r['form_id'] ] = wp_strip_all_tags( str_replace( '@efb@dq#', '"', (string) $r['form_name'] ) );
		return $out;
	}

	/** Every matching row as CSV lines (header first), at most MAX rows. Uses the entries export's cell rules. */
	public static function lines( array $f ) {
		if ( ! class_exists( '\Emsfb\Privacy' ) ) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-privacy.php';
		if ( ! class_exists( '\Emsfb\Entries' ) ) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/class-Emsfb-entries.php';
		$names = self::form_names();
		$out = array( \Emsfb\Entries::csv_line( self::header() ) );
		$f['per_page'] = 100;
		for ( $page = 1, $n = 0; $n < self::MAX; $page++ ) {
			$f['page'] = $page;
			$res = Store::search( $f );
			foreach ( $res['rows'] as $p ) {
				$out[] = \Emsfb\Entries::csv_line( self::cells( $p, $names ) );
				if ( ++$n >= self::MAX ) break;
			}
			if ( count( $res['rows'] ) < 100 || $page * 100 >= $res['total'] ) break;
		}
		return $out;
	}

	/** admin-post: the CSV file. */
	public static function download() {
		if ( ! Admin::can() || ! check_admin_referer( self::ACTION ) ) wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'easy-form-builder' ), 403 );
		if ( ! Service::plan_ok() ) {
			wp_safe_redirect( self::locked( self::filters( $_GET ) ) ); // The note on the list, not a 403 page
			exit;
		}
		$lines = self::lines( self::filters( $_GET ) );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="payments-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo "\xEF\xBB\xBF" . implode( "\r\n", $lines ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV file, cells escaped by Entries::csv_cell()
		exit;
	}
}
