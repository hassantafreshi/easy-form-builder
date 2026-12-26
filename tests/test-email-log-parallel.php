<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/** The e-mail log keeps the rows that another request adds while this one sends its mails (real WordPress; the log is put back). */
require_once __DIR__ . '/wp-env.php';
require efb_test_wp_load_or_skip();
$GLOBALS['wpdb']->suppress_errors(true);
$pass = 0; $fail = 0;
$check = static function ($name, $ok, $info = '') use (&$pass, &$fail) { if ($ok) { $pass++; echo "[PASS] $name\n"; } else { $fail++; echo "[FAIL] $name " . json_encode($info) . "\n"; } };
if (!class_exists('EmsfbEmailHandler')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/class-email-handler.php';
$before = get_option('efb_email_log', null);
$names = static function () { global $wpdb; return array_column((array) maybe_unserialize($wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name = 'efb_email_log'")), 'to'); };
$row = static function ($to) { return array('to' => $to, 'subject' => 's', 'error' => '', 'date' => wp_date('Y-m-d H:i:s'), 'success' => true); };
/* Another request: the database only, this request's cache does not hear of it. */
$other = static function ($rows) { global $wpdb; $v = serialize($rows); if ($wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = 'efb_email_log'")) $wpdb->update($wpdb->options, array('option_value' => $v), array('option_name' => 'efb_email_log')); else $wpdb->insert($wpdb->options, array('option_name' => 'efb_email_log', 'option_value' => $v, 'autoload' => 'off')); };
try {
    update_option('efb_email_log', array($row('old@example.org')), false);
    get_option('efb_email_log'); // read before the send
    $other(array($row('old@example.org'), $row('other@example.org')));
    EmsfbEmailHandler::log_email_success('mine@example.org', 's');
    $check('a sent mail: the row another request added stays', $names() === array('old@example.org', 'other@example.org', 'mine@example.org'), $names());
    $other(array($row('other@example.org'), $row('second@example.org')));
    EmsfbEmailHandler::log_email_failure(array('a@example.org', 'b@example.org'), 's', new WP_Error('x', 'refused'));
    $l = get_option('efb_email_log');
    $check('a failed mail: the same, with its error', $names() === array('other@example.org', 'second@example.org', 'a@example.org, b@example.org') && $l[2]['error'] === 'refused' && $l[2]['success'] === false, $names());
    delete_option('efb_email_log'); get_option('efb_email_log', array()); // "there is no log" is remembered too
    $other(array($row('first@example.org')));
    EmsfbEmailHandler::log_email_success('mine@example.org', 's');
    $check('the first rows of a new site: both stay', $names() === array('first@example.org', 'mine@example.org'), $names());
    $other(array_map($row, array_map(static function ($i) { return "n$i@example.org"; }, range(1, 200))));
    EmsfbEmailHandler::log_email_success('mine@example.org', 's');
    $n = $names(); $check('the last 200 rows are kept', count($n) === 200 && $n[0] === 'n2@example.org' && end($n) === 'mine@example.org', count($n));
} finally {
    wp_cache_delete('efb_email_log', 'options');
    if ($before === null) delete_option('efb_email_log'); else update_option('efb_email_log', $before, false);
}
echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
