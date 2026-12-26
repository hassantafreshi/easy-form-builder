<?php
/**
 * SEC-05 / F12-1 (phase 2): the secrets of the settings are encrypted at rest.
 *
 * What is encrypted ("enc:v1:…", the payment framework's helper \Emsfb\Payments\Secrets, the same as the CAPTCHA
 * add-ons' and the payment gateways' secrets):
 *  - in the settings row (table emsfb_setting) and every copy of it (the transient emsfb_settings_transient, the object
 *    cache): the reCAPTCHA secrets (secretKey, rciSecretKey, rc3SecretKey), the secrets of the other two CAPTCHA providers of an F12 site
 *    until their add-ons move them (hcSecretKey, tsSecretKey), the activation code (activeCode) and the key that signs
 *    the e-mail links (email_key); the filter efb_encrypted_setting_keys may add keys;
 *  - the options emsfb_pro_activeCode and emsfb_email_key (filters on get_option / update_option, so their readers and
 *    writers are unchanged).
 * Upgrade audit U4 / U5 (version 2 of the move): every settings row (the older rows too, not only the newest), the
 * Telegram bot token (option emsfb_telegram_bot_token), the private keys of the Google Sheets connections (option
 * emsfb_googlesheet_settings, connections[*][private_key]) and the row's Stripe / PayPal / Zarinpal secrets (stripeSKey,
 * paypalSKey, payToken) once that gateway's keys are in the payment framework's own encrypted store (emsfb_pgw_*) and
 * the add-on has moved the row's keys to its own store (emsfb_pay_<type>_moved);
 * until then the payment add-ons read them from the row as plain text. Site keys and the map key are public by design.
 *
 * get_setting_Emsfb() gives the plugin and its add-ons the values in plain text, in memory only; efbFunction::
 * set_setting_Emsfb() encrypts them before it writes (an unchanged value keeps its stored text). A secret that cannot be
 * read (the site's security keys changed) reads as empty, so nothing is sent with it, but it is never wiped (P2 review
 * R23 / R24): an empty value never replaces its stored text, so putting the old security keys back brings it back. It
 * is flagged (option emsfb_secrets_unreadable) and a notice on the Dashboard, the Plugins screen and the plugin's
 * screens asks the admin to enter it again; meanwhile the plan is kept (efbFunction::is_efb_pro()) and a form that
 * uses that CAPTCHA gets the soft check of a CAPTCHA without keys (F12b §5: the hidden field and the minimum time).
 * Only the admin's "Remove the unreadable CAPTCHA keys" (forget_unreadable()) clears such keys.
 * Sites are moved once (migrate(), on init; the option emsfb_secrets_at_rest, 2 for this version of the move). Before
 * going back to a release without this, the admin clicks "Prepare to go back" (Payments › Moved forms, and the warning
 * WordPress shows before an older version is uploaded; option emsfb_secrets_plaintext; the payment keys of the older
 * fields too: Payments\Keys_Back), or defines EFB_SECRETS_PLAINTEXT
 * as true in wp-config.php: the secrets are written back in plain text and stay so until "Encrypt the keys again".
 * Upgrade audit U1: a site that went back without that step lost Pro there (the old release read the encrypted code as
 * another domain's); restore_pro() gives it back here when the code is valid for this domain.
 */
namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class Setting_Secrets {

	const KEYS = array('secretKey', 'rciSecretKey', 'rc3SecretKey', 'hcSecretKey', 'tsSecretKey', 'activeCode', 'email_key');

	const OPTIONS = array('emsfb_pro_activeCode', 'emsfb_email_key', 'emsfb_telegram_bot_token');

	/** U5: options that hold arrays: the option => the secret's key in each item of its "connections". */
	const NESTED = array('emsfb_googlesheet_settings' => 'private_key');

	/** U5: the row's gateway secrets => the payment framework's store of the gateway they moved to. */
	const GATEWAY_KEYS = array('stripeSKey' => 'stripecheckout', 'paypalSKey' => 'paypalcheckout', 'payToken' => 'zarinpalgate');

	/** The version of the move (1: SEC-05; 2: every row, the Telegram and Google Sheets keys, the moved gateway keys). */
	const MOVE_VERSION = 2;

	/** U1: "Prepare to go back" (the secrets in plain text until "Encrypt the keys again"); the time it was clicked. */
	const BACK = 'emsfb_secrets_plaintext';

	/** S24: how long the plan is kept while the activation code cannot be read. */
	const CODE_GRACE_DAYS = 30;

	/** 1 when this site's secrets were moved to encrypted storage. */
	const FLAG = 'emsfb_secrets_at_rest';

	const PREFIX = 'enc:v1:';

	/** Keys of this request that could not be read. */
	private static $unreadable = array();

	/** The option filters pass the stored text through while set. */
	private static $raw = false;

	/** R23: the keys that could not be read, kept for the other screens' notice ({key: time}). */
	const UNREADABLE = 'emsfb_secrets_unreadable';

	/** The CAPTCHA secrets of the row (what forget_unreadable() may clear). */
	const CAPTCHA_KEYS = array('secretKey', 'rciSecretKey', 'rc3SecretKey', 'hcSecretKey', 'tsSecretKey');

	/** R24: the keys the admin removes on purpose in this request (an empty value may then replace them). */
	private static $clearing = array();

	public static function register() {
		if (!function_exists('add_filter')) return;
		if (self::keys_back()) \Emsfb\Payments\Keys_Back::register();
		foreach (self::OPTIONS as $o) {
			add_filter('option_' . $o, array(__CLASS__, 'option_out'), 1, 2);
			add_filter('pre_update_option_' . $o, array(__CLASS__, 'option_in'), 99, 3);
		}
		foreach (array_keys(self::NESTED) as $o) {
			add_filter('option_' . $o, array(__CLASS__, 'nested_out'), 1, 2);
			add_filter('pre_update_option_' . $o, array(__CLASS__, 'nested_in'), 99, 3);
		}
		add_action('init', array(__CLASS__, 'maybe_migrate'), 20);
		// A gateway's keys reaching emsfb_pgw_* after the move (the background move of older payment forms runs later):
		// the row's copy of that secret is encrypted on the next page load.
		foreach (array_unique(self::GATEWAY_KEYS) as $slug) {
			add_action('add_option_emsfb_pgw_' . $slug, array(__CLASS__, 'gateway_saved'));
			add_action('update_option_emsfb_pgw_' . $slug, array(__CLASS__, 'gateway_saved'));
		}
		// … and when the add-on has moved the row's keys to its own store (gateway_moved() waits for that).
		foreach (array('stripe', 'paypal', 'persiapay') as $type) {
			foreach (array('gateway_saved', 'late_rows') as $fn) {
				add_action('add_option_emsfb_pay_' . $type . '_moved', array(__CLASS__, $fn));
				add_action('update_option_emsfb_pay_' . $type . '_moved', array(__CLASS__, $fn));
			}
		}
		add_action('emsfb_daily_maintenance', array(__CLASS__, 'late_rows'));
		add_action('admin_notices', array(__CLASS__, 'notice'));
		add_action('admin_notices', array(__CLASS__, 'back_notice'));
		add_action('admin_post_efb_secrets_forget', array(__CLASS__, 'forget_action'));
		add_action('admin_post_efb_secrets_back', array(__CLASS__, 'back_action'));
		add_action('admin_post_efb_secrets_resume', array(__CLASS__, 'resume_action'));
		add_filter('upgrader_source_selection', array(__CLASS__, 'downgrade_feedback'), 10, 4);
		// WordPress applies 'install_plugin_overwrite_comparison' (5.5+) under the version table of Plugins › Upload.
		add_filter('install_plugin_overwrite_comparison', array(__CLASS__, 'downgrade_compare'), 10, 3);
	}

	/** Whether the class that gives the payment keys back to an older version is there. */
	private static function keys_back() {
		if (!class_exists('\\Emsfb\\Payments\\Keys_Back') && is_readable(__DIR__ . '/payments/class-Emsfb-payment-keys-back.php')) require_once __DIR__ . '/payments/class-Emsfb-payment-keys-back.php';
		return class_exists('\\Emsfb\\Payments\\Keys_Back');
	}

	/** The keys of the row that are kept encrypted. */
	public static function keys() {
		$k = self::KEYS;
		if (function_exists('apply_filters')) $k = (array) apply_filters('efb_encrypted_setting_keys', $k);
		// U5: the gateway secrets are opened wherever they are encrypted; they are encrypted only once moved (gateway_moved()).
		$k = array_merge(array_filter($k, 'is_string'), array_keys(self::GATEWAY_KEYS));
		return array_values(array_unique(array_diff($k, array('stripePKey', 'paypalPKey'))));
	}

	/** @var array<string,bool> */
	private static $moved = array();

	/**
	 * U5: whether a row's gateway secret ($key of GATEWAY_KEYS) has its gateway's keys in the payment framework's store
	 * (emsfb_pgw_<slug> with a secret), so nothing reads it from the row any more and it can be encrypted there.
	 */
	public static function gateway_moved($key) {
		if (!isset(self::GATEWAY_KEYS[$key])) return false;
		if (!isset(self::$moved[$key])) {
			$raw = function_exists('get_option') ? get_option('emsfb_pgw_' . self::GATEWAY_KEYS[$key], array()) : array();
			if (is_string($raw)) $raw = json_decode($raw, true);
			// P2 final: and the add-on has moved the row's keys to its own store (emsfb_pay_<type>_moved). Its move reads
			// the newest row as stored and copies it; sealed before that, the key was sealed twice and could not be used.
			$addon = array('stripeSKey' => 'stripe', 'paypalSKey' => 'paypal', 'payToken' => 'persiapay');
			self::$moved[$key] = is_array($raw) && !empty($raw['secret']) && is_array($raw['secret'])
				&& function_exists('get_option') && (int) get_option('emsfb_pay_' . $addon[$key] . '_moved', 0) >= 1;
		}
		return self::$moved[$key];
	}

	/**
	 * A gateway's keys were saved in emsfb_pgw_*: on a site already moved, the move runs once more on the next load
	 * (maybe_migrate) so the row's plain-text copy of that gateway's secret is encrypted too. Nothing is written here.
	 */
	public static function gateway_saved() {
		self::$moved = array();
		global $wpdb;
		if (!is_object($wpdb) || self::plaintext_mode() || !function_exists('get_option') || (int) get_option(self::FLAG, 0) < self::MOVE_VERSION) return;
		$row = self::table_row();
		$redo = false;
		if (is_array($row)) foreach (array_keys(self::GATEWAY_KEYS) as $k) {
			if (!empty($row[$k]) && is_string($row[$k]) && !self::is_sealed($row[$k]) && self::gateway_moved($k)) { $redo = true; break; }
		}
		if ($redo) update_option(self::FLAG, self::MOVE_VERSION - 1, true);
	}

	/** Tests. */
	public static function reset_moved() {
		self::$moved = array();
	}

	/** Whether the secrets are kept in plain text: EFB_SECRETS_PLAINTEXT, or the admin's "Prepare to go back". */
	public static function plaintext_mode() {
		if (defined('EFB_SECRETS_PLAINTEXT') && EFB_SECRETS_PLAINTEXT) return true;
		return function_exists('get_option') && (int) get_option(self::BACK, 0) > 0;
	}

	/** Whether encryption can be used here (the payment framework's helper and sodium or OpenSSL). */
	public static function crypto() {
		if (!class_exists('\\Emsfb\\Payments\\Secrets') && is_readable(__DIR__ . '/payments/class-Emsfb-payment-secrets.php')) require_once __DIR__ . '/payments/class-Emsfb-payment-secrets.php';
		return class_exists('\\Emsfb\\Payments\\Secrets') && \Emsfb\Payments\Secrets::available();
	}

	/**
	 * Whether the key can be made now: it comes from wp_salt() (pluggable.php, loaded after the plugins) unless
	 * EFB_PAYMENTS_KEY is set. Before that a value is neither opened nor encrypted (it stays as stored), and
	 * get_setting_Emsfb() does not keep such a copy for the rest of the request.
	 */
	public static function key_ready() {
		return function_exists('wp_salt') || (defined('EFB_PAYMENTS_KEY') && EFB_PAYMENTS_KEY);
	}

	public static function is_sealed($v) {
		return is_string($v) && strpos($v, self::PREFIX) === 0;
	}

	/** Plain text of a stored value: unchanged when not encrypted, '' when it cannot be read. */
	public static function open_value($v, $key = '') {
		if (!self::is_sealed($v) || !self::key_ready()) return $v;
		$p = self::crypto() ? \Emsfb\Payments\Secrets::decrypt($v) : null;
		if ($p === null) {
			self::$unreadable[(string) $key] = true;
			self::flag($key, true);
			return '';
		}
		self::flag($key, false);
		return $p;
	}

	/** R24: whether $stored is encrypted text this site cannot read now (its security keys changed). */
	public static function unreadable_text($stored) {
		if (!self::is_sealed($stored) || !self::key_ready()) return false;
		return !self::crypto() || \Emsfb\Payments\Secrets::decrypt($stored) === null;
	}

	/** What to store for $plain: its encrypted text ($stored when that already holds the same value). */
	public static function seal_value($plain, $stored = null, $key = '') {
		// R24: an empty value never wipes a secret that cannot be read; only the admin's removal does (forget_unreadable()).
		if (($plain === '' || $plain === null) && !isset(self::$clearing[(string) $key]) && self::unreadable_text($stored)) return $stored;
		if ((string) $key !== '' && (is_string($plain) && $plain !== '' && !self::is_sealed($plain) || isset(self::$clearing[(string) $key]))) self::flag($key, false);
		if (self::plaintext_mode()) return self::open_value($plain);
		if (!is_string($plain) || $plain === '' || self::is_sealed($plain) || !self::key_ready() || !self::crypto()) return $plain;
		if (isset(self::GATEWAY_KEYS[(string) $key]) && (class_exists('\\Emsfb\\Payments\\Keys_Back', false) && \Emsfb\Payments\Keys_Back::$writing || !self::is_sealed($stored) && !self::gateway_moved((string) $key))) return $plain;
		if (self::is_sealed($stored) && \Emsfb\Payments\Secrets::decrypt($stored) === $plain) return $stored;
		$e = \Emsfb\Payments\Secrets::encrypt($plain);
		return is_string($e) && $e !== '' ? $e : $plain;
	}

	/**
	 * The settings (object, array or JSON text) with the secret keys in plain text. Fast path: a JSON text without
	 * an encrypted value is returned as it is.
	 */
	public static function open($row) {
		if (is_string($row)) {
			if (strpos($row, '"' . self::PREFIX) === false) return $row;
			$d = json_decode($row, true);
			return is_array($d) ? self::json(self::open($d)) : $row;
		}
		$row = self::walk($row, function ($v, $k) { return self::open_value($v, $k); });
		if (is_object($row) && isset($row->activeCode) && !is_scalar($row->activeCode)) $row->activeCode = ''; // no text: missing
		return $row;
	}

	/**
	 * The settings (object, array or JSON text) as they are stored: each secret key encrypted. $stored is the stored
	 * row (encrypted), so an unchanged value keeps its text. $changed: whether anything was encrypted or opened.
	 */
	public static function seal($row, $stored = null, &$changed = null) {
		$changed = false;
		if (is_string($row)) {
			$d = json_decode($row, true);
			if (!is_array($d)) return $row;
			$s = self::seal($d, is_string($stored) ? json_decode($stored, true) : $stored, $changed);
			return $changed ? self::json($s) : $row;
		}
		$st = is_object($stored) ? get_object_vars($stored) : (is_array($stored) ? $stored : array());
		$out = self::walk($row, function ($v, $k) use ($st, &$changed) {
			if ($v === '••••••' && isset($st[$k]) && is_string($st[$k])) $v = self::open_value($st[$k], $k); // SEC-05: the option copy's mask, written back
			$n = self::seal_value($v, isset($st[$k]) ? $st[$k] : null, $k);
			if ($n !== $v) $changed = true;
			return $n;
		});
		return $out;
	}

	/**
	 * Whether the stored row (object, array or JSON) holds a secret in plain text (or, in plain-text mode, encrypted).
	 * $older: one of the older rows, which nothing reads: a gateway key there does not wait for gateway_moved().
	 */
	public static function needs_move($row, $older = false) {
		if (is_string($row)) $row = json_decode($row, true);
		$a = is_object($row) ? get_object_vars($row) : (is_array($row) ? $row : array());
		foreach (self::keys() as $k) {
			if (!isset($a[$k]) || !is_string($a[$k]) || $a[$k] === '') continue;
			if (!$older && !self::plaintext_mode() && isset(self::GATEWAY_KEYS[$k]) && !self::gateway_moved($k)) continue;
			if (self::plaintext_mode() ? self::is_sealed($a[$k]) : !self::is_sealed($a[$k])) return true;
		}
		return false;
	}

	private static function walk($row, $fn) {
		$keys = self::keys();
		if (is_object($row)) {
			$row = clone $row;
			foreach ($keys as $k) if (isset($row->$k) && is_string($row->$k)) $row->$k = $fn($row->$k, $k);
		} elseif (is_array($row)) {
			foreach ($keys as $k) if (isset($row[$k]) && is_string($row[$k])) $row[$k] = $fn($row[$k], $k);
		}
		return $row;
	}

	private static function json($v) {
		return function_exists('wp_json_encode') ? wp_json_encode($v, JSON_UNESCAPED_UNICODE) : json_encode($v, JSON_UNESCAPED_UNICODE);
	}

	/**
	 * The settings as an admin screen's script gets them (efb_var.setting): every secret as Captcha\Admin::redact_settings()
	 * gives it ({"set":true}), and any secret still in text (the activation code, the e-mail link key, the payment token)
	 * as "••••••" when set ('' when not).
	 */
	public static function page_copy($row) {
		if (class_exists('\\Emsfb\\Captcha\\Registry')) $row = \Emsfb\Captcha\Admin::redact_settings($row);
		$mask = function ($v) { return is_string($v) && strlen(trim($v)) > 5 ? '••••••' : ''; };
		foreach (array_unique(array_merge(self::KEYS, array('payToken', 'stripeSKey', 'paypalSKey'))) as $k) {
			if (is_object($row) && isset($row->$k) && is_string($row->$k)) $row->$k = $mask($row->$k);
			elseif (is_array($row) && isset($row[$k]) && is_string($row[$k])) $row[$k] = $mask($row[$k]);
		}
		return $row;
	}

	/* ---------------------------------------------------------------- the staff link of the notification e-mails (sc) */

	/** Codes of the links sent before staff_code() are taken this long, for entries made before it. */
	const OLD_CODE_DAYS = 180;

	/** A new key for the setting email_key. */
	public static function new_mail_key() {
		return function_exists('wp_generate_password') ? wp_generate_password(20, false) : bin2hex(random_bytes(10));
	}

	/** The time staff_code() came into use on this site (kept from its first use on). */
	private static function staff_code_since() {
		$t = (int) get_option('emsfb_staff_code_since', 0);
		if ($t < 1) { $t = time(); update_option('emsfb_staff_code_since', $t, false); }
		return $t;
	}

	/** The code of an entry's staff link, made from the site's own security keys and the setting email_key. */
	public static function staff_code($track, $key) {
		if (function_exists('get_option')) self::staff_code_since();
		return hash_hmac('sha256', 'efb-staff|' . $track, (function_exists('wp_salt') ? wp_salt('auth') : '') . '|' . $key);
	}

	/** Whether $code belongs to the staff link of the entry $track (a link sent before staff_code(): see OLD_CODE_DAYS). */
	public static function staff_code_ok($code, $track, $key) {
		if (!is_string($code) || !is_string($key) || strlen($key) < 4 || (string) $track === '') return false;
		if (hash_equals(self::staff_code($track, $key), $code)) return true;
		if (!hash_equals(md5($track . $key), $code)) return false;
		$since = self::staff_code_since();
		if (time() > $since + self::OLD_CODE_DAYS * 86400) return false;
		global $wpdb;
		$date = $wpdb->get_var($wpdb->prepare("SELECT MAX(`date`) FROM `{$wpdb->prefix}emsfb_msg_` WHERE track = %s", $track)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_string($date) && $date !== '' && $date <= wp_date('Y-m-d H:i:s', $since);
	}

	/* ---------------------------------------------------------------- options */

	/** get_option(): the plain text. A stored value that is no text counts as missing. */
	public static function option_out($value, $option = '') {
		return self::$raw ? $value : (is_scalar($value) ? self::open_value($value, (string) $option) : '');
	}

	/** update_option(): the encrypted text (the stored one when the value did not change). */
	public static function option_in($value, $old_value = null, $option = '') {
		if (!is_string($value)) return $value;
		self::$raw = true;
		$stored = function_exists('get_option') ? get_option((string) $option, '') : '';
		self::$raw = false;
		return self::seal_value($value, $stored, (string) $option);
	}

	/** An option's stored text (not opened). */
	public static function stored_option($option) {
		self::$raw = true;
		$v = get_option($option, '');
		self::$raw = false;
		return $v;
	}

	/** r7 A1: the activation code as stored (option, newest row), only the encrypted copies. */
	public static function stored_codes() {
		$r = self::table_row();
		return array_values(array_filter(array(self::stored_option('emsfb_pro_activeCode'), isset($r['activeCode']) ? $r['activeCode'] : ''), array(__CLASS__, 'is_sealed')));
	}

	/** U5: get_option() of an array option of NESTED: each connection's secret in plain text. */
	public static function nested_out($value, $option = '') {
		if (self::$raw || !is_array($value)) return $value;
		return self::nested_map($value, (string) $option, null, function ($v, $st, $o) { return self::open_value($v, $o); });
	}

	/** U5: update_option() of an array option of NESTED: each connection's secret encrypted (the stored text when unchanged). */
	public static function nested_in($value, $old_value = null, $option = '') {
		if (!is_array($value)) return $value;
		self::$raw = true;
		$stored = function_exists('get_option') ? get_option((string) $option, array()) : array();
		self::$raw = false;
		return self::nested_map($value, (string) $option, is_array($stored) ? $stored : array(), function ($v, $st, $o) { return self::seal_value($v, $st, $o); });
	}

	private static function nested_map(array $value, $option, $stored, $fn) {
		$f = isset(self::NESTED[$option]) ? self::NESTED[$option] : '';
		if ($f === '' || !isset($value['connections']) || !is_array($value['connections'])) return $value;
		foreach ($value['connections'] as $id => $c) {
			if (!is_array($c) || !isset($c[$f]) || !is_string($c[$f]) || $c[$f] === '') continue;
			$st = is_array($stored) && isset($stored['connections'][$id][$f]) ? $stored['connections'][$id][$f] : null;
			$value['connections'][$id][$f] = $fn($c[$f], $st, $option);
		}
		return $value;
	}

	/* ---------------------------------------------------------------- migration */

	public static function maybe_migrate() {
		if (!self::key_ready()) return;
		self::restore_pro();
		self::scan_captcha();
		$flag = (int) get_option(self::FLAG, 0);
		if (self::plaintext_mode() ? $flag === 0 : $flag >= self::MOVE_VERSION) return;
		if (function_exists('get_transient') && get_transient('emsfb_secrets_move_wait')) return;
		if (!self::migrate() && function_exists('set_transient')) set_transient('emsfb_secrets_move_wait', 1, 600);
	}

	/**
	 * Once: the settings row's secrets and the two options are written encrypted (through set_setting_Emsfb() and
	 * update_option()), read back from the table, and only then is the site marked moved. In plain-text mode the same
	 * the other way. A failed or partial write is tried again later (10 minutes); nothing is lost meanwhile, as every
	 * reader accepts both forms.
	 * @return bool whether the move is done
	 */
	public static function migrate() {
		if (!self::plaintext_mode() && !self::crypto()) return false;
		self::$moved = array();
		global $wpdb;
		if (!is_object($wpdb) || !method_exists($wpdb, 'get_var') || !class_exists('\\efbFunction')) return false;
		$row = self::table_row();
		if ($row !== null && self::needs_move($row)) {
			$set = array();
			$open = self::open($row);
			foreach (self::keys() as $k) {
				if (!isset($row[$k]) || !is_string($row[$k]) || $row[$k] === '') continue;
				if (self::plaintext_mode() ? self::is_sealed($row[$k]) : !self::is_sealed($row[$k])) $set[$k] = $open[$k];
			}
			// Never write a secret that could not be read as empty: the admin enters it again (notice()).
			foreach ($set as $k => $v) if ($v === '') return false;
			if ($set && !\efbFunction::set_setting_Emsfb((object) $set, isset($open['emailSupporter']) && is_string($open['emailSupporter']) ? $open['emailSupporter'] : '')) return false;
			$back = self::table_row();
			if ($back === null || self::needs_move($back)) return false;
			foreach ($set as $k => $v) if (!isset($back[$k]) || self::open_value($back[$k], $k) !== $v) return false;
		}
		// U4: the older rows of the table (set_setting_Emsfb() writes only the newest one).
		if (!self::migrate_older_rows()) return false;
		foreach (self::OPTIONS as $o) {
			$s = self::stored_option($o);
			if (!is_string($s) || $s === '' || (self::plaintext_mode() ? !self::is_sealed($s) : self::is_sealed($s))) continue;
			$plain = self::open_value($s, $o);
			if ($plain === '') return false;
			// update_option() skips a value equal to the one it reads (the plain text): store it directly once.
			self::$raw = true;
			$ok = update_option($o, self::plaintext_mode() ? $plain : self::seal_value($plain));
			self::$raw = false;
			if (!$ok || get_option($o, '') !== $plain) return false;
		}
		foreach (array_keys(self::NESTED) as $o) if (!self::migrate_nested($o)) return false;
		if (self::plaintext_mode()) delete_option(self::FLAG); else update_option(self::FLAG, self::MOVE_VERSION, true);
		return true;
	}

	/**
	 * U4: each older row of the settings table with a secret in plain text (or, in plain-text mode, encrypted) is written
	 * the same way as the newest one, then read back. A value that cannot be read is left as it is and the move is tried
	 * again later. The values open to the same text; "Prepare to go back" writes them back in plain text.
	 */
	private static function migrate_older_rows() {
		global $wpdb;
		if (!method_exists($wpdb, 'get_results') || !method_exists($wpdb, 'update')) return true;
		$t = $wpdb->prefix . 'emsfb_setting';
		$suppress = method_exists($wpdb, 'suppress_errors') ? $wpdb->suppress_errors(true) : null;
		$max = (int) $wpdb->get_var("SELECT MAX(id) FROM `{$t}`"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is built from $wpdb->prefix
		$rows = $max > 0 ? $wpdb->get_results("SELECT id, setting FROM `{$t}` WHERE id < {$max} ORDER BY id ASC", 'ARRAY_A') : array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- an integer and the table name
		if ($suppress !== null) $wpdb->suppress_errors($suppress);
		$plain = self::plaintext_mode();
		foreach ((array) $rows as $r) {
			$raw = is_array($r) && isset($r['setting']) ? (string) $r['setting'] : '';
			$d = function_exists('emsfb_json_decode_efb') ? emsfb_json_decode_efb($raw, true) : json_decode($raw, true);
			if (!is_array($d) || !self::needs_move($d, true)) continue;
			$want = array();
			foreach (self::keys() as $k) {
				if (!isset($d[$k]) || !is_string($d[$k]) || $d[$k] === '') continue;
				if ($plain ? !self::is_sealed($d[$k]) || isset(self::GATEWAY_KEYS[$k]) && self::unreadable_text($d[$k]) : self::is_sealed($d[$k])) continue;
				$want[$k] = self::open_value($d[$k], $k);
				if ($want[$k] === '') return false;
				$d[$k] = $plain ? $want[$k] : self::seal_value($want[$k], self::PREFIX, $k); // PREFIX: a gateway key too
			}
			if (!$want) continue;
			if ($wpdb->update($t, array('setting' => self::json($d)), array('id' => (int) $r['id'])) === false) return false;
			$back = $wpdb->get_var('SELECT setting FROM `' . $t . '` WHERE id = ' . (int) $r['id']); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- an integer and the table name
			$b = function_exists('emsfb_json_decode_efb') ? emsfb_json_decode_efb((string) $back, true) : json_decode((string) $back, true);
			foreach ($want as $k => $v) if (!is_array($b) || !isset($b[$k]) || self::open_value($b[$k], $k) !== $v) return false;
		}
		return true;
	}

	/** A row that became an older one after the move (a save adds a row while the table has one or two) is encrypted too. */
	public static function late_rows() {
		if ((int) get_option(self::FLAG, 0) >= self::MOVE_VERSION && self::key_ready() && self::crypto()) self::migrate_older_rows();
	}

	/** U5: the secrets of an array option of NESTED, written encrypted (or in plain text), then read back. */
	private static function migrate_nested($o) {
		$s = self::stored_option($o);
		$f = self::NESTED[$o];
		if (!is_array($s) || empty($s['connections']) || !is_array($s['connections'])) return true;
		$plain = self::plaintext_mode();
		$want = array();
		foreach ($s['connections'] as $id => $c) {
			if (!is_array($c) || !isset($c[$f]) || !is_string($c[$f]) || $c[$f] === '') continue;
			if ($plain ? !self::is_sealed($c[$f]) : self::is_sealed($c[$f])) continue;
			$want[$id] = self::open_value($c[$f], $o);
			if ($want[$id] === '') return false;
			$s['connections'][$id][$f] = $plain ? $want[$id] : self::seal_value($want[$id], null, $o);
		}
		if (!$want) return true;
		self::$raw = true;
		$ok = update_option($o, $s);
		self::$raw = false;
		if (!$ok) return false;
		$back = get_option($o, array());
		foreach ($want as $id => $v) if (!isset($back['connections'][$id][$f]) || $back['connections'][$id][$f] !== $v) return false;
		return true;
	}

	/* ---------------------------------------------------------------- the plan (U1, S24) */

	/**
	 * U1: a site that went back to a release without SEC-05 without "Prepare to go back" lost Pro there: the old release
	 * read the encrypted activation code as another domain's (emsfb_pro 0, cause "domain") and the next update kept it so.
	 * When the code opens and is valid for this domain (the same local check as efbFunction::is_efb_pro()), Pro is back
	 * and the cause is cleared. Nothing else is changed; a code of another domain stays refused.
	 * @return bool whether Pro was given back
	 */
	public static function restore_pro() {
		if (!function_exists('get_option') || (string) get_option('emsfb_pro', '') !== '0') return false;
		// QA g1-3: 4.3.1 and older never record a cause (they only set emsfb_pro to 0), so after a round trip without
		// "Prepare to go back" the cause is empty. A verdict of the licence server (expired, not_found, outage) still wins.
		if (!class_exists('\\Emsfb\\Renewal_Reminder')) return false;
		$cause = \Emsfb\Renewal_Reminder::lapse_cause();
		if (!in_array($cause, array('domain', 'code', ''), true)) return false;
		$code = (string) get_option('emsfb_pro_activeCode', '');
		$f = strlen($code) < 5 || !function_exists('get_efbFunction') ? null : get_efbFunction();
		if (!is_object($f) || !method_exists($f, 'code_valid_here_efb') || !$f->code_valid_here_efb($code)) {
			// Refused: the card asks for the code.
			if ($cause === '') \Emsfb\Renewal_Reminder::set_cause('code');
			return false;
		}
		update_option('emsfb_pro', 1);
		\Emsfb\Renewal_Reminder::set_cause('');
		if ($cause === '') {
			// Nothing says why Pro went off (an older release may also have recorded an expiry there): the licence server
			// is asked again soon, and its answer decides as usual.
			update_option('emsfb_pro_ac_date', gmdate('Y-m-d H:i:s', time() - 8 * 86400));
			if (function_exists('wp_schedule_single_event') && function_exists('wp_next_scheduled') && !wp_next_scheduled('emsfb_revalidate_license')) {
				wp_schedule_single_event(time() + 60, 'emsfb_revalidate_license');
			}
		}
		if (method_exists($f, 'emsfb_pro_log')) $f->emsfb_pro_log('restore_pro: the activation code is valid for this domain again (after going back to an older release); Pro is back', 'pro_restored');
		return true;
	}

	/**
	 * S24: seconds of the grace period left while the activation code cannot be read (the site's security keys changed):
	 * CODE_GRACE_DAYS from the time it was first found unreadable. 0 when it is over.
	 */
	public static function code_grace_left($now = null) {
		$f = self::flags();
		$since = array();
		foreach (array('emsfb_pro_activeCode', 'activeCode') as $k) if (isset($f[$k]) && (int) $f[$k] > 0) $since[] = (int) $f[$k];
		$now = $now === null ? time() : (int) $now;
		$start = $since ? min($since) : $now;
		return max(0, $start + self::CODE_GRACE_DAYS * 86400 - $now);
	}

	/** The settings table's last row, read from the table (never a cache), as an array; null when there is none. */
	public static function table_row() {
		global $wpdb;
		$suppress = method_exists($wpdb, 'suppress_errors') ? $wpdb->suppress_errors(true) : null;
		$raw = $wpdb->get_var('SELECT setting FROM `' . $wpdb->prefix . 'emsfb_setting` ORDER BY id DESC LIMIT 1'); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no input; the table name is built from $wpdb->prefix
		if ($suppress !== null) $wpdb->suppress_errors($suppress);
		if (!is_string($raw) || $raw === '') return null;
		$d = function_exists('emsfb_json_decode_efb') ? emsfb_json_decode_efb($raw, true) : json_decode($raw, true);
		return is_array($d) ? $d : null;
	}

	/* ---------------------------------------------------------------- unreadable */

	/** The keys this request could not read (the site's security keys changed since they were saved). */
	public static function unreadable() {
		return array_keys(self::$unreadable);
	}

	/** R23: the keys flagged as unreadable on any request ({key: time}). */
	public static function flags() {
		$f = function_exists('get_option') ? get_option(self::UNREADABLE, array()) : array();
		return is_array($f) ? $f : array();
	}

	/** R23: flag (or unflag) a key; the option is written only when it changes, and removed when empty. */
	private static function flag($key, $on) {
		$key = (string) $key;
		if ($key === '' || !function_exists('get_option') || !function_exists('update_option')) return;
		$f = self::flags();
		if ($on === isset($f[$key])) return;
		if ($on) $f[$key] = time(); else unset($f[$key]);
		if ($f) update_option(self::UNREADABLE, $f, true);
		elseif (function_exists('delete_option')) delete_option(self::UNREADABLE);
		if ($on && self::is_captcha_key($key)) self::mail_captcha_soft();
	}

	/** Review 2 S100: a CAPTCHA secret: one of the row's (CAPTCHA_KEYS) or an add-on provider's (captcha_<id>). */
	public static function is_captcha_key($key) {
		return in_array((string) $key, self::CAPTCHA_KEYS, true) || strpos((string) $key, 'captcha_') === 0;
	}

	/** S100: flag (or unflag) a key from outside (tests; an add-on provider's keys: captcha_<id>). */
	public static function mark($key, $on) {
		self::flag((string) $key, (bool) $on);
	}

	/**
	 * S100: the add-on CAPTCHA providers' secrets (captcha_<id> of the settings row, read by Captcha\Registry::stored())
	 * are checked here, at most once an hour (the CAPTCHA runtime layer stays as it is): one that cannot be read is
	 * flagged (the notice, one e-mail), one readable again is unflagged.
	 * @param bool $force check now (tests)
	 */
	public static function scan_captcha($force = false) {
		if (!$force && (!function_exists('get_transient') || get_transient('efb_secrets_cp_scan'))) return;
		if (function_exists('set_transient')) set_transient('efb_secrets_cp_scan', 1, 3600);
		global $wpdb;
		if (!is_object($wpdb) || !method_exists($wpdb, 'get_var')) return;
		foreach (self::table_row() ?: array() as $k => $v) {
			if (strpos((string) $k, 'captcha_') !== 0 || !is_array($v) || empty($v['secret']) || !is_array($v['secret'])) continue;
			self::flag($k, (bool) array_filter($v['secret'], array(__CLASS__, 'unreadable_text')));
		}
	}

	/**
	 * S100: the first time a CAPTCHA key is found unreadable, one e-mail to the site's admin address (at most one a day):
	 * the forms that use it get the soft check meanwhile, and the notice is only on some admin screens.
	 */
	private static function mail_captcha_soft() {
		if (!function_exists('wp_mail') || !function_exists('get_transient') || get_transient('efb_secrets_captcha_mail')) return;
		set_transient('efb_secrets_captcha_mail', 1, 86400);
		$to = (string) get_option('admin_email', '');
		if ($to === '') return;
		/* translators: S100: subject of the e-mail sent when a CAPTCHA key cannot be read; %s is the site name */
		$subject = sprintf(__('[%s] Your forms\' CAPTCHA needs its keys again', 'easy-form-builder'), wp_specialchars_decode((string) get_option('blogname', ''), ENT_QUOTES));
		/* translators: S100: body of the e-mail sent when a CAPTCHA key cannot be read */
		$body = __('Easy Form Builder cannot read a CAPTCHA secret key it saved, because this site\'s security keys (the salts in wp-config.php) have changed. Until you enter the key again, forms that use this CAPTCHA are checked only by the hidden field and the minimum time.', 'easy-form-builder')
			. "\n\n" . (function_exists('admin_url') ? admin_url('admin.php?page=Emsfb&state=setting&tab=captchas') : '');
		wp_mail($to, $subject, $body);
	}

	/**
	 * R23: whether any of $keys (option names of OPTIONS or keys of the settings row) is stored encrypted under other
	 * security keys. Reads what is stored (never a cache); flags what it finds.
	 */
	public static function stored_unreadable(array $keys) {
		$row = null;
		foreach ($keys as $k) {
			if (in_array($k, self::OPTIONS, true)) {
				$v = function_exists('get_option') ? self::stored_option($k) : '';
			} else {
				if ($row === null) { global $wpdb; $row = is_object($wpdb) && method_exists($wpdb, 'get_var') ? (self::table_row() ?: array()) : array(); }
				$v = isset($row[$k]) ? $row[$k] : '';
			}
			if (self::unreadable_text($v)) {
				self::flag($k, true);
				return true;
			}
		}
		return false;
	}

	/**
	 * The admin's explicit choice in the notice: the CAPTCHA secrets that cannot be read are removed (so the notice
	 * goes; the forms keep the soft check until new keys are entered), and an unreadable e-mail link key is replaced
	 * by a new one. The activation code is never removed here: the admin enters it again in Settings.
	 * @return int how many keys were removed or replaced
	 */
	public static function forget_unreadable() {
		if (!class_exists('\\efbFunction')) return 0;
		$flags = self::flags();
		$row = self::table_row() ?: array();
		$set = array();
		foreach (self::CAPTCHA_KEYS as $k) {
			if (isset($flags[$k]) || (isset($row[$k]) && self::unreadable_text($row[$k]))) { $set[$k] = ''; self::$clearing[$k] = true; }
		}
		// S100: an add-on provider's keys (captcha_<id>): its unreadable secrets go, its site key and settings stay.
		foreach ($row as $k => $v) {
			if (strpos((string) $k, 'captcha_') !== 0 || !is_array($v) || !isset($v['secret']) || !is_array($v['secret'])) continue;
			$keep = array_filter($v['secret'], function ($e) { return !self::unreadable_text($e); });
			if (count($keep) === count($v['secret']) && !isset($flags[$k])) continue;
			$v['secret'] = $keep;
			$set[$k] = $v;
		}
		$mail = isset($flags['email_key']) || (isset($row['email_key']) && self::unreadable_text($row['email_key']));
		if ($mail) $set['email_key'] = function_exists('wp_generate_password') ? wp_generate_password(20, false) : bin2hex(random_bytes(10));
		if (!$set) return 0;
		$open = self::open($row);
		$ok = \efbFunction::set_setting_Emsfb((object) $set, isset($open['emailSupporter']) && is_string($open['emailSupporter']) ? $open['emailSupporter'] : '');
		self::$clearing = array();
		if (!$ok) return 0;
		if ($mail && self::unreadable_text(self::stored_option('emsfb_email_key'))) update_option('emsfb_email_key', $set['email_key']);
		foreach (array_keys($set) as $k) self::flag($k, false);
		if ($mail) self::flag('emsfb_email_key', false);
		return count($set);
	}

	/** admin-post.php?action=efb_secrets_forget (the notice's button). */
	public static function forget_action() {
		if (!current_user_can('manage_options')) wp_die(esc_html__('Sorry, you are not allowed to do that.', 'easy-form-builder'), 403);
		check_admin_referer('efb_secrets_forget');
		$back = wp_get_referer();
		$back = $back ? $back : admin_url('index.php');
		// G4-7 (decision 23): nothing is removed until the admin confirms; without confirm=1 the confirmation opens.
		if (!isset($_POST['confirm']) || sanitize_text_field(wp_unslash($_POST['confirm'])) !== '1') {
			// QA r7 B5: at the panel's heading (tabindex=-1): the browser moves focus there, JavaScript or not.
			wp_safe_redirect(add_query_arg('efb_secrets_confirm', '1', $back) . '#efb-secrets-confirm-h');
			exit;
		}
		$n = self::forget_unreadable();
		wp_safe_redirect(add_query_arg('efb_secrets_forgot', (int) $n, remove_query_arg('efb_secrets_confirm', $back)));
		exit;
	}

	/** Labels of the flagged keys, for the notice. */
	private static function labels(array $keys) {
		$l = array();
		foreach ($keys as $k) {
			if (in_array($k, array('secretKey', 'rciSecretKey', 'rc3SecretKey'), true)) $l['g'] = /* translators: SEC-05: an item of the list of keys the plugin cannot read */ __('the reCAPTCHA secret key', 'easy-form-builder');
			elseif (self::is_captcha_key($k)) $l['c'] = /* translators: SEC-05: an item of the list of keys the plugin cannot read (another CAPTCHA service's key kept in the settings) */ __('a CAPTCHA secret key', 'easy-form-builder');
			elseif ($k === 'activeCode' || $k === 'emsfb_pro_activeCode') $l['a'] = /* translators: SEC-05: an item of the list of keys the plugin cannot read */ __('the activation code', 'easy-form-builder');
			elseif ($k === 'email_key' || $k === 'emsfb_email_key') $l['m'] = /* translators: SEC-05: an item of the list of keys the plugin cannot read; the key that signs the links in the plugin's e-mails */ __('the key of the links in e-mails', 'easy-form-builder');
			elseif ($k === 'emsfb_telegram_bot_token') $l['t'] = /* translators: U5: an item of the list of keys the plugin cannot read */ __('the Telegram bot token', 'easy-form-builder');
			elseif (isset(self::NESTED[$k])) $l['s'] = /* translators: U5: an item of the list of keys the plugin cannot read */ __('the Google Sheets key', 'easy-form-builder');
			elseif (isset(self::GATEWAY_KEYS[$k])) $l['p'] = /* translators: U5: an item of the list of keys the plugin cannot read */ __('a payment key', 'easy-form-builder');
		}
		return array_values($l);
	}

	/** Whether the notice belongs on this screen: the Dashboard, Plugins, and the plugin's own screens. */
	private static function notice_screen() {
		$page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen, nothing is changed
		if (strpos($page, 'Emsfb') === 0) return true;
		$sc = function_exists('get_current_screen') ? get_current_screen() : null;
		return is_object($sc) && isset($sc->id) && in_array($sc->id, array('dashboard', 'plugins'), true);
	}

	public static function notice() {
		if (!function_exists('current_user_can') || !current_user_can('manage_options') || !self::notice_screen()) return;
		$url = function_exists('admin_url') ? admin_url('admin.php?page=Emsfb&state=setting') : '';
		if (isset($_GET['efb_secrets_forgot'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the result of the notice's own action, shown once
			echo '<div class="notice notice-success is-dismissible efb"><p dir="auto">'
				/* translators: SEC-05: after the admin removed the CAPTCHA secret keys the plugin could not read */
				. esc_html__('The keys Easy Form Builder could not read were removed. Enter new CAPTCHA keys in Settings to turn the CAPTCHA back on.', 'easy-form-builder')
				. ' <a href="' . esc_url($url) . '">' . esc_html__('Settings', 'easy-form-builder') . '</a></p></div>';
		}
		$keys = array_keys(self::flags() + self::$unreadable);
		if (!$keys) return;
		$labels = self::labels($keys);
		if (!$labels) return;
		$captcha = (bool) array_filter($keys, array(__CLASS__, 'is_captcha_key'));
		$code = (bool) array_intersect($keys, array('activeCode', 'emsfb_pro_activeCode'));
		echo '<div class="notice notice-error efb" id="efb-secrets-unreadable" role="alert"><p dir="auto"><strong>'
			/* translators: SEC-05: title of the notice shown when the plugin cannot decrypt keys it saved */
			. esc_html__('Easy Form Builder cannot read some keys it saved', 'easy-form-builder') . '</strong></p><p dir="auto">'
			. esc_html(sprintf(
				/* translators: SEC-05: %s is a list such as "the reCAPTCHA secret key, the activation code" */
				__('This site\'s security keys (the salts in wp-config.php) have changed since they were saved: %s. Enter them again in Settings.', 'easy-form-builder'),
				implode(', ', $labels)
			)) . '</p>';
		if ($captcha) {
			echo '<p dir="auto">'
				/* translators: SEC-05: what visitors get while the CAPTCHA secret key cannot be read */
				. esc_html__('Until then, forms that use this CAPTCHA are checked only by the hidden field and the minimum time, not by the CAPTCHA.', 'easy-form-builder') . '</p>';
		}
		if ($code) {
			// Review 2 S24: the plan is kept for a grace period only; the days left are counted down here.
			$left = self::code_grace_left();
			$days = (int) ceil($left / 86400);
			echo '<p dir="auto">' . ($left > 0
				? esc_html(sprintf(
					/* translators: S24: the activation code cannot be read; %s is a number of days */
					_n('Your plan is kept for %s more day. Enter your activation code again so it can be checked.', 'Your plan is kept for %s more days. Enter your activation code again so it can be checked.', $days, 'easy-form-builder'),
					number_format_i18n($days)))
				/* translators: S24: the grace period is over; Pro is off until the activation code is entered again */
				: esc_html__('Pro is off until you enter your activation code again. Your forms, entries and settings are all still here.', 'easy-form-builder')) . '</p>';
		}
		echo '<p dir="auto">'
			/* translators: SEC-05: how to get the saved keys back without typing them again */
			. esc_html__('If the site was moved, putting the old security keys back in wp-config.php makes them readable again.', 'easy-form-builder')
			. '</p><p class="efb-secrets-actions" style="display:flex;flex-wrap:wrap;gap:8px"><a class="button button-primary" style="min-height:44px;display:inline-flex;align-items:center" href="' . esc_url($url) . '">' . esc_html__('Open Settings', 'easy-form-builder') . '</a>';
		$confirm = $captcha && function_exists('admin_url') && function_exists('wp_nonce_field') && function_exists('remove_query_arg');
		if ($confirm) {
			// G4-7: the button opens a confirmation in place (a plain link to it without JavaScript); nothing is removed yet.
			$here = remove_query_arg(array('efb_secrets_forgot', 'efb_secrets_confirm'), isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : admin_url('index.php'));
			echo '<a class="button" id="efb-secrets-forget-open" style="min-height:44px;display:inline-flex;align-items:center" href="' . esc_url(add_query_arg('efb_secrets_confirm', '1', $here) . '#efb-secrets-confirm-h') . '" aria-expanded="false" aria-controls="efb-secrets-confirm">'
				/* translators: SEC-05: button; removes the CAPTCHA secret keys the plugin cannot decrypt (the admin then enters new ones) */
				. esc_html__('Remove the unreadable CAPTCHA keys', 'easy-form-builder') . '</a>';
		}
		echo '</p>';
		if ($confirm) {
			$open = isset($_GET['efb_secrets_confirm']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows the confirmation, nothing is changed
			$gone = self::labels(array_filter($keys, array(__CLASS__, 'is_captcha_key')));
			echo '<div class="efb-secrets-confirm" id="efb-secrets-confirm" role="group" aria-labelledby="efb-secrets-confirm-h" style="border-inline-start:4px solid #d63638;background:#fcf0f1;padding:8px 12px;margin:0 0 12px"' . ($open ? '' : ' hidden') . '>'
				. '<p dir="auto" style="font-size:14px;margin:.5em 0"><strong id="efb-secrets-confirm-h" tabindex="-1">'
				/* translators: G4-7: heading of the confirmation before the unreadable CAPTCHA keys are removed */
				. esc_html__('Remove these keys?', 'easy-form-builder') . '</strong></p><ul style="list-style:disc;margin-inline-start:2em">';
			foreach ($gone as $g) echo '<li><bdi>' . esc_html($g) . '</bdi></li>';
			echo '</ul><p dir="auto">'
				/* translators: G4-7: the confirmation before the unreadable CAPTCHA keys are removed; "Settings" and "Captchas" are the plugin's Settings screen and its tab */
				. esc_html__('Your forms keep working: until you enter new keys in Settings › Captchas, they are checked by the hidden field and the minimum time instead of the CAPTCHA.', 'easy-form-builder') . '</p>';
			if (array_intersect($keys, array('email_key', 'emsfb_email_key'))) {
				echo '<p dir="auto">'
					/* translators: G4-7: the confirmation; the key that signs the links in the plugin's e-mails cannot be read either and is replaced */
					. esc_html__('The key of the links in e-mails, which cannot be read either, is replaced by a new one.', 'easy-form-builder') . '</p>';
			}
			echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 8px">'
				. '<input type="hidden" name="action" value="efb_secrets_forget"><input type="hidden" name="confirm" value="1">';
			wp_nonce_field('efb_secrets_forget');
			echo '<button type="submit" class="button button-primary" style="min-height:44px">'
				/* translators: G4-7: button in the confirmation; removes the CAPTCHA keys listed above */
				. esc_html__('Remove these keys', 'easy-form-builder') . '</button>'
				. '<a class="button" id="efb-secrets-confirm-cancel" style="min-height:44px;display:inline-flex;align-items:center" href="' . esc_url($here) . '">' . esc_html__('Cancel', 'easy-form-builder') . '</a></form></div>';
			$js = "(function(){var b=document.getElementById('efb-secrets-forget-open'),p=document.getElementById('efb-secrets-confirm'),h=document.getElementById('efb-secrets-confirm-h'),c=document.getElementById('efb-secrets-confirm-cancel');if(!b||!p)return;"
				. "function show(){p.hidden=false;b.setAttribute('aria-expanded','true');h.focus();}function hide(){p.hidden=true;b.setAttribute('aria-expanded','false');b.focus();}"
				. "b.addEventListener('click',function(e){e.preventDefault();show();});c.addEventListener('click',function(e){e.preventDefault();hide();});"
				. "p.addEventListener('keydown',function(e){if(e.key==='Escape'){e.preventDefault();hide();}});if(!p.hidden){b.setAttribute('aria-expanded','true');h.focus();}})();";
			if (function_exists('wp_print_inline_script_tag')) wp_print_inline_script_tag($js);
			else echo '<script>' . $js . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed script
		}
		echo '</div>';
	}

	/* ---------------------------------------------------------------- going back to an older release (U1) */

	/** Whether this site keeps its secrets encrypted (so an older release could not read them). */
	public static function at_rest() {
		return function_exists('get_option') && !self::plaintext_mode() && ((int) get_option(self::FLAG, 0) >= 1 || self::keys_back() && \Emsfb\Payments\Keys_Back::held());
	}

	/** The confirmation page of "Prepare to go back" (admin-post.php?action=efb_secrets_back). */
	public static function back_url() {
		return function_exists('admin_url') ? admin_url('admin-post.php?action=efb_secrets_back') : '';
	}

	private static function back_text() {
		/* translators: U1: the warning before an older Easy Form Builder is installed over this one */
		return __('Before installing an older version, click "Prepare to go back". Easy Form Builder then writes its keys (Stripe, PayPal, Persia Pay, CAPTCHA, activation code, e-mail, Telegram, Google Sheets) in plain text where the older version reads them, so your forms keep taking payments and your Pro plan stays on.', 'easy-form-builder');
	}

	/** Payments › Moved forms: the same step there, for whoever has not started the upload yet ('' when there is nothing to do). */
	public static function back_step() {
		if (self::at_rest()) return '<p dir="auto">' . esc_html(self::back_text()) . '</p><p><a class="button" id="efb-secrets-back-step" style="min-height:44px;display:inline-flex;align-items:center" href="' . esc_url(self::back_url()) . '">' . esc_html(self::back_button()) . '</a></p>';
		return (int) get_option(self::BACK, 0) > 0 ? '<p dir="auto">' . esc_html__('Easy Form Builder keeps its keys in plain text, so an older version can read them. If you stay on this version, encrypt them again.', 'easy-form-builder') . '</p>' : '';
	}

	private static function back_button() {
		/* translators: U1: button; writes the plugin's keys back in plain text before an older version is installed */
		return __('Prepare to go back', 'easy-form-builder');
	}

	/** The Easy Form Builder version in an unpacked folder, else ''. */
	private static function package_version($dir) {
		if (class_exists('\\Emsfb\\Payments\\Legacy_Migration') && method_exists('\\Emsfb\\Payments\\Legacy_Migration', 'package_version')) return \Emsfb\Payments\Legacy_Migration::package_version($dir);
		$main = rtrim((string) $dir, '/\\') . '/emsfb.php';
		if ((string) $dir === '' || !is_readable($main)) return '';
		$head = (string) file_get_contents($main, false, null, 0, 8192); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin header of a local folder
		if (!preg_match('/^[ \t\/*#@]*Plugin Name:\s*Easy Form Builder\s*$/mi', $head)) return '';
		return preg_match('/^[ \t\/*#@]*Version:\s*([0-9][0-9.]*)/mi', $head, $m) ? $m[1] : '';
	}

	private static function is_older($new) {
		$cur = defined('EMSFB_PLUGIN_VERSION') ? (string) EMSFB_PLUGIN_VERSION : '';
		return is_string($new) && $new !== '' && $cur !== '' && version_compare($new, $cur, '<');
	}

	/** upgrader_source_selection: an older version over this one while the keys are encrypted → a warning (nothing blocked). */
	public static function downgrade_feedback($source, $remote = '', $upgrader = null, $extra = array()) {
		if (is_string($source) && self::at_rest() && self::is_older(self::package_version($source)) && is_object($upgrader) && isset($upgrader->skin) && method_exists($upgrader->skin, 'feedback')) {
			// The skin prints the text as HTML: the address is a real link ("%" kept literal for the skin's sprintf).
			$upgrader->skin->feedback(str_replace('%', '&#37;', '<span dir="auto">' . esc_html(self::back_text()) . ' <a href="' . esc_url(self::back_url()) . '">' . esc_html(self::back_button()) . '</a></span>'));
		}
		return $source;
	}

	/** The Upload screen's version comparison: the same warning and the button, before the owner chooses. */
	public static function downgrade_compare($table, $current = array(), $new = array()) {
		if (!self::at_rest() || stripos((string) ($current['Name'] ?? ''), 'Easy Form Builder') === false || !self::is_older((string) ($new['Version'] ?? ''))) return $table;
		return $table . '<div class="notice notice-warning inline efb-secrets-downgrade-warn"><p dir="auto">' . esc_html(self::back_text()) . '</p><p><a class="button button-primary" style="min-height:44px;display:inline-flex;align-items:center" href="' . esc_url(self::back_url()) . '">' . esc_html(self::back_button()) . '</a></p></div>';
	}

	/**
	 * "Prepare to go back": GET shows what it does and asks to confirm; the confirmed POST (nonce) keeps the keys in plain
	 * text (as EFB_SECRETS_PLAINTEXT) and writes them back now. Nothing else is changed.
	 */
	public static function back_action() {
		if (!current_user_can('manage_options')) wp_die(esc_html__('Sorry, you are not allowed to do that.', 'easy-form-builder'), 403);
		$plugins = admin_url('plugins.php');
		if (strtoupper(isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : 'GET') !== 'POST') {
			$html = '<h1 dir="auto">' . esc_html(self::back_button()) . '</h1><p dir="auto">' . esc_html(self::back_text()) . '</p><p dir="auto">'
				/* translators: U1: the confirmation page of "Prepare to go back" */
				. esc_html__('If you stay on this version instead, encrypt the keys again from the notice on the Plugins screen.', 'easy-form-builder') . '</p>'
				. '<form method="post" action="' . esc_url(self::back_url()) . '" style="display:flex;flex-wrap:wrap;gap:8px">' . wp_nonce_field('efb_secrets_back', '_wpnonce', true, false)
				. '<button type="submit" class="button button-primary" style="min-height:44px">' . esc_html(self::back_button()) . '</button>'
				. '<a class="button" style="min-height:44px;display:inline-flex;align-items:center" href="' . esc_url($plugins) . '">' . esc_html__('Cancel', 'easy-form-builder') . '</a></form>';
			wp_die($html, esc_html(self::back_button()), array('response' => 200)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above
		}
		check_admin_referer('efb_secrets_back');
		update_option(self::BACK, time(), true);
		$ok = self::migrate();
		if (self::keys_back()) $ok = \Emsfb\Payments\Keys_Back::run() && $ok;
		// The option's copy of the settings, too: an older version reads the keys there (settings_option_efb()).
		$row = self::table_row();
		if ($row && method_exists('\\Emsfb', 'settings_option_efb')) \Emsfb::settings_option_efb(self::json($row));
		wp_safe_redirect(add_query_arg('efb_secrets_back', $ok ? 1 : 0, $plugins));
		exit;
	}

	/** "Encrypt the keys again": the admin stays on this version; the next request encrypts them. */
	public static function resume_action() {
		if (!current_user_can('manage_options')) wp_die(esc_html__('Sorry, you are not allowed to do that.', 'easy-form-builder'), 403);
		check_admin_referer('efb_secrets_resume');
		// A payment key changed in the older version goes to the new payment fields first; then the add-ons move the keys.
		if (self::keys_back() && \Emsfb\Payments\Keys_Back::run()) delete_option(\Emsfb\Payments\Keys_Back::LAST);
		delete_option(self::BACK);
		delete_option(self::FLAG);
		$ok = self::migrate();
		$back = wp_get_referer();
		wp_safe_redirect(add_query_arg('efb_secrets_resumed', $ok ? 1 : 0, $back ? $back : admin_url('plugins.php')));
		exit;
	}

	/** While prepared to go back (not by the constant): a notice on the Plugins screen and the plugin's screens. */
	public static function back_notice() {
		if (!function_exists('current_user_can') || !current_user_can('manage_options') || !self::notice_screen()) return;
		if (isset($_GET['efb_secrets_resumed'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the result of the notice's own action, shown once
			echo '<div class="notice notice-success is-dismissible efb"><p dir="auto">'
				/* translators: U1: after "Encrypt the keys again" */
				. esc_html__('Easy Form Builder keeps its keys encrypted again.', 'easy-form-builder') . '</p></div>';
		}
		if ((int) get_option(self::BACK, 0) <= 0) return;
		echo '<div class="notice notice-warning efb" id="efb-secrets-back"><p dir="auto"><strong>'
			/* translators: U1: the notice while the keys are kept in plain text for going back to an older version */
			. esc_html__('Ready to go back to an older version', 'easy-form-builder') . '</strong></p><p dir="auto">'
			/* translators: U1: the notice while the keys are kept in plain text for going back to an older version */
			. esc_html__('Easy Form Builder keeps its keys in plain text, so an older version can read them. If you stay on this version, encrypt them again.', 'easy-form-builder')
			. (self::keys_back() && \Emsfb\Payments\Keys_Back::held() ? '</p><p dir="auto"><strong>'
				/* translators: the notice while prepared to go back: a payment key (Stripe, PayPal, Persia Pay) was not written back */
				. esc_html__('Some payment keys could not be written back. Enter them again in the older version before your forms take payments.', 'easy-form-builder') . '</strong>' : '')
			. (self::keys_back() && \Emsfb\Payments\Keys_Back::stripe_differs() ? '</p><p dir="auto"><strong>'
				/* translators: the notice while prepared to go back: the older and the new Stripe payment field have different secret keys */
				. esc_html__('Stripe: the older version gets the keys of the older card field. The new payment field uses another secret key, which may belong to another Stripe account. To take payments with it there, enter its publishable key and its secret key in the older version.', 'easy-form-builder') . '</strong>' : '')
			. '</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:0 0 8px"><input type="hidden" name="action" value="efb_secrets_resume">';
		wp_nonce_field('efb_secrets_resume');
		echo '<button type="submit" class="button button-primary" style="min-height:44px">'
			/* translators: U1: button; the admin stays on this version and the keys are encrypted again */
			. esc_html__('Encrypt the keys again', 'easy-form-builder') . '</button></form></div>';
	}
}
