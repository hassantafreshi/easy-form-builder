<?php
namespace Emsfb;

defined('ABSPATH') || exit;

/**
 * The address a request really came from.
 *
 * Several protections (tracking-code lookups, the nonce refresh quota, upload
 * quotas) key their counters on the visitor's IP, and it is stored with each
 * submission. Client-IP and X-Forwarded-For are ordinary request headers: any
 * visitor can send them, and a different value on every request is a different
 * counter. So the connection address is the visitor, and X-Forwarded-For is
 * only read when that connection comes from a proxy the site owner declared.
 * Even then it is read from the right, where each trusted hop appended what it
 * saw, never from the left, where the visitor writes. Client-IP is never used.
 *
 * No proxy is trusted until it is declared, not even one on loopback or a
 * private network: nginx passes a visitor's own X-Forwarded-For through
 * untouched unless its configuration sets the header, so a peer address alone
 * says nothing about whether the header can be believed. Human Shield works
 * the same way, and its list is honoured here so one setting covers both.
 *
 * Declaring proxies (any of these, they add up):
 *   - Human Shield > "Trust proxy IP headers" with its "Trusted proxy IPs" list;
 *   - define('EFB_TRUSTED_PROXIES', array('203.0.113.0/24', '2001:db8::/32'));
 *     (a comma separated string works too);
 *   - the 'efb_trusted_proxies' filter, which receives the whole list.
 * An entry is an address, a CIDR range, or a prefix ending in '*' (as in
 * Human Shield). An entry that cannot be read is ignored; it never widens trust.
 */
class Client_IP {

    /** Returned when the request has no usable connection address (WP-CLI, WP-Cron). */
    const FALLBACK = '1.1.1.1';

    /** Forwarded entries read from the right; deeper chains are not believed. */
    const MAX_HOPS = 10;

    /** Only the last this many bytes of X-Forwarded-For are read (whole hops). */
    const MAX_HEADER_BYTES = 1024;

    /** Human Shield's settings option (its trusted proxy list is shared). */
    const SHIELD_OPTION = 'emsfb_human_shield_settings';

    /** @var array<string,array|null> Parsed CIDR cache, per request. */
    private static $parsed = array();

    /**
     * Address of the current visitor.
     *
     * @return string A valid IPv4/IPv6 address, or FALLBACK.
     */
    public static function get() {
        return self::resolve(isset($_SERVER) && is_array($_SERVER) ? $_SERVER : array());
    }

    /**
     * Resolve the visitor's address from a server array.
     *
     * @param array $server $_SERVER, or a stand-in for tests.
     * @return string A valid IPv4/IPv6 address, or FALLBACK.
     */
    public static function resolve(array $server) {
        $remote = self::normalize(isset($server['REMOTE_ADDR']) && is_string($server['REMOTE_ADDR']) ? $server['REMOTE_ADDR'] : '');
        if ($remote === '') {
            return self::FALLBACK;
        }

        $proxies = self::trusted_proxies();
        if (empty($proxies) || !self::is_trusted($remote, $proxies)) {
            return $remote;
        }

        $forwarded = isset($server['HTTP_X_FORWARDED_FOR']) && is_string($server['HTTP_X_FORWARDED_FOR']) ? $server['HTTP_X_FORWARDED_FOR'] : '';
        $client    = self::client_from_forwarded_for($forwarded, $proxies);
        return $client !== '' ? $client : $remote;
    }

    /**
     * Key a throttle counter on this address.
     *
     * One IPv6 subscriber normally owns a whole /64, so keying on the full
     * address would let a single connection mint 2^64 "different" visitors.
     * IPv4, and IPv6 outside global unicast or inside Teredo, is returned
     * unchanged, so existing counters keep working.
     *
     * @param string $ip Address from get()/resolve().
     * @return string
     */
    public static function throttle_key($ip) {
        $ip = self::normalize((string) $ip);
        if ($ip === '' || strpos($ip, ':') === false || !self::available('inet_pton')) {
            return $ip;
        }
        $bin = @inet_pton($ip);
        if ($bin === false || strlen($bin) !== 16) {
            return $ip;
        }
        // Only global unicast (2000::/3) is a subscriber's /64. Teredo (2001::/32)
        // and ranges that carry IPv4 hosts (NAT64 64:ff9b::/96, ...) put many
        // people in one /64, so those keep the full address.
        if ((ord($bin[0]) & 0xE0) !== 0x20 || substr($bin, 0, 4) === "\x20\x01\x00\x00") {
            return $ip;
        }
        return 'v6:' . bin2hex(substr($bin, 0, 8));
    }

    /**
     * Proxies whose X-Forwarded-For is believed. Empty unless declared.
     *
     * @return string[] Addresses, CIDR ranges and '*' prefixes.
     */
    public static function trusted_proxies() {
        $list = array();

        if (defined('EFB_TRUSTED_PROXIES')) {
            $list = array_merge($list, self::split_list(constant('EFB_TRUSTED_PROXIES')));
        }

        // Read the option when Human Shield is loaded or installed (its folder
        // is there; on the front end it only loads while its protection is on),
        // so a site without the add-on pays no extra query.
        if (function_exists('get_option') && (defined('EFB_HUMAN_SHIELD_LOADED') || is_file(dirname(__DIR__) . '/vendor/human-shield/human-shield-efb.php'))) {
            $shield = get_option(self::SHIELD_OPTION, array());
            if (is_array($shield) && !empty($shield['trusted_proxy_headers']) && isset($shield['trusted_proxy_ips'])) {
                $list = array_merge($list, self::split_list($shield['trusted_proxy_ips']));
            }
        }

        if (function_exists('apply_filters')) {
            $list = apply_filters('efb_trusted_proxies', $list);
        }

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : array();
    }

    /**
     * @param mixed $value Array of entries, or text separated like Human Shield's
     *                     textarea (new lines, commas or semicolons).
     * @return string[]
     */
    private static function split_list($value) {
        if (is_string($value)) {
            $value = preg_split('/[\r\n,;]+/', $value);
        }
        if (!is_array($value)) {
            return array();
        }
        $out = array();
        foreach ($value as $entry) {
            if (is_string($entry) && trim($entry) !== '') {
                $out[] = trim($entry);
            }
        }
        return $out;
    }

    /**
     * The visitor behind a chain of trusted proxies.
     *
     * Every trusted hop appends the address it received the request from, so
     * the visitor is the first entry from the right that is not itself a
     * trusted proxy. Anything further left was written by the client or by an
     * untrusted hop and is ignored. An entry that is not an address ends the
     * search: nothing beyond it can be relied on.
     *
     * @param string   $header  X-Forwarded-For value.
     * @param string[] $proxies Trusted entries.
     * @return string Address, or '' when the header names no usable client.
     */
    private static function client_from_forwarded_for($header, array $proxies) {
        $header = trim($header);
        if (strlen($header) > self::MAX_HEADER_BYTES) {
            // Keep the right-hand end, where the trusted hops wrote: padding the
            // left must not push the visitor back onto the proxy's address.
            $header = substr($header, -self::MAX_HEADER_BYTES);
            $cut    = strpos($header, ',');
            $header = $cut === false ? '' : trim((string) substr($header, $cut + 1));
        }
        if ($header === '') {
            return '';
        }

        $entries = explode(',', $header);
        $stop    = max(0, count($entries) - self::MAX_HOPS);
        for ($i = count($entries) - 1; $i >= $stop; $i--) {
            $candidate = self::normalize($entries[$i]);
            if ($candidate === '') {
                return '';
            }
            if (!self::is_trusted($candidate, $proxies)) {
                return $candidate;
            }
        }
        return '';
    }

    /**
     * Canonical form of one address, or '' when it is not one.
     *
     * Accepts what proxies really send: "IP:port", "[IPv6]:port", "[IPv6]",
     * a zone id, and IPv4-mapped IPv6. Mapped addresses become plain IPv4 so a
     * dual-stack server and an IPv4 range agree, and IPv6 is compressed so one
     * address has one spelling (and one throttle counter).
     *
     * @param string $raw Untrusted text.
     * @return string
     */
    private static function normalize($raw) {
        $ip = trim((string) $raw);
        if ($ip === '' || strlen($ip) > 64) {
            return '';
        }

        if (preg_match('/^\[([^\]]{1,60})\](?::\d{1,5})?$/', $ip, $m)) {
            $ip = $m[1];
        } elseif (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):\d{1,5}$/', $ip, $m)) {
            $ip = $m[1];
        }

        $zone = strpos($ip, '%');
        if ($zone !== false) {
            $ip = substr($ip, 0, $zone);
        }

        if (preg_match('/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $ip, $m)) {
            $ip = $m[1];
        }

        if (!self::is_ip($ip)) {
            return '';
        }

        if (self::available('inet_pton') && self::available('inet_ntop')) {
            $bin = @inet_pton($ip);
            if ($bin === false) {
                return '';
            }
            if (strlen($bin) === 16 && substr($bin, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") {
                $bin = substr($bin, 12);
            }
            $text = @inet_ntop($bin);
            return $text === false ? '' : $text;
        }

        return strtolower($ip);
    }

    /**
     * filter_var lives in an extension some hosts compile out, and inet_pton
     * can be listed in disable_functions; calling either then is a fatal error
     * on PHP 8. Without them the checks below get stricter, never looser.
     */
    private static function is_ip($ip) {
        if (self::available('filter_var')) {
            return filter_var($ip, FILTER_VALIDATE_IP) !== false;
        }
        if (preg_match('/^(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})$/', $ip, $m)) {
            return max((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4]) <= 255;
        }
        return strpos($ip, ':') !== false && (bool) preg_match('/^[0-9a-fA-F:]{2,39}$/', $ip);
    }

    private static function available($function_name) {
        if (function_exists('emsfb_is_php_function_available_efb')) {
            return (bool) emsfb_is_php_function_available_efb($function_name);
        }
        return function_exists($function_name) && is_callable($function_name);
    }

    /**
     * @param string   $ip      Normalized address.
     * @param string[] $proxies Trusted entries.
     * @return bool
     */
    private static function is_trusted($ip, array $proxies) {
        $bin = self::available('inet_pton') ? @inet_pton($ip) : false;
        foreach ($proxies as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            // Human Shield's prefix form, e.g. "203.0.113.*".
            if (substr($entry, -1) === '*') {
                $prefix = substr($entry, 0, -1);
                if ($prefix !== '' && strpos($ip, $prefix) === 0) {
                    return true;
                }
                continue;
            }
            if (strpos($entry, '/') === false) {
                if (self::normalize($entry) === $ip) {
                    return true;
                }
                continue;
            }
            if ($bin === false) {
                continue; // a range cannot be checked without inet_pton: not trusted
            }
            $parsed = self::parse_range($entry);
            if ($parsed !== null && strlen($parsed[0]) === strlen($bin) && self::bits_match($bin, $parsed[0], $parsed[1])) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string $range "ip/bits".
     * @return array|null [binary address, prefix length], or null when invalid.
     */
    private static function parse_range($range) {
        if (array_key_exists($range, self::$parsed)) {
            return self::$parsed[$range];
        }

        $result = null;
        $slash  = strpos($range, '/');
        $tail   = substr($range, $slash + 1);
        $ip     = self::normalize(substr($range, 0, $slash));
        if ($ip !== '' && preg_match('/^\d{1,3}$/', $tail)) {
            $bin  = @inet_pton($ip);
            $bits = (int) $tail;
            if ($bin !== false && $bits <= strlen($bin) * 8) {
                $result = array($bin, $bits);
            }
        }

        self::$parsed[$range] = $result;
        return $result;
    }

    private static function bits_match($a, $b, $bits) {
        $bytes = intdiv($bits, 8);
        if ($bytes > 0 && substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;
        return (ord($a[$bytes]) & $mask) === (ord($b[$bytes]) & $mask);
    }
}
