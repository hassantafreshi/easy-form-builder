<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * The page a message may link to (Notify_Queue::page() / link() / referer(), a draft's and a payment's page), on the real
 * WordPress of the e2e site (skips without it). The browser's word for it is taken only when it is an address of this
 * site (its folder, its port), no screen or file of WordPress or of another program beside it, and no query of it names a
 * post this visitor may not open. Everything else, archives and language folders too, stays byte for byte; a path that
 * leads to a post not for this visitor is answered like one that leads to nothing.
 *
 * Makes its own posts and removes them; options are filtered in this process only.
 * Run: EFB_E2E_SITE_DIR=… php tests/test-track-link-page-wp.php
 */
require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load();
if (!is_readable($wp_load)) { echo "[SKIP] WordPress bootstrap was not found at {$wp_load}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
ob_start();
require_once $wp_load;
$passed = 0; $failed = 0;
function t($label, $got, $want) { global $passed, $failed; if ($got === $want) { $passed++; echo "[PASS] $label\n"; return; } $failed++; $d = array(); foreach ((array) $want as $k => $w) if (($got[$k] ?? null) !== $w) $d[] = array('got' => $got[$k] ?? null, 'want' => $w); echo "[FAIL] $label\n  " . json_encode($d ?: $got, 320) . "\n"; }
$NQ = '\\Emsfb\\Notify_Queue';
register_post_type('tlpbook', array('public' => true, 'has_archive' => 'tlp-books', 'rewrite' => array('slug' => 'tlp-books')));
$ids = array(); $dir = $shop = $dot = '';
register_shutdown_function(function () use (&$ids, &$dir, &$shop, &$dot) { foreach ($ids as $i) wp_delete_post($i, true); if ($shop === '') return; unlink("$shop/index.php"); unlink($dot); rmdir("$shop-hid"); for ($d = $shop; strlen($d) >= strlen($dir); $d = dirname($d)) rmdir($d); });
$mk = function ($s, $more = array()) use (&$ids) { return $ids[] = (int) wp_insert_post($more + array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => $s, 'post_name' => $s, 'post_content' => 'x')); };
$page = $mk('tlp-form'); $draft = $mk('tlp-draft', array('post_status' => 'draft')); $mk('tlp-future', array('post_status' => 'future', 'post_date' => gmdate('Y-m-d H:i:s', time() + 9 * DAY_IN_SECONDS))); $mk('tlp-shop-hid', array('post_status' => 'private')); $private = $mk('tlp-private', array('post_status' => 'private')); $secret = $mk('tlp-secret', array('post_password' => 'x'));
$mk('tlp-private-post', array('post_status' => 'private', 'post_type' => 'post')); $mk('tlp-post', array('post_type' => 'post')); $mk('tlp-secret-post', array('post_password' => 'x', 'post_type' => 'post')); $mk('tlp-book', array('post_type' => 'tlpbook')); $mk('tlp-private-book', array('post_type' => 'tlpbook', 'post_status' => 'private')); $mk('فرم-tlp'); $mk('wp-admin', array('post_parent' => $page));
$pl = '';
add_filter('pre_option_permalink_structure', function () use (&$pl) { return $pl; });
add_filter('pre_option_rewrite_rules', function () use (&$pl) { static $r = array(); if ($pl === '') return ''; if (!isset($r[$pl])) { $r[$pl] = array(); $GLOBALS['wp_rewrite']->matches = 'matches'; $r[$pl] = $GLOBALS['wp_rewrite']->rewrite_rules(); } return $r[$pl]; });
$mode = function ($s) use (&$pl) { $pl = $s; $GLOBALS['wp_rewrite']->init(); foreach (array('category', 'post_tag') as $x) { $o = get_taxonomy($x); $o->add_rewrite_rules(); } $o = get_post_type_object('tlpbook'); $o->add_rewrite_rules(); };
$H = home_url('/'); $O = preg_replace('#^(https?://[^/]+).*$#', '$1', $H);
unset($_SERVER['HTTP_REFERER']);
$dir = rtrim(get_temp_dir(), '/') . '/tlp-' . getmypid(); $path = (string) wp_parse_url($H, PHP_URL_PATH); $shop = $dir . $path . 'tlp-shop';
mkdir($shop, 0700, true); touch("$shop/index.php"); touch($dot = "$dir{$path}.tlp"); mkdir("$shop-hid"); $_SERVER['DOCUMENT_ROOT'] = $dir;
$each = function ($list) use ($NQ) { $o = array(); foreach ($list as $u) $o[$u] = $NQ::page($u, ''); return $o; };
$keep = function ($label, $list) use ($each) { t($label, $each($list), array_combine($list, $list)); };
$home = function ($label, $list) use ($each, $H) { t($label, $each($list), array_fill_keys($list, $H)); };

$mode('/%postname%/');
$keep('pretty: pages, posts, a post type, a part of a page, any query: as they were sent', array($H, "{$H}tlp-form/", "{$H}tlp-form", "{$H}tlp-form/#x", "{$H}tlp-form/?a=b%20c&lang=fa", "{$H}tlp-form/2/", "{$H}tlp-post/", "{$H}tlp-books/tlp-book/", $H . rawurlencode('فرم-tlp') . '/', "{$H}index.php/tlp-form/", "{$H}tlp-form/wp-admin/", "$H?page_id=$page", "$H?a=1"));
$keep('pretty: what names no post: archives, a language folder, a virtual page', array("{$H}tlp-books/", "{$H}category/uncategorized/", "{$H}fr/kontakt/", "{$H}page/2/", "$H?s=tlp", "{$H}wp-content-guide/"));
$twin = function ($list, $a, $b) use ($each) { $x = array(); foreach ($list as $u) $x[] = str_ireplace($a, $b, $u); return array_values($each($x)) === $x && array_values($each($list)) === $list; };
t('pretty: a private, draft, scheduled or password post is answered like an address with nothing behind it', $twin($l = array("{$H}tlp-private/", "{$H}tlp-private", "{$H}tlp-private/#x", "{$H}TLP-Private/", "{$H}tlp%2Dprivate/", "{$H}index.php/tlp-private/", "{$H}tlp-private/2/", "{$H}tlp-secret/", "{$H}tlp-private-post/", "{$H}tlp-secret-post/", "{$H}tlp-books/tlp-private-book/", "{$H}tlp-draft/", "{$H}tlp-future/", "{$H}tlp-private/?a=1"), 'tlp-', 'tlp-none-'), true);
t('… also where a payment or a saved form comes back to', array_map(array($NQ, 'back'), $l) === $l && \Emsfb\Drafts::page_of($l[0]) === $l[0], true);
t('… and beside a folder of that name', array_values($each(array("{$H}tlp-shop-hid/", "{$H}tlp-shop/"))), array($H, $H));
$home('a name that starts with a dot, there or not', array("{$H}.tlp", "{$H}.tlp-none", "{$H}.tlp/", "{$H}%2Etlp-none/x", "{$H}a/.tlp-none/"));
$home('a screen or a file of WordPress, however it is written', array("{$H}wp-login.php?action=logout", "{$H}wp-login%2Ephp?action=logout", "{$H}wp-login.php#x", "{$H}WP-Login.php", "{$H}wp-admin", "{$H}wp-admin/#x", "{$H}WP-ADMIN/admin.php?page=x", "{$H}/wp-admin/", "{$H}wp%2Dadmin/", "{$H}x/../wp-admin/", "{$H}wp-content/uploads/x.html", "{$H}wp-includes/x", "{$H}wp-json/x", "{$H}wp-cron.php", "{$H}xmlrpc.php", "{$H}index.php/wp-json/x", "$H?rest_route=/x"));
$home('another program beside WordPress, a file, another port', array("{$H}tlp-shop/", "{$H}tlp-shop/x/../", "{$H}tlp-shop/index.php", preg_replace('#^(https?://[^/:]+)(:\d+)?#', '$1:9', "{$H}tlp-form/")));
t('a query that names another post is cut off a page', $each(array("{$H}tlp-form/?page_id=$private", "{$H}tlp-form/?name=tlp-private")), array("{$H}tlp-form/?page_id=$private" => "{$H}tlp-form/", "{$H}tlp-form/?name=tlp-private" => "{$H}tlp-form/"));
foreach (array('https://evil.example/x/', '//evil.example/', "$O.evil.example/") as $u) $foreign[$u] = $u;
t('another site\'s address stays as it is: the submission refuses it', $each(array_keys($foreign)), $foreign);

$mode('');
$keep('plain: a public post, its type\'s address, another query', array("$H?page_id=$page", "$H?page_id=$page&x=1#p", "$H?tlpbook=tlp-book", "$H?cat=1", "$H?pagename=tlp-form"));
$home('plain: any name of a post that is not public', array("$H?page_id=$private", "$H?p=$draft", "$H?page_id=$page&p=$draft", "$H?p=$page&page_id=$private", "$H?pagename=tlp-private", "$H?name=tlp-private-post", "$H?tlpbook=tlp-private-book", "$H?attachment_id=$secret", "$H?page_id[]=$private", "$H?page%5Fid=$private"));

// WordPress in a folder of a host that has other sites.
$mode('/%postname%/');
$sub = function () use ($O) { return "$O/sub"; };
add_filter('pre_option_home', $sub); add_filter('pre_option_siteurl', $sub);
$S = "$O/sub/";
$keep('in a folder: its pages', array($S, "$O/sub", "{$S}tlp-form/", "{$S}index.php/tlp-form/", "{$S}fr/x/"));
t('in a folder: another folder of the host, the host itself, a way out of the folder', $each($l = array("$O/other/", "$O/", "$O/subway/", "$O/wp-login.php", "{$S}../other/", "{$S}%2e%2e/other/", "{$S}.tlp-none/", "{$S}wp-login%2Ephp")), array_fill_keys($l, $S));
t('… also for an entry stored with one (link()), a reply\'s referer and a draft\'s page', array($NQ::link("$O/other/"), $NQ::link("{$S}tlp-form/?a=1"), $NQ::referer("{$S}tlp-form/", "$O/other/"), $NQ::referer("{$S}tlp-form/", "{$S}tlp-post/"), \Emsfb\Drafts::page_of("$O/other/"), \Emsfb\Drafts::page_of("{$S}tlp-form/?a=1&efb_resume=x")), array($S, "{$S}tlp-form/?a=1", "{$S}tlp-form/", "{$S}tlp-post/", '', "{$S}tlp-form/?a=1"));
remove_filter('pre_option_home', $sub); remove_filter('pre_option_siteurl', $sub);
$sub = function () use ($O) { return "$O/.dev/sub"; };
add_filter('pre_option_home', $sub); add_filter('pre_option_siteurl', $sub);
$keep('in a folder whose own name starts with a dot: its pages', array("$O/.dev/sub/", "$O/.dev/sub/tlp-form/", "$O/.dev/sub/fr/x/"));
t('… and such a name inside it', $NQ::page("$O/.dev/sub/.tlp-none", ''), "$O/.dev/sub/");
remove_filter('pre_option_home', $sub); remove_filter('pre_option_siteurl', $sub);

// Members' pages: a private page's own reader keeps its address.
$admin = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));
wp_set_current_user((int) ($admin[0] ?? 0));
$keep('signed in as somebody who may read it: a private page', array("{$H}tlp-private/", "$H?page_id=$private"));
t('… a draft does not count for them either', $NQ::page("$H?page_id=$draft", ''), $H);
$b = method_exists($NQ, 'back');
t('… but they come back from a test payment to its preview', $b ? $NQ::back("$H?page_id=$draft&preview=true") : '', "$H?page_id=$draft&preview=true");
wp_set_current_user(0);
t('back from the bank: a page as it was sent, never a draft, a screen or another host', $b ? array_map(array($NQ, 'back'), array("{$H}tlp-form/?a=1#x", "$H?page_id=$draft&preview=true", "{$H}wp-login%2Ephp?action=logout", "https://evil.example{$path}tlp-form/", 'https://evil.example/wp-admin/')) : '', array("{$H}tlp-form/?a=1#x", $H, $H, "{$H}tlp-form/", $H));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
