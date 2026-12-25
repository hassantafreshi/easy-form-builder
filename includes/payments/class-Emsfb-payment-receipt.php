<?php
/**
 * PAY00 §12.2 (phase 2, Free Plus): the payer's receipt.
 *
 *  - E-mail, once per payment, after "paid" (efb_payment_paid), when the form's switch is on (row 0 pay_receipt).
 *    To: the form's confirmation recipient (email_to) as answered, else the payer e-mail the gateway got.
 *    Subject and message: the form's own (pay_receipt_sub / pay_receipt_msg) or the defaults, with the payment
 *    tags (tags()) and then the smart tags of a visitor e-mail. The amounts table always follows the message.
 *  - A printable page, GET payments/receipt?p=<uid>&s=<signature>, linked from the e-mail and the thank-you
 *    message: the charged quote (items, discount, tax, fee, total), in the payment's language and direction.
 */
namespace Emsfb\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Receipt {

	const TAGS = array( 'payment_amount', 'payment_id', 'payment_status', 'payment_gateway', 'payment_method', 'payment_date', 'payment_items',
		'subtotal', 'discount', 'coupon', 'tax', 'fee', 'receipt_link', 'tracking_code', 'form_name', 'site_name', 'subscription_status', 'next_payment_date' );

	/** How the page is sent (tests replace it). */
	public static $emit = null;

	public static function register() {
		if ( function_exists( 'add_action' ) ) add_action( 'efb_payment_paid', array( __CLASS__, 'on_paid' ), 20, 2 );
	}

	public static function on( $form0 ) {
		return is_array( $form0 ) && Field::sanitize_key( 'pay_receipt', isset( $form0['pay_receipt'] ) ? $form0['pay_receipt'] : '' ) === '1';
	}

	public static function sig( array $p ) {
		return Service::sign( (string) $p['uid'], 'receipt|' . (string) $p['gateway'] );
	}

	public static function url( array $p ) {
		return add_query_arg( array( 'p' => $p['uid'], 's' => self::sig( $p ) ), rest_url( 'Emsfb/v1/payments/receipt' ) );
	}

	/** The receipt's lines from the charged quote: [[label, minor, kind]], kind item|subtotal|discount|tax|tax_in|fee|total. */
	public static function lines( array $p ) {
		$q = is_string( $p['quote'] ) ? json_decode( $p['quote'], true ) : null;
		$q = is_array( $q ) ? $q : array();
		$out = array();
		foreach ( isset( $q['items'] ) && is_array( $q['items'] ) ? $q['items'] : array() as $it ) {
			if ( is_array( $it ) ) $out[] = array( Field::text( str_replace( '@efb@dq#', '"', (string) ( $it['label'] ?? '' ) ), 200 ), (int) ( $it['total_minor'] ?? 0 ), 'item' );
		}
		$adj = ! empty( $q['discount_minor'] ) || ! empty( $q['tax_minor'] ) || ! empty( $q['fee_minor'] ) || ! empty( $q['tax_inclusive_minor'] );
		if ( $adj ) $out[] = array( __( 'Subtotal', 'easy-form-builder' ), (int) $q['subtotal_minor'], 'subtotal' );
		if ( ! empty( $q['discount_minor'] ) ) {
			/* translators: %s: the discount code, e.g. SPRING10 */
			$out[] = array( sprintf( __( 'Discount (%s)', 'easy-form-builder' ), isset( $q['coupon']['code'] ) ? (string) $q['coupon']['code'] : '' ), -(int) $q['discount_minor'], 'discount' );
		}
		if ( ! empty( $q['tax_minor'] ) ) $out[] = array( self::tax_label( $q ), (int) $q['tax_minor'], 'tax' );
		if ( ! empty( $q['fee_minor'] ) ) $out[] = array( ! empty( $q['fee_label'] ) ? (string) $q['fee_label'] : __( 'Fee', 'easy-form-builder' ), (int) $q['fee_minor'], 'fee' );
		$out[] = array( __( 'Total', 'easy-form-builder' ), (int) $p['amount_minor'], 'total' );
		if ( ! empty( $q['tax_inclusive_minor'] ) ) {
			/* translators: %s: the tax name with its rate, e.g. VAT 9% */
			$out[] = array( sprintf( __( 'Includes %s', 'easy-form-builder' ), self::tax_label( $q ) ), (int) $q['tax_inclusive_minor'], 'tax_in' );
		}
		// P2-PAY-B: a subscription's first payment says what each renewal costs.
		if ( isset( $q['recurring']['renewal_minor'] ) && class_exists( __NAMESPACE__ . '\\Subscriptions' ) ) {
			/* translators: %s: how often, e.g. "every month" */
			$out[] = array( sprintf( __( 'Then %s', 'easy-form-builder' ), Subscriptions::interval_label( (string) $q['recurring']['interval'] ) ), (int) $q['recurring']['renewal_minor'], 'tax_in' );
		}
		return $out;
	}

	private static function tax_label( array $q ) {
		$name = ! empty( $q['tax_label'] ) ? (string) $q['tax_label'] : __( 'Tax', 'easy-form-builder' );
		return isset( $q['tax_rate'] ) && $q['tax_rate'] !== '' ? $name . ' ' . $q['tax_rate'] . '%' : $name;
	}

	/** The values of the payment tags (plain text; payment_items and receipt_link are added as markup by html()). */
	public static function tags( array $p, array $form0, $locale ) {
		$q = is_string( $p['quote'] ) ? json_decode( $p['quote'], true ) : null;
		$q = is_array( $q ) ? $q : array();
		$m = function ( $minor ) use ( $p, $locale ) { return Money::format( (int) $minor, $p['currency'], $locale, $p['gateway'] ); };
		$g = Registry::get( (string) $p['gateway'] );
		$paid = ! empty( $p['paid_at'] ) ? strtotime( $p['paid_at'] . ' UTC' ) : Store::time();
		$items = array();
		foreach ( self::lines( $p ) as $l ) {
			if ( $l[2] === 'item' ) $items[] = $l[0] . ': ' . $m( $l[1] );
		}
		return array(
			'payment_amount'  => $m( $p['amount_minor'] ),
			'payment_id'      => (string) $p['uid'],
			'payment_status'  => (string) $p['status'],
			'payment_gateway' => $g ? Field::text( $g->label(), 80 ) : (string) $p['gateway'],
			'payment_method'  => class_exists( '\Emsfb\Payment_Row' ) ? \Emsfb\Payment_Row::method( $p['gateway'], (string) $p['method'] ) : (string) $p['method'],
			'payment_date'    => function_exists( 'wp_date' ) ? (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $paid ) : gmdate( 'Y-m-d H:i', $paid ),
			'payment_items'   => implode( "\n", $items ),
			'subtotal'        => $m( isset( $q['subtotal_minor'] ) ? $q['subtotal_minor'] : $p['amount_minor'] ),
			'discount'        => ! empty( $q['discount_minor'] ) ? $m( $q['discount_minor'] ) : '',
			'coupon'          => isset( $q['coupon']['code'] ) ? (string) $q['coupon']['code'] : '',
			'tax'             => ! empty( $q['tax_minor'] ) ? $m( $q['tax_minor'] ) : ( ! empty( $q['tax_inclusive_minor'] ) ? $m( $q['tax_inclusive_minor'] ) : '' ),
			'fee'             => ! empty( $q['fee_minor'] ) ? $m( $q['fee_minor'] ) : '',
			'receipt_link'    => self::url( $p ),
			'tracking_code'   => (string) $p['track'],
			'form_name'       => isset( $form0['formName'] ) && is_scalar( $form0['formName'] ) ? str_replace( '@efb@dq#', '"', (string) $form0['formName'] ) : '',
			'site_name'       => function_exists( 'get_bloginfo' ) ? wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) : '',
		) + self::sub_tags( $p );
	}

	/** P2-PAY-B: {subscription_status} and {next_payment_date} (empty for a one-time payment). */
	private static function sub_tags( array $p ) {
		$sp = class_exists( __NAMESPACE__ . '\\Subscriptions' ) ? Subscriptions::of( $p ) : null;
		return $sp ? Subscriptions::tags_of( $sp ) : array( 'subscription_status' => '', 'next_payment_date' => '' );
	}

	/** {payment_*} … in $text (already HTML) replaced by escaped values; {payment_items} by the table. */
	private static function fill( $html, array $tags, $table ) {
		$map = array();
		foreach ( $tags as $k => $v ) $map[ '{' . $k . '}' ] = $k === 'payment_items' ? $table : esc_html( $v );
		return strtr( $html, $map );
	}

	/** The amounts as an e-mail-safe table (inline styles, logical alignment by dir). */
	public static function table( array $p, $locale, $rtl ) {
		$end = $rtl ? 'left' : 'right';
		$start = $rtl ? 'right' : 'left';
		$h = '<table role="presentation" cellspacing="0" cellpadding="0" style="width:100%;border-collapse:collapse;margin:16px 0">';
		foreach ( self::lines( $p ) as $l ) {
			$strong = in_array( $l[2], array( 'total' ), true );
			$muted = in_array( $l[2], array( 'tax_in' ), true );
			$border = $l[2] === 'total' ? 'border-top:2px solid #222;' : 'border-top:1px solid #e5e7eb;';
			$amt = Money::format( $l[1], $p['currency'], $locale, $p['gateway'] ); // QA r6 G1-1: the locale places the minus
			$style = 'padding:8px 4px;' . $border . ( $strong ? 'font-weight:700;' : '' ) . ( $muted ? 'color:#6b7280;font-size:13px;' : '' );
			$h .= '<tr><td style="' . $style . 'text-align:' . $start . '">' . esc_html( $l[0] ) . '</td><td style="' . $style . 'text-align:' . $end . ';white-space:nowrap"><bdi>' . esc_html( $amt ) . '</bdi></td></tr>';
		}
		return $h . '</table>';
	}

	public static function default_subject() {
		/* translators: {form_name} is a tag that becomes the form's name: keep it as written */
		return __( 'Your receipt: {form_name}', 'easy-form-builder' );
	}

	public static function default_message() {
		/* translators: the words in braces are tags that become the payment's details: keep them as written */
		return __( "Thank you for your payment of {payment_amount}.\n\nPayment ID: {payment_id}\nDate: {payment_date}", 'easy-form-builder' );
	}

	public static function is_rtl( $locale ) {
		return (bool) preg_match( '/^(ar|arq|ary|arz|azb|ckb|dv|fa|haz|he|ku|ps|sd|ug|ur|yi)([-_]|$)/i', (string) $locale );
	}

	/** Subject and HTML body of the e-mail of a payment (also used by the builder's preview and the tests). */
	public static function compose( array $p, array $form, array $rows = array() ) {
		$form0 = isset( $form[0] ) && is_array( $form[0] ) ? $form[0] : array();
		$locale = (string) $p['locale'];
		$rtl = self::is_rtl( $locale );
		$tags = self::tags( $p, $form0, $locale );
		$sub = Field::sanitize_key( 'pay_receipt_sub', isset( $form0['pay_receipt_sub'] ) ? $form0['pay_receipt_sub'] : '' );
		$msg = Field::sanitize_key( 'pay_receipt_msg', isset( $form0['pay_receipt_msg'] ) ? $form0['pay_receipt_msg'] : '' );
		$sub = $sub !== '' ? $sub : self::default_subject();
		$msg = $msg !== '' ? str_replace( '@efb@nq#', "\n", $msg ) : self::default_message();
		$ctx = null;
		if ( class_exists( '\Emsfb\Smart_Tags' ) ) {
			$ctx = \Emsfb\Smart_Tags::submit_context( $form, (int) $p['form_id'], array( 'cookies' => array() ) );
			$ctx['values'] = \Emsfb\Smart_Tags::values_of( $rows, $ctx['fields'] );
			$ctx['entry'] = array( 'track' => (string) $p['track'] );
		}
		$plain = function ( $t ) use ( $tags ) {
			$map = array();
			foreach ( $tags as $k => $v ) $map[ '{' . $k . '}' ] = $k === 'payment_items' ? str_replace( "\n", ', ', $v ) : $v;
			return strtr( $t, $map );
		};
		$sub = $plain( $sub );
		if ( $ctx ) $sub = \Emsfb\Smart_Tags::resolve( $sub, $ctx, 'subject', 'email_visitor' );
		$body = $ctx ? \Emsfb\Smart_Tags::resolve( $msg, $ctx, 'html', 'email_visitor' ) : esc_html( $msg );
		$table = self::table( $p, $locale, $rtl );
		$body = self::fill( $body, $tags, $table );
		$dir = $rtl ? 'rtl' : 'ltr';
		$html = '<div dir="' . $dir . '" style="text-align:' . ( $rtl ? 'right' : 'left' ) . '">'
			. '<p style="margin:0 0 12px;line-height:1.6">' . preg_replace( '/(?:<br>\s*){2,}/', '</p><p style="margin:0 0 12px;line-height:1.6">', nl2br( $body, false ) ) . '</p>'
			. ( strpos( $msg, '{payment_items}' ) === false ? $table : '' )
			. '<p style="text-align:center;margin:24px 0"><a href="' . esc_url( $tags['receipt_link'] ) . '" style="display:inline-block;padding:12px 28px;border-radius:8px;background:#3644d2;color:#ffffff;text-decoration:none;font-weight:600">' . esc_html__( 'View and print the receipt', 'easy-form-builder' ) . '</a></p>'
			. self::manage_html( $p )
			. '</div>';
		return array( 'subject' => Field::text( $sub, 200 ), 'html' => $html, 'rtl' => $rtl );
	}

	/** P2-PAY-B: the signed "manage or cancel my subscription" link of a subscription's payment ('' otherwise). */
	private static function manage_html( array $p ) {
		if ( ! class_exists( __NAMESPACE__ . '\\Subscriptions' ) || ! in_array( $p['kind'] ?? '', array( 'subscription', 'renewal' ), true ) ) return '';
		$sp = Subscriptions::of( $p );
		if ( ! $sp ) return '';
		return '<p style="text-align:center;margin:0 0 24px"><a href="' . esc_url( Subscriptions::manage_link( $sp ) ) . '">' . esc_html__( 'Manage or cancel your subscription', 'easy-form-builder' ) . '</a></p>';
	}

	/** The recipient: the answer of the form's confirmation e-mail field (email_to), else the payer's e-mail. */
	public static function recipient( array $p, array $form0, array $rows ) {
		$to = isset( $form0['email_to'] ) && is_scalar( $form0['email_to'] ) ? (string) $form0['email_to'] : '';
		if ( $to !== '' ) {
			foreach ( $rows as $r ) {
				if ( is_array( $r ) && isset( $r['id_'], $r['value'] ) && (string) $r['id_'] === $to && is_string( $r['value'] ) && is_email( trim( $r['value'] ) ) ) return trim( $r['value'] );
			}
		}
		return is_email( (string) $p['payer_email'] ) ? (string) $p['payer_email'] : '';
	}

	/** efb_payment_paid: the e-mail, once per payment. */
	public static function on_paid( $p, $ctx = array() ) {
		// P2-PAY-B: a subscription's first payment and each renewal have their own receipt.
		if ( ! is_array( $p ) || empty( $p['id'] ) || ! in_array( $p['kind'] ?? 'one_time', array( 'one_time', 'subscription', 'renewal' ), true ) ) return false;
		$form = isset( $ctx['form'] ) && is_array( $ctx['form'] ) && $ctx['form'] ? $ctx['form'] : Service::form_rows( $p['form_id'] );
		$form0 = is_array( $form ) && isset( $form[0] ) && is_array( $form[0] ) ? $form[0] : array();
		if ( ! self::on( $form0 ) ) return false;
		$rows = isset( $ctx['rows'] ) && is_array( $ctx['rows'] ) ? $ctx['rows'] : array();
		$to = self::recipient( $p, $form0, $rows );
		if ( $to === '' ) return false;
		if ( ! Store::claim_event( 'receipt', hash( 'sha256', 'receipt|' . (int) $p['id'] ), array( 'payment_id' => (int) $p['id'], 'source' => 'api', 'type' => 'receipt_mail' ) ) ) return false;
		$mail = self::compose( $p, $form, $rows );
		$fn = function_exists( 'get_efbFunction' ) ? get_efbFunction() : null;
		if ( ! $fn || ! method_exists( $fn, 'send_email_state_new' ) ) return false;
		$sent = $fn->send_email_state_new( $to, $mail['subject'], $mail['html'], $fn->is_efb_pro( 1 ), 'payReceipt', 'null', 'null' );
		Store::log_event( (int) $p['id'], 'receipt', 'api', array( 'type' => 'receipt_sent', 'note' => $sent && $sent !== 'n' ? 'sent' : 'not sent' ) );
		return $sent && $sent !== 'n';
	}

	/* ------------------------------------------------------------------ printable page */

	/** GET payments/receipt?p&s: the page, or a short "not available" page (404) for any other case. */
	public static function rest( \WP_REST_Request $r ) {
		if ( function_exists( 'nocache_headers' ) ) nocache_headers();
		$uid = (string) $r->get_param( 'p' );
		$p = Service::rate_ok( 'rc', 60 ) && Store::ready() ? Store::find_by_uid( $uid ) : null;
		$ok = $p && hash_equals( self::sig( $p ), (string) $r->get_param( 's' ) ) && in_array( $p['status'], array( 'paid', 'partially_refunded', 'refunded' ), true );
		return self::send( $ok ? self::page( $p, Service::form_rows( $p['form_id'] ) ) : self::page( null, null ), $ok ? 200 : 404 );
	}

	private static function send( $html, $code ) {
		if ( is_callable( self::$emit ) ) return call_user_func( self::$emit, $html, $code );
		if ( ! headers_sent() ) {
			status_header( $code );
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'Cache-Control: no-store, max-age=0' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'Referrer-Policy: no-referrer' );
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped in page()
		exit;
	}

	/** The printable page (also the "not available" page when $p is null). */
	public static function page( $p, $form ) {
		$locale = $p ? (string) $p['locale'] : Frontend::locale();
		if ( $locale !== '' && function_exists( 'switch_to_locale' ) ) switch_to_locale( $locale );
		$rtl = self::is_rtl( $locale );
		$lang = esc_attr( str_replace( '_', '-', $locale !== '' ? $locale : 'en_US' ) );
		$site = function_exists( 'get_bloginfo' ) ? wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) : '';
		$title = $p ? __( 'Payment receipt', 'easy-form-builder' ) : __( 'This receipt is not available.', 'easy-form-builder' );
		$css = ':root{color-scheme:light}*{box-sizing:border-box}body{margin:0;background:#f3f4f6;color:#111827;font:16px/1.55 system-ui,-apple-system,"Segoe UI",Tahoma,Arial,sans-serif}'
			. 'main{max-inline-size:640px;margin:24px auto;padding:24px 16px;background:#fff;border:1px solid #e5e7eb;border-radius:12px}'
			. 'h1{font-size:1.4rem;margin:0 0 4px}.efb-rc-site{color:#4b5563;margin:0 0 16px}dl{display:grid;grid-template-columns:max-content 1fr;gap:4px 16px;margin:0 0 16px}dt{color:#4b5563}dd{margin:0;overflow-wrap:anywhere}'
			. 'table{inline-size:100%;border-collapse:collapse}td{padding:8px 4px;border-block-start:1px solid #e5e7eb;vertical-align:top}td+td{text-align:end;white-space:nowrap}tr.total td{border-block-start:2px solid #111827;font-weight:700}tr.tax_in td{color:#4b5563;font-size:.9rem}'
			. '.efb-rc-actions{margin-block-start:24px;text-align:center}button{min-block-size:44px;min-inline-size:44px;padding:10px 24px;border:0;border-radius:8px;background:#3644d2;color:#fff;font:inherit;font-weight:600;cursor:pointer}button:focus-visible{outline:3px solid #111827;outline-offset:2px}'
			. '.efb-rc-note{color:#4b5563;font-size:.9rem}@media (max-width:480px){main{margin:0;border-radius:0;border-inline:0}}@media print{body{background:#fff}main{border:0;margin:0}.efb-rc-actions{display:none}}';
		$h = '<!doctype html><html lang="' . $lang . '" dir="' . ( $rtl ? 'rtl' : 'ltr' ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
			. '<title>' . esc_html( $title . ( $site !== '' ? ' – ' . $site : '' ) ) . '</title><style>' . $css . '</style></head><body><main>';
		if ( ! $p ) return $h . '<h1>' . esc_html( $title ) . '</h1><p class="efb-rc-note">' . esc_html__( 'The link may be incomplete, or the payment is not completed.', 'easy-form-builder' ) . '</p></main></body></html>';
		$form0 = is_array( $form ) && isset( $form[0] ) && is_array( $form[0] ) ? $form[0] : array();
		$t = self::tags( $p, $form0, $locale );
		$h .= '<h1>' . esc_html( $title ) . '</h1><p class="efb-rc-site">' . esc_html( $site ) . ( $t['form_name'] !== '' ? ' · ' . esc_html( $t['form_name'] ) : '' ) . '</p><dl>';
		$facts = array(
			array( __( 'Date', 'easy-form-builder' ), $t['payment_date'] ),
			array( __( 'Payment ID', 'easy-form-builder' ), $t['payment_id'] ),
			array( __( 'Confirmation code', 'easy-form-builder' ), $t['tracking_code'] ),
			array( __( 'Paid with', 'easy-form-builder' ), $t['payment_gateway'] . ( $t['payment_method'] !== '' ? ' (' . $t['payment_method'] . ')' : '' ) ),
			array( __( 'Payer', 'easy-form-builder' ), trim( (string) $p['payer_name'] . ' ' . (string) $p['payer_email'] ) ),
		);
		if ( $p['mode'] !== 'live' ) $facts[] = array( __( 'Mode', 'easy-form-builder' ), __( 'Test payment', 'easy-form-builder' ) );
		if ( $p['status'] !== 'paid' ) $facts[] = array( __( 'Status', 'easy-form-builder' ), $p['status'] === 'refunded' ? __( 'Refunded', 'easy-form-builder' ) : __( 'Partly refunded', 'easy-form-builder' ) );
		foreach ( $facts as $f ) {
			if ( trim( $f[1] ) !== '' ) $h .= '<dt>' . esc_html( $f[0] ) . '</dt><dd><bdi>' . esc_html( $f[1] ) . '</bdi></dd>';
		}
		$h .= '</dl><table><caption class="efb-rc-note" style="text-align:start;caption-side:top;padding-block-end:4px">' . esc_html__( 'Amounts', 'easy-form-builder' ) . '</caption><tbody>';
		foreach ( self::lines( $p ) as $l ) {
			$amt = Money::format( $l[1], $p['currency'], $locale, $p['gateway'] ); // QA r6 G1-1: the locale places the minus
			$h .= '<tr class="' . esc_attr( $l[2] ) . '"><td>' . esc_html( $l[0] ) . '</td><td><bdi>' . esc_html( $amt ) . '</bdi></td></tr>';
		}
		$h .= '</tbody></table>' . self::manage_html( $p ) . '<div class="efb-rc-actions"><button type="button" onclick="window.print()">' . esc_html__( 'Print', 'easy-form-builder' ) . '</button></div></main></body></html>';
		return $h;
	}
}
