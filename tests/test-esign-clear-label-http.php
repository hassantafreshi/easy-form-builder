<?php
/**
 * Review 2 input B2: a signature field made through the API without button_single_text printed a Clear button with
 * no text, so it had no accessible name. Now the button falls back to the translated "Clear"; a field with its own
 * text keeps it.
 *
 * Needs the e2e site (EFB_E2E_WPCLI, EFB_E2E_URL, EFB_WP_ROOT). Run: php tests/test-esign-clear-label-http.php
 */
require __DIR__ . '/f11-http-lib.php';
$passed = 0;
$failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . json_encode($expected, JSON_UNESCAPED_UNICODE) . ', got ' . json_encode($actual, JSON_UNESCAPED_UNICODE) . "\n";
	$failed++;
}
$H = new EfbF11Http();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$wpe = function ($php) use ($H) { $parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', $php, '--path=' . $H->site, '--allow-root')); return trim((string) shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null')); };
$seed = $wpe('
  global $wpdb;
  $f = function ($id, $extra) { return array_merge(array("id_" => $id, "dataId" => $id . "-id", "type" => "esign", "elementId" => "esign", "name" => "Sign " . $id, "amount" => 2, "step" => 1, "required" => 0,
    "size" => 100, "label_position" => "up", "el_border_color" => "border-d", "el_height" => "h-d-efb", "button_color" => "btn-primary", "icon" => "bi-x-lg", "icon_color" => "default"), $extra); };
  $rows = array(array("type" => "form", "steps" => 1, "formName" => "B2 esign", "trackingCode" => "1", "EfbVersion" => 2, "button_single_text" => "Send", "button_color" => "btn-primary", "button_state" => "single", "stateForm" => "0", "captcha" => ""),
    array("id_" => "1", "type" => "step", "dataId" => "1", "id" => "1", "name" => "Step", "icon" => "bi-ui-checks-grid", "step" => 1, "amount" => 1, "EfbVersion" => 2, "visible" => 1),
    $f("b2nolabel", array()), $f("b2ownlabl", array("button_single_text" => "Start again")));
  $json = str_replace("\"", "\\\\\"", wp_json_encode($rows, JSON_UNESCAPED_UNICODE));
  $wpdb->insert($wpdb->prefix . "emsfb_form", array("form_name" => "B2 esign", "form_structer" => $json, "form_email" => "", "form_created_by" => 1, "form_type" => "form", "form_create_date" => current_time("mysql")));
  $fid = (int) $wpdb->insert_id;
  $pid = wp_insert_post(array("post_type" => "page", "post_status" => "publish", "post_title" => "B2 " . $fid, "post_content" => "[EMS_Form_Builder id=" . $fid . "]", "meta_input" => array("_efb_e2e" => 1)));
  echo wp_json_encode(array("fid" => $fid, "pid" => $pid, "url" => get_permalink($pid)));');
$S = json_decode(substr($seed, strrpos($seed, "\n") === false ? 0 : strrpos($seed, "\n") + 1), true);
$html = (string) $H->http('GET', parse_url($S['url'], PHP_URL_PATH) . (parse_url($S['url'], PHP_URL_QUERY) ? '?' . parse_url($S['url'], PHP_URL_QUERY) : ''))['body'];
$label = function ($id) use ($html) { return preg_match("/id='" . $id . "_button_single_text'[^>]*>([^<]*)</", $html, $m) ? trim($m[1]) : null; };
t('setup: both signature fields are on the page', array($label('b2nolabel') !== null, $label('b2ownlabl') !== null), array(true, true));
t('B2 no button text: the button says "Clear" (its accessible name)', $label('b2nolabel'), 'Clear');
t('B2 its own text is kept', $label('b2ownlabl'), 'Start again');
$wpe('wp_delete_post(' . (int) $S['pid'] . ', true); global $wpdb; $wpdb->delete($wpdb->prefix . "emsfb_form", array("form_id" => ' . (int) $S['fid'] . '));');
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
