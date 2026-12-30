<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * A table with another character set than the plugin's (utf8mb3 or latin1, after an import of a database):
 *  1 \emsfb_text_for_table_efb() gives it utf8mb4 back once, and only when the text needs it;
 *  2 without the right to do that, or over 100 MB, the signs it has no place for become HTML codes and nothing else changes;
 *  3 the codes are read back as signs (emsfb_codes_to_text_efb(), Privacy::decode_content()), and no code ever becomes < > & or a quote.
 *
 * Run: php tests/test-table-charset-wp.php   (a stand-in for the database; nothing is written)
 */
require_once __DIR__ . '/wp-env.php';
require efb_test_wp_load_or_skip();
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n"; $failed++;
}
class EfbCharsetDb {
	public $prefix = 'wp_'; public $charset = 'utf8mb4'; public $set; public $alter = true; public $len = 1000; public $asked = array();
	public function __construct($set) { $this->set = $set; }
	public function get_col_charset($t, $c) { $v = apply_filters('pre_get_col_charset', null, $t, $c); return $v === null ? $this->set : $v; }
	public function get_var($q) { return $this->len; }
	public function prepare($q, ...$a) { return vsprintf(strtr($q, array('%i' => '`%s`', '%s' => "'%s'")), $a); }
	public function query($q) { $this->asked[] = $q; return $this->alter; }
}
$real = $GLOBALS['wpdb'];
$run = static function ($set, $text, $change = array(), $times = 1) use ($real) {
	$db = new EfbCharsetDb($set); foreach ($change as $k => $v) $db->$k = $v;
	$GLOBALS['wpdb'] = $db;
	for ($i = 0; $i < $times; $i++) $out = \emsfb_text_for_table_efb('emsfb_msg_', $text);
	$GLOBALS['wpdb'] = $real; remove_all_filters('pre_get_table_charset'); remove_all_filters('pre_get_col_charset');
	return array($out, count($db->asked), $db->asked[0] ?? '');
};
$emo = "Mary \u{1F600} \u{20BB7} <b> & \"q\""; $fa = "\u{0633}\u{0644}\u{0627}\u{0645} \u{1F600}";
t('1 utf8mb3, emoji: converted, the text as typed', $run('utf8mb3', $emo), array($emo, 1, 'ALTER TABLE `wp_emsfb_msg_` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'));
t('1 latin1, Persian: converted', array_slice($run('latin1', $fa), 0, 2), array($fa, 1));
t('1 twice in one request: converted once', array_slice($run('utf8', $emo, array(), 3), 0, 2), array($emo, 1));
t('1 utf8mb3, Persian without emoji: nothing to do', array_slice($run('utf8mb3', "\u{0633}\u{0644}\u{0627}\u{0645}"), 0, 2), array("\u{0633}\u{0644}\u{0627}\u{0645}", 0));
t('1 plain text: nothing to do', array_slice($run('latin1', 'Mary <b>'), 0, 2), array('Mary <b>', 0));
foreach (array('utf8mb4', 'binary', 'gbk', false, new WP_Error('x', 'y')) as $s) t('1 ' . (is_string($s) ? $s : gettype($s)) . ': left alone', array_slice($run($s, $emo), 0, 2), array($emo, 0));
t('1 a connection without utf8mb4: left alone', array_slice($run('utf8', $emo, array('charset' => 'utf8')), 0, 2), array($emo, 0));
$a = $run('utf8mb3', $emo, array('alter' => false));
t('2 no right to convert: codes for the emoji, the rest as typed', $a[0], 'Mary &#128512; &#134071; <b> & "q"');
$b = $run('utf8mb3', $emo, array('len' => 200 * MB_IN_BYTES));
t('2 a very large table is not converted in a request', array($b[0], $b[1]), array($a[0], 0));
$c = $run('latin1', $fa, array('alter' => false));
t('2 latin1: pure ASCII, so nothing becomes "?"', preg_match('/[^\x00-\x7F]/', $c[0]), 0);
t('3 read back', array(emsfb_codes_to_text_efb($a[0]), emsfb_codes_to_text_efb($c[0]), emsfb_codes_to_text_efb('&#x1f600;')), array($emo, $fa, "\u{1F600}"));
$row = array(array('id_' => 'a', 'type' => 'text', 'value' => "\u{1F600} \u{0633}"));
$raw = str_replace(array("\u{1F600}", '"'), array('&#128512;', '\\"'), json_encode($row, JSON_UNESCAPED_UNICODE));
t('3 an entry stored with codes reads as typed', \Emsfb\Privacy::decode_content($raw), $row);
foreach (array('&#60;script&#62;', '&#x3c;img&#x3E;', '&#0034;', '&#39;', '&#038;', '&#92;', '&#000;', '&#0;', '&#xD800;', '&#9999999;', '&#x22;', '&lt;', '&#;') as $bad) t("3 $bad stays what it is", emsfb_codes_to_text_efb($bad), $bad);
// 4 everything a person typed, not only the entry: with a database that has no place for the signs and may not be changed.
$name = str_repeat("\u{0641}\u{0631}\u{0645} ", 40) . "\u{1F600}";
$GLOBALS['wpdb'] = $db = new EfbCharsetDb('latin1'); $db->alter = false;
$cut = \emsfb_text_for_table_efb('emsfb_form', $name, 'form_name', 250);
$GLOBALS['wpdb'] = $real;
t('4 a long name keeps to its column, whole codes only', array(strlen($cut) <= 250, preg_match('/^(?:&#\d+;| )+$/', $cut), strpos($name, emsfb_codes_to_text_efb($cut))), array(true, 1, 0));
$code = static function ($s) { return mb_encode_numericentity($s, array(0x80, 0x10FFFF, 0, 0x1FFFFF), 'UTF-8'); };
$P = $real->prefix; $form = array(array('type' => 'form', 'steps' => 1, 'formName' => $fa), array('id_' => 'a', 'type' => 'text', 'name' => $fa));
$real->insert($P . 'emsfb_form', array('form_name' => $code($fa), 'form_structer' => $code(str_replace('"', '\\"', json_encode($form, JSON_UNESCAPED_UNICODE))), 'form_email' => '', 'form_created_by' => 1, 'form_type' => 'form', 'form_access_by' => '', 'form_create_date' => '2026-01-02 03:04:05'));
$fid = (int) $real->insert_id;
$st = \Emsfb\Form_Update::stored($fid);
t('4 the builder and the programs read a form kept with codes as typed', array($st['form_name'], $st['rows'][1]['name']), array($fa, $fa));
$list = array_values(array_filter((array) (new \efbFunction())->efb_list_form(), static function ($r) use ($fid) { return (int) $r->form_id === $fid; }));
t('4 the list of forms shows the name as typed', $list[0]->form_name ?? null, $fa);
$real->insert($P . 'emsfb_msg_', array('form_id' => $fid, 'track' => 'CHARSET' . $fid, 'ip' => '', 'form_title_x' => 'x', 'content' => '[]', 'date' => '2026-01-02 03:04:05', 'read_' => 0, 'read_by' => '', 'read_date' => '2026-01-02 03:04:05'));
$mid = (int) $real->insert_id;
require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/class-Emsfb-entries.php';
$real->insert($P . 'emsfb_msg_notes_', array('msg_id' => $mid, 'user_id' => 1, 'note' => $code($fa) . ' &#60;b&#62;', 'date' => '2026-01-02 03:04:05'));
$notes = \Emsfb\Entries::notes_of($mid);
t('4 a note reads as typed, a coded "<" stays a code', $notes[0]['note'] ?? null, $fa . ' &#60;b&#62;');
$pub = (new ReflectionClass('Emsfb\\_Public'))->newInstanceWithoutConstructor();
$m = new ReflectionMethod($pub, 'smart_public_content_efb'); $m->setAccessible(true);
t('4 the visitor\'s look-up shows the answer as typed', $m->invoke($pub, $code($raw), $fid), str_replace('&#128512;', "\u{1F600}", $raw));
$real->delete($P . 'emsfb_form', array('form_id' => $fid)); $real->delete($P . 'emsfb_msg_', array('msg_id' => $mid)); $real->delete($P . 'emsfb_msg_notes_', array('msg_id' => $mid));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
