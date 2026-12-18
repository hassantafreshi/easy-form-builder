<?php
/**
 * QA round 10, B2: the documented way out of the r9 B3 residual ('refused' record of a round-7 dev4 build) is complete.
 * Setting emsfb_pro_confirmed to legacy alone leaves Pro off until the next licence check runs, so the docblock of
 * includes/class-Emsfb-licence-check.php must also name that run (the cron event) or the wait for the weekly check.
 * The event it names must be the one the plugin really registers.
 *
 * Run: php tests/test-licence-residual-docblock.php   (no WordPress)
 */
$root = dirname(__DIR__);
$pass = 0; $fail = 0;
function t($label, $ok, $info = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $label\n"; return; } $fail++; echo "[FAIL] $label" . ($info !== '' ? ": $info" : '') . "\n"; }

$src = (string) file_get_contents("$root/includes/class-Emsfb-licence-check.php");
$doc = preg_match('#/\*\*(.*?)\*/#s', $src, $m) ? preg_replace('/\s*\n\s*\*\s?/', ' ', $m[1]) : '';
t('the file docblock documents the residual', strpos($doc, 'Known residual') !== false, substr($doc, 0, 120));
t('way out 2 still sets the record to legacy', strpos($doc, 'wp option update emsfb_pro_confirmed legacy') !== false);
t('way out 2 then runs the licence check (or waits for the weekly check)', (bool) preg_match('/legacy`?,? then (run )?`wp cron event run emsfb_revalidate_license`/', $doc) && stripos($doc, 'next weekly check') !== false, $doc);
$main = (string) file_get_contents("$root/includes/class-Emsfb.php");
t('the event it names is the one the plugin hooks and schedules', strpos($main, "add_action('emsfb_revalidate_license'") !== false && strpos($main, "'emsfb_revalidate_license'   => 'daily'") !== false);

echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
