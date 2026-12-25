<?php
/**
 * The visitor's address for limits (F11), on top of F13's Privacy::client_ip():
 * REMOTE_ADDR, and a forwarding header only when the request came through a
 * trusted proxy (Cloudflare, declared or confirmed ones, filter
 * efb_trusted_proxies). There is no second copy of the proxy rules here.
 *
 * limit_key() is what a per-IP counter is keyed with, and it follows the
 * form's IP mode (F13): 'store' = the address (IPv6 by its /64), 'anon' = the anonymized address
 * (the visitor's network: /24 for IPv4, /48 for IPv6), 'none' = '' (no per-IP
 * counter at all). Behind a proxy that is not confirmed yet every visitor has the
 * proxy's address, which is nobody's: '' too, so "once per person" never refuses
 * the second person (the abuse counters, rate_key(), do count that address).
 * The key is hashed again in Rate_Limit, so no address is
 * ever written to the database by a limit.
 */

namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class Client_Ip {

	/** @param array|null $server $_SERVER (tests pass their own). */
	public static function get($server = null) {
		if (!class_exists('\\Emsfb\\Privacy')) require_once __DIR__ . '/class-Emsfb-privacy.php';
		$ip = Privacy::client_ip($server);
		if (function_exists('apply_filters')) {
			$f = apply_filters('efb_client_ip', $ip, is_array($server) ? $server : $_SERVER);
			$f = Privacy::clean_ip($f);
			if ($f !== '') $ip = $f;
		}
		return $ip;
	}

	/** The per-IP limit key of a form: '', the anonymized address or the address, IPv6 by its /64 (F13 IP mode). */
	public static function limit_key($form_id, $ip = null) {
		if (!class_exists('\\Emsfb\\Privacy')) require_once __DIR__ . '/class-Emsfb-privacy.php';
		$mode = Privacy::ip_mode((int) $form_id);
		if ($mode === 'none' || ($ip === null && Privacy::unconfirmed_proxy() !== '')) return '';
		$ip = $ip === null ? self::get() : (string) $ip;
		if ($ip === '' || $ip === '1.1.1.1') return '';
		return $mode === 'anon' ? Privacy::anonymize_ip($ip) : Privacy::limit_addr($ip);
	}

	/**
	 * The key of an abuse counter, whatever the form's IP mode: the address
	 * (IPv6 by its /64). Rate_Limit keeps only an HMAC of it, so mode 'none'
	 * still stores nothing, and its visitors no longer share one bucket.
	 */
	public static function rate_key($ip = null) {
		if (!class_exists('\\Emsfb\\Privacy')) require_once __DIR__ . '/class-Emsfb-privacy.php';
		$ip = $ip === null ? self::get() : (string) $ip;
		// No address at all (WP-CLI, cron: the '1.1.1.1' stand-in): no per-IP counter, as limit_key().
		if ($ip === '' || $ip === '1.1.1.1') return '';
		return Privacy::limit_addr($ip);
	}

	/** The key of a counter of guesses (codes, passwords): the address itself (IPv6 by its /64, or /48), whatever a header says. */
	public static function guess_key($net = 64) {
		return self::rate_key() === '' ? '' : Privacy::limit_addr(self::get(), $net);
	}

	/**
	 * The counters of one guess, for Rate_Limit::allow_all(): $n for the address, 4 × $n for an IPv6 /48 (one connection
	 * can have all of it), 10 × $n for the network of the Cloudflare server in front. array() without an address.
	 */
	public static function guess($scope, $window, $n, $who = '') {
		$k = self::guess_key();
		if ($k === '') return array();
		$window = max(1, (int) $window);
		$n = min(1000000, (int) $n);
		$c = array(array($scope, $k . $who, $window, $n));
		if (strpos($k, 'v6:') === 0) $c[] = array($scope, self::guess_key(48) . $who, $window, 4 * $n);
		$at = Privacy::clean_ip($_SERVER['REMOTE_ADDR'] ?? '');
		if ($at !== self::get()) {
			$x = isset($_SERVER['HTTP_X_FORWARDED_FOR']) && is_string($_SERVER['HTTP_X_FORWARDED_FOR']) ? explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']) : array();
			foreach (array($at, Privacy::clean_ip(end($x))) as $e) {
				if (!Privacy::is_trusted_proxy($e, Privacy::CLOUDFLARE)) continue;
				$c[] = array($scope, 'cf|' . Privacy::anonymize_ip($e) . $who, $window, 10 * $n);
				break;
			}
		}
		return $c;
	}
}
