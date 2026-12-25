<?php
/**
 * F13: privacy and data retention.
 *
 * One place for what Easy Form Builder keeps about a visitor and for how long:
 *  - the visitor's IP address and browser (store, anonymize, or not at all),
 *    globally and per form;
 *  - the per-form privacy keys of the form JSON (prv_ip, prv_days,
 *    prv_nostore, prv_id_field), normalised on every save and mirrored into the
 *    option emsfb_prv_forms so background jobs never decode every form;
 *  - the visitor's address itself (client_ip()), which trusts forwarding
 *    headers only from a known proxy (BUGS-FOUND: spoofable IP).
 *
 * Spec: docs/feature-gaps/F13-privacy-retention.fa.md. Old forms and sites
 * without these keys behave exactly as before (IP stored, nothing deleted).
 */

namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class Privacy {

	/** Option holding [form_id => ['days','ip','nostore','id_field']] for forms that differ from the global setting. */
	const FORMS_OPTION = 'emsfb_prv_forms';

	/** Stored in place of a value removed by anonymization; shown as "Removed for privacy". */
	const REDACTED = '@prv@';

	const IP_MODES = array('store', 'anon', 'none');

	/** Single event that continues a retention run that hit its time or row limit. */
	const CONTINUE_HOOK = 'emsfb_privacy_retention_continue';

	/** Summary of the last retention run: time, counts, more, error. */
	const LAST_RUN_OPTION = 'emsfb_prv_last_run';

	/**
	 * Answer types kept by anonymization (§4.3): choices, numbers and dates stay for
	 * statistics; every other type, and any unknown one, is cleared. pay* types and
	 * the payment row (transaction id) are kept for accounting.
	 */
	const NON_PII_TYPES = array('radio', 'checkbox', 'option', 'select', 'multiselect', 'switch', 'yesNo', 'color', 'rating',
		'pointr5', 'pointr10', 'r_matrix', 'range', 'number', 'date', 'pdate', 'ardate', 'conturyList', 'stateProvince',
		'cityList', 'imgRadio', 'chlCheckBox', 'chlRadio', 'trmCheckbox', 'prcfld', 'payment', 'repeater');

	/** Form types whose entries may be left unstored (C): the others need the stored row. */
	const NOSTORE_TYPES = array('form', 'subscribe');

	/** Global settings (emsfb_setting) and their defaults: today's behaviour. */
	public static function setting_defaults() {
		return array(
			'prv_ip_mode'           => 'store',
			'prv_days'              => '0',
			'prv_action'            => 'delete',
			'prv_files'             => '1',
			'prv_erase_mode'        => 'delete',
			'prv_nostore_file_days' => '30',
			// F07 §4.3: days a signed link to a private file works (owner e-mail, personal-data export).
			'prv_file_link_days'    => '7',
			// LIFE-01 (owner decision 5): '1' = deleting the plugin removes all its data (uninstall.php,
			// Lifecycle::SETTING). Off by default: the data stays for a later install.
			'prv_delete_on_uninstall' => '',
		);
	}

	public static function register() {
		if (!function_exists('add_action')) return;
		add_action('efb_form_saved', array(__CLASS__, 'on_form_saved'), 10, 3);
		add_action('efb_form_created', array(__CLASS__, 'on_form_saved'), 10, 3);
		add_action('efb_form_deleted', array(__CLASS__, 'on_form_deleted'), 10, 1);
		add_action('wp_ajax_efb_privacy_purge_ip_Emsfb', array(__CLASS__, 'ajax_purge_ip'));
		add_filter('efb_admin_localize_vars', array(__CLASS__, 'localize_vars'), 20, 2);
		// D: automatic deletion / anonymization, after the session prune of the daily job.
		add_action('emsfb_daily_maintenance', array(__CLASS__, 'run_retention'), 30, 0);
		add_action(self::CONTINUE_HOOK, array(__CLASS__, 'run_retention'), 10, 0);
		add_action('wp_ajax_efb_privacy_preview_Emsfb', array(__CLASS__, 'ajax_preview'));
		add_action('wp_ajax_efb_privacy_run_now_Emsfb', array(__CLASS__, 'ajax_run_now'));
		// E: WordPress' own personal-data tools (Tools > Export / Erase Personal Data).
		add_filter('wp_privacy_personal_data_exporters', array(__CLASS__, 'register_exporter'));
		add_filter('wp_privacy_personal_data_erasers', array(__CLASS__, 'register_eraser'));
		add_action('admin_init', array(__CLASS__, 'policy_text'));
		// QA4-011: the Plugins screen says what deleting the plugin does with the data, before WordPress asks.
		add_filter('plugin_row_meta', array(__CLASS__, 'plugin_row_uninstall_note'), 10, 2);
	}

	/**
	 * QA4-011: WordPress asks "Are you sure you want to delete Easy Form Builder and its data?" whatever the plugin
	 * does. The plugin's row on the Plugins screen says what the current setting (Settings › Privacy › "Delete all data
	 * when the plugin is deleted", Lifecycle::SETTING) will do: keep the forms, entries and files, or delete them.
	 *
	 * @param array  $meta The row's links (Version, By, …).
	 * @param string $file The plugin's basename.
	 * @return array
	 */
	public static function plugin_row_uninstall_note($meta, $file) {
		if (!is_array($meta) || !defined('EMSFB_PLUGIN_DIRECTORY') || !function_exists('plugin_basename')
			|| $file !== plugin_basename(EMSFB_PLUGIN_DIRECTORY . 'emsfb.php') || !current_user_can('delete_plugins')) {
			return $meta;
		}
		$meta[] = self::uninstall_note_html();
		return $meta;
	}

	/** Whether deleting the plugin deletes its data (Settings › Privacy › "Delete all data when the plugin is deleted"). */
	public static function deletes_data_on_uninstall() {
		$s = function_exists('get_setting_Emsfb') ? get_setting_Emsfb('decoded') : null;
		return is_object($s) && isset($s->prv_delete_on_uninstall) && in_array($s->prv_delete_on_uninstall, array('1', 1, true, 'true'), true);
	}

	/**
	 * QA4-011 / G4-9: one sentence on what deleting the plugin does with the data, for the Plugins screen's row and the
	 * deactivation dialog (the row is gone once the plugin is inactive, when WordPress asks "delete … and its data?").
	 *
	 * @param bool|null $on The setting; null reads it.
	 * @return string HTML
	 */
	public static function uninstall_note_html($on = null) {
		$on = $on === null ? self::deletes_data_on_uninstall() : (bool) $on;
		$text = $on
			/* translators: shown under Easy Form Builder on the Plugins screen while "Delete all data when the plugin is deleted" is on */
			? __('Deleting this plugin also deletes all its forms, entries and uploaded files.', 'easy-form-builder')
			/* translators: shown under Easy Form Builder on the Plugins screen while "Delete all data when the plugin is deleted" is off (the default) */
			: __('Deleting this plugin keeps your forms, entries and uploaded files.', 'easy-form-builder');
		$link = current_user_can('manage_options')
			? ' <a href="' . esc_url(admin_url('admin.php?page=Emsfb&state=setting&tab=privacy')) . '">' . esc_html__('Privacy settings', 'easy-form-builder') . '</a>'
			: '';
		return '<span class="efb-uninstall-note" data-efb-delete-data="' . ($on ? '1' : '0') . '">'
			. ($on ? '<strong>' . esc_html($text) . '</strong>' : esc_html($text)) . $link . '</span>';
	}

	/** efb_var.privacy on the EFB admin screens: what the settings tab needs besides the settings. */
	public static function localize_vars($vars, $context = '') {
		if (!is_array($vars)) return $vars;
		$vars['privacy'] = array(
			'can_manage' => function_exists('current_user_can') && current_user_can('manage_options'),
			'last_run'   => self::last_run(),
			'nostore_file_days' => self::setting('prv_nostore_file_days'),
		);
		return $vars;
	}

	/* ------------------------------------------------------------ helpers */

	/** Persian (۰-۹) and Arabic-Indic (٠-٩) digits to Latin, then digits only. */
	public static function digits($value) {
		$value = is_scalar($value) ? (string) $value : '';
		$value = strtr($value, array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
		));
		return preg_replace('/[^0-9]/', '', $value);
	}

	/** Days as a string, 0..$max; anything else is 0. */
	public static function days($value, $max = 3650) {
		$d = self::digits($value);
		if ($d === '') return '0';
		return (string) min((int) $max, (int) ltrim($d, '0'));
	}

	public static function is_setting_key($key) {
		return array_key_exists((string) $key, self::setting_defaults());
	}

	/**
	 * Sanitize one global privacy setting as set_settings_Emsfb() stores it.
	 * An unknown value falls back to the default (today's behaviour).
	 */
	public static function sanitize_setting($key, $value) {
		$defaults = self::setting_defaults();
		switch ($key) {
			case 'prv_ip_mode':
				$value = is_scalar($value) ? strtolower(trim((string) $value)) : '';
				return in_array($value, self::IP_MODES, true) ? $value : 'store';
			case 'prv_action':
			case 'prv_erase_mode':
				$value = is_scalar($value) ? strtolower(trim((string) $value)) : '';
				return in_array($value, array('delete', 'anon'), true) ? $value : 'delete';
			case 'prv_days':
				return self::days($value, 3650);
			case 'prv_files':
			case 'prv_delete_on_uninstall':
				return in_array($value, array(true, 1, '1', 'true', 'on'), true) ? '1' : '';
			case 'prv_nostore_file_days':
				$d = self::digits($value);
				return $d === '' ? $defaults['prv_nostore_file_days'] : (string) min(365, max(1, (int) $d));
			case 'prv_file_link_days':
				$d = self::digits($value);
				return $d === '' ? $defaults['prv_file_link_days'] : (string) min(90, max(1, (int) $d));
		}
		return null;
	}

	/** One global setting, sanitized, with its default when absent. */
	public static function setting($key, $settings = null) {
		$defaults = self::setting_defaults();
		if (!array_key_exists($key, $defaults)) return null;
		if ($settings === null && function_exists('get_setting_Emsfb')) {
			$settings = get_setting_Emsfb('decoded');
		}
		if (is_array($settings)) $settings = (object) $settings;
		if (!is_object($settings) || !isset($settings->$key)) return $defaults[$key];
		return self::sanitize_setting($key, $settings->$key);
	}

	/* ------------------------------------------------------------ per-form keys */

	/**
	 * Server rules for the form's privacy keys (§10), applied to the sanitized
	 * rows before they are stored. Absent keys stay absent (= the global setting).
	 *
	 * @param array $rows Associative rows; row 0 is the form settings.
	 * @return array
	 */
	public static function normalize_form_settings(array $rows) {
		if (!isset($rows[0]) || !is_array($rows[0])) return $rows;
		$r0 = &$rows[0];
		$type = isset($r0['type']) ? (string) $r0['type'] : 'form';
		if (array_key_exists('prv_nostore', $r0)) {
			$on = in_array($r0['prv_nostore'], array(true, 1, '1', 'true'), true);
			$r0['prv_nostore'] = ($on && in_array($type, self::NOSTORE_TYPES, true)) ? '1' : '0';
		}
		if (array_key_exists('prv_ip', $r0)) {
			$ip = is_scalar($r0['prv_ip']) ? strtolower(trim((string) $r0['prv_ip'])) : '';
			$r0['prv_ip'] = in_array($ip, self::IP_MODES, true) ? $ip : '';
		}
		if (array_key_exists('prv_days', $r0)) {
			$raw = is_scalar($r0['prv_days']) ? trim((string) $r0['prv_days']) : '';
			$r0['prv_days'] = ($raw === '' || self::digits($raw) === '') ? '' : self::days($raw, 3650);
		}
		if (array_key_exists('prv_id_field', $r0)) {
			$want = is_scalar($r0['prv_id_field']) ? (string) $r0['prv_id_field'] : '';
			$ok = false;
			if ($want !== '') {
				foreach ($rows as $i => $row) {
					if ($i > 0 && is_array($row) && isset($row['id_'], $row['type']) && $row['type'] === 'email' && (string) $row['id_'] === $want) {
						$ok = true;
						break;
					}
				}
			}
			$r0['prv_id_field'] = $ok ? $want : '';
		}
		foreach ($rows as $i => &$row) {
			if ($i > 0 && is_array($row) && array_key_exists('prv_pii', $row)) {
				$v = is_scalar($row['prv_pii']) ? (string) $row['prv_pii'] : '';
				$row['prv_pii'] = in_array($v, array('1', '0'), true) ? $v : '';
			}
		}
		unset($row, $r0);
		return $rows;
	}

	/**
	 * The map entry for one form, or null when every key is the default
	 * (the form then follows the global settings and stays out of the map).
	 */
	public static function form_entry_from_rows($rows) {
		if (!is_array($rows) || !isset($rows[0])) return null;
		$r0 = is_object($rows[0]) ? get_object_vars($rows[0]) : $rows[0];
		if (!is_array($r0)) return null;
		$rows = self::normalize_form_settings(array_merge(array($r0), array_slice(array_map(function ($r) { return is_object($r) ? get_object_vars($r) : $r; }, $rows), 1)));
		$r0 = $rows[0];
		$entry = array(
			'days'     => isset($r0['prv_days']) ? (string) $r0['prv_days'] : '',
			'ip'       => isset($r0['prv_ip']) ? (string) $r0['prv_ip'] : '',
			'nostore'  => (isset($r0['prv_nostore']) && $r0['prv_nostore'] === '1') ? 1 : 0,
			'id_field' => isset($r0['prv_id_field']) ? (string) $r0['prv_id_field'] : '',
		);
		if ($entry['days'] === '' && $entry['ip'] === '' && $entry['nostore'] === 0 && $entry['id_field'] === '') return null;
		return $entry;
	}

	public static function form_map() {
		$map = function_exists('get_option') ? get_option(self::FORMS_OPTION, array()) : array();
		return is_array($map) ? $map : array();
	}

	public static function form_entry($form_id) {
		$map = self::form_map();
		$form_id = (int) $form_id;
		return ($form_id > 0 && isset($map[$form_id]) && is_array($map[$form_id])) ? $map[$form_id] : null;
	}

	public static function update_form_map($form_id, $rows) {
		$form_id = (int) $form_id;
		if ($form_id <= 0) return;
		$map = self::form_map();
		$entry = self::form_entry_from_rows($rows);
		$before = isset($map[$form_id]) ? $map[$form_id] : null;
		if ($entry === null) {
			unset($map[$form_id]);
		} else {
			$map[$form_id] = $entry;
		}
		if ($before !== (isset($map[$form_id]) ? $map[$form_id] : null)) {
			self::save_form_map($map);
		}
	}

	private static function save_form_map(array $map) {
		if (!function_exists('update_option')) return;
		// Not autoloaded: read by the submit handler of one form and by the daily job.
		update_option(self::FORMS_OPTION, $map, false);
	}

	/** efb_form_saved / efb_form_created: every save path keeps the map current. */
	public static function on_form_saved($form_id, $rows = array(), $context = array()) {
		self::update_form_map($form_id, $rows);
	}

	/** efb_form_deleted */
	public static function on_form_deleted($form_id) {
		$map = self::form_map();
		$form_id = (int) $form_id;
		if (isset($map[$form_id])) {
			unset($map[$form_id]);
			self::save_form_map($map);
		}
	}

	/* ------------------------------------------------------------ IP */

	/** store | anon | none for this form: the form's own key first, then the global setting. */
	public static function ip_mode($form_id = 0, $settings = null) {
		$entry = self::form_entry($form_id);
		if ($entry && isset($entry['ip']) && in_array($entry['ip'], self::IP_MODES, true)) {
			return $entry['ip'];
		}
		return self::setting('prv_ip_mode', $settings);
	}

	/** The IP as it may be stored for this form: as is, anonymized, or ''. */
	public static function store_ip($ip, $form_id = 0, $settings = null) {
		$mode = self::ip_mode($form_id, $settings);
		if ($mode === 'none') return '';
		$ip = is_scalar($ip) ? trim((string) $ip) : '';
		if ($mode === 'anon') return self::anonymize_ip($ip);
		return $ip;
	}

	/** Whether the visitor's operating system and browser may be stored for this form. */
	public static function store_agent($form_id = 0, $settings = null) {
		return self::ip_mode($form_id, $settings) !== 'none';
	}

	/**
	 * IP for a debug log (efb_trace, debug.log): never the full address. Anonymized
	 * when the form stores or anonymizes IPs, empty when it stores none.
	 */
	public static function log_ip($ip, $form_id = 0, $settings = null) {
		return self::ip_mode($form_id, $settings) === 'none' ? '' : self::anonymize_ip($ip);
	}

	/** IPv6 prefix kept by anonymize_ip(): /48, as Google Analytics and Matomo do. */
	const IPV6_KEEP_BITS = 48;

	/**
	 * Anonymized address: the last octet of IPv4 zeroed (as WordPress does) and IPv6
	 * reduced to its /48 network. WordPress itself keeps the /64, but an ISP usually
	 * gives one household a single /64, so that would still point to one subscriber.
	 * Parsing follows wp_privacy_anonymize_ip() (a faithful copy is used outside
	 * WordPress). Unlike WordPress, "no address" stays '' instead of becoming '0.0.0.0'.
	 * Idempotent: anonymizing an anonymized address returns it unchanged.
	 */
	public static function anonymize_ip($ip) {
		$out = self::wp_anonymize_ip($ip);
		if ($out === '' || strpos($out, ':') === false || strpos($out, '.') !== false) return $out;
		$bin = @inet_pton($out);
		if ($bin === false || strlen($bin) !== 16) return $out;
		$bytes = intdiv(self::IPV6_KEEP_BITS, 8);
		$masked = inet_ntop(substr($bin, 0, $bytes) . str_repeat("\0", 16 - $bytes));
		return $masked === false ? '::' : $masked;
	}

	/** wp_privacy_anonymize_ip(), or a faithful copy of it outside WordPress ('' stays ''). */
	private static function wp_anonymize_ip($ip) {
		$ip = is_scalar($ip) ? trim((string) $ip) : '';
		if ($ip === '') return '';
		if (function_exists('wp_privacy_anonymize_ip')) return wp_privacy_anonymize_ip($ip);
		$prefix = '';
		$is_v6 = substr_count($ip, ':') > 1;
		$is_v4 = 3 === substr_count($ip, '.');
		if ($is_v6 && $is_v4) {
			$prefix = '::ffff:';
			$ip = str_replace(']', '', preg_replace('/^\[?[0-9a-f:]*:/i', '', $ip));
			$is_v6 = false;
		}
		if ($is_v6) {
			$l = strpos($ip, '[');
			$r = strpos($ip, ']');
			$pct = strpos($ip, '%');
			if (false !== $l && false !== $r) {
				$ip = substr($ip, $l + 1, $r - $l - 1);
			} elseif (false !== $l || false !== $r) {
				return '::';
			}
			if (false !== $pct) $ip = substr($ip, 0, $pct);
			if (preg_match('/[^0-9a-f:]/i', $ip)) return '::';
			$bin = @inet_pton($ip);
			if ($bin === false) return '::';
			$out = inet_ntop($bin & inet_pton('ffff:ffff:ffff:ffff:0000:0000:0000:0000'));
			return $out === false ? '::' : $out;
		}
		if ($is_v4) {
			return $prefix . substr($ip, 0, strrpos($ip, '.')) . '.0';
		}
		return '0.0.0.0';
	}

	/* ------------------------------------------------------------ the visitor's address */

	/** Cloudflare's published edge ranges (https://www.cloudflare.com/ips/). */
	const CLOUDFLARE = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
		'108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
		'162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
		'2a06:98c0::/29', '2c0f:f248::/32',
	);

	/** Loopback and private networks: where a reverse proxy of the same host or LAN sits. Never trusted by itself. */
	const LOCAL = array('127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '169.254.0.0/16', '100.64.0.0/10', '::1/128', 'fc00::/7', 'fe80::/10');

	/**
	 * Proxies whose forwarding headers are believed: Cloudflare, the private
	 * ones of this site that were seen to write the visitor's address
	 * themselves (Proxy_Check; read for a private $peer only), the
	 * EFB_TRUSTED_PROXIES constant (array or comma separated), Human Shield's
	 * "Trusted proxy IPs" when its "Trust proxy IP headers" is on, then the
	 * filter efb_trusted_proxies (IPs, CIDRs or prefixes; [] trusts none).
	 */
	public static function trusted_proxies($peer = null) {
		$list = self::CLOUDFLARE;
		if ($peer === null || self::is_trusted_proxy($peer, self::LOCAL)) $list = array_merge($list, array_map('strval', array_keys(self::confirmed())));
		$extra = defined('EFB_TRUSTED_PROXIES') ? EFB_TRUSTED_PROXIES : array();
		$extra = is_array($extra) ? $extra : preg_split('/[\s,;]+/', (string) $extra);
		// Human Shield loads on the front end only while its protection is on, and its option is not autoloaded: ask
		// when the add-on is loaded, installed, or switched on (an update of the plugin removes its files until they
		// are downloaded again). A site without it makes no extra query.
		$hs_read = defined('EFB_HUMAN_SHIELD_LOADED') || is_file(dirname(__DIR__) . '/vendor/human-shield/human-shield-efb.php')
			|| (function_exists('get_setting_Emsfb') && is_object($set = get_setting_Emsfb('decoded')) && !empty($set->AdnHSH));
		$hs = $hs_read && function_exists('get_option') ? get_option('emsfb_human_shield_settings', array()) : array();
		if (is_array($hs) && !empty($hs['trusted_proxy_headers']) && isset($hs['trusted_proxy_ips']) && is_string($hs['trusted_proxy_ips'])) {
			$extra = array_merge($extra, preg_split('/[\r\n,;]+/', $hs['trusted_proxy_ips']));
		}
		foreach ($extra as $e) {
			$e = is_string($e) ? trim($e) : '';
			if ($e !== '') $list[] = $e;
		}
		if (function_exists('apply_filters')) {
			$list = apply_filters('efb_trusted_proxies', $list);
		}
		return is_array($list) ? array_values(array_filter($list, 'is_string')) : array();
	}

	/** The private proxies Proxy_Check confirmed: address => 'x' (adds to X-Forwarded-For) or 'r' (sets X-Real-IP only). */
	private static function confirmed() {
		$o = function_exists('get_option') ? get_option('emsfb_proxies', array()) : array();
		return is_array($o) && isset($o['ok']) && is_array($o['ok']) ? $o['ok'] : array();
	}

	/** The private address in front of this request's visitor that nobody vouches for yet (its peer, or a hop behind a trusted one); '' when there is none. */
	public static function unconfirmed_proxy($server = null) {
		$server = is_array($server) ? $server : $_SERVER;
		$xff = isset($server['HTTP_X_FORWARDED_FOR']) && is_string($server['HTTP_X_FORWARDED_FOR']) ? $server['HTTP_X_FORWARDED_FOR'] : '';
		if ($xff === '' && empty($server['HTTP_X_REAL_IP'])) return '';
		$at = self::resolve_ip($server);
		if (!self::is_trusted_proxy($at, self::LOCAL)) return '';
		$ok = self::confirmed(); // confirmed, but the filter says no: the owner's word
		if (isset($ok[$at])) return '';
		if ($at !== self::clean_ip($server['REMOTE_ADDR'])) return strpos($xff, ',') !== false ? $at : ''; // alone: a visitor of the network
		return self::is_trusted_proxy($at, self::trusted_proxies($at)) ? '' : $at;
	}

	public static function ip_in_range($ip, $range) {
		$ip_bin = @inet_pton($ip);
		if ($ip_bin === false) return false;
		// Human Shield's prefix form ("203.0.113.*", "2001:db8:*"), at least one whole group: a bare "*" is nobody.
		if (substr($range, -1) === '*') return preg_match('/^[0-9a-f]+[.:][0-9a-f.:]*$/', $p = strtolower(substr($range, 0, -1))) && strpos(self::clean_ip($ip), $p) === 0;
		if (strpos($range, '/') === false) {
			$r = @inet_pton($range);
			return $r !== false && self::unmap_bin($r) === self::unmap_bin($ip_bin);
		}
		list($net, $bits) = explode('/', $range, 2);
		$net_bin = @inet_pton($net);
		if ($net_bin === false) return false;
		// "1.2.3.4/", "/abc", "/-8" or "/40" is a typo, never "every address".
		if (!preg_match('/^\d{1,3}$/', $bits) || (int) $bits > 8 * strlen($net_bin)) return false;
		$bits = (int) $bits;
		// ::ffff:a.b.c.d is the IPv4 address a.b.c.d (a dual-stack socket reports it so);
		// a mapped network /96 or longer is the IPv4 network of the remaining bits.
		$ip_bin = self::unmap_bin($ip_bin);
		$net4 = self::unmap_bin($net_bin);
		if (strlen($net4) === 4 && strlen($net_bin) === 16 && $bits >= 96) {
			$net_bin = $net4;
			$bits -= 96;
		}
		if (strlen($net_bin) !== strlen($ip_bin)) return false;
		$bytes = intdiv($bits, 8);
		if ($bytes > 0 && substr($ip_bin, 0, $bytes) !== substr($net_bin, 0, $bytes)) return false;
		$rest = $bits % 8;
		if ($rest === 0) return true;
		$mask = chr((0xff << (8 - $rest)) & 0xff);
		return (substr($ip_bin, $bytes, 1) & $mask) === (substr($net_bin, $bytes, 1) & $mask);
	}

	public static function is_trusted_proxy($ip, $proxies = null) {
		if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) return false;
		foreach ($proxies === null ? self::trusted_proxies() : $proxies as $range) {
			if (self::ip_in_range($ip, $range)) return true;
		}
		return false;
	}

	/** "1.2.3.4:5678", "[2001:db8::1]:443" and surrounding spaces to the bare address, ::ffff:1.2.3.4 to 1.2.3.4, an IPv6 address in its one short spelling; '' when it is not one. */
	public static function clean_ip($value) {
		$ip = trim(is_scalar($value) ? (string) $value : '');
		if (preg_match('/^\[([0-9a-fA-F:.]+)\](?::\d+)?$/', $ip, $m)) {
			$ip = $m[1];
		} elseif (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $ip, $m)) {
			$ip = $m[1];
		}
		if (filter_var($ip, FILTER_VALIDATE_IP) === false) return '';
		if (strpos($ip, ':') !== false && function_exists('inet_pton')) {
			$bin = @inet_pton($ip);
			if ($bin !== false) $ip = inet_ntop(self::unmap_bin($bin));
		}
		return $ip;
	}

	/** A 16-byte IPv4-mapped address (::ffff:a.b.c.d) as its 4 IPv4 bytes; any other binary as it is. */
	private static function unmap_bin($bin) {
		return strlen($bin) === 16 && substr($bin, 0, 12) === str_repeat("\0", 10) . "\xff\xff" ? substr($bin, 12) : $bin;
	}

	/**
	 * A rate-limit address: IPv6 by its /64 network (one subscriber), IPv4 as it is. Never stored.
	 * The visitors behind a private proxy that is not confirmed yet have its address: they are counted in 16 parts, by the
	 * address the headers name, so that they do not all share one small limit.
	 * $net (64 or 48): for guesses (Client_Ip::guess_key()), IPv6 by that prefix, never in parts.
	 */
	public static function limit_addr($ip, $net = 0) {
		$ip = (string) $ip;
		if (!$net && self::is_trusted_proxy($ip, self::LOCAL) && $ip === self::unconfirmed_proxy()) return $ip . '#' . (crc32(self::resolve_ip($_SERVER, self::LOCAL)) & 15);
		if (strpos($ip, ':') === false || !function_exists('inet_pton')) return $ip;
		$bin = @inet_pton($ip);
		if ($bin === false || strlen($bin) !== 16) return $ip;
		if (substr($bin, 0, 12) === str_repeat("\0", 10) . "\xff\xff") return inet_ntop(substr($bin, 12));
		// Only global unicast (2000::/3) is grouped per /64. Teredo (2001::/32) and
		// prefixes that carry IPv4 hosts (NAT64 64:ff9b::/96, ...) keep the full address.
		if ((ord($bin[0]) & 0xe0) !== 0x20 || substr($bin, 0, 4) === "\x20\x01\x00\x00") return inet_ntop($bin);
		return 'v6:' . bin2hex(substr($bin, 0, $net === 48 ? 6 : 8));
	}

	/**
	 * The visitor's address. REMOTE_ADDR, unless the request came through a
	 * trusted proxy: then CF-Connecting-IP (Cloudflare, nothing else), the right-most address
	 * of X-Forwarded-For that is not itself a trusted proxy (the last 10 hops
	 * of its last 1024 bytes), or X-Real-IP when X-Forwarded-For has no readable
	 * right-most hop. Client-IP is never read: no proxy sets it, so it is always
	 * the visitor's own words. A proxy that passes the visitor's X-Forwarded-For
	 * on without appending must overwrite it (nginx: $proxy_add_x_forwarded_for). Headers sent
	 * straight by a visitor are ignored, so nobody can choose the address that
	 * is stored or used as a rate-limit key.
	 * A private address (Docker, a proxy on the same host, a load balancer) is
	 * no exception: until it is confirmed or declared it is the address.
	 * '1.1.1.1' when there is no address at all (WP-CLI, cron), as before.
	 *
	 * @param array|null $server $_SERVER (tests pass their own).
	 */
	public static function client_ip($server = null) {
		if (!is_array($server) && class_exists('\\Emsfb\\Proxy_Check') && self::unconfirmed_proxy() !== '') Proxy_Check::seen();
		return self::resolve_ip(is_array($server) ? $server : $_SERVER);
	}

	/** @param string[] $also more proxies to look past (limit_addr()). */
	private static function resolve_ip(array $server, array $also = array()) {
		$get = function ($k) use ($server) {
			if (!isset($server[$k]) || !is_scalar($server[$k])) return '';
			$v = (string) $server[$k];
			if (function_exists('wp_unslash')) $v = wp_unslash($v);
			return function_exists('sanitize_text_field') ? sanitize_text_field($v) : trim(preg_replace('/<[^>]*>/', '', $v));
		};
		$remote = self::clean_ip($get('REMOTE_ADDR'));
		$sent = !empty($server['HTTP_X_FORWARDED_FOR']) || !empty($server['HTTP_X_REAL_IP']) || !empty($server['HTTP_CF_CONNECTING_IP']);
		$proxies = $remote === '' || !$sent ? array() : array_merge(self::trusted_proxies($remote), $also); // no header to read: no option is read either
		if ($remote !== '' && self::is_trusted_proxy($remote, $proxies)) {
			$cf = self::clean_ip($get('HTTP_CF_CONNECTING_IP'));
			// Without that header (its zone removes it) the others are not Cloudflare's word either.
			if (self::is_trusted_proxy($remote, self::CLOUDFLARE)) return $cf !== '' ? $cf : $remote;
			// Forwarding headers are read as they are (clean_ip() accepts only an address):
			// sanitize_text_field() turns a header with one invalid UTF-8 byte into '', which
			// hid the hop the proxy appended and let the visitor's X-Real-IP through.
			$raw = function ($k) use ($server) {
				return isset($server[$k]) && is_scalar($server[$k]) ? (string) $server[$k] : '';
			};
			// A confirmed proxy: only the header it was seen to write.
			$ok = self::is_trusted_proxy($remote, self::LOCAL) ? self::confirmed() : array();
			$how = isset($ok[$remote]) ? $ok[$remote] : '';
			$xff = $how === 'r' ? '' : $raw('HTTP_X_FORWARDED_FOR');
			if (strlen($xff) > 1024) {
				// Bounded work from the right, where the proxies append: the last whole hops.
				$xff = substr($xff, -1024);
				$cut = strpos($xff, ',');
				$xff = $cut === false ? '' : (string) substr($xff, $cut + 1);
			}
			$last = '';
			foreach (array_slice(array_reverse(explode(',', $xff)), 0, 10) as $hop) {
				$hop = self::clean_ip($hop);
				if ($hop === '') break;
				$last = $hop;
				if (!self::is_trusted_proxy($hop, $proxies)) return $hop;
			}
			if ($last !== '') return $last;
			// No readable right-most hop: the proxy did not append one; nginx's X-Real-IP.
			$real = $how === 'x' ? '' : self::clean_ip($raw('HTTP_X_REAL_IP'));
			if ($real !== '') return $cf !== '' && self::is_trusted_proxy($real, self::CLOUDFLARE) ? $cf : $real;
		}
		return $remote !== '' ? $remote : '1.1.1.1';
	}

	/* ------------------------------------------------------------ clear stored IPs (AJAX) */

	/**
	 * One batch of "clear the IP addresses already stored": emsfb_msg_ and
	 * emsfb_rsp_ (ip, reader_ip) and the session table (ip, os, browser).
	 *
	 * @param string $mode anon | none
	 * @return array{done:bool,changed:int}
	 */
	public static function purge_stored_ips($mode, $batch = 5000, $time_limit = 20) {
		global $wpdb;
		$mode = $mode === 'anon' ? 'anon' : 'none';
		$started = microtime(true);
		$changed = 0;
		$done = true;
		$tables = array(
			array('emsfb_msg_', 'msg_id', array('ip')),
			array('emsfb_rsp_', 'rsp_id', array('ip', 'reader_ip')),
			array('emsfb_stts_', 'id', array('ip')),
		);
		foreach ($tables as $t) {
			list($short, $pk, $cols) = $t;
			$table = $wpdb->prefix . $short;
			foreach ($cols as $col) {
				while (true) {
					if (microtime(true) - $started > $time_limit) return array('done' => false, 'changed' => $changed);
					if ($mode === 'none') {
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table/column from the literal list above
						$ids = $wpdb->get_col($wpdb->prepare("SELECT `{$pk}` FROM `{$table}` WHERE `{$col}` <> '' LIMIT %d", $batch));
						if (empty($ids)) break;
						$ids = array_map('intval', $ids);
						$set = "`{$col}` = ''";
						if ($short === 'emsfb_stts_') $set .= ", `os` = '', `browser` = ''";
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $set: columns from the literal list above
						$n = $wpdb->query($wpdb->prepare("UPDATE %i SET {$set} WHERE %i IN (" . implode(',', array_fill(0, count($ids), '%d')) . ')', array_merge(array($table, $pk), $ids)));
						if ($n === false) break;
						$changed += count($ids);
						if (count($ids) < $batch) break;
					} else {
						// Already anonymized addresses end in .0 (IPv4) or :: (IPv6).
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table/column from the literal list above
						$ips = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT `{$col}` FROM `{$table}` WHERE `{$col}` <> '' AND `{$col}` NOT LIKE %s AND `{$col}` NOT LIKE %s LIMIT %d", '%.0', '%::', $batch));
						if (empty($ips)) break;
						$progress = 0;
						foreach ($ips as $ip) {
							$anon = self::anonymize_ip($ip);
							if ($anon === $ip) continue;
							// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table/column from the literal list above
							$n = $wpdb->query($wpdb->prepare("UPDATE `{$table}` SET `{$col}` = %s WHERE `{$col}` = %s", $anon, $ip));
							if ($n) { $changed += (int) $n; $progress++; }
						}
						if ($progress === 0 || count($ips) < $batch) break;
					}
				}
			}
		}
		return array('done' => $done, 'changed' => $changed);
	}

	/** Destructive: administrators only (manage_options), never the plugin's own role. */
	private static function admin_guard() {
		$ok = function_exists('check_ajax_referer') && check_ajax_referer('wp_rest', 'nonce', false)
			&& function_exists('current_user_can') && current_user_can('manage_options');
		if (!$ok) {
			$m = function_exists('get_efbFunction') ? get_efbFunction()->text_efb(array('error403')) : array();
			wp_send_json_success(array('success' => false, 'm' => isset($m['error403']) ? $m['error403'] : 'Forbidden'), 200);
			exit;
		}
	}

	public static function ajax_purge_ip() {
		self::admin_guard();
		$mode = isset($_POST['mode']) ? sanitize_text_field(wp_unslash($_POST['mode'])) : 'none';
		$r = self::purge_stored_ips($mode === 'anon' ? 'anon' : 'none');
		wp_send_json_success(array('success' => true, 'done' => $r['done'], 'changed' => $r['changed']), 200);
	}

	/* ------------------------------------------------------------ entries: decode, anonymize, purge (D) */

	/** Stored entry/reply content (escaped JSON) to rows, or null. */
	public static function decode_content($raw) {
		if (!is_string($raw) || $raw === '') return null;
		$json = function_exists('emsfb_json_normalize_efb') ? emsfb_json_normalize_efb($raw) : str_replace('\\"', '"', $raw);
		$rows = json_decode($json, true);
		if (!is_array($rows)) $rows = json_decode(str_replace('\\"', '"', $raw), true);
		return is_array($rows) ? $rows : null;
	}

	/** Rows back to the storage format of insert_message_db() (quotes escaped). */
	public static function encode_content(array $rows) {
		$json = json_encode(array_values($rows), JSON_UNESCAPED_UNICODE);
		return str_replace('"', '\\"', is_string($json) ? $json : '[]');
	}

	/** Plugin upload names in a stored content, with the URL that named each one when there is one. */
	public static function files_in_content($raw, $rows = null) {
		$files = array();
		if ($rows === null) $rows = self::decode_content($raw);
		$walk = function ($node) use (&$walk, &$files) {
			if (!is_array($node)) return;
			foreach ($node as $k => $v) {
				if (is_array($v)) { $walk($v); continue; }
				if (!is_string($v) || $v === '') continue;
				if (preg_match_all('/efb-(?:PLG|rec)-[0-9]{6}-[A-Za-z0-9]+(?:-[0-9]+)?\.[A-Za-z0-9]{1,10}/', $v, $m)) {
					foreach ($m[0] as $name) {
						if (!isset($files[$name]) || $files[$name] === '') {
							$files[$name] = (in_array($k, array('url', 'src'), true) && preg_match('#^(?:https?:)?//#i', $v)) ? $v : (isset($files[$name]) ? $files[$name] : '');
						}
					}
				}
			}
		};
		if (is_array($rows)) $walk($rows);
		// Content that is not JSON any more: the names are still found.
		if (is_string($raw) && preg_match_all('/efb-(?:PLG|rec)-[0-9]{6}-[A-Za-z0-9]+(?:-[0-9]+)?\.[A-Za-z0-9]{1,10}/', $raw, $m)) {
			foreach ($m[0] as $name) if (!isset($files[$name])) $files[$name] = '';
		}
		return $files;
	}

	/** [field id_ => prv_pii] of a stored form, cached for the request. */
	public static function form_pii_map($form_id) {
		static $cache = array();
		$form_id = (int) $form_id;
		if (isset($cache[$form_id])) return $cache[$form_id];
		global $wpdb;
		$map = array();
		$raw = $form_id > 0 ? $wpdb->get_var($wpdb->prepare("SELECT form_structer FROM `{$wpdb->prefix}emsfb_form` WHERE form_id = %d", $form_id)) : null;
		$rows = self::decode_content($raw);
		foreach ((array) $rows as $i => $r) {
			if ($i > 0 && is_array($r) && isset($r['id_'], $r['prv_pii']) && in_array((string) $r['prv_pii'], array('1', '0'), true)) {
				$map[(string) $r['id_']] = (string) $r['prv_pii'];
			}
		}
		return $cache[$form_id] = $map;
	}

	/** Whether anonymization clears this answer: the field's prv_pii, else its type (unknown = yes). */
	public static function row_is_personal(array $row, array $pii_map = array()) {
		$id = isset($row['id_']) ? (string) $row['id_'] : '';
		if ($id !== '' && isset($pii_map[$id])) return $pii_map[$id] === '1';
		$type = isset($row['type']) ? (string) $row['type'] : '';
		if ($type === 'w_link') return false;
		if (in_array($type, self::NON_PII_TYPES, true) || strpos($type, 'pay') === 0) return false;
		return true;
	}

	/**
	 * §4.3 on one entry's rows: personal answers become @prv@ (value, url, src, sub_value
	 * and qty cleared), the page link keeps its path only. Returns [rows, files] where
	 * files are the uploads the cleared answers named.
	 */
	public static function anonymize_rows(array $rows, array $pii_map = array()) {
		$files = array();
		foreach ($rows as $i => $row) {
			if (!is_array($row)) continue;
			$type = isset($row['type']) ? (string) $row['type'] : '';
			if ($type === 'w_link') {
				if (isset($row['value']) && is_string($row['value'])) {
					$rows[$i]['value'] = (string) strtok($row['value'], '?#');
				}
				continue;
			}
			if (!self::row_is_personal($row, $pii_map)) continue;
			$files = array_merge($files, self::files_in_content('', array($row)));
			foreach (array('url', 'src', 'sub_value', 'qty', 'sig_text') as $k) { // F10-E: a typed signature's name too
				if (array_key_exists($k, $row)) $rows[$i][$k] = '';
			}
			$rows[$i]['value'] = self::REDACTED;
		}
		return array($rows, $files);
	}

	/** Whether an entry is a payment record (a payment row, or a pending payment). */
	public static function is_payment_entry($rows, $read = null) {
		if ((string) $read === '2') return true;
		foreach ((array) $rows as $r) {
			if (is_array($r) && isset($r['type']) && $r['type'] === 'payment') return true;
		}
		return false;
	}

	/**
	 * The one way entries leave the database (§6.3): admin delete, bulk delete, form
	 * delete, the retention job and WordPress erasure requests.
	 *
	 * Entries are handled in batches of 100. "delete" removes the entry and every
	 * reply of it; "anon" applies §4.3 to the entry and replaces each reply's text.
	 * With $with_files, uploads named by what was removed are deleted from disk
	 * unless another entry or reply still names them. With $keep_payments, a
	 * payment entry is anonymized instead of deleted (counted as retained).
	 *
	 * @param int[]  $msg_ids
	 * @param string $mode          delete | anon
	 * @param bool   $with_files
	 * @param bool   $keep_payments
	 * @return array{deleted:int,anonymized:int,retained:int,files:int}
	 */
	public static function purge_entries(array $msg_ids, $mode = 'delete', $with_files = true, $keep_payments = false) {
		global $wpdb;
		$mode = $mode === 'anon' ? 'anon' : 'delete';
		$out = array('deleted' => 0, 'anonymized' => 0, 'retained' => 0, 'files' => 0);
		$ids = array_values(array_unique(array_filter(array_map('intval', $msg_ids), function ($i) { return $i > 0; })));
		if (empty($ids)) return $out;
		$msg = $wpdb->prefix . 'emsfb_msg_';
		$rsp = $wpdb->prefix . 'emsfb_rsp_';
		$has_prv = self::schema_ready();
		$deleted_forms = array();
		$gone = array(); // F06: [msg_id, form_id, track, rows] of the entries deleted (efb_message_deleted)
		foreach (array_chunk($ids, 100) as $chunk) {
			$in = implode(',', array_fill(0, count($chunk), '%d'));
			$cols = 'msg_id, form_id, track, content, read_' . ($has_prv ? ', prv_state' : '');
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above
			$entries = $wpdb->get_results($wpdb->prepare("SELECT {$cols} FROM `{$msg}` WHERE msg_id IN ({$in})", $chunk), ARRAY_A);
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above
			$replies = $wpdb->get_results($wpdb->prepare("SELECT rsp_id, msg_id, content FROM `{$rsp}` WHERE msg_id IN ({$in})", $chunk), ARRAY_A);
			$by_msg = array();
			foreach ((array) $replies as $r) $by_msg[(int) $r['msg_id']][] = $r;
			$files = array();
			$delete_ids = array();
			foreach ((array) $entries as $e) {
				$id = (int) $e['msg_id'];
				$rows = self::decode_content($e['content']);
				$anon = $mode === 'anon' || ($keep_payments && self::is_payment_entry($rows, $e['read_']));
				$entry_files = array();
				foreach (isset($by_msg[$id]) ? $by_msg[$id] : array() as $r) $entry_files += self::files_in_content($r['content']);
				if (!$anon) {
					$entry_files += self::files_in_content($e['content'], $rows);
					$delete_ids[] = $id;
					$gone[] = array($id, (int) $e['form_id'], isset($e['track']) ? (string) $e['track'] : '', is_array($rows) ? $rows : array());
					$deleted_forms[(int) $e['form_id']] = true;
					$files += $entry_files;
					continue;
				}
				if ($has_prv && (string) $e['prv_state'] === '1') continue; // already anonymized: no second pass
				list($new_rows, $cleared) = is_array($rows) ? self::anonymize_rows($rows, self::form_pii_map($e['form_id'])) : array(array(), self::files_in_content($e['content']));
				$data = array('content' => self::encode_content($new_rows), 'ip' => '');
				if ($has_prv) { $data['prv_state'] = 1; $data['uid'] = 0; }
				$wpdb->update($msg, $data, array('msg_id' => $id));
				foreach (isset($by_msg[$id]) ? $by_msg[$id] : array() as $r) {
					$wpdb->update($rsp, array(
						'content'   => self::encode_content(array(array('id_' => 'message', 'type' => 'text', 'value' => self::REDACTED))),
						'ip'        => '',
						'reader_ip' => '',
					), array('rsp_id' => (int) $r['rsp_id']));
				}
				$files += $cleared + $entry_files;
				if ($mode === 'anon') $out['anonymized']++; else $out['retained']++;
			}
			if (!empty($delete_ids)) {
				$din = implode(',', array_fill(0, count($delete_ids), '%d'));
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above
				$wpdb->query($wpdb->prepare("DELETE FROM `{$rsp}` WHERE msg_id IN ({$din})", $delete_ids));
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above
				$n = $wpdb->query($wpdb->prepare("DELETE FROM `{$msg}` WHERE msg_id IN ({$din})", $delete_ids));
				$out['deleted'] += (int) $n;
			}
			if ($with_files && class_exists('\Emsfb\Upload_Guard')) {
				foreach ($files as $name => $url) {
					if (Upload_Guard::delete_unreferenced_upload($name, (string) $url)) $out['files']++;
				}
			}
		}
		// 4th argument (F11): the forms that lost entries, so their total caps are rebuilt.
		if (function_exists('do_action')) do_action('efb_entries_purged', $ids, $mode, $out, array_keys($deleted_forms));
		// F06: one action per deleted entry (the Booking add-on frees the places reserved under its tracking code).
		if (function_exists('do_action') && function_exists('has_action') && has_action('efb_message_deleted')) {
			foreach ($gone as $g) do_action('efb_message_deleted', $g[0], $g[1], $g[2], $g[3]);
		}
		return $out;
	}

	/** Whether emsfb_msg_ has the 1.4 columns (uid, prv_state). Cached per request. */
	public static function schema_ready() {
		static $ready = null;
		if ($ready !== null) return $ready;
		global $wpdb;
		$ready = !empty($wpdb->get_results($wpdb->prepare("SHOW COLUMNS FROM `{$wpdb->prefix}emsfb_msg_` LIKE %s", 'prv_state')));
		return $ready;
	}

	/** Delete with the site's "also delete uploaded files" choice (admin delete paths). */
	public static function delete_entries(array $msg_ids) {
		return self::purge_entries($msg_ids, 'delete', self::setting('prv_files') === '1', false);
	}

	/** Every entry of one form (the form is being deleted). */
	public static function delete_form_entries($form_id) {
		global $wpdb;
		$ids = $wpdb->get_col($wpdb->prepare("SELECT msg_id FROM `{$wpdb->prefix}emsfb_msg_` WHERE form_id = %d", (int) $form_id));
		return self::delete_entries(array_map('intval', (array) $ids));
	}

	/* ------------------------------------------------------------ retention (D) */

	/** Site-time cut-off for "older than N days" (the date columns are written with wp_date()). */
	public static function cutoff($days, $now = null) {
		$t = ($now === null ? time() : (int) $now) - ((int) $days) * 86400;
		return function_exists('wp_date') ? wp_date('Y-m-d H:i:s', $t) : gmdate('Y-m-d H:i:s', $t);
	}

	/**
	 * What the job does: [form_id|null, days, exclude[]] per rule. A form with its own
	 * prv_days (even "0" = never) leaves the global rule.
	 */
	public static function retention_rules($settings = null) {
		$rules = array();
		$own = array();
		foreach (self::form_map() as $fid => $e) {
			if (!is_array($e) || !isset($e['days']) || $e['days'] === '') continue;
			$own[] = (int) $fid;
			if ((int) $e['days'] > 0) $rules[] = array((int) $fid, (int) $e['days'], array());
		}
		$global = (int) self::setting('prv_days', $settings);
		if ($global > 0) $rules[] = array(null, $global, $own);
		return $rules;
	}

	/**
	 * Entries whose last activity (the entry, or its newest reply) is older than the
	 * cut-off. $count = true returns the number instead of ids.
	 */
	public static function retention_query($form_id, $days, array $exclude = array(), $limit = 200, $after_id = 0, $count = false) {
		global $wpdb;
		$msg = $wpdb->prefix . 'emsfb_msg_';
		$rsp = $wpdb->prefix . 'emsfb_rsp_';
		$cut = self::cutoff($days);
		$where = array();
		$args = array();
		if ($form_id !== null) {
			$where[] = 'm.form_id = %d';
			$args[] = (int) $form_id;
		} elseif (!empty($exclude)) {
			$where[] = 'm.form_id NOT IN (' . implode(',', array_fill(0, count($exclude), '%d')) . ')';
			$args = array_merge($args, array_map('intval', $exclude));
		}
		if (self::schema_ready()) $where[] = 'm.prv_state = 0';
		$where[] = 'm.`date` < %s';
		$args[] = $cut;
		$where[] = '(r.d IS NULL OR r.d < %s)';
		$args[] = $cut;
		if (!$count && $after_id > 0) {
			$where[] = 'm.msg_id > %d';
			$args[] = (int) $after_id;
		}
		$from = "FROM `{$msg}` m LEFT JOIN (SELECT msg_id, MAX(`date`) AS d FROM `{$rsp}` GROUP BY msg_id) r ON r.msg_id = m.msg_id WHERE " . implode(' AND ', $where);
		if ($count) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tables from $wpdb->prefix, placeholders built above
			return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) {$from}", $args));
		}
		$args[] = (int) $limit;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tables from $wpdb->prefix, placeholders built above
		return array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT m.msg_id {$from} ORDER BY m.msg_id ASC LIMIT %d", $args)));
	}

	/** How many entries the next run would remove with $days: one form, or every form that follows the global setting. */
	public static function preview_count($days, $form_id = 0) {
		$days = (int) $days;
		if ($days <= 0) return 0;
		if ((int) $form_id > 0) return self::retention_query((int) $form_id, $days, array(), 0, 0, true);
		$own = array();
		foreach (self::form_map() as $fid => $e) if (is_array($e) && isset($e['days']) && $e['days'] !== '') $own[] = (int) $fid;
		return self::retention_query(null, $days, $own, 0, 0, true);
	}

	public static function last_run() {
		$r = function_exists('get_option') ? get_option(self::LAST_RUN_OPTION, null) : null;
		return is_array($r) ? $r : null;
	}

	/**
	 * The daily job (§6.4): every rule, oldest entries first, at most $max_rows entries
	 * and $max_seconds per run; the rest continues in 5 minutes. Also prunes the
	 * email log by the global prv_days.
	 */
	public static function run_retention($max_rows = 2000, $max_seconds = 20) {
		if (!is_numeric($max_rows)) $max_rows = 2000;
		if (!is_numeric($max_seconds)) $max_seconds = 20;
		if (function_exists('get_transient') && get_transient('emsfb_prv_retention_lock')) return self::last_run();
		if (function_exists('set_transient')) set_transient('emsfb_prv_retention_lock', time(), 120);
		$started = microtime(true);
		$sum = array('time' => time(), 'deleted' => 0, 'anonymized' => 0, 'retained' => 0, 'files' => 0, 'more' => false, 'error' => '');
		try {
			$action = self::setting('prv_action');
			$with_files = self::setting('prv_files') === '1';
			$keep_payments = function_exists('apply_filters') ? (bool) apply_filters('efb_privacy_keep_payment_entries', true) : true;
			$done = 0;
			foreach (self::retention_rules() as $rule) {
				list($fid, $days, $exclude) = $rule;
				$after = 0;
				while (true) {
					if ($done >= $max_rows || (microtime(true) - $started) > $max_seconds) { $sum['more'] = true; break 2; }
					$ids = self::retention_query($fid, $days, $exclude, min(200, $max_rows - $done), $after);
					if (empty($ids)) break;
					$after = max($ids);
					$r = self::purge_entries($ids, $action, $with_files, $keep_payments);
					foreach (array('deleted', 'anonymized', 'retained', 'files') as $k) $sum[$k] += $r[$k];
					$done += count($ids);
				}
			}
			$sum['email_log'] = self::prune_email_log((int) self::setting('prv_days'));
			if (method_exists(__CLASS__, 'sweep_nostore_files')) $sum['nostore_files'] = self::sweep_nostore_files();
		} catch (\Throwable $e) {
			$sum['error'] = substr($e->getMessage(), 0, 200);
		}
		if ($sum['more'] && function_exists('wp_next_scheduled') && !wp_next_scheduled(self::CONTINUE_HOOK)) {
			wp_schedule_single_event(time() + 300, self::CONTINUE_HOOK);
		}
		if (function_exists('update_option')) update_option(self::LAST_RUN_OPTION, $sum, false);
		if (function_exists('delete_transient')) delete_transient('emsfb_prv_retention_lock');
		return $sum;
	}

	/** Drop efb_email_log rows (recipient addresses) older than $days. */
	public static function prune_email_log($days) {
		if ((int) $days <= 0 || !function_exists('get_option')) return 0;
		$logs = get_option('efb_email_log', array());
		if (!is_array($logs) || empty($logs)) return 0;
		$cut = self::cutoff($days);
		$keep = array_values(array_filter($logs, function ($r) use ($cut) { return !is_array($r) || !isset($r['date']) || (string) $r['date'] >= $cut; }));
		$removed = count($logs) - count($keep);
		if ($removed > 0) update_option('efb_email_log', $keep, false);
		return $removed;
	}

	public static function ajax_preview() {
		self::admin_guard();
		$days = isset($_POST['days']) ? self::days(wp_unslash($_POST['days'])) : '0';
		$fid = isset($_POST['form_id']) ? absint(wp_unslash($_POST['form_id'])) : 0;
		wp_send_json_success(array('success' => true, 'days' => (int) $days, 'count' => self::preview_count((int) $days, $fid)), 200);
	}

	public static function ajax_run_now() {
		self::admin_guard();
		if (function_exists('delete_transient')) delete_transient('emsfb_prv_retention_lock');
		wp_send_json_success(array('success' => true, 'last_run' => self::run_retention()), 200);
	}

	/* ------------------------------------------------------------ entries that are not stored (C) */

	/** Option: [upload basename => unix time it may be deleted] for forms with prv_nostore. */
	const NOSTORE_FILES_OPTION = 'emsfb_prv_nostore_files';
	const NOSTORE_FILES_MAX = 2000;

	/**
	 * Whether the form keeps no entries (prv_nostore). From the stored rows when given (the
	 * submit handler has them), else from the emsfb_prv_forms map. Never for payment, survey,
	 * register or login forms, whatever the key says: they need the stored row.
	 */
	public static function nostore($form_id, $rows = null) {
		if (is_array($rows) && isset($rows[0])) {
			$r0 = is_object($rows[0]) ? get_object_vars($rows[0]) : $rows[0];
			if (!is_array($r0)) return false;
			$type = isset($r0['type']) ? (string) $r0['type'] : 'form';
			return in_array($type, self::NOSTORE_TYPES, true) && isset($r0['prv_nostore']) && in_array($r0['prv_nostore'], array(1, '1', true, 'true'), true);
		}
		$entry = self::form_entry($form_id);
		return is_array($entry) && !empty($entry['nostore']);
	}

	/**
	 * The uploads of an entry that is not stored: kept for prv_nostore_file_days so the
	 * links in the notification email work, then deleted by the daily job. They leave
	 * the pending ledger, whose sweeper would remove them after 24 hours.
	 */
	public static function ledger_nostore_files($content) {
		$names = array_keys(self::files_in_content(is_string($content) ? $content : '', array()));
		if (empty($names)) return 0;
		$days = (int) self::setting('prv_nostore_file_days');
		$until = time() + max(1, $days) * 86400;
		$ledger = get_option(self::NOSTORE_FILES_OPTION, array());
		if (!is_array($ledger)) $ledger = array();
		foreach ($names as $n) $ledger[$n] = $until;
		if (count($ledger) > self::NOSTORE_FILES_MAX) {
			asort($ledger);
			$ledger = array_slice($ledger, -self::NOSTORE_FILES_MAX, null, true); // the oldest go first
		}
		update_option(self::NOSTORE_FILES_OPTION, $ledger, false);
		if (class_exists('\Emsfb\Upload_Guard')) Upload_Guard::release_pending_uploads($names);
		return count($names);
	}

	/** Daily: delete the not-stored uploads whose time is up. */
	public static function sweep_nostore_files($now = null) {
		$now = $now === null ? time() : (int) $now;
		$ledger = get_option(self::NOSTORE_FILES_OPTION, array());
		if (!is_array($ledger) || empty($ledger)) return 0;
		$deleted = 0;
		foreach ($ledger as $name => $until) {
			if ((int) $until > $now) continue;
			unset($ledger[$name]);
			if (class_exists('\Emsfb\Upload_Guard') && Upload_Guard::delete_unreferenced_upload($name)) $deleted++;
		}
		update_option(self::NOSTORE_FILES_OPTION, $ledger, false);
		return $deleted;
	}

	/* ------------------------------------------------------------ WordPress export / erase, policy (E) */

	const EXPORT_PAGE = 50;

	/** Phrases from text_efb() (the owner's custom texts included), with English fallbacks. */
	private static function t(array $keys) {
		$fn = function_exists('get_efbFunction') ? get_efbFunction() : null;
		$out = ($fn && method_exists($fn, 'text_efb')) ? (array) $fn->text_efb($keys) : array();
		foreach ($keys as $k) if (!isset($out[$k])) $out[$k] = $k;
		return $out;
	}

	public static function register_exporter($exporters) {
		$l = self::t(array('prvExporterName'));
		$exporters['easy-form-builder'] = array('exporter_friendly_name' => $l['prvExporterName'], 'callback' => array(__CLASS__, 'export'));
		return $exporters;
	}

	public static function register_eraser($erasers) {
		$l = self::t(array('prvExporterName'));
		$erasers['easy-form-builder'] = array('eraser_friendly_name' => $l['prvExporterName'], 'callback' => array(__CLASS__, 'erase'));
		return $erasers;
	}

	/** row 0 of a stored form (email_to, prv_id_field), cached for the request. */
	private static function form_settings_row($form_id) {
		static $cache = array();
		$form_id = (int) $form_id;
		if (array_key_exists($form_id, $cache)) return $cache[$form_id];
		global $wpdb;
		$rows = self::decode_content($wpdb->get_var($wpdb->prepare("SELECT form_structer FROM `{$wpdb->prefix}emsfb_form` WHERE form_id = %d", $form_id)));
		return $cache[$form_id] = (is_array($rows) && isset($rows[0]) && is_array($rows[0])) ? $rows[0] : array();
	}

	/**
	 * Whether an entry belongs to this address: the answer of the form's identifying field
	 * (prv_id_field, else email_to, else every email field) equals it. An address that only
	 * appears inside some other answer (a message text) does not count: that would export or
	 * erase someone else's entry.
	 */
	public static function entry_matches_email($rows, $form_row, $email) {
		$email = strtolower(trim((string) $email));
		if ($email === '' || !is_array($rows)) return false;
		$id_field = '';
		if (!empty($form_row['prv_id_field'])) $id_field = (string) $form_row['prv_id_field'];
		elseif (!empty($form_row['email_to'])) $id_field = (string) $form_row['email_to'];
		foreach ($rows as $r) {
			if (!is_array($r) || !isset($r['value']) || !is_string($r['value'])) continue;
			$is_id = $id_field !== '' ? (isset($r['id_']) && (string) $r['id_'] === $id_field) : (isset($r['type']) && $r['type'] === 'email');
			if ($is_id && strtolower(trim($r['value'])) === $email) return true;
		}
		return false;
	}

	/**
	 * One batch of the entries of a person, after $after_id. Candidates: the address
	 * anywhere in the content (LIKE, escaped), or the logged-in sender (uid). Returns
	 * [matching entries (ARRAY_A rows with 'rows' decoded), last candidate id, more].
	 */
	public static function find_entries($email, $after_id = 0, $limit = self::EXPORT_PAGE) {
		global $wpdb;
		$email = trim((string) $email);
		$user = (function_exists('get_user_by') && $email !== '') ? get_user_by('email', $email) : false;
		$uid = $user && isset($user->ID) ? (int) $user->ID : 0;
		$msg = $wpdb->prefix . 'emsfb_msg_';
		$like = '%' . $wpdb->esc_like($email) . '%';
		if (self::schema_ready()) {
			$candidates = (array) $wpdb->get_results($wpdb->prepare('SELECT msg_id, form_id, form_title_x, track, ip, date, content, read_, uid, prv_state FROM %i WHERE msg_id > %d AND (content LIKE %s OR (uid > 0 AND uid = %d)) ORDER BY msg_id ASC LIMIT %d', $msg, (int) $after_id, $like, $uid, (int) $limit), ARRAY_A);
		} else {
			$candidates = (array) $wpdb->get_results($wpdb->prepare('SELECT msg_id, form_id, form_title_x, track, ip, date, content, read_ FROM %i WHERE msg_id > %d AND content LIKE %s ORDER BY msg_id ASC LIMIT %d', $msg, (int) $after_id, $like, (int) $limit), ARRAY_A);
		}
		$found = array();
		$last = (int) $after_id;
		foreach ($candidates as $c) {
			$last = max($last, (int) $c['msg_id']);
			$rows = self::decode_content($c['content']);
			$by_uid = $uid > 0 && isset($c['uid']) && (int) $c['uid'] === $uid;
			if ($by_uid || self::entry_matches_email($rows, self::form_settings_row($c['form_id']), $email)) {
				$c['rows'] = is_array($rows) ? $rows : array();
				$found[] = $c;
			}
		}
		return array($found, $last, count($candidates) >= $limit);
	}

	/** Cursor of a paged export / erasure: WordPress gives page numbers, deletion moves rows. */
	private static function cursor($email, $op, $page, $value = null) {
		$key = 'efb_prv_cur_' . md5(strtolower(trim((string) $email)) . '|' . $op);
		if ($value !== null) { set_transient($key, (int) $value, HOUR_IN_SECONDS); return (int) $value; }
		if ((int) $page <= 1) { delete_transient($key); return 0; }
		return (int) get_transient($key);
	}

	/** A stored value as a person reads it: tokens decoded, multi-values joined, files as links. */
	public static function readable_value(array $r, array $l) {
		$type = isset($r['type']) ? (string) $r['type'] : '';
		$v = isset($r['value']) ? $r['value'] : '';
		if ($v === self::REDACTED) return $l['prvRedacted'];
		// QA r20 M1: the paid amount and its currency (Persia Pay and the framework's rows have no "value").
		if ($type === 'payment' && class_exists('\\Emsfb\\Payment_Row') && ($pay = Payment_Row::plain($r)) !== '') return $pay;
		if ($type === 'maps' && is_array($v)) {
			$out = array();
			foreach ($v as $p) if (is_array($p)) $out[] = trim(implode(', ', array_filter(array(isset($p['lat']) ? $p['lat'] : '', isset($p['lng']) ? $p['lng'] : '', isset($p['address']) ? $p['address'] : ''), 'strlen')));
			return implode('; ', $out);
		}
		if ($type === 'esign') return '[' . $l['esign'] . ']' . (isset($r['sig_mode'], $r['sig_text']) && $r['sig_mode'] === 'type' && is_string($r['sig_text']) && $r['sig_text'] !== '' ? ' ' . str_replace('@efb@dq#', '"', $r['sig_text']) : ''); // F10-E: the typed name is personal data
		if ($v === '@file@' || (isset($r['url']) && is_string($r['url']) && $r['url'] !== '' && in_array($type, array('file', 'dadfile', 'allformat', 'audio_recorder', 'video_recorder', 'screen_recorder', 'image', 'media', 'document'), true))) {
			$u = isset($r['url']) && is_string($r['url']) ? $r['url'] : '';
			// F07: a private file is exported as a signed, expiring link (never its blocked address).
			if ($u !== '' && class_exists('\\Emsfb\\Uploads')) $u = Uploads::display_url($u, 'export');
			$fnm = isset($r['fnm']) && is_string($r['fnm']) && $r['fnm'] !== '' ? $r['fnm'] . ' — ' : '';
			return $fnm . $u;
		}
		if (is_array($v)) $v = wp_json_encode($v);
		$v = str_replace(array('@efb@dq#', '@efb@sq#', '@efb@vq#', '@efb@nq#', '@n#'), array('"', "'", '`', "\n", "\n"), (string) $v);
		$v = rtrim(str_replace('@efb!', ', ', $v), ', ');
		if (isset($r['qty']) && $r['qty'] !== '') $v .= ' (' . $r['qty'] . ')';
		return $v;
	}

	/** WordPress exporter: one item per entry (form, code, date, IP, every answer, replies), then the e-mail log. */
	public static function export($email, $page = 1) {
		global $wpdb;
		$l = self::t(array('prvGroupLabel', 'prvRedacted', 'prvEmailLog', 'prvLogTo', 'prvLogSubject', 'form', 'trackNo', 'ddate', 'ip', 'esign', 'reply', 'guest', 'spprt', 'by'));
		$after = self::cursor($email, 'export', $page);
		list($entries, $last, $more) = self::find_entries($email, $after);
		self::cursor($email, 'export', $page, $last);
		$items = array();
		foreach ($entries as $e) {
			$data = array(
				array('name' => $l['form'], 'value' => (string) $e['form_title_x']),
				array('name' => $l['trackNo'], 'value' => (string) $e['track']),
				array('name' => $l['ddate'], 'value' => (string) $e['date']),
			);
			if (!empty($e['ip'])) $data[] = array('name' => $l['ip'], 'value' => (string) $e['ip']);
			foreach ($e['rows'] as $r) {
				if (!is_array($r) || !isset($r['type']) || $r['type'] === 'w_link') continue;
				$name = isset($r['name']) && $r['name'] !== '' ? (string) $r['name'] : (isset($r['id_']) ? (string) $r['id_'] : '');
				$name = str_replace('@efb@dq#', '"', $name);
				// F09: a repeater row's answer names its row, as the CSV does ("Name #2").
				if (isset($r['rg'], $r['ri']) && is_numeric($r['ri'])) $name .= ' #' . ((int) $r['ri'] + 1);
				$val = self::readable_value($r, $l);
				if ($r['type'] === 'payment' && !empty($r['paymentIntent'])) $val .= ' (' . $r['paymentIntent'] . ')';
				$data[] = array('name' => $name, 'value' => $val);
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			$replies = (array) $wpdb->get_results($wpdb->prepare("SELECT content, date, rsp_by FROM `{$wpdb->prefix}emsfb_rsp_` WHERE msg_id = %d ORDER BY rsp_id ASC", (int) $e['msg_id']), ARRAY_A);
			foreach ($replies as $i => $rp) {
				$texts = array();
				foreach ((array) self::decode_content($rp['content']) as $r) {
					if (is_array($r) && (!isset($r['type']) || !in_array($r['type'], array('closed', 'opened'), true))) $texts[] = self::readable_value($r, $l);
				}
				$by_user = (int) $rp['rsp_by'] > 0 && function_exists('get_user_by') ? get_user_by('id', (int) $rp['rsp_by']) : false;
				// A deleted user (get_user_by() false) must not break the export.
				$by = (int) $rp['rsp_by'] > 0 ? ($by_user && isset($by_user->display_name) ? $by_user->display_name : $l['by'] . ' #' . (int) $rp['rsp_by']) : ((int) $rp['rsp_by'] === -1 ? $l['spprt'] : $l['guest']);
				$data[] = array('name' => $l['reply'] . ' ' . ($i + 1), 'value' => $rp['date'] . ' — ' . $by . ': ' . implode(' ', array_filter($texts, 'strlen')));
			}
			$items[] = array('group_id' => 'efb-entries', 'group_label' => $l['prvGroupLabel'], 'item_id' => 'efb-entry-' . (int) $e['msg_id'], 'data' => $data);
		}
		if ((int) $page <= 1) {
			$logs = get_option('efb_email_log', array());
			foreach ((array) $logs as $i => $row) {
				if (!is_array($row) || !isset($row['to']) || stripos((string) $row['to'], trim((string) $email)) === false) continue;
				$items[] = array('group_id' => 'efb-email-log', 'group_label' => $l['prvEmailLog'], 'item_id' => 'efb-email-log-' . $i, 'data' => array(
					array('name' => $l['ddate'], 'value' => isset($row['date']) ? (string) $row['date'] : ''),
					array('name' => $l['prvLogTo'], 'value' => (string) $row['to']),
					array('name' => $l['prvLogSubject'], 'value' => isset($row['subject']) ? (string) $row['subject'] : ''),
				));
			}
		}
		return array('data' => $items, 'done' => !$more);
	}

	/**
	 * WordPress eraser: the person's entries are deleted or anonymized (prv_erase_mode); a
	 * payment entry is anonymized and kept for financial records (filter
	 * efb_privacy_keep_payment_entries). E-mail log rows to the address are removed.
	 */
	public static function erase($email, $page = 1) {
		$l = self::t(array('prvRetainedPay'));
		$after = self::cursor($email, 'erase', $page);
		list($entries, $last, $more) = self::find_entries($email, $after);
		self::cursor($email, 'erase', $page, $last);
		$mode = self::setting('prv_erase_mode');
		$keep = function_exists('apply_filters') ? (bool) apply_filters('efb_privacy_keep_payment_entries', true) : true;
		$ids = array();
		$payments = 0;
		foreach ($entries as $e) {
			if (isset($e['prv_state']) && (string) $e['prv_state'] === '1') continue;
			$ids[] = (int) $e['msg_id'];
			if ($keep && self::is_payment_entry($e['rows'], $e['read_'])) $payments++;
		}
		$r = self::purge_entries($ids, $mode, true, $keep);
		$removed = ($r['deleted'] + $r['anonymized']) > 0;
		$messages = array();
		$retained = $r['retained'] > 0 || ($mode === 'anon' && $payments > 0);
		if ($payments > 0) $messages[] = sprintf(method_exists('\\efbFunction', 'n_efb') ? \efbFunction::n_efb('prvRetainedPay', $payments, $l['prvRetainedPay']) : $l['prvRetainedPay'], number_format_i18n_efb($payments));
		if ((int) $page <= 1) {
			$logs = get_option('efb_email_log', array());
			if (is_array($logs) && !empty($logs)) {
				$keep_logs = array_values(array_filter($logs, function ($row) use ($email) { return !is_array($row) || !isset($row['to']) || stripos((string) $row['to'], trim((string) $email)) === false; }));
				if (count($keep_logs) !== count($logs)) { update_option('efb_email_log', $keep_logs, false); $removed = true; }
			}
		}
		return array('items_removed' => $removed, 'items_retained' => $retained, 'messages' => $messages, 'done' => !$more);
	}

	/**
	 * Suggested text for the site's privacy policy (Settings > Privacy > Policy guide),
	 * built from the real settings. The owner edits it before use.
	 */
	public static function policy_text() {
		if (!function_exists('wp_add_privacy_policy_content')) return;
		wp_add_privacy_policy_content(__('Easy Form Builder', 'easy-form-builder'), self::policy_html());
	}

	public static function policy_html($settings = null) {
		$l = self::t(array('prvPolicyIntro', 'prvPolicyStored', 'prvPolicyIp', 'prvPolicyIpAnon', 'prvPolicyNoIp', 'prvPolicyRetention', 'prvPolicyForever', 'prvPolicyShare', 'prvPolicyCaptcha', 'prvPolicyRights'));
		if ($settings === null && function_exists('get_setting_Emsfb')) $settings = get_setting_Emsfb('decoded');
		$s = is_object($settings) ? $settings : (object) (array) $settings;
		$p = array($l['prvPolicyIntro'], $l['prvPolicyStored']);
		$mode = self::setting('prv_ip_mode', $s);
		$p[] = $mode === 'none' ? $l['prvPolicyNoIp'] : ($mode === 'anon' ? $l['prvPolicyIpAnon'] : $l['prvPolicyIp']);
		$days = (int) self::setting('prv_days', $s);
		$p[] = $days > 0 ? sprintf($l['prvPolicyRetention'], number_format_i18n_efb($days)) : $l['prvPolicyForever'];
		$services = array();
		foreach (array('AdnTLG' => 'Telegram', 'AdnGoS' => 'Google Sheets', 'AdnWHS' => 'Webhook', 'AdnSS' => 'SMS') as $code => $name) {
			if (isset($s->$code) && (int) $s->$code === 1) $services[] = $name;
		}
		$p[] = sprintf($l['prvPolicyShare'], $services ? implode(', ', $services) : '—');
		if (isset($s->siteKey) && is_string($s->siteKey) && strlen(trim($s->siteKey)) > 5) $p[] = $l['prvPolicyCaptcha'];
		$p[] = $l['prvPolicyRights'];
		$html = '';
		foreach ($p as $para) $html .= '<p>' . esc_html(html_entity_decode((string) $para, ENT_QUOTES, 'UTF-8')) . '</p>';
		return function_exists('wp_kses_post') ? wp_kses_post($html) : $html;
	}
}

/** number_format_i18n() when WordPress is loaded, else a plain number. */
function number_format_i18n_efb($n) {
	return function_exists('number_format_i18n') ? number_format_i18n($n) : (string) $n;
}
