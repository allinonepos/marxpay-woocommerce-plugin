<?php
/**
 * Marx IPG WooCommerce Plugin Uninstall
 *
 * Uninstalling the plugin deletes options and custom post types.
 */

// Exit if accessed directly
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete options
delete_option('marx_ipg_version');

// Clear any cached data that has been removed
wp_cache_flush();
