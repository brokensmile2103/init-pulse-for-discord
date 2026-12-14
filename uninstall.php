<?php
/**
 * Uninstall – Init Pulse for Discord
 *
 * Permanently remove plugin data from the database:
 * - Plugin options (settings page)
 * - Term meta (Discord Role IDs)
 * - Post meta (Hot Post Milestones tracking, per-post opt-out, WooCommerce stock flags)
 * - Comment meta (WooCommerce review notification flags)
 * - Scheduled background deliveries (WooCommerce via Action Scheduler, Admin Alerts via WP-Cron)
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * 1. Delete plugin options (settings page values)
 */
$init_pulse_options = array(
    'init_plugin_suite_pulse_for_discord_enable',
    'init_plugin_suite_pulse_for_discord_post_types',
    'init_plugin_suite_pulse_for_discord_webhook_url',
    'init_plugin_suite_pulse_for_discord_username',
    'init_plugin_suite_pulse_for_discord_avatar',
    'init_plugin_suite_pulse_for_discord_notify_new_post',
    'init_plugin_suite_pulse_for_discord_notify_post_update',
    'init_plugin_suite_pulse_for_discord_include_featured',
    'init_plugin_suite_pulse_for_discord_image_size',
    'init_plugin_suite_pulse_for_discord_enable_rich_embed',
    'init_plugin_suite_pulse_for_discord_embed_color',
    'init_plugin_suite_pulse_for_discord_message_template_post',
    'init_plugin_suite_pulse_for_discord_timeout',
    'init_plugin_suite_pulse_for_discord_retry',
    'init_plugin_suite_pulse_for_discord_log',
    'init_plugin_suite_pulse_for_discord_notify_milestone',
    'init_plugin_suite_pulse_for_discord_milestone_thresholds',
    'init_plugin_suite_pulse_for_discord_message_template_milestone',
);

// WooCommerce section options (v1.6+).
$init_pulse_wc_keys = array(
    'enable', 'webhook_url', 'username', 'avatar', 'embed_color', 'role_id',
    'notify_new_order', 'min_order_total', 'high_value_total', 'high_value_role_id',
    'notify_status_change', 'statuses', 'notify_refund', 'notify_low_stock',
    'notify_out_of_stock', 'notify_back_in_stock', 'notify_review', 'mask_customer',
    'product_details', 'route_products', 'background', 'template_order',
    'template_status', 'template_refund', 'template_stock', 'template_review',
);

foreach ( $init_pulse_wc_keys as $init_pulse_wc_key ) {
    $init_pulse_options[] = 'init_plugin_suite_pulse_for_discord_wc_' . $init_pulse_wc_key;
}

// Admin Alerts options (v1.8+).
$init_pulse_admin_keys = array(
    'enable', 'webhook_url', 'username', 'avatar', 'embed_color', 'role_id',
    'events', 'background',
);

foreach ( $init_pulse_admin_keys as $init_pulse_admin_key ) {
    $init_pulse_options[] = 'init_plugin_suite_pulse_for_discord_admin_' . $init_pulse_admin_key;
}

foreach ( $init_pulse_options as $init_pulse_option ) {
    delete_option( $init_pulse_option );
    delete_site_option( $init_pulse_option ); // For multisite
}

/**
 * 2. Remove taxonomy term meta (Discord Role IDs)
 * Using delete_metadata() avoids direct SQL queries (passes WP Plugin Check)
 */
$init_pulse_meta_keys = array(
    'init_plugin_suite_pulse_for_discord_role_id',
    'init_plugin_suite_pulse_for_discord_all_role_id',
    'init_plugin_suite_pulse_for_discord_term_webhook_url',
    'init_plugin_suite_pulse_for_discord_term_username',
    'init_plugin_suite_pulse_for_discord_term_avatar',
    'init_plugin_suite_pulse_for_discord_term_webhook_exclusive',
);

foreach ( $init_pulse_meta_keys as $init_pulse_key ) {
    delete_metadata( 'term', 0, $init_pulse_key, '', true );
}

/**
 * 3. Remove post meta (Hot Post Milestones tracking — which milestones were
 * already notified per post, from the Init View Count cross-plugin feature)
 */
delete_metadata( 'post', 0, '_init_pulse_notified_milestones', '', true );
delete_metadata( 'post', 0, '_init_plugin_suite_pulse_for_discord_skip', '', true );

/**
 * 4. WooCommerce integration (v1.6+): product stock flags, review flags,
 * pending background deliveries. The tiny per-order "new order sent" flag
 * is removed here for classic order storage; with HPOS it lives in
 * WooCommerce's own order meta table and is cleaned up with the order.
 */
delete_metadata( 'post', 0, '_init_pulse_wc_out_of_stock', '', true );
delete_metadata( 'post', 0, '_init_pulse_wc_new_order_sent', '', true );
delete_metadata( 'comment', 0, '_init_pulse_wc_review_sent', '', true );

// Pending Admin Alerts queued in WP-Cron (any arguments).
wp_unschedule_hook( 'init_plugin_suite_pulse_for_discord_admin_async' );

if ( function_exists( 'as_unschedule_all_actions' ) ) {
    as_unschedule_all_actions( 'init_plugin_suite_pulse_for_discord_wc_async' );
}
