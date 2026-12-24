<?php
/**
 * Site control for tests/test-l10n-overrides-http.php (L10N-1: Settings › Localization keeps only the changed phrases).
 * Local test site only. Prints one JSON document on its last line (phrases only, never another setting).
 *
 *   wp eval-file tests/e2e-wp/ctl-l10n.php <command> [args]
 *
 *   backup                       keep the settings row, the mark emsfb_l10n_diff, the plugin's emsfb_l10n_backup and the
 *                                admin's profile language
 *   restore                      put them back, drop the backup, clear the caches
 *   seed <version> <JSON> [loc]  a site as the old Localization screen left it: "text" = every default phrase of the
 *                                Panel in <loc> (default en_US), as the old save stored it (quotes as ̎ᐥ / ᐠ,
 *                                sanitize_text_field), with the entries of <JSON> over it (null removes one);
 *                                no emsfb_l10n_backup;
 *                                act_local_efb on; efb_version <version> ("-": none); the mark removed (not moved yet)
 *   admin-locale <loc|->         the administrator's profile language ("-": none)
 *   state                        the stored "text" (object, '' or null), act_local_efb, efb_version, the mark and the
 *                                plugin's backup of the phrases (emsfb_l10n_backup, with its autoload)
 *   migrate                      run \Emsfb\L10n_Overrides::migrate() again
 *   phrases <loc> <JSON keys>    text_efb(2) of those keys in <loc> (as a page in that language gets them)
 *   defaults <loc> <JSON keys>   the defaults of those keys in <loc> (\Emsfb\L10n_Overrides::defaults())
 */
if (!defined('ABSPATH')) {
	fwrite(STDERR, "Run through WP-CLI\n");
	exit(1);
}
require_once __DIR__ . '/helper-track.php'; // QA r20 T1/T4: what this command makes is recorded for the calling test run

$efb_l_args = isset($args) && is_array($args) ? array_values($args) : array();
$efb_l_cmd  = isset($efb_l_args[0]) ? $efb_l_args[0] : '';
$efb_l_rest = array_slice($efb_l_args, 1);

function efb_l_out($d) {
	echo "\n" . wp_json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
	exit(0);
}

function efb_l_flush() {
	delete_transient('emsfb_settings_transient');
	delete_transient('emsfb_l10n_diff_wait');
	foreach (array('settings:decoded', 'settings:pub', 'settings:raw', 'emsfb_settings') as $k) wp_cache_delete($k, 'emsfb');
	wp_cache_delete('alloptions', 'options');
	wp_cache_delete('emsfb_l10n_diff', 'options');
	update_option('emsfb_text_version', time() . wp_rand(100, 999));
	if (function_exists('get_setting_Emsfb')) get_setting_Emsfb('_clear_cache');
}

global $wpdb;
$table = $wpdb->prefix . 'emsfb_setting';
$last = function () use ($wpdb, $table) { return $wpdb->get_row("SELECT id, setting FROM `{$table}` ORDER BY id DESC LIMIT 1"); }; // phpcs:ignore
$admin = get_user_by('login', getenv('EFB_E2E_USER') ?: 'admin');
$admin_id = $admin ? (int) $admin->ID : 1;

switch ($efb_l_cmd) {
	case 'backup':
		$r = $last();
		update_option('efb_e2e_l10n_backup', array('id' => $r ? (int) $r->id : 0, 'setting' => $r ? $r->setting : null, 'mark' => get_option('emsfb_l10n_diff', null), 'locale' => get_user_meta($admin_id, 'locale', true), 'bk' => get_option('emsfb_l10n_backup', null)), false);
		efb_l_out(array('ok' => (bool) $r));
		break;

	case 'restore':
		$b = get_option('efb_e2e_l10n_backup', null);
		if (!is_array($b)) efb_l_out(array('ok' => false));
		if ($b['id']) $wpdb->update($table, array('setting' => $b['setting']), array('id' => $b['id']));
		if ($b['mark'] === null) delete_option('emsfb_l10n_diff'); else update_option('emsfb_l10n_diff', $b['mark'], true);
		update_user_meta($admin_id, 'locale', (string) $b['locale']);
		delete_option('emsfb_l10n_backup');
		if (isset($b['bk']) && is_array($b['bk'])) add_option('emsfb_l10n_backup', $b['bk'], '', 'no');
		delete_option('efb_e2e_l10n_backup');
		efb_l_flush();
		efb_l_out(array('ok' => true));
		break;

	case 'seed':
		$ver = isset($efb_l_rest[0]) ? $efb_l_rest[0] : '-';
		$over = json_decode(isset($efb_l_rest[1]) ? $efb_l_rest[1] : '{}', true);
		$loc = isset($efb_l_rest[2]) ? $efb_l_rest[2] : 'en_US';
		$r = $last();
		$row = $r ? json_decode($r->setting, true) : null;
		if (!is_array($row) || !is_array($over)) efb_l_out(array('ok' => false));
		// The defaults as the Panel showed them: a row without saved phrases, in <loc>.
		$row['text'] = '';
		$wpdb->update($table, array('setting' => wp_json_encode($row, JSON_UNESCAPED_UNICODE)), array('id' => $r->id));
		efb_l_flush();
		$sw = $loc !== get_locale() ? switch_to_locale($loc) : false;
		$text = get_efbFunction()->text_efb(2);
		if ($sw) restore_previous_locale();
		$old = array();
		foreach ($text as $k => $v) if (is_string($v)) $old[$k] = sanitize_text_field(str_replace(array('"', "'"), array("\u{030E}\u{1425}", "\u{1420}"), $v)); // the old screen's save
		foreach ($over as $k => $v) { if ($v === null) unset($old[$k]); else $old[$k] = $v; }
		$row['text'] = $old;
		$row['act_local_efb'] = true;
		if ($ver === '-') unset($row['efb_version']); else $row['efb_version'] = $ver;
		$wpdb->update($table, array('setting' => wp_json_encode($row, JSON_UNESCAPED_UNICODE)), array('id' => $r->id));
		delete_option('emsfb_l10n_diff');
		delete_option('emsfb_l10n_backup');
		efb_l_flush();
		efb_l_out(array('ok' => true, 'phrases' => count($old), 'mark' => get_option('emsfb_l10n_diff', null)));
		break;

	case 'admin-locale':
		update_user_meta($admin_id, 'locale', isset($efb_l_rest[0]) && $efb_l_rest[0] !== '-' ? $efb_l_rest[0] : '');
		efb_l_out(array('ok' => true));
		break;

	case 'state':
		efb_l_flush();
		$r = $last();
		$row = $r ? json_decode($r->setting, true) : array();
		efb_l_out(array(
			'text' => array_key_exists('text', (array) $row) ? $row['text'] : null,
			'text_is_object' => $r ? (bool) preg_match('/"text":\{/', $r->setting) : false,
			'act_local_efb' => $row['act_local_efb'] ?? null,
			'efb_version' => $row['efb_version'] ?? null,
			'mark' => get_option('emsfb_l10n_diff', null),
			'bk' => get_option('emsfb_l10n_backup', null),
			'bk_autoload' => $wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'emsfb_l10n_backup')),
		));
		break;

	case 'migrate':
		// The move run again by hand (as a second init would if the mark were lost): whether it says done.
		$ok = \Emsfb\L10n_Overrides::migrate();
		efb_l_flush();
		efb_l_out(array('ok' => $ok));
		break;

	case 'phrases':
		$loc = isset($efb_l_rest[0]) ? $efb_l_rest[0] : 'en_US';
		$keys = json_decode(isset($efb_l_rest[1]) ? $efb_l_rest[1] : '[]', true);
		efb_l_flush();
		$sw = $loc !== get_locale() ? switch_to_locale($loc) : false;
		$text = get_efbFunction()->text_efb(2);
		if ($sw) restore_previous_locale();
		$o = array();
		foreach ((array) $keys as $k) $o[$k] = isset($text[$k]) ? $text[$k] : null;
		efb_l_out(array('switched' => $loc === get_locale() || $sw, 'phrases' => $o));
		break;

	case 'defaults':
		$keys = json_decode(isset($efb_l_rest[1]) ? $efb_l_rest[1] : '[]', true);
		$d = class_exists('\\Emsfb\\L10n_Overrides') ? \Emsfb\L10n_Overrides::defaults(isset($efb_l_rest[0]) ? $efb_l_rest[0] : 'en_US') : null;
		$o = array();
		foreach ((array) $keys as $k) $o[$k] = is_array($d) && isset($d[$k]) ? $d[$k] : null;
		efb_l_out(array('ok' => is_array($d), 'phrases' => $o));
		break;

	default:
		efb_l_out(array('error' => 'unknown command'));
}
