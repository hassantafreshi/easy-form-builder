<?php
/**
 * F14-H: the server's CSV (Entries::csv_cell / csv_line) and the browser's (convertToCSV_emsFormBuilder in
 * list_form-efb.js) give the same bytes for the same cells: tokens (@n#, @efb@nq#, @efb@dq#, @efb@sq#, @efb@vq#,
 * @prv@), formula-looking cells escaped with "'" (= + - @ TAB CR, also after spaces or new lines, full-width, and
 * after a ; TAB or new line inside a cell, also with a quote between) but plain numbers and ordinary lists kept, quoting of " , ; CR LF,
 * Persian text, empty cells. The JS function is lifted from the shipped file and run by node.
 *
 * Run: php tests/test-export-csv-parity.php   (needs node)
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
require_once __DIR__ . '/../includes/class-Emsfb-privacy.php';
require_once __DIR__ . '/../includes/admin/class-Emsfb-entries.php';
use Emsfb\Entries;

$rows = array(
	array('Name', 'Note', 'Formula', 'Number', 'نام'),
	array('Ali "the 1st"', "line1@n#line2", '=HYPERLINK("x")', '-5', 'علی، رضا'),
	array('a,b', 'semi;colon', '+cmd', '+1.5', '@efb@dq#quoted@efb@dq#'),
	array('@user', "tab\there", "\tstarts with tab", '3,14', '@prv@'),
	array('', 'it@efb@sq#s', 'back@efb@vq#tick', '-', '@efb@nq#start'),
	array("cr\rinside", 'plain', '-1e5', '0', '=1+1'),
	array('@n#=1+1', ' +1+1', "\u{FF1D}1+1", ' -5', "\u{FF20}SUM(1)"),
	array('x;=1+1;y', "a@n# =1+1", "a;-1+x|'y'!A0", "a\t@SUM(1)", "a;\u{FF0B}SUM(1)"),
	array('x;"=1+1";y', 'x; ""@SUM(1)', "a@n#\"\u{FF1D}1", 'size 10";-5', 'say "a"; "b"; "-5"'),
	array("shopping:@n#- milk@n#- bread (2)", '10;-5', "tel;+98 912", "a;b@n#c", "last"),
);
$php = "\xEF\xBB\xBF" . implode("\r\n", array_map(array('Emsfb\\Entries', 'csv_line'), $rows));
$src = file_get_contents(__DIR__ . '/../includes/admin/assets/js/list_form-efb.js');
preg_match('/function convertToCSV_emsFormBuilder\(objArray\) \{[\s\S]*?\n\}\n/', $src, $m);
t('the JS function was found in list_form-efb.js', isset($m[0]), true);
/* convertToCSV_emsFormBuilder() decodes the "Removed for privacy" phrase with efb_txt_plain_efb() (same file). */
preg_match('/function efb_txt_plain_efb\(v\) \{[\s\S]*?\n\}\n/', $src, $mp);
t('efb_txt_plain_efb() was found in list_form-efb.js', isset($mp[0]), true);
$js = "var efb_var = { text: {} };\n" . ($mp[0] ?? '') . $m[0] . "\nprocess.stdout.write(Buffer.from(convertToCSV_emsFormBuilder(JSON.parse(require('fs').readFileSync(0, 'utf8'))), 'utf8').toString('base64'));";
$tmp = tempnam(sys_get_temp_dir(), 'efbcsv') . '.js';
file_put_contents($tmp, $js);
$p = proc_open('node ' . escapeshellarg($tmp), array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
fwrite($pipes[0], json_encode($rows));
fclose($pipes[0]);
$out = base64_decode(stream_get_contents($pipes[1]));
$err = stream_get_contents($pipes[2]);
proc_close($p);
@unlink($tmp);
t('node ran', $err, '');
t('PHP and JS give the same bytes (BOM, CRLF, quoting, formula guard, tokens)', bin2hex($php) === bin2hex($out), true);
if ($php !== $out) { echo "PHP: " . json_encode($php) . "\nJS:  " . json_encode($out) . "\n"; }
t('a formula gets an apostrophe; a plain negative or signed number does not', array(Entries::csv_cell('=1+1'), Entries::csv_cell('-5'), Entries::csv_cell('+1.5'), Entries::csv_cell('@user'), Entries::csv_cell('-')), array("'=1+1", '-5', '+1.5', "'@user", "'-"));
t('a formula after leading spaces or new lines, or full-width, gets one too', array(Entries::csv_cell('@n#=1+1'), Entries::csv_cell(' +1+1'), Entries::csv_cell("\u{FF1D}1+1"), Entries::csv_cell("\xC3 =1+1"), Entries::csv_cell("\xC3;=1+1")), array("\"'\n'=1+1\"", "' +1+1", "'\u{FF1D}1+1", "\xC3 =1+1", "\"\xC3;'=1+1\""));
t('a formula after a ; or a new line inside the cell gets one', array(Entries::csv_cell('x;=1+1;y'), Entries::csv_cell("a;-1+x|'y'!A0")), array("\"x;'=1+1;y\"", "\"a;'-1+x|'y'!A0\""));
t('... also with a quote between; quoted words and numbers stay', array(Entries::csv_cell('x;"=1+1'), Entries::csv_cell('say "a"; "b"; "-5"')), array('"x;""\'=1+1"', '"say ""a""; ""b""; ""-5"""'));
t('ordinary lists, numbers and phone numbers inside a cell stay as they are', array(Entries::csv_cell('shopping:@n#- milk@n#- bread (2)'), Entries::csv_cell('10;-5'), Entries::csv_cell('tel;+98 912'), Entries::csv_cell(' -5')), array("\"shopping:\n- milk\n- bread (2)\"", '"10;-5"', '"tel;+98 912"', ' -5'));
t('quotes doubled, the cell quoted', Entries::csv_cell('say "hi", ok'), '"say ""hi"", ok"');
t('an anonymized answer reads "Removed for privacy"', Entries::csv_cell('@prv@'), 'Removed for privacy');
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
