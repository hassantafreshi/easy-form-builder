<?php
/**
 * QA round 3 (WordPress 6.9 defect A), on the real WordPress of tests/wp-env.php (skips without it): the note an
 * add-on puts beside a hidden field (efb_hidden_field_note, the Visitor Country notice) went through wp_kses_post(),
 * which on WordPress 6.3-6.9 drops style="unicode-bidi:plaintext" (7.x keeps it), so on fa / ar pages the notice
 * lost its own direction and its full stop landed on the wrong side.
 *  - Formbuilder::hidden_note_kses_efb() keeps unicode-bidi:plaintext on every WordPress of the support range;
 *  - kses still removes scripts, event handlers and unsafe style values; the filter is gone after the call;
 *  - the hidden field's case uses it.
 *
 * Run: EFB_WP_ROOT=<site> php tests/test-hidden-note-kses-wp.php
 */
$passed = 0; $failed = 0;
function t($name, $ok, $detail = null) { global $passed, $failed; if ($ok) { echo "[PASS] {$name}\n"; $passed++; } else { echo "[FAIL] {$name}" . ($detail !== null ? '  ' . substr(is_string($detail) ? $detail : json_encode($detail), 0, 500) : '') . "\n"; $failed++; } }
require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load();
if (!is_file($wp_load)) { echo "[SKIP] WordPress bootstrap was not found at {$wp_load}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
require_once $wp_load;
$root = dirname(__DIR__);
require_once $root . '/includes/class-Emsfb-formbuilder.php';
echo 'WordPress ' . get_bloginfo('version') . "\n";

// The Visitor Country add-on's markup (vendor/geo/class-Emsfb-geo.php, note()).
$note = '<small class="efb text-muted d-block efb-geo-notice" role="note" style="unicode-bidi:plaintext">این فرم کشور شما را از نشانی IP می‌خواند (ipinfo.io).</small>';
$has = method_exists('\Emsfb\Formbuilder', 'hidden_note_kses_efb');
t('Formbuilder::hidden_note_kses_efb() exists', $has);
$out = $has ? \Emsfb\Formbuilder::hidden_note_kses_efb($note) : wp_kses_post($note);
t('the notice keeps style="unicode-bidi:plaintext", its class and role', preg_match('/style="unicode-bidi:\s*plaintext;?"/', $out) && strpos($out, 'efb-geo-notice') !== false && strpos($out, 'role="note"') !== false, $out);
t('the text is kept as it was', strpos($out, 'این فرم کشور شما را از نشانی IP می‌خواند (ipinfo.io).') !== false, $out);
if ($has) {
	$bad = \Emsfb\Formbuilder::hidden_note_kses_efb('<small style="unicode-bidi:plaintext;background:url(javascript:alert(1))" onclick="alert(2)">x<script>alert(3)</script></small>');
	t('kses still removes scripts, event handlers and unsafe style values', stripos($bad, '<script') === false && stripos($bad, 'onclick') === false && stripos($bad, 'javascript') === false, $bad);
	t('the extra property is allowed for that call only (safe_style_css is as before afterwards)', !in_array('unicode-bidi', (array) apply_filters('safe_style_css', array()), true) || version_compare(get_bloginfo('version'), '7.0', '>='), apply_filters('safe_style_css', array()));
}
$geo = $root . '/vendor/geo/class-Emsfb-geo.php';
if (is_file($geo)) t('the Visitor Country add-on still writes that markup', strpos((string) file_get_contents($geo), 'efb-geo-notice" role="note" style="unicode-bidi:plaintext"') !== false);
$fb = (string) file_get_contents($root . '/includes/class-Emsfb-formbuilder.php');
t('the hidden field\'s note goes through it', strpos($fb, "self::hidden_note_kses_efb(\$hdn_note_efb)") !== false && strpos($fb, 'wp_kses_post($hdn_note_efb)') === false);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
