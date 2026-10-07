<?php
/**
 * Plugin Name: Marx IPG Payment Gateway for WooCommerce
 * Plugin URI: https://marx.lk
 * Description: Integrates Marx Internet Payment Gateway (IPG) with WooCommerce
 * Version: 5.1.0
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
define('MARX_IPG_VERSION', '5.1.0');
define('MARX_IPG_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MARX_IPG_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage.
 */
function marx_ipg_declare_hpos_compatibility() {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );
    }
}
add_action('before_woocommerce_init', 'marx_ipg_declare_hpos_compatibility');

/**
 * Check whether Marx IPG debug logging is enabled.
 *
 * This helper is available before the gateway object is initialized so the
 * early callback URL fixer follows the same logging setting.
 *
 * @return bool
 */
function marx_ipg_debug_enabled() {
    if (!function_exists('get_option')) {
        return false;
    }

    $settings = get_option('woocommerce_marx_ipg_settings', array());

    return is_array($settings) && isset($settings['debug']) && 'yes' === $settings['debug'];
}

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
        $debug_enabled = marx_ipg_debug_enabled();

        if ($debug_enabled) {
            error_log('Marx IPG: Detected malformed callback URL: ' . $request_uri);
        }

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
            if ($debug_enabled) {
                error_log('Marx IPG: Extracted trId=' . $trId . ', merchantRID=' . $merchantRID);
            }

            // Set the $_GET parameters so WordPress can process them
            $_GET['wc-api'] = 'WC_Marx_IPG_Gateway';
            $_GET['trId'] = $trId;
            $_GET['merchantRID'] = $merchantRID;

            // Also update the query string
            $_SERVER['QUERY_STRING'] = 'wc-api=WC_Marx_IPG_Gateway&trId=' . urlencode($trId) . '&merchantRID=' . urlencode($merchantRID);

            if ($debug_enabled) {
                error_log('Marx IPG: Fixed $_GET and QUERY_STRING');
                error_log('Marx IPG: New $_GET: ' . print_r($_GET, true));
            }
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

    // Register the Blocks integration when the WooCommerce Blocks API is available.
    if (class_exists('Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType')) {
        require_once MARX_IPG_PLUGIN_DIR . 'includes/class-marx-ipg-blocks.php';
        add_action('woocommerce_blocks_payment_method_type_registration', 'marx_ipg_register_blocks_payment_method');
    }

    // Register scripts and styles
    add_action('wp_enqueue_scripts', 'marx_ipg_register_scripts');
    add_action('admin_enqueue_scripts', 'marx_ipg_register_admin_scripts');
}

/**
 * Register Marx IPG with the WooCommerce Checkout block.
 *
 * @param Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry Payment method registry.
 */
function marx_ipg_register_blocks_payment_method($payment_method_registry) {
    if (class_exists('Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType') &&
        $payment_method_registry instanceof Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry) {
        $payment_method_registry->register(new WC_Marx_IPG_Blocks());
    }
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
 * Register the protected Phase 1 QA page under WooCommerce.
 */
function marx_ipg_register_qa_page() {
    if (!class_exists('WooCommerce') || !defined('MARX_IPG_ENABLE_INTERNAL_QA') || true !== MARX_IPG_ENABLE_INTERNAL_QA) {
        return;
    }

    add_submenu_page(
        'woocommerce',
        __('Marx IPG QA', 'marx-ipg-woocommerce'),
        __('Marx IPG QA', 'marx-ipg-woocommerce'),
        'manage_woocommerce',
        'marx-ipg-qa',
        'marx_ipg_render_qa_page'
    );
}
add_action('admin_menu', 'marx_ipg_register_qa_page');

/**
 * Render the protected Phase 1 QA page and process test runs.
 */
function marx_ipg_render_qa_page() {
    if (!defined('MARX_IPG_ENABLE_INTERNAL_QA') || true !== MARX_IPG_ENABLE_INTERNAL_QA || !current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('You do not have permission to run Marx IPG QA tests.', 'marx-ipg-woocommerce'));
    }

    $report = null;
    if (isset($_POST['marx_ipg_run_phase1'])) {
        check_admin_referer('marx_ipg_run_phase1', 'marx_ipg_phase1_nonce');

        require_once MARX_IPG_PLUGIN_DIR . 'includes/class-marx-ipg-phase1-qa.php';
        $report = (new WC_Marx_IPG_Phase1_QA())->run();
    }
    ?>
    <div class="wrap">
        <h1><?php echo esc_html__('Marx IPG QA', 'marx-ipg-woocommerce'); ?></h1>
        <p><?php echo esc_html__('Run the dependency-free Phase 1 tests for phone normalization and API payload construction.', 'marx-ipg-woocommerce'); ?></p>
        <p><strong><?php echo esc_html__('Safe test:', 'marx-ipg-woocommerce'); ?></strong> <?php echo esc_html__('This does not create WooCommerce orders or contact the Marx API.', 'marx-ipg-woocommerce'); ?></p>

        <form method="post">
            <?php wp_nonce_field('marx_ipg_run_phase1', 'marx_ipg_phase1_nonce'); ?>
            <?php submit_button(__('Run Phase 1 Tests', 'marx-ipg-woocommerce'), 'primary', 'marx_ipg_run_phase1', false); ?>
        </form>

        <?php if (is_array($report)) : ?>
            <hr />
            <h2><?php echo esc_html__('Latest Result', 'marx-ipg-woocommerce'); ?></h2>
            <p>
                <strong><?php echo esc_html(sprintf(__('%d passed', 'marx-ipg-woocommerce'), (int) $report['passed'])); ?></strong>
                &nbsp;•&nbsp;
                <strong><?php echo esc_html(sprintf(__('%d failed', 'marx-ipg-woocommerce'), (int) $report['failed'])); ?></strong>
                &nbsp;•&nbsp;
                <?php echo esc_html(sprintf(__('%d total', 'marx-ipg-woocommerce'), (int) $report['total'])); ?>
                &nbsp;•&nbsp;
                <?php echo esc_html(sprintf(__('%s ms', 'marx-ipg-woocommerce'), (string) $report['duration_ms'])); ?>
                &nbsp;•&nbsp;
                <?php echo esc_html($report['started_at']); ?>
            </p>

            <table class="widefat striped" style="max-width:1100px">
                <thead>
                    <tr>
                        <th><?php echo esc_html__('Result', 'marx-ipg-woocommerce'); ?></th>
                        <th><?php echo esc_html__('Test', 'marx-ipg-woocommerce'); ?></th>
                        <th><?php echo esc_html__('Expected', 'marx-ipg-woocommerce'); ?></th>
                        <th><?php echo esc_html__('Actual', 'marx-ipg-woocommerce'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($report['tests'] as $test) : ?>
                        <tr>
                            <td><strong style="color:<?php echo $test['passed'] ? '#008000' : '#b32d2e'; ?>"><?php echo esc_html($test['passed'] ? __('PASS', 'marx-ipg-woocommerce') : __('FAIL', 'marx-ipg-woocommerce')); ?></strong></td>
                            <td><?php echo esc_html($test['name']); ?></td>
                            <td><code><?php echo esc_html(is_scalar($test['expected']) ? (string) $test['expected'] : wp_json_encode($test['expected'])); ?></code></td>
                            <td><code><?php echo esc_html(is_scalar($test['actual']) ? (string) $test['actual'] : wp_json_encode($test['actual'])); ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
}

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
