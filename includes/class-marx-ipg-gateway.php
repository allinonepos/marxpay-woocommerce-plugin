<?php
/**
 * Marx IPG Payment Gateway
 *
 * Provides a Marx IPG Payment Gateway for WooCommerce.
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * WC_Marx_IPG_Gateway Class
 */
class WC_Marx_IPG_Gateway extends WC_Payment_Gateway {
    /**
     * Test mode
     *
     * @var bool
     */
    protected $testmode;

    /**
     * API Key
     *
     * @var string
     */
    protected $merchant_api_key;

    /**
     * Show payment method selection
     *
     * @var bool
     */
    protected $show_payment_method_selection;

    /**
     * Payment method
     *
     * @var string
     */
    protected $payment_method;

    /**
     * Valid time limit
     *
     * @var int
     */
    protected $valid_time_limit;

    /**
     * Debug mode
     *
     * @var bool
     */
    protected $debug = false;

    /**
     * Minimum amount for USD transactions
     *
     * @var float
     */
    protected $min_amount_usd;

    /**
     * Minimum amount for LKR transactions
     *
     * @var float
     */
    protected $min_amount_lkr;

    /**
     * Logger
     *
     * @var WC_Logger
     */
    protected $log;
    /**
     * Constructor for the gateway.
     */
    public function __construct() {
        // Setup general properties
        $this->id                 = 'marx_ipg';

        // Check if logo exists, otherwise don't set an icon
        $logo_path = MARX_IPG_PLUGIN_DIR . 'assets/images/marx-logo.png';
        if (file_exists($logo_path)) {
            $this->icon = apply_filters('woocommerce_marx_ipg_icon', MARX_IPG_PLUGIN_URL . 'assets/images/marx-logo.png');
        }

        $this->has_fields         = true;
        $this->method_title       = __('Marx IPG', 'marx-ipg-woocommerce');
        $this->method_description = __('Allows payments through Marx Internet Payment Gateway (IPG).', 'marx-ipg-woocommerce');
        $this->supports           = array(
            'products'
        );

        // Load the settings
        $this->init_form_fields();
        $this->init_settings();

        // Define user set variables
        $this->title                      = $this->get_option('title');
        $this->description                = $this->get_option('description');
        $this->enabled                    = $this->get_option('enabled');
        $this->testmode                   = 'yes' === $this->get_option('testmode');
        $this->merchant_api_key           = $this->testmode ? $this->get_option('test_api_key') : $this->get_option('api_key');
        $this->show_payment_method_selection = 'yes' === $this->get_option('show_payment_method_selection');
        $this->payment_method             = $this->get_option('default_payment_method');
        $this->valid_time_limit           = $this->get_option('valid_time_limit');
        $this->min_amount_usd             = $this->get_option('min_amount_usd', '1.50');
        $this->min_amount_lkr             = $this->get_option('min_amount_lkr', '50.00');
        $this->debug                      = 'yes' === $this->get_option('debug');

        // Logs
        $this->log = new WC_Logger();

        // Actions
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        // WooCommerce API callback - the hook name must match the parameter in WC()->api_request_url()
        // WooCommerce converts 'WC_Marx_IPG_Gateway' to lowercase 'wc_marx_ipg_gateway'
        add_action('woocommerce_api_wc_marx_ipg_gateway', array($this, 'check_ipg_response'));

        // Customer Emails
        add_action('woocommerce_email_before_order_table', array($this, 'email_instructions'), 10, 3);
    }

    /**
     * Initialize Gateway Settings Form Fields
     */
    public function init_form_fields() {
        $this->form_fields = array(
            'enabled' => array(
                'title'       => __('Enable/Disable', 'marx-ipg-woocommerce'),
                'type'        => 'checkbox',
                'label'       => __('Enable Marx IPG Payment', 'marx-ipg-woocommerce'),
                'default'     => 'no'
            ),
            'title' => array(
                'title'       => __('Title', 'marx-ipg-woocommerce'),
                'type'        => 'text',
                'description' => __('This controls the title which the user sees during checkout.', 'marx-ipg-woocommerce'),
                'default'     => __('Credit/Debit Card (Marx IPG)', 'marx-ipg-woocommerce'),
                'desc_tip'    => true,
            ),
            'description' => array(
                'title'       => __('Description', 'marx-ipg-woocommerce'),
                'type'        => 'textarea',
                'description' => __('This controls the description which the user sees during checkout.', 'marx-ipg-woocommerce'),
                'default'     => __('Pay securely using your credit or debit card via Marx IPG.', 'marx-ipg-woocommerce'),
                'desc_tip'    => true,
            ),
            'testmode' => array(
                'title'       => __('Test mode', 'marx-ipg-woocommerce'),
                'type'        => 'checkbox',
                'label'       => __('Enable Test Mode', 'marx-ipg-woocommerce'),
                'default'     => 'yes',
                'description' => __('Place the payment gateway in test mode using test API keys.', 'marx-ipg-woocommerce'),
            ),
            'test_api_key' => array(
                'title'       => __('Test Merchant API Key', 'marx-ipg-woocommerce'),
                'type'        => 'password',
                'description' => __('This is the Test Merchant API Key provided by Marx when registering for sandbox.', 'marx-ipg-woocommerce'),
                'default'     => '',
                'desc_tip'    => true,
            ),
            'api_key' => array(
                'title'       => __('Live Merchant API Key', 'marx-ipg-woocommerce'),
                'type'        => 'password',
                'description' => __('This is the Live Merchant API Key provided by Marx when registering for production.', 'marx-ipg-woocommerce'),
                'default'     => '',
                'desc_tip'    => true,
            ),
            'show_payment_method_selection' => array(
                'title'       => __('Show Payment Method Selection', 'marx-ipg-woocommerce'),
                'type'        => 'checkbox',
                'label'       => __('Allow customers to select payment method at checkout', 'marx-ipg-woocommerce'),
                'default'     => 'yes',
                'description' => __('If enabled, customers can choose between VISA/MasterCard/UnionPay, AMEX/Discover/Diners Club, and Bank Account at checkout. For USD transactions, the corresponding USD payment methods will be used automatically.', 'marx-ipg-woocommerce'),
            ),
            'default_payment_method' => array(
                'title'       => __('Default Payment Method', 'marx-ipg-woocommerce'),
                'type'        => 'select',
                'description' => __('Select the default payment method to use. For USD transactions, the corresponding USD payment methods (OTHER_USD/AMEX_USD) will be used automatically. Bank Account payment is only available for LKR.', 'marx-ipg-woocommerce'),
                'default'     => 'OTHER',
                'options'     => array(
                    'OTHER' => __('VISA/MasterCard/UnionPay', 'marx-ipg-woocommerce'),
                    'AMEX'  => __('AMEX/Discover/Diners Club', 'marx-ipg-woocommerce'),
                    'PAY_BY_BANK_ACCOUNT' => __('Bank Account', 'marx-ipg-woocommerce'),
                ),
                'desc_tip'    => true,
            ),
            'valid_time_limit' => array(
                'title'       => __('Valid Time Limit (hours)', 'marx-ipg-woocommerce'),
                'type'        => 'number',
                'description' => __('Time limit of the transaction to proceed (in hours).', 'marx-ipg-woocommerce'),
                'default'     => '2',
                'desc_tip'    => true,
            ),
            'min_amount_usd' => array(
                'title'       => __('Minimum Amount (USD)', 'marx-ipg-woocommerce'),
                'type'        => 'decimal',
                'description' => __('Minimum payment amount for USD transactions.', 'marx-ipg-woocommerce'),
                'default'     => '1.50',
                'desc_tip'    => true,
                'custom_attributes' => array(
                    'step' => '0.01',
                    'min'  => '0'
                ),
            ),
            'min_amount_lkr' => array(
                'title'       => __('Minimum Amount (LKR)', 'marx-ipg-woocommerce'),
                'type'        => 'decimal',
                'description' => __('Minimum payment amount for LKR transactions.', 'marx-ipg-woocommerce'),
                'default'     => '50.00',
                'desc_tip'    => true,
                'custom_attributes' => array(
                    'step' => '0.01',
                    'min'  => '0'
                ),
            ),
            'debug' => array(
                'title'       => __('Debug log', 'marx-ipg-woocommerce'),
                'type'        => 'checkbox',
                'label'       => __('Enable logging', 'marx-ipg-woocommerce'),
                'default'     => 'no',
                'description' => __('Log Marx IPG events, such as API requests, inside <code>woocommerce/logs/marx-ipg-{date}.log</code>', 'marx-ipg-woocommerce'),
            ),
        );
    }

    /**
     * Process the payment and return the result
     *
     * @param int $order_id
     * @return array
     */
    public function process_payment($order_id) {
        $order = wc_get_order($order_id);

        $this->log_message('Processing payment for order ' . $order_id);

        // Generate a unique merchant reference ID
        $merchantRID = 'WC_' . $order_id . '_' . time();

        // Get order details
        $amount = $order->get_total();
        $currency = $order->get_currency();
        $customerEmail = $order->get_billing_email();
        $customerMobile = $this->format_phone_number($order->get_billing_phone());
        $orderSummary = sprintf(__('Order %s on %s', 'marx-ipg-woocommerce'), $order->get_order_number(), get_bloginfo('name'));
        $customerReference = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();

        // Validate minimum payment amount based on currency
        $min_amount_valid = $this->validate_minimum_amount($amount, $currency);
        if (!$min_amount_valid['valid']) {
            $this->log_message('Payment amount below minimum: ' . $amount . ' ' . $currency, 'error');
            wc_add_notice($min_amount_valid['message'], 'error');
            return array(
                'result'   => 'failure',
                'messages' => $min_amount_valid['message']
            );
        }

        // Get payment method - either from checkout form or default setting
        $paymentMethod = $this->payment_method; // Default
        if ($this->show_payment_method_selection && isset($_POST['marx_ipg_payment_method'])) {
            $selected_method = sanitize_text_field($_POST['marx_ipg_payment_method']);
            if (in_array($selected_method, array('OTHER', 'AMEX', 'PAY_BY_BANK_ACCOUNT'))) {
                $paymentMethod = $selected_method;
            }
        }

        // Adjust payment method based on currency
        if (strtoupper($currency) === 'USD') {
            // Bank account payment is only available for LKR
            if ($paymentMethod === 'PAY_BY_BANK_ACCOUNT') {
                $this->log_message('Bank account payment is not available for USD currency. Switching to OTHER_USD.', 'error');
                wc_add_notice(__('Bank account payment is only available for LKR currency. Please select a card payment method.', 'marx-ipg-woocommerce'), 'error');
                return array(
                    'result'   => 'failure',
                    'messages' => __('Bank account payment is only available for LKR currency.', 'marx-ipg-woocommerce')
                );
            }

            // For USD transactions, use USD-specific payment methods
            $originalMethod = $paymentMethod;
            $paymentMethod = ($paymentMethod === 'AMEX') ? 'AMEX_USD' : 'OTHER_USD';
            $this->log_message('Currency is USD. Changed payment method from ' . $originalMethod . ' to ' . $paymentMethod);
        } else {
            $this->log_message('Currency is ' . $currency . '. Using payment method: ' . $paymentMethod);
        }

        // The original WooCommerce billing phone remains unchanged on the order.
        // The normalized value is passed to the API for every payment method.
        if ($paymentMethod === 'PAY_BY_BANK_ACCOUNT' && $customerMobile === '') {
            $this->log_message('No valid Sri Lankan mobile number supplied for bank account payment; omitting customerMobile.');
        }

        // Create order in Marx IPG
        $response = $this->create_ipg_order(
            $merchantRID,
            $amount,
            $customerEmail,
            $customerMobile,
            $orderSummary,
            $customerReference,
            $this->valid_time_limit,
            $paymentMethod,
            $currency // Pass the currency
        );

        // Store the payment method used
        $order->update_meta_data('_marx_ipg_payment_method', $paymentMethod);

        // Check if order creation was successful
        if (isset($response['status']) && $response['status'] === 0 && isset($response['data']['payUrl'])) {
            // Store transaction data in order meta
            $order->update_meta_data('_marx_ipg_merchant_rid', $merchantRID);
            $order->update_meta_data('_marx_ipg_tr_id', $response['data']['trId']);
            $order->update_meta_data('_marx_ipg_pay_url', $response['data']['payUrl']);
            $order->save();

            $this->log_message('Successfully created IPG order. Redirecting to: ' . $response['data']['payUrl']);

            // Return success and redirect to payment page
            return array(
                'result'   => 'success',
                'redirect' => $response['data']['payUrl']
            );
        } else {
            // Log error
            $error_message = 'Failed to create IPG order. ';
            if (isset($response['message'])) {
                $error_message .= $response['message'];
            } elseif (isset($response['error'])) {
                $error_message .= $response['error'];
            }

            $this->log_message($error_message, 'error');

            // Add notice to checkout
            wc_add_notice($error_message, 'error');

            return array(
                'result'   => 'failure',
                'messages' => $error_message
            );
        }
    }

    /**
     * Check for Marx IPG Response
     */
    public function check_ipg_response() {
        $this->debug_error_log('Marx IPG: check_ipg_response() called - START');
        $this->debug_error_log('Marx IPG: GET params: ' . print_r($_GET, true));

        try {
            // Clean output buffer first
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            // Ensure settings are loaded
            if (!isset($this->merchant_api_key) || !isset($this->testmode)) {
                $this->debug_error_log('Marx IPG: Settings not loaded, initializing...');
                $this->init_form_fields();
                $this->init_settings();
                $this->testmode = 'yes' === $this->get_option('testmode', 'yes');
                $this->merchant_api_key = $this->testmode ? $this->get_option('test_api_key') : $this->get_option('api_key');
                $this->debug = 'yes' === $this->get_option('debug', 'no');
                $this->valid_time_limit = $this->get_option('valid_time_limit', 2);
            }

            $this->debug_error_log('Marx IPG: Settings loaded. Debug=' . ($this->debug ? 'yes' : 'no') . ', Testmode=' . ($this->testmode ? 'yes' : 'no'));

            $this->log_message('=== IPG Response Callback Started ===');
            $this->log_message('Full URL: ' . (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : 'N/A'));
            $this->log_message('GET parameters: ' . print_r($_GET, true));

            // Get query parameters from redirect
            // Note: Marx IPG has a bug where it appends parameters with ? instead of &
            // So the URL becomes: ?wc-api=WC_Marx_IPG_Gateway?trId=...&merchantRID=...
            // We need to parse this manually from the REQUEST_URI
            $trId = isset($_GET['trId']) ? sanitize_text_field($_GET['trId']) : null;
            $merchantRID = isset($_GET['merchantRID']) ? sanitize_text_field($_GET['merchantRID']) : null;

            // If parameters are not in $_GET, try to parse them from REQUEST_URI
            if (empty($trId) || empty($merchantRID)) {
                $this->log_message('Parameters not found in $_GET, parsing from REQUEST_URI');
                if (isset($_SERVER['REQUEST_URI'])) {
                    $request_uri = $_SERVER['REQUEST_URI'];
                    $this->log_message('REQUEST_URI: ' . $request_uri);

                    // Parse trId
                    if (preg_match('/[?&]trId=([^&]+)/', $request_uri, $matches)) {
                        $trId = sanitize_text_field($matches[1]);
                        $this->log_message('Extracted trId from URI: ' . $trId);
                    }

                    // Parse merchantRID
                    if (preg_match('/[?&]merchantRID=([^&]+)/', $request_uri, $matches)) {
                        $merchantRID = sanitize_text_field($matches[1]);
                        $this->log_message('Extracted merchantRID from URI: ' . $merchantRID);
                    }
                }
            }

            $this->log_message('Final trId: ' . $trId);
            $this->log_message('Final merchantRID: ' . $merchantRID);

            if (empty($trId) || empty($merchantRID)) {
                $this->log_message('Missing trId or merchantRID parameters', 'error');
                $this->log_message('Redirecting to checkout page');
                wp_safe_redirect(wc_get_checkout_url());
                exit;
            }

        // Extract order ID from merchantRID (format: WC_ORDER-ID_TIMESTAMP)
        $order_id_parts = explode('_', $merchantRID);
        if (count($order_id_parts) < 2 || $order_id_parts[0] !== 'WC') {
            $this->log_message('Invalid merchantRID format: ' . $merchantRID, 'error');
            wp_safe_redirect(wc_get_checkout_url());
            exit;
        }

        $order_id = $order_id_parts[1];
        $order = wc_get_order($order_id);

        if (!$order) {
            $this->log_message('Order not found: ' . $order_id, 'error');
            wp_safe_redirect(wc_get_checkout_url());
            exit;
        }

        // Validate return parameters
        $stored_merchant_rid = $order->get_meta('_marx_ipg_merchant_rid');
        $stored_tr_id = $order->get_meta('_marx_ipg_tr_id');

        if ($merchantRID !== $stored_merchant_rid || $trId != $stored_tr_id) {
            $this->log_message('Invalid return parameters. Expected merchantRID: ' . $stored_merchant_rid . ', trId: ' . $stored_tr_id, 'error');
            $order->add_order_note(__('Payment verification failed: Invalid return parameters.', 'marx-ipg-woocommerce'));
            wp_safe_redirect($order->get_cancel_order_url());
            exit;
        }

        // Step 1: Initiate payment
        $initiateResponse = $this->initiate_payment($trId, $merchantRID);

        if (!isset($initiateResponse['status']) || $initiateResponse['status'] !== 0) {
            $error_message = 'Failed to initiate payment. ';
            if (isset($initiateResponse['message'])) {
                $error_message .= $initiateResponse['message'];
            } elseif (isset($initiateResponse['error'])) {
                $error_message .= $initiateResponse['error'];
            }

            $this->log_message($error_message, 'error');
            $order->add_order_note(__('Payment failed: ' . $error_message, 'marx-ipg-woocommerce'));
            wp_safe_redirect($order->get_cancel_order_url());
            exit;
        }

        // Step 2: Retrieve order summary
        $summaryResponse = $this->retrieve_order_summary($trId, $merchantRID);

        if (!isset($summaryResponse['status']) || $summaryResponse['status'] !== 0) {
            $error_message = 'Payment initiated but failed to retrieve summary. ';
            if (isset($summaryResponse['message'])) {
                $error_message .= $summaryResponse['message'];
            } elseif (isset($summaryResponse['error'])) {
                $error_message .= $summaryResponse['error'];
            }

            $this->log_message($error_message, 'error');
            $order->add_order_note(__('Payment verification incomplete: ' . $error_message, 'marx-ipg-woocommerce'));
            wp_safe_redirect($order->get_cancel_order_url());
            exit;
        }

        // Get payment status from response
        $paymentStatus = isset($summaryResponse['data']['summaryResult']) ? $summaryResponse['data']['summaryResult'] : 'UNKNOWN';

        // Store payment details in order meta
        $order->update_meta_data('_marx_ipg_payment_status', $paymentStatus);
        if (isset($summaryResponse['data']['gatewayResponse']['result'])) {
            $order->update_meta_data('_marx_ipg_gateway_result', $summaryResponse['data']['gatewayResponse']['result']);
        }
        if (isset($summaryResponse['data']['gatewayResponse']['response']['gatewayCode'])) {
            $order->update_meta_data('_marx_ipg_gateway_code', $summaryResponse['data']['gatewayResponse']['response']['gatewayCode']);
        }
        $order->save();

        // Process based on payment status
        if ($paymentStatus === 'SUCCESS') {
            // Payment complete
            $order->payment_complete();

            // Add order note
            $order->add_order_note(__('Payment completed via Marx IPG.', 'marx-ipg-woocommerce'));

            $this->log_message('Payment successful for order ' . $order_id);

            // Redirect to thank you page
            wp_safe_redirect($this->get_return_url($order));
            exit;
        } else {
            // Payment failed
            $order->update_status('failed', __('Payment failed or declined via Marx IPG.', 'marx-ipg-woocommerce'));

            $this->log_message('Payment failed for order ' . $order_id . '. Status: ' . $paymentStatus, 'error');

            // Redirect to failed order page
            wp_safe_redirect($order->get_cancel_order_url());
            exit;
        }

        } catch (Exception $e) {
            $this->log_message('Exception in check_ipg_response: ' . $e->getMessage(), 'error');
            $this->log_message('Stack trace: ' . $e->getTraceAsString(), 'error');

            // Try to redirect to checkout on error
            wp_safe_redirect(wc_get_checkout_url());
            exit;
        }
    }

    /**
     * Get API instance
     */
    private function get_api() {
        return new WC_Marx_IPG_API(
            $this->merchant_api_key,
            $this->testmode,
            $this->debug
        );
    }

    /**
     * Create an order in Marx IPG
     */
    private function create_ipg_order($merchantRID, $amount, $customerMail, $customerMobile, $orderSummary, $customerReference, $validTimeLimit, $paymentMethod, $currency = 'LKR') {
        // Get API instance
        $api = $this->get_api();

        // Prepare return URL - WooCommerce will convert class name to wc-api parameter
        $returnUrl = WC()->api_request_url('WC_Marx_IPG_Gateway');

        $this->log_message('Return URL generated: ' . $returnUrl);

        // Create order via API
        return $api->create_order(
            $merchantRID,
            $amount,
            $currency,
            $customerMail,
            $customerMobile,
            $orderSummary,
            $customerReference,
            $validTimeLimit,
            $paymentMethod,
            $returnUrl
        );
    }

    /**
     * Initiate the payment after user returns from payment page
     */
    private function initiate_payment($trId, $merchantRID) {
        // Get API instance
        $api = $this->get_api();

        // Initiate payment via API
        return $api->initiate_payment($trId, $merchantRID);
    }

    /**
     * Retrieve order summary after payment is initiated
     */
    private function retrieve_order_summary($trId, $merchantRID) {
        // Get API instance
        $api = $this->get_api();

        // Retrieve order summary via API
        return $api->retrieve_order_summary($trId);
    }

    /**
     * Normalize supported Sri Lankan mobile formats to +94xxxxxxxxx.
     *
     * Supported input formats:
     * - 0771234567
     * - +94771234567
     * - 0094771234567
     * - 94771234567
     * - 771234567
     *
     * Unsupported values return an empty string and are omitted from the
     * Marx payload. This prevents foreign or malformed numbers from being
     * silently relabeled as Sri Lankan numbers.
     */
    private function format_phone_number($phone) {
        if (empty($phone)) {
            return '';
        }

        // Remove common formatting characters while preserving a possible
        // leading plus so the supported international forms can be checked.
        $phone = preg_replace('/[\s().-]+/', '', trim((string) $phone));
        if ($phone === '' || substr_count($phone, '+') > 1 || (preg_match('/\+/', $phone) && strpos($phone, '+') !== 0)) {
            return '';
        }

        $digits = ltrim($phone, '+');
        if (!preg_match('/^\d+$/', $digits)) {
            return '';
        }

        // Convert international dialing prefix 00 to the country-code form.
        if (strpos($digits, '00') === 0) {
            $digits = substr($digits, 2);
        }

        if (preg_match('/^0(7\d{8})$/', $digits, $matches)) {
            $subscriber = $matches[1];
        } elseif (preg_match('/^(?:94)?(7\d{8})$/', $digits, $matches)) {
            $subscriber = $matches[1];
        } else {
            return '';
        }

        return '+94' . $subscriber;
    }

    /**
     * Validate minimum payment amount based on currency
     *
     * @param float $amount Payment amount
     * @param string $currency Currency code
     * @return array Validation result with 'valid' boolean and 'message' string
     */
    private function validate_minimum_amount($amount, $currency) {
        $currency = strtoupper($currency);
        
        switch ($currency) {
            case 'USD':
                $min_amount = (float) $this->min_amount_usd;
                $formatted_min = '$' . number_format($min_amount, 2) . ' USD';
                break;
            case 'LKR':
                $min_amount = (float) $this->min_amount_lkr;
                $formatted_min = number_format($min_amount, 2) . ' LKR';
                break;
            default:
                // For other currencies, allow any amount (no minimum validation)
                return array(
                    'valid' => true,
                    'message' => ''
                );
        }

        if ($amount < $min_amount) {
            $formatted_amount = $currency === 'USD' ? '$' . number_format($amount, 2) . ' USD' : number_format($amount, 2) . ' LKR';
            return array(
                'valid' => false,
                'message' => sprintf(
                    __('Minimum payment amount is %s. Your order total is %s.', 'marx-ipg-woocommerce'),
                    $formatted_min,
                    $formatted_amount
                )
            );
        }

        return array(
            'valid' => true,
            'message' => ''
        );
    }

    /**
     * Log message if debug is enabled
     */
    private function log_message($message, $level = 'info') {
        if (!$this->debug) {
            return;
        }

        if (!isset($this->log) || !is_object($this->log)) {
            $this->log = new WC_Logger();
        }
        $this->log->add($this->id, $message);

        // Mirror the debug entry to the PHP error log only when debug is enabled.
        error_log('Marx IPG [' . $level . ']: ' . $message);
    }

    /**
     * Write a diagnostic to the PHP error log only when debug is enabled.
     *
     * @param string $message Message to log.
     */
    private function debug_error_log($message) {
        if ($this->debug) {
            error_log($message);
        }
    }

    /**
     * Payment fields displayed on the checkout page
     */
    public function payment_fields() {
        // Display description if set
        if ($this->description) {
            echo wpautop(wptexturize($this->description));
        }

        // Show payment method selection if enabled
        if ($this->show_payment_method_selection) {
            echo '<div class="form-row form-row-wide">';
            echo '<p>' . __('Payment Method', 'marx-ipg-woocommerce') . ' <span class="required">*</span></p>';

            echo '<div class="marx-ipg-payment-methods">';

            // VISA/MasterCard/UnionPay option
            echo '<div class="marx-ipg-payment-method">';
            echo '<input type="radio" id="marx_ipg_payment_method_other" name="marx_ipg_payment_method" value="OTHER"' . checked($this->payment_method, 'OTHER', false) . ' />';
            echo '<label for="marx_ipg_payment_method_other">';
            echo '<img src="' . MARX_IPG_PLUGIN_URL . 'assets/images/visa-master-logos.png" alt="VISA/MasterCard/UnionPay" class="marx-ipg-card-logo" />';
            echo '</label>';
            echo '</div>';

            // AMEX/Discover/Diners Club option
            echo '<div class="marx-ipg-payment-method">';
            echo '<input type="radio" id="marx_ipg_payment_method_amex" name="marx_ipg_payment_method" value="AMEX"' . checked($this->payment_method, 'AMEX', false) . ' />';
            echo '<label for="marx_ipg_payment_method_amex">';
            echo '<img src="' . MARX_IPG_PLUGIN_URL . 'assets/images/amex-diners-dicover.png" alt="AMEX/Discover/Diners Club" class="marx-ipg-card-logo" />';
            echo '</label>';
            echo '</div>';

            // Bank Account option
            echo '<div class="marx-ipg-payment-method">';
            echo '<input type="radio" id="marx_ipg_payment_method_bank" name="marx_ipg_payment_method" value="PAY_BY_BANK_ACCOUNT"' . checked($this->payment_method, 'PAY_BY_BANK_ACCOUNT', false) . ' />';
            echo '<label for="marx_ipg_payment_method_bank">';
            echo '<span class="marx-ipg-bank-text">' . __('Pay by Bank Account', 'marx-ipg-woocommerce') . '</span>';
            echo '</label>';
            echo '</div>';

            echo '</div>'; // Close marx-ipg-payment-methods
            echo '</div>'; // Close form-row
        }
    }

    /**
     * Output for thank you page
     */
    public function thankyou_page($order_id) {
        $order = wc_get_order($order_id);
        $payment_status = $order->get_meta('_marx_ipg_payment_status');
        $gateway_result = $order->get_meta('_marx_ipg_gateway_result');
        $gateway_code = $order->get_meta('_marx_ipg_gateway_code');
        $payment_method = $order->get_meta('_marx_ipg_payment_method');

        if ($payment_status) {
            echo '<h2>' . __('Payment Details', 'marx-ipg-woocommerce') . '</h2>';
            echo '<ul class="woocommerce-order-overview woocommerce-thankyou-order-details order_details">';
            echo '<li>' . __('Payment Status:', 'marx-ipg-woocommerce') . ' <strong>' . esc_html($payment_status) . '</strong></li>';

            if ($payment_method) {
                // Determine method label and image based on payment method
                if ($payment_method === 'PAY_BY_BANK_ACCOUNT') {
                    $method_label = __('Bank Account', 'marx-ipg-woocommerce');
                    echo '<li>' . __('Payment Method:', 'marx-ipg-woocommerce') . ' <strong>' . esc_html($method_label) . '</strong></li>';
                } elseif (in_array($payment_method, array('OTHER', 'OTHER_USD'))) {
                    $method_label = __('VISA/MasterCard/UnionPay', 'marx-ipg-woocommerce');
                    $image_url = MARX_IPG_PLUGIN_URL . 'assets/images/visa-master-logos.png';
                    echo '<li>' . __('Card Type:', 'marx-ipg-woocommerce') . ' <strong>' . esc_html($method_label) . '</strong><br/>';
                    echo '<img src="' . esc_url($image_url) . '" alt="' . esc_attr($method_label) . '" class="marx-ipg-card-logo-small" />';
                    echo '</li>';
                } elseif (in_array($payment_method, array('AMEX', 'AMEX_USD'))) {
                    $method_label = __('AMEX/Discover/Diners Club', 'marx-ipg-woocommerce');
                    $image_url = MARX_IPG_PLUGIN_URL . 'assets/images/amex-diners-dicover.png';
                    echo '<li>' . __('Card Type:', 'marx-ipg-woocommerce') . ' <strong>' . esc_html($method_label) . '</strong><br/>';
                    echo '<img src="' . esc_url($image_url) . '" alt="' . esc_attr($method_label) . '" class="marx-ipg-card-logo-small" />';
                    echo '</li>';
                }
            }

            if ($gateway_result) {
                echo '<li>' . __('Gateway Result:', 'marx-ipg-woocommerce') . ' <strong>' . esc_html($gateway_result) . '</strong></li>';
            }
            if ($gateway_code) {
                echo '<li>' . __('Gateway Code:', 'marx-ipg-woocommerce') . ' <strong>' . esc_html($gateway_code) . '</strong></li>';
            }
            echo '</ul>';
        }
    }

    /**
     * Add content to the WC emails
     */
    public function email_instructions($order, $sent_to_admin, $plain_text = false) {
        if ($sent_to_admin || $order->get_payment_method() !== $this->id || $order->get_status() !== 'processing') {
            return;
        }

        echo wpautop(wptexturize($this->instructions)) . PHP_EOL;
    }
}
