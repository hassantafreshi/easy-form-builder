<?php
/**
 * Decision 23 (never lose a notification): an update of the plugin takes the add-ons' files away until they are
 * downloaded again (a minute or two, longer when the add-on server cannot be reached). What the SMS, Telegram and
 * Google Sheets add-ons would have sent for an entry of that time waits here, in the table of the notification queue
 * (state "addon": the queue's own runs, counts and notice never touch it), and is given to the add-on once when it is
 * back: a row is taken before it is sent (one runner, one send; never repeated, as a send of these add-ons is not).
 *
 * Only an add-on that is switched on, for a form that uses it, and only while its files are away: a send of an add-on that
 * is there and cannot run does not wait (it would go out weeks later), and the owner is told (notice()). The form's
 * structure is not copied, it is read again. A row is forgotten after 30 days, and when its entry was deleted.
 */

namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class Notify_Hold {

	const STATE = 'addon';
	const KEEP = 2592000; // 30 days
	const HOOKS = array('telegram' => 'efb_3rd_party_telegram_notify', 'googlesheet' => 'efb_3rd_party_google_sheet_sync');
	const FILES = array('telegram' => 'telegram/telegram-new-efb.php', 'googlesheet' => 'googlesheet/class-Emsfb-googlesheet.php', 'sms' => 'smssended/smsefb.php');
	const ADDONS = array('telegram' => 'AdnTLG', 'googlesheet' => 'AdnGoS', 'sms' => 'AdnSS');
	/** @var bool a held send is being made: it is never held again. */
	private static $releasing = false;

	public static function register() {
		add_action(Notify_Queue::HOOK, array(__CLASS__, 'release'), 20);
		add_action('emsfb_daily_maintenance', array(__CLASS__, 'release'), 20);
	}

	private static function on($channel) {
		$k = self::ADDONS[$channel];
		$s = function_exists('get_setting_Emsfb') ? get_setting_Emsfb('decoded') : null;
		return (int) get_option('emsfb_addon_' . $k, 0) > 0 && is_object($s) && isset($s->$k) && (int) $s->$k > 0;
	}

	private static function loaded($channel) {
		return $channel === 'sms' ? file_exists(self::file($channel)) : (bool) has_action(self::HOOKS[$channel]);
	}

	private static function file($channel) {
		return EMSFB_PLUGIN_DIRECTORY . '/vendor/' . self::FILES[$channel];
	}

	/** Whether PHP lacks a function the add-on needs. */
	private static function unfit($channel) {
		return function_exists('emsfb_is_addon_compatible_efb') && !emsfb_is_addon_compatible_efb(self::ADDONS[$channel]);
	}

	/** Whether the add-on cannot run: not fit, or not loaded with its files there for 5 minutes (not put back just now). */
	private static function broken($channel) {
		if (self::unfit($channel)) return true;
		return !self::loaded($channel) && is_file(self::file($channel)) && (int) @filectime(self::file($channel)) < (int) ($_SERVER['REQUEST_TIME'] ?? time()) - 300;
	}

	/** The owner's notice (Notices): an add-on that is on and cannot run sends nothing. */
	public static function notice() {
		if (!current_user_can('manage_options')) return;
		$own = ($_GET['page'] ?? '') === 'Emsfb_addon'; // phpcs:ignore WordPress.Security -- which screen; Add-ons names the missing functions itself
		$h = '';
		foreach (self::ADDONS as $ch => $code) if (self::on($ch) && self::broken($ch) && !($own && self::unfit($ch))) $h .= '<p dir="auto"><strong>' . esc_html(emsfb_get_addon_unavailable_message_efb($code)) . '</strong></p>';
		if ($h !== '') echo '<div class="notice notice-error efb">' . $h . '<p dir="auto">' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
			/* translators: under the name of a notification add-on (SMS, Telegram, Google Sheets) that cannot run on this server */
			. esc_html__('New entries are saved, but nothing is sent through this add-on until it runs again.', 'easy-form-builder')
			. ' <a href="' . esc_url(admin_url('admin.php?page=Emsfb_addon')) . '">' . esc_html__('Add-ons', 'easy-form-builder') . '</a></p></div>';
	}

	/** Whether the form uses the add-on (what the add-on itself would answer). */
	private static function used($channel, array $context) {
		$fid = (int) ($context['form_id'] ?? 0);
		if ($channel === 'telegram') return get_option('emsfb_telegram_enabled', '0') === '1' && (int) ($context['form_fields'][0]['telegramnoti'] ?? 0) === 1;
		if ($channel === 'googlesheet') {
			$b = get_option('emsfb_googlesheet_form_bindings', array());
			return is_array($b) && (int) ($b[$fid]['enabled'] ?? 0) === 1;
		}
		return true; // the SMS call is made for a form with SMS on
	}

	/**
	 * The add-on of $channel is away: the send waits (true). $context: the integration context, or for sms the
	 * arguments of efbFunction::sms_ready_for_send_efb().
	 */
	public static function hold($channel, array $context) {
		global $wpdb;
		if (self::$releasing || !isset(self::ADDONS[$channel]) || self::loaded($channel) || self::broken($channel) || !self::on($channel) || !self::used($channel, $context) || !Notify_Queue::ready(true)) return false;
		$sms = $channel === 'sms';
		$now = Notify_Queue::now();
		unset($context['form_fields'], $context['submitted_values_raw'], $context['integration_values'], $context['integration_value_map'], $context['conditional_webhooks']);
		$ok = $wpdb->insert($wpdb->prefix . Notify_Queue::TABLE, array(
			'form_id' => (int) ($sms ? $context[0] ?? 0 : $context['form_id'] ?? 0), 'track' => substr((string) ($sms ? $context[5] ?? '' : $context['track_code'] ?? ''), 0, 64),
			'channel' => $channel, 'dest' => '', 'idem' => '', 'payload' => wp_json_encode($context), 'state' => self::STATE,
			'attempts' => 0, 'next_at' => $now, 'created' => $now, 'updated' => $now,
		));
		if ($ok) Notify_Queue::schedule($now + 60);
		return (bool) $ok;
	}

	/** WP-Cron: what waited for an add-on that is back, oldest first (20 a run); the next look while something waits. */
	public static function release() {
		global $wpdb;
		if (!Notify_Queue::ready(false)) return 0;
		$t = $wpdb->prefix . Notify_Queue::TABLE;
		$now = Notify_Queue::now();
		$wpdb->query($wpdb->prepare("DELETE FROM `{$t}` WHERE state = %s AND created < %d", self::STATE, $now - self::KEEP)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n = 0;
		$oldest = 0;
		foreach (array_keys(self::ADDONS) as $ch) {
			$first = (int) $wpdb->get_var($wpdb->prepare("SELECT MIN(created) FROM `{$t}` WHERE state = %s AND channel = %s", self::STATE, $ch)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if (!$first) continue;
			if (!self::loaded($ch) || !self::on($ch)) {
				$oldest = $oldest ? min($oldest, $first) : $first;
				continue;
			}
			foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT * FROM `{$t}` WHERE state = %s AND channel = %s ORDER BY id LIMIT 20", self::STATE, $ch), ARRAY_A) as $row) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				// Taken before it is sent, so it can never go out twice.
				if ((int) $wpdb->query($wpdb->prepare("DELETE FROM `{$t}` WHERE id = %d AND state = %s", (int) $row['id'], self::STATE)) !== 1) continue; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$n++;
				self::$releasing = true;
				try {
					self::send($row);
				} catch (\Throwable $e) { // an add-on's error never stops the others
					unset($e);
				} finally {
					self::$releasing = false;
				}
			}
		}
		// A look a minute for the first ten minutes, then every 10 minutes, after two hours every hour.
		if ($oldest) Notify_Queue::schedule($now + ($now - $oldest < 600 ? 60 : ($now - $oldest < 7200 ? 600 : 3600)));
		if ($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$t}` WHERE state = %s", self::STATE)) && !$oldest) Notify_Queue::schedule($now + 1); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $n;
	}

	private static function send(array $row) {
		global $wpdb;
		$p = json_decode((string) $row['payload'], true);
		if (!is_array($p)) return;
		$ch = (string) $row['channel'];
		// The entry was deleted meanwhile: nobody is told about it.
		if (in_array($ch === 'sms' ? $p[3] ?? '' : $p['event_type'] ?? '', array('fform', 'form_submit', 'payment'), true) && $row['track'] !== ''
			&& !$wpdb->get_var($wpdb->prepare("SELECT msg_id FROM `{$wpdb->prefix}emsfb_msg_` WHERE track = %s LIMIT 1", $row['track']))) return; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ($ch === 'sms') {
			get_efbFunction()->sms_ready_for_send_efb(...array_values($p)); // asks efb_shield_allow_side_effect itself
			return;
		}
		$form = Spam::form_rows((int) $row['form_id']);
		if (!is_array($form)) return;
		$p['form_fields'] = $form;
		if (isset($p['enriched_submitted_values'])) {
			$p['submitted_values_raw'] = $p['submitted_values'];
			$p['integration_values'] = $p['enriched_submitted_values'];
		}
		if (apply_filters('efb_shield_side_effect_has_work', null, $ch, $p) === false) return;
		if (apply_filters('efb_shield_allow_side_effect', true, array('event' => $p['event_type'], 'form_id' => (int) $row['form_id'], 'tracking_code' => $row['track'], 'recipients' => array(), 'source' => 'efb_notify_hold', 'channel' => $ch))) do_action(self::HOOKS[$ch], $p);
	}
}
