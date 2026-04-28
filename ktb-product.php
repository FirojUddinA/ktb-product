<?php
/**
 * Plugin Name:       KTB Product
 * Plugin URI:        https://devmentor.com/ktb-product
 * Description:       Manages custom post type 'products', taxonomy 'manufacturers', shortcodes, AJAX loading and manufacturer/product display functionality.
 * Version:           1.1.5
 * Author:            Devmentor
 * Author URI:        https://devmentor.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ktb-product
 * Domain Path:       /languages
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define constants
define('KTB_PRODUCT_VERSION', '1.1.5');
define('KTB_PRODUCT_DIR', plugin_dir_path(__FILE__));
define('KTB_PRODUCT_URI', plugin_dir_url(__FILE__));
define('KTB_PRODUCT_TEXT_DOMAIN', 'ktb-product');

// Include autoloader
require_once KTB_PRODUCT_DIR . 'inc/helpers/autoloader.php';

// Initialize the plugin
function ktb_product_init() {
    \KTB_PRODUCT\Inc\KTB_Product::get_instance();
    // add_filter( 'trp_force_search', '__return_true' );
}
ktb_product_init();

// Optional: activation hook (e.g. flush rewrite rules)
register_activation_hook(__FILE__, 'ktb_product_activate');
function ktb_product_activate() {
    // Flush rewrite rules so custom post types & taxonomies are recognized
    flush_rewrite_rules();
}
