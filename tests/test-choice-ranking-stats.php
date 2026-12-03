<?php
/**
 * F05 phase 2: the results of a ranking question (Choices::ranking_stats / ranking_results).
 *
 *  1. Average rank (sum of positions / times ranked) and points (Borda: n - position, the last place 0) per choice,
 *     sorted by points, then average rank, then the order of the form;
 *  2. answers matched by their ids (the stored order), an older entry without ids by its labels; repeats, unknown
 *     ids and empty answers ignored; a top-N ranking: the choices left out get no points and no rank;
 *  (the site part: tests/test-choice-ranking-results-http.php)
 *
 * Run: php tests/test-choice-ranking-stats.php
 */
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
if (!function_exists('sanitize_text_field')) { function sanitize_text_field($v) { return trim(strip_tags((string) $v)); } }
if (!function_exists('add_action')) { function add_action() {} }
require_once __DIR__ . '/../includes/class-Emsfb-choices.php';
use Emsfb\Choices;

$f = array('id_' => 'rk', 'type' => 'ranking', 'name' => 'Rank');
$rows = array(array('type' => 'form'), $f,
	array('id_' => 'a', 'parent' => 'rk', 'type' => 'option', 'value' => 'Apple'),
	array('id_' => 'b', 'parent' => 'rk', 'type' => 'option', 'value' => 'Banana &amp; Co'),
	array('id_' => 'c', 'parent' => 'rk', 'type' => 'option', 'value' => 'Cherry'),
	array('id_' => 'x', 'parent' => 'other', 'type' => 'option', 'value' => 'Not mine'));

/* 1 */
$s = Choices::ranking_stats($f, $rows, array(array('ids' => 'b,a,c'), array('ids' => 'b,c,a'), array('ids' => 'a,b,c')));
t('1 category, n, total', array($s['category'], $s['n'], $s['total']), array('ranking', 3, 3));
t('1 sorted by points: Banana 5, Apple 3, Cherry 1', array($s['ids'], $s['borda'], $s['data']), array(array('b', 'a', 'c'), array(5, 3, 1), array(5, 3, 1)));
t('1 average rank', $s['avg'], array(1.33, 2.0, 2.67));
t('1 ranked by', $s['ranked'], array(3, 3, 3));
t('1 labels as stored (the page escapes them)', $s['labels'], array('Banana &amp; Co', 'Apple', 'Cherry'));
$s = Choices::ranking_stats($f, $rows, array(array('ids' => 'a,b,c'), array('ids' => 'b,a,c')));
t('1 a tie on points and rank: the order of the form', $s['ids'], array('a', 'b', 'c'));
$s = Choices::ranking_stats($f, $rows, array());
t('1 no answers: every choice, no rank, 0 points', array($s['ids'], $s['avg'], $s['borda'], $s['total']), array(array('a', 'b', 'c'), array(null, null, null), array(0, 0, 0), 0));

/* 2 */
$s = Choices::ranking_stats($f, $rows, array(array('value' => 'Cherry@efb!Banana & Co@efb!Apple')));
t('2 an older entry without ids: matched by its labels (entities decoded)', array($s['ids'], $s['borda'], $s['total']), array(array('c', 'b', 'a'), array(2, 1, 0), 1));
$s = Choices::ranking_stats($f, $rows, array(array('ids' => 'a,a,x,zz'), array('ids' => ''), 'junk', array('value' => '')));
t('2 repeats, unknown ids, other fields\' choices, empty rows: only "a" once', array($s['total'], $s['ranked'][0], $s['ids'][0], $s['avg'][0]), array(1, 1, 'a', 1.0));
$s = Choices::ranking_stats($f, $rows, array(array('ids' => 'c'), array('ids' => 'c,a')));
t('2 top-N: the choices left out get no points and no rank', array($s['ids'], $s['borda'], $s['ranked'], $s['avg']), array(array('c', 'a', 'b'), array(4, 1, 0), array(2, 1, 0), array(1.0, 2.0, null)));

echo "RESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
