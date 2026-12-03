<?php
/**
 * P2-PAY-B (PAY00 §26): recurring payments on gateways whose provider schedules the charges itself
 * (supports()['recurring'] = 'native').
 *
 *  - The first payment is a normal framework payment of kind "subscription" (create, return, webhook, finalize
 *    once). Its next_json['sub'] keeps what EFB knows about the subscription: status, next charge, paid renewals.
 *  - Every renewal is a payment row of kind "renewal" (parent_id = the subscription's row), one per provider
 *    charge: its attempt key is derived from the charge's reference, so the UNIQUE (form_id, attempt_key) makes a
 *    second insert of the same charge impossible.
 *  - sync() always reads the whole subscription again from the provider (Gateway::fetch_subscription()): a webhook
 *    that comes twice, late or out of order only triggers that read, so it cannot move anything backwards.
 *  - A number of payments ("count") the provider cannot stop by itself: after the last one core asks the gateway to
 *    cancel at the end of the period, and the subscription is "completed" (not "canceled") when it ends.
 *  - The owner cancels from the Payments screen; the payer from a signed page linked in the receipt (or the
 *    provider's own portal when the gateway has one and it is switched on).
 */
namespace Emsfb\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Subscriptions {

	const STATUSES = array( 'pending', 'trialing', 'active', 'past_due', 'canceled', 'completed', 'failed' );
	/** Statuses the daily check still reads. */
	const OPEN = array( 'pending', 'trialing', 'active', 'past_due' );

	/** How the page is sent (tests replace it). */
	public static $emit = null;

	public static function register() {
		if ( ! function_exists( 'add_action' ) ) return;
		add_action( 'efb_payment_paid', array( __CLASS__, 'on_paid' ), 15, 2 );
		add_action( 'emsfb_pmt_subs_sync', array( __CLASS__, 'daily' ) );
		add_action( 'emsfb_pmt_subs_start', array( __CLASS__, 'retry_starts' ) );
		add_action( 'emsfb_daily_maintenance', array( __CLASS__, 'daily' ) );
	}

	/* ------------------------------------------------------------------ plan and gateway fit */

	/** setting:pay_recurring is Pro (PAY00 §18). Filter efb_payments_recurring_plan. */
	public static function plan_ok() {
		$need = function_exists( 'apply_filters' ) ? apply_filters( 'efb_payments_recurring_plan', 'pro' ) : 'pro';
		if ( function_exists( 'efb_plan_at_least_efb' ) ) return (bool) efb_plan_at_least_efb( $need );
		if ( class_exists( '\Emsfb\Builder_Api' ) ) return \Emsfb\Builder_Api::plan_at_least( $need );
		return true;
	}

	/** The gateway's recurring_options() in one shape; null when it has no native subscriptions (or an older add-on). */
	public static function options( $gw, $s = null ) {
		if ( ! $gw instanceof Gateway ) return null;
		try { $sup = (array) $gw->supports(); } catch ( \Throwable $e ) { return null; }
		if ( ( isset( $sup['recurring'] ) ? $sup['recurring'] : false ) !== 'native' || ! method_exists( $gw, 'recurring_options' ) ) return null;
		try { $o = $gw->recurring_options( $s instanceof Settings ? $s : Settings::load( $gw->slug() ) ); } catch ( \Throwable $e ) { return null; }
		$o = is_array( $o ) ? $o : array();
		$iv = isset( $o['intervals'] ) && is_array( $o['intervals'] ) ? array_values( array_intersect( Field::INTERVALS, $o['intervals'] ) ) : array();
		if ( ! $iv ) return null;
		$b = function ( $k ) use ( $o ) { return ! empty( $o[ $k ] ); };
		return array( 'intervals' => $iv, 'trial' => $b( 'trial' ), 'setup_fee' => $b( 'setup_fee' ), 'coupon_every' => $b( 'coupon_every' ),
			'zero_first' => $b( 'zero_first' ), 'count' => isset( $o['count'] ) && in_array( $o['count'], array( 'native', 'end_after' ), true ) ? $o['count'] : 'efb',
			'max_count' => isset( $o['max_count'] ) ? max( 0, (int) $o['max_count'] ) : 0, 'portal' => $b( 'portal' ) );
	}

	/**
	 * Why this gateway cannot run the form's recurring setting ('' = it can): recurring_unsupported (no native
	 * subscriptions), recurring_interval, recurring_trial, recurring_setup_fee, recurring_coupon_every, recurring_count.
	 * $quote_first_zero: the first payment of this quote is 0 (needs zero_first).
	 */
	public static function misfit( $gw, array $rec, $quote_first_zero = false, $s = null ) {
		return Field::recurring_misfit( self::options( $gw, $s ), $rec, (bool) $quote_first_zero );
	}

	/* ------------------------------------------------------------------ the subscription's own data (next_json['sub']) */

	public static function data( array $sp ) {
		$n = is_string( $sp['next_json'] ?? null ) && $sp['next_json'] !== '' ? json_decode( $sp['next_json'], true ) : array();
		$d = is_array( $n ) && isset( $n['sub'] ) && is_array( $n['sub'] ) ? $n['sub'] : array();
		return $d + array( 'status' => 'pending', 'next_at' => null, 'canceled_at' => null, 'by' => '', 'ending' => '', 'customer_ref' => '',
			'paid' => 0, 'failed' => 0, 'checked_at' => null, 'mailed' => array(), 'ends_at' => null, 'start_tries' => 0, 'start_retry_at' => null, 'start_error' => '' );
	}

	private static function save( array $sp, array $d ) {
		$cur = Store::get( $sp['id'] );
		$n = $cur && is_string( $cur['next_json'] ) && $cur['next_json'] !== '' ? json_decode( $cur['next_json'], true ) : array();
		$n = is_array( $n ) ? $n : array();
		$n['sub'] = $d;
		$n['sub_closed'] = in_array( isset( $d['status'] ) ? $d['status'] : '', self::OPEN, true ) ? 0 : 1; // S2: due() leaves closed ones out
		Store::update( $sp['id'], array( 'next_json' => wp_json_encode_efb_pay( $n ) ) );
	}

	/** The plan part of the stored quote (Pricing 'recurring'), or null. */
	public static function plan( array $sp ) {
		$q = is_string( $sp['quote'] ?? null ) ? json_decode( $sp['quote'], true ) : ( is_array( $sp['quote'] ?? null ) ? $sp['quote'] : null );
		return is_array( $q ) && isset( $q['recurring'] ) && is_array( $q['recurring'] ) ? $q['recurring'] : null;
	}

	/** The subscription row of a payment (itself, or the parent of a renewal). */
	public static function of( array $p ) {
		if ( ( $p['kind'] ?? '' ) === 'subscription' ) return $p;
		if ( ( $p['kind'] ?? '' ) === 'renewal' && ! empty( $p['parent_id'] ) ) return Store::get( (int) $p['parent_id'] );
		return null;
	}

	/** The subscription row with this provider reference. */
	public static function find( $gateway, $sub_ref ) {
		global $wpdb;
		if ( ! is_string( $sub_ref ) || $sub_ref === '' ) return null;
		$t = Store::table( 'emsfb_pmt_' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE gateway = %s AND gateway_sub_ref = %s AND kind = 'subscription' ORDER BY id DESC LIMIT 1", (string) $gateway, $sub_ref ), ARRAY_A );
		return $r ? Store::get( (int) $r['id'] ) : null;
	}

	/** The renewals of a subscription, newest first. */
	public static function renewals( $sub_id, $limit = 200 ) {
		global $wpdb;
		$t = Store::table( 'emsfb_pmt_' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE parent_id = %d AND kind = 'renewal' ORDER BY id DESC LIMIT %d", (int) $sub_id, (int) $limit ), ARRAY_A );
		return array_values( array_filter( array_map( function ( $r ) { return Store::get( (int) $r['id'] ); }, $rows ) ) );
	}

	/**
	 * P2 review 2 S1: the renewals EFB has recorded as paid (paid, partly or fully refunded later), from its own rows:
	 * a provider lists only its latest charges (Stripe: 24 invoices), so a count read from that list stops growing.
	 */
	public static function paid_count( $sub_id ) {
		global $wpdb;
		$t = Store::table( 'emsfb_pmt_' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE parent_id = %d AND kind = 'renewal' AND status IN ('paid','partially_refunded','refunded')", (int) $sub_id ) );
	}

	/** Subscriptions the daily check should read (open, not read for 20 hours), oldest check first. */
	public static function due( $limit = 25 ) {
		global $wpdb;
		$t = Store::table( 'emsfb_pmt_' );
		$out = array(); $mark = array();
		// P2 review 2 S2: a closed subscription is never read again, so its old check time would always sort first and,
		// after about 100 of them, fill the whole page. Closed ones carry a mark in next_json (set by save(); an older row
		// is marked here the first time it is met) that the query leaves out, and the pages go on until $limit are found.
		$closed = '%' . $wpdb->esc_like( '"sub_closed":1' ) . '%';
		for ( $page = 0; $page < 20 && count( $out ) < $limit; $page++ ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE kind = 'subscription' AND status IN ('paid','partially_refunded') AND gateway_sub_ref <> '' AND ( next_json IS NULL OR next_json NOT LIKE %s ) ORDER BY last_checked_at IS NOT NULL, last_checked_at ASC, id ASC LIMIT %d OFFSET %d", $closed, 100, $page * 100 ), ARRAY_A );
			foreach ( $rows as $r ) {
				$sp = Store::get( (int) $r['id'] );
				if ( ! $sp ) continue;
				$d = self::data( $sp );
				if ( ! in_array( $d['status'], self::OPEN, true ) ) { $mark[] = array( $sp, $d ); continue; }
				if ( $d['checked_at'] && (int) $d['checked_at'] > Store::time() - 20 * 3600 ) continue;
				$out[] = $sp;
				if ( count( $out ) >= $limit ) break;
			}
			if ( count( $rows ) < 100 ) break;
		}
		foreach ( $mark as $m ) self::save( $m[0], $m[1] ); // after the pages, so the OFFSET stays right
		return $out;
	}

	/**
	 * P2 review 2 S5/S10: paid first payments whose subscription could not be started yet (a temporary error of the
	 * provider) and whose next try is due.
	 */
	public static function start_due( $limit = 10 ) {
		global $wpdb;
		$t = Store::table( 'emsfb_pmt_' );
		$retry = '%' . $wpdb->esc_like( '"start_retry_at":' ) . '%';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE kind = 'subscription' AND status IN ('paid','partially_refunded') AND gateway_sub_ref = '' AND next_json LIKE %s ORDER BY id ASC LIMIT %d", $retry, 200 ), ARRAY_A );
		$out = array();
		foreach ( $rows as $r ) {
			$sp = Store::get( (int) $r['id'] );
			if ( ! $sp ) continue;
			$d = self::data( $sp );
			if ( $d['status'] !== 'pending' || empty( $d['start_retry_at'] ) || (int) $d['start_retry_at'] > Store::time() ) continue;
			$out[] = $sp;
			if ( count( $out ) >= $limit ) break;
		}
		return $out;
	}

	/* ------------------------------------------------------------------ first payment paid */

	/**
	 * efb_payment_paid of a subscription's first payment: a gateway that only took the first payment starts the
	 * subscription now (start_subscription()), then the subscription is read (status, next charge).
	 */
	public static function on_paid( $p, $ctx = array() ) {
		if ( ! is_array( $p ) || ( $p['kind'] ?? '' ) !== 'subscription' ) return;
		$gw = Registry::get( $p['gateway'] );
		if ( ! $gw ) return;
		$s = Settings::load( $p['gateway'] );
		$p = Store::get( $p['id'] );
		if ( (string) $p['gateway_sub_ref'] === '' && method_exists( $gw, 'start_subscription' ) && ! self::start( $gw, $s, $p, 'api' ) ) return;
		$p = Store::get( $p['id'] );
		if ( (string) $p['gateway_sub_ref'] !== '' ) self::sync( $p, 'api' );
	}

	/** Seconds before each new try to start a subscription after a temporary error (P2 review 2 S5/S10). */
	const START_BACKOFF = array( 300, 3600, 6 * 3600, 24 * 3600, 48 * 3600 );

	/** A provider error worth another try: unreachable, 5xx, 429 or an exception (the same rule as on_webhook()). */
	public static function retryable( $error ) {
		$error = (string) $error;
		return strpos( $error, 'network' ) === 0 || (bool) preg_match( '/^http_(5\d\d|429)$/', $error ) || $error === 'exception' || $error === 'timeout';
	}

	/**
	 * start_subscription() once. A temporary error keeps the subscription "Starting" and plans the next try (backoff,
	 * START_BACKOFF; the daily check is the safety net); the owner sees it on the payment and the payer is told only
	 * when every try failed or the provider refused. Safe to repeat: the gateways send an idempotency key.
	 *
	 * @return bool true when it started (or there was nothing to start)
	 */
	public static function start( Gateway $gw, Settings $s, array $p, $source ) {
		$plan = self::plan( $p );
		$c = new Checkout_Context( array( 'webhook_url' => Service::webhook_url( $p['gateway'] ), 'locale' => (string) $p['locale'], 'payer_email' => (string) $p['payer_email'],
			'metadata' => array( 'efb_uid' => $p['uid'], 'form_id' => (int) $p['form_id'], 'track' => $p['track'] ) ) );
		$c->recurring = self::context_plan( $p, $plan );
		try { $r = $gw->start_subscription( new Payment( $p ), $s, $c ); } catch ( \Throwable $e ) { $r = Result::fail( 'exception', Redactor::redact_string( $e->getMessage() ) ); }
		$d = self::data( $p );
		if ( $r instanceof Result && $r->ok && (string) $r->sub_ref !== '' ) {
			Store::update( $p['id'], array( 'gateway_sub_ref' => substr( (string) $r->sub_ref, 0, 100 ) ) );
			Store::log_event( $p['id'], $p['gateway'], $source, array( 'type' => 'subscription_started', 'note' => 'sub ' . $r->sub_ref . ( $d['start_tries'] ? ' (try ' . ( (int) $d['start_tries'] + 1 ) . ')' : '' ) ) );
			if ( $d['start_tries'] || $d['start_retry_at'] ) {
				$d['start_retry_at'] = null; $d['start_error'] = '';
				self::save( Store::get( $p['id'] ), $d );
			}
			return true;
		}
		if ( ! $r instanceof Result || $r->unsupported ) return true;
		$err = Redactor::redact_string( $r->error . ' ' . $r->message );
		$tries = (int) $d['start_tries'] + 1;
		if ( self::retryable( $r->error ) && $tries <= count( self::START_BACKOFF ) ) {
			$d['start_tries'] = $tries;
			$d['start_retry_at'] = Store::time() + self::START_BACKOFF[ $tries - 1 ];
			$d['start_error'] = Field::text( (string) $r->error, 60 );
			self::save( $p, $d );
			Store::log_event( $p['id'], $p['gateway'], $source, array( 'type' => 'subscription_start_retry', 'note' => $err . ' · try ' . $tries . ' of ' . ( count( self::START_BACKOFF ) + 1 ) ) );
			if ( function_exists( 'wp_schedule_single_event' ) ) wp_schedule_single_event( (int) $d['start_retry_at'] + 5, 'emsfb_pmt_subs_start' );
			self::update_entry( Store::get( $p['id'] ) );
			return false;
		}
		$d['status'] = 'failed';
		$d['start_retry_at'] = null;
		$d['start_error'] = Field::text( (string) $r->error, 60 );
		self::save( $p, $d );
		Store::log_event( $p['id'], $p['gateway'], $source, array( 'type' => 'subscription_failed', 'note' => $err ) );
		self::mail( 'start_failed', Store::get( $p['id'] ) );
		self::update_entry( Store::get( $p['id'] ) );
		return false;
	}

	/** emsfb_pmt_subs_start (and the daily check): the subscriptions whose next try to start is due. */
	public static function retry_starts( $limit = 10 ) {
		if ( ! Store::ready() ) return 0;
		$n = 0;
		foreach ( self::start_due( $limit ) as $p ) {
			$gw = Registry::get( $p['gateway'] );
			if ( ! $gw || ! method_exists( $gw, 'start_subscription' ) ) continue;
			$n++;
			if ( self::start( $gw, Settings::load( $p['gateway'] ), $p, 'cron' ) ) {
				$p = Store::get( $p['id'] );
				if ( (string) $p['gateway_sub_ref'] !== '' ) self::sync( $p, 'cron' );
			}
		}
		return $n;
	}

	/** The plan as Checkout_Context::$recurring (the stored quote's 'recurring' plus a label and the start). */
	public static function context_plan( array $p, $plan ) {
		if ( ! is_array( $plan ) ) return null;
		$form = Service::form_rows( $p['form_id'] );
		$name = is_array( $form ) && isset( $form[0]['formName'] ) && is_string( $form[0]['formName'] ) ? str_replace( '@efb@dq#', '"', $form[0]['formName'] ) : '';
		$plan['label'] = Field::text( $name !== '' ? $name : __( 'Subscription', 'easy-form-builder' ), 120 );
		$plan['start_at'] = Store::time();
		return $plan;
	}

	/* ------------------------------------------------------------------ sync */

	/**
	 * Reads the subscription at the provider and applies it: status, next charge, every charge as a renewal (once),
	 * the end after the last of "count" payments, the payer's and the owner's e-mails (once each).
	 *
	 * @return array{ok:bool,error:string,status:string}
	 */
	public static function sync( array $sp, $source ) {
		$gw = Registry::get( $sp['gateway'] );
		if ( ! $gw || ! method_exists( $gw, 'fetch_subscription' ) ) return array( 'ok' => false, 'error' => 'no_gateway', 'status' => '' );
		$s = Settings::load( $sp['gateway'] );
		try { $st = $gw->fetch_subscription( new Payment( $sp ), $s ); } catch ( \Throwable $e ) { $st = Subscription_State::error( 'exception' ); }
		Store::touch_checked( $sp['id'] );
		$d = self::data( $sp );
		if ( ! $st instanceof Subscription_State || ! $st->ok ) {
			$err = $st instanceof Subscription_State ? $st->error : 'bad_result';
			Store::log_event( $sp['id'], $sp['gateway'], $source, array( 'type' => $st instanceof Subscription_State && $st->mismatch ? 'mismatch' : 'subscription_fetch_failed', 'note' => Redactor::redact_string( (string) $err ) ) );
			return array( 'ok' => false, 'error' => (string) $err, 'status' => $d['status'], 'mismatch' => $st instanceof Subscription_State && $st->mismatch );
		}
		$before = $d['status'];
		$plan = self::plan( $sp );
		// Every charge the provider lists, once.
		$failed_new = array();
		foreach ( (array) $st->charges as $c ) {
			if ( ! is_array( $c ) || empty( $c['ref'] ) || ! empty( $c['first'] ) ) continue;
			$r = self::record_charge( $sp, $c, $plan, $source );
			if ( ! $r ) continue;
			if ( $r['new_status'] === 'failed' ) $failed_new[] = $r['row'];
		}
		$status = in_array( $st->status, Subscription_State::STATUSES, true ) ? $st->status : $before;
		if ( $status === 'canceled' && $d['ending'] === 'count' ) $status = 'completed';
		// P2 review 2 S1: the paid renewals EFB recorded (its own rows), not the provider's latest page of charges.
		$d['paid'] = max( (int) $d['paid'], self::paid_count( $sp['id'] ) );
		$d['failed'] = (int) $d['failed'] + count( $failed_new );
		// P2 review 2 S0: an end at the period's end that was undone at the provider (Renew in its portal, "Don't
		// cancel" in its dashboard) is undone here too, so the count check, the cancel and the next date work again.
		if ( $d['ending'] !== '' && in_array( $status, self::OPEN, true ) && ! $st->cancel_at_period_end ) {
			Store::log_event( $sp['id'], $sp['gateway'], $source, array( 'type' => 'subscription_resumed', 'note' => 'the provider no longer ends it (' . $d['ending'] . ')' ) );
			$d['ending'] = '';
		}
		if ( $st->cancel_at_period_end && $d['ending'] === '' ) $d['ending'] = 'cancel';
		$d['ends_at'] = $st->ends_at ? (int) $st->ends_at : null;
		$d['next_at'] = in_array( $status, array( 'canceled', 'completed', 'failed' ), true ) || $d['ending'] !== '' ? null : ( $st->next_at ? (int) $st->next_at : null );
		if ( $st->canceled_at && ! $d['canceled_at'] ) $d['canceled_at'] = (int) $st->canceled_at;
		if ( in_array( $status, array( 'canceled', 'completed' ), true ) && ! $d['canceled_at'] ) $d['canceled_at'] = Store::time();
		if ( $status === 'canceled' && $d['by'] === '' ) $d['by'] = 'provider';
		if ( $st->customer_ref !== '' ) $d['customer_ref'] = substr( (string) $st->customer_ref, 0, 100 );
		$d['status'] = $status;
		$d['checked_at'] = Store::time();
		self::save( $sp, $d );
		if ( $status !== $before ) Store::log_event( $sp['id'], $sp['gateway'], $source, array( 'type' => 'subscription_status', 'from_status' => substr( $before, 0, 20 ), 'to_status' => substr( $status, 0, 20 ), 'verified' => 1 ) );
		if ( $st->note !== '' ) Store::log_event( $sp['id'], $sp['gateway'], $source, array( 'type' => 'note', 'note' => Field::text( (string) $st->note, 200 ) ) );
		$sp = Store::get( $sp['id'] );
		$o = self::options( $gw, $s );
		// P2 review 2 S9: the provider ends it by itself after the last payment (Stripe: cancel_at), set at the first
		// read and again whenever a read shows no end (removed at the provider), so no late read can cost the payer.
		if ( $plan && (int) $plan['count'] > 0 && $o && $o['count'] === 'end_after' && in_array( $status, array( 'active', 'trialing', 'past_due' ), true ) && $d['ending'] === '' && ! $st->ends_at ) {
			try { $er = $gw->end_after( new Payment( $sp ), $s, $plan ); } catch ( \Throwable $e ) { $er = Result::fail( 'exception', Redactor::redact_string( $e->getMessage() ) ); }
			if ( $er instanceof Result && $er->ok ) Store::log_event( $sp['id'], $sp['gateway'], $source, array( 'type' => 'subscription_end_set', 'note' => 'ends by itself after ' . (int) $plan['count'] . ' payments' . ( $er->message !== '' ? ' (' . Field::text( $er->message, 80 ) . ')' : '' ) ) );
			elseif ( $er instanceof Result && ! $er->unsupported ) Store::log_event( $sp['id'], $sp['gateway'], $source, array( 'type' => 'subscription_end_failed', 'note' => Redactor::redact_string( $er->error . ' ' . $er->message ) ) );
		}
		// "count" payments: EFB stops a subscription whose provider cannot stop by itself (and is the backstop of end_after).
		if ( $plan && (int) $plan['count'] > 0 && in_array( $status, array( 'active', 'trialing', 'past_due' ), true ) && $d['ending'] === '' ) {
			$periods = ( (int) $plan['trial_days'] > 0 ? 0 : 1 ) + $d['paid'];
			if ( $periods >= (int) $plan['count'] && ( ! $o || $o['count'] !== 'native' ) ) {
				$r = self::cancel_at_provider( $gw, $s, $sp, true );
				$d = self::data( Store::get( $sp['id'] ) );
				if ( $r->ok ) {
					$d['ending'] = 'count';
					$d['next_at'] = null;
					self::save( $sp, $d );
					Store::log_event( $sp['id'], $sp['gateway'], $source, array( 'type' => 'subscription_count_reached', 'note' => $periods . ' of ' . (int) $plan['count'] ) );
				} else {
					Store::log_event( $sp['id'], $sp['gateway'], $source, array( 'type' => 'subscription_cancel_failed', 'note' => Redactor::redact_string( $r->error . ' ' . $r->message ) ) );
				}
			}
		}
		$sp = Store::get( $sp['id'] );
		foreach ( $failed_new as $row ) self::mail( 'renewal_failed', $sp, $row );
		if ( in_array( $status, array( 'canceled', 'completed' ), true ) && $before !== $status ) self::mail( $status, $sp );
		self::update_entry( $sp );
		if ( function_exists( 'do_action' ) && $status !== $before ) do_action( 'efb_subscription_status_changed', $sp, $before, $status, $source );
		return array( 'ok' => true, 'error' => '', 'status' => $status );
	}

	/** A charge of the provider as a renewal row (inserted once; its status only moves forward). */
	private static function record_charge( array $sp, array $c, $plan, $source ) {
		$st = isset( $c['status'] ) ? (string) $c['status'] : '';
		if ( ! in_array( $st, array( 'paid', 'failed', 'refunded', 'partially_refunded' ), true ) ) return null; // pending: recorded once it ends
		$ref = substr( (string) $c['ref'], 0, 100 );
		$h = hash( 'sha256', $sp['gateway'] . '|' . $sp['gateway_sub_ref'] . '|' . $ref );
		$attempt = substr( $h, 0, 8 ) . '-' . substr( $h, 8, 4 ) . '-' . substr( $h, 12, 4 ) . '-' . substr( $h, 16, 4 ) . '-' . substr( $h, 20, 12 );
		$cur = isset( $c['currency'] ) && $c['currency'] !== '' ? strtoupper( (string) $c['currency'] ) : $sp['currency'];
		$amount = isset( $c['amount_minor'] ) ? max( 0, (int) $c['amount_minor'] ) : ( $plan ? (int) $plan['renewal_minor'] : 0 );
		$row = Store::find_by_attempt( (int) $sp['form_id'], $attempt );
		$is_new = false;
		if ( ! $row ) {
			$row = Store::insert( array(
				'form_id'         => (int) $sp['form_id'],
				'field_id'        => (string) $sp['field_id'],
				'msg_id'          => (int) $sp['msg_id'],
				'track'           => (string) $sp['track'],
				'gateway'         => (string) $sp['gateway'],
				'mode'            => (string) $sp['mode'],
				'kind'            => 'renewal',
				'parent_id'       => (int) $sp['id'],
				'amount_minor'    => $amount,
				'currency'        => $cur,
				'quote'           => wp_json_encode_efb_pay( self::renewal_quote( $sp, $plan, $amount, $cur ) ),
				'coupon_code'     => $plan && $plan['coupon_mode'] === 'all' ? (string) $sp['coupon_code'] : '',
				'attempt_key'     => $attempt,
				'gateway_ref'     => $ref,
				'gateway_sub_ref' => (string) $sp['gateway_sub_ref'],
				'payer_email'     => (string) $sp['payer_email'],
				'payer_name'      => (string) $sp['payer_name'],
				'locale'          => (string) $sp['locale'],
			) );
			if ( ! $row ) $row = Store::find_by_attempt( (int) $sp['form_id'], $attempt ); // another request inserted it first
			else {
				$is_new = true;
				Store::log_event( $row['id'], $row['gateway'], $source, array( 'type' => 'renewal', 'to_status' => 'created', 'note' => 'of #' . (int) $sp['id'] . ' ref ' . $ref ) );
			}
			if ( ! $row ) return null;
		}
		$from = $row['status'];
		$target = $st;
		$fields = array();
		if ( $st === 'paid' || $st === 'refunded' || $st === 'partially_refunded' ) {
			$fields['paid_at'] = ! empty( $c['paid_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $c['paid_at'] ) : Store::now();
			if ( in_array( $from, array( 'created', 'pending', 'failed' ), true ) ) {
				self::step( $row, 'paid', $fields, $source );
				$row = Store::get( $row['id'] );
			}
			if ( $st !== 'paid' ) {
				$ref_m = isset( $c['refunded_minor'] ) ? min( (int) $row['amount_minor'], max( 0, (int) $c['refunded_minor'] ) ) : (int) $row['amount_minor'];
				if ( $st === 'refunded' || $ref_m > (int) $row['refunded_minor'] ) self::step( $row, $st, array( 'refunded_minor' => $st === 'refunded' ? (int) $row['amount_minor'] : $ref_m ), $source );
			}
		} elseif ( $st === 'failed' && in_array( $from, array( 'created', 'pending' ), true ) ) {
			self::step( $row, 'failed', array(), $source );
		}
		$row = Store::get( $row['id'] );
		$new_status = $row['status'] !== $from || $is_new ? $row['status'] : '';
		if ( $new_status === 'paid' && $from !== 'paid' && empty( $row['finalized_at'] ) ) self::renewal_paid( $sp, $row );
		return array( 'row' => $row, 'new_status' => $new_status );
	}

	private static function step( array $row, $to, array $fields, $source ) {
		if ( $row['status'] === 'created' && $to !== 'failed' && $to !== 'pending' ) {
			Store::transition( $row['id'], 'pending' );
			$row['status'] = 'pending';
		}
		$ok = Store::transition( $row['id'], $to, $fields );
		Store::log_event( $row['id'], $row['gateway'], $source, array( 'type' => $ok ? 'transition' : 'transition_skipped', 'from_status' => $row['status'], 'to_status' => $to, 'verified' => 1 ) );
		if ( $ok && function_exists( 'do_action' ) ) do_action( 'efb_payment_status_changed', Store::get( $row['id'] ), $row['status'], $to, $source );
		return $ok;
	}

	/** A paid renewal: its receipt (once) and efb_payment_renewal_paid. */
	private static function renewal_paid( array $sp, array $row ) {
		$form = Service::form_rows( $sp['form_id'] );
		$rows = self::entry_rows( $sp );
		if ( class_exists( __NAMESPACE__ . '\\Receipt' ) ) Receipt::on_paid( $row, array( 'form' => is_array( $form ) ? $form : array(), 'rows' => $rows ) );
		if ( function_exists( 'do_action' ) ) do_action( 'efb_payment_renewal_paid', $row, $sp );
	}

	/** A renewal's quote: the period's items, the renewal's discount and tax (the receipt shows it). */
	public static function renewal_quote( array $sp, $plan, $amount, $cur ) {
		if ( ! is_array( $plan ) ) return array( 'currency' => $cur, 'items' => array(), 'subtotal_minor' => $amount, 'discount_minor' => 0, 'tax_minor' => 0, 'tax_inclusive_minor' => 0, 'fee_minor' => 0, 'total_minor' => $amount );
		$q = json_decode( (string) $sp['quote'], true );
		$q = is_array( $q ) ? $q : array();
		$out = array( 'ok' => true, 'currency' => $cur, 'items' => isset( $plan['period_items'] ) && is_array( $plan['period_items'] ) ? $plan['period_items'] : array(),
			'subtotal_minor' => (int) $plan['period_subtotal_minor'], 'discount_minor' => (int) $plan['renewal_discount_minor'], 'coupon' => $plan['coupon_mode'] === 'all' && isset( $q['coupon'] ) ? $q['coupon'] : null,
			'tax_minor' => (int) $plan['renewal_tax_minor'], 'tax_inclusive_minor' => (int) $plan['renewal_tax_inclusive_minor'], 'fee_minor' => 0, 'total_minor' => (int) $amount, 'renewal_of' => (string) $sp['uid'] );
		foreach ( array( 'tax_rate', 'tax_mode', 'tax_label' ) as $k ) if ( isset( $q[ $k ] ) ) $out[ $k ] = $q[ $k ];
		if ( (int) $amount !== (int) $plan['renewal_minor'] ) {
			// The provider charged another amount (e.g. a change made in its dashboard): one line with what was charged.
			$out['items'] = array( array( 'id' => 'renewal', 'label' => __( 'Renewal', 'easy-form-builder' ), 'qty' => 1, 'unit_minor' => (int) $amount, 'total_minor' => (int) $amount, 'kind' => 'renewal' ) );
			$out['subtotal_minor'] = (int) $amount; $out['discount_minor'] = 0; $out['tax_minor'] = 0; $out['tax_inclusive_minor'] = 0; $out['coupon'] = null;
		}
		return $out;
	}

	/* ------------------------------------------------------------------ cancel */

	private static function cancel_at_provider( Gateway $gw, Settings $s, array $sp, $at_period_end ) {
		try { $r = $gw->cancel_subscription( new Payment( $sp ), $s, (bool) $at_period_end ); } catch ( \Throwable $e ) { $r = Result::fail( 'exception', Redactor::redact_string( $e->getMessage() ) ); }
		return $r instanceof Result ? $r : Result::fail( 'bad_result' );
	}

	/**
	 * The owner (admin) or the payer (signed page) stops a subscription at the provider, then it is read again.
	 * The payer's cancel keeps the paid period where the gateway can (at_period_end).
	 *
	 * @return array{ok:bool,error:string,message:string}
	 */
	public static function cancel( array $sp, $by, $user_id = 0 ) {
		$sp = self::of( $sp );
		if ( ! $sp ) return array( 'ok' => false, 'error' => 'not_subscription', 'message' => '' );
		$d = self::data( $sp );
		// P2 review 2 S0: the owner can still stop at once a subscription that ends at the end of its period.
		if ( ! in_array( $d['status'], self::OPEN, true ) || ( $d['ending'] !== '' && $by === 'payer' ) ) return array( 'ok' => false, 'error' => 'not_active', 'message' => '' );
		if ( (string) $sp['gateway_sub_ref'] === '' ) return array( 'ok' => false, 'error' => 'not_started', 'message' => '' );
		$gw = Registry::get( $sp['gateway'] );
		if ( ! $gw ) return array( 'ok' => false, 'error' => 'no_gateway', 'message' => '' );
		$s = Settings::load( $sp['gateway'] );
		$at_end = $by === 'payer';
		$r = self::cancel_at_provider( $gw, $s, $sp, $at_end );
		if ( ! $r->ok ) {
			Store::log_event( $sp['id'], $sp['gateway'], $by === 'payer' ? 'return' : 'admin', array( 'type' => 'subscription_cancel_failed', 'note' => Redactor::redact_string( $r->error . ' ' . $r->message ) ) );
			return array( 'ok' => false, 'error' => $r->unsupported ? 'unsupported' : ( $r->error !== '' ? $r->error : 'gateway_error' ), 'message' => Field::text( (string) $r->message, 300 ) );
		}
		$d['by'] = $by === 'payer' ? 'payer' : 'admin';
		if ( $at_end ) $d['ending'] = 'cancel';
		self::save( $sp, $d );
		Store::log_event( $sp['id'], $sp['gateway'], $by === 'payer' ? 'return' : 'admin', array( 'type' => 'subscription_cancel', 'note' => ( $by === 'payer' ? 'by the payer' : 'by user ' . (int) $user_id ) . ( $at_end ? ', at the end of the period' : '' ) ) );
		$res = self::sync( Store::get( $sp['id'] ), $by === 'payer' ? 'return' : 'admin' );
		if ( ! $res['ok'] && ! $at_end ) {
			// The provider confirmed the cancel; its read failed: EFB records it, the daily check reads it later.
			$d = self::data( Store::get( $sp['id'] ) );
			$d['status'] = 'canceled'; $d['next_at'] = null; $d['canceled_at'] = Store::time();
			self::save( $sp, $d );
			self::mail( 'canceled', Store::get( $sp['id'] ) );
			self::update_entry( Store::get( $sp['id'] ) );
		}
		return array( 'ok' => true, 'error' => '', 'message' => '' );
	}

	/* ------------------------------------------------------------------ webhook, daily check */

	/**
	 * Service::handle_webhook() for an event about a subscription: $sub_ref from the event (or the gateway); the
	 * subscription row is read again. @return string 'none' (not ours) | 'ok' | 'retry' (provider unreachable)
	 */
	public static function on_webhook( $slug, $sub_ref ) {
		$sp = self::find( $slug, (string) $sub_ref );
		if ( ! $sp && function_exists( 'apply_filters' ) ) {
			// Legacy_Migration: a subscription started by an older add-on (its own table) may be adopted here.
			$adopted = apply_filters( 'efb_payment_unknown_subscription', null, $slug, (string) $sub_ref );
			if ( is_array( $adopted ) && isset( $adopted['id'] ) ) $sp = Store::get( (int) $adopted['id'] );
		}
		if ( ! $sp ) return 'none';
		$r = self::sync( $sp, 'webhook' );
		if ( ! $r['ok'] && empty( $r['mismatch'] ) && ( strpos( $r['error'], 'network' ) === 0 || preg_match( '/^http_(5\d\d|429)$/', $r['error'] ) || $r['error'] === 'exception' ) ) return 'retry';
		return 'ok';
	}

	/** Once a day: open subscriptions are read again (providers without status webhooks; lost events). */
	public static function daily( $limit = 25 ) {
		if ( ! Store::ready() || get_transient( 'emsfb_pmt_subs_lock' ) ) return 0;
		set_transient( 'emsfb_pmt_subs_lock', 1, 300 );
		$n = 0; $stopped = array();
		try {
			self::retry_starts(); // P2 review 2 S5/S10: the safety net of the planned tries
			foreach ( self::due( $limit ) as $sp ) {
				if ( isset( $stopped[ $sp['gateway'] ] ) ) continue;
				$r = self::sync( $sp, 'cron' );
				$n++;
				if ( ! $r['ok'] && ( strpos( $r['error'], 'network' ) === 0 || in_array( $r['error'], array( 'http_401', 'http_403', 'http_429', 'exception' ), true ) ) ) $stopped[ $sp['gateway'] ] = 1;
			}
		} finally {
			delete_transient( 'emsfb_pmt_subs_lock' );
		}
		return $n;
	}

	/* ------------------------------------------------------------------ texts, entry, e-mail tags */

	public static function status_label( $s ) {
		switch ( $s ) {
			case 'pending': return __( 'Starting', 'easy-form-builder' );
			case 'trialing': return __( 'Trial', 'easy-form-builder' );
			case 'active': return __( 'Active', 'easy-form-builder' );
			case 'past_due': return __( 'Payment overdue', 'easy-form-builder' );
			case 'canceled': return __( 'Canceled', 'easy-form-builder' );
			case 'completed': return __( 'Completed', 'easy-form-builder' );
			case 'failed': return __( 'Not started', 'easy-form-builder' );
		}
		return (string) $s;
	}

	/** "every month", "every week" … */
	public static function interval_label( $iv ) {
		switch ( $iv ) {
			case 'day': return __( 'every day', 'easy-form-builder' );
			case 'week': return __( 'every week', 'easy-form-builder' );
			case 'month': return __( 'every month', 'easy-form-builder' );
			case 'year': return __( 'every year', 'easy-form-builder' );
		}
		return '';
	}

	public static function date_label( $ts, $locale = '' ) {
		if ( ! $ts ) return '';
		return function_exists( 'wp_date' ) ? (string) wp_date( get_option( 'date_format' ), (int) $ts ) : gmdate( 'Y-m-d', (int) $ts );
	}

	/** The values of the e-mail tags {subscription_status} and {next_payment_date} for an entry's payment row. */
	public static function tags_of( array $sp ) {
		$d = self::data( $sp );
		return array( 'subscription_status' => self::status_label( $d['status'] ), 'next_payment_date' => self::date_label( $d['next_at'], (string) $sp['locale'] ) );
	}

	/** The subscription's state on the entry's payment row (viewer, CSV, e-mail tags). */
	public static function update_entry( $sp ) {
		if ( ! is_array( $sp ) ) return;
		$d = self::data( $sp );
		$plan = self::plan( $sp );
		$fields = array( 'sub_status' => $d['status'], 'sub_state' => self::status_label( $d['status'] ), 'sub_next' => $d['next_at'] ? gmdate( 'Y-m-d', (int) $d['next_at'] ) : '-', 'sub_paid' => (string) (int) $d['paid'] );
		if ( $plan ) {
			$fields['sub_interval'] = (string) $plan['interval'];
			$fields['sub_renewal'] = Money::to_decimal_string( (int) $plan['renewal_minor'], $sp['currency'], $sp['gateway'] );
		}
		Service::update_entry( $sp, $fields );
	}

	private static function entry_rows( array $sp ) {
		global $wpdb;
		if ( empty( $sp['msg_id'] ) ) return array();
		$t = $wpdb->prefix . 'emsfb_msg_';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$c = $wpdb->get_var( $wpdb->prepare( "SELECT content FROM `{$t}` WHERE msg_id = %d", (int) $sp['msg_id'] ) );
		$rows = $c ? Service::decode_content( $c ) : null;
		return is_array( $rows ) ? $rows : array();
	}

	/* ------------------------------------------------------------------ e-mails */

	/**
	 * renewal_failed (payer and owner, once per charge), canceled / completed / start_failed (payer and owner, once
	 * per subscription). The payer's text links the manage page.
	 */
	public static function mail( $kind, $sp, $row = null ) {
		if ( ! is_array( $sp ) ) return;
		$key = hash( 'sha256', 'submail|' . $kind . '|' . (int) $sp['id'] . '|' . ( $row ? (int) $row['id'] : 0 ) );
		if ( ! Store::claim_event( 'submail', $key, array( 'payment_id' => (int) $sp['id'], 'source' => 'api', 'type' => 'sub_mail_' . $kind ) ) ) return;
		$form = Service::form_rows( $sp['form_id'] );
		$form0 = is_array( $form ) && isset( $form[0] ) && is_array( $form[0] ) ? $form[0] : array();
		$name = isset( $form0['formName'] ) && is_string( $form0['formName'] ) ? str_replace( '@efb@dq#', '"', $form0['formName'] ) : '';
		$locale = (string) $sp['locale'];
		$switched = $locale !== '' && function_exists( 'switch_to_locale' ) ? switch_to_locale( $locale ) : false;
		$amount = $row ? Money::format( (int) $row['amount_minor'], $row['currency'], $locale, $sp['gateway'] ) : '';
		switch ( $kind ) {
			case 'renewal_failed':
				/* translators: %s: the form's name */
				$sub = sprintf( __( 'Your payment for %s did not go through', 'easy-form-builder' ), $name );
				/* translators: %s: the amount, e.g. €10.00 */
				$msg = sprintf( __( 'We could not take the renewal payment of %s. Please check your payment method; the provider will try again.', 'easy-form-builder' ), $amount );
				break;
			case 'completed':
				/* translators: %s: the form's name */
				$sub = sprintf( __( 'Your subscription to %s is complete', 'easy-form-builder' ), $name );
				$msg = __( 'All payments of your subscription were made. Nothing more will be charged.', 'easy-form-builder' );
				break;
			case 'start_failed':
				/* translators: %s: the form's name */
				$sub = sprintf( __( 'Your subscription to %s could not start', 'easy-form-builder' ), $name );
				$msg = __( 'Your first payment was received, but the payment provider did not start the subscription. The site owner has been told.', 'easy-form-builder' );
				break;
			default:
				/* translators: %s: the form's name */
				$sub = sprintf( __( 'Your subscription to %s was canceled', 'easy-form-builder' ), $name );
				$msg = __( 'Your subscription was canceled. Nothing more will be charged.', 'easy-form-builder' );
		}
		$rtl = class_exists( __NAMESPACE__ . '\\Receipt' ) && Receipt::is_rtl( $locale );
		$link = self::manage_link( $sp );
		$html = '<div dir="' . ( $rtl ? 'rtl' : 'ltr' ) . '" style="text-align:' . ( $rtl ? 'right' : 'left' ) . '"><p style="margin:0 0 12px;line-height:1.6">' . esc_html( $msg ) . '</p>'
			. '<p style="margin:0 0 12px;line-height:1.6">' . esc_html__( 'Confirmation code', 'easy-form-builder' ) . ': <bdi>' . esc_html( (string) $sp['track'] ) . '</bdi></p>'
			. ( in_array( $kind, array( 'renewal_failed' ), true ) ? '<p style="text-align:center;margin:24px 0"><a href="' . esc_url( $link ) . '" style="display:inline-block;padding:12px 28px;border-radius:8px;background:#3644d2;color:#ffffff;text-decoration:none;font-weight:600">' . esc_html__( 'Manage your subscription', 'easy-form-builder' ) . '</a></p>' : '' )
			. '</div>';
		$rows = self::entry_rows( $sp );
		$to = class_exists( __NAMESPACE__ . '\\Receipt' ) ? Receipt::recipient( $sp, $form0, $rows ) : (string) $sp['payer_email'];
		$fn = function_exists( 'get_efbFunction' ) ? get_efbFunction() : null;
		$sent = false;
		if ( $to !== '' && $fn && method_exists( $fn, 'send_email_state_new' ) ) {
			$sent = $fn->send_email_state_new( $to, Field::text( $sub, 200 ), $html, $fn->is_efb_pro( 1 ), 'paySubscription', 'null', 'null' );
		}
		if ( $switched && function_exists( 'restore_previous_locale' ) ) restore_previous_locale();
		Store::log_event( (int) $sp['id'], 'submail', 'api', array( 'type' => 'sub_mail_' . $kind, 'note' => $sent && $sent !== 'n' ? 'sent' : 'not sent' ) );
		if ( $kind !== 'canceled' || self::data( $sp )['by'] !== 'admin' ) {
			if ( function_exists( 'wp_mail' ) ) {
				$prefix = $sp['mode'] !== 'live' ? '[TEST] ' : '';
				/* translators: 1: the subscription's status, e.g. Canceled; 2: the confirmation code */
				$subject = $prefix . sprintf( __( 'Subscription %1$s (%2$s)', 'easy-form-builder' ), $kind === 'renewal_failed' ? __( 'renewal failed', 'easy-form-builder' ) : self::status_label( $kind === 'start_failed' ? 'failed' : $kind ), (string) $sp['track'] );
				wp_mail( get_option( 'admin_email' ), $subject, $subject . "\n\n" . $sp['gateway'] . ' ' . $sp['gateway_sub_ref'] . ( $amount !== '' ? "\n" . $amount : '' ) );
			}
		}
	}

	/* ------------------------------------------------------------------ the payer's page */

	public static function sig( array $sp ) {
		return Service::sign( (string) $sp['uid'], 'subscription|' . (string) $sp['gateway'] );
	}

	/** The signed address of the payer's page (status, next charge, cancel). */
	public static function manage_link( array $sp ) {
		return add_query_arg( array( 'p' => $sp['uid'], 's' => self::sig( $sp ) ), rest_url( 'Emsfb/v1/payments/subscription' ) );
	}

	/**
	 * GET payments/subscription?p&s: the page. POST with confirm=1: cancel (payer). With go=portal: a 303 to the
	 * provider's portal when the gateway has one and the owner switched it on.
	 */
	public static function rest( \WP_REST_Request $r ) {
		if ( function_exists( 'nocache_headers' ) ) nocache_headers();
		$sp = Service::rate_ok( 'sb', 30 ) && Store::ready() ? Store::find_by_uid( (string) $r->get_param( 'p' ) ) : null;
		$ok = $sp && ( $sp['kind'] ?? '' ) === 'subscription' && hash_equals( self::sig( $sp ), (string) $r->get_param( 's' ) );
		if ( ! $ok ) return self::send( self::page( null, '' ), 404 );
		$note = '';
		if ( strtoupper( $r->get_method() ) === 'POST' && (string) $r->get_param( 'confirm' ) === '1' ) {
			$res = self::cancel( $sp, 'payer' );
			$note = $res['ok'] ? 'canceled' : 'cancel_failed';
			$sp = Store::get( $sp['id'] );
		} elseif ( (string) $r->get_param( 'go' ) === 'portal' ) {
			$gw = Registry::get( $sp['gateway'] );
			$url = '';
			if ( $gw && method_exists( $gw, 'manage_url' ) ) {
				try { $url = (string) $gw->manage_url( new Payment( $sp ), Settings::load( $sp['gateway'] ), self::manage_link( $sp ) ); } catch ( \Throwable $e ) { $url = ''; }
			}
			if ( $url !== '' && preg_match( '#^https://#', $url ) ) return self::send( '', 303, $url );
			$note = 'portal_failed';
		}
		return self::send( self::page( $sp, $note ), 200 );
	}

	private static function send( $html, $code, $location = '' ) {
		if ( is_callable( self::$emit ) ) return call_user_func( self::$emit, $html, $code, $location );
		if ( ! headers_sent() ) {
			status_header( $code );
			if ( $location !== '' ) header( 'Location: ' . $location );
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'Cache-Control: no-store, max-age=0' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'Referrer-Policy: no-referrer' );
			header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'" );
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped in page()
		exit;
	}

	/** The payer's page (also the "not available" page when $sp is null). */
	public static function page( $sp, $note ) {
		$locale = $sp ? (string) $sp['locale'] : Frontend::locale();
		if ( $locale !== '' && function_exists( 'switch_to_locale' ) ) switch_to_locale( $locale );
		$rtl = Receipt::is_rtl( $locale );
		$lang = esc_attr( str_replace( '_', '-', $locale !== '' ? $locale : 'en_US' ) );
		$site = function_exists( 'get_bloginfo' ) ? wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) : '';
		$title = $sp ? __( 'Your subscription', 'easy-form-builder' ) : __( 'This page is not available.', 'easy-form-builder' );
		$css = ':root{color-scheme:light}*{box-sizing:border-box}body{margin:0;background:#f3f4f6;color:#111827;font:16px/1.55 system-ui,-apple-system,"Segoe UI",Tahoma,Arial,sans-serif}'
			. 'main{max-inline-size:640px;margin:24px auto;padding:24px 16px;background:#fff;border:1px solid #e5e7eb;border-radius:12px}'
			. 'h1{font-size:1.4rem;margin:0 0 4px}.efb-sb-site{color:#4b5563;margin:0 0 16px}dl{display:grid;grid-template-columns:max-content 1fr;gap:4px 16px;margin:0 0 16px}dt{color:#4b5563}dd{margin:0;overflow-wrap:anywhere}'
			. 'table{inline-size:100%;border-collapse:collapse;margin-block:8px 16px}th,td{padding:8px 4px;border-block-start:1px solid #e5e7eb;text-align:start}td.n{text-align:end;white-space:nowrap}caption{text-align:start;font-weight:600;padding-block-end:4px}'
			. '.efb-sb-actions{margin-block-start:24px;display:flex;flex-wrap:wrap;gap:12px}button,.efb-sb-btn{display:inline-block;min-block-size:44px;min-inline-size:44px;padding:10px 24px;border:0;border-radius:8px;background:#3644d2;color:#fff;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}'
			. 'button.efb-sb-danger{background:#b42318}button:focus-visible,.efb-sb-btn:focus-visible{outline:3px solid #111827;outline-offset:2px}.efb-sb-note{padding:12px;border-radius:8px;background:#eef2ff;margin-block-end:16px}.efb-sb-note.bad{background:#fef3f2;color:#7a271a}'
			. 'details{margin-block-start:16px}summary{cursor:pointer;min-block-size:44px;display:flex;align-items:center;font-weight:600;color:#b42318}'
			. '@media (max-width:480px){main{margin:0;border-radius:0;border-inline:0}}';
		$h = '<!doctype html><html lang="' . $lang . '" dir="' . ( $rtl ? 'rtl' : 'ltr' ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
			. '<title>' . esc_html( $title . ( $site !== '' ? ' – ' . $site : '' ) ) . '</title><style>' . $css . '</style></head><body><main>';
		if ( ! $sp ) return $h . '<h1>' . esc_html( $title ) . '</h1><p>' . esc_html__( 'The link may be incomplete.', 'easy-form-builder' ) . '</p></main></body></html>';
		$d = self::data( $sp );
		$plan = self::plan( $sp );
		$form = Service::form_rows( $sp['form_id'] );
		$name = is_array( $form ) && isset( $form[0]['formName'] ) && is_string( $form[0]['formName'] ) ? str_replace( '@efb@dq#', '"', $form[0]['formName'] ) : '';
		$m = function ( $minor ) use ( $sp, $locale ) { return Money::format( (int) $minor, $sp['currency'], $locale, $sp['gateway'] ); };
		$h .= '<h1>' . esc_html( $title ) . '</h1><p class="efb-sb-site">' . esc_html( $site ) . ( $name !== '' ? ' · ' . esc_html( $name ) : '' ) . '</p>';
		if ( $note === 'canceled' ) $h .= '<p class="efb-sb-note" role="status">' . esc_html( $d['ending'] === 'cancel' && $d['status'] !== 'canceled' ? __( 'Your subscription will end at the end of the paid period. Nothing more will be charged.', 'easy-form-builder' ) : __( 'Your subscription was canceled. Nothing more will be charged.', 'easy-form-builder' ) ) . '</p>';
		elseif ( $note !== '' ) $h .= '<p class="efb-sb-note bad" role="alert">' . esc_html__( 'This could not be done now. Please try again later or contact the site owner.', 'easy-form-builder' ) . '</p>';
		$status = $d['ending'] === 'cancel' && in_array( $d['status'], self::OPEN, true ) ? __( 'Ends at the end of the paid period', 'easy-form-builder' ) : self::status_label( $d['status'] );
		$facts = array( array( __( 'Status', 'easy-form-builder' ), $status ) );
		if ( $plan ) $facts[] = array( __( 'Amount', 'easy-form-builder' ), $m( $plan['renewal_minor'] ) . ' ' . self::interval_label( $plan['interval'] ) );
		if ( $d['next_at'] ) $facts[] = array( __( 'Next payment', 'easy-form-builder' ), self::date_label( $d['next_at'], $locale ) );
		if ( $plan && (int) $plan['count'] > 0 ) {
			/* translators: 1: payments made so far, 2: number of payments in all */
			$facts[] = array( __( 'Payments', 'easy-form-builder' ), sprintf( __( '%1$d of %2$d', 'easy-form-builder' ), ( (int) $plan['trial_days'] > 0 ? 0 : 1 ) + (int) $d['paid'], (int) $plan['count'] ) );
		}
		$facts[] = array( __( 'Confirmation code', 'easy-form-builder' ), (string) $sp['track'] );
		if ( $sp['mode'] !== 'live' ) $facts[] = array( __( 'Mode', 'easy-form-builder' ), __( 'Test payment', 'easy-form-builder' ) );
		$h .= '<dl>';
		foreach ( $facts as $f ) $h .= '<dt>' . esc_html( $f[0] ) . '</dt><dd><bdi>' . esc_html( $f[1] ) . '</bdi></dd>';
		$h .= '</dl>';
		$list = array_merge( self::renewals( $sp['id'], 24 ), array( $sp ) );
		$h .= '<table><caption>' . esc_html__( 'Payments', 'easy-form-builder' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Date', 'easy-form-builder' ) . '</th><th scope="col">' . esc_html__( 'Status', 'easy-form-builder' ) . '</th><th scope="col" class="n">' . esc_html__( 'Amount', 'easy-form-builder' ) . '</th></tr></thead><tbody>';
		foreach ( $list as $row ) {
			$when = $row['paid_at'] ? $row['paid_at'] : $row['created_at'];
			$st = in_array( $row['status'], array( 'paid', 'partially_refunded' ), true ) ? __( 'Paid', 'easy-form-builder' ) : ( $row['status'] === 'refunded' ? __( 'Refunded', 'easy-form-builder' ) : ( $row['status'] === 'failed' ? __( 'Failed', 'easy-form-builder' ) : __( 'Pending', 'easy-form-builder' ) ) );
			$link = in_array( $row['status'], array( 'paid', 'partially_refunded', 'refunded' ), true ) ? ' <a href="' . esc_url( Receipt::url( $row ) ) . '">' . esc_html__( 'Receipt', 'easy-form-builder' ) . '</a>' : '';
			$h .= '<tr><td><bdi>' . esc_html( self::date_label( strtotime( $when . ' UTC' ), $locale ) ) . '</bdi></td><td>' . esc_html( $st ) . $link . '</td><td class="n"><bdi>' . esc_html( $m( $row['amount_minor'] ) ) . '</bdi></td></tr>';
		}
		$h .= '</tbody></table>';
		$open = in_array( $d['status'], self::OPEN, true ) && $d['ending'] === '' && (string) $sp['gateway_sub_ref'] !== '';
		$gw = Registry::get( $sp['gateway'] );
		$o = self::options( $gw );
		$portal = $o && $o['portal'] && $open;
		$action = esc_url( rest_url( 'Emsfb/v1/payments/subscription' ) );
		$hidden = '<input type="hidden" name="p" value="' . esc_attr( $sp['uid'] ) . '"><input type="hidden" name="s" value="' . esc_attr( self::sig( $sp ) ) . '">';
		if ( $portal ) $h .= '<div class="efb-sb-actions"><a class="efb-sb-btn" href="' . esc_url( add_query_arg( 'go', 'portal', self::manage_link( $sp ) ) ) . '">' . esc_html__( 'Manage payment method and billing', 'easy-form-builder' ) . '</a></div>';
		if ( $open ) {
			$h .= '<details><summary>' . esc_html__( 'Cancel the subscription', 'easy-form-builder' ) . '</summary><form method="post" action="' . $action . '">' . $hidden
				. '<input type="hidden" name="confirm" value="1"><p>' . esc_html__( 'No more payments will be taken. Payments already made are not refunded.', 'easy-form-builder' ) . '</p>'
				. '<button type="submit" class="efb-sb-danger">' . esc_html__( 'Yes, cancel my subscription', 'easy-form-builder' ) . '</button></form></details>';
		}
		return $h . '</main></body></html>';
	}

	/* ------------------------------------------------------------------ admin */

	/** The Payments list's column for a subscription row: its state and next date. */
	public static function admin_cell( array $p ) {
		if ( ( $p['kind'] ?? '' ) === 'renewal' ) return esc_html__( 'Renewal', 'easy-form-builder' );
		if ( ( $p['kind'] ?? '' ) !== 'subscription' ) return '';
		$d = self::data( $p );
		$h = esc_html( self::status_label( $d['status'] ) );
		if ( $d['ending'] === 'cancel' && in_array( $d['status'], self::OPEN, true ) ) $h .= ' · ' . esc_html__( 'ends at the end of the period', 'easy-form-builder' );
		/* translators: shown after "Starting" in the Payments list: the provider could not start the subscription yet */
		if ( $d['status'] === 'pending' && ! empty( $d['start_retry_at'] ) ) $h .= ' · ' . esc_html__( 'trying again', 'easy-form-builder' );
		/* translators: %s: a date */
		if ( $d['next_at'] && in_array( $d['status'], self::OPEN, true ) ) $h .= '<br><span class="description">' . esc_html( sprintf( __( 'Next: %s', 'easy-form-builder' ), self::date_label( $d['next_at'] ) ) ) . '</span>';
		return $h;
	}

	/** The subscription part of a payment's details screen: its state, the renewals, the cancel button. */
	public static function admin_box( array $p ) {
		$sp = self::of( $p );
		if ( ! $sp ) return '';
		$base = admin_url( 'admin.php?page=' . Admin::SLUG . '&payment=' );
		if ( (int) $sp['id'] !== (int) $p['id'] ) {
			return '<p class="efb-pay-sub-parent">' . esc_html__( 'This is a renewal of a subscription.', 'easy-form-builder' ) . ' <a href="' . esc_url( $base . (int) $sp['id'] ) . '">' . esc_html__( 'Open the subscription', 'easy-form-builder' ) . '</a></p>';
		}
		$d = self::data( $sp );
		$plan = self::plan( $sp );
		$m = function ( $minor ) use ( $sp ) { return Money::format( (int) $minor, $sp['currency'], get_user_locale(), $sp['gateway'] ); };
		$h = '<section class="efb-pay-card efb-pay-sub" aria-labelledby="efbPaySubH"><h3 id="efbPaySubH">' . esc_html__( 'Subscription', 'easy-form-builder' ) . '</h3><table class="widefat efb-pay-kv"><tbody>';
		$kv = array( __( 'Status', 'easy-form-builder' ) => self::status_label( $d['status'] ) . ( $d['ending'] === 'cancel' && in_array( $d['status'], self::OPEN, true ) ? ' · ' . __( 'ends at the end of the period', 'easy-form-builder' ) : '' ) );
		if ( $plan ) {
			$kv[ __( 'Each renewal', 'easy-form-builder' ) ] = $m( $plan['renewal_minor'] ) . ' ' . self::interval_label( $plan['interval'] );
			/* translators: %d: a number of days */
			if ( (int) $plan['trial_days'] > 0 ) $kv[ __( 'Free trial', 'easy-form-builder' ) ] = sprintf( _n( '%d day', '%d days', (int) $plan['trial_days'], 'easy-form-builder' ), (int) $plan['trial_days'] );
			$kv[ __( 'Payments', 'easy-form-builder' ) ] = (int) $plan['count'] > 0
				/* translators: 1: payments made so far, 2: number of payments in all */
				? sprintf( __( '%1$d of %2$d', 'easy-form-builder' ), ( (int) $plan['trial_days'] > 0 ? 0 : 1 ) + (int) $d['paid'], (int) $plan['count'] )
				: __( 'Until canceled', 'easy-form-builder' );
		}
		$kv[ __( 'Next payment', 'easy-form-builder' ) ] = in_array( $d['status'], self::OPEN, true ) && $d['next_at'] ? self::date_label( $d['next_at'] ) : '-';
		if ( $d['canceled_at'] ) $kv[ __( 'Canceled', 'easy-form-builder' ) ] = self::date_label( $d['canceled_at'] ) . ( $d['by'] === 'payer' ? ' · ' . __( 'by the payer', 'easy-form-builder' ) : ( $d['by'] === 'admin' ? ' · ' . __( 'by the site', 'easy-form-builder' ) : '' ) );
		if ( $d['status'] === 'pending' && ! empty( $d['start_retry_at'] ) ) {
			/* translators: 1: date and time of the next try, 2: the try's number, 3: the number of tries in all */
			$txt = sprintf( __( 'The payment provider could not be reached to start the subscription. The first payment is safe. EFB tries again on %1$s (try %2$d of %3$d); if every try fails, you and the payer get an e-mail.', 'easy-form-builder' ),
				Admin::local_time( gmdate( 'Y-m-d H:i:s', (int) $d['start_retry_at'] ) ), (int) $d['start_tries'] + 1, count( self::START_BACKOFF ) + 1 );
			$kv[ __( 'Start', 'easy-form-builder' ) ] = $txt;
		}
		$kv[ __( 'Subscription reference', 'easy-form-builder' ) ] = (string) $sp['gateway_sub_ref'];
		foreach ( $kv as $k => $v ) $h .= '<tr><th scope="row">' . esc_html( $k ) . '</th><td><bdi>' . esc_html( (string) $v ) . '</bdi></td></tr>';
		$h .= '</tbody></table>';
		$open = in_array( $d['status'], self::OPEN, true ) && (string) $sp['gateway_sub_ref'] !== '' && Registry::get( $sp['gateway'] );
		if ( $open ) {
			$h .= '<p><button type="button" class="button button-secondary" data-efb-pay="sub_cancel" data-confirm="' . esc_attr__( 'Cancel this subscription now? No more payments will be taken. Payments already made are not refunded.', 'easy-form-builder' ) . '">' . esc_html__( 'Cancel subscription', 'easy-form-builder' ) . '</button></p>';
		}
		$list = self::renewals( $sp['id'] );
		$h .= '<h4>' . esc_html__( 'Renewals', 'easy-form-builder' ) . '</h4>';
		if ( ! $list ) return $h . '<p class="description">' . esc_html__( 'No renewal yet.', 'easy-form-builder' ) . '</p></section>';
		$h .= '<table class="widefat striped efb-pay-renewals"><thead><tr><th scope="col">' . esc_html__( 'Date', 'easy-form-builder' ) . '</th><th scope="col">' . esc_html__( 'Amount', 'easy-form-builder' ) . '</th><th scope="col">' . esc_html__( 'Status', 'easy-form-builder' ) . '</th></tr></thead><tbody>';
		foreach ( $list as $r ) {
			$h .= '<tr><td><a href="' . esc_url( $base . (int) $r['id'] ) . '"><bdi>' . esc_html( Admin::local_time( $r['paid_at'] ? $r['paid_at'] : $r['created_at'] ) ) . '</bdi></a></td><td><bdi>' . esc_html( $m( $r['amount_minor'] ) ) . '</bdi></td><td>' . esc_html( Admin::status_label( $r['status'] ) ) . '</td></tr>';
		}
		return $h . '</tbody></table></section>';
	}

	/** The admin's cancel (Payments → payment → Cancel subscription). */
	public static function admin_cancel( array $p, $user_id ) {
		$r = self::cancel( $p, 'admin', $user_id );
		if ( $r['ok'] ) return array( 'ok' => true, 'm' => __( 'The subscription was canceled.', 'easy-form-builder' ) );
		if ( $r['error'] === 'not_active' ) return array( 'ok' => false, 'm' => __( 'This subscription is not active.', 'easy-form-builder' ) );
		/* translators: %s: the error the gateway gave */
		return array( 'ok' => false, 'm' => $r['message'] !== '' ? $r['message'] : sprintf( __( 'The gateway did not cancel the subscription (%s). Try again, or cancel it in the gateway dashboard.', 'easy-form-builder' ), $r['error'] ) );
	}
}
