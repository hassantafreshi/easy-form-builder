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
 * read (the site's security keys changed) reads as empty, so nothing is sent with it, but it is never wiped (P2 review
 * R23 / R24): an empty value never replaces its stored text, so putting the old security keys back brings it back. It
 * is flagged (option emsfb_secrets_unreadable) and a notice on the Dashboard, the Plugins screen and the plugin's
 * screens asks the admin to enter it again; meanwhile the plan is kept (efbFunction::is_efb_pro()) and a form that
 * uses that CAPTCHA gets the soft check of a CAPTCHA without keys (F12b §5: the hidden field and the minimum time).
 * Only the admin's "Remove the unreadable CAPTCHA keys" (forget_unreadable()) clears such keys.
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

	/** R23: the keys that could not be read, kept for the other screens' notice ({key: time}). */
	const UNREADABLE = 'emsfb_secrets_unreadable';

	/** The CAPTCHA secrets of the row (what forget_unreadable() may clear). */
	const CAPTCHA_KEYS = array('secretKey', 'rciSecretKey', 'rc3SecretKey', 'hcSecretKey', 'tsSecretKey');

	/** R24: the keys the admin removes on purpose in this request (an empty value may then replace them). */
	private static $clearing = array();

	public static function register() {
		if (!function_exists('add_filter')) return;
		foreach (self::OPTIONS as $o) {
			add_filter('option_' . $o, array(__CLASS__, 'option_out'), 1, 2);
			add_filter('pre_update_option_' . $o, array(__CLASS__, 'option_in'), 99, 3);
		}
		add_action('init', array(__CLASS__, 'maybe_migrate'), 20);
		add_action('admin_notices', array(__CLASS__, 'notice'));
		add_action('admin_post_efb_secrets_forget', array(__CLASS__, 'forget_action'));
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
			$n = self::seal_value($v, isset($st[$k]) ? $st[$k] : null, $k);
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
		$n = self::forget_unreadable();
		$back = wp_get_referer();
		wp_safe_redirect(add_query_arg('efb_secrets_forgot', (int) $n, $back ? $back : admin_url('index.php')));
		exit;
	}

	/** Labels of the flagged keys, for the notice. */
	private static function labels(array $keys) {
		$l = array();
		foreach ($keys as $k) {
			if (in_array($k, array('secretKey', 'rciSecretKey', 'rc3SecretKey'), true)) $l['g'] = /* translators: SEC-05: an item of the list of keys the plugin cannot read */ __('the reCAPTCHA secret key', 'easy-form-builder');
			elseif (in_array($k, self::CAPTCHA_KEYS, true)) $l['c'] = /* translators: SEC-05: an item of the list of keys the plugin cannot read (another CAPTCHA service's key kept in the settings) */ __('a CAPTCHA secret key', 'easy-form-builder');
			elseif ($k === 'activeCode' || $k === 'emsfb_pro_activeCode') $l['a'] = /* translators: SEC-05: an item of the list of keys the plugin cannot read */ __('the activation code', 'easy-form-builder');
			elseif ($k === 'email_key' || $k === 'emsfb_email_key') $l['m'] = /* translators: SEC-05: an item of the list of keys the plugin cannot read; the key that signs the links in the plugin's e-mails */ __('the key of the links in e-mails', 'easy-form-builder');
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
		$captcha = (bool) array_intersect($keys, self::CAPTCHA_KEYS);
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
			echo '<p dir="auto">'
				/* translators: SEC-05: the activation code cannot be read; the site keeps its plan */
				. esc_html__('Your plan is kept meanwhile. Enter your activation code again so it can be checked.', 'easy-form-builder') . '</p>';
		}
		echo '<p dir="auto">'
			/* translators: SEC-05: how to get the saved keys back without typing them again */
			. esc_html__('If the site was moved, putting the old security keys back in wp-config.php makes them readable again.', 'easy-form-builder')
			. '</p><p class="efb-secrets-actions" style="display:flex;flex-wrap:wrap;gap:8px"><a class="button button-primary" style="min-height:44px;display:inline-flex;align-items:center" href="' . esc_url($url) . '">' . esc_html__('Open Settings', 'easy-form-builder') . '</a>';
		if ($captcha && function_exists('admin_url') && function_exists('wp_nonce_field')) {
			echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline;margin:0">'
				. '<input type="hidden" name="action" value="efb_secrets_forget">';
			wp_nonce_field('efb_secrets_forget');
			echo '<button type="submit" class="button" style="min-height:44px">'
				/* translators: SEC-05: button; removes the CAPTCHA secret keys the plugin cannot decrypt (the admin then enters new ones) */
				. esc_html__('Remove the unreadable CAPTCHA keys', 'easy-form-builder') . '</button></form>';
		}
		echo '</p></div>';
	}
}
