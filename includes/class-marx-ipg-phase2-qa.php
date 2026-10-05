<?php
/**
 * Phase 2 WooCommerce integration test runner.
 */

if (!defined('ABSPATH')) {
    exit;
}

class WC_Marx_IPG_Phase2_QA {
    /**
     * Captured mocked HTTP requests.
     *
     * @var array
     */
    private $requests = array();

    /**
     * Temporary products and orders created during this run.
     *
     * @var array
     */
    private $temporary_ids = array(
        'products' => array(),
        'orders'   => array(),
    );

    /**
     * Run the Phase 2 integration assertions.
     *
     * @return array
     */
    public function run() {
        $started = microtime(true);
        $tests = array();
        $settings_exists = false;
        // Use false as the missing-option sentinel; newer WooCommerce versions
        // reject updating an option back to null during cleanup.
        $original_settings = get_option('woocommerce_marx_ipg_settings', false);
        $settings_exists = false !== $original_settings;

        try {
            $this->assertTrue(class_exists('WooCommerce'), 'WooCommerce runtime is loaded', $tests);
            $this->assertTrue(class_exists('WC_Marx_IPG_Gateway'), 'Marx gateway class is loaded', $tests);

            if (class_exists('WC_Marx_IPG_Gateway') && class_exists('WooCommerce')) {
                $this->replaceGatewaySettings($this->testSettings());

                $this->testLkrPayload('OTHER', '0771234567', '+94771234567', $tests);
                $this->testLkrPayload('AMEX', '+94771234567', '+94771234567', $tests);
                $this->testLkrPayload('PAY_BY_BANK_ACCOUNT', '0094771234567', '+94771234567', $tests);
                $this->testEmptyPhone($tests);
                $this->testUsdMapping('OTHER', 'OTHER_USD', $tests);
                $this->testUsdMapping('AMEX', 'AMEX_USD', $tests);
                $this->testUsdBankRejected($tests);
                $this->testMinimumAmountRejected($tests);
            }

            $this->testBlocksSettings($tests);
        } catch (Exception $exception) {
            $this->assertTrue(false, 'Phase 2 runner completed without an exception: ' . $exception->getMessage(), $tests);
        } finally {
            $this->cleanupTemporaryData();

            if ($settings_exists) {
                $this->replaceGatewaySettings($original_settings);
            } else {
                delete_option('woocommerce_marx_ipg_settings');
            }
        }

        $passed = 0;
        foreach ($tests as $test) {
            if ($test['passed']) {
                $passed++;
            }
        }

        return array(
            'started_at'  => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
            'duration_ms' => round((microtime(true) - $started) * 1000, 2),
            'total'       => count($tests),
            'passed'      => $passed,
            'failed'      => count($tests) - $passed,
            'tests'       => $tests,
        );
    }

    /**
     * Mock all Marx HTTP calls and capture their payloads.
     *
     * @param mixed  $preempt      Existing preempted response.
     * @param array  $parsed_args  Parsed HTTP arguments.
     * @param string $url          Request URL.
     * @return array
     */
    public function mockHttpRequest($preempt, $parsed_args, $url) {
        $body = isset($parsed_args['body']) ? json_decode($parsed_args['body'], true) : null;
        $method = isset($parsed_args['method']) ? strtoupper($parsed_args['method']) : 'GET';

        $this->requests[] = array(
            'method' => $method,
            'url'    => $url,
            'body'   => is_array($body) ? $body : array(),
        );

        if ('POST' === $method) {
            return array(
                'headers'  => array(),
                'body'     => wp_json_encode(array(
                    'status' => 0,
                    'message' => 'SUCCESS',
                    'data' => array(
                        'payUrl' => 'https://example.test/marx-payment',
                        'trId' => 'PHASE2-TEST-TR-ID',
                    ),
                )),
                'response' => array('code' => 200, 'message' => 'OK'),
            );
        }

        return array(
            'headers'  => array(),
            'body'     => wp_json_encode(array('status' => 0, 'message' => 'SUCCESS')),
            'response' => array('code' => 200, 'message' => 'OK'),
        );
    }

    /**
     * Test a valid LKR payload and phone normalization.
     */
    private function testLkrPayload($method, $phone, $expected_phone, &$tests) {
        $result = $this->processPayment('LKR', 100, $phone, $method);
        $payload = $this->lastPostPayload();

        $this->assertSame('success', isset($result['result']) ? $result['result'] : null, 'LKR ' . $method . ' payment succeeds', $tests);
        $this->assertSame($method, isset($payload['paymentMethod']) ? $payload['paymentMethod'] : null, 'LKR ' . $method . ' method is sent unchanged', $tests);
        $this->assertSame($expected_phone, isset($payload['customerMobile']) ? $payload['customerMobile'] : null, 'LKR ' . $method . ' phone is normalized', $tests);
    }

    /**
     * Test that an empty phone is omitted from a card payload.
     */
    private function testEmptyPhone(&$tests) {
        $this->processPayment('LKR', 100, '', 'OTHER');
        $payload = $this->lastPostPayload();
        $this->assertTrue(!array_key_exists('customerMobile', $payload), 'Empty phone is omitted from card payload', $tests);
    }

    /**
     * Test USD method mapping.
     */
    private function testUsdMapping($selected_method, $expected_method, &$tests) {
        $result = $this->processPayment('USD', 10, '0771234567', $selected_method);
        $payload = $this->lastPostPayload();

        $this->assertSame('success', isset($result['result']) ? $result['result'] : null, 'USD ' . $selected_method . ' payment succeeds', $tests);
        $this->assertSame($expected_method, isset($payload['paymentMethod']) ? $payload['paymentMethod'] : null, 'USD ' . $selected_method . ' maps to ' . $expected_method, $tests);
        $this->assertSame('+94771234567', isset($payload['customerMobile']) ? $payload['customerMobile'] : null, 'USD ' . $selected_method . ' includes normalized phone', $tests);
    }

    /**
     * Test the gateway rejection for a USD bank-account payment.
     */
    private function testUsdBankRejected(&$tests) {
        $this->requests = array();
        $result = $this->processPayment('USD', 10, '0771234567', 'PAY_BY_BANK_ACCOUNT');

        $this->assertSame('failure', isset($result['result']) ? $result['result'] : null, 'USD bank-account payment is rejected', $tests);
        $this->assertSame(0, count($this->requests), 'Rejected USD bank payment makes no API request', $tests);
    }

    /**
     * Test configured minimum amount validation.
     */
    private function testMinimumAmountRejected(&$tests) {
        $this->requests = array();
        $settings = $this->testSettings();
        $settings['min_amount_lkr'] = '50.00';
        $this->replaceGatewaySettings($settings);

        $result = $this->processPayment('LKR', 10, '0771234567', 'OTHER');

        $this->assertSame('failure', isset($result['result']) ? $result['result'] : null, 'Below-minimum LKR payment is rejected', $tests);
        $this->assertSame(0, count($this->requests), 'Below-minimum payment makes no API request', $tests);

        $this->replaceGatewaySettings($this->testSettings());
    }

    /**
     * Replace gateway settings without triggering WooCommerce's strict
     * settings-change hook, which differs across supported versions.
     *
     * @param mixed $settings Gateway settings value.
     * @return void
     */
    private function replaceGatewaySettings($settings) {
        delete_option('woocommerce_marx_ipg_settings');
        add_option('woocommerce_marx_ipg_settings', $settings, '', 'no');
    }

    /**
     * Test that Blocks settings expose the expected payment methods.
     */
    private function testBlocksSettings(&$tests) {
        if (!class_exists('WC_Marx_IPG_Blocks')) {
            $this->assertTrue(false, 'Blocks integration class is loaded', $tests);
            return;
        }

        $blocks = new WC_Marx_IPG_Blocks();
        $blocks->initialize();
        $data = $blocks->get_payment_method_data();
        $values = array();

        foreach ($data['paymentMethods'] as $method) {
            $values[] = $method['value'];
        }

        $this->assertSame(array('OTHER', 'AMEX', 'PAY_BY_BANK_ACCOUNT'), $values, 'Blocks expose all supported payment methods', $tests);
        $this->assertTrue(!empty($data['showPaymentMethodSelection']), 'Blocks expose payment method selection', $tests);
    }

    /**
     * Create and process a temporary WooCommerce order.
     */
    private function processPayment($currency, $price, $phone, $method) {
        $product = new WC_Product_Simple();
        $product->set_name('Marx IPG Phase 2 Fixture');
        $product->set_regular_price((string) $price);
        $product->set_price((string) $price);
        $product_id = $product->save();
        $this->temporary_ids['products'][] = $product_id;

        $order = wc_create_order();
        $order->add_product(wc_get_product($product_id), 1);
        $order->set_currency($currency);
        $order->set_billing_first_name('Phase');
        $order->set_billing_last_name('Two');
        $order->set_billing_email('phase2@example.test');
        $order->set_billing_phone($phone);
        $order->calculate_totals();
        $order->save();
        $order_id = $order->get_id();
        $this->temporary_ids['orders'][] = $order_id;

        $previous_method = isset($_POST['marx_ipg_payment_method']) ? $_POST['marx_ipg_payment_method'] : null;
        $_POST['marx_ipg_payment_method'] = $method;
        $this->requests = array();
        add_filter('pre_http_request', array($this, 'mockHttpRequest'), 10, 3);

        try {
            $gateway = new WC_Marx_IPG_Gateway();
            return $gateway->process_payment($order_id);
        } finally {
            remove_filter('pre_http_request', array($this, 'mockHttpRequest'), 10);

            if (null === $previous_method) {
                unset($_POST['marx_ipg_payment_method']);
            } else {
                $_POST['marx_ipg_payment_method'] = $previous_method;
            }
        }
    }

    /**
     * Get the last mocked POST payload.
     */
    private function lastPostPayload() {
        for ($index = count($this->requests) - 1; $index >= 0; $index--) {
            if ('POST' === $this->requests[$index]['method']) {
                return $this->requests[$index]['body'];
            }
        }

        return array();
    }

    /**
     * Test gateway settings.
     */
    private function testSettings() {
        return array(
            'enabled' => 'yes',
            'title' => 'Marx IPG Phase 2 Test',
            'description' => '',
            'testmode' => 'yes',
            'test_api_key' => 'phase2-test-key',
            'api_key' => 'phase2-live-key',
            'show_payment_method_selection' => 'yes',
            'default_payment_method' => 'OTHER',
            'valid_time_limit' => '2',
            'min_amount_usd' => '1.50',
            'min_amount_lkr' => '0.00',
            'debug' => 'no',
        );
    }

    /**
     * Remove all temporary products and orders.
     */
    private function cleanupTemporaryData() {
        foreach ($this->temporary_ids['orders'] as $order_id) {
            $order = wc_get_order($order_id);
            if ($order) {
                $order->delete(true);
            }
        }

        foreach ($this->temporary_ids['products'] as $product_id) {
            wp_delete_post($product_id, true);
        }
    }

    /**
     * Record an equality assertion.
     */
    private function assertSame($expected, $actual, $name, &$tests) {
        $tests[] = array(
            'name' => $name,
            'passed' => $expected === $actual,
            'expected' => $expected,
            'actual' => $actual,
        );
    }

    /**
     * Record a boolean assertion.
     */
    private function assertTrue($condition, $name, &$tests) {
        $this->assertSame(true, (bool) $condition, $name, $tests);
    }
}
