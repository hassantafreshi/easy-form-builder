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
}
