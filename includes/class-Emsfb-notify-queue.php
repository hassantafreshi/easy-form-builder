<?php
/**
 * QA r12 S4 (decision 23: never lose a notification): a small retry queue for the notifications of an entry.
 *
 *  - Each owner / visitor e-mail of a form notification (send_email_Emsfb_ with a submission's state) and each
 *    webhook of the form's webhook rules is written here just before it is sent (write-ahead: a send that dies with
 *    its PHP process is not lost) and removed when it went out. Nothing is written for a manual "Resend notification"
 *    (the owner sees its result at once) or for a retry itself.
 *  - A failed send (wp_mail false, a refused / hung / non-2xx webhook) stays as a job: channel, recipient or
 *    endpoint, attempt, the message as it was built. WP-Cron (emsfb_notify_retry) tries it again after 5 min, 30 min
 *    and 2 h (filter efb_notify_retry_delays); one job is claimed by one runner (never sent twice by two), a job that
 *    went out is never sent again. A webhook carries the same Idempotency-Key (and X-EFB-Delivery-Id) on every try.
 *  - The entry's history says what happened (notify "email:queued", "email:sent:2", "webhook:failed:4"; never an
 *    address). After the last try the job is "failed" and the owner reads a plain notice (dashboard and the plugin's
 *    screens) with Try again / dismiss. Jobs that went out are forgotten after 30 days; failed ones stay until the
 *    owner tries again or dismisses them.
 * The table (emsfb_notify_q) is created the first time a notification is sent. Nothing here runs before the visitor's
 * answer: the notifications are sent after it.
 *
 * QA r13 N1 (a process killed in the middle of a send lost the notifications it had not reached yet): after the
 * visitor's answer (and for "Not spam") the sends are batched: open() starts it, each e-mail / webhook of the
 * submission is first written "queued" (defer(), with its first try kept in this process) and flush() then sends
 * them one by one. A process that dies meanwhile leaves every one of them in the queue: WP-Cron sends each once.
 */

namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class Notify_Queue {

	const TABLE = 'emsfb_notify_q';
	const HOOK = 'emsfb_notify_retry';
	const OPT_DB = 'emsfb_notify_q_db';
	const STALE = 600; // a job "sending" for longer than this was cut off with its process (set_time_limit 300)

	/** @var array|null {track, form_id} while a form notification is sent (set by the sender). */
	public static $ctx = null;
	/** @var int > 0: sends are not queued (manual resend, a retry). */
	public static $off = 0;
	private static $ok = null;
	/** @var int|null tests: the clock. */
	public static $now = null;
	/** QA r13 N1: the batch's first try is this process's, for this long; then WP-Cron may take a job. */
	const GRACE = 120;
	/** @var array|null ids written by defer() and not flushed yet (null: no batch). */
	private static $batch = null;
	/** @var array id => [channel, callable first try]. */
	private static $first = array();
	private static $sd = false;

	public static function register() {
		if (!function_exists('add_action')) return;
		add_action(self::HOOK, array(__CLASS__, 'run'));
		add_action('emsfb_daily_maintenance', array(__CLASS__, 'run')); // a safety net when the event was lost
		add_action('template_redirect', array(__CLASS__, 'old_track_link'), 0);
		if (is_readable(__DIR__ . '/class-Emsfb-notify-hold.php')) { require_once __DIR__ . '/class-Emsfb-notify-hold.php'; Notify_Hold::register(); }
		if (is_admin()) {
			add_action('wp_ajax_efb_notify_queue', array(__CLASS__, 'ajax'));
			if (!class_exists('\\Emsfb\\Notices') && is_readable(__DIR__ . '/class-Emsfb-notices.php')) require_once __DIR__ . '/class-Emsfb-notices.php';
			if (class_exists('\\Emsfb\\Notices')) {
				Notices::add('notify_failed', array('render' => array(__CLASS__, 'render_notice'), 'priority' => 70, 'severity' => 'error', 'snooze' => false, 'screens' => function ($id) { return $id === 'dashboard' || Notices::is_efb_screen($id); }));
				if (class_exists('\\Emsfb\\Notify_Hold')) Notices::add('notify_addon', array('render' => array('\\Emsfb\\Notify_Hold', 'notice'), 'priority' => 72, 'severity' => 'error', 'screens' => function ($id) { return $id === 'dashboard' || $id === 'plugins' || Notices::is_efb_screen($id); }));
			} else {
				add_action('admin_notices', array(__CLASS__, 'render_notice'));
			}
		}
	}

	public static function now() {
		return self::$now !== null ? (int) self::$now : time();
	}

	/** Seconds before each retry (3 retries: 5 min, 30 min, 2 h). */
	public static function delays() {
		$d = apply_filters('efb_notify_retry_delays', array(300, 1800, 7200));
		$d = array_values(array_filter(array_map('intval', (array) $d), function ($x) { return $x > 0; }));
		return $d ? array_slice($d, 0, 10) : array(300, 1800, 7200);
	}

	public static function ddl($prefix, $collate = '') {
		return "CREATE TABLE {$prefix}" . self::TABLE . " (\n\tid bigint(20) unsigned NOT NULL AUTO_INCREMENT,\n\tform_id bigint(20) unsigned NOT NULL DEFAULT 0,\n\ttrack varchar(64) NOT NULL DEFAULT '',\n\tchannel varchar(16) NOT NULL DEFAULT '',\n\tdest varchar(255) NOT NULL DEFAULT '',\n\tidem varchar(64) NOT NULL DEFAULT '',\n\tpayload longtext NULL,\n\tstate varchar(10) NOT NULL DEFAULT 'sending',\n\tattempts smallint(5) unsigned NOT NULL DEFAULT 0,\n\tnext_at bigint(20) NOT NULL DEFAULT 0,\n\tcreated bigint(20) NOT NULL DEFAULT 0,\n\tupdated bigint(20) NOT NULL DEFAULT 0,\n\tlast_error varchar(255) NOT NULL DEFAULT '',\n\tPRIMARY KEY  (id),\n\tKEY state_next (state,next_at),\n\tKEY track (track)\n) {$collate};";
	}

	/** The table exists (created when $create; the answer is kept in an option, no SHOW TABLES per request). */
	public static function ready($create = false) {
		global $wpdb;
		if (self::$ok !== null && (self::$ok || !$create)) return self::$ok;
		if (!is_object($wpdb)) return self::$ok = false;
		if (get_option(self::OPT_DB) === '1') return self::$ok = true;
		$t = $wpdb->prefix . self::TABLE;
		$ok = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t;
		if (!$ok && $create && class_exists('\\Emsfb\\Install')) $ok = Install::addon_table(self::ddl($wpdb->prefix, method_exists($wpdb, 'get_charset_collate') ? $wpdb->get_charset_collate() : ''));
		if ($ok) update_option(self::OPT_DB, '1', true);
		return self::$ok = (bool) $ok;
	}

	/** The idempotency key of one delivery: the same on every try (a receiver can drop a repeat). */
	public static function key($channel, $track, $dest, $extra = '') {
		$h = hash('sha256', implode('|', array((string) $channel, (string) $track, (string) $dest, (string) $extra, function_exists('home_url') ? home_url() : '')));
		return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-5' . substr($h, 13, 3) . '-' . dechex(8 | (hexdec($h[16]) & 3)) . substr($h, 17, 3) . '-' . substr($h, 20, 12);
	}

	/**
	 * Before a send: the job, "sending" (the id), or 0 when nothing is queued here (no form notification, a manual
	 * resend, a retry, no table). $payload: what to send again (email: to, subject, message, headers; webhook:
	 * method, url, args).
	 */
	public static function begin($channel, $dest, array $payload, $idem = '') {
		global $wpdb;
		if (self::$off > 0 || !is_array(self::$ctx) || !self::ready(true)) return 0;
		$now = self::now();
		$ok = $wpdb->insert($wpdb->prefix . self::TABLE, array(
			'form_id' => (int) (self::$ctx['form_id'] ?? 0), 'track' => substr((string) (self::$ctx['track'] ?? ''), 0, 64),
			'channel' => substr((string) $channel, 0, 16), 'dest' => substr((string) $dest, 0, 255), 'idem' => substr((string) $idem, 0, 64),
			'payload' => wp_json_encode($payload), 'state' => 'sending', 'attempts' => 1, 'next_at' => $now + self::delays()[0],
			'created' => $now, 'updated' => $now,
		));
		if (!$ok) return 0;
		$id = (int) $wpdb->insert_id;
		// The retry runs even when this process dies in the send (a hung SMTP server).
		self::schedule($now + self::delays()[0] + self::STALE);
		return $id;
	}

	/**
	 * QA r13 N1: from now on the notifications of this request are written first and sent by flush() (at the latest
	 * when the request ends). True when this call started the batch (its caller flushes it).
	 */
	public static function open() {
		if (is_array(self::$batch)) return false;
		self::$batch = array();
		if (!self::$sd && function_exists('register_shutdown_function')) {
			self::$sd = true;
			register_shutdown_function(array(__CLASS__, 'flush'));
		}
		return true;
	}

	public static function batching() {
		return is_array(self::$batch);
	}

	/** Jobs written in this batch and not sent yet (of one channel). */
	public static function pending($channel = '') {
		$n = 0;
		foreach ((array) self::$batch as $id) if ($channel === '' || (self::$first[$id][0] ?? '') === $channel) $n++;
		return $n;
	}

	/**
	 * In a batch: the job written "queued" before any send of it (the id), 0 otherwise (the caller sends now as
	 * before). $send(&$err): bool is its first try, run by flush() in this process; a process that dies first leaves
	 * the job to WP-Cron (send(), from $payload) after GRACE.
	 */
	public static function defer($channel, $dest, array $payload, $idem, $send) {
		global $wpdb;
		if (!is_array(self::$batch) || self::$off > 0 || !is_array(self::$ctx) || !self::ready(true)) return 0;
		$now = self::now();
		$ok = $wpdb->insert($wpdb->prefix . self::TABLE, array(
			'form_id' => (int) (self::$ctx['form_id'] ?? 0), 'track' => substr((string) (self::$ctx['track'] ?? ''), 0, 64),
			'channel' => substr((string) $channel, 0, 16), 'dest' => substr((string) $dest, 0, 255), 'idem' => substr((string) $idem, 0, 64),
			'payload' => wp_json_encode($payload), 'state' => 'queued', 'attempts' => 0, 'next_at' => $now + self::GRACE,
			'created' => $now, 'updated' => $now,
		));
		if (!$ok) return 0;
		$id = (int) $wpdb->insert_id;
		self::$batch[] = $id;
		self::$first[$id] = array((string) $channel, $send);
		self::schedule($now + self::GRACE);
		return $id;
	}

	/** Sends the batch, in the order it was written: each job once (one WP-Cron already took is skipped). */
	public static function flush() {
		global $wpdb;
		if (!is_array(self::$batch)) return 0;
		$ids = self::$batch;
		$first = self::$first;
		self::$batch = null;
		self::$first = array();
		if (!$ids) return 0;
		if (function_exists('set_time_limit')) @set_time_limit(300); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$t = $wpdb->prefix . self::TABLE;
		$n = 0;
		foreach ($ids as $id) {
			if (!self::claim($id)) continue;
			$err = null;
			$sent = false;
			self::$off++;
			try {
				$fn = isset($first[$id][1]) && is_callable($first[$id][1]) ? $first[$id][1] : null;
				if ($fn) {
					$sent = (bool) call_user_func_array($fn, array(&$err));
				} else {
					$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t}` WHERE id = %d", (int) $id), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$sent = $row ? self::send($row, $err) : false;
				}
			} catch (\Throwable $e) {
				$err = $e->getMessage();
				$sent = false;
			} finally {
				self::$off--;
			}
			self::end($id, $sent, $err);
			$n++;
		}
		return $n;
	}

	/**
	 * QA r13 N3: the answer of an AJAX request (as wp_send_json_success($data) gives it) goes to the browser first;
	 * the batch is sent after it, in this process. Ends the request.
	 */
	public static function reply_then_flush($data) {
		if (!self::pending()) {
			self::flush();
			wp_send_json_success($data, 200);
		}
		self::reply_then($data, array(__CLASS__, 'flush'));
	}

	/** The JSON answer first (as wp_send_json_success($data)), then $after() in this process; ends the request. */
	private static function reply_then($data, $after) {
		$body = wp_json_encode(array('success' => true, 'data' => $data));
		$can = function ($f) { return function_exists('emsfb_is_php_function_available_efb') ? emsfb_is_php_function_available_efb($f) : function_exists($f); };
		if ($can('ignore_user_abort')) ignore_user_abort(true);
		while (ob_get_level() && @ob_end_clean());
		if (!headers_sent()) {
			status_header(200);
			header('Content-Type: application/json; charset=' . get_option('blog_charset'));
			header('Content-Length: ' . (strlen($body) + (int) ob_get_length()));
			header('Connection: close');
			header('Content-Encoding: none');
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JSON body made by wp_json_encode()
		flush();
		if ($can('fastcgi_finish_request')) fastcgi_finish_request();
		elseif ($can('litespeed_finish_request')) litespeed_finish_request();
		call_user_func($after);
		exit;
	}

	/** After a send: gone when it went out, else queued for its next try (or failed after the last). */
	public static function end($id, $sent, $error = null, array $extra = array()) {
		global $wpdb;
		if (!$id) return;
		$t = $wpdb->prefix . self::TABLE;
		if ($sent) {
			$wpdb->delete($t, array('id' => (int) $id));
			return;
		}
		$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t}` WHERE id = %d", (int) $id), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if (!$row) return;
		if ($extra) {
			$p = json_decode((string) $row['payload'], true);
			$p = is_array($p) ? array_merge($p, $extra) : $extra;
			$wpdb->update($t, array('payload' => wp_json_encode($p)), array('id' => (int) $id));
		}
		self::after_try($row, false, $error);
	}

	/** The time of the next try, or the end. */
	private static function after_try(array $row, $sent, $error) {
		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;
		$now = self::now();
		$n = (int) $row['attempts'];
		$ch = (string) $row['channel'];
		if ($sent) {
			$wpdb->update($t, array('state' => 'done', 'payload' => null, 'updated' => $now, 'last_error' => ''), array('id' => (int) $row['id']));
			self::history($row, $ch . ':sent:' . $n);
			return;
		}
		$d = self::delays();
		$err = substr(self::error_text($error), 0, 255);
		if ($n - 1 < count($d)) {
			$next = $now + $d[$n - 1];
			$wpdb->update($t, array('state' => 'queued', 'next_at' => $next, 'updated' => $now, 'last_error' => $err), array('id' => (int) $row['id']));
			if ($n === 1) self::history($row, $ch . ':queued');
			self::schedule($next);
		} else {
			$wpdb->update($t, array('state' => 'failed', 'updated' => $now, 'last_error' => $err), array('id' => (int) $row['id']));
			self::history($row, $ch . ':failed:' . $n);
		}
	}

	private static function error_text($e) {
		if (is_object($e) && method_exists($e, 'get_error_message')) return (string) $e->get_error_message();
		return is_scalar($e) ? (string) $e : '';
	}

	private static function history(array $row, $meta) {
		global $wpdb;
		if ((string) $row['track'] === '' || !class_exists('\\Emsfb\\Entries')) return;
		$msg = (int) $wpdb->get_var($wpdb->prepare("SELECT msg_id FROM `{$wpdb->prefix}emsfb_msg_` WHERE track = %s ORDER BY form_id = %d DESC, msg_id DESC LIMIT 1", (string) $row['track'], (int) ($row['form_id'] ?? 0))); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ($msg > 0) Entries::log($msg, 'notify', '', null, null, $meta);
	}

	/** One event at $at at the latest (an earlier one is kept). */
	public static function schedule($at) {
		if (!function_exists('wp_next_scheduled')) return;
		$at = max(self::now() + 1, (int) $at);
		// A send held for minutes (a hung mail server) read the schedule when its process started: read it again.
		if (function_exists('wp_cache_delete') && !wp_using_ext_object_cache()) { wp_cache_delete('alloptions', 'options'); wp_cache_delete('cron', 'options'); }
		$next = wp_next_scheduled(self::HOOK);
		if ($next && $next <= $at) return;
		if ($next) wp_unschedule_event($next, self::HOOK);
		wp_schedule_single_event($at, self::HOOK);
	}

	/** One runner takes one job ("queued" → "sending"); a second runner gets false. */
	public static function claim($id) {
		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;
		return (int) $wpdb->query($wpdb->prepare("UPDATE `{$t}` SET state = 'sending', updated = %d, attempts = attempts + 1 WHERE id = %d AND state = 'queued'", self::now(), (int) $id)) === 1; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** WP-Cron: the jobs whose time has come, oldest first (20 a run), then the next event. */
	public static function run() {
		global $wpdb;
		if (!self::ready(false)) return 0;
		$t = $wpdb->prefix . self::TABLE;
		$now = self::now();
		// A send cut off with its process: queued again (it counts as a try).
		$wpdb->query($wpdb->prepare("UPDATE `{$t}` SET state = 'queued', next_at = %d, last_error = 'interrupted' WHERE state = 'sending' AND updated < %d", $now, $now - self::STALE)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query($wpdb->prepare("DELETE FROM `{$t}` WHERE state IN ('done', 'dismissed') AND updated < %d", $now - 30 * DAY_IN_SECONDS)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM `{$t}` WHERE state = 'queued' AND next_at <= %d ORDER BY next_at, id LIMIT 20", $now)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n = 0;
		if ($ids && function_exists('set_time_limit')) @set_time_limit(300); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		foreach ((array) $ids as $id) {
			if (!self::claim($id)) continue;
			$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t}` WHERE id = %d", (int) $id), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if (!$row) continue;
			$err = null;
			$sent = self::send($row, $err);
			self::after_try($row, $sent, $err);
			$n++;
		}
		$next = $wpdb->get_var("SELECT MIN(next_at) FROM `{$t}` WHERE state = 'queued'"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ($next) self::schedule((int) $next);
		elseif ($busy = (int) $wpdb->get_var("SELECT MIN(updated) FROM `{$t}` WHERE state = 'sending'")) self::schedule($busy + self::STALE + 1); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $n;
	}

	/** One try of a job, as it was built. */
	private static function send(array $row, &$err) {
		$p = json_decode((string) $row['payload'], true);
		if (!is_array($p)) { $err = 'no payload'; return false; }
		self::$off++;
		try {
			if ($row['channel'] === 'email') {
				$html = function () { return 'text/html'; };
				$on_fail = function ($e) use (&$err) { $err = $e; };
				add_filter('wp_mail_content_type', $html);
				add_action('wp_mail_failed', $on_fail);
				$att = array_values(array_filter((array) ($p['attachments'] ?? array()), function ($f) { return is_string($f) && $f !== '' && is_readable($f); }));
				$ok = (bool) wp_mail((string) ($p['to'] ?? ''), (string) ($p['subject'] ?? ''), (string) ($p['message'] ?? ''), (array) ($p['headers'] ?? array()), $att);
				remove_filter('wp_mail_content_type', $html);
				remove_action('wp_mail_failed', $on_fail);
				if (!$ok && $err === null) $err = 'wp_mail';
				return $ok;
			}
			if ($row['channel'] === 'webhook') {
				$args = is_array($p['args'] ?? null) ? $p['args'] : array();
				$args['headers'] = array_merge(is_array($args['headers'] ?? null) ? $args['headers'] : array(), array('X-EFB-Retry' => (string) ((int) $row['attempts'] - 1)));
				$res = self::http((string) ($p['method'] ?? 'POST') === 'GET' ? 'GET' : 'POST', (string) ($p['url'] ?? ''), $args);
				$ok = self::http_ok($res);
				if (!$ok) $err = is_wp_error($res) ? $res : 'HTTP ' . wp_remote_retrieve_response_code($res);
				return $ok;
			}
			$err = 'unknown channel';
			return false;
		} finally {
			self::$off--;
		}
	}

	/* ------------------------------------------------ the addresses of a message */

	/** Webhook addresses that are called wherever they lead: stored before this list, or saved by an administrator. */
	const OPT_HOOKS = 'emsfb_webhook_urls';
	/** @var string[] host:port:address of the request being made. */
	private static $pins = array();

	/**
	 * The page a message links to: a page of this site (its own host with or without www, or one named by
	 * allowed_redirect_hosts, Polylang or the filter efb_link_hosts). Any other host becomes the site's own, with the
	 * same path; no address ('null', '') stays as it is, anything else that is no web address is the home page; an
	 * address too long for a message loses its query, one that leads past the site ($any: also that) is the home page.
	 */
	public static function link($url, $any = false) {
		if (!is_string($url) || $url === '' || $url === 'null') return $url;
		if (!preg_match('#^https?://#i', $url)) return home_url('/');
		$p = (array) wp_parse_url($url);
		$home = (array) wp_parse_url(home_url());
		$host = (string) ($p['host'] ?? '');
		$own = (array) apply_filters('allowed_redirect_hosts', array((string) ($home['host'] ?? ''), (string) wp_parse_url(site_url(), PHP_URL_HOST)), $host);
		if (function_exists('PLL') && is_callable(array(PLL()->links_model ?? null, 'get_hosts'))) $own = array_merge($own, (array) PLL()->links_model->get_hosts());
		$bare = function ($h) { return preg_replace('/^www\./', '', rtrim(strtolower((string) $h), '.')); };
		if ($host === '' || isset($p['user']) || isset($p['pass']) || !in_array($bare($host), array_map($bare, (array) apply_filters('efb_link_hosts', $own, $url)), true)) {
			$url = ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? '') . (isset($home['port']) ? ':' . $home['port'] : '') . ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
		}
		if (strlen($url) > 1000) $url = strtok($url, '?');
		return strlen($url) > 1000 || (!$any && self::outside($url)) ? home_url('/') : $url;
	}

	/** The path of an address, decoded, and that of the site. */
	private static function paths($url) {
		$p = function ($u) { return preg_replace('#/+#', '/', '/' . rawurldecode((string) wp_parse_url($u, PHP_URL_PATH))); };
		return array($p($url), rtrim($p(get_option('home') ?: home_url()), '/'), rtrim($p(site_url()), '/'));
	}

	/** Does an address of this host lead past the site: another folder, another site of the network, a screen or a file of WordPress, a name with a dot first? */
	private static function outside($url) {
		list($path, $home, $wp) = self::paths($url);
		$at = '#^(?:' . preg_quote($home, '#') . '|' . preg_quote($wp, '#') . '|)';
		if (preg_match('#[\x00-\x1f\\\\%?\#]|/\.\.?(?:/|$)|/(?:wp-[^/]*|xmlrpc)\.php(?:/|$)#i', $path) || preg_match($at . '(?:/index\.php)?/wp-(?:admin|content|includes|json)(?:/|$)#i', $path) || strpos($path, '/.', strpos($path . '/', $home . '/') === 0 ? strlen($home) : 0) !== false) return true;
		parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $q);
		if (isset($q['rest_route'])) return true;
		$host = function ($u) { return preg_replace('/^www\./', '', strtolower((string) wp_parse_url($u, PHP_URL_HOST))); };
		if (!in_array($host($url), array($host(home_url()), $host(site_url())), true)) return false; // a language's own domain
		if (strpos($path . '/', $home . '/') !== 0) return true;
		$s = is_multisite() && function_exists('get_site_by_path') ? get_site_by_path(strtolower((string) wp_parse_url($url, PHP_URL_HOST)) . (($o = wp_parse_url($url, PHP_URL_PORT)) ? ':' . $o : ''), trailingslashit($path)) : null;
		return $s && (int) $s->blog_id !== get_current_blog_id();
	}

	/** Does the query of an address of this site name only posts this visitor may open, or none, and its path no file or program beside WordPress? A path to a post not for this visitor counts like one to nothing. */
	private static function opens($url) {
		parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $q);
		$ids = array_values(array_intersect_key($q, array('page_id' => 1, 'p' => 1, 'attachment_id' => 1)));
		$types = array('pagename' => 'page', 'attachment' => 'attachment', 'name' => 'post');
		foreach (get_post_types(array(), 'objects') as $t) if ($t->query_var) $types[$t->query_var] = $t->name;
		foreach (array_intersect_key($q, $types) as $k => $v) if ($v !== '') $ids[] = is_string($v) && ($o = get_page_by_path($v, OBJECT, $types[$k])) ? $o->ID : 0;
		foreach ($ids as $i) if ($i !== '' && self::post_url($i) === '') return false;
		$port = function ($u) { $x = (int) wp_parse_url($u, PHP_URL_PORT); return in_array($x, array(80, 443), true) ? 0 : $x; };
		$bare = function ($u) { return preg_replace('/^www\./', '', strtolower((string) wp_parse_url($u, PHP_URL_HOST))); };
		if ($bare($url) === $bare(home_url()) && !in_array($port($url), array($port(home_url()), $port(site_url()), $port('http://' . wp_unslash($_SERVER['HTTP_HOST'] ?? ''))), true)) return false; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only its port is compared
		list($path, $home) = self::paths($url);
		if (rtrim(preg_replace('#/index\.php/?$#', '', $path), '/') === $home) return true;
		if (url_to_postid(untrailingslashit(get_option('home')) . substr($path, strlen($home)))) return true;
		$root = (string) ($_SERVER['DOCUMENT_ROOT'] ?? ''); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- the server's own
		return $root === '' || !@file_exists($root . $path); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir
	}

	/** The address of a post this visitor may open (published, a password: given; a private one: its reader), or ''. */
	public static function post_url($id) {
		$po = is_numeric($id) && $id > 0 ? get_post((int) $id) : null;
		return $po && ((is_post_publicly_viewable($po) && !post_password_required($po)) || ($po->post_status === 'private' && current_user_can('read_post', $po->ID))) ? (string) get_permalink($po) : '';
	}

	/** The home page's address, with any query? */
	private static function at_home($url) {
		$p = function ($u) { return rtrim(preg_replace('#/index\.php$#', '', (string) wp_parse_url($u, PHP_URL_PATH)), '/'); };
		return $p($url) === $p(home_url('/'));
	}

	/** The published posts with a form, the newest first. */
	private static function form_posts($form) {
		return class_exists('\\Emsfb\\Portal_Core') ? array_column(Portal_Core::form_pages()[(int) $form] ?? array(), 'id') : array();
	}

	/**
	 * The page an entry was sent from: the script cuts the query off, which names the page with plain permalinks. $query is
	 * it (null, an older script: the referer's), $id the script's post. The visitor's word: a query counts only for a public post.
	 */
	public static function page($url, $query = null, $id = 0, $form = 0) {
		if (!is_string($url) || $url === '' || self::link($url, true) !== $url) return $url;
		if (self::outside($url)) return home_url('/');
		if (!self::opens($url)) return self::at_home($url) || ($cut = strtok($url, '?#')) === $url ? home_url('/') : self::page($cut, '');
		if (!self::at_home($url)) return $url;
		$u = explode('?', strtok($url, '#'), 2);
		if (!isset($u[1]) && $query === null) {
			$r = explode('?', strtok(wp_unslash($_SERVER['HTTP_REFERER'] ?? ''), '#'), 2); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared and parsed
			if ($r[0] === $u[0]) $query = $r[1] ?? null;
		}
		parse_str(substr((string) ($u[1] ?? $query), 0, 2000), $q);
		$q = array_filter($q, 'is_scalar');
		$as = function ($to) use ($q) { return isset($q['lang']) && preg_match('/^[\w-]{2,12}$/', $q['lang']) ? add_query_arg('lang', $q['lang'], $to) : $to; };
		$named = array_intersect_key($q, array('page_id' => 1, 'p' => 1, 'attachment_id' => 1));
		foreach ($named as $n) if ($to = self::post_url($n)) return isset($u[1]) ? $url : $as($to);
		if (isset($u[1])) return $url;
		if ($to = self::post_url($id)) {
			parse_str((string) wp_parse_url($to, PHP_URL_QUERY), $own);
			// No query names it (an older script, an address cleaned by one): the form stands on that post.
			if (array_diff_key($own, array('lang' => 1)) && (!array_diff_assoc($own, $q) || (($query === null || get_post_type((int) $id) === 'page') && in_array((int) $id, self::form_posts($form), true)))) return $as($to);
		}
		return $url;
	}

	/** Where a bank or a link to go on with a saved form leads: a page as above, on the host at hand; who edits a page also to its preview. */
	public static function back($url) {
		if (($d = url_to_postid($url)) && current_user_can('edit_post', $d)) return $url;
		$here = strcasecmp((string) wp_parse_url($url, PHP_URL_HOST), (string) wp_parse_url('http://' . wp_unslash($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) === 0; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared
		return self::page($here ? $url : self::link($url), '');
	}

	/** The page of a message: the browser's address ($r, else the referer), or the entry's own ($page) when that names none. */
	public static function referer($page, $r = null) {
		$r = sanitize_url($r ?? wp_unslash($_SERVER['HTTP_REFERER'] ?? ''));
		$r = self::link($r) === $r ? self::page($r) : ''; // another site's address names no page here
		if (is_string($page) && strlen($page) > 5 && ($r === '' || (strpos($r, '?') === false && self::at_home($r)))) return $page;
		return $r === '' ? get_site_url() : $r;
	}

	/** Plain permalinks, an entry stored with the home page before page() (no 'page' in its w_link): a public page of its form. */
	private static function entry_page($url, $code) {
		global $wpdb;
		if (strpos($url, '?') !== false || (string) $code === '' || get_option('permalink_structure') || !self::at_home($url)) return $url;
		$e = $wpdb->get_row($wpdb->prepare("SELECT form_id, content FROM `{$wpdb->prefix}emsfb_msg_` WHERE track = %s ORDER BY msg_id DESC LIMIT 1", $code)); // phpcs:ignore WordPress.DB
		$rows = $e ? json_decode(emsfb_json_normalize_efb($e->content), true) : null;
		$l = is_array($rows) ? end($rows) : null;
		if (!is_array($l) || ($l['type'] ?? '') !== 'w_link' || isset($l['page'])) return $url;
		$to = array_filter(array_map(array(__CLASS__, 'post_url'), self::form_posts($e->form_id)));
		foreach ($to as $u) if (strpos($u, '?') === false) return $url;
		return $to ? reset($to) : $url;
	}

	/** The address of an entry on a page ($admin: as staff, or an own parameter), which may have a query itself. */
	public static function track($url, $code, $admin = false) {
		$p = explode('#', self::entry_page((string) $url, $code), 2);
		$q = explode('?', $p[0], 2);
		$rest = array_filter(explode('&', $q[1] ?? ''), function ($x) { return $x !== '' && !preg_match('/^(track|sc|user)(=|$)/', $x); });
		return $q[0] . '?' . implode('&', array_merge($rest, array('track=' . rawurlencode((string) $code)))) . ($admin ? '&' . (is_string($admin) ? $admin : 'user=admin') : '') . (isset($p[1]) ? '#' . $p[1] : '');
	}

	/** A message's links to an entry; an owner's text may build one itself: [link_page]?track=[confirmation_code]. */
	public static function track_links($text, $url, $code, $admin = false) {
		return strtr((string) $text, array($url . '?track=' . $code => $to = self::track($url, $code, $admin), self::track($url, $code) => $to));
	}

	/** Messages sent before had "?page_id=5?track=CODE" for such a page: open the entry they mean. */
	public static function old_track_link() {
		$u = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- matched below, sent on by wp_safe_redirect()
		if (stripos($u, 'track', 1) === false || !preg_match('/^([^?]*\?(?:[^?]*&)?[^?=&]+=(?:(?!%2F|%3A)[\w%.~+-])*?)(?:\?|%3F)track(?:=|%3D)([^?=&]{6,})(?=[?&]|$)/i', $u, $m)) return;
		nocache_headers();
		wp_safe_redirect(self::track('/' . ltrim($m[1], '/'), rawurldecode($m[2]), strpos($u, 'user=admin') !== false));
		exit;
	}

	/**
	 * The [text](link)s of an answer in an e-mail ($html: escaped) as links: in the choice types, and in any other field
	 * (yes/no, priced lists, countries) those that stand like that in the form's own rows. A typed one stays text.
	 */
	public static function own_links($html, $type, $form, callable $esc) {
		$re = '/\[([^\]]+)\]\((https?:\/\/[^\s)"<]+)\)/';
		$own = array();
		$all = preg_match('/^(?!payMulti).*(?:checkbox|radio|select)$/i', $type);
		if (!$all && is_array($form)) {
			$form = array_slice($form, 1);
			array_walk_recursive($form, function ($v) use (&$own, $re, $esc) {
				if (is_string($v) && strpos($v, '](http') && preg_match_all($re, $esc($v), $m)) $own += array_flip($m[0]);
			});
		}
		return preg_replace_callback($re, function ($m) use ($all, $own) { return $all || isset($own[$m[0]]) ? '<a href="' . $m[2] . '">' . $m[1] . '</a>' : $m[0]; }, $html);
	}

	/** One request of a webhook: to a public address (redirects too), to this site itself, or to a known one (OPT_HOOKS). */
	public static function http($method, $url, array $args) {
		$args['method'] = $method;
		self::$pins = array();
		$ip = self::public_ip($url);
		if (!$ip && $ip !== '') return self::known($url) ? wp_remote_request($url, $args) : new \WP_Error('efb_webhook_address', $ip === null ? 'Could not resolve host' : 'private address');
		$hop = function (&$to) {
			$ip = self::public_ip($to);
			if (!$ip && $ip !== '') throw new \WpOrg\Requests\Exception('private address', 'efb_webhook_address');
		};
		// The request goes to the address that was checked. A server without an IPv4 route (IPv6 only) finds its own way to the host.
		$pins = function () { return self::$pins && (!function_exists('stream_socket_client') || @stream_socket_client('udp://192.0.2.1:9')) ? self::$pins : array(); }; // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged
		$pin = function ($curl) use ($pins) {
			if ($p = $pins()) curl_setopt($curl, CURLOPT_RESOLVE, $p); // phpcs:ignore WordPress.WP.AlternativeFunctions
		};
		// Without cURL: http by its address; https keeps the name, which the certificate has to match.
		$sock = function (&$to) use ($pins) {
			foreach (strpos($to, 'tcp://') === 0 ? $pins() : array() as $p) {
				list($h, $port, $ip) = explode(':', $p, 3);
				if (strtolower($to) === "tcp://{$h}:{$port}") { $to = "tcp://{$ip}:{$port}"; return; }
			}
		};
		add_action('requests-requests.before_redirect', $hop);
		add_action('http_api_curl', $pin, 99);
		add_action('requests-fsockopen.remote_socket', $sock, 99);
		try {
			return wp_remote_request($url, $args);
		} finally {
			remove_action('requests-requests.before_redirect', $hop);
			remove_action('http_api_curl', $pin, 99);
			remove_action('requests-fsockopen.remote_socket', $sock, 99);
		}
	}

	/** May the webhook address $url be saved switched on? A private one: only when it is known, or an administrator saves it. */
	public static function webhook_ok($url) {
		return self::known($url) || self::public_ip($url) !== false || (current_user_can(is_multisite() ? 'manage_network_options' : 'manage_options') && self::known($url, true));
	}

	/** Is $url in OPT_HOOKS? The first call makes the list from the stored forms; $add puts $url in it. */
	public static function known($url, $add = false) {
		$key = function ($u) { return md5(remove_query_arg(array('track_code', 'event_type', 'webhook_id', 'rule_id', 'form_id'), esc_url_raw((string) $u, array('http', 'https')))); };
		$list = get_option(self::OPT_HOOKS);
		if (!is_array($list)) {
			global $wpdb;
			$list = array();
			foreach ((array) $wpdb->get_col("SELECT form_structer FROM `{$wpdb->prefix}emsfb_form` WHERE form_structer LIKE '%webhook\_rules%'") as $s) {
				$f = json_decode(emsfb_json_normalize_efb($s), true);
				foreach ((array) ($f[0]['webhook_rules'] ?? array()) as $r) if (is_array($r) && !empty($r['url'])) $list[$key($r['url'])] = 1;
			}
			if ($wpdb->last_error === '') update_option(self::OPT_HOOKS, $list, false);
		}
		if ($add && !isset($list[$key($url)])) {
			$list[$key($url)] = 1;
			update_option(self::OPT_HOOKS, $list, false);
		}
		return isset($list[$key($url)]) || (bool) apply_filters('efb_webhook_url_allowed', false, $url);
	}

	/** The address behind $url: a public IP; '' = this site itself (or the site's HTTP proxy looks it up); null = unknown host; false = not a public address. */
	private static function public_ip($url) {
		$p = (array) wp_parse_url((string) $url);
		$h = strtolower(trim((string) ($p['host'] ?? ''), '[]'));
		if ($h === '') return false;
		if (preg_match('/[^\x00-\x7f]/', $h)) {
			try { $h = \WpOrg\Requests\IdnaEncoder::encode($h); } catch (\Throwable $e) { return null; }
		}
		$port = (int) ($p['port'] ?? (strtolower((string) ($p['scheme'] ?? '')) === 'https' ? 443 : 80));
		$home = (array) wp_parse_url(home_url());
		if ($h === strtolower((string) ($home['host'] ?? '')) && in_array($port, isset($home['port']) ? array((int) $home['port']) : array(80, 443), true)) return '';
		$ip = trim(gethostbyname($h)); // the name itself when it has no IPv4 address
		if (!filter_var($ip, FILTER_VALIDATE_IP)) {
			$aaaa = function_exists('dns_get_record') ? @dns_get_record($h, DNS_AAAA) : array(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$ip = (string) ($aaaa[0]['ipv6'] ?? '');
			if ($ip === '') {
				$x = new \WP_HTTP_Proxy();
				return $x->is_enabled() && $x->send_through_proxy($url) ? '' : null;
			}
		}
		$x = bin2hex((string) inet_pton($ip)); // and the ranges PHP's filter does not know: shared, protocol, benchmark, multicast; 6to4, Teredo, documentation
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || preg_match(strlen($x) === 8 ? '/^(?:64[4-7]|c00000|c61[23]|e)/' : '/^(?:[^23]|2002|20010[01]|20010db8|3fff0)/', $x)) return false;
		if ($ip !== $h) self::$pins[] = $h . ':' . $port . ':' . (strpos($ip, ':') === false ? $ip : '[' . $ip . ']'); // an address in the URL needs no lookup
		return $ip;
	}

	/** A webhook went out: a 2xx answer. */
	public static function http_ok($res) {
		if (is_wp_error($res) || !is_array($res)) return false;
		$c = (int) wp_remote_retrieve_response_code($res);
		return $c >= 200 && $c < 300;
	}

	/** The jobs that failed after their last try (the owner's notice). */
	public static function failed($limit = 50) {
		global $wpdb;
		if (!self::ready(false)) return array();
		return (array) $wpdb->get_results($wpdb->prepare("SELECT id, form_id, track, channel, dest, attempts, updated, last_error FROM %i WHERE state = 'failed' ORDER BY id DESC LIMIT %d", $wpdb->prefix . self::TABLE, (int) $limit), ARRAY_A);
	}

	/** QA r13 N2: seconds past its time after which a job means WP-Cron is not running (the owner is told). */
	const LATE = 3600;

	/**
	 * QA r13 N2: jobs more than an hour past their time: still "queued" (WP-Cron did not run: DISABLE_WP_CRON without
	 * a system cron, a lost event) or "sending" since then (cut off with its process, never picked up again).
	 */
	public static function overdue($limit = 50) {
		global $wpdb;
		if (!self::ready(false)) return array();
		$cut = self::now() - self::LATE;
		return (array) $wpdb->get_results($wpdb->prepare("SELECT id, form_id, track, channel, dest, attempts, updated, last_error FROM %i WHERE (state = 'queued' AND next_at < %d) OR (state = 'sending' AND updated < %d) ORDER BY id DESC LIMIT %d", $wpdb->prefix . self::TABLE, $cut, $cut, (int) $limit), ARRAY_A);
	}

	/**
	 * QA r21 O3: how many there are in all when the notice's list ($rows, 50 at most) is full. Only what the index
	 * (state, next_at) holds is read: about 30 ms on 100,000 jobs (overdue()'s own condition: over a second).
	 */
	private static function total(array $rows, $late = false) {
		global $wpdb;
		$n = count($rows);
		if ($n < 50) return $n;
		$t = $wpdb->prefix . self::TABLE;
		$all = $late ? $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE state IN ('queued', 'sending') AND next_at < %d", $t, self::now() - self::LATE))
			: $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE state = 'failed'", $t));
		return max($n, (int) $all);
	}

	/** QA r13 N2: "Try again now" for the late jobs too: due now (a send cut off long ago is queued again). */
	public static function retry_overdue() {
		global $wpdb;
		if (!self::ready(false)) return 0;
		$t = $wpdb->prefix . self::TABLE;
		$now = self::now();
		$cut = $now - self::LATE;
		$n = (int) $wpdb->query($wpdb->prepare("UPDATE `{$t}` SET next_at = %d WHERE state = 'queued' AND next_at < %d", $now, $cut)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n += (int) $wpdb->query($wpdb->prepare("UPDATE `{$t}` SET state = 'queued', next_at = %d, last_error = 'interrupted' WHERE state = 'sending' AND updated < %d", $now, $cut)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $n;
	}

	/** "Try again": every failed job gets one more try now. */
	public static function retry_failed($spawn = true) {
		global $wpdb;
		if (!self::ready(false)) return 0;
		$t = $wpdb->prefix . self::TABLE;
		// One more try (a failure leaves it "failed" again: its count is already past the retries).
		$n = (int) $wpdb->query($wpdb->prepare("UPDATE `{$t}` SET state = 'queued', next_at = %d WHERE state = 'failed'", self::now())); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ($n) { self::schedule(self::now()); if ($spawn && function_exists('spawn_cron')) spawn_cron(); }
		return $n;
	}

	/** Dismiss: the owner knows; the failed jobs are kept 30 days more, then forgotten. */
	public static function dismiss_failed() {
		global $wpdb;
		if (!self::ready(false)) return 0;
		return (int) $wpdb->query($wpdb->prepare("UPDATE %i SET state = 'dismissed', updated = %d WHERE state = 'failed'", $wpdb->prefix . self::TABLE, self::now()));
	}

	private static function t($k, $fb) {
		$fn = function_exists('get_efbFunction') ? get_efbFunction() : null;
		$t = $fn && method_exists($fn, 'text_efb') ? $fn->text_efb(array($k)) : array();
		$out = is_array($t) && !empty($t[$k]) ? html_entity_decode((string) $t[$k], ENT_QUOTES, 'UTF-8') : $fb;
		$alt = self::existing($k);
		return $alt ? self::or_existing($out, $fb, $alt[0], $alt[1]) : $out;
	}

	/**
	 * QA r17 V3 (decision 22): the notice's phrases are newer than the language packs. On a screen that is not in
	 * English, a phrase that comes back in English is said with existing, already translated phrases until the pack
	 * has it (emsfb_phrase_or_existing_efb()); the owner's own wording and English screens are unchanged.
	 * Returns array(parts, format) for a phrase key, or null.
	 */
	private static function existing($k, $n = 0) {
		$saved = array(__('Everything is saved', 'easy-form-builder'), 'Everything is saved');
		switch ($k) {
			case 'nqFailedN': return array(array(array(__('Not delivered', 'easy-form-builder'), 'Not delivered'), emsfb_notice_count_efb($n), $saved), '%1$s: %2$s. %3$s.');
			case 'nqLateN': return array(array(array(__('Delivery is taking longer than expected', 'easy-form-builder'), 'Delivery is taking longer than expected'), emsfb_notice_count_efb($n), $saved), '%1$s: %2$s. %3$s.');
			case 'nqRetry': return array(array(array(__('Try again', 'easy-form-builder'), 'Try again')), '%s');
			case 'nqDismiss': return array(array(array(__('Dismiss', 'easy-form-builder'), 'Dismiss')), '%s');
			case 'nqRetrying': return array(array(array(__('Sending&hellip;', 'easy-form-builder'), 'Sending&hellip;')), '%s');
			case 'nqDismissed': return array(array(array(__('Done', 'easy-form-builder'), 'Done'), $saved), '%1$s. %2$s.');
			case 'nqAjaxFail': return array(array(array(__('Please ensure that you have a stable internet connection and try again.', 'easy-form-builder'), 'Please ensure that you have a stable internet connection and try again.')), '%s');
			case 'nqEmail': return array(array(array(__('Email', 'easy-form-builder'), 'Email')), '%s');
		}
		return null;
	}

	/** QA r19 U1: "What you can do now: «<this notice's Try again button>»" (parts for or_fuller()). */
	private static function todo() {
		return array(array(__('What you can do now', 'easy-form-builder'), 'What you can do now'), self::t('nqRetry', 'Try again now'));
	}

	/** QA r19 U1: the fuller line (with WHY / WHAT TO DO) where every phrase of it is translated, else the shorter one. */
	private static function or_fuller($text, $en, array $full, array $short) {
		$got = self::or_existing($text, $en, $full[0], $full[1]);
		return $got !== $text ? $got : self::or_existing($text, $en, $short[0], $short[1]);
	}

	private static function or_existing($text, $en, array $parts, $format) {
		return function_exists('emsfb_phrase_or_existing_efb') ? emsfb_phrase_or_existing_efb($text, $en, $parts, $format) : $text;
	}

	/** "N notifications could not be delivered": what, to whom, for which entry; Try again, dismiss. */
	public static function render_notice() {
		if (!current_user_can('manage_options')) return;
		$rows = self::failed();
		$late = self::overdue(); // QA r13 N2
		if (!$rows && !$late) return;
		global $wpdb;
		if (function_exists('get_efbFunction')) get_efbFunction(); // loads functions.php (the notices' words), nothing else on the page may have
		$n = self::total($rows);
		$txt = '';
		if ($n) {
			/* translators: QA r12 S4: %s: a number of form notifications (e-mails, webhooks) that could not be delivered after several tries */
			$tpl = _n('%s notification could not be delivered, even after several tries. The entry is saved; you can try again or contact the person yourself.', '%s notifications could not be delivered, even after several tries. The entries are saved; you can try again or contact the people yourself.', $n, 'easy-form-builder');
			$en = $n === 1 ? '%s notification could not be delivered, even after several tries. The entry is saved; you can try again or contact the person yourself.' : '%s notifications could not be delivered, even after several tries. The entries are saved; you can try again or contact the people yourself.';
			$txt = sprintf($tpl, emsfb_notice_count_efb($n, $tpl !== $en)); // QA r20 U3: a translated sentence, the page's digits
			$alt = self::existing('nqFailedN', $n); // QA r17 V3
			// QA r19 U1: and what to do ("… What you can do now: «Try again».").
			$txt = self::or_fuller($txt, sprintf($en, number_format_i18n($n)), array(array_merge($alt[0], self::todo()), $alt[1] . ' %' . (count($alt[0]) + 1) . '$s: «%' . (count($alt[0]) + 2) . '$s».'), $alt);
		}
		$late_txt = '';
		if ($late) {
			$m = self::total($late, true);
			/* translators: QA r13 N2: %s: a number of form notifications (e-mails, webhooks) still waiting more than an hour after their time, because the site's scheduled tasks (WP-Cron) do not run */
			$tpl = _n('%s notification has been waiting for more than an hour. Scheduled tasks (WP-Cron) on this site do not seem to run, so it was not sent. The entry is saved; you can send it now.', '%s notifications have been waiting for more than an hour. Scheduled tasks (WP-Cron) on this site do not seem to run, so they were not sent. The entries are saved; you can send them now.', $m, 'easy-form-builder');
			$en = $m === 1 ? '%s notification has been waiting for more than an hour. Scheduled tasks (WP-Cron) on this site do not seem to run, so it was not sent. The entry is saved; you can send it now.' : '%s notifications have been waiting for more than an hour. Scheduled tasks (WP-Cron) on this site do not seem to run, so they were not sent. The entries are saved; you can send them now.';
			$late_txt = sprintf($tpl, emsfb_notice_count_efb($m, $tpl !== $en));
			$alt = self::existing('nqLateN', $m); // QA r17 V3
			$saved = array(__('Everything is saved', 'easy-form-builder'), 'Everything is saved');
			/* QA r19 U1 (decision 22): the short line lost WHY and WHAT TO DO. WHY with WordPress' own Site Health phrase
			 * ("A scheduled event is late", WP-Cron), or "WP-Cron" alone where WordPress has no translation of it; WHAT
			 * TO DO names this notice's button: "…: 2. Reason: … (WP-Cron). Everything is saved. What you can do now:
			 * «Try again»." */
			$wp = function_exists('emsfb_wp_phrase_efb') ? emsfb_wp_phrase_efb('A scheduled event is late') : array('', '');
			$why = array(array(__('Reason', 'easy-form-builder'), 'Reason'), $wp[0] !== '' && $wp[0] !== $wp[1] ? html_entity_decode($wp[0], ENT_QUOTES, 'UTF-8') . ' (WP-Cron)' : 'WP-Cron');
			$full = array(array_merge(array($alt[0][0], $alt[0][1]), $why, array($saved), self::todo()), '%1$s: %2$s. %3$s: %4$s. %5$s. %6$s: «%7$s».');
			/* QA r18 U2: that phrase says "e-mail delivery" in some packs (fa). When a late job is not an e-mail, the
			 * neutral "Waiting for delivery" names the channels instead: "… (Email، Webhook): 2. Everything is saved." */
			$chs = array_values(array_unique(array_map(function ($r) { return (string) $r['channel']; }, $late)));
			sort($chs);
			if ($chs !== array('email')) {
				$names = array_map(function ($c) { return $c === 'webhook' ? self::t('nqWebhook', 'Webhook') : self::t('nqEmail', 'E-mail'); }, $chs);
				$sep = function_exists('wp_get_list_item_separator') ? wp_get_list_item_separator() : ', ';
				$alt = array(array(array(__('Waiting for Delivery', 'easy-form-builder'), 'Waiting for Delivery'), implode($sep, $names), emsfb_notice_count_efb($m), $saved), '%1$s (%2$s): %3$s. %4$s.');
				$full = array(array_merge(array($alt[0][0], $alt[0][1], $alt[0][2]), $why, array($saved), self::todo()), '%1$s (%2$s): %3$s. %4$s: %5$s. %6$s. %7$s: «%8$s».');
			}
			$late_txt = self::or_fuller($late_txt, sprintf($en, number_format_i18n($m)), $full, $alt);
			// A lost retry event is put back (the owner's visit is a request too).
			if (function_exists('wp_next_scheduled') && !wp_next_scheduled(self::HOOK)) self::schedule(self::now());
		}
		$items = array();
		foreach (array_slice(array_merge($rows, $late), 0, 5) as $r) {
			$f = $wpdb->get_row($wpdb->prepare("SELECT form_name, form_type FROM `{$wpdb->prefix}emsfb_form` WHERE form_id = %d", (int) $r['form_id'])); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ch = $r['channel'] === 'webhook' ? self::t('nqWebhook', 'Webhook') : self::t('nqEmail', 'E-mail');
			$dest = $r['channel'] === 'webhook' ? (string) wp_parse_url((string) $r['dest'], PHP_URL_HOST) : (string) $r['dest'];
			$url = admin_url('admin.php?page=Emsfb&state=show-messages&id=' . (int) $r['form_id'] . '&form_type=' . rawurlencode($f ? (string) $f->form_type : 'form'));
			$items[] = '<li style="unicode-bidi:plaintext"><bdi>' . esc_html($ch) . '</bdi> → <bdi>' . esc_html($dest) . '</bdi> · <a href="' . esc_url($url) . '"><bdi>' . esc_html($f ? (string) $f->form_name : '#' . (int) $r['form_id']) . '</bdi></a>'
				. ($r['track'] !== '' ? ' · <bdi>' . esc_html((string) $r['track']) . '</bdi>' : '') . '</li>';
		}
		$paras = ($txt !== '' ? '<p style="unicode-bidi:plaintext">' . emsfb_notice_text_efb($txt) . '</p>' : '') . ($late_txt !== '' ? '<p style="unicode-bidi:plaintext" data-efb-nq-late="' . $m . '">' . emsfb_notice_text_efb($late_txt) . '</p>' : '');
		echo '<div class="notice ' . ($n ? 'notice-error' : 'notice-warning') . ' efb efb-nq-notice" data-efb-notice="notify_failed" dir="auto">' . $paras . '<ul style="list-style:disc;padding-inline-start:1.5em">' . implode('', $items) . '</ul>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
			. '<p><button type="button" class="button button-primary" data-efb-nq="retry">' . esc_html(self::t('nqRetry', 'Try again now')) . '</button>'
			// Late jobs are not given up: "I have dealt with it" only hides the failed ones.
			. ($n ? ' <button type="button" class="button" data-efb-nq="dismiss">' . esc_html(self::t('nqDismiss', 'I have dealt with it')) . '</button>' : '') . '</p>'
			. '<p class="efb-nq-status" role="status" aria-live="polite" style="unicode-bidi:plaintext"></p></div>';
		$done = esc_js(self::t('nqRetrying', 'Trying again now. This notice goes away when they are delivered.'));
		$gone = esc_js(self::t('nqDismissed', 'Done. The entries stay as they are.'));
		$fail = esc_js(self::t('nqAjaxFail', 'That did not work. Check your connection and try again.'));
		// QA r13 N4: a refused or failed request says so, gives the buttons back and keeps the focus on the button.
		wp_print_inline_script_tag("(function(){if(window.efbNqJs)return;window.efbNqJs=1;document.addEventListener('click',function(e){var b=e.target.closest&&e.target.closest('[data-efb-nq]');if(!b||b.disabled)return;var n=b.closest('.efb-nq-notice'),s=n.querySelector('.efb-nq-status'),d=b.getAttribute('data-efb-nq'),all=n.querySelectorAll('[data-efb-nq]');all.forEach(function(x){x.disabled=true;});s.textContent='';"
			. "var no=function(){all.forEach(function(x){x.disabled=false;});s.textContent='" . $fail . "';b.focus();};var f=new FormData();f.append('action','efb_notify_queue');f.append('do',d);f.append('nonce','" . esc_js(wp_create_nonce('wp_rest')) . "');"
			. "fetch('" . esc_js(esc_url_raw(admin_url('admin-ajax.php'))) . "',{method:'POST',body:f,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){if(j&&j.success){s.textContent=d==='retry'?'" . $done . "':'" . $gone . "';}else{no();}}).catch(no);});})();");
	}

	/** AJAX efb_notify_queue: do retry | dismiss (manage_options, nonce wp_rest). */
	public static function ajax() {
		if (!check_ajax_referer('wp_rest', 'nonce', false) || !current_user_can('manage_options')) wp_send_json_error(array('m' => 'forbidden'), 403);
		$do = isset($_POST['do']) ? sanitize_key(wp_unslash($_POST['do'])) : '';
		if ($do === 'retry') {
			// QA r13 N2: the failed and the late jobs are sent now, after the answer, without waiting on WP-Cron.
			$q = self::retry_failed(false) + self::retry_overdue();
			self::reply_then(array('queued' => $q), function () {
				for ($i = 0; $i < 10 && self::run() >= 20; $i++);
			});
		}
		if ($do === 'dismiss') wp_send_json_success(array('dismissed' => self::dismiss_failed()));
		wp_send_json_error(array('m' => 'unknown'), 400);
	}
}
