<?php
/**
 * What only the server reads stays on the server (Form_Package::page_copy(), lift_contacts(), save_tlg(), Revisions,
 * Setting_Secrets::staff_code()), without WordPress:
 *  - the page's copy of a form has no webhook / notification / confirmation / ending rules, no bot, chats, numbers or
 *    notification texts, whatever the switches say; logic rules, thank-you texts, display keys and every field stay; a
 *    form without such keys comes back unchanged (byte for byte);
 *  - a form being saved leaves the bot, the chats and the numbers to the add-ons' tables, also with the notification off
 *    (numbers typed with SMS off are kept there, an emptied list as empty); a save with the notification on that does not
 *    name the numbers or a text keeps the stored ones; without the SMS add-on the numbers stay in the form;
 *  - a form's Telegram row keeps a bot of its own; the site's own is not copied into it (an older add-on gets the copy);
 *  - a version of a form is kept and read without the bot and the chats;
 *  - the staff link's code: made per site and entry; a code of the older kind only for older entries, for a time.
 *
 * Run: php tests/test-owner-only-settings.php
 */
define('ABSPATH', __DIR__ . '/');
define('ARRAY_N', 'ARRAY_N'); define('ARRAY_A', 'ARRAY_A');
define('EMSFB_PLUGIN_DIRECTORY', sys_get_temp_dir() . '/efb-oos-' . getmypid() . '/');
@mkdir(EMSFB_PLUGIN_DIRECTORY . 'vendor/smssended', 0777, true);
$passed = 0; $failed = 0;
function t($label, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { $passed++; echo "[PASS] {$label}\n"; return; }
	$failed++; echo "[FAIL] {$label}\n      expected " . json_encode($expected, JSON_UNESCAPED_UNICODE) . "\n      actual   " . json_encode($actual, JSON_UNESCAPED_UNICODE) . "\n";
}
$GLOBALS['O'] = array('emsfb_telegram_bot_token' => '1:site-bot', 'emsfb_telegram_chat_id' => '-100');
function get_option($k, $d = false) { return $GLOBALS['O'][$k] ?? $d; }
function update_option($k, $v) { $GLOBALS['O'][$k] = $v; return true; }
function add_filter() { return true; } function add_action() { return true; }
function apply_filters($h, $v) { return $v; }
function get_setting_Emsfb() { return (object) array('AdnSS' => $GLOBALS['sms_on'] ? 1 : 0, 'AdnTLG' => 1); }
function wp_salt($s = 'auth') { return 'salt-of-this-site'; }
function wp_date($f, $t = null) { return gmdate($f, $t ?? time()); }
class EfbOosDb {
	public $prefix = 'wp_'; public $tlg = null; public $entry = null;
	public function prepare($q, ...$a) { return vsprintf(str_replace('%s', "'%s'", $q), $a); }
	public function get_row($q, $o = null) { return strpos($q, 'telegram_contact') !== false && $this->tlg ? array($this->tlg['token'], $this->tlg['chats']) : null; }
	public function suppress_errors($x = true) { return false; }
	public function get_col($q) { return preg_match("/ (\w+) = '([^']*)'/", $q, $m) && $this->tlg[$m[1] === 'bot_token' ? 'token' : 'chats'] === $m[2] ? array('5') : array(); }
	public function query($q) { preg_match("/SET (\w+) = '([^']*)' WHERE form_id IN \(5\)/", $q, $m); $this->tlg[$m[1] === 'bot_token' ? 'token' : 'chats'] = $m[2]; return 1; }
	public function get_var($q) { return $this->entry; }
}
$wpdb = new EfbOosDb();
$GLOBALS['sms_on'] = true;
file_put_contents(EMSFB_PLUGIN_DIRECTORY . 'vendor/smssended/smsefb.php', '<?php namespace Emsfb; class smssendefb { public function get_sms_contact_efb($id) { return $GLOBALS["sms_row"]; } public function add_sms_contact_efb() { $GLOBALS["sms_saved"] = func_get_args(); } }');
register_shutdown_function(function () { foreach (array('smssended/smsefb', 'telegram/telegram-new-efb') as $f) @unlink(EMSFB_PLUGIN_DIRECTORY . "vendor/{$f}.php"); foreach (array('vendor/smssended', 'vendor/telegram', 'vendor', '') as $d) @rmdir(EMSFB_PLUGIN_DIRECTORY . $d); });
require __DIR__ . '/../includes/class-Emsfb-form-package.php';
require __DIR__ . '/../includes/class-Emsfb-revisions.php';
require __DIR__ . '/../includes/class-Emsfb-setting-secrets.php';
use Emsfb\Form_Package as P;
use Emsfb\Setting_Secrets as S;

/* the page's copy */
$keep = array('type' => 'form', 'formName' => 'فرم "A" / B', 'email' => '', 'email_to' => 'em1', 'thank_you' => 'msg', 'thank_you_message' => array('done' => 'Done', 'x' => new stdClass()), 'logic_rules' => array(array('id' => 'r1')),
	'smsnoti' => '1', 'telegramnoti' => '1', 'acc_pw_set' => '1', 'acc_lock' => 'pw', 'cp_msg_required' => 'Solve it', 'captcha' => true, 'draft_on' => '1', 'autofill_id' => '4', 'logic' => '1', 'getway' => 'stripe', 'currency' => 'usd');
$own = array('webhook_rules' => array(array('url' => 'https://hook.test/OWNERONLY')), 'notification_rules' => array(array('recipient' => 'OWNERONLY@corp.test')), 'confirmation_rules' => array(array('message' => 'OWNERONLY')), 'end_rules' => 'b64:OWNERONLY',
	'telegram_bot_token' => 'OWNERONLY', 'telegram_admin_chat_ids' => 'OWNERONLY', 'sms_admins_phone_no' => 'OWNERONLY', 'sms_msg_new_noti' => 'OWNERONLY', 'sms_msg_recived_usr' => 'OWNERONLY', 'telegram_msg_responsed_noti' => 'OWNERONLY', 'acc_pw' => 'OWNERONLY', 'hcSecretKey' => 'OWNERONLY');
$rows = array($keep, array('type' => 'step', 'id_' => '1'), array('type' => 'password', 'id_' => 'em1', 'name' => 'Password', 'prefill_key' => 'k'));
$plain = json_encode($rows, JSON_UNESCAPED_UNICODE);
$full = $rows; $full[0] = $own + $keep;
$copy = P::page_copy(json_encode($full, JSON_UNESCAPED_UNICODE));
t('page copy: nothing of the owner\'s own settings is left', strpos($copy, 'OWNERONLY'), false);
t('page copy: every other key, every field and the empty object stay', $copy, $plain);
t('page copy: a form without such keys is the same text', P::page_copy($plain), $plain);
$old = '[{"type":"form","telegram_bot_token":"x","n":1.10,"u":"a\/b"},{"type":"text"}]';
t('page copy: an old form saved with the notification off is covered too', json_decode(P::page_copy($old), true), array(array('type' => 'form', 'n' => 1.1, 'u' => 'a/b'), array('type' => 'text')));
t('page copy: rows kept as an object, no form, not JSON', array(P::page_copy('{"0":{"type":"form","acc_pw":"x"},"2":{"type":"text"}}'), P::page_copy(''), P::page_copy('track')), array('{"0":{"type":"form"},"2":{"type":"text"}}', '', 'track'));

/* saving a form */
$GLOBALS['sms_row'] = null;
list($r, $late) = P::lift_contacts(array(array('type' => 'form', 'smsnoti' => 0, 'telegramnoti' => 0, 'telegram_bot_token' => 'x', 'telegram_admin_chat_ids' => 'y', 'sms_admins_phone_no' => '+15550001111', 'sms_msg_new_noti' => 'New', 'telegram_msg_new_noti' => 'T'), array('type' => 'text')));
t('save: bot, chats and numbers leave the form; the texts stay', $r, array(array('type' => 'form', 'smsnoti' => 0, 'telegramnoti' => 0, 'sms_msg_new_noti' => 'New', 'telegram_msg_new_noti' => 'T'), array('type' => 'text')));
$late(9);
t('… the numbers are kept in the SMS add-on\'s table with the texts', $GLOBALS['sms_saved'] ?? null, array(9, '+15550001111', '', 'New', 'New', ''));
$GLOBALS['sms_row'] = (object) array('admin_numbers' => '+15550001111'); unset($GLOBALS['sms_saved']);
$late(9);
t('… unchanged numbers write nothing', isset($GLOBALS['sms_saved']), false);
$GLOBALS['sms_row'] = (object) array('admin_numbers' => '+1', 'recived_message_noti_user' => 'Got', 'new_message_noti_user' => 'N', 'new_response_noti' => 'R');
$late(9);
t('… new numbers keep the texts of the row that the form does not have', $GLOBALS['sms_saved'] ?? null, array(9, '+15550001111', 'Got', 'New', 'New', 'R'));
list($r, $late) = P::lift_contacts(array(array('type' => 'form', 'smsnoti' => 0, 'sms_admins_phone_no' => ''))); unset($GLOBALS['sms_saved']);
if ($late) $late(9);
t('… an emptied list is stored as empty and is not in the form', array($GLOBALS['sms_saved'] ?? null, $r), array(array(9, '', 'Got', 'N', 'N', 'R'), array(array('type' => 'form', 'smsnoti' => 0))));
$GLOBALS['sms_row'] = null; unset($GLOBALS['sms_saved']); if ($late) $late(9);
t('… and makes no row for a form without one', isset($GLOBALS['sms_saved']), false);
t('… numbers that are not named: nothing to do', P::lift_contacts(array(array('type' => 'form', 'smsnoti' => 0)))[1], null);
$fill = function ($rows) { return method_exists('Emsfb\\Form_Package', 'fill_contacts') ? P::fill_contacts($rows, 9)[0] : null; };
$GLOBALS['sms_row'] = (object) array('id' => 3, 'admin_numbers' => '+1', 'recived_message_noti_user' => 'Got', 'new_message_noti_user' => 'N', 'new_response_noti' => 'R');
t('save with SMS on: what it does not name is as stored', $fill(array(array('smsnoti' => '1'))), array('smsnoti' => '1', 'sms_msg_new_noti' => 'N', 'sms_msg_responsed_noti' => 'R', 'sms_msg_recived_usr' => 'Got', 'sms_admins_phone_no' => '+1'));
t('… what it names is taken, also as empty', $fill(array(array('smsnoti' => 1, 'sms_admins_phone_no' => '', 'sms_msg_new_noti' => 'X'))), array('smsnoti' => 1, 'sms_admins_phone_no' => '', 'sms_msg_new_noti' => 'X', 'sms_msg_responsed_noti' => 'R', 'sms_msg_recived_usr' => 'Got'));
t('… with SMS off nothing is added', $fill(array(array('smsnoti' => 0))), array('smsnoti' => 0));
$GLOBALS['sms_on'] = false;
list($r, $late) = P::lift_contacts(array(array('type' => 'form', 'sms_admins_phone_no' => '+1', 'telegram_bot_token' => 'x')));
t('without the SMS add-on the numbers stay in the form (nothing is lost), the bot does not', array($r, $late), array(array(array('type' => 'form', 'sms_admins_phone_no' => '+1')), null));

/* a form's Telegram row */
class EfbOosTlg {
	public $fills = true; // the add-on reads the site's bot for an empty row (every version since the settings screen)
	public function add_telegram_contact_efb($id, $chats, $token, $a, $b, $c, $d) { $GLOBALS['wpdb']->tlg = array('token' => $token, 'chats' => $chats, 'texts' => array($a, $b, $c, $d)); return $id; }
	public function get_telegram_contact_efb($id) {
		$x = $GLOBALS['wpdb']->tlg;
		return (object) array('bot_token' => $x['token'] !== '' || !$this->fills ? $x['token'] : get_option('emsfb_telegram_bot_token'), 'admin_chat_ids' => $x['chats'] !== '' || !$this->fills ? $x['chats'] : get_option('emsfb_telegram_chat_id'));
	}
}
$tlg = new EfbOosTlg();
$row = function () { return array($GLOBALS['wpdb']->tlg['token'], $GLOBALS['wpdb']->tlg['chats']); };
P::save_tlg($tlg, 5, '', '', array('got', 'new', 'resp'));
t('Telegram: a new form\'s row has the texts and no copy of the site\'s bot; the add-on sends with it', array($wpdb->tlg, $tlg->get_telegram_contact_efb(5)->bot_token), array(array('token' => '', 'chats' => '', 'texts' => array('got', 'new', 'new', 'resp')), '1:site-bot'));
P::save_tlg($tlg, 5, '2:own', '77', array('a', 'b', 'c'));
P::save_tlg($tlg, 5, '', '', array('a', 'b', 'c'));
t('Telegram: a form\'s own bot and chats stay when a save does not name them', $row(), array('2:own', '77'));
P::save_tlg($tlg, 5, '1:site-bot', '-100', array('a', 'b', 'c'));
t('Telegram: the site\'s own bot named by an older builder page is not copied', $row(), array('', ''));
$tlg->fills = false;
P::save_tlg($tlg, 5, '', '', array('a', 'b', 'c'));
t('Telegram: an add-on that reads only the row still gets the site\'s bot', $row(), array('1:site-bot', '-100'));

@mkdir(EMSFB_PLUGIN_DIRECTORY . 'vendor/telegram');
file_put_contents(EMSFB_PLUGIN_DIRECTORY . 'vendor/telegram/telegram-new-efb.php', '<?php namespace Emsfb; class telegramsendefb extends \\EfbOosTlg { public $fills = false; }');
$GLOBALS['O']['emsfb_telegram_bot_token'] = '3:new-bot';
if (method_exists('Emsfb\\Form_Package', 'site_tlg')) P::site_tlg('1:site-bot', '3:new-bot', 'emsfb_telegram_bot_token');
t('Telegram: … and the new one when the site\'s bot is replaced', $row(), array('3:new-bot', '-100'));

/* versions of a form */
t('versions: kept without the bot and the chats', \Emsfb\Revisions::encode(array(array('type' => 'form', 'telegram_bot_token' => 'x', 'telegram_admin_chat_ids' => 'y', 'sms_admins_phone_no' => '+1'), 'broken')), '[{"type":"form","sms_admins_phone_no":"+1"},"broken"]');

/* the staff link of the notification e-mails */
$c = S::staff_code('2612ABC', 'key12345');
t('staff link: the code is for one entry and one key, and not the older kind', array(strlen($c), $c === S::staff_code('2612ABC', 'key12345'), $c === S::staff_code('2612ABD', 'key12345'), $c === S::staff_code('2612ABC', 'key12346'), $c === md5('2612ABC' . 'key12345')), array(64, true, false, false, false));
t('staff link: accepted for its entry only; not without a key', array(S::staff_code_ok($c, '2612ABC', 'key12345'), S::staff_code_ok($c, '2612ABD', 'key12345'), S::staff_code_ok('', '2612ABC', 'key12345'), S::staff_code_ok(S::staff_code('2612ABC', ''), '2612ABC', ''), S::staff_code_ok(null, '2612ABC', 'key12345')), array(true, false, false, false, false));
$old = md5('2612ABC' . 'key12345');
$since = (int) $GLOBALS['O']['emsfb_staff_code_since'];
$wpdb->entry = gmdate('Y-m-d H:i:s', $since - 60);
t('staff link of an older e-mail: still opens its entry', S::staff_code_ok($old, '2612ABC', 'key12345'), true);
$wpdb->entry = gmdate('Y-m-d H:i:s', $since + 60);
t('… not an entry made later', S::staff_code_ok($old, '2612ABC', 'key12345'), false);
$wpdb->entry = null;
t('… not an entry that does not exist', S::staff_code_ok($old, '2612ABC', 'key12345'), false);
$GLOBALS['O']['emsfb_staff_code_since'] = time() - (S::OLD_CODE_DAYS + 1) * 86400;
$wpdb->entry = '2020-01-01 00:00:00';
t('… and not after its time', array(S::staff_code_ok($old, '2612ABC', 'key12345'), S::staff_code_ok($c, '2612ABC', 'key12345')), array(false, true));
t('a new key: 20 characters, another one each time', array(strlen(S::new_mail_key()), S::new_mail_key() === S::new_mail_key()), array(20, false));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
