<?php
/**
 * Plugin Name: Init Pulse For Discord
 * Plugin URI: https://inithtml.com/plugin/init-pulse-for-discord/
 * Description: Send notifications to Discord via webhooks. Custom post types, rich embeds, per-category/tag webhooks, per-post opt-out, test messages, delivery log, hot-post milestone alerts, admin alerts (comments, sign-ups, passwords, updates, fatal errors), and WooCommerce store events (orders, refunds, stock, reviews).
 * Version: 1.8
 * Author: Init HTML
 * Author URI: https://inithtml.com/
 * Text Domain: init-pulse-for-discord
 * Domain Path: /languages
 * Requires at least: 5.5
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined('ABSPATH') || exit;

// ===== CONSTANTS ===== //
define( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_VERSION',      '1.8' );
define( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_SLUG',         'init-pulse-for-discord' );
define( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_OPTION',       'init_plugin_suite_pulse_for_discord_settings' );

define( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_URL',           plugin_dir_url( __FILE__ ) );
define( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_PATH',          plugin_dir_path( __FILE__ ) );
define( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_INCLUDES_PATH', INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_PATH . 'includes/' );

// ===== INCLUDE ===== //
require_once INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_INCLUDES_PATH . 'delivery-log.php';
require_once INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_INCLUDES_PATH . 'webhook-dispatcher.php';
require_once INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_INCLUDES_PATH . 'skip-notification.php';
require_once INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_INCLUDES_PATH . 'milestone-notify.php';
require_once INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_INCLUDES_PATH . 'woocommerce.php';
require_once INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_INCLUDES_PATH . 'admin-alerts.php';
require_once INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_INCLUDES_PATH . 'settings-page.php';
require_once INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_INCLUDES_PATH . 'taxonomy-discord-roles.php';
require_once INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_INCLUDES_PATH . 'ajax-test.php';

// ==========================
// WooCommerce feature compatibility
// ==========================

// Declare compatibility with High-Performance Order Storage (orders are only
// read through the WC_Order CRUD API) and the Cart/Checkout blocks (no
// checkout UI is touched). No-op when WooCommerce is not active.
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
    }
} );

// ==========================
// Settings link
// ==========================

add_filter(
    'plugin_action_links_' . plugin_basename(__FILE__),
    'init_plugin_suite_pulse_for_discord_add_settings_link'
);

// Add a "Settings" link to the plugin row in the Plugins admin screen
function init_plugin_suite_pulse_for_discord_add_settings_link($links) {
    $settings_link = '<a href="' . admin_url('options-general.php?page=' . INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_SLUG) . '">' . __('Settings', 'init-pulse-for-discord') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}
