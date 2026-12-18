<?php
/**
 * R6 G2-4: the service refused the site's keys (a site key and a secret key that do not belong together, a missing or
 * wrong secret). Spam::verify_captcha() calls check(): the refusal stays and becomes 'config'; the owner is told
 * (option emsfb_cpv_alert_<id> {at, codes}, never a key; a notice in wp-admin; the warning in Settings › Captchas),
 * the visitor reads a neutral sentence (Spam::captcha_message()). The alert goes on the next successful check of that
 * service, or when its keys are saved again (Admin::save(), on_settings_save()).
 */

namespace Emsfb\Captcha;

if (!defined('ABSPATH')) {
	exit;
}

class Alert {

	/** The services' codes for keys that cannot work (siteverify answers; Friendly Captcha's add-on answers 'config' itself). */
	const CODES = array('invalid-input-secret', 'missing-input-secret', 'sitekey-secret-mismatch', 'invalid-keys', 'invalid-sitekey', 'missing-input-sitekey',
		'not-using-dummy-secret', 'not-using-dummy-passcode'); // R7 C3: a test site key with a real secret (or the reverse)

	/** R7 C3: this request recorded (or found) the owner's alert, so the visitor may be told the owner can see it. */
	public static $told = false;

	public static function option($id) {
		return 'emsfb_cpv_alert_' . preg_replace('/[^a-z0-9_]/', '', (string) $id);
	}

	/** A result of Registry::verify(): a key error becomes 'config' and is recorded; a success clears its service's alert. */
	public static function check(array $r, $id) {
		self::$told = false;
		if (!Registry::valid_id($id) || !function_exists('get_option')) return $r;
		if (!empty($r['ok'])) { self::clear($id); return $r; }
		$codes = isset($r['codes']) && is_array($r['codes']) ? array_values(array_filter($r['codes'], 'is_string')) : array();
		// 'config' from the provider's own answer (not "no keys": effective_for() never picks a provider without them).
		if (!array_intersect($codes, self::CODES) && ($r['code'] ?? '') !== 'config') return $r;
		$r['code'] = 'config';
		$codes = array_slice(array_map(function ($c) { return substr(preg_replace('/[^A-Za-z0-9_\-]/', '', $c), 0, 40); }, $codes), 0, 5);
		$old = get_option(self::option($id), null);
		// One write an hour at most while bots or visitors keep hitting the same refusal.
		if (!is_array($old) || ($old['codes'] ?? null) !== $codes || time() - (int) ($old['at'] ?? 0) > 3600) update_option(self::option($id), array('at' => time(), 'codes' => $codes), true);
		self::$told = is_array(get_option(self::option($id), null));
		return $r;
	}

	public static function get($id) {
		$a = function_exists('get_option') ? get_option(self::option($id), null) : null;
		return is_array($a) && isset($a['at']) ? array('at' => (int) $a['at'], 'codes' => isset($a['codes']) && is_array($a['codes']) ? array_values($a['codes']) : array()) : null;
	}

	public static function clear($id) {
		if (function_exists('get_option') && get_option(self::option($id), null) !== null) delete_option(self::option($id));
	}

	/** The settings save of the main window: a Google mode whose site key or secret key changed starts again without its alert. */
	public static function on_settings_save($m, $ac) {
		if (!is_array($m)) return;
		foreach (Google::KEYS as $id => $keys) {
			foreach ($keys as $k) {
				$was = is_object($ac) && isset($ac->$k) && is_scalar($ac->$k) ? (string) $ac->$k : '';
				if (array_key_exists($k, $m) && is_scalar($m[$k]) && (string) $m[$k] !== $was) { self::clear($id); break; }
			}
		}
	}

	/** The service's name, when, the codes and where to fix them (the card's warning and the notice say the same). */
	public static function text($label, array $a) {
		$when = function_exists('wp_date') ? wp_date((string) get_option('date_format', 'Y-m-d') . ' ' . (string) get_option('time_format', 'H:i'), $a['at']) : gmdate('Y-m-d H:i', $a['at']);
		// The name and the date isolated (FSI … PDI): a Latin name or a localised date keeps its order in a right-to-left sentence.
		return sprintf(self::t('cpKeysRefused', '%1$s refused this site\'s keys on %2$s, so forms that use it cannot be sent. Copy the site key and the secret key of the same site from the service\'s dashboard and save them again.'), "\u{2068}" . $label . "\u{2069}", "\u{2068}" . $when . "\u{2069}");
	}

	/** admin_notices: every service with an alert, for those who can fix it. */
	public static function notice() {
		if (!function_exists('current_user_can') || !current_user_can('manage_options')) return;
		foreach (Registry::all() as $id => $p) {
			$a = self::get($id);
			if (!$a) continue;
			$url = $p->addon_key() !== null ? admin_url('admin.php?page=Emsfb_captcha&provider=' . rawurlencode($id)) : admin_url('admin.php?page=Emsfb&state=setting&tab=captchas');
			$codes = implode(' ', array_map(function ($c) { return '<code>' . esc_html($c) . '</code>'; }, $a['codes']));
			echo '<div class="notice notice-error efb-notice efb-cp-alert" data-provider="' . esc_attr($id) . '"><p><strong>Easy Form Builder:</strong> <span dir="auto" style="unicode-bidi:plaintext">' . esc_html(self::text($p->label(), $a)) . '</span> ' . $codes // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each code escaped above
				. ' <a href="' . esc_url($url) . '">' . esc_html(self::t('cpFixKeys', 'Check the keys')) . '</a></p></div>';
		}
	}

	/** The visitor's sentence: nothing to tick or solve again; the owner is named only when the alert is really there (R7 C3). */
	public static function visitor_text() {
		return self::t('cpUnavailable', 'The security check is not working on this site right now, so the form cannot be sent. Please try again later.')
			. (self::$told ? ' ' . self::t('cpOwnerSees', 'The site owner can see this problem in their dashboard.') : '');
	}

	private static function t($k, $fb) {
		$fn = function_exists('get_efbFunction') ? get_efbFunction() : null;
		$r = $fn && method_exists($fn, 'text_efb') ? $fn->text_efb(array($k)) : array();
		return is_array($r) && !empty($r[$k]) && is_string($r[$k]) ? html_entity_decode($r[$k], ENT_QUOTES, 'UTF-8') : $fb;
	}
}
