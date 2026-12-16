<?php
/**
 * Unit tests for the Shield Security silentCAPTCHA integration (efb_submit_bot_decision).
 *
 * Shield records its "not a bot" signals under the visitor address IT detects. The integration
 * must therefore ask Shield about the current visitor with no address of its own; passing
 * Easy Form Builder's address scored the proxy instead of the visitor on sites behind a proxy
 * that is declared to Shield but not to Easy Form Builder, and refused real people.
 *
 * Loads the REAL class from includes/. Run: php tests/test-shield-silentcaptcha.php
 */

namespace FernleafSystems\Wordpress\Plugin\Shield\Functions {
    /* Shield's public API, recorded: what was asked and what to answer. */
    function test_ip_is_bot($IP = null): bool {
        $GLOBALS['efb_shield_calls'][] = func_num_args() ? $IP : '(none)';
        if ($GLOBALS['efb_shield_throws']) {
            throw new \Exception('shield not ready');
        }
        // Shield's own view: with no address it scores the visitor it detected.
        $ip = ($IP === null || $IP === '') ? $GLOBALS['efb_shield_visitor'] : $IP;
        return !in_array($ip, $GLOBALS['efb_shield_humans'], true);
    }
}

namespace {
    define('ABSPATH', __DIR__ . '/');
    $GLOBALS['efb_test_filters'] = array();
    function add_filter($tag, $cb) { $GLOBALS['efb_test_filters'][$tag] = $cb; }
    function sanitize_text_field($s) { return trim((string) $s); }

    require_once dirname(__DIR__) . '/includes/integrations/class-Emsfb-shield-silentcaptcha.php';

    $pass = 0; $fail = 0;
    function test($name, $got, $want) {
        global $pass, $fail;
        if ($got === $want) { $pass++; echo "  PASS  $name\n"; }
        else { $fail++; echo "  FAIL  $name\n        got:  " . var_export($got, true) . "\n        want: " . var_export($want, true) . "\n"; }
    }
    function decide($ctx) {
        $GLOBALS['efb_shield_calls'] = array();
        return call_user_func($GLOBALS['efb_test_filters']['efb_submit_bot_decision'], false, $ctx);
    }

    new Emsfb_Shield_SilentCaptcha_Integration();
    $on = array('setting' => array('shield_silent_captcha' => 1), 'form' => array());
    $GLOBALS['efb_shield_throws'] = false;

    echo "\n--- behind a proxy declared to Shield only (EFB sees the proxy, Shield sees the visitor) ---\n";
    $GLOBALS['efb_shield_visitor'] = '34.120.10.20';          // what Shield detected
    $GLOBALS['efb_shield_humans']  = array('34.120.10.20');   // silentCAPTCHA signals recorded for that address
    test('real visitor is let through', decide($on + array('ip' => '10.0.0.5')), false);
    test('Shield is asked about its own visitor, not given our address', $GLOBALS['efb_shield_calls'], array('(none)'));

    echo "\n--- verdicts ---\n";
    $GLOBALS['efb_shield_visitor'] = '45.67.89.10';           // no signals: a bot to Shield
    test('a visitor Shield scores as a bot is blocked', decide($on + array('ip' => '45.67.89.10')), true);
    test('a forged EFB address cannot clear a bot', decide($on + array('ip' => '34.120.10.20')), true);
    test('option off: Shield is not consulted', decide(array('setting' => array('shield_silent_captcha' => 0), 'form' => array(), 'ip' => '45.67.89.10')), false);
    test('option off: no call made', $GLOBALS['efb_shield_calls'], array());
    test('form-level switch overrides the global one (off)', decide(array('setting' => array('shield_silent_captcha' => 1), 'form' => array('shield_silent_captcha' => 0))), false);
    test('form-level switch overrides the global one (on)', decide(array('setting' => array(), 'form' => array('shield_silent_captcha' => '1'))), true);
    test('a block decided earlier is kept', call_user_func($GLOBALS['efb_test_filters']['efb_submit_bot_decision'], true, array()), true);
    test('bad context does not block', decide('nope'), false);

    echo "\n--- Shield errors never block a submission ---\n";
    $GLOBALS['efb_shield_throws'] = true;
    test('exception from Shield = no verdict = not blocked', decide($on), false);

    echo "\n========================================\n";
    echo "RESULTS: $pass passed, $fail failed\n";
    echo "========================================\n";
    exit($fail > 0 ? 1 : 0);
}
