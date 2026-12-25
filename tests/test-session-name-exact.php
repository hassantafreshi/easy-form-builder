<?php
/**
 * A form session is known by its name exactly as the site gave it out: one session is one upload budget.
 *
 * Runs the REAL efb_code_validate_check() of includes/functions.php against a stand-in of the sessions table.
 *
 * Run: php tests/test-session-name-exact.php
 */
define('ARRAY_A', 'ARRAY_A');
$pass = $fail = 0;
function t($n, $got, $want) { global $pass, $fail; if ($got === $want) { $pass++; echo "[PASS] $n\n"; return; } $fail++; echo "[FAIL] $n\n  got:  " . json_encode($got) . "\n  want: " . json_encode($want) . "\n"; }
function wp_date($f, $ts = null) { return gmdate($f, $ts === null ? time() : $ts); }
function apply_filters($tag, $v) { return $v; }

/** The sessions table, with a text comparison like MySQL's. */
class Efb_Loose_Db {
	public $prefix = 'wp_';
	public $rows = array();
	private $a = array();
	private static function fold($s) { return strtolower(rtrim(preg_replace('/[\x{00AD}\x{200B}-\x{200D}\x{FEFF}]/u', '', str_replace(array("\u{A0}", "\u{2003}"), ' ', (string) $s)))); }
	public function prepare($sql, ...$a) { $this->a = $a; return $sql; }
	public function get_row($sql) {
		$a = $this->a;
		if (strpos($sql, '%i') !== false) array_shift($a);
		$sid = self::fold($a[0]);
		foreach ($this->rows as $r) {
			if (self::fold($r['sid']) !== $sid) continue;
			if (strpos($sql, 'read_date >') !== false && ($r['read_date'] <= gmdate('Y-m-d H:i:s') || !$r['active'])) continue;
			if (strpos($sql, 'status = %s') !== false && ($r['status'] !== 'visit' || !$r['active'] || $r['date'] <= gmdate('Y-m-d H:i:s', time() - 7 * 86400))) continue;
			if (preg_match('/fid = %/', $sql) && !in_array((string) $r['fid'], array_map('strval', $a), true)) continue;
			preg_match('/SELECT\s+(.+?)\s+FROM/', $sql, $m);
			return array_intersect_key($r, array_flip(array_map('trim', explode(',', $m[1]))));
		}
		return null;
	}
	public function get_var($sql) { $r = $this->get_row($sql); return $r ? (string) reset($r) : null; }
}

$src = file_get_contents(dirname(__DIR__) . '/includes/functions.php');
if (!preg_match('/public function efb_code_validate_check\(.*?\n    }\n/s', $src, $m)) { echo "[FAIL] efb_code_validate_check() not found\n"; exit(1); }
eval('class Shipped_Check { ' . $m[0] . '}');
$fn = new Shipped_Check();
$row = function ($sid, $status, $live, $age = 0) { return array('id' => 5, 'sid' => $sid, 'fid' => 7, 'status' => $status, 'active' => 1, 'date' => gmdate('Y-m-d H:i:s', time() - $age), 'read_date' => gmdate('Y-m-d H:i:s', time() + ($live ? 3600 : -3600))); };
$wpdb = new Efb_Loose_Db();
$S = '261225101112aB3xYz9Qk';
$other = array(strtoupper($S), strtolower($S), $S . "\u{A0}", $S . "\u{2003}\u{2003}", "\u{200B}" . $S, substr($S, 0, 5) . "\u{AD}" . substr($S, 5));

foreach (array('a live session' => $row($S, 'visit', true), 'a cached page\'s session, past its window' => $row($S, 'visit', false, 3 * 86400), 'a one-time sign-in session' => $row($S, 'login', false)) as $name => $r) {
	$wpdb->rows = array($r);
	t("$name: accepted for its form", $fn->efb_code_validate_check($S, 7), true);
	t('... not for another form', $fn->efb_code_validate_check($S, 8), false);
	$got = array();
	foreach ($other as $o) $got[] = $fn->efb_code_validate_check($o, 7);
	t('... nor under another spelling', $got, array_fill(0, count($other), false));
}
$wpdb->rows = array($row($S, 'visit', true));
t('any form (the reply box): accepted', $fn->efb_code_validate_check($S, 0), true);
t('... nor there under another spelling', $fn->efb_code_validate_check(strtoupper($S), 0), false);
$wpdb->rows = array($row($S, 'visit', false, 8 * 86400));
t('a session older than the cap: refused', $fn->efb_code_validate_check($S, 7), false);

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
