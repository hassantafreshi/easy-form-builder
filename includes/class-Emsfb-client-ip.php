<?php
namespace Emsfb;

defined('ABSPATH') || exit;

/**
 * The address a request really came from.
 *
 * Several protections (tracking-code lookups, the nonce refresh quota, upload
 * quotas, the Human Shield limiter) key their counters on the visitor's IP.
 * Client-IP and X-Forwarded-For are ordinary request headers: any visitor can
 * send them, and a different value on every request is a different counter. So
 * they are only believed when the TCP connection itself comes from a proxy the
 * site trusts, and even then the list is read from the right, where each
 * trusted hop appended what it saw, never from the left, where the visitor
 * writes. Client-IP is never believed: no proxy adds it reliably.
 *
 * Trusted proxies:
 *   - Loopback, private and link-local peers by default. A reverse proxy,
 *     container ingress or load balancer on the host or its private network
 *     shows up this way. A visitor on the public internet cannot have such a
 *     connection address.
 *   - Anything else the site owner declares, for a CDN or load balancer that
 *     connects from public addresses (Cloudflare, CloudFront, ...):
 *       define('EFB_TRUSTED_PROXIES', array('203.0.113.0/24', '2001:db8::/32'));
 *     a comma separated string works too, and the 'efb_trusted_proxies' filter
 *     receives the whole list, defaults included, so it can also be narrowed:
 *       add_filter('efb_trusted_proxies', '__return_empty_array'); // trust none
 */
class Client_IP {

    /** Returned when the request has no usable connection address (WP-CLI, WP-Cron). */
    const FALLBACK = '1.1.1.1';

    /** Forwarded entries read from the right; deeper chains are not believed. */
    const MAX_HOPS = 10;

    /** A longer X-Forwarded-For is not a proxy chain, it is noise. */
    const MAX_HEADER_BYTES = 1024;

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
        if (!self::is_trusted($remote, $proxies)) {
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
     * IPv4 is returned unchanged, so existing counters keep working.
     *
     * @param string $ip Address from get()/resolve().
     * @return string
     */
    public static function throttle_key($ip) {
        $ip  = self::normalize((string) $ip);
        $bin = $ip === '' ? false : @inet_pton($ip);
        if ($bin === false || strlen($bin) !== 16) {
            return $ip;
        }
        return 'v6:' . bin2hex(substr($bin, 0, 8));
    }

    /**
     * Ranges whose forwarded headers are believed.
     *
     * @return string[] IPs and CIDRs.
     */
    public static function trusted_proxies() {
        $list = array(
            '127.0.0.0/8', '::1/128',                              // loopback
            '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16',       // RFC 1918
            '169.254.0.0/16', 'fe80::/10',                         // link-local (Azure App Service, ...)
            'fc00::/7',                                            // unique local IPv6
        );

        if (defined('EFB_TRUSTED_PROXIES')) {
            $extra = constant('EFB_TRUSTED_PROXIES');
            if (is_string($extra)) {
                $extra = explode(',', $extra);
            }
            if (is_array($extra)) {
                $list = array_merge($list, $extra);
            }
        }

        if (function_exists('apply_filters')) {
            $list = apply_filters('efb_trusted_proxies', $list);
        }

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : array();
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
     * @param string[] $proxies Trusted ranges.
     * @return string Address, or '' when the header names no usable client.
     */
    private static function client_from_forwarded_for($header, array $proxies) {
        $header = trim($header);
        if ($header === '' || strlen($header) > self::MAX_HEADER_BYTES) {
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

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return '';
        }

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

    /**
     * @param string   $ip      Normalized address.
     * @param string[] $proxies Trusted IPs/CIDRs.
     * @return bool
     */
    private static function is_trusted($ip, array $proxies) {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        foreach ($proxies as $range) {
            $parsed = self::parse_range($range);
            if ($parsed === null || strlen($parsed[0]) !== strlen($bin)) {
                continue;
            }
            if (self::bits_match($bin, $parsed[0], $parsed[1])) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string $range "ip" or "ip/bits".
     * @return array|null [binary address, prefix length], or null when invalid.
     */
    private static function parse_range($range) {
        $range = trim((string) $range);
        if (array_key_exists($range, self::$parsed)) {
            return self::$parsed[$range];
        }

        $result = null;
        $base   = $range;
        $bits   = null;
        $slash  = strpos($range, '/');
        if ($slash !== false) {
            $base = substr($range, 0, $slash);
            $tail = substr($range, $slash + 1);
            $bits = preg_match('/^\d{1,3}$/', $tail) ? (int) $tail : -1;
        }

        $ip = self::normalize($base);
        if ($ip !== '') {
            $bin = @inet_pton($ip);
            if ($bin !== false) {
                $max  = strlen($bin) * 8;
                $bits = $bits === null ? $max : $bits;
                if ($bits >= 0 && $bits <= $max) {
                    $result = array($bin, $bits);
                }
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
