<?php
/**
 * Phase 2 WooCommerce integration test entry point.
 *
 * Run inside a WordPress installation with the Marx plugin active:
 *   wp eval-file tests/phase2/test-woocommerce-integration.php --allow-root
 */

if (!defined('ABSPATH')) {
    fwrite(STDERR, "This test must run inside WordPress via WP-CLI eval-file.\n");
    exit(2);
}

if (!class_exists('WC_Marx_IPG_Phase2_QA')) {
    require_once dirname(__DIR__, 2) . '/includes/class-marx-ipg-phase2-qa.php';
}

$report = (new WC_Marx_IPG_Phase2_QA())->run();

foreach ($report['tests'] as $test) {
    echo ($test['passed'] ? 'PASS: ' : 'FAIL: ') . $test['name'] . "\n";
    if (!$test['passed']) {
        echo '  expected: ' . var_export($test['expected'], true) . "\n";
        echo '  actual:   ' . var_export($test['actual'], true) . "\n";
    }
}

echo "\nPhase 2 result: {$report['passed']} passed, {$report['failed']} failed\n";
exit($report['failed'] === 0 ? 0 : 1);
