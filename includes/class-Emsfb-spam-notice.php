<?php
/**
 * F12b D2 (docs/feature-gaps/F12b-captcha-providers.fa.md §D2) and §5: notices of the anti-spam layer on the plugin's
 * own screens, for administrators (manage_options) only.
 *
 *  - "Turn on recommended protection": a site updated from 4.3.1 has none of spam_honeypot / spam_min_time /
 *    spam_action in its settings row, so every soft check is off (F12 decision 1: nothing changes on update). The
 *    notice offers the fresh-install defaults in one click (hidden field, 3 seconds, save as spam, 30 days) through
 *    AJAX efb_spam_notice (do enable | dismiss; nonce wp_rest). Not shown on a fresh install, while Human Shield
 *    runs (it has its own trap field), or to a user who dismissed it (user meta, per user).
 *  - "N forms use X, which is not available now": forms whose CAPTCHA add-on is gone, off, too old or above the
 *    plan, and what protects them now (Google, or the hidden field and the minimum time). Dismissed per user until
 *    the list changes.
 */

namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class Spam_Notice {

	const META = 'emsfb_spam_notice_dismissed';
	const META_CP = 'emsfb_cp_notice_dismissed';
	const META_HELD = 'emsfb_spam_held_seen';

	public static function register() {
		if (!function_exists('add_action')) return;
		add_action('wp_ajax_efb_spam_notice', array(__CLASS__, 'ajax'));
		// UX-01: through the notice manager (one notice at a time on the plugin's screens).
		if (!class_exists('\\Emsfb\\Notices') && is_readable(__DIR__ . '/class-Emsfb-notices.php')) require_once __DIR__ . '/class-Emsfb-notices.php';
		if (class_exists('\\Emsfb\\Notices')) {
			Notices::add('captcha_unavailable', array('render' => array(__CLASS__, 'render_cp'), 'priority' => 55, 'severity' => 'warning', 'screens' => 'efb'));
			Notices::add('spam_suggest', array('render' => array(__CLASS__, 'render_suggest'), 'priority' => 30, 'severity' => 'info', 'screens' => 'efb'));
			// QA r6 G3-6: on the Dashboard too, where the owner looks first.
			Notices::add('spam_held', array('render' => array(__CLASS__, 'render_held'), 'priority' => 60, 'severity' => 'warning', 'screens' => function ($id) { return $id === 'dashboard' || Notices::is_efb_screen($id); }));
		} else {
			add_action('admin_notices', array(__CLASS__, 'render'));
		}
	}

	private static function on_efb_screen() {
		$scr = function_exists('get_current_screen') ? get_current_screen() : null;
		return $scr && is_string($scr->id) && stripos($scr->id, 'emsfb') !== false;
	}

	/** The settings row has none of the spam keys (a site from before F12). */
	public static function needed($settings = null) {
		$s = Captcha::settings($settings);
		if (!$s) return false;
		foreach (array('spam_honeypot', 'spam_min_time', 'spam_action') as $k) if (array_key_exists($k, $s)) return false;
		return !(defined('EFB_HUMAN_SHIELD_RUNTIME') && EFB_HUMAN_SHIELD_RUNTIME);
	}

	/** Forms whose CAPTCHA service cannot be used now: [want => [form ids]] with what protects them. */
	public static function unavailable_forms() {
		global $wpdb;
		if (!is_object($wpdb) || !class_exists('\\Emsfb\\Captcha\\Registry')) return array();
		$out = array();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$rows = $wpdb->get_results("SELECT form_id, form_structer FROM `{$wpdb->prefix}emsfb_form` WHERE form_structer LIKE '%captcha%' LIMIT 500", ARRAY_A);
		foreach ((array) $rows as $r) {
			$d = function_exists('emsfb_json_decode_efb') ? \emsfb_json_decode_efb(\emsfb_json_normalize_efb((string) $r['form_structer']), true) : json_decode((string) $r['form_structer'], true);
			if (!is_array($d) || !isset($d[0]) || !is_array($d[0]) || !Captcha::form_on($d[0])) continue;
			$e = Captcha\Registry::effective_for($d[0]);
			if (!$e['fallback'] || $e['why'] === 'keys') continue; // keys: Settings › Captchas says so already
			if (!isset($out[$e['want']])) $out[$e['want']] = array('ids' => array(), 'by' => $e['id'], 'why' => $e['why']);
			$out[$e['want']]['ids'][] = (int) $r['form_id'];
		}
		return $out;
	}

	private static function t($k, $fb) {
		$fn = function_exists('get_efbFunction') ? get_efbFunction() : null;
		$t = $fn && method_exists($fn, 'text_efb') ? $fn->text_efb(array($k)) : array();
		return is_array($t) && !empty($t[$k]) ? html_entity_decode((string) $t[$k], ENT_QUOTES, 'UTF-8') : $fb;
	}

	/** Both notices (the sources registered with the notice manager, UX-01). */
	public static function render() {
		self::render_suggest();
		self::render_cp();
	}

	/** D2: "Turn on recommended protection" (a site updated from 4.3.1; dismissed per user). */
	public static function render_suggest() {
		if (!current_user_can('manage_options') || !self::on_efb_screen()) return;
		if (!self::needed() || get_user_meta(get_current_user_id(), self::META, true)) return;
		echo '<div class="notice notice-info is-dismissible efb efb-spam-notice" id="efb-spam-notice" data-efb-notice="spam"><p style="unicode-bidi:plaintext">'
			. esc_html(self::t('spamSuggestNotice', 'Easy Form Builder can now catch spam without a CAPTCHA: a hidden trap field and a minimum time to fill. Turn them on in Settings › Captchas.'))
			. '</p><p class="efb-spam-notice-actions"><button type="button" class="button button-primary" data-efb-spam-do="enable">' . esc_html(self::t('spamTurnOnRecommended', 'Turn on recommended protection')) . '</button> <a class="button" href="'
			. esc_url(admin_url('admin.php?page=Emsfb&state=setting&tab=captchas')) . '">' . esc_html(self::t('captchas', 'Captchas'))
			. '</a></p><p class="efb-spam-notice-status" role="status" aria-live="polite" style="unicode-bidi:plaintext"></p></div>';
		self::script();
	}

	/** §5: forms whose CAPTCHA service cannot be used now (dismissed per user until the list changes). */
	public static function render_cp() {
		if (!current_user_can('manage_options') || !self::on_efb_screen()) return;
		$un = self::unavailable_forms();
		$sig = md5(wp_json_encode($un));
		if (!$un || get_user_meta(get_current_user_id(), self::META_CP, true) === $sig) return;
		if (function_exists('get_efbFunction')) get_efbFunction(); // loads functions.php (the notices' words), nothing else on the page may have
		echo '<div class="notice notice-warning is-dismissible efb efb-cp-notice" id="efb-cp-notice" data-efb-notice="cp" data-sig="' . esc_attr($sig) . '" dir="auto"><ul>';
		foreach ($un as $want => $e) {
			$code = array_search($want, Captcha\Admin::ADDONS, true);
			$name = $code !== false && class_exists('\\Emsfb\\Addon_Catalog') ? Addon_Catalog::name($code) : $want;
			$by = $e['by'] ? (Captcha\Registry::get($e['by']) ? Captcha\Registry::get($e['by'])->label() : $e['by']) : self::t('cpFallbackSoft', 'the hidden field and the minimum time');
			/* translators: QA1-027: %1$s: number of forms, %2$s: a CAPTCHA add-on, %3$s: what protects them now */
			$tpl = _n('%1$s form uses %2$s, which is not available now. It is protected by %3$s.', '%1$s forms use %2$s, which is not available now. They are protected by %3$s.', count($e['ids']), 'easy-form-builder');
			$txt = sprintf(esc_html($tpl), '<bdi>' . esc_html(emsfb_notice_count_efb(count($e['ids']), strpos($tpl, 'which is not available now.') === false)) . '</bdi>', '<bdi>' . esc_html($name) . '</bdi>', '<bdi>' . esc_html($by) . '</bdi>');
			echo '<li style="unicode-bidi:plaintext">' . wp_kses($txt, array('bdi' => array())) . ' <span class="efb-cp-ids">(<bdi>' . esc_html(implode(', ', array_slice($e['ids'], 0, 10))) . '</bdi>)</span></li>';
		}
		echo '</ul><p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=Emsfb_addon')) . '">' . esc_html(self::t('cpInstallAddon', 'Install the add-on')) . '</a></p></div>';
		self::script();
	}

	/**
	 * QA r6 G3-6: "N answers were held as possible spam." Entries stored as spam only because they were sent faster
	 * than the minimum time, with a Review link to each form's Spam tab. Dismissed per user until a newer one comes.
	 */
	public static function render_held() {
		if (!current_user_can('manage_options')) return;
		$rows = Spam::held((int) get_user_meta(get_current_user_id(), self::META_HELD, true));
		if (!$rows) return;
		echo '<div class="notice notice-warning is-dismissible efb" data-efb-notice="spam_held" data-sig="' . (int) max(array_column($rows, 'top')) . '">' . self::held_inner($rows) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in held_inner()
		self::script();
	}

	/**
	 * QA r12 V4 (decision 22): the notice as it is now, for the Entries screen after "Not spam", "Mark as spam", trash or
	 * delete: array('n' => answers still held for this user, 'html' => the notice's text and Review links, '' at 0), so
	 * the notice changes (or goes) at once instead of on the next page load.
	 */
	public static function held_state() {
		if (!function_exists('current_user_can') || !current_user_can('manage_options') || !class_exists('\\Emsfb\\Spam')) return null;
		$rows = Spam::held((int) get_user_meta(get_current_user_id(), self::META_HELD, true));
		return array('n' => (int) array_sum(array_map('intval', array_column($rows, 'n'))), 'html' => $rows ? self::held_inner($rows) : '');
	}

	/** The notice's text and its Review links (escaped). */
	private static function held_inner(array $rows) {
		global $wpdb;
		if (function_exists('get_efbFunction')) get_efbFunction(); // loads functions.php (the notices' words), nothing else on the page may have
		$n = array_sum(array_map('intval', array_column($rows, 'n')));
		$en = $n === 1 ? '%s answer was held as possible spam: it was sent faster than the minimum time. Review it and choose Not spam to send its notifications.' : '%s answers were held as possible spam: they were sent faster than the minimum time. Review them and choose Not spam to send their notifications.';
		/* translators: QA r6 G3-6: %s: a number of form answers kept as spam only because they were sent very fast */
		$tpl = _n('%s answer was held as possible spam: it was sent faster than the minimum time. Review it and choose Not spam to send its notifications.', '%s answers were held as possible spam: they were sent faster than the minimum time. Review them and choose Not spam to send their notifications.', $n, 'easy-form-builder');
		$txt = sprintf($tpl, emsfb_notice_count_efb($n, $tpl !== $en)); // QA r20 U3: a translated sentence, the page's digits
		$en = sprintf($en, number_format_i18n($n));
		/* QA r18 U2 (decision 22): until the language pack has this sentence, existing translated phrases say it on a
		 * screen in another language: "Spam risk — Responses: 3" (emsfb_phrase_or_existing_efb()). */
		$review = self::t('spamReview', 'Review');
		if (function_exists('emsfb_phrase_or_existing_efb') && $review === 'Review') $review = emsfb_phrase_or_existing_efb(__('Review', 'easy-form-builder'), 'Review', array(array(__('View', 'easy-form-builder'), 'View')), '%s');
		if (function_exists('emsfb_phrase_or_existing_efb')) {
			$head = array(array(__('Spam risk', 'easy-form-builder'), 'Spam risk'), array(__('Responses', 'easy-form-builder'), 'Responses'), emsfb_notice_count_efb($n));
			/* QA r19 U1 (decision 22): the short line lost WHY and WHAT TO DO. Also with existing phrases: the reason as the
			 * entry's badge reads it, and the buttons as the owner finds them (this notice's button, then the Entries
			 * screen's "Not spam"): "Spam risk — Responses: 3. Reason: «Sent too fast». What you can do now: «View» ›
			 * «Not spam»." With one button per form the first step is that form's own button. */
			$why = array(array(__('Reason', 'easy-form-builder'), 'Reason'), self::t('spamR_too_fast', 'Sent too fast'), array(__('What you can do now', 'easy-form-builder'), 'What you can do now'));
			$full = count($rows) > 1
				? emsfb_phrase_or_existing_efb($txt, $en, array_merge($head, $why, array(self::t('entNotSpam', 'Not spam'))), '%1$s — %2$s: %3$s. %4$s: «%5$s». %6$s: «%7$s».')
				: emsfb_phrase_or_existing_efb($txt, $en, array_merge($head, $why, array($review, self::t('entNotSpam', 'Not spam'))), '%1$s — %2$s: %3$s. %4$s: «%5$s». %6$s: «%7$s» › «%8$s».');
			// A pack without "Reason" or "What you can do now": the short line of round 18.
			$txt = $full !== $txt ? $full : emsfb_phrase_or_existing_efb($txt, $en, $head, '%1$s — %2$s: %3$s');
		}
		$q = strtr(base64_encode('{"tab":"spam"}'), '+/', '-_');
		$links = array();
		foreach (array_slice($rows, 0, 5) as $r) {
			$f = $wpdb->get_row($wpdb->prepare("SELECT form_name, form_type FROM `{$wpdb->prefix}emsfb_form` WHERE form_id = %d", (int) $r['form_id'])); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$url = admin_url('admin.php?page=Emsfb&state=show-messages&id=' . (int) $r['form_id'] . '&form_type=' . rawurlencode($f ? (string) $f->form_type : 'form') . '&efbq=' . $q);
			$label = count($rows) > 1 ? ($f ? (string) $f->form_name : '#' . (int) $r['form_id']) . ' (' . emsfb_notice_count_efb((int) $r['n'], $txt !== $en) . ')' : $review;
			$links[] = '<a class="button" href="' . esc_url($url) . '"><bdi>' . esc_html($label) . '</bdi></a>';
		}
		return '<p style="unicode-bidi:plaintext">' . emsfb_notice_text_efb($txt) . '</p><p>' . implode(' ', $links) . '</p>';
	}

	/** The notices' buttons ("Turn on", dismiss); bound once per page whichever notice prints it. */
	private static function script() {
		$on = esc_js(self::t('spamTurnedOn', 'Spam protection is on: hidden field, 3 seconds, spam kept 30 days.'));
		$url = esc_url_raw(admin_url('admin-ajax.php'));
		wp_print_inline_script_tag("(function(){if(window.efbSpamNoticeJs)return;window.efbSpamNoticeJs=1;function go(d,x){var f=new FormData();f.append('action','efb_spam_notice');f.append('do',d);f.append('nonce','" . esc_js(wp_create_nonce('wp_rest')) . "');if(x)f.append('sig',x);return fetch('" . esc_js($url) . "',{method:'POST',body:f,credentials:'same-origin'}).then(function(r){return r.json();});}"
			. "document.addEventListener('click',function(e){var b=e.target.closest&&e.target.closest('[data-efb-spam-do=\"enable\"]');if(b){b.disabled=true;go('enable').then(function(j){var n=document.getElementById('efb-spam-notice');if(!n)return;var s=n.querySelector('.efb-spam-notice-status');if(j&&j.success){s.textContent='" . $on . "';n.classList.remove('notice-info');n.classList.add('notice-success');var a=n.querySelector('.efb-spam-notice-actions');if(a)a.remove();}else{b.disabled=false;}});return;}"
			. "var x=e.target.closest&&e.target.closest('.notice-dismiss');if(!x)return;var n=x.closest('[data-efb-notice]');if(!n)return;var k=n.getAttribute('data-efb-notice');go(k==='cp'?'dismiss_cp':(k==='spam_held'?'dismiss_held':'dismiss'),n.getAttribute('data-sig'));});})();");
	}

	/** do: enable (the fresh-install defaults), dismiss (this user), dismiss_cp (this list of unavailable services). */
	public static function ajax() {
		if (!check_ajax_referer('wp_rest', 'nonce', false) || !current_user_can('manage_options')) wp_send_json_error(array('m' => 'forbidden'), 403);
		$do = isset($_POST['do']) ? sanitize_key(wp_unslash($_POST['do'])) : '';
		if ($do === 'dismiss') { update_user_meta(get_current_user_id(), self::META, time()); wp_send_json_success(array('done' => 'dismiss')); }
		if ($do === 'dismiss_held') { update_user_meta(get_current_user_id(), self::META_HELD, isset($_POST['sig']) ? absint(wp_unslash($_POST['sig'])) : 0); wp_send_json_success(array('done' => 'dismiss_held')); }
		if ($do === 'dismiss_cp') { update_user_meta(get_current_user_id(), self::META_CP, isset($_POST['sig']) ? sanitize_key(wp_unslash($_POST['sig'])) : ''); wp_send_json_success(array('done' => 'dismiss_cp')); }
		if ($do !== 'enable') wp_send_json_error(array('m' => 'unknown'), 400);
		$s = function_exists('get_setting_Emsfb') ? get_setting_Emsfb('decoded') : null;
		if (!is_object($s)) wp_send_json_error(array('m' => 'settings'), 500);
		foreach (array('spam_honeypot' => '1', 'spam_min_time' => '3', 'spam_action' => 'spam', 'spam_retention_days' => '30') as $k => $v) $s->$k = $v;
		$fn = get_efbFunction();
		$ok = $fn && method_exists($fn, 'set_setting_Emsfb') ? $fn->set_setting_Emsfb($s, isset($s->emailSupporter) ? $s->emailSupporter : '') : false;
		wp_send_json_success(array('done' => 'enable', 'saved' => $ok !== false));
	}
}
