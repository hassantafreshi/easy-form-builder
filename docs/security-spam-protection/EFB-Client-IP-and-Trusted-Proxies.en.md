# Visitor IP address and trusted proxies

> [Docs index](../README.md)

**Keywords:** client IP, X-Forwarded-For, Client-IP, rate limit, tracking code throttle, trusted proxy, Cloudflare, reverse proxy, `EFB_TRUSTED_PROXIES`, `efb_trusted_proxies`.

Several protections key their counters on the visitor's IP address: the confirmation (tracking) code lookup throttle, the nonce-refresh quota, upload quotas and the Human Shield limiter. The same address is stored with each submission.

`Client-IP` and `X-Forwarded-For` are ordinary request headers. Anyone can send them, and a different value on every request is a different counter, so trusting them lets a visitor switch every limit off (fixed in 4.3.2).

## How the address is chosen (`includes/class-Emsfb-client-ip.php`)

1. The connection address (`REMOTE_ADDR`) is the visitor, unless it belongs to a **trusted proxy**.
2. Only when the connection comes from a trusted proxy is `X-Forwarded-For` read, **from the right**: each trusted hop appends the address it saw, so the visitor is the first entry from the right that is not itself a trusted proxy. Entries further left were written by the client and are ignored.
3. `Client-IP` is never used.
4. IPv6 throttle counters are keyed on the /64, because one subscriber owns a whole /64.

Trusted by default: loopback, RFC 1918 (`10/8`, `172.16/12`, `192.168/16`), link-local (`169.254/16`, `fe80::/10`) and unique-local IPv6 (`fc00::/7`). A reverse proxy, container ingress or load balancer on the same host or private network connects from one of these; a visitor on the public internet cannot.

## Behind a CDN or load balancer that connects from public addresses (Cloudflare, CloudFront, ...)

Until it is declared, every visitor behind it shares the proxy's address (limits are shared, stored IPs are the proxy's). Declare its ranges in `wp-config.php`:

```php
define( 'EFB_TRUSTED_PROXIES', array( '203.0.113.0/24', '2001:db8::/32' ) );
// or as a comma separated string: '203.0.113.0/24, 2001:db8::/32'
```

or with a filter (it receives the defaults too, so it can also narrow the list):

```php
add_filter( 'efb_trusted_proxies', function ( $ranges ) {
    $ranges[] = '203.0.113.0/24';
    return $ranges;
} );
```

Use the provider's published ranges. The proxy must **append** to `X-Forwarded-For` (Cloudflare, CloudFront, nginx `$proxy_add_x_forwarded_for`, HAProxy `option forwardfor` and ALB all do).

### Trust no proxy at all (strict)

```php
add_filter( 'efb_trusted_proxies', '__return_empty_array' );
```

## Tests

```
php tests/test-client-ip.php                 # the resolver
php tests/test-track-lookup-spoofed-ip.php   # the shipped throttle code under rotating headers
```
