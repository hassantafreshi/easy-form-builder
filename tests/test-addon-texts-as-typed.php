<?php
/**
 * The add-ons keep what a person typed, too: "%" with two hex characters behind it (30%de, a coded address) stays in the
 * answers of Fill in the Blanks, a typed signature and the label of a favourite; a tag still goes.
 * tests/run-suite.php skips this file when the add-ons are not linked as vendor/<addon>.
 *
 * Run: php tests/test-addon-texts-as-typed.php
 */
$root = dirname(__DIR__);
foreach (array('fill-blanks', 'typed-signature', 'favorite-fields') as $a) if (!is_dir($root . '/vendor/' . $a)) { echo "[SKIP] vendor/{$a} is not there\n"; exit(0); }
define('ABSPATH', __DIR__ . '/');
/* WordPress-faithful: tags, line breaks, %XX. */
function wp_strip_all_tags($s) { return trim(strip_tags(preg_replace('@<(script|style)[^>]*?>.*?</\1>@si', '', (string) $s))); }
function sanitize_text_field($s) { $s = wp_strip_all_tags($s); $s = preg_replace('/[\r\n\t ]+/', ' ', $s); while (preg_match('/%[a-f0-9]{2}/i', $s, $m)) $s = str_replace($m[0], '', $s); return trim(preg_replace('/ +/', ' ', $s)); }
function apply_filters($h, $v) { return $v; }
function add_filter() {}
function add_action() {}
function esc_html__($s) { return $s; }
function __($s) { return $s; }
require_once $root . '/includes/json-efb.php';
require_once $root . '/includes/class-Emsfb-layout.php';
foreach (array('fill-blanks/class-Emsfb-fill-blanks.php', 'typed-signature/class-Emsfb-typed-signature.php', 'favorite-fields/class-Emsfb-favorite-fields.php') as $f) require_once $root . '/vendor/' . $f;
$pass = 0; $fail = 0;
function t($n, $got, $want) { global $pass, $fail; if ($got === $want) { $pass++; echo "[PASS] $n\n"; return; } $fail++; echo "[FAIL] $n: " . json_encode(array($got, $want), JSON_UNESCAPED_UNICODE) . "\n"; }
$r = \Emsfb\Fill_Blanks_Efb::row(null, array('id_' => 'b', 'name' => 'N', 'value' => '30%de@efb!https://example.com/caf%E9@efb!<b>x</b>'), array('id_' => 'b', 'type' => 'blanks', 'name' => 'N', 'value' => 'A [[one]] 5%ab B [[two]] C [[three]]'));
t('blanks: the answers', is_array($r) ? $r['value'] : $r, '30%de@efb!https://example.com/caf%E9@efb!x');
t('blanks: the sentence with them', is_array($r) ? $r['disp'] : $r, 'A 30%de 5%ab B https://example.com/caf%E9 C x');
$r = \Emsfb\Typed_Signature_Efb::sig_attrs(array('sig_mode' => 'type', 'sig_text' => 'Ann 50%ab <i>x</i>'), array('esign_mode' => 'type'));
t('typed signature', $r['sig_text'] ?? $r, 'Ann 50%ab x');
t('a favourite\'s label', \Emsfb\Favorite_Fields_Efb::clean_label('30%de "x" & y<b></b>'), '30%de "x" & y');
echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
