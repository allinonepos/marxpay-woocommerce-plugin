<?php
/**
 * Marx IPG WooCommerce Plugin Installation Helper
 * 
 * This script helps with the initial setup of the plugin.
 * It creates necessary directories and files if they don't exist.
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Run installation tasks
 */
function marx_ipg_install() {
    // Create log directory if it doesn't exist
    $log_dir = WP_CONTENT_DIR . '/wc-logs/';
    if (!file_exists($log_dir)) {
        wp_mkdir_p($log_dir);
    }
    
    // Add an index.php file to prevent directory listing
    if (!file_exists($log_dir . 'index.php')) {
        $index_file = @fopen($log_dir . 'index.php', 'w');
        if ($index_file) {
            fwrite($index_file, '<?php // Silence is golden');
            fclose($index_file);
        }
    }
    
    // Check if the images directory exists
    $images_dir = plugin_dir_path(__FILE__) . 'assets/images/';
    if (!file_exists($images_dir)) {
        wp_mkdir_p($images_dir);
    }
    
    // Create a placeholder README file in the images directory
    if (!file_exists($images_dir . 'README.txt')) {
        $readme_file = @fopen($images_dir . 'README.txt', 'w');
        if ($readme_file) {
            fwrite($readme_file, "Please add your Marx logo image here and name it \"marx-logo.png\".\n\nThis image will be displayed on the checkout page next to the payment method.\n\nRecommended dimensions: 100px × 40px\nFormat: PNG with transparent background");
            fclose($readme_file);
        }
    }
    
    // Add version to options
    update_option('marx_ipg_version', MARX_IPG_VERSION);
    
    // Flush rewrite rules
    flush_rewrite_rules();
}

/**
 * Run update tasks
 */
function marx_ipg_update() {
    $current_version = get_option('marx_ipg_version', '0.0.0');
    
    if (version_compare($current_version, MARX_IPG_VERSION, '<')) {
        // Run update tasks here
        
        // Update version
        update_option('marx_ipg_version', MARX_IPG_VERSION);
    }
}
