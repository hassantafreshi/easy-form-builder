<?php
/**
 * An add-on's package and the server's answers, without WordPress (stubs, ZipArchive for unzip_file()).
 *  A. The package link: the plugin's own servers over https only (an http link is asked over https), no sign-in part, no
 *     other port, a .zip; a redirect only to the same servers; the add-on server this site itself sets is taken as it is.
 *  B. The package: it goes into the folder of the add-on that was asked for, whatever the file is called; a checksum in
 *     the answer has to match; an older package leaves a newer, complete add-on as it is (a broken one is put back).
 *  C. The host this site tells the licence and add-on servers is its own (siteurl / home, or the one the activation code
 *     was made for), not whatever the request names.
 *  D. The renew link of an "expired" answer goes through Renewal_Reminder::safe_renew_url().
 *  E. files_refusal(): WordPress' own rules decide who may change the add-ons' files.
 *
 * Run: php tests/test-addon-package-checks.php
 */
define('ABSPATH', sys_get_temp_dir() . '/efb-pkg-' . getmypid() . '/wp/');
define('EMSFB_PLUGIN_DIRECTORY', sys_get_temp_dir() . '/efb-pkg-' . getmypid() . '/plugin/');
define('EMSFB_PLUGIN_VERSION', '4.3.2');
define('EMSFB_SERVER_URL', 'https://whitestudio.team');
define('DAY_IN_SECONDS', 86400);
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . json_encode($expected) . ', got ' . json_encode($actual) . "\n";
	$failed++;
}
if (!class_exists('ZipArchive')) { echo "[SKIP] ZipArchive is not available\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
register_shutdown_function(function () { shell_exec('rm -rf ' . escapeshellarg(dirname(EMSFB_PLUGIN_DIRECTORY))); });
@mkdir(ABSPATH . 'wp-admin/includes', 0777, true);
file_put_contents(ABSPATH . 'wp-admin/includes/file.php', "<?php\n");
@mkdir(EMSFB_PLUGIN_DIRECTORY . 'vendor', 0777, true);

class WP_Error { public $c; public $m; public function __construct($c = '', $m = '') { $this->c = $c; $this->m = $m; } public function get_error_code() { return $this->c; } public function get_error_message() { return $this->m; } }
$opt = array('siteurl' => 'https://example.test', 'home' => 'https://www.example.test'); $rights = array('mods' => true, 'multi' => false, 'cap' => true); $hooks = array(); $zip = ''; $asked = array(); $hop = '';
function is_wp_error($x) { return $x instanceof WP_Error; }
function esc_html__($s, $d = '') { return $s; }
function __($s, $d = '') { return $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_url($u) { return esc_url_raw($u); }
function esc_url_raw($u) { return preg_match('~^(https?|ftp):~i', (string) $u) || strpos((string) $u, '//') === 0 ? (string) $u : ''; }
function wp_parse_url($u, $c = -1) { return parse_url((string) $u, $c); }
function set_url_scheme($u, $s = null) { return preg_replace('#^\w+://#', $s . '://', $u); }
function untrailingslashit($s) { return rtrim((string) $s, '/\\'); }
function trailingslashit($s) { return untrailingslashit($s) . '/'; }
function sanitize_text_field($s) { return is_string($s) ? trim(strip_tags($s)) : ''; }
function wp_unslash($v) { return $v; }
function get_option($k, $d = false) { global $opt; return array_key_exists($k, $opt) ? $opt[$k] : $d; }
function get_locale() { return 'en_US'; }
function home_url($p = '') { return get_option('home') . $p; }
function site_url($p = '') { return get_option('siteurl') . $p; }
function apply_filters($h, $v) { return $v; }
function add_action($h, $f, $p = 10, $n = 1) { global $hooks; $hooks[$h][] = $f; }
function add_filter($h, $f, $p = 10, $n = 1) { add_action($h, $f); }
function remove_action($h, $f, $p = 10) { global $hooks; $hooks[$h] = array_filter(isset($hooks[$h]) ? $hooks[$h] : array(), function ($x) use ($f) { return $x !== $f; }); }
function wp_normalize_path($p) { return str_replace('\\', '/', (string) $p); }
function wp_mkdir_p($d) { return is_dir($d) || @mkdir($d, 0777, true); }
function wp_generate_password($n = 12, $a = true, $b = false) { return substr(bin2hex(random_bytes($n)), 0, $n); }
function wp_delete_file($f) { @unlink($f); }
function WP_Filesystem() { $GLOBALS['wp_filesystem'] = new stdClass(); return true; }
function wp_opcache_invalidate_directory($d) {}
function wp_is_file_mod_allowed($c) { return $GLOBALS['rights']['mods']; }
function is_multisite() { return $GLOBALS['rights']['multi']; }
function current_user_can($c) { return $c === 'install_plugins' && $GLOBALS['rights']['cap']; }
function unzip_file($z, $to) { $a = new ZipArchive(); if ($a->open($z) !== true) return new WP_Error('incompatible_archive', 'x'); $ok = $a->extractTo($to); $a->close(); return $ok ? true : new WP_Error('x', 'x'); }
/** Core's download_url(): $hop is where the server redirects to (WordPress' own redirect hook decides). */
function download_url($url, $timeout = 300, $signature = false) {
	global $zip, $asked, $hop, $hooks;
	$asked[] = $url;
	if ($hop !== '') {
		try { foreach (isset($hooks['requests-requests.before_redirect']) ? $hooks['requests-requests.before_redirect'] : array() as $f) $f($hop); } catch (Exception $e) { return new WP_Error('http_request_failed', $e->getMessage()); }
		$asked[] = $hop;
	}
	$tmp = tempnam(sys_get_temp_dir(), 'efbpkg');
	copy($zip, $tmp);
	return $tmp;
}
eval('namespace WpOrg\Requests; class Exception extends \Exception { public function __construct($m, $type = "", $data = null, $code = 0) { parent::__construct($m, $code); } }');
function get_efbFunction() { static $f = null; if (!$f) $f = new Efb_Pkg_Fn(); return $f; }

$inc = __DIR__ . '/../includes/';
require_once $inc . 'functions.php';
require_once $inc . 'class-Emsfb-addon-catalog.php';
require_once $inc . 'class-Emsfb-addon-installer.php';
require_once $inc . 'class-Emsfb-renewal-reminder.php';
class Efb_Pkg_Fn extends efbFunction { public function __construct() {} }
use Emsfb\Addon_Installer as I;
use Emsfb\Addon_Catalog as C;
$fn = get_efbFunction();

/* A. The link. */
$link = function ($u, $any = false) use ($fn) { $r = $fn->normalize_addon_download_url_efb($u, $any); return is_wp_error($r) ? 'refused' : $r; };
$ok = 'https://whitestudio.team/source/files/zip/v4/payplug.zip';
t('A1 the server\'s own https link is used as it is', $link($ok), $ok);
t('A2 ... also with a query, on www. and with the standard port', array($link($ok . '?u=1'), $link('https://www.whitestudio.team/a.zip'), $link('https://whitestudio.team:443/a.zip')), array($ok . '?u=1', 'https://www.whitestudio.team/a.zip', 'https://whitestudio.team:443/a.zip'));
t('A3 an http link of the server is asked over https', $link('http://whitestudio.team/a.zip'), 'https://whitestudio.team/a.zip');
t('A4 another scheme, port, sign-in part, host or file type is not used', array($link('ftp://whitestudio.team/a.zip'), $link('//whitestudio.team/a.zip'), $link('https://whitestudio.team:444/a.zip'), $link('http://whitestudio.team:8080/a.zip'), $link('https://u:p@whitestudio.team/a.zip'), $link('https://whitestudio.team@files.example/a.zip'), $link('https://files.example/a.zip'), $link('https://whitestudio.team/a.php'), $link('')), array_fill(0, 9, 'refused'));
t('A5 a redirect\'s target may have another file name, not another host', array($link('https://whitestudio.team/file?id=1', true), $link('https://files.example/file?id=1', true)), array('https://whitestudio.team/file?id=1', 'refused'));

/* B. The package. */
$mk = function (array $files) { $p = tempnam(sys_get_temp_dir(), 'efbzip'); $z = new ZipArchive(); $z->open($p, ZipArchive::OVERWRITE | ZipArchive::CREATE); foreach ($files as $k => $v) $z->addFromString($k, $v); $z->close(); return $p; };
$e = C::get('AdnPPG');
$pkg = function ($version, $dir = null) use ($mk, $e) { $f = array(); foreach (array_unique(array_merge($e['files'], array($e['version_file']))) as $x) $f[substr($x, 7)] = '<?php // ' . $version; $f[substr($e['version_file'], 7)] = "<?php\ndefine('EFB_PAYPLUG_VERSION', '{$version}');\n"; return $mk($f); };
$have = function () { clearstatcache(); return C::files_present('AdnPPG') ? C::installed_version('AdnPPG') : ''; };
$put = function ($addon, $sha = '', $url = null) use ($ok) { global $asked; $asked = array(); $r = I::download_and_install($url === null ? $ok : $url, $addon, $sha); return is_wp_error($r) ? $r->get_error_code() : $r; };
$zip = $pkg('1.0.0');
t('B1 a package is installed', array($put('AdnPPG'), $have()), array(true, '1.0.0'));
@mkdir(EMSFB_PLUGIN_DIRECTORY . 'vendor/composer', 0777, true);
file_put_contents(EMSFB_PLUGIN_DIRECTORY . 'vendor/composer/keep.php', '<?php // keep');
$zip = $mk(array('composer/other.php' => '<?php'));
$r = $put('AdnPPG', '', 'https://whitestudio.team/composer.zip');
t('B2 a file of another name never replaces another folder: the add-on\'s own folder has to be in it', array($r, is_file(EMSFB_PLUGIN_DIRECTORY . 'vendor/composer/keep.php'), $have()), array('addon_package_invalid', true, '1.0.0'));
$zip = $pkg('1.0.1');
t('B3 ... and a package with the add-on\'s folder is installed whatever its file is called', array($put('AdnPPG', '', 'https://whitestudio.team/latest-package.zip'), $have()), array(true, '1.0.1'));
t('B4 an unknown add-on, or one without files, is refused before a download', array($put('AdnNOP'), $asked, $put('AdnATC'), $asked, $put('', '', 'https://whitestudio.team/composer.zip'), $asked), array('addon_folder_invalid', array(), 'addon_folder_invalid', array(), 'addon_folder_invalid', array()));
t('B5 an older caller (the link alone) still installs the add-on the file is named after', array($put(''), $have()), array(true, '1.0.1'));
$zip = $pkg('1.0.2');
t('B6 a checksum that does not fit: refused, the add-on stays', array($put('AdnPPG', str_repeat('0', 64)), $have(), $put('AdnPPG', array('x')), $have()), array('addon_checksum', '1.0.1', 'addon_checksum', '1.0.1'));
t('B7 ... one that fits (in any case) is installed', array($put('AdnPPG', strtoupper(hash_file('sha256', $zip))), $have()), array(true, '1.0.2'));
$zip = $pkg('0.9.0');
t('B8 an older package leaves the newer add-on as it is', array($put('AdnPPG'), $have()), array(true, '1.0.2'));
unlink(EMSFB_PLUGIN_DIRECTORY . $e['files'][0]);
$put('AdnPPG');
t('B9 ... but puts back an add-on whose files are missing', $have(), '0.9.0');
$zip = $pkg('1.0.2');
$hop = 'https://files.example/payplug.zip';
$r = $put('AdnPPG');
t('B10 a redirect to another host is not followed', array($r, in_array($hop, $asked, true), $have()), array('download_failed', false, '0.9.0'));
$hop = 'http://whitestudio.team/payplug.zip';
t('B11 ... nor one to plain http', array($put('AdnPPG'), $have()), array('download_failed', '0.9.0'));
$hop = 'https://easyformbuilder.ir/files?id=7';
t('B12 ... one between the plugin\'s own servers is', array($put('AdnPPG'), $have(), array_filter(isset($hooks['requests-requests.before_redirect']) ? $hooks['requests-requests.before_redirect'] : array())), array(true, '1.0.2', array()));
$hop = '';

/* C. The site's host. */
$host = function ($request, $siteurl, $home, $code = '') use ($fn) { global $opt; $opt['siteurl'] = $siteurl; $opt['home'] = $home; if ($request === null) unset($_SERVER['HTTP_HOST']); else $_SERVER['HTTP_HOST'] = $request; return method_exists($fn, 'site_host_efb') ? $fn->site_host_efb($code) : 'missing'; };
t('C1 the site\'s own host', $host('example.test', 'https://example.test', 'https://example.test'), 'example.test');
t('C2 a request that names another host does not change it (also from a scheduled task without one)', array($host('other.example', 'https://example.test', 'https://example.test', md5('example.test') . '@x'), $host(null, 'https://example.test', 'https://example.test')), array('example.test', 'example.test'));
t('C3 a code made for www. or for home while siteurl differs: the host it was made for', array($host('other.example', 'https://wp.example.test', 'https://www.example.test', md5('example.test') . '@x'), $host('other.example', 'https://wp.example.test', 'https://www.example.test', md5('www.example.test') . '@x')), array('www.example.test', 'www.example.test'));
t('C4 a second domain of the site with its own code is told as before', $host('Shop.example', 'https://example.test', 'https://example.test', md5('shop.example') . '@x'), 'shop.example');
t('C5 the port of a test site stays (the licence row may hold it), a standard one goes', array($host('127.0.0.1:8080', 'http://127.0.0.1:8080', 'http://127.0.0.1:8080'), $host('example.test', 'https://example.test:443', 'https://example.test:443')), array('127.0.0.1:8080', 'example.test'));
$src = (string) file_get_contents($inc . 'functions.php') . file_get_contents($inc . 'admin/class-Emsfb-admin.php');
t('C6 the licence request, the install and the recovery all use it', array(strpos($src, "'domain' => \$this->site_host_efb(\$ac)") !== false, strpos($src, '$_server_name = get_efbFunction()->site_host_efb();') !== false, strpos($src, 'addon_request_host_efb($this->site_host_efb())') !== false), array(true, true, true));

/* D. The renew link. */
$opt['emsfb_pro_activeCode'] = md5('example.test') . '@secret';
$renew = function ($l) { return method_exists('Emsfb\Renewal_Reminder', 'answer_renew_url') ? \Emsfb\Renewal_Reminder::answer_renew_url($l, 'https://whitestudio.team') : 'missing'; };
$fallback = \Emsfb\Renewal_Reminder::fallback_renew_url('https://whitestudio.team');
t('D1 the server\'s own renew link is shown', $renew('https://whitestudio.team/renew?p=5'), 'https://whitestudio.team/renew?p=5');
t('D2 a link to another host, without https, or with the activation code in it is not: the fallback is', array($renew('https://files.example/renew'), $renew('http://whitestudio.team/renew'), $renew('https://whitestudio.team/renew?c=' . rawurlencode($opt['emsfb_pro_activeCode'])), $renew(''), $renew(array('x'))), array_fill(0, 5, $fallback));

/* E. Who may change the files. */
$why = function ($mods, $multi, $cap) { global $rights; $rights = array('mods' => $mods, 'multi' => $multi, 'cap' => $cap); return method_exists('Emsfb\Addon_Installer', 'files_refusal') ? I::files_refusal() : 'missing'; };
t('E1 an ordinary site: the administrator may (even where a role editor took install_plugins away)', array($why(true, false, true), $why(true, false, false)), array('', ''));
t('E2 a site whose files are locked: nobody', array($why(false, false, true), $why(false, true, true)), array('locked', 'locked'));
t('E3 a network: its administrator may, a site\'s administrator may not', array($why(true, true, true), $why(true, true, false)), array('', 'network'));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
