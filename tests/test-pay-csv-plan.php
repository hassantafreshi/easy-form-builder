<?php
/**
 * QA r6 G1-5: "Download CSV" on the Free plan. Before: the button led to a blank WordPress page with
 * "Downloading payments is part of Free Plus." and HTTP 403. Now:
 *  - the list shows the button locked (a lock icon, "Free Plus" said plainly); it opens the Payments list again with
 *    a notice next to it that says what unlocks it, with the way to activate Free Plus (the F18 upgrade dialog);
 *  - the download address itself (an old bookmark, a copied link) sends the owner to the same notice (no 403 page);
 *  - a missing capability or a wrong nonce is still refused (403); on Free Plus the file downloads as before.
 *
 * Run: php tests/test-pay-csv-plan.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
function __($s, $d = null) { return $s; }
function esc_html__($s, $d = null) { return htmlspecialchars($s, ENT_QUOTES); }
function esc_attr__($s, $d = null) { return htmlspecialchars($s, ENT_QUOTES); }
function _x($s, $c, $d = null) { return $s; }
function _n($a, $b, $n, $d = null) { return $n == 1 ? $a : $b; }
require __DIR__ . '/pay-test-db.php';
$t = 'efb_pay_t';
$GLOBALS['efb_cap'] = true; $GLOBALS['efb_nonce_ok'] = true; $GLOBALS['efb_plan'] = false;
function efb_plan_at_least_efb($need) { return $GLOBALS['efb_plan']; }
if (!function_exists('add_submenu_page')) { function add_submenu_page($p, $a, $b, $cap, $slug) { return $slug; } }
if (!function_exists('current_user_can')) { function current_user_can($c) { return $GLOBALS['efb_cap']; } }
if (!function_exists('admin_url')) { function admin_url($p = '') { return 'https://site.example/wp-admin/' . $p; } }
class EfbDie extends Exception { public $code_; public function __construct($m, $c) { parent::__construct((string) $m); $this->code_ = $c; } }
class EfbRedirect extends Exception { public $to; public function __construct($to) { parent::__construct('redirect'); $this->to = $to; } }
if (!function_exists('wp_die')) { function wp_die($m = '', $c = 500) { throw new EfbDie($m, is_array($c) ? ($c['response'] ?? 500) : $c); } }
if (!function_exists('wp_safe_redirect')) { function wp_safe_redirect($to, $s = 302) { throw new EfbRedirect($to); } }
if (!function_exists('check_admin_referer')) { function check_admin_referer($a = -1, $n = '_wpnonce') { if (!$GLOBALS['efb_nonce_ok']) throw new EfbDie('The link you followed has expired.', 403); return 1; } }
if (!function_exists('wp_nonce_url')) { function wp_nonce_url($u, $a = -1) { return $u . (strpos($u, '?') === false ? '?' : '&') . '_wpnonce=nonce'; } }
if (!function_exists('nocache_headers')) { function nocache_headers() {} }
if (!function_exists('selected')) { function selected($a, $b, $e = true) { return (string) $a === (string) $b ? ' selected="selected"' : ''; } }
if (!function_exists('checked')) { function checked($a, $b, $e = true) { return (string) $a === (string) $b ? ' checked="checked"' : ''; } }
if (!function_exists('get_user_locale')) { function get_user_locale() { return 'en_US'; } }
if (!function_exists('wp_create_nonce')) { function wp_create_nonce($a) { return 'nonce'; } }
if (!function_exists('wp_nonce_field')) { function wp_nonce_field($a) { echo '<input type="hidden" name="_wpnonce" value="nonce">'; } }
if (!function_exists('wp_print_inline_script_tag')) { function wp_print_inline_script_tag($js) { echo '<script>' . $js . '</script>'; } }
if (!function_exists('number_format_i18n')) { function number_format_i18n($n, $d = 0) { return number_format((float) $n, $d); } }
if (!function_exists('absint')) { function absint($n) { return abs((int) $n); } }
if (!function_exists('wp_unslash')) { function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; } }
if (!function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($s) { return strip_tags((string) $s); } }
if (!function_exists('get_current_screen')) { function get_current_screen() { return null; } }

efb_pay_test_load();
require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-frontend.php';
require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-legacy-migration.php';
require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-admin.php';
require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-admin-extra.php';
use Emsfb\Payments\Admin;
use Emsfb\Payments\Export;
use Emsfb\Payments\Registry;
use Emsfb\Payments\Store;

$db = $GLOBALS['wpdb'] = new EfbPayTestDb();
$db->create_payment_tables();
Registry::reset();
$p = Store::insert(array('form_id' => 7, 'gateway' => 'stripecheckout', 'mode' => 'test', 'amount_minor' => 2500, 'currency' => 'USD', 'track' => 'EFB12345', 'payer_email' => 'payer@example.test', 'method' => 'card', 'attempt_key' => 'k-1'));
$db->update('wp_emsfb_pmt_', array('status' => 'paid'), array('id' => is_array($p) ? (int) $p['id'] : (int) $p));
$page = function ($get) { $_GET = $get; ob_start(); try { Admin::page(); } catch (Exception $e) { ob_end_clean(); return 'DIED ' . $e->getMessage(); } return ob_get_clean(); };
$dl = function ($get) { $_GET = $get; ob_start(); try { Export::download(); $r = array('file'); } catch (EfbRedirect $e) { $r = array('redirect', $e->to); } catch (EfbDie $e) { $r = array('die', $e->code_, $e->getMessage()); } ob_end_clean(); return $r; };
$csv = function ($html) { return preg_match('#<a [^>]*class="[^"]*efb-pay-csv[^"]*"[^>]*>.*?</a>#s', $html, $m) ? $m[0] : ''; };

echo "\n=== Free plan\n";
$GLOBALS['efb_plan'] = false;
$html = $page(array('page' => 'Emsfb_payments'));
$b = $csv($html);
$t('1 the list shows the button, locked: no download address, a lock icon, Free Plus said in its name', array($b !== '', strpos($b, 'admin-post.php') === false, strpos($b, 'dashicons-lock') !== false, strpos($b, 'Free Plus') !== false), array(true, true, true, true));
$t('1 it opens the Payments list again with the notice (efb_csv=plan, at the notice)', (bool) preg_match('#href="[^"]*page=Emsfb_payments[^"]*efb_csv=plan[^"]*\#efb-pay-csv-plan"#', $b), true);
$t('1 no notice until it is asked for', strpos($html, 'data-code="pay_csv_plan"') === false, true);
$html = $page(array('page' => 'Emsfb_payments', 'efb_csv' => 'plan', 'status' => 'paid'));
$n = preg_match('#<div [^>]*data-code="pay_csv_plan"[^>]*>.*?</div>#s', $html, $m) ? $m[0] : '';
$t('2 the notice: role=status, id efb-pay-csv-plan, says what unlocks it, links to Activate Free Plus (the upgrade dialog)', array(strpos($n, 'role="status"') !== false, strpos($n, 'id="efb-pay-csv-plan"') !== false, strpos($n, 'Downloading payments is part of Free Plus.') !== false, (bool) preg_match('#href="[^"]*efb_upgrade=setting:pay_csv[^"]*"[^>]*>Activate Free Plus</a>#', $n)), array(true, true, true, true));
$t('2 the list is still there (the filters kept)', array(strpos($html, 'EFB12345') !== false, strpos($html, '<option value="paid" selected') !== false), array(true, true));
$r = $dl(array('action' => 'efb_pay_csv', 'status' => 'paid', '_wpnonce' => 'nonce'));
$t('3 the download address on Free: back to the list with the notice, not a 403 page', array($r[0], isset($r[1]) && strpos($r[1], 'page=Emsfb_payments') !== false && strpos($r[1], 'efb_csv=plan') !== false), array('redirect', true));
$GLOBALS['efb_nonce_ok'] = false;
$t('3 a wrong nonce is still refused', $dl(array('action' => 'efb_pay_csv'))[0], 'die');
$GLOBALS['efb_nonce_ok'] = true; $GLOBALS['efb_cap'] = false;
$r = $dl(array('action' => 'efb_pay_csv'));
$t('3 no capability: still 403', array($r[0], $r[1] ?? null), array('die', 403));
$GLOBALS['efb_cap'] = true;

echo "\n=== Free Plus\n";
$GLOBALS['efb_plan'] = true;
$html = $page(array('page' => 'Emsfb_payments', 'efb_csv' => 'plan'));
$b = $csv($html);
$t('4 Free Plus: the button downloads (admin-post, action efb_pay_csv), no lock, no notice', array(strpos($b, 'admin-post.php') !== false && strpos($b, 'action=efb_pay_csv') !== false, strpos($b, 'dashicons-lock') === false, strpos($html, 'data-code="pay_csv_plan"') === false), array(true, true, true));

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
