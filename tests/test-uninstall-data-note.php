<?php
/**
 * QA round 6 G4-9: what deleting the plugin does with the data is said where the owner decides, by the setting
 * Settings › Privacy › "Delete all data when the plugin is deleted" (Lifecycle::SETTING):
 *  - the plugin's row on the Plugins screen (while active), for both values, with a link to Privacy settings;
 *  - the deactivation dialog, the last screen of the plugin before WordPress' own "delete … and its data?" question
 *    (the row note cannot show once the plugin is inactive: an inactive plugin runs no code);
 *  - readme.txt's FAQ (shown in "View details" also for an inactive plugin).
 * Nothing is written: the setting is read as it is, and the other value goes through uninstall_note_html($on).
 *
 * Run: php tests/test-uninstall-data-note.php   (WordPress: see tests/wp-env.php)
 */
require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load();
if (!is_readable($wp_load)) { echo "[SKIP] WordPress bootstrap was not found at {$wp_load}\n"; exit(0); }
define('WP_USE_THEMES', false);
require_once $wp_load;
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
$passed = 0; $failed = 0;
function t($name, $ok, $info = '') { global $passed, $failed; if ($ok) { $passed++; echo "[PASS] {$name}\n"; } else { $failed++; echo "[FAIL] {$name}" . ($info !== '' ? '  ' . substr(is_string($info) ? $info : json_encode($info), 0, 300) : '') . "\n"; } }

$admins = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));
wp_set_current_user((int) ($admins[0] ?? 1));
$base = plugin_basename(EMSFB_PLUGIN_DIRECTORY . 'emsfb.php');
$KEEP = 'Deleting this plugin keeps your forms, entries and uploaded files.';
$DEL = 'Deleting this plugin also deletes all its forms, entries and uploaded files.';

t('Privacy::uninstall_note_html() exists (one sentence for every place)', method_exists('\\Emsfb\\Privacy', 'uninstall_note_html'));
$has = method_exists('\\Emsfb\\Privacy', 'uninstall_note_html');
$on = method_exists('\\Emsfb\\Privacy', 'deletes_data_on_uninstall') ? \Emsfb\Privacy::deletes_data_on_uninstall() : null;
t('the setting is read by Privacy::deletes_data_on_uninstall()', is_bool($on));

/* The row. */
$meta = implode(' ', \Emsfb\Privacy::plugin_row_uninstall_note(array('Version 4.3.2'), $base));
t('row: says what the current setting does', strpos($meta, $on ? $DEL : $KEEP) !== false, $meta);
t('row: links to the Privacy settings', strpos($meta, 'tab=privacy') !== false, $meta);
if ($has) {
	$k = \Emsfb\Privacy::uninstall_note_html(false);
	$d = \Emsfb\Privacy::uninstall_note_html(true);
	t('setting off (default): "keeps your forms, entries and uploaded files"', strpos($k, $KEEP) !== false && strpos($k, 'data-efb-delete-data="0"') !== false, $k);
	t('setting on: "also deletes", in bold', strpos($d, '<strong>' . $DEL . '</strong>') !== false && strpos($d, 'data-efb-delete-data="1"') !== false, $d);
	t('both name where to change it (Privacy settings link)', strpos($k, 'tab=privacy') !== false && strpos($d, 'tab=privacy') !== false);
}

/* The deactivation dialog. */
set_current_screen('plugins');
$fb = class_exists('\\Emsfb\\Deactivation_Feedback') ? new \Emsfb\Deactivation_Feedback() : null;
if (!$fb) { foreach (get_declared_classes() as $c) if (method_exists($c, 'render_modal_efb') && stripos($c, 'deactivat') !== false) { $fb = new $c(); break; } }
ob_start(); if ($fb) $fb->render_modal_efb(); $modal = (string) ob_get_clean();
t('set-up: the deactivation dialog renders on the Plugins screen', strpos($modal, 'efb-deactivate-modal') !== false);
t('the deactivation dialog says what deleting the plugin will do', strpos($modal, $on ? $DEL : $KEEP) !== false && strpos($modal, 'efb-deactivate-data') !== false, substr($modal, 0, 300));
t('… with the link to the Privacy settings', (bool) preg_match('#efb-deactivate-data.*?tab=privacy#s', $modal));

/* The readme. */
$readme = (string) file_get_contents(EMSFB_PLUGIN_DIRECTORY . 'readme.txt');
$faq = substr($readme, (int) strpos($readme, '== Frequently Asked Questions =='));
$faq = substr($faq, 0, (int) strpos($faq, "\n== ", 5) ?: strlen($faq));
t('readme FAQ: what happens to forms and entries when the plugin is deleted', (bool) preg_match('/^= [^\n]*delete[^\n]*plugin[^\n]*=$/mi', $faq) && stripos($faq, 'Delete all data when the plugin is deleted') !== false, '');
t('readme: the header description is not changed by this', strpos($readme, '== Description ==') !== false);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
