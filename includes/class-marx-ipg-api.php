<?php
/**
 * Marx IPG API Functions
 *
 * Handles API communication with Marx IPG.
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * WC_Marx_IPG_API Class
 */
class WC_Marx_IPG_API {
    /**
     * API Key
     *
     * @var string
     */
    private $api_key;

    /**
     * Test Mode
     *
     * @var bool
     */
    private $testmode;

    /**
     * Debug Mode
     *
     * @var bool
     */
    private $debug;

    /**
     * Logger
     *
     * @var WC_Logger
     */
    private $log;

    /**
     * Constructor
     */
    public function __construct($api_key, $testmode = false, $debug = false) {
        $this->api_key = $api_key;
        $this->testmode = $testmode;
        $this->debug = $debug;

        if ($this->debug) {
            $this->log = new WC_Logger();
        }
    }

    /**
     * Create an order in Marx IPG
     *
     * @param string $merchantRID Merchant unique reference ID (cannot be duplicated)
     * @param float $amount Transaction amount
     * @param string $currency Currency code (e.g., LKR, USD)
     * @param string $customerMail Customer email address
     * @param string $customerMobile Customer mobile number
     * @param string $orderSummary Description of the order
     * @param string $customerReference Unique reference to identify the transaction
     * @param int $validTimeLimit Time limit in hours
     * @param string $paymentMethod Payment method (OTHER, AMEX, OTHER_USD, AMEX_USD, PAY_BY_BANK_ACCOUNT)
     * @param string $returnUrl Return URL for payment result
     *
     * @return array Response from API
     */
    public function create_order($merchantRID, $amount, $currency, $customerMail, $customerMobile, $orderSummary, $customerReference, $validTimeLimit, $paymentMethod, $returnUrl) {
        // Note: Currency is not sent as a parameter because it's determined by the payment method
        // OTHER/AMEX = LKR, OTHER_USD/AMEX_USD = USD, PAY_BY_BANK_ACCOUNT = LKR
        $payload = array(
            'merchantRID' => $merchantRID,
            'amount' => (float) $amount,
            'validTimeLimit' => (int) $validTimeLimit,
            'returnUrl' => $returnUrl,
            'customerMail' => $customerMail,
            'orderSummary' => $orderSummary,
            'customerReference' => $customerReference,
            'paymentMethod' => $paymentMethod
        );

        // Send the normalized Sri Lankan number for any supported payment
        // method, but omit the field when the billing phone is empty or invalid.
        if (!empty($customerMobile)) {
            $payload['customerMobile'] = $customerMobile;
        }

        return $this->make_request($this->get_api_url(), 'POST', $payload);
    }

    /**
     * Initiate the payment after user returns from payment page
     *
     * @param int $trId Transaction ID
     * @param string $merchantRID Merchant reference ID
     *
     * @return array Response from API
     */
    public function initiate_payment($trId, $merchantRID) {
        $url = $this->get_api_url() . "/{$trId}";
        $payload = array(
            'merchantRID' => $merchantRID
        );

        return $this->make_request($url, 'PUT', $payload);
    }

    /**
     * Retrieve order summary after payment is initiated
     *
     * @param int $trId Transaction ID
     *
     * @return array Response from API
     */
    public function retrieve_order_summary($trId) {
        $url = $this->get_api_url() . "/{$trId}/summary";

        return $this->make_request($url, 'GET', null);
    }

    /**
     * Make an API request to Marx IPG
     *
     * @param string $url API endpoint
     * @param string $method HTTP method (GET, POST, PUT)
     * @param array $payload Request payload
     *
     * @return array API response
     */
    private function make_request($url, $method, $payload = null) {
        $this->log_message("Making {$method} request to {$url}");

        $args = array(
            'method'      => $method,
            'timeout'     => 45,
            'redirection' => 5,
            'httpversion' => '1.1',
            'headers'     => array(
                'Content-Type'    => 'application/json',
                'merchant-api-key' => $this->api_key
            ),
            'sslverify'   => true,
        );

        if ($payload && ($method === 'POST' || $method === 'PUT')) {
            $args['body'] = json_encode($payload);
            $this->log_message('Request payload: ' . json_encode($payload));
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            $this->log_message('API request error: ' . $response->get_error_message(), 'error');
            return array('error' => $response->get_error_message());
        }

        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);

        $this->log_message('API response: ' . $body);

        return $result;
    }

    /**
     * Get API URL based on test mode
     *
     * @return string API URL
     */
    private function get_api_url() {
        if ($this->testmode) {
            return 'https://payment.api.dev.marxpos.com/api/v4/ipg/orders';
        } else {
            return 'https://payment.v4.api.marx.lk/api/v4/ipg/orders';
        }
    }

    /**
     * Log message if debug is enabled
     *
     * @param string $message Message to log
     * @param string $level Log level
     */
    private function log_message($message, $level = 'info') {
        if ($this->debug && $this->log) {
            $this->log->add('marx_ipg', $message);
        }
    }
}
