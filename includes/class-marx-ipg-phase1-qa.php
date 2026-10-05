<?php
/**
 * Phase 1 QA runner for phone normalization and API payload construction.
 */

if (!defined('ABSPATH')) {
    exit;
}

class WC_Marx_IPG_Phase1_QA {
    /**
     * Captured request from the mocked HTTP boundary.
     *
     * @var array|null
     */
    private $captured_request;

    /**
     * Run all Phase 1 assertions.
     *
     * @return array
     */
    public function run() {
        $started = microtime(true);
        $tests = array();

        $supported_formats = array(
            '0771234567'      => '+94771234567',
            '+94771234567'    => '+94771234567',
            '0094771234567'   => '+94771234567',
            '94771234567'     => '+94771234567',
            '771234567'       => '+94771234567',
            '+94 77 123 4567' => '+94771234567',
        );

        foreach ($supported_formats as $input => $expected) {
            $input = (string) $input;
            $this->assertSame($expected, $this->formatPhoneNumber($input), 'Normalizes ' . $input, $tests);
        }

        $unsupported_formats = array(
            ''               => '',
            '0112345678'     => '',
            '+14155552671'   => '',
            '12345'          => '',
            '94-11-234-5678' => '',
            '++94771234567'  => '',
        );

        foreach ($unsupported_formats as $input => $expected) {
            $input = (string) $input;
            $this->assertSame($expected, $this->formatPhoneNumber($input), 'Rejects unsupported input ' . var_export($input, true), $tests);
        }

        $valid_phone = $this->formatPhoneNumber('0771234567');
        $payment_methods = array('OTHER', 'AMEX', 'OTHER_USD', 'AMEX_USD', 'PAY_BY_BANK_ACCOUNT');

        foreach ($payment_methods as $payment_method) {
            $payload = $this->buildPayload($payment_method, $valid_phone);
            $this->assertSame('+94771234567', isset($payload['customerMobile']) ? $payload['customerMobile'] : null, 'Includes normalized phone for ' . $payment_method, $tests);
            $this->assertSame($payment_method, isset($payload['paymentMethod']) ? $payload['paymentMethod'] : null, 'Preserves payment method ' . $payment_method, $tests);
        }

        foreach ($payment_methods as $payment_method) {
            $payload = $this->buildPayload($payment_method, '');
            $this->assertTrue(!array_key_exists('customerMobile', $payload), 'Omits empty phone for ' . $payment_method, $tests);
        }

        $payload = $this->buildPayload('OTHER', $this->formatPhoneNumber('+14155552671'));
        $this->assertTrue(!array_key_exists('customerMobile', $payload), 'Omits unsupported foreign phone from card payload', $tests);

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
     * Mock the WordPress HTTP boundary used by WC_Marx_IPG_API.
     *
     * @param mixed  $preempt      Existing preempted response.
     * @param array  $parsed_args  Parsed HTTP arguments.
     * @param string $url          Request URL.
     * @return array
     */
    public function mockHttpRequest($preempt, $parsed_args, $url) {
        $this->captured_request = array(
            'url'  => $url,
            'args' => $parsed_args,
        );

        return array(
            'headers'  => array(),
            'body'     => '{"status":0,"message":"SUCCESS"}',
            'response' => array(
                'code'    => 200,
                'message' => 'OK',
            ),
        );
    }

    /**
     * Invoke the production gateway phone normalizer without constructing a
     * live WooCommerce gateway instance.
     *
     * @param string $phone Phone input.
     * @return string
     */
    private function formatPhoneNumber($phone) {
        static $formatter;
        static $gateway;

        if (!$formatter) {
            $reflection = new ReflectionClass('WC_Marx_IPG_Gateway');
            $formatter = $reflection->getMethod('format_phone_number');
            $formatter->setAccessible(true);
            $gateway = $reflection->newInstanceWithoutConstructor();
        }

        return (string) $formatter->invoke($gateway, $phone);
    }

    /**
     * Build a payload through the production API class without network I/O.
     *
     * @param string $payment_method  Payment method.
     * @param string $customer_mobile Normalized phone value.
     * @return array
     */
    private function buildPayload($payment_method, $customer_mobile) {
        $this->captured_request = null;
        add_filter('pre_http_request', array($this, 'mockHttpRequest'), 10, 3);

        try {
            $api = new WC_Marx_IPG_API('phase1-test-key', true, false);
            $api->create_order(
                'PHASE1_' . $payment_method,
                100,
                'LKR',
                'customer@example.test',
                $customer_mobile,
                'Phase 1 test order',
                'Phase 1 Tester',
                2,
                $payment_method,
                'https://example.test/wc-api/WC_Marx_IPG_Gateway'
            );
        } finally {
            remove_filter('pre_http_request', array($this, 'mockHttpRequest'), 10);
        }

        if (!is_array($this->captured_request) || !isset($this->captured_request['args']['body'])) {
            return array();
        }

        $payload = json_decode($this->captured_request['args']['body'], true);
        return is_array($payload) ? $payload : array();
    }

    /**
     * Record an equality assertion.
     */
    private function assertSame($expected, $actual, $name, &$tests) {
        $tests[] = array(
            'name'     => $name,
            'passed'   => $expected === $actual,
            'expected' => $expected,
            'actual'   => $actual,
        );
    }

    /**
     * Record a boolean assertion.
     */
    private function assertTrue($condition, $name, &$tests) {
        $this->assertSame(true, (bool) $condition, $name, $tests);
    }
}
