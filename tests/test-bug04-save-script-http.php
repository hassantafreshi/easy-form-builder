<?php
/**
 * BUG-04 c (BUGS-FOUND rows 14 and 598) on the real WordPress of tests/e2e-wp (skips without it): the builder's Save
 * (admin AJAX update_form_Emsfb) had an isScript() check that never matched (it ran on json_encode() of the text, so
 * `<\/script>` and `type=\"` never fit its pattern, and a parenthesis was misplaced). It was removed; the sanitizer
 * (sanitize_obj_msg_efb) is what keeps a script out. This test proves a <script> (and an event-handler attribute) put
 * into every kind of text of a saved form never reaches the stored form nor the public page:
 *  - a label, a description, a placeholder, a default value, an option label, the form name, the thank-you text,
 *    the button text; plain `<script>`, `<script type="text/javascript">`, upper case, an `<img onerror>`;
 *  - the save still answers success (the text is cleaned, not refused);
 *  - the public page holds none of the injected code, in its HTML or in the copy of the form it carries.
 *
 * Run (under your site's e2e lock): source the e2e env; php tests/test-bug04-save-script-http.php
 */
$passed = 0; $failed = 0;
function t($name, $ok, $detail = null) { global $passed, $failed; if ($ok) { echo "[PASS] {$name}\n"; $passed++; } else { echo "[FAIL] {$name}" . ($detail !== null ? '  ' . substr(json_encode($detail), 0, 600) : '') . "\n"; $failed++; } }
require __DIR__ . '/f11-http-lib.php';
$H = new EfbF11Http();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }

$H->login(getenv('EFB_E2E_USER') ?: 'admin', getenv('EFB_E2E_PASS') ?: 'admin-pass-123');
$nonce = $H->prepare(0)['json']['nonce'] ?? '';
$ajax = function ($data) use ($H, &$nonce) {
	$r = $H->http('POST', '/wp-admin/admin-ajax.php', http_build_query(array_merge(array('nonce' => $nonce), $data)), array('Content-Type' => 'application/x-www-form-urlencoded'), false);
	return is_array($r['json']) && isset($r['json']['data']) ? $r['json']['data'] : array('raw' => $r['body'], 'status' => $r['status']);
};
$F = $H->ctl('f03-form', 'BUG04 script save', json_encode(array(
	array('key' => 'nm', 'type' => 'text', 'name' => 'Name'),
	array('key' => 'ch', 'type' => 'radio', 'name' => 'Pick'),
	array('key' => 'o1', 'type' => 'option', 'parent_key' => 'ch', 'value' => 'One', 'name' => 'One'),
)), '');
$fid = (int) $F['form_id'];
$rows = $H->ctl('form', (string) $fid)['form_structer'];
$P = array(
	'a' => '<script>alert("efbxA")</script>',
	'b' => '<script type="text/javascript">alert(\'efbxB\')</script>',
	'c' => '<SCRIPT SRC="https://evil.test/efbxC.js"></SCRIPT>',
	'd' => '<img src=x onerror="alert(\'efbxD\')">',
);
foreach ($rows as $i => $r) {
	if (($r['id_'] ?? '') === $F['ids']['nm']) {
		$rows[$i]['name'] = 'Name ' . $P['a'];
		$rows[$i]['message'] = 'Help ' . $P['b'];
		$rows[$i]['placeholder'] = 'Type ' . $P['c'];
		$rows[$i]['value'] = 'Default ' . $P['d'];
	}
	if (($r['type'] ?? '') === 'option') $rows[$i]['value'] = 'One ' . $P['a'];
}
$rows[0]['formName'] = 'BUG04 ' . $P['b'];
$rows[0]['button_single_text'] = 'Send ' . $P['d'];
$rows[0]['thank_you_message']['thankYou'] = 'Thanks ' . $P['c'];
$s = $ajax(array('action' => 'update_form_Emsfb', 'id' => $fid, 'name' => 'BUG04 ' . $P['a'], 'value' => json_encode($rows, JSON_UNESCAPED_UNICODE)));
t('the save answers success: the text is cleaned, not refused', ($s['success'] ?? false) === true, $s);

$stored = $H->ctl('form', (string) $fid);
$raw = json_encode($stored, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
t('the stored form has no <script', stripos($raw, '<script') === false, substr($raw, 0, 400));
t('the stored form has no event-handler attribute (onerror=)', stripos($raw, 'onerror') === false);
t('the stored form has none of the injected calls (efbxA…D)', !preg_match('/alert\([\'"\\\\]*efbx|efbxC\.js/i', $raw), substr($raw, 0, 400));
t('the visible text around them is kept (Name, Help, Thanks)', strpos($raw, 'Name') !== false && strpos($raw, 'Help') !== false && strpos($raw, 'Thanks') !== false);

$H->fresh_jar();
$g = $H->http('GET', $H->page($fid), null, array(), false);
$body = $g['body'];
t('the public page draws the form', $g['status'] === 200 && strpos($body, $F['ids']['nm']) !== false, $g['status']);
t('the public page holds none of the injected code (HTML and the form copy it carries)', !preg_match('/efbx[ABCD]/', $body), array_slice(preg_grep('/efbx/', explode("\n", $body)), 0, 3));
t('no <script> on the page carries an alert( call', !preg_match('#<script[^>]*>[^<]*alert\(#i', $body));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
