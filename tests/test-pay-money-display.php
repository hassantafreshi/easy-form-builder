<?php
/**
 * QA round 6 G1-1, the PHP twin of tests/test-pay-money-display.js: Money::format() shows Toman as "… Toman" (the
 * existing "%s Toman" phrase, "… تومان" in Persian) and Rial without ".00", with the language's digits (Persian:
 * extended Arabic-Indic, Arabic: Arabic-Indic) and the locale's minus sign; the stored minor units are unchanged
 * (IRR and IRT stay at exponent 2, decision 23). The receipt lets the locale place the minus of a discount.
 *
 * Run: php tests/test-pay-money-display.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
require __DIR__ . '/../includes/payments/class-Emsfb-payment-money.php';
use Emsfb\Payments\Money;
use Emsfb\Payments\Currency;
$t = 'efb_pay_t';
$strip = function ($s) { return preg_replace('/[\x{200e}\x{200f}\x{061c}\x{2066}-\x{2069}]/u', '', (string) $s); };
if (!class_exists('\NumberFormatter')) { echo "[SKIP] intl is not installed\nRESULTS: 0 passed, 0 failed\n"; exit(0); }

$t('IRR and IRT keep exponent 2 (stored amounts are not reinterpreted)', array(Currency::exponent('IRR'), Currency::exponent('IRT')), array(2, 2));
$t('en_US IRT 450,000: "450,000 Toman"', Money::format(45000000, 'IRT', 'en_US'), '450,000 Toman');
$f = Money::format(45000000, 'IRT', 'fa_IR');
$t('fa_IR IRT: Persian digits, the phrase, no "IRT", no decimals', $strip($f), '۴۵۰٬۰۰۰ Toman');
$f = Money::format(45000000, 'IRR', 'fa_IR');
$t('fa_IR IRR: ریال, Persian digits, no decimals', strpos($f, 'ریال') !== false && strpos($strip($f), '۴۵۰٬۰۰۰') !== false && strpos($f, '٫') === false, true);
$f = Money::format(45000000, 'IRR', 'ar');
$t('ar IRR: Arabic-Indic digits, no decimals', strpos($strip($f), '٤٥٠٬٠٠٠') !== false && strpos($f, '٫') === false, true);
$f = Money::format(12345, 'IRR', 'fa_IR');
$t('IRR with a fraction (old data): the fraction is still shown', strpos($strip($f), '۱۲۳٫۴۵') !== false, true);
$f = Money::format(-45000000, 'IRT', 'fa_IR');
$t('fa_IR IRT negative: the locale\'s minus before the number', $strip($f), '−۴۵۰٬۰۰۰ Toman');
$f = Money::format(1250, 'USD', 'ar');
$t('ar USD: Arabic-Indic digits whatever the ICU default', preg_match('/[٠-٩]/u', $f) === 1 && preg_match('/[0-9]/', $f) === 0, true);
$t('en_US USD unchanged: $12.50', Money::format(1250, 'USD', 'en_US'), '$12.50');
$rc = (string) file_get_contents(__DIR__ . '/../includes/payments/class-Emsfb-payment-receipt.php');
$t('receipt: no hand-made "−" in front of a formatted amount', strpos($rc, "'−' . Money::format") === false, true);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
