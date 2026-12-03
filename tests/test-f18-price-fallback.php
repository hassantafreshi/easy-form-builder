<?php
/**
 * F18 (owner decision 16): the yearly Pro price when the server has none. Builder_Api::pro_price() (efb_var.pro_price
 * on every EFB admin screen) gave a Persian site 1,300,000 IRT written "۱٬۳۰۰٬۰۰۰ Toman" (the unit has no Persian
 * translation). Now, without a server price (option emsfb_pro_price), a Persian site reads "۱٫۴ میلیون تومان"
 * (1,400,000 IRT, fallback true); other sites $27. A price the server stored, or a filter set, is written as before.
 * The browser half (the dialog without efb_var.pro_price): node tests/test-f18-price-fallback.js.
 *
 * Run: php tests/test-f18-price-fallback.php
 */
namespace {
	$passed = 0; $failed = 0;
	function t($name, $ok, $detail = null) { global $passed, $failed; if ($ok) { echo "[PASS] {$name}\n"; $passed++; } else { echo "[FAIL] {$name}" . ($detail !== null ? '  ' . json_encode($detail, JSON_UNESCAPED_UNICODE) : '') . "\n"; $failed++; } }
	$GLOBALS['loc'] = 'fa_IR'; $GLOBALS['opt'] = null; $GLOBALS['filter'] = null;
	function get_locale() { return $GLOBALS['loc']; }
	function get_option($k, $d = null) { return $k === 'emsfb_pro_price' && $GLOBALS['opt'] !== null ? $GLOBALS['opt'] : $d; }
	function apply_filters($h, $v) { return $h === 'efb_pro_price' && $GLOBALS['filter'] ? call_user_func($GLOBALS['filter'], $v) : $v; }
	function __($s, $d = null) { return $s; }
	$root = dirname(__DIR__);
	$src = (string) file_get_contents($root . '/includes/class-Emsfb-builder-api.php');
	preg_match('/public static function pro_price\(\) \{.*?\n\t\}\n/s', $src, $m);
	eval('namespace Emsfb; class F18_Price { ' . ($m[0] ?? 'public static function pro_price() { return array(); }') . ' }');
	$P = function () { return \Emsfb\F18_Price::pro_price(); };
	$FA = '۱٫۴ میلیون تومان';
	$intl = class_exists('NumberFormatter');

	$p = $P();
	t('fa_IR, no server price: "۱٫۴ میلیون تومان" (was "۱٬۳۰۰٬۰۰۰ Toman")', $p['text'] === $FA, $p);
	t('fa_IR, no server price: 1,400,000 IRT, marked fallback', $p['amount'] === 1400000 && $p['currency'] === 'IRT' && $p['fallback'] === true, $p);
	$GLOBALS['opt'] = 'broken';
	$p = $P();
	t('fa_IR, a stored price that is not {amount, currency}: the same fallback', $p['text'] === $FA && $p['fallback'] === true, $p);
	$GLOBALS['opt'] = array('amount' => 1500000, 'currency' => 'IRT');
	$p = $P();
	t('fa_IR, the server stored 1,500,000 IRT: that price, not the fallback text', $p['amount'] === 1500000 && $p['fallback'] === false && strpos($p['text'], '۱٫۴') === false && ($intl ? strpos($p['text'], '۱٬۵۰۰٬۰۰۰') !== false : strpos($p['text'], '1500000') !== false), $p);
	$GLOBALS['opt'] = null;
	$GLOBALS['filter'] = function ($v) { $v['amount'] = 1600000; return $v; };
	$p = $P();
	t('fa_IR, no server price but a filter (efb_pro_price) sets one: the filter\'s price is written', $p['amount'] === 1600000 && $p['fallback'] === false && strpos($p['text'], '۱٫۴') === false, $p);
	$GLOBALS['filter'] = function ($v) { return $v; };
	$p = $P();
	t('fa_IR, a filter that changes nothing: still the fallback text', $p['text'] === $FA && $p['fallback'] === true, $p);
	$GLOBALS['filter'] = null;
	$GLOBALS['loc'] = 'en_US';
	$p = $P();
	t('en_US, no server price: $27 (unchanged), marked fallback', $p['amount'] === 27 && $p['currency'] === 'USD' && $p['text'] === '$27' && $p['fallback'] === true, $p);
	$GLOBALS['loc'] = 'ar';
	$p = $P();
	t('ar, no server price: 27 USD, no Persian text', $p['amount'] === 27 && strpos($p['text'], 'تومان') === false, $p);
	$GLOBALS['loc'] = 'en_US'; $GLOBALS['opt'] = array('amount' => 29, 'currency' => 'USD');
	$p = $P();
	t('en_US, the server stored 29 USD: "$29", fallback false', $p['text'] === '$29' && $p['fallback'] === false, $p);
	t('efb_var.pro_price is set from pro_price() on every EFB admin screen', strpos($src, "\$vars['pro_price'] = self::pro_price();") !== false);
	$js = (string) file_get_contents($root . '/includes/admin/assets/js/plan-gate-efb.js');
	t('the browser has the same fallback (efb_upg_price_text_efb)', strpos($js, '۱٫۴ میلیون تومان') !== false);
	echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
	exit($failed ? 1 : 0);
}
