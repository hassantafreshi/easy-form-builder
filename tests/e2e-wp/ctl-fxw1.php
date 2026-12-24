<?php
/**
 * Site control for tests/e2e-wp/scenario-p2-fixw1.js (the P2 review fixes, batch P2-FIX-W1). Local test site only.
 * Prints one JSON document on its last line, never a secret's value.
 *
 *   wp eval-file tests/e2e-wp/ctl-fxw1.php <command> [args]
 *
 *   mu                       copy tests/e2e-wp/mu-plugins/efb-e2e-fxw1.php into the site's mu-plugins
 *   salt <postfix|off>       the site's "secure_auth" security key gets <postfix> (as after a move), or is put back
 *   sec05-seed               store a made-up reCAPTCHA secret and an activation code for this host (encrypted), Pro (1)
 *   sec05-state              emsfb_pro, the flagged keys, whether the row's secret / code are encrypted and read back
 *   sec05-touch              a settings write of another key (as the admin's Settings save or an add-on migration)
 *   form <name> <json> [row0 json]   a form from field rows [{key, type, name, ...}] (keys map to fresh ids; "@@key@@"
 *                            in any text is replaced by that field's id), saved through the builder's sanitizer and
 *                            Form_Gate's rules; prints form_id and ids
 *   secret <form_id>         whether the form's password secret option exists (R11)
 *   drafts-find <email>      R12: the drafts WordPress' privacy tools find for an address (id, sealed, rows) and the
 *                            customer portal's (Drafts::of_identity) for the same address
 *   acc-age <fid> <cookie> <seconds>   R14: the one-time code waiting in that access session (and its challenge row,
 *                            when one was sent) becomes <seconds> older
 *   vrf-sids <fid>           R21: the send sessions (sid) of the access list's code challenges of the form
 *   acl-time <fid> <json> [n]   R19: milliseconds of the wizard's test lookup (no counter) for that input, n runs
 */
if (!defined('ABSPATH')) {
	fwrite(STDERR, "Run through WP-CLI\n");
	exit(1);
}
require_once __DIR__ . '/site-keep.php'; // QA r20 T4: a settings write here leaves the row's e-mail, edit_by and date as they are
efb_e2e_site_row_hold();

$fx_args = isset($args) && is_array($args) ? array_values($args) : array();
$fx_cmd  = isset($fx_args[0]) ? $fx_args[0] : '';
$fx_rest = array_slice($fx_args, 1);

function fx_out($d) {
	echo "\n" . wp_json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
	exit(0);
}

function fx_flush() {
	delete_transient('emsfb_settings_transient');
	foreach (array('settings:decoded', 'settings:pub', 'settings:raw', 'emsfb_settings') as $k) wp_cache_delete($k, 'emsfb');
	wp_cache_delete('alloptions', 'options');
	foreach (array('emsfb_pro', 'emsfb_pro_activeCode', 'emsfb_email_key', 'emsfb_secrets_unreadable', 'efb_e2e_salt_postfix') as $o) wp_cache_delete($o, 'options');
	if (function_exists('get_setting_Emsfb')) get_setting_Emsfb('_clear_cache');
}

global $wpdb;
switch ($fx_cmd) {
	case 'mu':
		if (!is_dir(WPMU_PLUGIN_DIR)) wp_mkdir_p(WPMU_PLUGIN_DIR);
		$src = __DIR__ . '/mu-plugins/efb-e2e-fxw1.php';
		$dst = WPMU_PLUGIN_DIR . '/efb-e2e-fxw1.php';
		$same = is_readable($dst) && md5_file($dst) === md5_file($src);
		$ok = $same || copy($src, $dst);
		if (!$same) sleep(3);
		fx_out(array('copied' => $ok, 'changed' => !$same));
		break;

	case 'salt':
		$p = isset($fx_rest[0]) ? (string) $fx_rest[0] : 'off';
		if ($p === 'off' || $p === '') delete_option('efb_e2e_salt_postfix'); else update_option('efb_e2e_salt_postfix', $p, true);
		fx_flush();
		fx_out(array('salt' => get_option('efb_e2e_salt_postfix', '')));
		break;

	case 'sec05-seed':
		$host = wp_parse_url(home_url(), PHP_URL_HOST);
		$code = md5((string) $host) . '@efbx-e2e-licence';
		$fn = get_efbFunction();
		$fn->set_setting_Emsfb((object) array('secretKey' => 'efbx-e2e-rc2-secret-0123456789', 'activeCode' => $code, 'package_type' => 1), get_setting_Emsfb('decoded')->emailSupporter ?? '');
		update_option('emsfb_pro_activeCode', $code);
		update_option('emsfb_pro', 1);
		delete_option('emsfb_secrets_unreadable');
		fx_flush();
		fx_out(array('seeded' => true));
		break;

	case 'sec05-state':
		fx_flush();
		$raw = $wpdb->get_var("SELECT setting FROM `{$wpdb->prefix}emsfb_setting` ORDER BY id DESC LIMIT 1"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test site
		$row = json_decode((string) $raw, true);
		$open = \Emsfb\Setting_Secrets::open($row);
		$code = (string) get_option('emsfb_pro_activeCode', ''); // read first: a readable value unflags its key
		fx_out(array(
			'emsfb_pro'       => get_option('emsfb_pro', 'missing'),
			'flags'           => array_keys((array) get_option('emsfb_secrets_unreadable', array())),
			'secret_sealed'   => \Emsfb\Setting_Secrets::is_sealed($row['secretKey'] ?? ''),
			'secret_reads'    => ($open['secretKey'] ?? '') === 'efbx-e2e-rc2-secret-0123456789',
			'secret_empty'    => ($row['secretKey'] ?? '') === '',
			'code_sealed'     => \Emsfb\Setting_Secrets::is_sealed(\Emsfb\Setting_Secrets::stored_option('emsfb_pro_activeCode')),
			'code_reads'      => strpos($code, '@efbx-e2e-licence') !== false,
		));
		break;

	case 'sec05-touch':
		$fn = get_efbFunction();
		$ok = $fn->set_setting_Emsfb((object) array('efb_e2e_touch' => (string) time()), get_setting_Emsfb('decoded')->emailSupporter ?? '');
		fx_flush();
		fx_out(array('written' => (bool) $ok));
		break;

	case 'form':
		wp_set_current_user(1);
		$name   = isset($fx_rest[0]) && $fx_rest[0] !== '' ? $fx_rest[0] : 'FXW1 form';
		$fields = isset($fx_rest[1]) ? json_decode($fx_rest[1], true) : array();
		$r0     = isset($fx_rest[2]) ? json_decode($fx_rest[2], true) : array();
		$rid    = function () { return substr(str_shuffle('abcdefghijklmnopqrstuvwxyz0123456789'), 0, 9); };
		$base = array('step' => 1, 'amount' => 0, 'size' => 100, 'required' => 0, 'label_text_size' => 'fs-6', 'label_position' => 'up', 'el_text_size' => 'fs-6', 'label_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'el_height' => 'h-d-efb', 'label_align' => 'txt-left', 'message_align' => 'justify-content-start', 'el_align' => 'justify-content-start', 'classes' => '', 'message' => '', 'placeholder' => '', 'value' => '', 'icon_input' => '');
		$row0 = array('type' => 'form', 'steps' => 1, 'formName' => $name, 'email' => 'owner@example.test', 'trackingCode' => '1', 'EfbVersion' => 2, 'button_single_text' => 'Send', 'button_Next_text' => 'Next', 'button_Previous_text' => 'Previous', 'button_Next_icon' => 'bi-chevron-right', 'button_Previous_icon' => 'bi-chevron-left', 'button_color' => 'btn-darkb', 'icon' => 'bi-ui-checks-grid', 'button_state' => 'single', 'email_to' => '', 'show_icon' => '1', 'captcha' => '', 'sendEmail' => '0', 'stateForm' => 0, 'thank_you' => 'msg', 'thank_you_message' => array('icon' => 'bi-hand-thumbs-up', 'thankYou' => 'Thank you', 'done' => 'Done', 'trackingCode' => 'Confirmation Code', 'pleaseFillInRequiredFields' => 'Please fill in all required fields.'), 'dShowBg' => '1', 'btns_align' => 'justify-content-center', 'label_text_color' => 'text-labelEfb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-white', 'el_height' => 'h-d-efb');
		$step = array('id_' => '1', 'type' => 'step', 'dataId' => '1', 'classes' => '', 'id' => '1', 'name' => 'Step 1', 'icon' => 'bi-ui-checks-grid', 'step' => 1, 'amount' => 1, 'EfbVersion' => 2, 'message' => '', 'label_text_size' => 'fs-5', 'el_text_size' => 'fs-5', 'label_text_color' => 'text-darkb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-darkb', 'visible' => 1);
		$rows = array($row0, $step);
		$ids = array();
		$amount = 2;
		foreach ((array) $fields as $fd) {
			if (!is_array($fd)) continue;
			$id = $rid();
			$key = isset($fd['key']) ? (string) $fd['key'] : $id;
			unset($fd['key']);
			$type = isset($fd['type']) ? $fd['type'] : 'text';
			$row = $type === 'option'
				? array_merge(array('id_' => $id, 'dataId' => $id . '-id', 'type' => 'option', 'step' => 1, 'amount' => $amount++, 'id_op' => $id), $fd)
				: array_merge($base, array('id_' => $id, 'dataId' => $id . '-id', 'type' => $type, 'elementId' => $type, 'name' => $key, 'amount' => $amount++), $fd);
			$rows[] = $row;
			$ids[$key] = $id;
			if ($type === 'email' && $rows[0]['email_to'] === '') $rows[0]['email_to'] = $id;
		}
		if (is_array($r0)) $rows[0] = array_merge($rows[0], $r0);
		$walk = function ($v) use (&$walk, $ids) {
			if (is_array($v)) { foreach ($v as $k => $x) $v[$k] = $walk($x); return $v; }
			return is_string($v) ? preg_replace_callback('/@@([^@]+)@@/', function ($m) use ($ids) { return isset($ids[$m[1]]) ? $ids[$m[1]] : $m[0]; }, $v) : $v;
		};
		foreach ($rows as $i => $r) {
			if (isset($r['parent_key'])) { $rows[$i]['parent'] = isset($ids[$r['parent_key']]) ? $ids[$r['parent_key']] : ''; unset($rows[$i]['parent_key']); }
			$rows[$i] = $walk($rows[$i]);
		}
		$fn = get_efbFunction();
		$clean = $fn->sanitize_obj_msg_efb($rows);
		if (class_exists('\Emsfb\Form_Gate')) $clean = \Emsfb\Form_Gate::normalize_form_settings($clean, null);
		$json = str_replace('"', '\\"', wp_json_encode($clean, JSON_UNESCAPED_UNICODE));
		$wpdb->insert($wpdb->prefix . 'emsfb_form', array('form_name' => $name, 'form_structer' => $json, 'form_email' => '', 'form_type' => $clean[0]['type'] ?? 'form', 'form_created_by' => '1', 'form_access_by' => '', 'form_create_date' => current_time('mysql'), 'status' => 1));
		$fid = (int) $wpdb->insert_id;
		if (class_exists('\Emsfb\Form_Access')) \Emsfb\Form_Access::on_form_saved($fid);
		do_action('efb_form_created', $fid, $clean, array('form_id' => $fid, 'source' => 'e2e', 'user_id' => 1));
		fx_out(array('form_id' => $fid, 'ids' => $ids));
		break;

	case 'secret':
		$fid = isset($fx_rest[0]) ? (int) $fx_rest[0] : 0;
		fx_out(array('secret' => get_option('emsfb_form_secret_' . $fid, '') !== ''));
		break;

	case 'drafts-find':
		$em = isset($fx_rest[0]) ? (string) $fx_rest[0] : '';
		$found = array_map(function ($d) { return array('id' => (int) $d['id'], 'fid' => (int) $d['fid'], 'sealed' => \Emsfb\Drafts::is_sealed($d['content']), 'rows' => count($d['rows'])); }, \Emsfb\Drafts::find($em));
		$h = \Emsfb\Owner_Index::hash('e', $em);
		$portal = array_map(function ($d) { return (int) $d['id']; }, \Emsfb\Drafts::of_identity(array(array('k' => 'e', 'h' => $h))));
		fx_out(array('find' => $found, 'portal' => $portal));
		break;

	case 'acc-age':
		$fid = (int) ($fx_rest[0] ?? 0);
		$sec = (int) ($fx_rest[2] ?? 3600);
		$key = 'efb_acc_' . substr(hash('sha256', 'efb-acc|' . (string) ($fx_rest[1] ?? '')), 0, 40);
		$s = get_transient($key);
		$q = is_array($s) && isset($s['q']['acl']) ? $s['q']['acl'] : null;
		if (!$q) fx_out(array('error' => 'no pending code'));
		if (!empty($q['exp'])) $s['q']['acl']['exp'] = (int) $q['exp'] - $sec;
		set_transient($key, $s, 3600);
		$n = 0;
		if (!empty($q['cid'])) $n = (int) $wpdb->query($wpdb->prepare('UPDATE `' . \Emsfb\Verification::table() . '` SET expires_at = %s WHERE challenge_id = %s', gmdate('Y-m-d H:i:s', time() - $sec), (string) $q['cid'])); // phpcs:ignore
		fx_out(array('aged' => true, 'challenge' => $n, 'cid' => $q['cid'] !== ''));
		break;

	case 'vrf-sids':
		$fid = (int) ($fx_rest[0] ?? 0);
		fx_out(array('sids' => $wpdb->get_col($wpdb->prepare('SELECT sid FROM `' . \Emsfb\Verification::table() . "` WHERE fid = %d AND field_id = 'acl' ORDER BY created_at", $fid)))); // phpcs:ignore
		break;

	case 'acl-time':
		$fid = (int) ($fx_rest[0] ?? 0);
		$in = json_decode((string) ($fx_rest[1] ?? '{}'), true);
		$n = max(1, (int) ($fx_rest[2] ?? 3));
		$ms = array();
		$found = null;
		for ($i = 0; $i < $n; $i++) { $t = microtime(true); $r = \Emsfb\Acl_Provider::test_row($fid, is_array($in) ? $in : array()); $ms[] = (microtime(true) - $t) * 1000; $found = !empty($r['found']); }
		sort($ms);
		fx_out(array('median_ms' => round($ms[(int) floor(count($ms) / 2)], 2), 'found' => $found));
		break;

	default:
		fx_out(array('error' => 'unknown command ' . $fx_cmd));
}
