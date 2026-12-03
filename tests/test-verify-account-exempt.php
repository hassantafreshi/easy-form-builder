<?php
/**
 * F02 phase 2 (P2-3): a signed-in visitor whose account already has the value needs no code
 * (docs/feature-gaps/F02-*.fa.md, phase 2). The field's own switch otp_skip_account (off by default);
 * the e-mail is the account e-mail, the mobile is the user meta field the administrator named in the
 * verification settings (account_phone_meta, empty by default = mobiles are never exempt). The server decides:
 *  1. validate_submission(): not signed in, another address, an empty meta setting, a local number in the
 *     meta, a field without the switch → a code is still required; the matching account → an "account"
 *     claim (no challenge id) with its time; the browser's word is never enough.
 *  2. verify/send exempt_check: answers only about the signed-in visitor's own account, sends nothing and
 *     costs nothing (no SMS, no counter, no CAPTCHA); a lying browser (not signed in) gets exempt=false.
 *  3. consume() takes an account claim without a code; stamp() marks the row verified_via=account.
 *  4. The keys: sanitize_key('otp_skip_account'), the settings clamp of account_phone_meta, the field
 *     key lists, the public markup's data-skip only for a signed-in visitor (read from the source).
 *
 * Run: php tests/test-verify-account-exempt.php
 */
if (!function_exists('wp_get_current_user')) {
	function wp_get_current_user() {
		$u = isset($GLOBALS['vt_user']) ? $GLOBALS['vt_user'] : null;
		return (object) array('ID' => $u ? 7 : 0, 'user_email' => $u ? $u['email'] : '');
	}
}
if (!function_exists('get_user_meta')) {
	function get_user_meta($id, $k, $single = false) { return isset($GLOBALS['vt_user']['meta'][$k]) ? $GLOBALS['vt_user']['meta'][$k] : ''; }
}
require __DIR__ . '/verify-test-lib.php';
use Emsfb\Verification as V;

$login = function ($email, $meta = array()) { $GLOBALS['vt_logged_in'] = 1; $GLOBALS['vt_user'] = array('email' => $email, 'meta' => $meta); };
$logout = function () { unset($GLOBALS['vt_logged_in'], $GLOBALS['vt_user']); };

$db = vt_env();
vt_provider(array('ir'));
$fid = 51;
$form = array(array('type' => 'form'), vt_mobile('mob1', array('otp_skip_account' => '1')), vt_email('eml1', 'otp', array('otp_skip_account' => '1')), vt_email('eml2', 'otp'));
$ctx = function ($items, $extra = array()) use ($fid, $form) {
	return array_merge(array('fid' => $fid, 'sid' => 'sid-a', 'runtime_sid' => 'sid-a', 'fields' => $form, 'items' => $items, 'ignored' => array(), 'tokens' => array(), 'email_confirms' => array()), $extra);
};
$code = function ($r) { return $r instanceof WP_Error ? array($r->get_error_code(), $r->get_error_data()['field_id']) : 'ok'; };
$mail = array(array('id_' => 'eml1', 'value' => 'Sara@Example.com'));
$mob = array(array('id_' => 'mob1', 'value' => '+989121234567'));

/* ---------------------------------------------------------------- 1 */
$logout();
vt('not signed in: the e-mail still needs a code', $code(V::validate_submission($ctx($mail))), array('efb_verify_required', 'eml1'));
$login('other@example.com');
vt('signed in with another e-mail: a code is required', $code(V::validate_submission($ctx($mail))), array('efb_verify_required', 'eml1'));
$login('sara@example.com');
$ok = V::validate_submission($ctx($mail));
vt('the account e-mail (case does not matter): an account claim, no code', is_array($ok) ? array($ok['eml1']['via'], $ok['eml1']['cid'], $ok['eml1']['channel']) : $ok, array('account', '', 'email'));
vt('the claim carries the time (UTC)', is_array($ok) ? $ok['eml1']['verified_at'] : null, gmdate('Y-m-d H:i:s', 1800000000));
vt('a field without the switch: still a code, even for the account e-mail', $code(V::validate_submission($ctx(array(array('id_' => 'eml2', 'value' => 'sara@example.com'))))), array('efb_verify_required', 'eml2'));
$off = $form; $off[2]['otp_skip_account'] = '0';
vt('the switch off ("0"): a code is required', $code(V::validate_submission(array_merge($ctx($mail), array('fields' => $off)))), array('efb_verify_required', 'eml1'));
$login('sara@example.com', array('billing_phone' => '+989121234567'));
vt('mobile, the setting empty (default): never exempt', $code(V::validate_submission($ctx($mob))), array('efb_verify_required', 'mob1'));
V::save_settings(array_merge(V::settings(), array('account_phone_meta' => 'billing_phone')));
$ok = V::validate_submission($ctx($mob));
vt('mobile, the named meta holds the same number: an account claim', is_array($ok) ? array($ok['mob1']['via'], $ok['mob1']['channel']) : $ok, array('account', 'sms'));
vt('mobile, the form has the number with Persian digits and spaces: the same number', is_array(V::validate_submission($ctx(array(array('id_' => 'mob1', 'value' => '+98 912 123 ۴۵۶۷'))))), true);
$login('sara@example.com', array('billing_phone' => '+989129999999'));
vt('mobile, the account has another number: a code is required', $code(V::validate_submission($ctx($mob))), array('efb_verify_required', 'mob1'));
$login('sara@example.com', array('billing_phone' => '09121234567'));
vt('mobile, the meta holds a local number (no country code): not a match', $code(V::validate_submission($ctx($mob))), array('efb_verify_required', 'mob1'));
$login('sara@example.com', array('billing_phone' => array('+989121234567')));
vt('mobile, the meta is not text: not a match', $code(V::validate_submission($ctx($mob))), array('efb_verify_required', 'mob1'));

/* ---------------------------------------------------------------- 2 */
$login('sara@example.com', array('billing_phone' => '+989121234567'));
$GLOBALS['vt_forms'][$fid] = $form;
$GLOBALS['vt_sms'] = array();
$r = vt_send($fid, 'mob1', '+989121234567', 'sid-a', array('exempt_check' => 1));
vt('exempt_check, the account number: exempt, nothing sent', array($r[0], $r[1]['success'] ?? null, $r[1]['exempt'] ?? null, count($GLOBALS['vt_sms'])), array(200, true, true, 0));
$r = vt_send($fid, 'eml1', 'nobody@example.com', 'sid-a', array('exempt_check' => 1));
vt('exempt_check, another e-mail: not exempt', $r[1]['exempt'] ?? null, false);
$r = vt_send($fid, 'eml2', 'sara@example.com', 'sid-a', array('exempt_check' => 1));
vt('exempt_check on a field without the switch: not exempt', $r[1]['exempt'] ?? null, false);
$logout();
$r = vt_send($fid, 'eml1', 'sara@example.com', 'sid-a', array('exempt_check' => 1));
vt('a lying browser (not signed in) asks: not exempt', $r[1]['exempt'] ?? null, false);
$n = 0; for ($i = 0; $i < 12; $i++) { $r = vt_send($fid, 'eml1', 'sara@example.com', 'sid-a', array('exempt_check' => 1)); if (($r[1]['success'] ?? null) === true) $n++; }
vt('exempt_check spends no send counter (12 asks, all answered)', $n, 12);
$r = vt_send($fid, 'mob1', '+989121234567');
vt('a real code request after the asks still works (the counter is untouched)', array($r[0], $r[1]['success'] ?? null, count($GLOBALS['vt_sms'])), array(200, true, 1));

/* ---------------------------------------------------------------- 3 */
$claim = array('cid' => '', 'field_id' => 'eml1', 'channel' => 'email', 'value' => 'sara@example.com', 'via' => 'account', 'verified_at' => '2027-01-15 08:00:00');
vt('consume(): an account claim is taken without a code', V::consume(array($claim)), 1);
vt('consume(): a claim without a challenge id that is not "account" is refused', V::consume(array(array('cid' => '', 'channel' => 'email'))), 0);
$row = V::stamp(array('id_' => 'eml1', 'value' => 'sara@example.com', 'verified_via' => 'account', 'verified_at' => '1999-01-01 00:00:00'), $claim);
vt('stamp(): verified, the server\'s time and verified_via=account', array($row['verified'], $row['verified_at'], $row['verified_via']), array('email', '2027-01-15 08:00:00', 'account'));
$row = V::stamp(array('id_' => 'eml1', 'value' => 'x', 'verified_via' => 'account'), array('channel' => 'email', 'cid' => 'c1', 'verified_at' => '2027-01-15 08:00:00'));
vt('stamp(): a code claim drops the browser\'s verified_via', isset($row['verified_via']), false);

/* ---------------------------------------------------------------- 4 */
vt('sanitize_key otp_skip_account: on → "1", junk → "0"', array(V::sanitize_key('otp_skip_account', 'true'), V::sanitize_key('otp_skip_account', '<b>')), array('1', '0'));
vt('the key is in both field key lists', array(in_array('otp_skip_account', V::MOBILE_KEYS, true), in_array('otp_skip_account', V::EMAIL_KEYS, true)), array(true, true));
vt('settings: account_phone_meta defaults to empty', V::clamp(array())['account_phone_meta'], '');
vt('settings: account_phone_meta keeps a meta key only (no spaces, quotes, markup)', V::clamp(array('account_phone_meta' => " billing_phone'<b>"))['account_phone_meta'], 'billing_phoneb');
vt('settings: account_phone_meta at most 64 characters', strlen(V::clamp(array('account_phone_meta' => str_repeat('a', 90)))['account_phone_meta']), 64);
vt('settings: a non-text value → empty', V::clamp(array('account_phone_meta' => array('x')))['account_phone_meta'], '');
$fb = file_get_contents(__DIR__ . '/../includes/class-Emsfb-formbuilder.php');
vt('markup: data-skip only for a field with the switch and a signed-in visitor', strpos($fb, "!empty(\$spec['skip']) && function_exists('is_user_logged_in') && is_user_logged_in() ? ' data-skip=\"1\"'") !== false, true);
$js = file_get_contents(__DIR__ . '/../public/assets/js/verify-efb.js');
vt('browser: asks with exempt_check, never decides alone', strpos($js, 'exempt_check: 1') !== false && strpos($js, 'probeAccount') !== false, true);

// Review 2 S14: the user meta must be one users cannot change (billing_phone on a shop is typed by the customer).
vt_env();
$fx = file_get_contents(__DIR__ . '/../includes/functions.php');
$vs = file_get_contents(__DIR__ . '/../includes/admin/assets/js/verify-settings-efb.js');
vt('S14: the meta field is empty by default (mobile fields never skip the code)', V::settings()['account_phone_meta'], '');
vt('S14: the help says it must be a field users cannot change, and never billing_phone', array(strpos($fx, 'Only a field users cannot change themselves') !== false, strpos($fx, 'For example billing_phone') === false), array(true, true));
vt('S14: the settings box no longer suggests billing_phone', array(strpos($vs, "placeholder: 'billing_phone'") === false, strpos($vs, 'Only a field users cannot change themselves') !== false), array(true, true));

vt_done();
