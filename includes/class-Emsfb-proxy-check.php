<?php
/**
 * Which private proxy of this site writes the visitor's address itself.
 *
 * Privacy::client_ip() reads a forwarding header only from a proxy somebody vouches for. Behind a proxy on the same
 * host or network (Docker, nginx in front of Apache, a load balancer) nobody has to type its address: when such a
 * request is met, the site sends itself one request through its own public address (WP-Cron, seldom) with a marker in
 * both headers. The proxy that adds to X-Forwarded-For, or replaces the marker, writes the header itself and is
 * remembered (option emsfb_proxies); a hop that passes the marker on as it came is not. Until then all visitors behind
 * it count as one address. When the site cannot reach itself, the administrator gets a notice on the plugin's screens
 * whose button does the same with the browser's request. Other ways: the EFB_TRUSTED_PROXIES constant, Human Shield's
 * list, the filter efb_trusted_proxies (which has the last word). A public address (a CDN) is only ever declared: the
 * administrator who comes through one that is not gets the notice with the line for wp-config.php (undeclared()).
 *
 * @package Emsfb
 */

namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class Proxy_Check {

	const OPTION = 'emsfb_proxies'; // ok: address => 'x' | 'r' (Privacy::confirmed()); n: checks since the last success; no: the notice of a public one was dismissed
	const HOOK   = 'emsfb_proxy_check';
	const WAIT   = 'emsfb_proxy_wait';
	const TOKEN  = 'emsfb_proxy_token';
	const MARK   = '192.0.2.1'; // RFC 5737: no visitor has it

	public static function register() {
		add_action(self::HOOK, array(__CLASS__, 'run'));
		add_action('wp_ajax_' . self::HOOK, array(__CLASS__, 'ajax'));
		add_action('wp_ajax_nopriv_' . self::HOOK, array(__CLASS__, 'ajax'));
		if (!is_admin()) return;
		if (!class_exists('\\Emsfb\\Notices') && is_readable(__DIR__ . '/class-Emsfb-notices.php')) require_once __DIR__ . '/class-Emsfb-notices.php';
		if (class_exists('\\Emsfb\\Notices')) Notices::add('proxy_check', array('render' => array(__CLASS__, 'render_notice'), 'priority' => 58, 'severity' => 'warning', 'screens' => 'efb'));
	}

	private static function opt() {
		$o = get_option(self::OPTION, array());
		return is_array($o) ? $o : array();
	}

	/** Privacy::client_ip() met a private proxy nobody vouches for: check it soon; 10 minutes to 1 day between checks. */
	public static function seen() {
		static $once = false;
		if ($once || !function_exists('wp_schedule_single_event') || get_transient(self::WAIT)) return;
		$once = true;
		$o = self::opt();
		set_transient(self::WAIT, 1, min(DAY_IN_SECONDS, 600 << min(8, isset($o['n']) ? (int) $o['n'] : 0)));
		if (!wp_next_scheduled(self::HOOK)) wp_schedule_single_event(time(), self::HOOK);
	}

	/** WP-Cron: the site's own request; ajax() below reads what arrives. */
	public static function run() {
		$o = self::opt();
		$o['n'] = 1 + (isset($o['n']) ? (int) $o['n'] : 0);
		update_option(self::OPTION, $o, true);
		$token = wp_generate_password(40, false);
		set_transient(self::TOKEN, hash('sha256', $token), MINUTE_IN_SECONDS);
		wp_remote_post(admin_url('admin-ajax.php'), array(
			'timeout'   => 10,
			'sslverify' => apply_filters('https_local_ssl_verify', false),
			'headers'   => array('X-Forwarded-For' => self::MARK, 'X-Real-IP' => self::MARK),
			'body'      => array('action' => self::HOOK, 'token' => $token),
		));
		delete_transient(self::TOKEN);
	}

	/** The site's own request (its one-time token), or the administrator's button. */
	public static function ajax() {
		$token = isset($_POST['token']) && is_string($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the token is the proof; without one the nonce is checked below
		if ($token !== '') {
			$want = get_transient(self::TOKEN);
			$ok = is_string($want) && hash_equals($want, hash('sha256', $token));
		} else {
			$ok = current_user_can('manage_options') && check_ajax_referer(self::HOOK, 'nonce', false);
		}
		if (!$ok) wp_send_json_error(null, 403);
		if ($token === '' && !empty($_POST['no'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
			update_option(self::OPTION, array('no' => 1) + self::opt(), true);
			wp_send_json_success();
		}
		if (self::learn($_SERVER, $token !== '')) wp_send_json_success();
		wp_send_json_error();
	}

	/**
	 * Remembers the private proxy a marked request came through when it wrote a header itself.
	 *
	 * @param bool $strict the site's own check: a hop Cloudflare added says nothing about the private one behind it
	 *                     (a published container port); the administrator, who knows the network (a tunnel), may say so.
	 */
	public static function learn(array $server, $strict = true) {
		$get = function ($k) use ($server) { return isset($server[$k]) && is_string($server[$k]) ? $server[$k] : ''; };
		$peer = Privacy::clean_ip($get('REMOTE_ADDR'));
		if (!Privacy::is_trusted_proxy($peer, Privacy::LOCAL)) return false;
		$xff = $get('HTTP_X_FORWARDED_FOR');
		$hops = $xff === '' ? array() : array_map(array('\\Emsfb\\Privacy', 'clean_ip'), explode(',', $xff));
		$at = array_keys($hops, self::MARK, true);
		if ($at) $hops = array_slice($hops, end($at) + 1); // what was added after the marker
		$real = Privacy::clean_ip($get('HTTP_X_REAL_IP'));
		if (count($hops) > ($strict && $at && $get('HTTP_CF_RAY') !== '' ? 1 : 0) && !in_array('', $hops, true)) {
			// The first added hop is who asked; the ones after it are proxies too.
			$new = array($peer => 'x');
			foreach (array_slice($hops, 1) as $h) if (Privacy::is_trusted_proxy($h, Privacy::LOCAL)) $new[$h] = 'x';
		} elseif ($real !== '' && $real !== self::MARK) {
			$new = array($peer => 'r');
		} else {
			return false;
		}
		$o = self::opt();
		update_option(self::OPTION, array('ok' => array_slice($new + (isset($o['ok']) && is_array($o['ok']) ? $o['ok'] : array()), 0, 50, true)) + array_intersect_key($o, array('no' => 1)), true);
		return true;
	}

	/**
	 * The public address (a CDN, a host's load balancer) an administrator's request is counted by although the headers
	 * begin with somebody else, or ''. A browser sends no such header itself, so its first address is the visitor; a
	 * private one there is the company network the administrator sits in, not a proxy of this site. Cloudflare is known
	 * already: declaring its address changes nothing.
	 */
	public static function undeclared(array $server) {
		$h = isset($server['HTTP_X_FORWARDED_FOR']) && is_string($server['HTTP_X_FORWARDED_FOR']) ? $server['HTTP_X_FORWARDED_FOR'] : '';
		if ($h === '' && isset($server['HTTP_X_REAL_IP']) && is_string($server['HTTP_X_REAL_IP'])) $h = $server['HTTP_X_REAL_IP'];
		$first = Privacy::clean_ip(explode(',', $h)[0]);
		$ip = $first === '' ? '' : Client_Ip::get($server);
		return $ip === $first || Privacy::is_trusted_proxy($first, Privacy::LOCAL) || Privacy::is_trusted_proxy($ip, array_merge(Privacy::LOCAL, Privacy::CLOUDFLARE)) ? '' : $ip;
	}

	/** Shown only while the administrator's own request comes through a proxy the site's check could not confirm, or an undeclared public one. */
	public static function render_notice() {
		if (!current_user_can('manage_options')) return;
		$peer = Privacy::unconfirmed_proxy();
		$o = self::opt();
		$own = $peer !== '';
		if ($own) {
			$at = wp_next_scheduled(self::HOOK);
			if ($at ? $at > time() - 600 : !array_diff_key($o, array('no' => 1))) return; // the site's own check comes first
		} else {
			$peer = empty($o['no']) ? self::undeclared($_SERVER) : '';
			if ($peer === '') return;
		}
		$t = array(
			/* translators: a notice on the plugin's screens; %s: the IP address of a server in front of the site */
			__('Visitors reach this site through a server at %s, so they all look like one visitor. Limits such as “too many attempts” are counted for everyone together.', 'easy-form-builder'),
			/* translators: a button that lets the plugin read each visitor's own IP address */
			__('Tell visitors apart', 'easy-form-builder'),
			__('Done. Each visitor is counted on their own again.', 'easy-form-builder'),
			/* translators: X-Forwarded-For is a technical name; keep it */
			__('That server does not pass on the visitor’s address by itself. Ask your host to add it to the X-Forwarded-For header, then try again. The plugin’s FAQ has the details.', 'easy-form-builder'),
		);
		echo '<div class="notice notice-warning efb efb-proxy-notice" dir="auto"><p role="status">' . sprintf(esc_html($t[0]), '<bdi><code>' . esc_html($peer) . '</code></bdi>') . '</p>';
		if ($own) {
			echo '<p><button type="button" class="button button-primary" data-efb-proxy>' . esc_html($t[1]) . '</button></p></div>';
		} else {
			$c = defined('EFB_TRUSTED_PROXIES') ? EFB_TRUSTED_PROXIES : array();
			$c = array_merge(is_array($c) ? array_filter($c, 'is_string') : preg_split('/[\s,;]+/', (string) $c, -1, PREG_SPLIT_NO_EMPTY), array($peer));
			/* translators: above a line of code; wp-config.php is a file name, keep it. The quoted text is in that file: keep it as WordPress shows it in your language */
			echo '<p>' . esc_html__('If that is your CDN or proxy, add this line to wp-config.php, above “That’s all, stop editing!” (or change the one that is there), with every address or range it uses; your provider lists them. The plugin’s FAQ has the details.', 'easy-form-builder') . '</p>'
				. '<p dir="ltr"><code style="user-select:all;overflow-wrap:anywhere">' . esc_html("define( 'EFB_TRUSTED_PROXIES', '" . implode(', ', $c) . "' );") . '</code></p>'
				. '<p><button type="button" class="button" data-efb-proxy="no">' . esc_html__('Dismiss', 'easy-form-builder') . '</button></p></div>';
		}
		$d = wp_json_encode(array(admin_url('admin-ajax.php', 'relative'), self::HOOK, wp_create_nonce(self::HOOK), self::MARK, $t[2], $t[3]), JSON_HEX_TAG | JSON_HEX_AMP);
		wp_print_inline_script_tag('(function(D){document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest("[data-efb-proxy]");if(!b||b.disabled)return;b.disabled=true;var n=b.closest(".efb-proxy-notice"),f=new FormData(),no=b.dataset.efbProxy;if(no)f.append("no",1);f.append("action",D[1]);f.append("nonce",D[2]);var end=function(ok){if(no){if(ok)n.remove();else b.disabled=false;return;}n.querySelector("p").textContent=D[ok?4:5];if(ok){n.classList.replace("notice-warning","notice-success");b.parentNode.remove();}else b.disabled=false;};fetch(D[0],{method:"POST",credentials:"same-origin",headers:{"X-Forwarded-For":D[3],"X-Real-IP":D[3]},body:f}).then(function(r){return r.json();}).then(function(j){end(!!(j&&j.success));}).catch(function(){end(false);});});})(' . $d . ');');
	}
}
