<?php
/**
 * QA r21 O2: a small site for Emsfb\Payment_Row::names_map(): gateways with and without method names, an add-on that
 * is off, and a language pack that has some of the words (as the Persian and Arabic packs do). Shared by
 * tests/test-pay-row-names-r21.php and tests/test-pay-row-names-r21.js (the viewer's twin reads this map).
 */
namespace {
	if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
	$GLOBALS['efb_loc'] = 'en_US';
	$GLOBALS['efb_pack'] = array(
		'fa_IR' => array('Status' => 'وضعیت', 'Failed' => 'ناموفق', 'Success payment' => 'پرداخت موفق', 'Payment Gateway' => 'درگاه پرداخت'),
		'ar' => array('Status' => 'الحالة', 'Failed' => 'فشل', 'Success payment' => 'نجح الدفع', 'Payment Gateway' => 'بوابة الدفع'),
		'de_DE' => array('Status' => 'Status', 'Paid' => 'Bezahlt', 'Pending' => 'Ausstehend', 'Refunded' => 'Erstattet', 'Success payment' => 'Zahlung erfolgreich', 'Payment Gateway' => 'Zahlungs-Gateway'),
	);
	function __($s) { return $GLOBALS['efb_pack'][$GLOBALS['efb_loc']][$s] ?? $s; }
	function get_locale() { return $GLOBALS['efb_loc']; }
	function determine_locale() { return $GLOBALS['efb_loc']; }
	// WordPress' own words: it has "Pending", not the other statuses; in Arabic it is the word for a post ("awaiting review").
	// "Waiting for confirmation" is in its admin pack, which a visitor's page does not load.
	define('WP_LANG_DIR', '/wp-lang');
	$GLOBALS['efb_loaded'] = array();
	function load_textdomain($d, $f) { $ok = $f === '/wp-lang/admin-ar.mo'; if ($ok) $GLOBALS['efb_loaded'][$d] = array('Waiting for confirmation' => 'في انتظار التأكيد'); return $ok; }
	function unload_textdomain($d) { unset($GLOBALS['efb_loaded'][$d]); return true; }
	function get_translations_for_domain($d) { return new class($d) { private $d; public function __construct($d) { $this->d = $d; } public function translate($s) { return ($this->d === 'default' ? array('fa_IR' => array('Pending' => 'در انتظار', 'Pending Review' => 'در انتظار بازبینی'), 'ar' => array('Pending' => 'بإنتظار المراجعة', 'Pending Review' => 'بإنتظار المراجعة'), 'he_IL' => array('Pending' => 'ממתין לסקירה', 'Pending Review' => 'ממתין לסקירה'))[$GLOBALS['efb_loc']] ?? array() : $GLOBALS['efb_loaded'][$this->d] ?? array())[$s] ?? $s; } }; }
}
namespace Emsfb\Payments {
	class Settings { public static function load($slug) { return new self(); } }
	class Test_Gw {
		private $l; private $m; private $all;
		public function __construct($label, array $methods = array(), $all = null) { $this->l = $label; $this->m = $methods; $this->all = $all; }
		public function label() { return $this->l; }
		public function methods($s) { if ($this->l === 'Broken') throw new \RuntimeException('no account'); return $this->m; }
		public function __call($n, $a) { if ($n === 'method_labels' && is_array($this->all)) return $this->all; throw new \BadMethodCallException($n); }
		public function has_all() { return is_array($this->all); }
	}
	class Test_Gw_All extends Test_Gw { public function method_labels() { return array('all' => 'All methods (choose on the PayTabs page)', 'creditcard' => 'Credit / debit card', 'mada' => 'mada'); } }
	/** Paymob: its list of names is behind method_names(); method_labels() is its own (private). */
	class Test_Gw_Names { public function label() { return 'Paymob'; } public function methods($s) { return array(); } private static function method_labels() { return array('all' => 'All methods', 'wallet' => 'Mobile wallet', 'kiosk' => 'Pay at a kiosk'); } public static function method_names() { return self::method_labels(); } }
	class Registry {
		public static function all() {
			return array(
				'paypalcheckout' => new Test_Gw('PayPal'),
				'stripecheckout' => new Test_Gw('Stripe'),
				'mollie' => new Test_Gw('Mollie', array(array('ideal', 'iDEAL | Wero'), array('creditcard', 'Credit card'), array('bad id', 'x'))),
				'paytabs' => new Test_Gw_All('PayTabs', array(array('all', 'All methods (choose on the PayTabs page)'))),
				'zarinpalgate' => new Test_Gw('ZarinPal'),
				'markup' => new Test_Gw('<b>Pay & Go</b>', array(array('card', '<i>Card</i>'))),
				'broken' => new Test_Gw('Broken'),
				'paymob' => new Test_Gw_Names(),
				'tappay' => new Test_Gw('Tap'), 'payplug' => new Test_Gw('Payplug'), 'xendit' => new Test_Gw('Xendit'),
			);
		}
		public static function normalize_methods($list) { $o = array(); foreach ((array) $list as $m) if (is_array($m) && isset($m[0], $m[1]) && preg_match('/^[a-z0-9_]{1,30}$/', (string) $m[0])) $o[] = array((string) $m[0], (string) $m[1]); return $o; }
	}
	class Readiness {
		public static function catalogue_types() { return array('mollie', 'omise', 'paytabs', 'stripecheckout', 'paypalcheckout', 'zarinpalgate'); }
		public static function addon_name($t) { $n = array('omise' => 'Omise', 'mollie' => 'Mollie add-on', 'stripecheckout' => 'Stripe Payment'); return $n[$t] ?? ucfirst((string) $t); }
	}
}
namespace {
	// emsfb_phrase_or_existing_efb(): the real one, cut out of functions.php (that file needs WordPress to load).
	$efb_src = file_get_contents(dirname(__DIR__) . '/includes/functions.php');
	foreach (array('emsfb_phrase_or_existing_efb', 'emsfb_wp_phrase_efb') as $efb_f) if (preg_match('/\tfunction ' . $efb_f . '\(.*?\n\t\}\n/s', $efb_src, $efb_m)) eval($efb_m[0]);
	require dirname(__DIR__) . '/includes/payments/class-Emsfb-payment-row.php';
	/** The rows the box is drawn for: the kinds an entry can hold. */
	function efb_r21_rows() {
		$fw = function ($gw, $method, $status, $x = array()) { return array('type' => 'payment', 'pay_uid' => 'pu_1', 'paymentGateway' => $gw, 'paymentIntent' => 'REF1', 'paymentAmount' => '25.50', 'paymentcurrency' => 'USD', 'status' => $status, 'method' => $method, 'paymentCreated' => '2026/12/20 10:15') + $x; };
		return array(
			'paypal, paid' => $fw('paypalcheckout', 'paypal', 'paid'),
			'stripe, card, paid' => $fw('stripecheckout', 'card', 'paid'),
			'mollie, ideal, paid' => $fw('mollie', 'ideal', 'paid'),
			'mollie, creditcard, refunded' => $fw('mollie', 'creditcard', 'refunded'),
			'mollie, a method the account no longer has' => $fw('mollie', 'sofort', 'paid'),
			'paytabs, mada (not offered now), partially refunded' => $fw('paytabs', 'mada', 'partially_refunded'),
			'paytabs, all' => $fw('paytabs', 'all', 'pending'),
			'zarinpal, no method' => $fw('zarinpalgate', '', 'paid'),
			'zarinpal, the method says the gateway' => $fw('zarinpalgate', 'ZarinPal', 'paid'),
			'stripe, pending' => $fw('stripecheckout', '', 'pending'),
			'paypal, failed' => $fw('paypalcheckout', 'paypal', 'failed'),
			'paytabs, canceled' => $fw('paytabs', 'creditcard', 'canceled'),
			'expired' => $fw('mollie', 'ideal', 'expired'),
			'created' => $fw('mollie', '', 'created'),
			'authorized' => $fw('mollie', 'creditcard', 'authorized'),
			'omise, its add-on is off' => $fw('omise', 'promptpay', 'paid'),
			'paymob, wallet (no integration set)' => $fw('paymob', 'wallet', 'paid'),
			'paymob, kiosk, pending' => $fw('paymob', 'kiosk', 'pending'),
			'paytabs, a card brand' => $fw('paytabs', 'visa', 'paid'),
			'tap, a card brand' => $fw('tappay', 'american_express', 'paid'),
			'payplug, oney' => $fw('payplug', 'oney_x3_with_fees', 'paid'),
			'stripe, a US bank account' => $fw('stripecheckout', 'us_bank_account', 'paid'),
			'xendit, any' => $fw('xendit', 'any', 'pending'),
			'a gateway nothing knows' => $fw('acmepay', 'bank_xfer', 'expired'),
			'a status of a later version' => $fw('paypalcheckout', 'paypal', 'disputed'),
			'a gateway named with markup' => $fw('markup', 'card', 'paid'),
			'a gateway whose method list fails' => $fw('broken', 'card', 'paid'),
			'no gateway, no status' => array('type' => 'payment', 'pay_uid' => 'pu_2', 'paymentAmount' => '5', 'paymentcurrency' => 'EUR'),
			'values that are not text' => array('type' => 'payment', 'pay_uid' => 'pu_3', 'paymentGateway' => array('x'), 'method' => 7, 'status' => true, 'paymentAmount' => '5', 'paymentcurrency' => 'EUR'),
			'names of JavaScript itself' => $fw('constructor', '__proto__', 'toString'),
		);
	}
}
