<?php
/**
 * QA r20 M1: the paid amount and currency of every stored payment row in what leaves the site: the entries' CSV / XLSX
 * (Entries::export_cell), the browser's CSV of the page, WordPress' personal-data export (Privacy::readable_value), the
 * portal's payments (Portal_Core) and the Google Sheets row. The export of personal data had no amount for Persia Pay
 * and the newer gateways, the portal no currency for any stored row, the sheet no amount for the newer gateways.
 * Rows: tests/pay-row-shapes-r20.json. Run: php tests/test-pay-row-exports-r20.php   (the CSV of the page needs node)
 */
define('ABSPATH', __DIR__ . '/');
define('EMSFB_PLUGIN_DIRECTORY', dirname(__DIR__) . '/');
function __($v) { return $v; }
function get_locale() { return 'en_US'; }
function sanitize_text_field($s) { return is_scalar($s) ? trim(strip_tags((string) $s)) : ''; }
function current_time($t) { return '2026-12-24 10:00:00'; }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function add_action() {}
function add_filter() {}
function apply_filters($h, $v) { return $v; }
$root = dirname(__DIR__);
if (is_readable("$root/includes/payments/class-Emsfb-payment-row.php")) require "$root/includes/payments/class-Emsfb-payment-row.php";
else require "$root/includes/payments/class-Emsfb-payment-money.php";
require "$root/includes/class-Emsfb-privacy.php";
require "$root/includes/admin/class-Emsfb-entries.php";
require "$root/includes/class-Emsfb-portal-core.php";
$passed = 0; $failed = 0;
function t($name, $got, $want) {
	global $passed, $failed;
	if ($got === $want) { $passed++; echo "[PASS] {$name}\n"; return; }
	$failed++; echo "[FAIL] {$name}\n   expected " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n   got      " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n";
}
$cases = json_decode(file_get_contents(__DIR__ . '/pay-row-shapes-r20.json'), true);
$pay = function ($c) { return $c['row'] + array('id_' => 'payment', 'type' => 'payment', 'name' => 'payment', 'amount' => 0); };
$want = function ($c) { return $c['amount'] === null ? '' : trim($c['amount'] . ' ' . $c['currency']); };

$poe = new ReflectionMethod('Emsfb\\Portal_Core', 'payment_of_entry'); $poe->setAccessible(true);
$po = new ReflectionMethod('Emsfb\\Portal_Core', 'payments_of'); $po->setAccessible(true);
$sheet = null;
foreach (array(getenv('EFB_GOOGLESHEET_DIR') ?: '', "$root/vendor/googlesheet") as $d) {
	if ($d !== '' && is_readable("$d/class-Emsfb-googlesheet.php")) { require_once "$d/class-Emsfb-googlesheet.php"; $sheet = (new ReflectionClass('Emsfb\\GoogleSheetAddon'))->newInstanceWithoutConstructor(); break; }
}
$map = $sheet ? new ReflectionMethod('Emsfb\\GoogleSheetAddon', 'build_row_map') : null;
if ($map) $map->setAccessible(true); else echo "[SKIP] the Google Sheets add-on source was not found\n";
$js = array();
foreach ($cases as $c) {
	$r = $pay($c);
	$js[] = array($r);
	t("CSV: {$c['name']}", Emsfb\Entries::export_cell(array('', 'meta', '_pay', array()), array($r), array('read_' => 1), array()), $want($c));
	if ($c['amount'] !== null) t("personal data: {$c['name']}", Emsfb\Privacy::readable_value($r, array('prvRedacted' => 'x', 'esign' => 's')), $want($c));
	$o = $poe->invoke(null, array(), array($r), 'received');
	t("portal summary: {$c['name']}", array($o['currency'], $o['paid']), array($c['currency'], $c['amount'] === null ? 0 : Emsfb\Payments\Money::from_decimal($c['amount'], $c['currency'])));
	$o = $po->invoke(null, array('msg_id' => 1, 'read_' => 1, 'rows' => array($r)));
	t("portal payment: {$c['name']}", array($o[0]['amount'], $o[0]['currency']), array((string) $c['amount'], $c['currency']));
	if ($map) {
		$cell = $map->invoke($sheet, array('integration_values' => array($r)), array('field_mode' => 'all'))['payment'];
		$known = $c['amount'] === null ? '' : ($c['currency'] === '' || !empty($c['row']['value']) ? (string) ($c['row']['value'] ?? '') : $want($c));
		t("sheet: {$c['name']}", $known === '' ? preg_match('/^\d/', $cell) : strpos($cell, $known), 0);
	}
}
t('personal data: a removed payment says so', Emsfb\Privacy::readable_value(array('type' => 'payment', 'value' => Emsfb\Privacy::REDACTED, 'total' => 5), array('prvRedacted' => 'removed')), 'removed');
if ($map) {
	$row = $map->invoke($sheet, array('integration_values' => array($pay($cases[8])), 'form_fields' => array(array('type' => 'persiaPay', 'name' => 'Pay here'))), array('field_mode' => 'all'));
	t('sheet: a column mapped to the gateway field has the amount too', $row['Pay here'] ?? '', '12.50 EUR | mollie | tr_TEST');
}

$node = <<<'JS'
const fs = require('fs'), path = require('path'), root = process.argv[2];
const read = (f) => fs.readFileSync(path.join(root, 'includes/admin/assets/js', f), 'utf8');
const lf = read('list_form-efb.js'), ne = read('new-efb.js'), rv = read('response-viewer-efb.js');
const fn = (src, name) => { const i = src.indexOf('function ' + name + '('); if (i < 0) return ''; let d = 0, j = src.indexOf('{', i); for (; j < src.length; j++) { if (src[j] === '{') d++; else if (src[j] === '}' && --d === 0) break; } return src.slice(i, j + 1); };
const code = [fn(ne, 'efbParseJson'), fn(ne, 'replaceContentMessageEfb'), fn(lf, 'efb_txt_plain_efb'), fn(lf, 'efb_csv_choice_row_efb'), fn(lf, 'efb_csv_repeater_rows_efb'), rv.match(/function efbMoneyTextEfb[\s\S]*?\n}\n/) || '', rv.match(/function efbPayRowMoneyEfb[\s\S]*?\n}\n/) || '', fn(lf, 'fun_export_rows_for_Subscribe_emsFormBuilder')].join('\n');
const W = { efb_csv_opt_val_now: 'label' };
const run = new Function('window', 'efb_var', 'localStorage', 'form_type_emsFormBuilder', 'add_multi', code + '; return fun_export_rows_for_Subscribe_emsFormBuilder;')(W, { text: {} }, { removeItem() {}, setItem() {}, getItem() { return null; } }, 'form', null);
run(JSON.parse(fs.readFileSync(0, 'utf8')).map((rows, i) => ({ msg_id: String(i + 1), date: '2026-12-24', content: JSON.stringify(rows) })));
const R = W.efb_export_rows_efb, col = R[0].indexOf('payment');
console.log(JSON.stringify(R.slice(1).map((r) => (r[col] === undefined || r[col] === null ? '' : String(r[col])))));
JS;
$f = tempnam(sys_get_temp_dir(), 'efbpay') . '.js';
file_put_contents($f, $node);
$p = proc_open(array('node', $f, $root), array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes);
fwrite($pipes[0], json_encode($js)); fclose($pipes[0]);
$out = json_decode(stream_get_contents($pipes[1]), true); $err = stream_get_contents($pipes[2]); proc_close($p); unlink($f);
if (!is_array($out)) t('the CSV of the page ran', substr($err, 0, 400), '');
else foreach ($cases as $i => $c) t("CSV of the page: {$c['name']}", $out[$i] ?? null, $want($c));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
