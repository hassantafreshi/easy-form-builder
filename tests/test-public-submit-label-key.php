<?php
/**
 * QA fix: on a form of several steps the last step's button reads efb_var.text.submit (core-efb.js
 * updateStepButtonState); the page's phrase list did not carry 'submit', so a Persian page showed the English
 * fallback "Submit" although the translation ("ارسال") exists. The page's list (_Public $this->text_) must name it,
 * and the phrase must exist in text_efb().
 *
 * Run: php tests/test-public-submit-label-key.php
 */
$pass = 0; $fail = 0;
function t($name, $ok, $info = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ($info !== '' ? ": {$info}" : '') . "\n"; } }
$pub = file_get_contents(__DIR__ . '/../includes/class-Emsfb-public.php');
$fn = file_get_contents(__DIR__ . '/../includes/functions.php');
$js = file_get_contents(__DIR__ . '/../public/assets/js/core-efb.js');
preg_match('/\$this->text_ = \[("addrInvalidX".*?)\];/s', $pub, $m);
$keys = isset($m[1]) ? array_map(function ($k) { return trim($k, " \t\n\r\"'"); }, explode(',', $m[1])) : array();
t('the page\'s phrase list was found', count($keys) > 100, (string) count($keys));
t('core-efb.js reads text.submit for the last step\'s button', strpos($js, 'efb_var.text.submit') !== false);
t('the page\'s phrase list carries "submit" (else the English fallback shows on a translated page)', in_array('submit', $keys, true));
t('text_efb() defines "submit" through the phrase system', (bool) preg_match('/"submit" => .*esc_html__\(\'Submit\',\'easy-form-builder\'\)/', $fn));
$po = @file_get_contents(__DIR__ . '/../languages/easy-form-builder-fa_IR.po');
t('the Persian translation of "Submit" exists', $po === false || (bool) preg_match('/msgid "Submit"\nmsgstr "[^"]+"/', $po));
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
