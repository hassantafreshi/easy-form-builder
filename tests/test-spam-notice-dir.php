<?php
/**
 * P2 final (e2e f12b-8): the "catch spam without a CAPTCHA" notice on a right-to-left admin screen. Its box had
 * dir="auto", so when the sentence is not translated (English) the whole notice, its buttons and the dismiss button
 * were laid out left to right on an RTL screen. The box follows the screen; the sentence keeps its own direction
 * (unicode-bidi: plaintext on its paragraph).
 *
 * Run: php tests/test-spam-notice-dir.php
 */
$src = (string) file_get_contents(dirname(__DIR__) . '/includes/class-Emsfb-spam-notice.php');
$passed = 0; $failed = 0;
function t($name, $ok) { global $passed, $failed; echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . "\n"; $ok ? $passed++ : $failed++; }
t('the notice box is found', preg_match('/<div class="[^"]*efb-spam-notice"[^>]*>/', $src, $m) === 1);
t('the notice box has no dir="auto" (it follows the screen\'s direction)', isset($m[0]) && strpos($m[0], 'dir=') === false);
t('the sentence keeps its own direction (unicode-bidi: plaintext)', isset($m[0]) && strpos($src, $m[0] . '<p style="unicode-bidi:plaintext">') !== false);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
