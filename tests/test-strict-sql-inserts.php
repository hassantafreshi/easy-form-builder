<?php
/**
 * A strict database refuses a row that leaves out a NOT NULL column without a default. Every new row of a form, an entry, a
 * reply and the settings names all of them (the tables are read from the installer).
 *
 * Run: php tests/test-strict-sql-inserts.php
 */
$root = dirname(__DIR__);
$pass = 0; $fail = 0;
function t($n, $ok, $d = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $n\n"; } else { $fail++; echo "[FAIL] $n" . ($d !== '' ? ' — ' . $d : '') . "\n"; } }

$ddl = file_get_contents("$root/includes/class-Emsfb-install.php");
$need = array();
foreach (array('table_name_stng' => 'setting', 'table_name' => 'form', 'table_name_msg' => 'entry', 'table_name_rsp' => 'reply') as $var => $what) {
	if (!preg_match('/CREATE TABLE \{\$' . $var . '\} \((.*?)\) \{\$charset_collate\}/s', $ddl, $m)) { t("the $what table is in the installer", false); continue; }
	preg_match_all('/^\s*`(\w+)`([^\n]*)/m', $m[1], $c, PREG_SET_ORDER);
	foreach ($c as $x) if (stripos($x[2], 'NOT NULL') !== false && stripos($x[2], 'DEFAULT') === false && stripos($x[2], 'AUTO_INCREMENT') === false) $need[$what][] = $x[1];
}
t('the installer names the columns without a default', isset($need['form'], $need['entry'], $need['reply'], $need['setting']) && in_array('read_by', $need['entry'], true) && in_array('form_access_by', $need['form'], true), json_encode($need));

/* Which row an array is of: the keys it is known by. */
$sign = array('form' => array('form_structer', 'form_created_by', 'form_name'), 'entry' => array('form_title_x', 'track', 'content'), 'reply' => array('msg_id', 'rsp_by', 'content'), 'setting' => array('setting', 'edit_by'));
$seen = array_fill_keys(array_keys($sign), 0);
$files = array_merge(glob("$root/includes/*.php"), glob("$root/includes/admin/*.php"));
foreach ($files as $f) {
	$tok = array_values(array_filter(token_get_all(file_get_contents($f)), function ($x) { return !is_array($x) || !in_array($x[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true); }));
	$stack = array();
	foreach ($tok as $i => $x) {
		$s = is_array($x) ? $x[1] : $x;
		if ($s === '(' || $s === '[') { $stack[] = array('list' => $s === '[' || ($i && is_array($tok[$i - 1]) && $tok[$i - 1][0] === T_ARRAY), 'keys' => array(), 'line' => is_array($tok[$i - 1]) ? $tok[$i - 1][2] : 0); continue; }
		if (is_array($x) && $x[0] === T_CONSTANT_ENCAPSED_STRING && isset($tok[$i + 1]) && is_array($tok[$i + 1]) && $tok[$i + 1][0] === T_DOUBLE_ARROW && $stack) { $stack[count($stack) - 1]['keys'][] = trim($s, "'\""); if (!$stack[count($stack) - 1]['line']) $stack[count($stack) - 1]['line'] = $x[2]; continue; }
		if ($s !== ')' && $s !== ']') continue;
		$a = array_pop($stack);
		if (!$a || !$a['list']) continue;
		foreach ($sign as $what => $keys) {
			if (array_diff($keys, $a['keys'])) continue;
			$seen[$what]++;
			$miss = array_diff($need[$what], $a['keys']);
			t(basename($f) . ':' . $a['line'] . " a new $what names every column without a default", !$miss, 'missing ' . implode(', ', $miss));
		}
	}
}
t('the places are found', $seen['form'] >= 4 && $seen['entry'] >= 2 && $seen['reply'] >= 3 && $seen['setting'] >= 2, json_encode($seen));

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
