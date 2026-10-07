<?php
/**
 * WooCommerce Blocks integration for Marx IPG.
 */

if (!defined('ABSPATH')) {
    exit;
}

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

class WC_Marx_IPG_Blocks extends AbstractPaymentMethodType {
    protected $name = 'marx_ipg';

    /**
     * Load the gateway settings used by the Blocks checkout.
     */
    public function initialize() {
        $this->settings = get_option('woocommerce_marx_ipg_settings', array());

        wp_register_script(
            'marx-ipg-blocks',
            MARX_IPG_PLUGIN_URL . 'assets/js/marx-ipg-blocks.js',
            array('wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'),
            filemtime(MARX_IPG_PLUGIN_DIR . 'assets/js/marx-ipg-blocks.js'),
            true
        );
    }

    /**
     * Only expose the payment method when it is enabled in WooCommerce.
     *
     * @return bool
     */
    public function is_active() {
        return isset($this->settings['enabled']) && 'yes' === $this->settings['enabled'];
    }

    /**
     * @return string[]
     */
    public function get_payment_method_script_handles() {
        return array('marx-ipg-blocks');
    }

    /**
     * @return string[]
     */
    public function get_supported_features() {
        return array('products');
    }

    /**
     * Provide public checkout settings to the Blocks payment component.
     *
     * @return array
     */
    public function get_payment_method_data() {
        $default_method = isset($this->settings['default_payment_method'])
            ? $this->settings['default_payment_method']
            : 'OTHER';

        if (!in_array($default_method, array('OTHER', 'AMEX', 'PAY_BY_BANK_ACCOUNT'), true)) {
            $default_method = 'OTHER';
        }

        return array(
            'title' => isset($this->settings['title']) ? $this->settings['title'] : __('Credit/Debit Card (Marx IPG)', 'marx-ipg-woocommerce'),
            'logo' => MARX_IPG_PLUGIN_URL . 'assets/images/marx-logo.png',
            'description' => isset($this->settings['description']) ? $this->settings['description'] : '',
            'supports' => $this->get_supported_features(),
            'showPaymentMethodSelection' => !isset($this->settings['show_payment_method_selection']) || 'yes' === $this->settings['show_payment_method_selection'],
            'defaultPaymentMethod' => $default_method,
            'paymentMethods' => array(
                array(
                    'value' => 'OTHER',
                    'label' => __('VISA/MasterCard/UnionPay', 'marx-ipg-woocommerce'),
                    'image' => MARX_IPG_PLUGIN_URL . 'assets/images/visa-master-logos.png',
                ),
                array(
                    'value' => 'AMEX',
                    'label' => __('AMEX/Discover/Diners Club', 'marx-ipg-woocommerce'),
                    'image' => MARX_IPG_PLUGIN_URL . 'assets/images/amex-diners-dicover.png',
                ),
                array(
                    'value' => 'PAY_BY_BANK_ACCOUNT',
                    'label' => __('Pay by Bank Account', 'marx-ipg-woocommerce'),
                    'image' => '',
                ),
            ),
        );
    }
}
