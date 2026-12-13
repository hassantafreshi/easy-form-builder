<?php
/**
 * QA round 3 (WordPress 6.9 defect B), no WordPress needed: the Delete button under Payments › Discount codes
 * (button button-small button-link-delete) is drawn by WordPress in #d63638 on the grey button (#f6f7f7 on 6.9) or on
 * the striped row when hovered or focused (its background is then transparent): 4.4:1, under the 4.5:1 of WCAG AA.
 * The screen's own style gives it a colour with at least 4.5:1 on white and on #f6f7f7, at rest, on hover and on
 * focus, scoped to that table. The browser check: tests/e2e-wp/scenario-pay-a.js (pay-a/g, axe).
 *
 * Run: php tests/test-coupon-delete-contrast.php
 */
define('ABSPATH', __DIR__ . '/');
$root = dirname(__DIR__);
$pass = 0; $fail = 0;
function t($n, $ok, $d = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $n\n"; } else { $fail++; echo "[FAIL] $n" . ($d !== '' ? ' — ' . (is_string($d) ? $d : json_encode($d)) : '') . "\n"; } }
function lum($hex) { $c = array_map(function ($h) { $v = hexdec($h) / 255; return $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4); }, str_split(ltrim($hex, '#'), 2)); return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2]; }
function ratio($a, $b) { $x = lum($a); $y = lum($b); return (max($x, $y) + 0.05) / (min($x, $y) + 0.05); }

$src = (string) file_get_contents("$root/includes/payments/class-Emsfb-payment-admin-extra.php");
$s = strpos($src, 'public static function style()'); $style = $s !== false ? substr($src, $s, 3000) : '';
t('the Delete buttons are still button-link-delete inside .efb-cpn-del', strpos($src, 'class="efb-cpn-del"') !== false && strpos($src, '<button class="button button-small button-link-delete"') !== false);
$need = array('.efb-cpn-table .efb-cpn-del .button-link-delete', '.efb-cpn-table .efb-cpn-del .button-link-delete:hover', '.efb-cpn-table .efb-cpn-del .button-link-delete:focus');
$color = null;
if (preg_match('/((?:\.efb-cpn-table \.efb-cpn-del \.button-link-delete(?::hover|:focus)?,?)+)\{color:(#[0-9a-fA-F]{6})\}/', $style, $m)) {
	$sel = explode(',', $m[1]); $color = $m[2];
	t('the rule covers the button at rest, on hover and on focus, scoped to the codes table', !array_diff($need, $sel), $sel);
} else {
	t('the screen\'s style sets the Delete buttons\' colour', false, 'no rule');
}
foreach (array('#ffffff' => 'white (a hovered button on a white row)', '#f6f7f7' => 'the grey button and the striped row') as $bg => $what) {
	$r = $color ? ratio($color, $bg) : ratio('#d63638', $bg);
	t(sprintf('contrast on %s: %.2f:1 >= 4.5:1', $what, $r), $r >= 4.5);
}


// QA round 4 (WordPress 7.2): the Edit button (a.button.button-small) takes the admin scheme's colour on a transparent
// background: #007cba (the "fresh" scheme) is 4.26:1 on the striped row. The screen gives it WordPress's darker blue.
t('the Edit buttons are still a.button.button-small in the codes table', strpos($src, '<a class="button button-small" href="') !== false);
$needE = array('.efb-cpn-table .button:not(.button-link-delete)', '.efb-cpn-table .button:not(.button-link-delete):hover', '.efb-cpn-table .button:not(.button-link-delete):focus');
$colorE = null;
if (preg_match('/((?:\.efb-cpn-table \.button:not\(\.button-link-delete\)(?::hover|:focus)?,?)+)\{color:(#[0-9a-fA-F]{6})\}/', $style, $m)) {
	$sel = explode(',', $m[1]); $colorE = $m[2];
	t('the Edit rule covers the button at rest, on hover and on focus, scoped to the codes table', !array_diff($needE, $sel), $sel);
} else {
	t('the screen\'s style sets the Edit buttons\' colour', false, 'no rule');
}
// 7.2 hovers with a 4% tint of the scheme colour (#007cba) over the row: about #eef3f6 on the striped row.
foreach (array('#ffffff' => 'white row', '#f6f7f7' => 'the grey button (6.9) and the striped row (7.2)', '#ecf2f5' => 'the striped row with 7.2\'s hover tint') as $bg => $what) {
	$r = $colorE ? ratio($colorE, $bg) : ratio('#007cba', $bg);
	t(sprintf('Edit contrast on %s: %.2f:1 >= 4.5:1', $what, $r), $r >= 4.5);
}

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
