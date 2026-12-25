# Visitor IP address and trusted proxies

> [Docs index](../README.md)

**Keywords:** client IP, X-Forwarded-For, Client-IP, rate limit, tracking code throttle, trusted proxy, Cloudflare, reverse proxy, `EFB_TRUSTED_PROXIES`, `efb_trusted_proxies`.

Several protections key their counters on the visitor's IP address: the confirmation (tracking) code lookup throttle, the nonce-refresh quota, upload quotas and the Human Shield limiter. The same address is stored with each submission.

`Client-IP` and `X-Forwarded-For` are ordinary request headers. Anyone can send them, so since 4.3.1.1 they decide nothing unless the connection comes from a proxy you declared.

## How the address is chosen (`includes/class-Emsfb-client-ip.php`)

1. The connection address (`REMOTE_ADDR`) is the visitor, unless it is a proxy **you declared**.
2. Only for a declared proxy is `X-Forwarded-For` read, **from the right**: each trusted hop appends the address it saw, so the visitor is the first entry from the right that is not itself a declared proxy. Entries further left were written by the client and are ignored.
3. `Client-IP` is never used.
4. IPv6 throttle counters are keyed on the /64, because one subscriber owns a whole /64. Addresses outside global unicast, Teredo (2001::/32) and NAT64 (64:ff9b::/96) keep the full address, since many people share one /64 there.
5. Where `filter_var` or `inet_pton` is disabled on the host, checks only get stricter (a CIDR entry then cannot match), never looser, and nothing fatals.

**No proxy is trusted by default, not even loopback or a private network.** nginx passes a visitor's own `X-Forwarded-For` through untouched unless its configuration sets that header, so a proxy's address alone does not prove the header can be believed. Human Shield makes the same choice.

If the web server already restores the visitor's address (Apache `mod_remoteip`, nginx `real_ip`, LiteSpeed "Use Client IP in Header", most managed hosts), `REMOTE_ADDR` is already the visitor and nothing needs declaring. The same is true on Cloudflare with the official Cloudflare plugin active: it restores the visitor's address from `CF-Connecting-IP` for requests that come from Cloudflare's ranges, and Easy Form Builder and Human Shield then both see the visitor.

## Declaring a proxy, load balancer or CDN

Until it is declared, every visitor behind it shares the proxy's address: limits are shared (the code finder can answer "Too many attempts" to everyone after a few mistyped codes) and the stored IP is the proxy's. To check, send a form yourself and open the entry: `IP` should be your own address. Name every proxy on the way, for example a CDN's ranges and also `127.0.0.1` when a local nginx passes the requests on. Declare them in any of these ways (they add up):

**Human Shield** (one setting for both): turn on *Trust proxy IP headers* and list the proxy in *Trusted proxy IPs*. Easy Form Builder uses the same list.

**wp-config.php**, above the line "That's all, stop editing!":

```php
define( 'EFB_TRUSTED_PROXIES', array( '127.0.0.1', '203.0.113.0/24', '2001:db8::/32' ) );
// or as a comma separated string: '127.0.0.1, 203.0.113.0/24'
```

**Filter** (receives everything declared above, so it can also remove entries):

```php
add_filter( 'efb_trusted_proxies', function ( $ranges ) {
    $ranges[] = '203.0.113.0/24';
    return $ranges;
} );
```

An entry is an address, a CIDR range, or a prefix ending in `*` (as in Human Shield). Use the ranges your provider publishes. The proxy must **append** to `X-Forwarded-For` (Cloudflare, CloudFront, ALB, Apache `mod_proxy`, HAProxy `option forwardfor`, nginx with `proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;`). An nginx that only sets `X-Real-IP` must add that line before it is declared.

## Human Shield

Human Shield keeps its own resolver and its own counters; the core never feeds it an address. With the same proxy list both identify a visitor the same way behind Cloudflare (`CF-Connecting-IP` and the appended `X-Forwarded-For` name the same client) and behind an nginx that sets both `X-Real-IP` and `X-Forwarded-For`.

## Shield Security

With the Shield Security silentCAPTCHA option on, Easy Form Builder asks Shield about the current visitor with no address of its own, so Shield scores the visitor it detected itself (its "visitor IP source" setting). The two plugins do not need the same proxy configuration for this.

## Tests

```
php tests/test-client-ip.php                 # the resolver
php tests/test-track-lookup-spoofed-ip.php   # the shipped throttle code under rotating headers
php tests/test-response-attachment-token.php # a reply's attachment does not depend on the address
```
