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
 * Not here: the Stripe / PayPal / Zarinpal keys of the row (stripeSKey, paypalSKey, payToken), which the payment add-ons
 * move into their own encrypted store and read from the row as plain text until then; site keys and the map key, which
 * are public by design.
 *
 * get_setting_Emsfb() gives the plugin and its add-ons the values in plain text, in memory only; efbFunction::
 * set_setting_Emsfb() encrypts them before it writes (an unchanged value keeps its stored text). A secret that cannot be
 * read (the site's security keys changed) reads as empty: the admin is asked to enter it again; nothing is sent with it.
 * Sites are moved once (migrate(), on init; the option emsfb_secrets_at_rest). Before going back to a release without
 * this, define EFB_SECRETS_PLAINTEXT as true in wp-config.php and open one page: the secrets are written back in plain
 * text and stay so while the constant is set.
 */
namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class Setting_Secrets {

	const KEYS = array('secretKey', 'rciSecretKey', 'rc3SecretKey', 'hcSecretKey', 'tsSecretKey', 'activeCode', 'email_key');

	const OPTIONS = array('emsfb_pro_activeCode', 'emsfb_email_key');

	/** 1 when this site's secrets were moved to encrypted storage. */
	const FLAG = 'emsfb_secrets_at_rest';

	const PREFIX = 'enc:v1:';

	/** Keys of this request that could not be read. */
	private static $unreadable = array();

	/** The option filters pass the stored text through while set. */
	private static $raw = false;

	public static function register() {
		if (!function_exists('add_filter')) return;
		foreach (self::OPTIONS as $o) {
			add_filter('option_' . $o, array(__CLASS__, 'option_out'), 1, 2);
			add_filter('pre_update_option_' . $o, array(__CLASS__, 'option_in'), 99, 3);
		}
		add_action('init', array(__CLASS__, 'maybe_migrate'), 20);
		add_action('admin_notices', array(__CLASS__, 'notice'));
	}

	/** The keys of the row that are kept encrypted. */
	public static function keys() {
		$k = self::KEYS;
		if (function_exists('apply_filters')) $k = (array) apply_filters('efb_encrypted_setting_keys', $k);
		// The payment add-ons read these from the row in plain text until they have moved them (their own store).
		return array_values(array_diff(array_filter($k, 'is_string'), array('stripeSKey', 'paypalSKey', 'payToken', 'stripePKey', 'paypalPKey')));
	}

	public static function plaintext_mode() {
		return defined('EFB_SECRETS_PLAINTEXT') && EFB_SECRETS_PLAINTEXT;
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
			return '';
		}
		return $p;
	}

	/** What to store for $plain: its encrypted text ($stored when that already holds the same value). */
	public static function seal_value($plain, $stored = null) {
		if (self::plaintext_mode()) return self::open_value($plain);
		if (!is_string($plain) || $plain === '' || self::is_sealed($plain) || !self::key_ready() || !self::crypto()) return $plain;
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
		return self::walk($row, function ($v, $k) { return self::open_value($v, $k); });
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
			$n = self::seal_value($v, isset($st[$k]) ? $st[$k] : null);
			if ($n !== $v) $changed = true;
			return $n;
		});
		return $out;
	}

	/** Whether the stored row (object, array or JSON) holds a secret in plain text (or, in plain-text mode, encrypted). */
	public static function needs_move($row) {
		if (is_string($row)) $row = json_decode($row, true);
		$a = is_object($row) ? get_object_vars($row) : (is_array($row) ? $row : array());
		foreach (self::keys() as $k) {
			if (!isset($a[$k]) || !is_string($a[$k]) || $a[$k] === '') continue;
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

	/* ---------------------------------------------------------------- options */

	/** get_option(): the plain text. */
	public static function option_out($value, $option = '') {
		return self::$raw ? $value : self::open_value($value, (string) $option);
	}

	/** update_option(): the encrypted text (the stored one when the value did not change). */
	public static function option_in($value, $old_value = null, $option = '') {
		if (!is_string($value) || $value === '') return $value;
		self::$raw = true;
		$stored = function_exists('get_option') ? get_option((string) $option, '') : '';
		self::$raw = false;
		return self::seal_value($value, $stored);
	}

	/** An option's stored text (not opened). */
	public static function stored_option($option) {
		self::$raw = true;
		$v = get_option($option, '');
		self::$raw = false;
		return $v;
	}

	/* ---------------------------------------------------------------- migration */

	public static function maybe_migrate() {
		if (!self::key_ready()) return;
		$flag = (int) get_option(self::FLAG, 0);
		if (self::plaintext_mode() ? $flag === 0 : $flag >= 1) return;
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
		if (self::plaintext_mode()) delete_option(self::FLAG); else update_option(self::FLAG, 1, true);
		return true;
	}

	/** The settings table's last row, read from the table (never a cache), as an array; null when there is none. */
	private static function table_row() {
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

	public static function notice() {
		if (!self::$unreadable || !function_exists('current_user_can') || !current_user_can('manage_options')) return;
		$page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen, nothing is changed
		if (strpos($page, 'Emsfb') !== 0) return;
		$url = function_exists('admin_url') ? admin_url('admin.php?page=Emsfb&state=setting') : '';
		echo '<div class="notice notice-error efb" id="efb-secrets-unreadable"><p>'
			/* translators: SEC-05: shown on the plugin's screens when a saved secret (a CAPTCHA secret key, the activation code) cannot be decrypted because the site's security keys (wp-config.php salts) changed */
			. esc_html__('Easy Form Builder cannot read a secret key it saved, because the site\'s security keys have changed. Enter your CAPTCHA secret keys and activation code again in Settings.', 'easy-form-builder')
			. ' <a href="' . esc_url($url) . '">' . esc_html__('Settings', 'easy-form-builder') . '</a></p></div>';
	}
}
