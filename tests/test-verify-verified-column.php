<?php
/**
 * F02 phase 2 (P2-2): the "Verified" mark with its time, everywhere an entry is read.
 *  1. The stored row: Verification::stamp() writes verified (sms / email) and verified_at (the UTC time the code
 *     was accepted, from the challenge row) on the server; whatever the browser sent for verified_at /
 *     verified_via is dropped; a malformed time is not stored. Both submit paths call stamp() (read from the
 *     source: the form handler and the legacy gateways' paid entry).
 *  2. validate_submission() reads verified_at from the challenge row, so the time is when the code was
 *     accepted, not when the form was sent.
 *  3. The e-mail tag {verified:<field id>} (Smart_Tags registry, filter efb_smart_tags_registry):
 *     "Yes (YYYY-MM-DD HH:MM UTC)", "Verified with the account" (P2-3), "No" for a value without the mark,
 *     the fallback for an empty answer; e-mails only (not a thanks message, not a hidden field).
 *  4. The response viewer (read from the source): the badge shows the time in <bdi>, the account variant,
 *     and a grey "Not verified" for a code field without the mark; the list publishes the code fields.
 *
 * Run: php tests/test-verify-verified-column.php
 */
require __DIR__ . '/verify-test-lib.php';
if (!function_exists('did_action')) { function did_action($h) { return 1; } }
require_once __DIR__ . '/../includes/class-Emsfb-smart-tags.php';
use Emsfb\Verification as V;
use Emsfb\Smart_Tags as ST;

$db = vt_env();
vt_provider(array('ir'));

/* ---------------------------------------------------------------- 1 */
$claim = array('cid' => 'c1', 'field_id' => 'mob1', 'channel' => 'sms', 'value' => '+989121234567', 'verified_at' => '2027-01-15 08:00:00');
$row = V::stamp(array('id_' => 'mob1', 'value' => '+989121234567', 'verified' => 'email', 'verified_at' => '2001-01-01 00:00:00', 'verified_via' => 'account'), $claim);
vt('stamp(): the server\'s channel and time replace the browser\'s', array($row['verified'], $row['verified_at'], isset($row['verified_via'])), array('sms', '2027-01-15 08:00:00', false));
$row = V::stamp(array('id_' => 'mob1', 'value' => 'x'), array('channel' => 'sms', 'verified_at' => '2027-01-15 08:00:00<script>'));
vt('stamp(): a malformed time is not stored', isset($row['verified_at']), false);
vt('stamp(): a non-row is given back untouched', V::stamp('x', $claim), 'x');
$pub = file_get_contents(__DIR__ . '/../includes/class-Emsfb-public.php');
vt('both submit paths stamp the row (form handler, legacy gateways)', substr_count($pub, '\\Emsfb\\Verification::stamp('), 2);
vt('no path writes the verified key by hand any more', preg_match("/\\['verified'\\]\\s*=\\s*\\\$vr/", $pub), 0);

/* ---------------------------------------------------------------- 2 */
$fid = 61;
$form = array(array('type' => 'form'), vt_mobile('mob1'));
$norm = V::normalize_destination('sms', '+989121234567');
V::$now = 1800000000;
$c = V::create_challenge(array('fid' => $fid, 'field_id' => 'mob1', 'channel' => 'sms', 'dest_hash' => V::dest_hash('sms', $norm), 'dest_mask' => V::mask('sms', $norm), 'sid' => 'sid-a', 'code' => '111111', 'max_attempts' => 5, 'ttl' => 300));
V::mark_verified($c['challenge_id']);
$tok = V::token_issue(array('cid' => $c['challenge_id'], 'fid' => $fid, 'fld' => 'mob1', 'ch' => 'sms', 'dh' => V::dest_hash('sms', $norm), 'sid' => 'sid-a'));
V::$now = 1800000000 + 600; // the form is sent ten minutes later
$cl = V::validate_submission(array('fid' => $fid, 'sid' => 'sid-a', 'runtime_sid' => 'sid-a', 'fields' => $form, 'items' => array(array('id_' => 'mob1', 'value' => '+989121234567')), 'ignored' => array(), 'tokens' => array('mob1' => $tok), 'email_confirms' => array()));
vt('the claim\'s time is when the code was accepted (not the submit)', is_array($cl) ? $cl['mob1']['verified_at'] : $cl, gmdate('Y-m-d H:i:s', 1800000000));

/* ---------------------------------------------------------------- 3 */
$reg = V::smart_tags(array());
vt('registry entry "verified" for the two e-mails only', $reg['verified']['places'], array('email_admin', 'email_visitor'));
$rows = array(
	V::stamp(array('id_' => 'mob1', 'type' => 'mobile', 'value' => '+989121234567'), $claim),
	V::stamp(array('id_' => 'eml1', 'type' => 'email', 'value' => 'a@b.co'), array('channel' => 'email', 'via' => 'account', 'verified_at' => '2027-01-15 09:30:00')),
	array('id_' => 'eml2', 'type' => 'email', 'value' => 'old@b.co'),
	array('id_' => 'eml3', 'type' => 'email', 'value' => ''),
	array('id_' => 'txt', 'type' => 'text', 'value' => 'hi', 'verified' => 'fax'),
	array('id_' => 'pw', 'type' => 'password', 'value' => 'secret'),
);
vt('entry_of() without the filter: the code and access rows only (nothing of the answer)', ST::entry_of($rows, 'T-1'), array('track' => 'T-1'));
$GLOBALS['efb_filters']['efb_smart_tags_entry'][] = array('\\Emsfb\\Verification', 'smart_entry');
$entry = ST::entry_of($rows, 'T-1');
vt('efb_smart_tags_entry: the marks only (time, account), "no mark" for a mobile / e-mail value; no other value travels', $entry['vrf'], array('mob1' => array('at' => '2027-01-15 08:00:00', 'via' => ''), 'eml1' => array('at' => '2027-01-15 09:30:00', 'via' => 'account'), 'eml2' => false));
vt('… and no password, no text answer', strpos(json_encode($entry), 'secret') === false && strpos(json_encode($entry), 'hi') === false, true);
$ctx = array('entry' => $entry);
$val = $reg['verified']['value'];
vt('{verified:mob1} → Yes (time UTC)', $val('mob1', $ctx), 'Yes (2027-01-15 08:00 UTC)');
vt('{verified:eml1} → with the account', $val('eml1', $ctx), 'Verified with the account (2027-01-15 09:30 UTC)');
vt('{verified:eml2} → No (a value without the mark)', $val('eml2', $ctx), 'No');
vt('{verified:eml3} → nothing (the fallback)', $val('eml3', $ctx), null);
vt('{verified:<bad id>} → nothing', $val('a b', $ctx), null);
vt('{verified:txt} (not a mobile / e-mail, a forged mark) → nothing', $val('txt', $ctx), null);
$GLOBALS['efb_filters']['efb_smart_tags_registry'][] = array('\\Emsfb\\Verification', 'smart_tags');
vt('through Smart_Tags: the admin e-mail resolves it', ST::resolve('Mobile verified: {verified:mob1}', $ctx, 'text', 'email_admin'), 'Mobile verified: Yes (2027-01-15 08:00 UTC)');
vt('through Smart_Tags: the fallback for an empty answer', ST::resolve('{verified:eml3|n/a}', $ctx, 'text', 'email_visitor'), 'n/a');
vt('not in a thanks message (gives its fallback)', ST::resolve('{verified:mob1|-}', $ctx, 'text', 'message'), '-');
vt('not in a hidden field', ST::allowed('hidden', 'verified', 'mob1'), false);

/* ---------------------------------------------------------------- 4 */
$rv = file_get_contents(__DIR__ . '/../includes/admin/assets/js/response-viewer-efb.js');
vt('viewer: the time in <bdi>', strpos($rv, '<bdi>${text_nr_efb(vrfWhenEfb, 1)}</bdi>') !== false, true);
vt('viewer: the account variant', strpos($rv, "c.verified_via === 'account' ? vrfTxtEfb('vrfBadgeAccount'") !== false, true);
vt('viewer: a grey "Not verified" for a code field without the mark', strpos($rv, 'data-verified="none"') !== false && strpos($rv, "vrfTxtEfb('vrfNotVerified'") !== false, true);
$en = file_get_contents(__DIR__ . '/../includes/admin/assets/js/entries-efb.js');
vt('the list publishes the code fields for the viewer', strpos($en, 'W.efb_vrf_fields_efb[f.id] = f.vrf') !== false, true);

vt_done();
