<?php
/**
 * Rules without the Conditional Logic add-on (notifications, confirmations, webhooks): core's own evaluator finds "<" and
 * ">" in a text and compares numbers in Persian or Arabic digits, as the add-on does. It is held to the same cases of
 * tests/fixtures/conditional-logic-scenarios.json (family "letters"), so the three engines cannot drift apart.
 *
 * Run: php tests/test-logic-text-signs-digits.php
 */
$src = file_get_contents(__DIR__ . '/../includes/class-Emsfb-public.php');
$pass = 0; $fail = 0;
function t($l, $a, $e) { global $pass, $fail; if ($a === $e) { $pass++; echo "[PASS] $l\n"; } else { $fail++; echo "[FAIL] $l\n  expected " . json_encode($e) . "\n  actual   " . json_encode($a) . "\n"; } }
$code = '';
foreach (array('efb_evaluate_conditional_condition', 'efb_conditional_fold', 'efb_conditional_digits') as $n) {
	if (preg_match('/\n\t(?:private|public|protected) function ' . $n . '\(.*?\n\t\}\n/s', $src, $m)) $code .= $m[0];
}
eval('class Efb_Eval_Probe { public $efb_conditional_form = array(); public $efb_conditional_upload_ids = array();' . $code . '
	public function __call($n, $a) { return null; }
	public function run($c, $v) { return (bool) $this->efb_evaluate_conditional_condition($c, $v); } }');
$probe = new Efb_Eval_Probe();
$catalog = json_decode(file_get_contents(__DIR__ . '/fixtures/conditional-logic-scenarios.json'), true);
$n = 0;
foreach ($catalog['scenarios'] as $s) {
	if ($s['family'] !== 'letters' || !preg_match('/^(signs|digits)/', $s['name'])) continue;
	$n++;
	t($s['name'], $probe->run($s['rules'][0]['conditions']['items'][0], array('t_text' => $s['rows'][0]['value'])), $s['expect']['matched'] === array('r'));
}
t('the catalogue holds the cases', $n >= 17, true);
/* Comparing only: the answer that goes on is the one that came in. */
$v = array('t_text' => '&lt;b&gt;۲۵');
$probe->run(array('field_id' => 't_text', 'compare' => 'contains', 'value' => '<b>'), $v);
t('the answer itself is not changed', $v['t_text'], '&lt;b&gt;۲۵');
echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
