<?php
/**
 * F17 phase 2 (P2-1): "Use my location" of the Address & Postal add-on (vendor/address/class-Emsfb-address-lookup.php),
 * with WordPress stubbed and the outbound request counted (never sent):
 *  - core's key addr_locate (Address_Schemes::sanitize_key, KEYS; Addon_Keys keeps it as AdnADR's);
 *  - GET Emsfb/v1/geo/reverse is open for a form with addr_lookup or addr_locate, 404 otherwise (and below Free
 *    Plus, in "direct" / "off" mode); geo/search stays closed for a form with only addr_locate;
 *  - the coordinates are rounded to 4 decimals before the cache key and the request (two positions 2 m apart share
 *    one request); a latitude out of range: 400;
 *  - the user agent names the plugin and its page, never the site; the referer is the site;
 *  - efb_geo_service_url replaces the service (https only; anything else is ignored);
 *  - one request a second for the site, the visitor's 10 a minute (429);
 *  - the page block: hidden until the page finds a secure context, a 44 px button, the privacy line for the mode,
 *    the OpenStreetMap attribution next to it; the page code is loaded for a form with addr_locate;
 *  - the registry entry setting:addr_locate (AdnADR, Free Plus).
 *
 * Run: php tests/test-address-locate.php
 */
namespace Emsfb {
	class Rate_Limit { public static $n = array(); public static function hit($s, $k, $w, $l) { $c = (self::$n[$k] ?? 0) + 1; if ($c > $l) return false; self::$n[$k] = $c; return true; } }
	class Client_Ip { public static function limit_key($fid) { return 'ip|' . $fid; } }
}
namespace {
define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
define('EMSFB_PLUGIN_VERSION', '4.3.1');
define('EMSFB_PLUGIN_URL', 'https://site.test/wp-content/plugins/easy-form-builder/');
$GLOBALS['O'] = array(); $GLOBALS['TR'] = array(); $GLOBALS['CALLS'] = array(); $GLOBALS['PLAN'] = true; $GLOBALS['F'] = array(); $GLOBALS['SCRIPTS'] = array();
$GLOBALS['ROW'] = array('emailSupporter' => 'owner@example.test', 'AdnADR' => 1);
function get_option($k, $d = false) { return $GLOBALS['O'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['O'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['O'][$k]); return true; }
function get_setting_Emsfb($m = '') { return json_decode(json_encode($GLOBALS['ROW'])); }
class EfbLcFn { public function set_setting_Emsfb($n, $email = '') { $GLOBALS['ROW'] = array_merge($GLOBALS['ROW'], json_decode(json_encode($n), true)); return true; } }
function get_efbFunction() { return new EfbLcFn(); }
function get_transient($k) { return $GLOBALS['TR'][$k] ?? false; }
function set_transient($k, $v, $t) { $GLOBALS['TR'][$k] = $v; return true; }
function sanitize_text_field($s) { return trim(strip_tags((string) $s)); }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_url_raw($s) { return (string) $s; }
function rest_url($p = '') { return 'https://site.test/wp-json/' . $p; }
function apply_filters($h, $v) { $a = func_get_args(); if (isset($GLOBALS['F'][$h])) foreach ($GLOBALS['F'][$h] as $cb) $a[1] = call_user_func_array($cb, array_slice($a, 1)); return $a[1]; }
function add_filter() {} function add_action() {}
function home_url($p = '') { return 'https://site.test/'; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function efb_plan_at_least_efb($p) { return $GLOBALS['PLAN']; }
function emsfb_json_normalize_efb($s) { return stripslashes((string) $s); }
function is_wp_error($x) { return $x instanceof WP_Error; }
function wp_register_script($h) { $GLOBALS['SCRIPTS'][] = $h; } function wp_enqueue_script($h) {} function wp_localize_script($h, $n, $d) { $GLOBALS['LOC'] = $d; }
function wp_safe_remote_get($url, $args) {
	$GLOBALS['CALLS'][] = array('url' => $url, 'ua' => $args['user-agent'], 'ref' => $args['headers']['Referer']);
	return array('code' => 200, 'body' => json_encode(array('place_id' => 1, 'display_name' => 'Valiasr St, Tehran', 'lat' => '35.7', 'lon' => '51.4', 'address' => array('road' => 'Valiasr', 'city' => 'Tehran', 'state' => 'Tehran', 'postcode' => '1234567890'))));
}
function wp_remote_retrieve_response_code($r) { return $r['code']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
class WP_Error { public $c; public function __construct($c = '', $m = '') { $this->c = $c; } }
class WP_REST_Request { private $p; public function __construct($p) { $this->p = $p; } public function get_param($k) { return $this->p[$k] ?? null; } }
class WP_REST_Response { public $data; public $status; public function __construct($d, $s) { $this->data = $d; $this->status = $s; } }
class EfbLcDb { public $prefix = 'wp_'; public $forms = array(); public function prepare($q, $id) { return (int) $id; } public function get_var($id) { return is_string($id) && strpos($id, 'SELECT setting') === 0 ? json_encode($GLOBALS['ROW']) : ($this->forms[$id] ?? null); } }
$GLOBALS['wpdb'] = new EfbLcDb();
$dir = __DIR__ . '/../vendor/address';
if (!is_readable($dir . '/class-Emsfb-address-lookup.php')) { echo "[SKIP] the Address & Postal add-on is not in vendor/address\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
require_once __DIR__ . '/../includes/class-Emsfb-address-schemes.php';
require_once __DIR__ . '/../includes/class-Emsfb-addon-keys.php';
require_once $dir . '/class-Emsfb-address-lookup.php';
use Emsfb\Address_Lookup as L;
use Emsfb\Address_Schemes as A;

$pass = 0; $fail = 0;
function t($name, $ok, $info = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ($info !== '' ? ': ' . (is_string($info) ? $info : json_encode($info, JSON_UNESCAPED_UNICODE)) : '') . "\n"; } }
$form = function ($keys) { return addslashes(json_encode(array(array('type' => 'form'), array('type' => 'step'), array_merge(array('id_' => 'a', 'type' => 'stateProvince', 'cmp_grp' => 'a', 'cmp_kind' => 'address', 'addr_scheme' => 'ir', 'addr_part' => 'state'), $keys)))); };
$GLOBALS['wpdb']->forms = array(7 => $form(array('addr_locate' => '1')), 8 => $form(array()), 9 => $form(array('addr_lookup' => '1')), 10 => $form(array('addr_locate' => '0')));
$rev = function ($p) { return L::rest_reverse(new WP_REST_Request($p)); };
$tick = function () { $GLOBALS['TR']['efb_geo_lock'] = '0'; };

/* --- core's key --- */
t('core: addr_locate is a group key, "1" / "0" like addr_lookup', in_array('addr_locate', A::KEYS, true) && A::sanitize_key('addr_locate', 'on') === '1' && A::sanitize_key('addr_locate', 'x') === '0' && A::sanitize_key('addr_locate', array()) === '');
t('core: Addon_Keys keeps addr_locate as the Address & Postal add-on\'s', in_array('addr_locate', \Emsfb\Addon_Keys::MANIFEST['AdnADR']['fields']['*'], true));

/* --- the route --- */
t('a form without addr_lookup / addr_locate: 404, nothing sent', $rev(array('lat' => '35.7', 'lon' => '51.4', 'fid' => 8))->status === 404 && $rev(array('lat' => '35.7', 'lon' => '51.4', 'fid' => 10))->status === 404 && !$GLOBALS['CALLS']);
t('geo/search stays closed for a form with only addr_locate', L::rest_search(new WP_REST_Request(array('q' => 'Valiasr', 'fid' => 7)))->status === 404);
$GLOBALS['PLAN'] = false;
t('below Free Plus: 404', $rev(array('lat' => '35.7', 'lon' => '51.4', 'fid' => 7))->status === 404);
$GLOBALS['PLAN'] = true;
t('a latitude out of range or not a number: 400', $rev(array('lat' => '91', 'lon' => '51.4', 'fid' => 7))->status === 400 && $rev(array('lat' => 'x', 'lon' => '51.4', 'fid' => 7))->status === 400);
$r = $rev(array('lat' => '35.6891975', 'lon' => '51.3889736', 'lang' => 'fa-IR', 'fid' => 7));
t('a form with addr_locate: 200, one request, the address parts back', $r->status === 200 && count($GLOBALS['CALLS']) === 1 && $r->data['results'][0]['address']['road'] === 'Valiasr', $r->data);
$u = $GLOBALS['CALLS'][0]['url'];
t('the request: /reverse, 4 decimals only (35.6892, 51.389), zoom 18, jsonv2 with address details, the language', strpos($u, 'https://nominatim.openstreetmap.org/reverse?') === 0 && strpos($u, 'lat=35.6892') !== false && strpos($u, 'lon=51.389&') !== false && strpos($u, '35.68919') === false && strpos($u, 'zoom=18') !== false && strpos($u, 'addressdetails=1') !== false && strpos($u, 'accept-language=fa-IR') !== false, $u);
t('the user agent names the plugin and its page, not the site; the referer is the site', $GLOBALS['CALLS'][0]['ua'] === 'EasyFormBuilder/4.3.1 (+https://wordpress.org/plugins/easy-form-builder/)' && strpos($GLOBALS['CALLS'][0]['ua'], 'site.test') === false && $GLOBALS['CALLS'][0]['ref'] === 'https://site.test/');
$tick();
$r2 = $rev(array('lat' => '35.68921', 'lon' => '51.38898', 'fid' => 7, 'lang' => 'fa-IR'));
t('a position 2 m away: the same rounded key, from the cache, no request', $r2->status === 200 && !empty($r2->data['cached']) && count($GLOBALS['CALLS']) === 1, $r2->data);
t('coord(): 4 decimals, no trailing zero, no "-0"', array(L::coord('35.68919'), L::coord('51.38898'), L::coord('-0.00001'), L::coord('10'), L::coord('-33.86785')) === array('35.6892', '51.389', '0', '10', '-33.8679'));
t('a form with addr_lookup also opens geo/reverse (search results and the button share it)', $rev(array('lat' => '1.5', 'lon' => '2.5', 'fid' => 9))->status === 200);
$GLOBALS['TR']['efb_geo_lock'] = (string) microtime(true);
$r3 = $rev(array('lat' => '40.1', 'lon' => '44.5', 'fid' => 7));
t('one request a second for the site: 429 retry_after 1', $r3->status === 429 && $r3->data['retry_after'] === 1);
$codes = array();
for ($i = 0; $i < 9; $i++) { $tick(); $codes[] = $rev(array('lat' => (string) (10 + $i), 'lon' => '20', 'fid' => 7))->status; }
t('the visitor\'s quota: 10 a minute, then 429', in_array(429, $codes, true) && $codes[0] === 200, $codes);
\Emsfb\Rate_Limit::$n = array();

/* --- efb_geo_service_url --- */
$GLOBALS['F']['efb_geo_service_url'][] = function ($u) { return 'https://geo.example.org/nominatim/'; };
$tick();
$n = count($GLOBALS['CALLS']);
$rev(array('lat' => '48.8584', 'lon' => '2.2945', 'fid' => 7));
t('efb_geo_service_url: the request goes to that service', count($GLOBALS['CALLS']) === $n + 1 && strpos(end($GLOBALS['CALLS'])['url'], 'https://geo.example.org/nominatim/reverse?') === 0, end($GLOBALS['CALLS'])['url']);
$GLOBALS['F']['efb_geo_service_url'] = array(function ($u) { return 'http://plain.example.org'; });
t('… an address that is not https is ignored (the settings\' service)', L::service_url() === 'https://nominatim.openstreetmap.org');
$GLOBALS['F']['efb_geo_service_url'] = array(function ($u) { return array('x'); });
t('… and a value that is not text', L::service_url() === 'https://nominatim.openstreetmap.org');
$GLOBALS['F']['efb_geo_service_url'] = array();
t('the service is never read from the request', !in_array('url', L::PARAMS, true));

/* --- the page --- */
$h = L::group_extra('', array('cmp_grp' => 'g1', 'cmp_kind' => 'address', 'addr_scheme' => 'ir', 'addr_locate' => '1'), 7, array());
t('the block: hidden until the page finds a secure context, a 44 px button, its live status', strpos($h, '<div class="efb efb-addr-locate') === 0 && strpos($h, ' hidden>') !== false && strpos($h, 'class="efb btn btn-darkb text-white efb-adl-go" style="min-height:44px"') !== false && strpos($h, 'role="status" aria-live="polite"') !== false, $h);
t('… the privacy line (through this site) tied to the button, the OpenStreetMap attribution next to it', strpos($h, 'aria-describedby="efb-adl-g1-n"') !== false && strpos($h, 'id="efb-adl-g1-n"') !== false && strpos($h, 'through this site') !== false && strpos($h, 'openstreetmap.org/copyright') !== false && strpos($h, 'OpenStreetMap contributors') !== false);
t('… no search box when only addr_locate is on', strpos($h, 'efb-addr-lookup') === false);
$both = L::group_extra('', array('cmp_grp' => 'g1', 'cmp_kind' => 'address', 'addr_scheme' => 'ir', 'addr_locate' => '1', 'addr_lookup' => '1'), 7, array());
t('both on: the button and the search box', strpos($both, 'efb-addr-locate') !== false && strpos($both, 'efb-addr-lookup') !== false);
L::save(array('mode' => 'direct', 'url' => 'https://geo.example.org'));
$h = L::group_extra('', array('cmp_grp' => 'g1', 'cmp_kind' => 'address', 'addr_scheme' => 'ir', 'addr_locate' => '1'), 7, array());
t('direct mode: the service for the browser, its own privacy line; the route answers 404', strpos($h, 'data-url="https://geo.example.org"') !== false && strpos($h, 'to find your address.') !== false && strpos($h, 'through this site') === false && $rev(array('lat' => '1', 'lon' => '2', 'fid' => 7))->status === 404);
L::save(array('mode' => 'off', 'url' => ''));
t('off: no button', L::group_extra('', array('cmp_grp' => 'g1', 'cmp_kind' => 'address', 'addr_locate' => '1'), 7, array()) === '');
L::save(array('mode' => 'proxy', 'url' => ''));
$GLOBALS['PLAN'] = false;
t('below Free Plus: no button', L::group_extra('', array('cmp_grp' => 'g1', 'cmp_kind' => 'address', 'addr_locate' => '1'), 7, array()) === '');
$GLOBALS['PLAN'] = true;
$deps = L::enqueue_public(array(), '[{\"type\":\"form\"},{\"cmp_grp\":\"a\",\"addr_locate\":\"1\"}]');
t('the page code for a form with addr_locate, with the state texts', in_array('efb-adr-lookup-js', $deps, true) && isset($GLOBALS['LOC']['text']['locDenied'], $GLOBALS['LOC']['text']['locTimeout'], $GLOBALS['LOC']['text']['locPartial'], $GLOBALS['LOC']['text']['none'], $GLOBALS['LOC']['text']['busy'], $GLOBALS['LOC']['text']['fail']));
t('… not for a form with addr_locate "0"', L::enqueue_public(array(), '[{\"cmp_grp\":\"a\",\"addr_locate\":\"0\"}]') === array());

/* --- registry --- */
$cap = A::capabilities(array('features' => array()));
$cap = L::capabilities($cap);
$e = $cap['features']['setting:addr_locate'] ?? array();
t('registry: setting:addr_locate, Free Plus, AdnADR, the route, consent on a click', ($e['package'] ?? '') === 'free_plus' && ($e['addon'] ?? '') === 'AdnADR' && ($e['form_keys'] ?? null) === array('addr_locate') && strpos($e['route'] ?? '', 'geo/reverse') !== false && strpos($e['consent'] ?? '', 'click') !== false && ($e['available_now'] ?? null) === true, $e);
t('registry: core lists addr_locate under needs_addon', ($cap['name_address']['needs_addon']['addr_locate'] ?? '') === 'AdnADR');

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
}
