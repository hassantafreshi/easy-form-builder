<?php
/**
 * QA g3 (plan downgrade): published forms that use a feature this site cannot run now never stop visitors without the
 * owner knowing why.
 *
 * The features: an e-mail code (F02, Free Plus) and an SMS code (F02, Pro) when the plan is below theirs, and the access
 * list (F22, Pro, add-on AdnACL) when the plan is below Pro or its add-on is off. Visitors stay refused (fail closed:
 * the owner's protection is never dropped silently); what changes is that the owner is told:
 *  - an admin notice on the plugin's screens (through the notice manager): "Visitors cannot send N of your published
 *    forms", per feature its cause (the plan, or the add-on), links to the forms, to the plans or to Add-ons; dismissible
 *    per set of forms (user meta efb_unavail_notice_dismissed = the set's signature: it comes back when the set changes);
 *  - on the public page, above such a form, an "Admins only" hint for users who can manage the site (do_shortcode_tag);
 *    a visitor gets nothing extra.
 * The builder and Settings › Verification give the same cause in place (verify-builder-efb.js, verify-settings-efb.js,
 * form-access-builder-efb.js).
 *
 * @package Emsfb
 */

namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class Unavailable_Features {

	const META = 'efb_unavail_notice_dismissed';
	const NONCE = 'efb_unavail';
	const AJAX = 'efb_unavail_dismiss';
	/** Form links per feature in the notice; the rest is "+N". */
	const MAX_LINKS = 10;

	/** @var array|null the scan of this request */
	private static $scan = null;

	public static function register() {
		if (!function_exists('add_action')) return;
		if (function_exists('is_admin') && is_admin() && !class_exists('\\Emsfb\\Notices') && is_readable(__DIR__ . '/class-Emsfb-notices.php')) require_once __DIR__ . '/class-Emsfb-notices.php';
		if (class_exists('\\Emsfb\\Notices')) Notices::add('unavailable_features', array('render' => array(__CLASS__, 'render'), 'priority' => 70, 'severity' => 'warning', 'screens' => 'efb'));
		add_action('wp_ajax_' . self::AJAX, array(__CLASS__, 'ajax_dismiss'));
		add_filter('do_shortcode_tag', array(__CLASS__, 'shortcode_hint'), 10, 3);
	}

	/** Tests. */
	public static function reset() {
		self::$scan = null;
	}

	/** One phrase as plain text (the phrase system gives it HTML-escaped; every output here escapes again). */
	public static function t($k) {
		static $defaults = array(
			'unavFeatVerifyEmail' => 'E-mail verification codes',
			'unavFeatVerifySms'   => 'SMS verification codes',
			'unavFeatAcl'         => 'Access list',
			'unavFeatVerifyEmailIn' => 'e-mail verification codes',
			'unavFeatVerifySmsIn'   => 'SMS verification codes',
			'unavFeatAclIn'         => 'the access list',
			'unavTitle'           => '%s of your published forms use a feature this site cannot run now.',
			'unavNeedsPlan'       => '%1$s: only on the %2$s plan, and this site is on a lower plan.',
			'unavNeedsAddon'      => '%s: its add-on is off.',
			'unavEffBlocked'      => 'Visitors cannot send these forms:',
			'unavEffFilled'       => 'Visitors who fill in that field cannot send these forms (with the field left empty they can):',
			'unavEffClosed'       => 'These forms stay closed to visitors:',
			'unavKept'            => 'The forms and their settings are kept. Visitors see a short message instead of the feature.',
			'unavHint'            => 'Admins only: this form uses %s, which this site cannot run now, so visitors cannot send it.',
			'unavHintFilled'      => 'Admins only: this form uses %s, which this site cannot run now, so visitors who fill in that field cannot send it.',
			'unavHintClosed'      => 'Admins only: this form uses %s, which this site cannot run now, so it stays closed to visitors.',
			'freePlus'            => 'Free Plus',
			'pro'                 => 'Pro',
			'unavSeePlans'        => 'See the plans',
			'addons'              => 'Add-ons',
		);
		$fn = function_exists('get_efbFunction') ? get_efbFunction() : null;
		$got = ($fn && method_exists($fn, 'text_efb')) ? (array) $fn->text_efb(array($k)) : array();
		$s = isset($got[$k]) && is_string($got[$k]) && $got[$k] !== '' ? $got[$k] : (isset($defaults[$k]) ? $defaults[$k] : $k);
		return html_entity_decode($s, ENT_QUOTES, 'UTF-8');
	}

	private static function e($s) {
		return function_exists('esc_html') ? esc_html($s) : htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
	}

	private static function plan_at_least($need) {
		if (function_exists('efb_plan_at_least_efb')) return (bool) efb_plan_at_least_efb($need);
		if (class_exists('\\Emsfb\\Builder_Api')) return (bool) Builder_Api::plan_at_least($need);
		return true;
	}

	/**
	 * What of one form cannot run now: [{feature: verify_email | verify_sms | access_list, reason: plan | addon,
	 * need: free_plus | pro, effect: blocked | filled | closed}]. Only causes the owner cannot see on the form itself
	 * (the plan, an add-on that is off); a channel that is not set up yet is told by the builder and the save warning
	 * as before. Round 2, effect (what visitors meet, so the notice says "cannot send" only when it is true): blocked =
	 * no visitor can send the form (a field the plan does not draw, an "always" code, a required field); filled = only
	 * a visitor who fills in that optional field cannot (an empty one is not asked); closed = the access list keeps the
	 * form closed.
	 */
	public static function form_issues($rows) {
		$out = array();
		if (!is_array($rows) || !isset($rows[0]) || !is_array($rows[0])) return $out;
		$type = isset($rows[0]['type']) ? (string) $rows[0]['type'] : '';
		if (class_exists('\\Emsfb\\Verification') && !in_array($type, array('register', 'login'), true)) {
			$seen = array();
			foreach (Verification::form_fields($rows) as $fid_ => $spec) {
				if (empty($spec['otp'])) continue;
				$st = Verification::channel_state($spec['channel']);
				if ($st['ready'] || $st['reason'] !== 'plan') continue;
				$effect = self::verify_effect($rows, (string) $fid_, $spec);
				if (isset($seen[$spec['channel']])) {
					// One line per channel: the strongest effect of its fields.
					if ($effect === 'blocked') $out[$seen[$spec['channel']]]['effect'] = 'blocked';
					continue;
				}
				$seen[$spec['channel']] = count($out);
				$out[] = array('feature' => 'verify_' . $spec['channel'], 'reason' => 'plan', 'need' => Verification::plan_need($spec['channel']), 'effect' => $effect);
			}
		}
		$lock = isset($rows[0]['acc_lock']) && is_string($rows[0]['acc_lock']) ? $rows[0]['acc_lock'] : '';
		if ($lock === 'acl' && class_exists('\\Emsfb\\Form_Access') && !isset(Form_Access::providers()['acl'])) {
			$out[] = array('feature' => 'access_list', 'reason' => self::plan_at_least('pro') ? 'addon' : 'plan', 'need' => 'pro', 'effect' => 'closed');
		}
		return $out;
	}

	/** Round 2: blocked or filled for a verification field (see form_issues()); Verification::validate_submission() is the rule. */
	private static function verify_effect($rows, $id, array $spec) {
		$f = null;
		foreach ($rows as $i => $r) { if ($i > 0 && is_array($r) && isset($r['id_']) && (string) $r['id_'] === $id) { $f = $r; break; } }
		if (!is_array($f)) return 'blocked';
		if ($spec['when'] === 'always' || !Verification::plan_draws_field($f) || (isset($f['required']) && Verification::on($f['required']))) return 'blocked';
		return 'filled';
	}

	/**
	 * The published forms per feature and cause: [{feature, reason, need, forms: {id: name}}] (in the order verify_email,
	 * verify_sms, access_list). $forms (tests): {id: {name, rows}}; else every form of the site but the drafts.
	 */
	public static function scan($forms = null) {
		if ($forms === null && self::$scan !== null) return self::$scan;
		$list = $forms === null ? self::load_forms() : $forms;
		$groups = array();
		foreach ((array) $list as $id => $f) {
			$rows = isset($f['rows']) ? $f['rows'] : null;
			foreach (self::form_issues($rows) as $i) {
				$k = $i['feature'] . ':' . $i['reason'] . ':' . $i['effect'];
				if (!isset($groups[$k])) $groups[$k] = array_merge($i, array('forms' => array()));
				$groups[$k]['forms'][(int) $id] = isset($f['name']) ? (string) $f['name'] : '';
			}
		}
		$order = array('verify_email' => 0, 'verify_sms' => 1, 'access_list' => 2);
		$eff = array('blocked' => 0, 'filled' => 1, 'closed' => 2);
		uasort($groups, function ($a, $b) use ($order, $eff) { return ($order[$a['feature']] - $order[$b['feature']]) ?: ($eff[$a['effect']] - $eff[$b['effect']]); });
		$out = array_values($groups);
		if ($forms === null) self::$scan = $out;
		return $out;
	}

	/** Every form but the drafts: {id: {name, rows}}. Reads only forms that can hold such a key. */
	private static function load_forms() {
		global $wpdb;
		if (!is_object($wpdb)) return array();
		$t = $wpdb->prefix . 'emsfb_form';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table, from $wpdb->prefix
		$rows = $wpdb->get_results("SELECT form_id, form_name, form_structer FROM `{$t}` WHERE form_structer LIKE '%otp%' OR form_structer LIKE '%acc_lock%'");
		$out = array();
		foreach ((array) $rows as $r) {
			$id = (int) $r->form_id;
			if (class_exists('\\Emsfb\\Form_Status') && Form_Status::is_draft($id)) continue;
			$out[$id] = array('name' => (string) $r->form_name, 'rows' => self::decode($r->form_structer));
		}
		return $out;
	}

	private static function decode($raw) {
		if (function_exists('emsfb_json_decode_efb') && function_exists('emsfb_json_normalize_efb')) return emsfb_json_decode_efb(emsfb_json_normalize_efb($raw), true);
		$j = json_decode(str_replace('\\"', '"', (string) $raw), true);
		return is_array($j) ? $j : null;
	}

	/** The rows of one form (the public hint). */
	private static function form_rows($fid) {
		global $wpdb;
		if (!is_object($wpdb) || $fid < 1) return null;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table, from $wpdb->prefix
		$raw = $wpdb->get_var($wpdb->prepare("SELECT form_structer FROM `{$wpdb->prefix}emsfb_form` WHERE form_id = %d", $fid));
		return $raw ? self::decode($raw) : null;
	}

	/** What the dismissal remembers: the set of forms per feature and cause. */
	public static function signature(array $scan) {
		$s = array();
		foreach ($scan as $g) $s[] = array($g['feature'], $g['reason'], array_keys($g['forms'])); // the effect is left out: a dismissal holds for the same forms
		return md5(function_exists('wp_json_encode') ? wp_json_encode($s) : json_encode($s));
	}

	private static function feature_name($f) {
		return self::t($f === 'verify_email' ? 'unavFeatVerifyEmail' : ($f === 'verify_sms' ? 'unavFeatVerifySms' : 'unavFeatAcl'));
	}

	/** QA round 3: the name inside a sentence ("this form uses e-mail verification codes"), not at its start. */
	private static function feature_name_in($f) {
		return self::t($f === 'verify_email' ? 'unavFeatVerifyEmailIn' : ($f === 'verify_sms' ? 'unavFeatVerifySmsIn' : 'unavFeatAclIn'));
	}

	/** Round 2: the plan's name as the rest of the admin writes it (the plan chooser's phrases freePlus / pro). */
	private static function plan_name($need) {
		return self::t($need === 'free_plus' ? 'freePlus' : 'pro');
	}

	private static function effect_key($effect) {
		return $effect === 'filled' ? 'unavEffFilled' : ($effect === 'closed' ? 'unavEffClosed' : 'unavEffBlocked');
	}

	private static function url($path) {
		return function_exists('admin_url') ? admin_url($path) : '/wp-admin/' . $path;
	}

	private static function local_number($n) {
		$s = function_exists('number_format_i18n') ? number_format_i18n($n) : (string) $n;
		$l = function_exists('get_user_locale') ? get_user_locale() : (function_exists('get_locale') ? get_locale() : '');
		if (preg_match('/^(fa|ps|ckb)/', (string) $l)) $s = strtr($s, array('0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹'));
		return $s;
	}

	/**
	 * QA round 3: a number in the digits of the sentence it goes into. On fa_IR a sentence not translated yet (English)
	 * began with a Persian digit ("۸ of your published forms…"); Latin digits there, the locale's digits in a sentence
	 * written in Arabic script.
	 */
	public static function number_in($n, $sentence) {
		$s = self::local_number($n);
		if (preg_match('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', (string) $sentence)) return $s;
		return strtr($s, array('۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٬' => ',', '٫' => '.'));
	}

	/** The admin notice ('' when nothing is missing). */
	public static function notice_html(array $scan) {
		if (!$scan) return '';
		$ids = array();
		foreach ($scan as $g) foreach ($g['forms'] as $id => $n) $ids[$id] = true;
		$esc_url = function ($u) { return function_exists('esc_url') ? esc_url($u) : htmlspecialchars($u, ENT_QUOTES, 'UTF-8'); };
		$attr = function ($s) { return function_exists('esc_attr') ? esc_attr($s) : htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
		$h = '<div class="efb notice notice-warning is-dismissible efb-unavail-notice" id="efbUnavailNotice" data-nonce="' . $attr(function_exists('wp_create_nonce') ? wp_create_nonce(self::NONCE) : '') . '" role="region" aria-labelledby="efbUnavailTitle">'
			. '<p style="unicode-bidi:plaintext"><strong id="efbUnavailTitle">' . self::e(str_replace('%s', self::number_in(count($ids), $tl = (method_exists('\\efbFunction', 'n_efb') ? html_entity_decode(\efbFunction::n_efb('unavTitle', count($ids), self::e(self::t('unavTitle'))), ENT_QUOTES, 'UTF-8') : self::t('unavTitle'))), $tl)) . '</strong></p>'
			. '<ul style="list-style:disc;padding-inline-start:20px;margin-top:0">';
		foreach ($scan as $g) {
			$name = '<bdi>' . self::e(self::feature_name($g['feature'])) . '</bdi>';
			// The phrase is escaped first, then the names go in isolated (a translated sentence around an English name).
			$line = $g['reason'] === 'plan'
				? str_replace(array('%1$s', '%2$s'), array($name, '<bdi>' . self::e(self::plan_name($g['need'])) . '</bdi>'), self::e(self::t('unavNeedsPlan')))
				: str_replace('%s', $name, self::e(self::t('unavNeedsAddon')));
			$line .= ' ' . self::e(self::t(self::effect_key($g['effect'])));
			$links = array();
			$forms = $g['forms'];
			krsort($forms); // the newest first; a long list ends with "+N" (the forms list has them all)
			$more = max(0, count($forms) - self::MAX_LINKS);
			foreach (array_slice($forms, 0, self::MAX_LINKS, true) as $id => $n) {
				$label = $n !== '' ? $n : '#' . $id;
				$links[] = '<a href="' . $esc_url(self::url('admin.php?page=Emsfb&state=edit-form&id=' . (int) $id)) . '" data-form-id="' . (int) $id . '"><bdi>' . self::e($label) . '</bdi></a>';
			}
			if ($more) $links[] = '<a href="' . $esc_url(self::url('admin.php?page=Emsfb')) . '" class="efb-unavail-more">+' . self::e(self::number_in($more, self::t(self::effect_key($g['effect'])))) . '</a>';
			$h .= '<li data-feature="' . $attr($g['feature']) . '" data-reason="' . $attr($g['reason']) . '" style="unicode-bidi:plaintext;margin-bottom:6px">' . $line . ' ' . implode(', ', $links);
			if ($g['reason'] === 'plan') {
				$h .= ' · <a class="efb-unavail-upgrade" href="' . $esc_url(self::url('admin.php?page=Emsfb_addon')) . '">' . self::e(self::t('unavSeePlans')) . '</a>';
			} else {
				$h .= ' · <a class="efb-unavail-addons" href="' . $esc_url(self::url('admin.php?page=Emsfb_addon')) . '">' . self::e(self::t('addons')) . '</a>';
			}
			$h .= '</li>';
		}
		$h .= '</ul><p style="unicode-bidi:plaintext;margin-top:0">' . self::e(self::t('unavKept')) . '</p></div>';
		$h .= '<script>(function(){var n=document.getElementById("efbUnavailNotice");if(!n||!window.fetch)return;n.addEventListener("click",function(e){if(!e.target.classList.contains("notice-dismiss"))return;var b=new FormData();b.append("action","' . self::AJAX . '");b.append("nonce",n.getAttribute("data-nonce"));fetch(window.ajaxurl||"' . $esc_url(self::url('admin-ajax.php')) . '",{method:"POST",credentials:"same-origin",body:b});});})();</script>';
		return $h;
	}

	/** admin_notices (through Notices) on the plugin's screens, for users who can manage the site. $forms: tests. */
	public static function render($forms = null) {
		if (!function_exists('current_user_can') || !current_user_can('manage_options')) return;
		$scan = self::scan($forms);
		if (!$scan) return;
		$uid = function_exists('get_current_user_id') ? get_current_user_id() : 0;
		if (function_exists('get_user_meta') && get_user_meta($uid, self::META, true) === self::signature($scan)) return;
		echo self::notice_html($scan); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in notice_html()
	}

	public static function ajax_dismiss() {
		if (!function_exists('check_ajax_referer') || !check_ajax_referer(self::NONCE, 'nonce', false) || !current_user_can('manage_options')) wp_send_json_error(array(), 403);
		update_user_meta(get_current_user_id(), self::META, self::signature(self::scan()));
		wp_send_json_success(array());
	}

	/** The admin-only hint above a form on the public page ('' for visitors, or when the form is fine). */
	public static function hint_html($fid, $rows) {
		if (!function_exists('current_user_can') || !current_user_can('manage_options')) return '';
		$issues = self::form_issues($rows);
		if (!$issues) return '';
		$names = array();
		foreach ($issues as $i) $names[] = self::feature_name_in($i['feature']);
		$plan = false;
		$effects = array();
		foreach ($issues as $i) { if ($i['reason'] === 'plan') $plan = true; $effects[$i['effect']] = true; }
		$link = $plan ? self::t('unavSeePlans') : self::t('addons');
		// Round 2: what visitors meet, the strongest first (the access list keeps the form closed; a code that is asked of
		// every visitor stops every send; else only a visitor who fills in that field).
		$hk = isset($effects['closed']) ? 'unavHintClosed' : (isset($effects['blocked']) ? 'unavHint' : 'unavHintFilled');
		return '<div class="efb efb-unavail-admin" role="note" dir="auto" data-form-id="' . (int) $fid . '" style="margin:0 0 12px;padding:10px 14px;border:1px dashed #b32d2e;border-radius:8px;background:#fcf0f1;color:#5c1a1b;font-size:14px;line-height:1.5;overflow-wrap:anywhere">'
			. self::e(str_replace('%s', implode(', ', $names), self::t($hk)))
			. ' <a href="' . (function_exists('esc_url') ? esc_url(self::url('admin.php?page=Emsfb_addon')) : self::url('admin.php?page=Emsfb_addon')) . '">' . self::e($link) . '</a></div>';
	}

	/** do_shortcode_tag: the hint above [EMS_Form_Builder id=…] for an administrator. */
	public static function shortcode_hint($output, $tag, $attr = array()) {
		if (!is_string($output) || $output === '' || !in_array(strtolower((string) $tag), array('ems_form_builder'), true)) return $output;
		if (!function_exists('current_user_can') || !current_user_can('manage_options')) return $output;
		$fid = is_array($attr) && isset($attr['id']) ? (int) $attr['id'] : 0;
		if ($fid < 1) return $output;
		$hint = self::hint_html($fid, self::form_rows($fid));
		return $hint === '' ? $output : $hint . $output;
	}
}
