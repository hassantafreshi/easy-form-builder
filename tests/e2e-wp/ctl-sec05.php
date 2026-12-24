<?php
/**
 * Site control for tests/test-sec05-secrets-at-rest-http.php (SEC-05 phase 2: the settings' secrets encrypted at rest).
 * Local test site only. Prints one JSON document on its last line, never a secret's value: only whether stored values
 * are encrypted and whether they read back as the made-up values the test chose.
 *
 *   wp eval-file tests/e2e-wp/ctl-sec05.php <command> [args]
 *
 *   backup                 keep the settings row and the two options as they are stored now (option efb_e2e_sec05_backup)
 *   restore                put them back as they were stored, drop the backup, clear the caches
 *   seed431 <JSON>         a site as 4.3.1 left it: the row's keys of <JSON> written in plain text straight into the table
 *                          (also the transient copy), the options emsfb_pro_activeCode / emsfb_email_key in plain text,
 *                          the "moved" mark removed, caches cleared
 *   state <JSON>           for each key of <JSON>: stored encrypted? reads back as that value? and whether the value is
 *                          anywhere in plain text (row, transient, option copy, options); the mark
 *   verify <token>         Captcha::verify('recaptcha_v2', <token>) with siteverify answered here: whether the secret sent
 *                          is the expected one (argument 2), and the answer
 */
if (!defined('ABSPATH')) {
	fwrite(STDERR, "Run through WP-CLI\n");
	exit(1);
}
require_once __DIR__ . '/helper-track.php'; // QA r20 T1/T4: what this command makes is recorded for the calling test run

$efb_s_args = isset($args) && is_array($args) ? array_values($args) : array();
$efb_s_cmd  = isset($efb_s_args[0]) ? $efb_s_args[0] : '';
$efb_s_rest = array_slice($efb_s_args, 1);

function efb_s_out($d) {
	echo "\n" . wp_json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
	exit(0);
}

function efb_s_flush() {
	delete_transient('emsfb_settings_transient');
	wp_cache_delete('settings:decoded', 'emsfb');
	wp_cache_delete('settings:pub', 'emsfb');
	wp_cache_delete('settings:raw', 'emsfb');
	wp_cache_delete('emsfb_settings', 'emsfb');
	wp_cache_delete('alloptions', 'options');
	foreach (array('emsfb_pro_activeCode', 'emsfb_email_key', 'emsfb_secrets_at_rest') as $o) wp_cache_delete($o, 'options');
	if (function_exists('get_setting_Emsfb')) get_setting_Emsfb('_clear_cache');
}

/** An option's stored text, read from the table (no filter). */
function efb_s_raw_option($name) {
	global $wpdb;
	return $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name));
}

function efb_s_set_raw_option($name, $value) {
	global $wpdb;
	if ($value === null) { $wpdb->delete($wpdb->options, array('option_name' => $name)); return; }
	if (efb_s_raw_option($name) === null) $wpdb->insert($wpdb->options, array('option_name' => $name, 'option_value' => $value, 'autoload' => 'on'));
	else $wpdb->update($wpdb->options, array('option_value' => $value), array('option_name' => $name));
}

global $wpdb;
$table = $wpdb->prefix . 'emsfb_setting';
$last = function () use ($wpdb, $table) { return $wpdb->get_row("SELECT id, setting FROM `{$table}` ORDER BY id DESC LIMIT 1"); }; // phpcs:ignore

switch ($efb_s_cmd) {
	case 'backup':
		$r = $last();
		$b = array('id' => $r ? (int) $r->id : 0, 'setting' => $r ? $r->setting : null);
		foreach (array('emsfb_pro_activeCode', 'emsfb_email_key', 'emsfb_secrets_at_rest') as $o) $b['o'][$o] = efb_s_raw_option($o);
		update_option('efb_e2e_sec05_backup', $b, false);
		efb_s_out(array('ok' => (bool) $r));
		break;

	case 'restore':
		$b = get_option('efb_e2e_sec05_backup', null);
		if (!is_array($b)) efb_s_out(array('ok' => false));
		if ($b['id']) $wpdb->update($table, array('setting' => $b['setting']), array('id' => $b['id']));
		foreach ((array) $b['o'] as $o => $v) efb_s_set_raw_option($o, $v);
		delete_option('efb_e2e_sec05_backup');
		delete_transient('emsfb_secrets_move_wait');
		efb_s_flush();
		efb_s_out(array('ok' => true));
		break;

	case 'seed431':
		$want = json_decode(isset($efb_s_rest[0]) ? $efb_s_rest[0] : '{}', true);
		$r = $last();
		$row = $r ? json_decode($r->setting, true) : null;
		if (!is_array($row) || !is_array($want)) efb_s_out(array('ok' => false));
		$opts = array();
		foreach ($want as $k => $v) {
			if ($k === 'emsfb_pro_activeCode' || $k === 'emsfb_email_key') $opts[$k] = $v; else $row[$k] = $v;
		}
		$row['efb_version'] = '4.3.1';
		$json = wp_json_encode($row, JSON_UNESCAPED_UNICODE);
		$wpdb->update($table, array('setting' => $json), array('id' => $r->id));
		foreach ($opts as $o => $v) efb_s_set_raw_option($o, $v);
		efb_s_set_raw_option('emsfb_secrets_at_rest', null);
		delete_transient('emsfb_secrets_move_wait');
		efb_s_flush();
		set_transient('emsfb_settings_transient', $json, 1800); // 4.3.1 kept this copy in plain text too
		// What is at rest now (this process ran init before the seed, so nothing moved them yet).
		$plain = array();
		$where = array('row' => (string) $wpdb->get_var("SELECT setting FROM `{$table}` ORDER BY id DESC LIMIT 1"), 'transient' => (string) get_transient('emsfb_settings_transient'), 'emsfb_email_key' => (string) efb_s_raw_option('emsfb_email_key')); // phpcs:ignore
		foreach ($want as $k => $v) foreach ($where as $w => $text) if ($v !== '' && strpos($text, (string) $v) !== false) $plain[] = $k . '@' . $w;
		efb_s_out(array('ok' => true, 'plain_at_rest' => $plain, 'mark' => efb_s_raw_option('emsfb_secrets_at_rest')));
		break;

	case 'state':
		$want = json_decode(isset($efb_s_rest[0]) ? $efb_s_rest[0] : '{}', true);
		efb_s_flush();
		$r = $last();
		$row = $r ? json_decode($r->setting, true) : array();
		$sec = '\\Emsfb\\Setting_Secrets';
		$out = array('mark' => efb_s_raw_option('emsfb_secrets_at_rest'), 'keys' => array());
		$plain_hits = array();
		$where = array('row' => (string) ($r ? $r->setting : ''), 'transient' => (string) get_transient('emsfb_settings_transient'), 'option_copy' => (string) efb_s_raw_option('emsfb_settings'));
		foreach (array('emsfb_pro_activeCode', 'emsfb_email_key') as $o) $where[$o] = (string) efb_s_raw_option($o);
		foreach ((array) $want as $k => $v) {
			$stored = in_array($k, array('emsfb_pro_activeCode', 'emsfb_email_key'), true) ? efb_s_raw_option($k) : ($row[$k] ?? null);
			$reads = in_array($k, array('emsfb_pro_activeCode', 'emsfb_email_key'), true) ? get_option($k, '') : (get_setting_Emsfb('decoded')->$k ?? null);
			$out['keys'][$k] = array('encrypted' => is_string($stored) && strpos($stored, 'enc:v1:') === 0, 'reads_back' => is_string($reads) && hash_equals((string) $v, $reads));
			foreach ($where as $w => $text) if ($v !== '' && strpos($text, (string) $v) !== false) $plain_hits[] = $k . '@' . $w;
		}
		$raw = get_setting_Emsfb('raw');
		$rd = json_decode((string) $raw, true);
		$out['raw_mode_plain'] = true;
		foreach ((array) $want as $k => $v) if (!in_array($k, array('emsfb_pro_activeCode', 'emsfb_email_key'), true) && !(is_array($rd) && isset($rd[$k]) && hash_equals((string) $v, (string) $rd[$k]))) $out['raw_mode_plain'] = false;
		$out['plain_at_rest'] = $plain_hits;
		$out['class'] = class_exists($sec);
		efb_s_out($out);
		break;

	case 'verify':
		$token = isset($efb_s_rest[0]) ? $efb_s_rest[0] : '';
		$expect = isset($efb_s_rest[1]) ? $efb_s_rest[1] : '';
		$GLOBALS['efb_s_seen'] = null;
		add_filter('pre_http_request', function ($pre, $a, $url) {
			if (strpos((string) $url, '/recaptcha/api/siteverify') === false) return $pre;
			$b = isset($a['body']) ? $a['body'] : array();
			if (is_string($b)) parse_str($b, $b);
			$GLOBALS['efb_s_seen'] = isset($b['secret']) ? (string) $b['secret'] : '';
			return array('headers' => array(), 'body' => wp_json_encode(array('success' => true, 'hostname' => (string) wp_parse_url(home_url(), PHP_URL_HOST), 'challenge_ts' => gmdate('c'))), 'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array(), 'filename' => null);
		}, 1, 3);
		$p = \Emsfb\Captcha\Registry::get('recaptcha_v2');
		$ready = $p ? $p->ready() : false;
		$r = \Emsfb\Captcha::verify('recaptcha_v2', $token, array());
		efb_s_out(array('called' => $GLOBALS['efb_s_seen'] !== null, 'secret_is_expected' => is_string($GLOBALS['efb_s_seen']) && hash_equals($expect, $GLOBALS['efb_s_seen']), 'secret_encrypted' => is_string($GLOBALS['efb_s_seen']) && strpos($GLOBALS['efb_s_seen'], 'enc:v1:') === 0, 'ok' => !empty($r['ok']), 'ready' => $ready, 'code' => $r['code'] ?? null));
		break;

	default:
		efb_s_out(array('error' => 'unknown command ' . $efb_s_cmd));
}
