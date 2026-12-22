<?php 
/**
 * Plugin Name: Shiptimize for WooCommerce
 * Description: Shiptimize for WooCommerce  
 * Version: 5.0.2
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Author: Shiptimize
 * Author URI: https://shiptimize.me
 * Text Domain: shiptimize-for-woocommerce
 * Domain Path: /languages/
 * @package shiptimize
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly.
}

/**
 * There's nothing for us to do in cron tasks 
 */
if ( wp_doing_cron() )
{
 return;
}

/*
 * Bail if another copy of this plugin is already loaded. Both copies declare the global
 * shiptimize_is_marketplace() function and the WooShiptimize class, so loading a second
 * copy would trigger a fatal "Cannot redeclare" error.
 */
if ( function_exists( 'shiptimize_is_marketplace' ) || class_exists( 'WooShiptimize', false ) ) {
    add_action(
        'admin_notices',
        function () {
            echo '<div class="notice notice-error"><p>';
            echo esc_html__( 'Shiptimize for WooCommerce: another copy of the plugin is already active. Please deactivate and delete the older copy — only one copy can run at a time.', 'shiptimize-for-woocommerce' );
            echo '</p></div>';
        }
    );
    return;
}

define( 'SHIPTIMIZE_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'SHIPTIMIZE_PLUGIN_FILE',  __FILE__ );
define( 'SHIPTIMIZE_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'SHIPTIMIZE_LOGO', SHIPTIMIZE_PLUGIN_URL . 'assets/images/logo.svg' );
define( 'SHIPTIMIZE_CHECKOUT_LOGO', SHIPTIMIZE_PLUGIN_URL . 'assets/images/logo-checkout.svg' );

require_once(SHIPTIMIZE_PLUGIN_PATH . '/constants.php'); 
require_once(SHIPTIMIZE_PLUGIN_PATH . 'includes/class-woo-shiptimize.php');

add_action(
    'before_woocommerce_init',
    function() {
        // Check if the FeaturesUtil class exists in the \Automattic\WooCommerce\Utilities namespace.
        if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
            // Declare compatibility with custom order tables using the FeaturesUtil class.
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        }
    }
);

/**
 * Marketplace have special needs, vendors have their own keys and the owner of the site might not
 * have a contract with shiptimize
 * @return true if a marketplace we integrate with is installed
 */
if ( ! function_exists( 'shiptimize_is_marketplace' ) ) {
  function shiptimize_is_marketplace() {
    global $shiptimize_wcfm, $shiptimize_dokan;

    return isset($shiptimize_wcfm) || isset($shiptimize_dokan);
  }
}

add_filter(
    'plugin_action_links_' . plugin_basename(SHIPTIMIZE_PLUGIN_FILE),
    'shiptimize_add_settings_link'
);

if ( ! function_exists( 'shiptimize_add_settings_link' ) ) {
    function shiptimize_add_settings_link($links) {
        $settings_link = '<a href="' . admin_url('options-general.php?page=shiptimize-settings') . '">Settings</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
}


$shiptimize = WooShiptimize::instance(); 
$shiptimize->bootstrap(); 

