<?php
/**
 * QA r16 V3 (r15 critic, low; decision 22): on a Persian or Arabic site the visitor of a form that reached its total
 * limit read the English "This form has reached its limit and no longer accepts answers." The sentence (limFullM) is
 * a newer phrase that the language packs do not translate yet, and no translation files are added in this round.
 *
 * Form_Gate::message() now keeps the phrase system's own order, and when limFullM comes back untranslated on a site
 * that is not in English it uses the existing, already translated phrase "This form is closed for your answers."
 * (formEnded). The form's own full message (full_msg) and an owner's custom limFullM stay first; English sites and a
 * translated limFullM are unchanged.
 *
 * Run: php tests/test-form-gate-full-phrase-r16.php
 */
namespace {
define('ABSPATH', __DIR__ . '/');
$GLOBALS['locale'] = 'en_US';
$GLOBALS['phr'] = array();
function determine_locale() { return $GLOBALS['locale']; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function sanitize_text_field($v) { return is_array($v) ? '' : trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $v))); }
function sanitize_key($k) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $k)); }
class EfbTestPhrases {
	public function text_efb($keys) {
		$out = array();
		foreach ((array) $keys as $k) if (isset($GLOBALS['phr'][$k])) $out[$k] = $GLOBALS['phr'][$k];
		return $out;
	}
}
function get_efbFunction() { return new EfbTestPhrases(); }
require __DIR__ . '/../includes/class-Emsfb-rate-limit.php';
require __DIR__ . '/../includes/class-Emsfb-form-gate.php';

$pass = 0; $fail = 0;
function t($name, $actual, $expected) {
	global $pass, $fail;
	if ($actual === $expected) { $pass++; echo "[PASS] {$name}\n"; }
	else { $fail++; echo "[FAIL] {$name}\n  expected: " . json_encode($expected, JSON_UNESCAPED_UNICODE) . "\n  actual:   " . json_encode($actual, JSON_UNESCAPED_UNICODE) . "\n"; }
}
$EN_FULL = 'This form has reached its limit and no longer accepts answers.';
$EN_END = 'This form is closed for your answers.';
$FA_END = 'این فرم برای پاسخ‌گویی بسته شده است.';
$cfg = \Emsfb\Form_Gate::cfg(array('type' => 'form'));
$full = function () use ($cfg) { return \Emsfb\Form_Gate::message(array('state' => 'full'), $cfg); };

$GLOBALS['locale'] = 'en_US';
$GLOBALS['phr'] = array('limFullM' => $EN_FULL, 'formEnded' => $EN_END);
t('English site: the full sentence as before', $full(), $EN_FULL);

$GLOBALS['locale'] = 'fa_IR';
$GLOBALS['phr'] = array('limFullM' => $EN_FULL, 'formEnded' => $FA_END);
t('fa_IR, limFullM not translated yet: the translated "closed for your answers" sentence, not English', $full(), $FA_END);

$GLOBALS['locale'] = 'ar';
$GLOBALS['phr'] = array('limFullM' => $EN_FULL, 'formEnded' => 'هذا النموذج مغلق أمام إجاباتك.');
t('ar, limFullM not translated: the translated formEnded sentence', $full(), 'هذا النموذج مغلق أمام إجاباتك.');

$GLOBALS['locale'] = 'fa_IR';
$GLOBALS['phr'] = array('limFullM' => 'ظرفیت این فرم تکمیل شده است.', 'formEnded' => $FA_END);
t('fa_IR, limFullM translated (or the owner\'s own text): it is used', $full(), 'ظرفیت این فرم تکمیل شده است.');

$GLOBALS['locale'] = 'de_DE';
$GLOBALS['phr'] = array('limFullM' => $EN_FULL, 'formEnded' => $EN_END);
t('neither translated: the full sentence in English as before (no worse)', $full(), $EN_FULL);

$GLOBALS['locale'] = 'fa_IR';
$GLOBALS['phr'] = array('limFullM' => $EN_FULL, 'formEnded' => $FA_END);
$own = \Emsfb\Form_Gate::cfg(array('type' => 'form', 'lim_full_msg' => 'ظرفیت پر شد'));
t('the form\'s own full message stays first', \Emsfb\Form_Gate::message(array('state' => 'full'), $own), $own['full_msg'] !== '' ? $own['full_msg'] : 'ظرفیت پر شد');

$GLOBALS['locale'] = 'en_GB';
$GLOBALS['phr'] = array('limFullM' => $EN_FULL, 'formEnded' => $EN_END);
t('en_GB: English as before', $full(), $EN_FULL);

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
}
