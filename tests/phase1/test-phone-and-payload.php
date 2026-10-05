<?php
/**
 * Phase 1 unit tests for phone normalization and Marx payload construction.
 *
 * Run with:
 *   php tests/phase1/test-phone-and-payload.php
 *
 * This runner intentionally has no external dependencies. It exercises the
 * production gateway/API classes while replacing only the WordPress HTTP
 * boundary so no network request is made.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . DIRECTORY_SEPARATOR);
}

if (!class_exists('WC_Payment_Gateway')) {
    class WC_Payment_Gateway {}
}

if (!function_exists('add_filter')) {
    $GLOBALS['marx_ipg_phase1_filters'] = array();

    function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) {
        $GLOBALS['marx_ipg_phase1_filters'][$hook] = $callback;
        return true;
    }

    function remove_filter($hook, $callback, $priority = 10) {
        unset($GLOBALS['marx_ipg_phase1_filters'][$hook]);
        return true;
    }
}

function wp_remote_request($url, $args) {
    $callback = isset($GLOBALS['marx_ipg_phase1_filters']['pre_http_request'])
        ? $GLOBALS['marx_ipg_phase1_filters']['pre_http_request']
        : null;

    if ($callback) {
        return call_user_func($callback, false, $args, $url);
    }

    return array('body' => '{"status":0,"message":"SUCCESS"}');
}

function is_wp_error($response) {
    return false;
}

function wp_remote_retrieve_body($response) {
    return $response['body'];
}

require_once dirname(__DIR__, 2) . '/includes/class-marx-ipg-gateway.php';
require_once dirname(__DIR__, 2) . '/includes/class-marx-ipg-api.php';
require_once dirname(__DIR__, 2) . '/includes/class-marx-ipg-phase1-qa.php';

$report = (new WC_Marx_IPG_Phase1_QA())->run();

foreach ($report['tests'] as $test) {
    echo ($test['passed'] ? 'PASS: ' : 'FAIL: ') . $test['name'] . "\n";
    if (!$test['passed']) {
        echo '  expected: ' . var_export($test['expected'], true) . "\n";
        echo '  actual:   ' . var_export($test['actual'], true) . "\n";
    }
}

echo "\nPhase 1 result: {$report['passed']} passed, {$report['failed']} failed\n";

exit($report['failed'] === 0 ? 0 : 1);
