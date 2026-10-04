<?php
/**
 * Plugin Name: Marx IPG Payment Gateway for WooCommerce
 * Plugin URI: https://marx.lk
 * Description: Integrates Marx Internet Payment Gateway (IPG) with WooCommerce
 * Version: 4.0.1
 * Author: McSoftsis Web Design
 * Author URI: https://mcsoftsis.com
 * Text Domain: marx-ipg-woocommerce
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.2
 * WC requires at least: 4.0
 * WC tested up to: 7.5
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('MARX_IPG_VERSION', '1.0.0');
define('MARX_IPG_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MARX_IPG_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Fix malformed callback URL from Marx IPG
 *
 * Marx IPG has a bug where it appends return URL parameters using ? instead of &
 * Example: ?wc-api=WC_Marx_IPG_Gateway?trId=xxx&merchantRID=yyy
 * This prevents WordPress from recognizing the wc-api parameter
 *
 * This function runs VERY early (before plugins_loaded) to fix the URL
 * before WordPress tries to route the request
 */
function marx_ipg_fix_malformed_callback_url() {
    // Only process if this looks like a Marx IPG callback
    if (!isset($_SERVER['REQUEST_URI'])) {
        return;
    }

    $request_uri = $_SERVER['REQUEST_URI'];

    // Check if this is a malformed Marx IPG callback URL
    // Pattern: ?wc-api=WC_Marx_IPG_Gateway?trId=...&merchantRID=...
    if (strpos($request_uri, '?wc-api=WC_Marx_IPG_Gateway?') !== false ||
        strpos($request_uri, '?wc-api=wc_marx_ipg_gateway?') !== false) {

        error_log('Marx IPG: Detected malformed callback URL: ' . $request_uri);

        // Extract the parameters
        $trId = null;
        $merchantRID = null;

        if (preg_match('/[?&]trId=([^&]+)/', $request_uri, $matches)) {
            $trId = $matches[1];
        }

        if (preg_match('/[?&]merchantRID=([^&]+)/', $request_uri, $matches)) {
            $merchantRID = $matches[1];
        }

        if ($trId && $merchantRID) {
            error_log('Marx IPG: Extracted trId=' . $trId . ', merchantRID=' . $merchantRID);

            // Set the $_GET parameters so WordPress can process them
            $_GET['wc-api'] = 'WC_Marx_IPG_Gateway';
            $_GET['trId'] = $trId;
            $_GET['merchantRID'] = $merchantRID;

            // Also update the query string
            $_SERVER['QUERY_STRING'] = 'wc-api=WC_Marx_IPG_Gateway&trId=' . urlencode($trId) . '&merchantRID=' . urlencode($merchantRID);

            error_log('Marx IPG: Fixed $_GET and QUERY_STRING');
            error_log('Marx IPG: New $_GET: ' . print_r($_GET, true));
        }
    }
}

// Fix malformed URLs VERY early - before WordPress even loads
marx_ipg_fix_malformed_callback_url();

/**
 * Check if WooCommerce is active and initialize the gateway
 */
function marx_ipg_woocommerce_init_gateway() {
    // Check if WooCommerce is active
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', 'marx_ipg_woocommerce_missing_notice');
        return;
    }

    // Include the API class
    require_once MARX_IPG_PLUGIN_DIR . 'includes/class-marx-ipg-api.php';

    // Include the gateway class
    require_once MARX_IPG_PLUGIN_DIR . 'includes/class-marx-ipg-gateway.php';

    // Register scripts and styles
    add_action('wp_enqueue_scripts', 'marx_ipg_register_scripts');
    add_action('admin_enqueue_scripts', 'marx_ipg_register_admin_scripts');
}

// Initialize the gateway on plugins loaded
add_action('plugins_loaded', 'marx_ipg_woocommerce_init_gateway');

// Include installation script
require_once MARX_IPG_PLUGIN_DIR . 'install.php';

// Register activation hook
register_activation_hook(__FILE__, 'marx_ipg_install');

// Check for updates
add_action('admin_init', 'marx_ipg_update');

/**
 * Display admin notice if WooCommerce is not active
 */
function marx_ipg_woocommerce_missing_notice() {
    ?>
    <div class="error">
        <p><?php _e('Marx IPG Payment Gateway requires WooCommerce to be installed and active.', 'marx-ipg-woocommerce'); ?></p>
    </div>
    <?php
}

/**
 * Add the gateway to WooCommerce
 */
function add_marx_ipg_gateway($methods) {
    $methods[] = 'WC_Marx_IPG_Gateway';
    return $methods;
}
add_filter('woocommerce_payment_gateways', 'add_marx_ipg_gateway');

/**
 * Add settings link on plugin page
 */
function marx_ipg_settings_link($links) {
    $settings_link = '<a href="admin.php?page=wc-settings&tab=checkout&section=marx_ipg">' . __('Settings', 'marx-ipg-woocommerce') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}
$plugin = plugin_basename(__FILE__);
add_filter("plugin_action_links_$plugin", 'marx_ipg_settings_link');

/**
 * Add custom action links
 */
function marx_ipg_plugin_row_meta($links, $file) {
    if (plugin_basename(__FILE__) == $file) {
        $row_meta = array(
            'docs' => '<a href="https://documentation.ipg.v4.marx.lk/" target="_blank">' . __('Documentation', 'marx-ipg-woocommerce') . '</a>',
            'support' => '<a href="mailto:support@marx.lk">' . __('Support', 'marx-ipg-woocommerce') . '</a>',
        );
        return array_merge($links, $row_meta);
    }
    return (array) $links;
}
add_filter('plugin_row_meta', 'marx_ipg_plugin_row_meta', 10, 2);

/**
 * Register frontend scripts and styles
 */
function marx_ipg_register_scripts() {
    wp_register_style(
        'marx-ipg-styles',
        MARX_IPG_PLUGIN_URL . 'assets/css/marx-ipg-style.css',
        array(),
        MARX_IPG_VERSION
    );

    // Only enqueue on checkout and order pages
    if (is_checkout() || is_wc_endpoint_url('order-received') || is_wc_endpoint_url('view-order')) {
        wp_enqueue_style('marx-ipg-styles');
    }
}

/**
 * Register admin scripts and styles
 */
function marx_ipg_register_admin_scripts() {
    wp_register_style(
        'marx-ipg-admin-styles',
        MARX_IPG_PLUGIN_URL . 'assets/css/marx-ipg-style.css',
        array(),
        MARX_IPG_VERSION
    );

    $screen = get_current_screen();

    // Only enqueue on WooCommerce order pages and settings
    if ($screen && ($screen->id === 'shop_order' || $screen->id === 'woocommerce_page_wc-settings')) {
        wp_enqueue_style('marx-ipg-admin-styles');
    }
}
