<?php
/**
 * WooCommerce Integration
 *
 * Optional, self-contained module that sends store events to a dedicated
 * Discord webhook (falls back to the global one when left blank):
 * - New orders (with minimum total filter and a "high-value order" highlight).
 * - Order status changes (statuses chosen by the admin).
 * - Refunds (full and partial).
 * - Stock alerts: low stock, out of stock, back in stock.
 * - New approved product reviews.
 *
 * It also enriches the regular publish/update notifications of products
 * (price, SKU and stock placeholders + embed fields), can route product
 * notifications to the WooCommerce webhook, and adds Discord Role ID /
 * per-term webhook fields to Product categories and Product tags.
 *
 * SOFT dependency only: nothing here runs unless WooCommerce is active, and
 * every hook is registered on 'plugins_loaded' (priority 20), so plugin load
 * order never matters. When WooCommerce is missing, the settings section is
 * shown dimmed and disabled, and its saved values are left untouched.
 *
 * Store events are sent in the background through Action Scheduler (bundled
 * with WooCommerce) by default, so checkout is never slowed down by Discord.
 *
 * @package Init_Pulse_For_Discord
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_PREFIX' ) ) {
	define( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_PREFIX', 'init_plugin_suite_pulse_for_discord_wc_' );
}

// Order meta: set once a "new order" notification has been queued for an order.
if ( ! defined( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_ORDER_META' ) ) {
	define( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_ORDER_META', '_init_pulse_wc_new_order_sent' );
}

// Product meta: set while a product is known to be out of stock (enables "back in stock").
if ( ! defined( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_OOS_META' ) ) {
	define( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_OOS_META', '_init_pulse_wc_out_of_stock' );
}

// Comment meta: set once a product review has been notified.
if ( ! defined( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_REVIEW_META' ) ) {
	define( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_REVIEW_META', '_init_pulse_wc_review_sent' );
}

// Action Scheduler hook / group used for background delivery.
if ( ! defined( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_ASYNC_HOOK' ) ) {
	define( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_ASYNC_HOOK', 'init_plugin_suite_pulse_for_discord_wc_async' );
}

// ==========================================================
// Helpers
// ==========================================================

/**
 * Whether WooCommerce is active.
 *
 * @return bool
 */
function init_plugin_suite_pulse_for_discord_wc_active() {
	return class_exists( 'WooCommerce' );
}

/**
 * Default value of every WooCommerce setting (option name without prefix => default).
 *
 * @return array
 */
function init_plugin_suite_pulse_for_discord_wc_defaults() {
	return array(
		'enable'               => '0',
		'webhook_url'          => '',
		'username'             => '',
		'avatar'               => '',
		'embed_color'          => '#7F54B3',
		'role_id'              => '',
		'notify_new_order'     => '1',
		'min_order_total'      => '0',
		'high_value_total'     => '0',
		'high_value_role_id'   => '',
		'notify_status_change' => '0',
		'statuses'             => array( 'completed', 'cancelled', 'failed' ),
		'notify_refund'        => '1',
		'notify_low_stock'     => '1',
		'notify_out_of_stock'  => '1',
		'notify_back_in_stock' => '0',
		'notify_review'        => '1',
		'mask_customer'        => '1',
		'product_details'      => '1',
		'route_products'       => '0',
		'background'           => '1',
		'template_order'       => "🛒 **{order_total}** · {item_count} item(s) · {payment_method}\n{items}\n👤 {customer_name} — {billing_city}, {billing_country}",
		'template_status'      => 'Order **#{order_number}** moved from {old_status} to **{status}** — {order_total}',
		'template_refund'      => "↩️ **{refund_amount}** refunded on order #{order_number} (total {order_total})\nReason: {refund_reason}",
		'template_stock'       => '📦 {product_link} — **{stock_label}** (stock: {stock_quantity})',
		'template_review'      => "{rating_stars} on {product_link}\n> {review_excerpt}\n— {reviewer_name}{verified}",
	);
}

/**
 * Read one WooCommerce setting, falling back to its default.
 *
 * @param string $key Setting key without prefix.
 * @return mixed
 */
function init_plugin_suite_pulse_for_discord_wc_get( $key ) {
	$defaults = init_plugin_suite_pulse_for_discord_wc_defaults();
	$default  = isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';

	return get_option( INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_PREFIX . $key, $default );
}

/**
 * Whether a WooCommerce checkbox setting is on.
 *
 * @param string $key Setting key without prefix.
 * @return bool
 */
function init_plugin_suite_pulse_for_discord_wc_is_on( $key ) {
	return '1' === (string) init_plugin_suite_pulse_for_discord_wc_get( $key );
}

/**
 * Whether WooCommerce notifications can run at all: WooCommerce active, the
 * plugin's master switch on, and the WooCommerce section enabled.
 *
 * @return bool
 */
function init_plugin_suite_pulse_for_discord_wc_enabled() {
	return init_plugin_suite_pulse_for_discord_wc_active()
		&& '1' === get_option( 'init_plugin_suite_pulse_for_discord_enable', '0' )
		&& init_plugin_suite_pulse_for_discord_wc_is_on( 'enable' );
}

/**
 * Order statuses that count as a "new order" (paid, or awaiting manual payment).
 *
 * @return string[] Status slugs without the "wc-" prefix.
 */
function init_plugin_suite_pulse_for_discord_wc_new_order_statuses() {
	/**
	 * Filter the order statuses that trigger the "new order" notification.
	 *
	 * @param string[] $statuses Status slugs without the "wc-" prefix.
	 */
	return (array) apply_filters( 'init_plugin_suite_pulse_for_discord_wc_new_order_statuses', array( 'processing', 'on-hold', 'completed' ) );
}

/**
 * Order statuses available in the settings UI (slug without "wc-" => label).
 *
 * @return array
 */
function init_plugin_suite_pulse_for_discord_wc_order_statuses() {
	if ( function_exists( 'wc_get_order_statuses' ) ) {
		$statuses = array();
		foreach ( wc_get_order_statuses() as $slug => $label ) {
			$statuses[ preg_replace( '/^wc-/', '', $slug ) ] = $label;
		}
		unset( $statuses['checkout-draft'] );
		return $statuses;
	}

	// WooCommerce inactive: static list, only used to render the dimmed preview.
	return array(
		'pending'    => __( 'Pending payment', 'init-pulse-for-discord' ),
		'processing' => __( 'Processing', 'init-pulse-for-discord' ),
		'on-hold'    => __( 'On hold', 'init-pulse-for-discord' ),
		'completed'  => __( 'Completed', 'init-pulse-for-discord' ),
		'cancelled'  => __( 'Cancelled', 'init-pulse-for-discord' ),
		'refunded'   => __( 'Refunded', 'init-pulse-for-discord' ),
		'failed'     => __( 'Failed', 'init-pulse-for-discord' ),
	);
}

/**
 * Format an amount as plain text (no HTML) in the store or order currency.
 *
 * @param float  $amount   Amount.
 * @param string $currency Optional currency code.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_wc_price( $amount, $currency = '' ) {
	$args = $currency ? array( 'currency' => $currency ) : array();
	$html = wc_price( (float) $amount, $args );

	return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
}

/**
 * Keep only the digits of a Discord role ID.
 *
 * @param string $value Raw value.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_wc_clean_role( $value ) {
	return preg_replace( '/\D+/', '', (string) $value );
}

/**
 * Convert a "#RRGGBB" color to the integer Discord expects.
 *
 * @param string $hex Hex color.
 * @return int
 */
function init_plugin_suite_pulse_for_discord_wc_color( $hex ) {
	$hex = sanitize_hex_color( (string) $hex );
	return hexdec( ltrim( $hex ? $hex : '#7F54B3', '#' ) );
}

/**
 * Display name for a customer, masked ("John D.") unless disabled in settings.
 *
 * @param WC_Order $order Order.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_wc_customer_name( $order ) {
	$first = trim( (string) $order->get_billing_first_name() );
	$last  = trim( (string) $order->get_billing_last_name() );

	if ( '' === $first && '' === $last ) {
		$first = trim( (string) $order->get_shipping_first_name() );
		$last  = trim( (string) $order->get_shipping_last_name() );
	}

	if ( '' === $first && '' === $last ) {
		return __( 'Guest', 'init-pulse-for-discord' );
	}

	if ( init_plugin_suite_pulse_for_discord_wc_is_on( 'mask_customer' ) && '' !== $last ) {
		$last = mb_strtoupper( mb_substr( $last, 0, 1 ) ) . '.';
	}

	return trim( $first . ' ' . $last );
}

/**
 * Bullet list of order line items ("• 2 × Product"), capped at 10 lines.
 *
 * @param WC_Order $order Order.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_wc_items_list( $order ) {
	$lines = array();
	$items = $order->get_items();
	$max   = 10;

	foreach ( $items as $item ) {
		if ( count( $lines ) >= $max ) {
			break;
		}
		$lines[] = sprintf( '• %d × %s', (int) $item->get_quantity(), $item->get_name() );
	}

	$more = count( $items ) - $max;
	if ( $more > 0 ) {
		/* translators: %d: number of additional order items not listed. */
		$lines[] = sprintf( __( '• …and %d more', 'init-pulse-for-discord' ), $more );
	}

	return implode( "\n", $lines );
}

/**
 * Placeholders available for order-based templates.
 *
 * @param WC_Order $order Order.
 * @param array    $extra Extra event data (from/to statuses, refund ID).
 * @return array
 */
function init_plugin_suite_pulse_for_discord_wc_order_placeholders( $order, $extra = array() ) {
	$currency  = $order->get_currency();
	$countries = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
	$country   = (string) $order->get_billing_country();
	$created   = $order->get_date_created();
	$coupons   = method_exists( $order, 'get_coupon_codes' ) ? $order->get_coupon_codes() : array();
	$status    = isset( $extra['to'] ) ? $extra['to'] : $order->get_status();

	$placeholders = array(
		'{order_number}'    => $order->get_order_number(),
		'{order_id}'        => (string) $order->get_id(),
		'{order_total}'     => init_plugin_suite_pulse_for_discord_wc_price( $order->get_total(), $currency ),
		'{item_count}'      => (string) $order->get_item_count(),
		'{items}'           => init_plugin_suite_pulse_for_discord_wc_items_list( $order ),
		'{payment_method}'  => $order->get_payment_method_title() ? $order->get_payment_method_title() : '—',
		'{shipping_method}' => $order->get_shipping_method() ? $order->get_shipping_method() : '—',
		'{status}'          => wc_get_order_status_name( $status ),
		'{old_status}'      => isset( $extra['from'] ) && '' !== $extra['from'] ? wc_get_order_status_name( $extra['from'] ) : '—',
		'{customer_name}'   => init_plugin_suite_pulse_for_discord_wc_customer_name( $order ),
		'{billing_city}'    => $order->get_billing_city() ? $order->get_billing_city() : '—',
		'{billing_country}' => isset( $countries[ $country ] ) ? $countries[ $country ] : ( $country ? $country : '—' ),
		'{coupons}'         => $coupons ? implode( ', ', $coupons ) : '—',
		'{order_date}'      => $created ? wc_format_datetime( $created ) : '',
		'{order_url}'       => $order->get_edit_order_url(),
		'{site_name}'       => get_bloginfo( 'name' ),
		'{refund_amount}'   => '',
		'{refund_reason}'   => '—',
	);

	if ( ! empty( $extra['refund_id'] ) ) {
		$refund = wc_get_order( (int) $extra['refund_id'] );
		if ( $refund ) {
			$placeholders['{refund_amount}'] = init_plugin_suite_pulse_for_discord_wc_price( $refund->get_amount(), $currency );
			$placeholders['{refund_reason}'] = $refund->get_reason() ? $refund->get_reason() : '—';
		}
	}

	/**
	 * Filter the placeholders available to WooCommerce order templates.
	 *
	 * @param array    $placeholders Placeholder => value.
	 * @param WC_Order $order        Order.
	 * @param array    $extra        Extra event data.
	 */
	return apply_filters( 'init_plugin_suite_pulse_for_discord_wc_order_placeholders', $placeholders, $order, $extra );
}

/**
 * Price text for a product: a range for variable products, otherwise the active price.
 *
 * @param WC_Product $product Product.
 * @param string     $which   'active' or 'regular'.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_wc_product_price( $product, $which = 'active' ) {
	if ( $product->is_type( 'variable' ) ) {
		$min = 'regular' === $which ? $product->get_variation_regular_price( 'min' ) : $product->get_variation_price( 'min' );
		$max = 'regular' === $which ? $product->get_variation_regular_price( 'max' ) : $product->get_variation_price( 'max' );

		if ( '' === (string) $min ) {
			return '—';
		}
		if ( (float) $min === (float) $max ) {
			return init_plugin_suite_pulse_for_discord_wc_price( $min );
		}
		return init_plugin_suite_pulse_for_discord_wc_price( $min ) . ' – ' . init_plugin_suite_pulse_for_discord_wc_price( $max );
	}

	$price = 'regular' === $which ? $product->get_regular_price() : $product->get_price();

	return '' === (string) $price ? '—' : init_plugin_suite_pulse_for_discord_wc_price( $price );
}

/**
 * Human-readable stock status of a product.
 *
 * @param WC_Product $product Product.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_wc_stock_status_label( $product ) {
	$status  = $product->get_stock_status();
	$options = function_exists( 'wc_get_product_stock_status_options' ) ? wc_get_product_stock_status_options() : array();

	return isset( $options[ $status ] ) ? $options[ $status ] : $status;
}

/**
 * Stock quantity text ("—" when stock is not managed).
 *
 * @param WC_Product $product Product.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_wc_stock_quantity( $product ) {
	if ( ! $product->managing_stock() ) {
		return '—';
	}
	return wc_stock_amount( $product->get_stock_quantity() ) . '';
}

/**
 * Placeholders shared by product-based templates (stock alerts, reviews).
 *
 * @param WC_Product $product Product (simple, variable or variation).
 * @return array
 */
function init_plugin_suite_pulse_for_discord_wc_product_placeholders( $product ) {
	$url  = $product->get_permalink();
	$name = $product->get_name();

	return array(
		'{product_name}'   => $name,
		'{product_link}'   => sprintf( '[%s](%s)', $name, $url ),
		'{product_url}'    => $url,
		'{sku}'            => $product->get_sku() ? $product->get_sku() : '—',
		'{price}'          => init_plugin_suite_pulse_for_discord_wc_product_price( $product ),
		'{stock_status}'   => init_plugin_suite_pulse_for_discord_wc_stock_status_label( $product ),
		'{stock_quantity}' => init_plugin_suite_pulse_for_discord_wc_stock_quantity( $product ),
		'{site_name}'      => get_bloginfo( 'name' ),
	);
}

/**
 * Admin edit URL of a product (the parent product for variations).
 *
 * @param WC_Product $product Product.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_wc_product_edit_url( $product ) {
	$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
	return admin_url( 'post.php?post=' . absint( $id ) . '&action=edit' );
}

/**
 * Whether a product (or the parent of a variation) is published.
 *
 * @param WC_Product $product Product.
 * @return bool
 */
function init_plugin_suite_pulse_for_discord_wc_product_is_public( $product ) {
	$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
	return 'publish' === get_post_status( $id );
}

// ==========================================================
// Settings
// ==========================================================

/**
 * Sanitize a checkbox value.
 *
 * @param mixed $value Raw value.
 * @return string '1' or '0'.
 */
function init_plugin_suite_pulse_for_discord_wc_sanitize_bool( $value ) {
	return ( isset( $value ) && '1' === $value ) ? '1' : '0';
}

/**
 * Sanitize a money amount (store decimal separator aware). Never negative.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_wc_sanitize_amount( $value ) {
	$value = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( sanitize_text_field( (string) $value ) ) : (float) $value;
	$value = (float) $value;

	return (string) ( $value > 0 ? $value : 0 );
}

/**
 * Sanitize the WooCommerce embed color.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_wc_sanitize_color( $value ) {
	$color = sanitize_hex_color( (string) $value );
	return $color ? $color : '#7F54B3';
}

/**
 * Sanitize the selected order statuses.
 *
 * @param mixed $value Raw value.
 * @return string[]
 */
function init_plugin_suite_pulse_for_discord_wc_sanitize_statuses( $value ) {
	if ( ! is_array( $value ) ) {
		return array();
	}

	$valid = array_keys( init_plugin_suite_pulse_for_discord_wc_order_statuses() );
	$clean = array();

	foreach ( $value as $status ) {
		$status = sanitize_key( $status );
		if ( in_array( $status, $valid, true ) ) {
			$clean[] = $status;
		}
	}

	return array_values( array_unique( $clean ) );
}

/**
 * Register the WooCommerce settings — ONLY while WooCommerce is active.
 *
 * Note: options.php overwrites every registered option of the group on save, so
 * keeping these unregistered while WooCommerce is missing (and the fields are
 * rendered disabled) is what preserves their saved values untouched.
 */
function init_plugin_suite_pulse_for_discord_wc_register_settings() {
	if ( ! init_plugin_suite_pulse_for_discord_wc_active() ) {
		return;
	}

	$group  = INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_OPTION;
	$prefix = INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_PREFIX;

	$callbacks = array(
		'enable'               => 'init_plugin_suite_pulse_for_discord_wc_sanitize_bool',
		'webhook_url'          => 'esc_url_raw',
		'username'             => 'sanitize_text_field',
		'avatar'               => 'esc_url_raw',
		'embed_color'          => 'init_plugin_suite_pulse_for_discord_wc_sanitize_color',
		'role_id'              => 'init_plugin_suite_pulse_for_discord_wc_clean_role',
		'notify_new_order'     => 'init_plugin_suite_pulse_for_discord_wc_sanitize_bool',
		'min_order_total'      => 'init_plugin_suite_pulse_for_discord_wc_sanitize_amount',
		'high_value_total'     => 'init_plugin_suite_pulse_for_discord_wc_sanitize_amount',
		'high_value_role_id'   => 'init_plugin_suite_pulse_for_discord_wc_clean_role',
		'notify_status_change' => 'init_plugin_suite_pulse_for_discord_wc_sanitize_bool',
		'statuses'             => 'init_plugin_suite_pulse_for_discord_wc_sanitize_statuses',
		'notify_refund'        => 'init_plugin_suite_pulse_for_discord_wc_sanitize_bool',
		'notify_low_stock'     => 'init_plugin_suite_pulse_for_discord_wc_sanitize_bool',
		'notify_out_of_stock'  => 'init_plugin_suite_pulse_for_discord_wc_sanitize_bool',
		'notify_back_in_stock' => 'init_plugin_suite_pulse_for_discord_wc_sanitize_bool',
		'notify_review'        => 'init_plugin_suite_pulse_for_discord_wc_sanitize_bool',
		'mask_customer'        => 'init_plugin_suite_pulse_for_discord_wc_sanitize_bool',
		'product_details'      => 'init_plugin_suite_pulse_for_discord_wc_sanitize_bool',
		'route_products'       => 'init_plugin_suite_pulse_for_discord_wc_sanitize_bool',
		'background'           => 'init_plugin_suite_pulse_for_discord_wc_sanitize_bool',
		'template_order'       => 'sanitize_textarea_field',
		'template_status'      => 'sanitize_textarea_field',
		'template_refund'      => 'sanitize_textarea_field',
		'template_stock'       => 'sanitize_textarea_field',
		'template_review'      => 'sanitize_textarea_field',
	);

	$defaults = init_plugin_suite_pulse_for_discord_wc_defaults();

	foreach ( $callbacks as $key => $callback ) {
		$args = array(
			'sanitize_callback' => $callback,
			'default'           => $defaults[ $key ],
		);
		if ( 'statuses' === $key ) {
			$args['type'] = 'array';
		}
		register_setting( $group, $prefix . $key, $args );
	}
}
add_action( 'admin_init', 'init_plugin_suite_pulse_for_discord_wc_register_settings' );

/**
 * Print the "disabled" attribute when WooCommerce is inactive.
 *
 * @param bool $active Whether WooCommerce is active.
 */
function init_plugin_suite_pulse_for_discord_wc_disabled_attr( $active ) {
	disabled( ! $active );
}

/**
 * Render one checkbox row cell content.
 *
 * @param string $key    Setting key without prefix.
 * @param string $label  Checkbox label.
 * @param bool   $active Whether WooCommerce is active.
 */
function init_plugin_suite_pulse_for_discord_wc_checkbox( $key, $label, $active ) {
	$name = INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_PREFIX . $key;
	?>
	<label style="display:block;margin-bottom:6px;">
		<input type="checkbox"
			name="<?php echo esc_attr( $name ); ?>"
			id="<?php echo esc_attr( $name ); ?>"
			value="1" <?php checked( init_plugin_suite_pulse_for_discord_wc_get( $key ), '1' ); ?>
			<?php init_plugin_suite_pulse_for_discord_wc_disabled_attr( $active ); ?>>
		<?php echo esc_html( $label ); ?>
	</label>
	<?php
}

/**
 * Render one template textarea row.
 *
 * @param string $key          Setting key without prefix.
 * @param string $label        Row label.
 * @param string $placeholders HTML-free list of placeholders shown below the field.
 * @param bool   $active       Whether WooCommerce is active.
 * @param string $row_attrs    Already-escaped row attributes.
 */
function init_plugin_suite_pulse_for_discord_wc_template_row( $key, $label, $placeholders, $active, $row_attrs ) {
	$name = INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_PREFIX . $key;
	?>
	<tr <?php echo $row_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller. ?>>
		<th scope="row"><label for="<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label></th>
		<td>
			<textarea name="<?php echo esc_attr( $name ); ?>"
				id="<?php echo esc_attr( $name ); ?>"
				class="large-text code" rows="4"
				<?php init_plugin_suite_pulse_for_discord_wc_disabled_attr( $active ); ?>><?php echo esc_textarea( init_plugin_suite_pulse_for_discord_wc_get( $key ) ); ?></textarea>
			<p class="description"><code><?php echo esc_html( $placeholders ); ?></code></p>
		</td>
	</tr>
	<?php
}

/**
 * Render the WooCommerce rows inside the main settings table (called from
 * includes/settings-page.php). Dimmed (opacity 0.5) and disabled while
 * WooCommerce is not active.
 */
function init_plugin_suite_pulse_for_discord_wc_render_settings_rows() {
	$active = init_plugin_suite_pulse_for_discord_wc_active();
	$prefix = INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_PREFIX;

	$row_attrs = $active
		? 'class="idh-dependent init-pulse-wc-row"'
		: 'class="idh-dependent init-pulse-wc-row init-pulse-wc-disabled" style="opacity:0.5;" aria-disabled="true"';

	$statuses       = init_plugin_suite_pulse_for_discord_wc_order_statuses();
	$saved_statuses = (array) init_plugin_suite_pulse_for_discord_wc_get( 'statuses' );
	$order_tags     = '{order_number} {order_id} {order_total} {item_count} {items} {payment_method} {shipping_method} {status} {old_status} {customer_name} {billing_city} {billing_country} {coupons} {order_date} {order_url} {site_name}';
	$product_tags   = '{product_name} {product_link} {product_url} {sku} {price} {stock_status} {stock_quantity} {site_name}';
	?>
	<tr class="idh-dependent init-pulse-wc-heading"><th colspan="2"><h2><?php esc_html_e( 'WooCommerce', 'init-pulse-for-discord' ); ?></h2></th></tr>

	<?php if ( ! $active ) : ?>
		<tr class="idh-dependent">
			<th colspan="2">
				<div class="notice notice-info inline" style="margin:0 0 12px;">
					<p>
						<?php
						$init_pulse_wc_notice = sprintf(
							/* translators: %s: link to the WooCommerce plugin page. */
							__( 'This section requires the %s plugin to be active on this site.', 'init-pulse-for-discord' ),
							'<a href="https://wordpress.org/plugins/woocommerce/" target="_blank" rel="noopener noreferrer">WooCommerce</a>'
						);
						echo wp_kses(
							$init_pulse_wc_notice,
							array(
								'a' => array(
									'href'   => true,
									'target' => true,
									'rel'    => true,
								),
							)
						);
						?>
						<?php esc_html_e( 'Its settings are disabled until then; any values saved earlier are kept as they are.', 'init-pulse-for-discord' ); ?>
					</p>
				</div>
			</th>
		</tr>
	<?php endif; ?>

	<tr <?php echo $row_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static, hardcoded attributes. ?>>
		<th scope="row"><label for="<?php echo esc_attr( $prefix . 'enable' ); ?>"><?php esc_html_e( 'Enable WooCommerce Notifications', 'init-pulse-for-discord' ); ?></label></th>
		<td>
			<?php init_plugin_suite_pulse_for_discord_wc_checkbox( 'enable', __( 'Send store events (orders, refunds, stock, reviews) to Discord.', 'init-pulse-for-discord' ), $active ); ?>
			<p class="description"><?php esc_html_e( 'Requires "Enable Discord Notifications" above to be on as well.', 'init-pulse-for-discord' ); ?></p>
		</td>
	</tr>

	<tr <?php echo $row_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static, hardcoded attributes. ?>>
		<th scope="row"><label for="<?php echo esc_attr( $prefix . 'webhook_url' ); ?>"><?php esc_html_e( 'WooCommerce Webhook URL', 'init-pulse-for-discord' ); ?></label></th>
		<td>
			<input type="url" class="regular-text ltr"
				name="<?php echo esc_attr( $prefix . 'webhook_url' ); ?>"
				id="<?php echo esc_attr( $prefix . 'webhook_url' ); ?>"
				value="<?php echo esc_attr( init_plugin_suite_pulse_for_discord_wc_get( 'webhook_url' ) ); ?>"
				placeholder="https://discord.com/api/webhooks/XXX/YYY"
				<?php init_plugin_suite_pulse_for_discord_wc_disabled_attr( $active ); ?> />
			<button type="button" class="button init-pulse-for-discord-test-btn"
				data-context="woocommerce"
				data-webhook="<?php echo esc_attr( $prefix . 'webhook_url' ); ?>,init_plugin_suite_pulse_for_discord_webhook_url"
				data-username="<?php echo esc_attr( $prefix . 'username' ); ?>,init_plugin_suite_pulse_for_discord_username"
				data-avatar="<?php echo esc_attr( $prefix . 'avatar' ); ?>,init_plugin_suite_pulse_for_discord_avatar"
				data-color="<?php echo esc_attr( $prefix . 'embed_color' ); ?>"
				data-result="init-pulse-for-discord-wc-test-result"
				<?php init_plugin_suite_pulse_for_discord_wc_disabled_attr( $active ); ?>>
				<?php esc_html_e( 'Send Test Message', 'init-pulse-for-discord' ); ?>
			</button>
			<p class="description"><?php esc_html_e( 'A dedicated channel for store events. Leave blank to use the global Discord Webhook URL.', 'init-pulse-for-discord' ); ?></p>
			<p><span id="init-pulse-for-discord-wc-test-result"></span></p>
		</td>
	</tr>

	<tr <?php echo $row_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static, hardcoded attributes. ?>>
		<th scope="row"><label for="<?php echo esc_attr( $prefix . 'username' ); ?>"><?php esc_html_e( 'Username & Avatar', 'init-pulse-for-discord' ); ?></label></th>
		<td>
			<input type="text" class="regular-text"
				name="<?php echo esc_attr( $prefix . 'username' ); ?>"
				id="<?php echo esc_attr( $prefix . 'username' ); ?>"
				value="<?php echo esc_attr( init_plugin_suite_pulse_for_discord_wc_get( 'username' ) ); ?>"
				placeholder="<?php esc_attr_e( 'e.g. Store Bot', 'init-pulse-for-discord' ); ?>"
				<?php init_plugin_suite_pulse_for_discord_wc_disabled_attr( $active ); ?> />
			<br>
			<input type="url" class="regular-text ltr" style="margin-top:6px;"
				name="<?php echo esc_attr( $prefix . 'avatar' ); ?>"
				id="<?php echo esc_attr( $prefix . 'avatar' ); ?>"
				aria-label="<?php esc_attr_e( 'Avatar URL', 'init-pulse-for-discord' ); ?>"
				value="<?php echo esc_attr( init_plugin_suite_pulse_for_discord_wc_get( 'avatar' ) ); ?>"
				placeholder="https://example.com/store-avatar.png"
				<?php init_plugin_suite_pulse_for_discord_wc_disabled_attr( $active ); ?> />
			<p class="description"><?php esc_html_e( 'Optional. Leave blank to use the global Default Username / Avatar URL.', 'init-pulse-for-discord' ); ?></p>
		</td>
	</tr>

	<tr <?php echo $row_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static, hardcoded attributes. ?>>
		<th scope="row"><label for="<?php echo esc_attr( $prefix . 'embed_color' ); ?>"><?php esc_html_e( 'Embed Color', 'init-pulse-for-discord' ); ?></label></th>
		<td>
			<input type="color"
				name="<?php echo esc_attr( $prefix . 'embed_color' ); ?>"
				id="<?php echo esc_attr( $prefix . 'embed_color' ); ?>"
				value="<?php echo esc_attr( init_plugin_suite_pulse_for_discord_wc_get( 'embed_color' ) ); ?>"
				<?php init_plugin_suite_pulse_for_discord_wc_disabled_attr( $active ); ?>>
			<p class="description"><?php esc_html_e( 'Used for new orders. Other events use their own colors (gold for high-value orders, red for cancellations and out of stock, green for completed orders and restocks…).', 'init-pulse-for-discord' ); ?></p>
		</td>
	</tr>

	<tr <?php echo $row_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static, hardcoded attributes. ?>>
		<th scope="row"><label for="<?php echo esc_attr( $prefix . 'role_id' ); ?>"><?php esc_html_e( 'Mention Role ID', 'init-pulse-for-discord' ); ?></label></th>
		<td>
			<input type="text" class="regular-text ltr"
				name="<?php echo esc_attr( $prefix . 'role_id' ); ?>"
				id="<?php echo esc_attr( $prefix . 'role_id' ); ?>"
				value="<?php echo esc_attr( init_plugin_suite_pulse_for_discord_wc_get( 'role_id' ) ); ?>"
				placeholder="123456789012345678"
				<?php init_plugin_suite_pulse_for_discord_wc_disabled_attr( $active ); ?> />
			<p class="description"><?php esc_html_e( 'Optional. Discord role mentioned on every WooCommerce notification (e.g. your shop team).', 'init-pulse-for-discord' ); ?></p>
		</td>
	</tr>

	<tr <?php echo $row_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static, hardcoded attributes. ?>>
		<th scope="row"><?php esc_html_e( 'Store Events', 'init-pulse-for-discord' ); ?></th>
		<td>
			<?php
			init_plugin_suite_pulse_for_discord_wc_checkbox( 'notify_new_order', __( 'New order (once it is paid or on hold)', 'init-pulse-for-discord' ), $active );
			init_plugin_suite_pulse_for_discord_wc_checkbox( 'notify_status_change', __( 'Order status changes (statuses below)', 'init-pulse-for-discord' ), $active );
			init_plugin_suite_pulse_for_discord_wc_checkbox( 'notify_refund', __( 'Refunds (full and partial)', 'init-pulse-for-discord' ), $active );
			init_plugin_suite_pulse_for_discord_wc_checkbox( 'notify_low_stock', __( 'Low stock', 'init-pulse-for-discord' ), $active );
			init_plugin_suite_pulse_for_discord_wc_checkbox( 'notify_out_of_stock', __( 'Out of stock', 'init-pulse-for-discord' ), $active );
			init_plugin_suite_pulse_for_discord_wc_checkbox( 'notify_back_in_stock', __( 'Back in stock', 'init-pulse-for-discord' ), $active );
			init_plugin_suite_pulse_for_discord_wc_checkbox( 'notify_review', __( 'New approved product review', 'init-pulse-for-discord' ), $active );
			?>
		</td>
	</tr>

	<tr <?php echo $row_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static, hardcoded attributes. ?>>
		<th scope="row"><?php esc_html_e( 'Notify These Statuses', 'init-pulse-for-discord' ); ?></th>
		<td>
			<?php foreach ( $statuses as $slug => $label ) : ?>
				<label style="display:inline-block;margin:0 14px 6px 0;">
					<input type="checkbox"
						name="<?php echo esc_attr( $prefix . 'statuses[]' ); ?>"
						value="<?php echo esc_attr( $slug ); ?>"
						<?php checked( in_array( $slug, $saved_statuses, true ) ); ?>
						<?php init_plugin_suite_pulse_for_discord_wc_disabled_attr( $active ); ?>>
					<?php echo esc_html( $label ); ?>
				</label>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Used by "Order status changes". A transition that already triggered the "New order" message is not sent twice.', 'init-pulse-for-discord' ); ?></p>
		</td>
	</tr>

	<tr <?php echo $row_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static, hardcoded attributes. ?>>
		<th scope="row"><label for="<?php echo esc_attr( $prefix . 'min_order_total' ); ?>"><?php esc_html_e( 'Order Thresholds', 'init-pulse-for-discord' ); ?></label></th>
		<td>
			<label style="display:block;margin-bottom:6px;">
				<?php esc_html_e( 'Only notify new orders with a total of at least', 'init-pulse-for-discord' ); ?>
				<input type="text" class="small-text ltr" inputmode="decimal"
					name="<?php echo esc_attr( $prefix . 'min_order_total' ); ?>"
					id="<?php echo esc_attr( $prefix . 'min_order_total' ); ?>"
					value="<?php echo esc_attr( init_plugin_suite_pulse_for_discord_wc_get( 'min_order_total' ) ); ?>"
					<?php init_plugin_suite_pulse_for_discord_wc_disabled_attr( $active ); ?>>
			</label>
			<label style="display:block;margin-bottom:6px;">
				<?php esc_html_e( 'Highlight as a high-value order from', 'init-pulse-for-discord' ); ?>
				<input type="text" class="small-text ltr" inputmode="decimal"
					name="<?php echo esc_attr( $prefix . 'high_value_total' ); ?>"
					id="<?php echo esc_attr( $prefix . 'high_value_total' ); ?>"
					value="<?php echo esc_attr( init_plugin_suite_pulse_for_discord_wc_get( 'high_value_total' ) ); ?>"
					<?php init_plugin_suite_pulse_for_discord_wc_disabled_attr( $active ); ?>>
				<?php esc_html_e( 'and mention role', 'init-pulse-for-discord' ); ?>
				<input type="text" class="regular-text ltr" style="max-width:220px;"
					name="<?php echo esc_attr( $prefix . 'high_value_role_id' ); ?>"
					id="<?php echo esc_attr( $prefix . 'high_value_role_id' ); ?>"
					value="<?php echo esc_attr( init_plugin_suite_pulse_for_discord_wc_get( 'high_value_role_id' ) ); ?>"
					placeholder="<?php esc_attr_e( 'Role ID (optional)', 'init-pulse-for-discord' ); ?>"
					<?php init_plugin_suite_pulse_for_discord_wc_disabled_attr( $active ); ?>>
			</label>
			<p class="description"><?php esc_html_e( 'Amounts in your store currency. Use 0 to disable either threshold.', 'init-pulse-for-discord' ); ?></p>
		</td>
	</tr>

	<tr <?php echo $row_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static, hardcoded attributes. ?>>
		<th scope="row"><?php esc_html_e( 'Products', 'init-pulse-for-discord' ); ?></th>
		<td>
			<?php
			init_plugin_suite_pulse_for_discord_wc_checkbox( 'product_details', __( 'Add price, stock and SKU to product publish/update embeds', 'init-pulse-for-discord' ), $active );
			init_plugin_suite_pulse_for_discord_wc_checkbox( 'route_products', __( 'Send product publish/update notifications to the WooCommerce webhook instead of the global one', 'init-pulse-for-discord' ), $active );
			?>
			<p class="description">
				<?php
				$init_pulse_wc_products_notice = sprintf(
					/* translators: 1: "Products" post type label, 2: Product categories admin screen link, 3: Product tags admin screen link. */
					__( 'Product publish/update notifications follow the "%1$s" post type checkbox above. Role IDs and dedicated webhooks can also be set per %2$s or %3$s.', 'init-pulse-for-discord' ),
					esc_html__( 'Product', 'init-pulse-for-discord' ),
					'<a href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=product_cat&post_type=product' ) ) . '">' . esc_html__( 'Product category', 'init-pulse-for-discord' ) . '</a>',
					'<a href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=product_tag&post_type=product' ) ) . '">' . esc_html__( 'Product tag', 'init-pulse-for-discord' ) . '</a>'
				);
				echo wp_kses( $init_pulse_wc_products_notice, array( 'a' => array( 'href' => true ) ) );
				?>
				<br>
				<?php esc_html_e( 'Extra placeholders for the product template:', 'init-pulse-for-discord' ); ?>
				<code>{price} {regular_price} {sale_price} {sku} {stock_status} {stock_quantity} {product_categories} {product_tags}</code>
			</p>
		</td>
	</tr>

	<tr <?php echo $row_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static, hardcoded attributes. ?>>
		<th scope="row"><?php esc_html_e( 'Privacy & Performance', 'init-pulse-for-discord' ); ?></th>
		<td>
			<?php
			init_plugin_suite_pulse_for_discord_wc_checkbox( 'mask_customer', __( 'Shorten customer last names (e.g. "John D.")', 'init-pulse-for-discord' ), $active );
			init_plugin_suite_pulse_for_discord_wc_checkbox( 'background', __( 'Send store events in the background (recommended)', 'init-pulse-for-discord' ), $active );
			?>
			<p class="description"><?php esc_html_e( 'Email addresses, phone numbers and street addresses are never sent to Discord. Background sending uses the Action Scheduler bundled with WooCommerce, so checkout is never slowed down.', 'init-pulse-for-discord' ); ?></p>
		</td>
	</tr>
	<?php
	init_plugin_suite_pulse_for_discord_wc_template_row( 'template_order', __( 'New Order Template', 'init-pulse-for-discord' ), $order_tags, $active, $row_attrs );
	init_plugin_suite_pulse_for_discord_wc_template_row( 'template_status', __( 'Status Change Template', 'init-pulse-for-discord' ), $order_tags, $active, $row_attrs );
	init_plugin_suite_pulse_for_discord_wc_template_row( 'template_refund', __( 'Refund Template', 'init-pulse-for-discord' ), $order_tags . ' {refund_amount} {refund_reason}', $active, $row_attrs );
	init_plugin_suite_pulse_for_discord_wc_template_row( 'template_stock', __( 'Stock Alert Template', 'init-pulse-for-discord' ), $product_tags . ' {stock_label} {edit_url}', $active, $row_attrs );
	init_plugin_suite_pulse_for_discord_wc_template_row( 'template_review', __( 'Review Template', 'init-pulse-for-discord' ), $product_tags . ' {rating} {rating_stars} {review_excerpt} {reviewer_name} {verified}', $active, $row_attrs );
}

// ==========================================================
// Event detection
// ==========================================================

/**
 * Queue a store event: in the background via Action Scheduler when enabled
 * and available, otherwise sent immediately.
 *
 * @param string $event     Event key.
 * @param int    $object_id Order, product or comment ID.
 * @param array  $extra     Extra scalar data.
 */
function init_plugin_suite_pulse_for_discord_wc_queue( $event, $object_id, $extra = array() ) {
	if ( init_plugin_suite_pulse_for_discord_wc_is_on( 'background' ) && function_exists( 'as_enqueue_async_action' ) ) {
		as_enqueue_async_action(
			INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_ASYNC_HOOK,
			array( (string) $event, (int) $object_id, (array) $extra ),
			INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_SLUG
		);
		return;
	}

	init_plugin_suite_pulse_for_discord_wc_send_event( $event, $object_id, $extra );
}

/**
 * Queue the "new order" notification once per order, if it qualifies.
 *
 * @param WC_Order $order Order.
 * @param string   $status Status the order is moving to (without "wc-").
 * @return bool Whether the notification was queued.
 */
function init_plugin_suite_pulse_for_discord_wc_maybe_new_order( $order, $status ) {
	if ( ! init_plugin_suite_pulse_for_discord_wc_is_on( 'notify_new_order' ) ) {
		return false;
	}

	if ( ! in_array( $status, init_plugin_suite_pulse_for_discord_wc_new_order_statuses(), true ) ) {
		return false;
	}

	if ( $order->get_meta( INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_ORDER_META ) ) {
		return false;
	}

	$min = (float) init_plugin_suite_pulse_for_discord_wc_get( 'min_order_total' );
	if ( $min > 0 && (float) $order->get_total() < $min ) {
		return false;
	}

	// Flag first (HPOS-safe meta API), so concurrent hooks never queue it twice.
	$order->update_meta_data( INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_ORDER_META, time() );
	$order->save_meta_data();

	init_plugin_suite_pulse_for_discord_wc_queue( 'new_order', $order->get_id(), array( 'to' => $status ) );

	return true;
}

/**
 * Order status changed: "new order" and/or "status change" notifications.
 *
 * @param int    $order_id Order ID.
 * @param string $from     Previous status.
 * @param string $to       New status.
 */
function init_plugin_suite_pulse_for_discord_wc_on_status_changed( $order_id, $from, $to ) {
	if ( ! init_plugin_suite_pulse_for_discord_wc_enabled() ) {
		return;
	}

	$order = wc_get_order( $order_id );
	if ( ! $order || ! is_a( $order, 'WC_Order' ) || 'shop_order_refund' === $order->get_type() ) {
		return;
	}

	// First time this order reaches a "new order" status: handled as a new
	// order (checked at the end of the request, once items and totals are
	// final) — never also as a status change.
	if ( init_plugin_suite_pulse_for_discord_wc_is_on( 'notify_new_order' )
		&& in_array( $to, init_plugin_suite_pulse_for_discord_wc_new_order_statuses(), true )
		&& ! $order->get_meta( INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_ORDER_META ) ) {
		init_plugin_suite_pulse_for_discord_wc_pending_new_orders( (int) $order_id );
		return;
	}

	if ( ! init_plugin_suite_pulse_for_discord_wc_is_on( 'notify_status_change' ) ) {
		return;
	}

	if ( in_array( $to, (array) init_plugin_suite_pulse_for_discord_wc_get( 'statuses' ), true ) ) {
		init_plugin_suite_pulse_for_discord_wc_queue(
			'status',
			$order_id,
			array(
				'from' => (string) $from,
				'to'   => (string) $to,
			)
		);
	}
}

/**
 * Orders created directly in a paid status (e.g. from the admin or the REST
 * API) never go through a status transition — catch them here.
 *
 * WooCommerce fires 'woocommerce_new_order' BEFORE the line items are saved,
 * so the check is postponed to the end of the request, when the order is
 * complete (items, totals). The "sent" flag prevents any double notification
 * with the status transition path.
 *
 * @param int $order_id Order ID.
 */
function init_plugin_suite_pulse_for_discord_wc_on_new_order( $order_id ) {
	if ( ! init_plugin_suite_pulse_for_discord_wc_enabled() ) {
		return;
	}

	init_plugin_suite_pulse_for_discord_wc_pending_new_orders( (int) $order_id );
}

/**
 * Request-scoped list of new order IDs to check at shutdown.
 * Called with no argument, returns the list and empties it.
 *
 * @param int|null $order_id Order ID to add, or null to flush.
 * @return int[]
 */
function init_plugin_suite_pulse_for_discord_wc_pending_new_orders( $order_id = null ) {
	static $ids = array();

	if ( null === $order_id ) {
		$list = $ids;
		$ids  = array();
		return $list;
	}

	if ( empty( $ids ) ) {
		add_action( 'shutdown', 'init_plugin_suite_pulse_for_discord_wc_flush_new_orders' );
	}
	$ids[ $order_id ] = $order_id;

	return $ids;
}

/**
 * Check the orders created during this request, now that they are fully saved.
 */
function init_plugin_suite_pulse_for_discord_wc_flush_new_orders() {
	foreach ( init_plugin_suite_pulse_for_discord_wc_pending_new_orders() as $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order && is_a( $order, 'WC_Order' ) && 'shop_order_refund' !== $order->get_type() ) {
			init_plugin_suite_pulse_for_discord_wc_maybe_new_order( $order, $order->get_status() );
		}
	}
}

/**
 * Refund created (full or partial).
 *
 * @param int $order_id  Order ID.
 * @param int $refund_id Refund ID.
 */
function init_plugin_suite_pulse_for_discord_wc_on_refund( $order_id, $refund_id ) {
	if ( ! init_plugin_suite_pulse_for_discord_wc_enabled() || ! init_plugin_suite_pulse_for_discord_wc_is_on( 'notify_refund' ) ) {
		return;
	}

	init_plugin_suite_pulse_for_discord_wc_queue( 'refund', $order_id, array( 'refund_id' => (int) $refund_id ) );
}

/**
 * Low stock reached. Throttled to once per product every 12 hours, since
 * WooCommerce may fire this on every order while stock stays low.
 *
 * @param WC_Product $product Product.
 */
function init_plugin_suite_pulse_for_discord_wc_on_low_stock( $product ) {
	if ( ! init_plugin_suite_pulse_for_discord_wc_enabled() || ! init_plugin_suite_pulse_for_discord_wc_is_on( 'notify_low_stock' ) ) {
		return;
	}

	if ( ! is_a( $product, 'WC_Product' ) || ! init_plugin_suite_pulse_for_discord_wc_product_is_public( $product ) ) {
		return;
	}

	$lock = 'init_pulse_wc_low_' . $product->get_id();
	if ( get_transient( $lock ) ) {
		return;
	}
	set_transient( $lock, 1, 12 * HOUR_IN_SECONDS );

	init_plugin_suite_pulse_for_discord_wc_queue( 'low_stock', $product->get_id() );
}

/**
 * Out of stock (from an order, or set manually). Notified once until the
 * product is back in stock.
 *
 * @param WC_Product $product Product.
 */
function init_plugin_suite_pulse_for_discord_wc_on_out_of_stock( $product ) {
	if ( ! init_plugin_suite_pulse_for_discord_wc_enabled() || ! is_a( $product, 'WC_Product' ) ) {
		return;
	}

	$id = $product->get_id();
	if ( get_post_meta( $id, INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_OOS_META, true ) ) {
		return;
	}

	// Plain post meta on purpose: products are always posts, and this avoids
	// re-saving the product object from inside its own save routine.
	update_post_meta( $id, INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_OOS_META, time() );

	if ( init_plugin_suite_pulse_for_discord_wc_is_on( 'notify_out_of_stock' ) && init_plugin_suite_pulse_for_discord_wc_product_is_public( $product ) ) {
		init_plugin_suite_pulse_for_discord_wc_queue( 'out_of_stock', $id );
	}
}

/**
 * Stock status changed (products and variations).
 *
 * @param int        $product_id   Product ID.
 * @param string     $stock_status New stock status.
 * @param WC_Product $product      Product.
 */
function init_plugin_suite_pulse_for_discord_wc_on_stock_status( $product_id, $stock_status, $product = null ) {
	if ( ! init_plugin_suite_pulse_for_discord_wc_enabled() ) {
		return;
	}

	if ( ! is_a( $product, 'WC_Product' ) ) {
		$product = wc_get_product( $product_id );
	}
	if ( ! $product ) {
		return;
	}

	if ( 'outofstock' === $stock_status ) {
		init_plugin_suite_pulse_for_discord_wc_on_out_of_stock( $product );
		return;
	}

	if ( 'instock' !== $stock_status ) {
		return;
	}

	delete_transient( 'init_pulse_wc_low_' . $product->get_id() );

	// Only a product we previously saw going out of stock is "back" in stock
	// (this also keeps brand-new products from triggering it).
	if ( ! get_post_meta( $product->get_id(), INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_OOS_META, true ) ) {
		return;
	}
	delete_post_meta( $product->get_id(), INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_OOS_META );

	if ( init_plugin_suite_pulse_for_discord_wc_is_on( 'notify_back_in_stock' ) && init_plugin_suite_pulse_for_discord_wc_product_is_public( $product ) ) {
		init_plugin_suite_pulse_for_discord_wc_queue( 'back_in_stock', $product->get_id() );
	}
}

/**
 * Queue a product review notification once, if the comment is an approved
 * review on a product.
 *
 * @param WP_Comment|int $comment Comment.
 */
function init_plugin_suite_pulse_for_discord_wc_maybe_review( $comment ) {
	if ( ! init_plugin_suite_pulse_for_discord_wc_enabled() || ! init_plugin_suite_pulse_for_discord_wc_is_on( 'notify_review' ) ) {
		return;
	}

	$comment = get_comment( $comment );
	if ( ! $comment || '1' !== (string) $comment->comment_approved ) {
		return;
	}

	if ( ! in_array( $comment->comment_type, array( 'review', 'comment', '' ), true ) ) {
		return;
	}

	if ( 'product' !== get_post_type( $comment->comment_post_ID ) || 'publish' !== get_post_status( $comment->comment_post_ID ) ) {
		return;
	}

	if ( get_comment_meta( $comment->comment_ID, INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_REVIEW_META, true ) ) {
		return;
	}
	update_comment_meta( $comment->comment_ID, INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_REVIEW_META, time() );

	init_plugin_suite_pulse_for_discord_wc_queue( 'review', (int) $comment->comment_ID );
}

/**
 * New comment posted (auto-approved reviews).
 *
 * @param int        $comment_id Comment ID.
 * @param int|string $approved   1, 0 or 'spam'.
 */
function init_plugin_suite_pulse_for_discord_wc_on_comment_post( $comment_id, $approved ) {
	if ( 1 === $approved || '1' === $approved ) {
		init_plugin_suite_pulse_for_discord_wc_maybe_review( $comment_id );
	}
}

/**
 * Comment approved later by a moderator.
 *
 * @param string     $new_status New status.
 * @param string     $old_status Old status.
 * @param WP_Comment $comment    Comment.
 */
function init_plugin_suite_pulse_for_discord_wc_on_comment_status( $new_status, $old_status, $comment ) {
	if ( 'approved' === $new_status && 'approved' !== $old_status ) {
		init_plugin_suite_pulse_for_discord_wc_maybe_review( $comment );
	}
}

// ==========================================================
// Payloads & delivery
// ==========================================================

/**
 * Build the Discord payload for a store event.
 *
 * @param string $event     Event key.
 * @param int    $object_id Order, product or comment ID.
 * @param array  $extra     Extra event data.
 * @return array|false Array with keys payload, log_title, post_id — or false.
 */
function init_plugin_suite_pulse_for_discord_wc_build_event( $event, $object_id, $extra ) {
	$mentions = array();
	$role     = init_plugin_suite_pulse_for_discord_wc_clean_role( init_plugin_suite_pulse_for_discord_wc_get( 'role_id' ) );
	if ( $role ) {
		$mentions[] = $role;
	}

	$color = init_plugin_suite_pulse_for_discord_wc_color( init_plugin_suite_pulse_for_discord_wc_get( 'embed_color' ) );
	$red   = 0xE74C3C;
	$green = 0x2ECC71;
	$amber = 0xE67E22;

	$timestamp = gmdate( 'c' );

	if ( in_array( $event, array( 'new_order', 'status', 'refund' ), true ) ) {
		$order = wc_get_order( $object_id );
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			return false;
		}

		$placeholders = init_plugin_suite_pulse_for_discord_wc_order_placeholders( $order, $extra );
		$url          = $order->get_edit_order_url();
		$number       = $order->get_order_number();
		$post_id      = $order->get_id();

		if ( 'new_order' === $event ) {
			$template = init_plugin_suite_pulse_for_discord_wc_get( 'template_order' );
			/* translators: %s: order number. */
			$title = sprintf( __( 'New order #%s', 'init-pulse-for-discord' ), $number );

			$high = (float) init_plugin_suite_pulse_for_discord_wc_get( 'high_value_total' );
			if ( $high > 0 && (float) $order->get_total() >= $high ) {
				/* translators: %s: order number. */
				$title = sprintf( __( '💰 High-value order #%s', 'init-pulse-for-discord' ), $number );
				$color = 0xF1C40F;
				$hrole = init_plugin_suite_pulse_for_discord_wc_clean_role( init_plugin_suite_pulse_for_discord_wc_get( 'high_value_role_id' ) );
				if ( $hrole ) {
					$mentions[] = $hrole;
				}
			}
		} elseif ( 'status' === $event ) {
			$template = init_plugin_suite_pulse_for_discord_wc_get( 'template_status' );
			/* translators: 1: order number, 2: new order status label. */
			$title = sprintf( __( 'Order #%1$s: %2$s', 'init-pulse-for-discord' ), $number, $placeholders['{status}'] );
			$to    = isset( $extra['to'] ) ? $extra['to'] : '';
			if ( 'completed' === $to ) {
				$color = $green;
			} elseif ( in_array( $to, array( 'cancelled', 'failed', 'refunded' ), true ) ) {
				$color = $red;
			}
		} else {
			$template = init_plugin_suite_pulse_for_discord_wc_get( 'template_refund' );
			/* translators: %s: order number. */
			$title = sprintf( __( 'Refund on order #%s', 'init-pulse-for-discord' ), $number );
			$color = $amber;
		}
	} elseif ( in_array( $event, array( 'low_stock', 'out_of_stock', 'back_in_stock' ), true ) ) {
		$product = wc_get_product( $object_id );
		if ( ! $product ) {
			return false;
		}

		$labels = array(
			'low_stock'     => __( 'Low stock', 'init-pulse-for-discord' ),
			'out_of_stock'  => __( 'Out of stock', 'init-pulse-for-discord' ),
			'back_in_stock' => __( 'Back in stock', 'init-pulse-for-discord' ),
		);
		$colors = array(
			'low_stock'     => $amber,
			'out_of_stock'  => $red,
			'back_in_stock' => $green,
		);

		$placeholders                  = init_plugin_suite_pulse_for_discord_wc_product_placeholders( $product );
		$placeholders['{stock_label}'] = $labels[ $event ];
		$placeholders['{edit_url}']    = init_plugin_suite_pulse_for_discord_wc_product_edit_url( $product );

		$template = init_plugin_suite_pulse_for_discord_wc_get( 'template_stock' );
		$title    = $labels[ $event ] . ': ' . $product->get_name();
		$url      = $placeholders['{edit_url}'];
		$color    = $colors[ $event ];
		$post_id  = $product->get_id();
	} elseif ( 'review' === $event ) {
		$comment = get_comment( $object_id );
		$product = $comment ? wc_get_product( $comment->comment_post_ID ) : false;
		if ( ! $comment || ! $product ) {
			return false;
		}

		$rating  = max( 0, min( 5, (int) get_comment_meta( $comment->comment_ID, 'rating', true ) ) );
		$excerpt = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $comment->comment_content ) ) );
		if ( mb_strlen( $excerpt ) > 300 ) {
			$excerpt = mb_substr( $excerpt, 0, 297 ) . '...';
		}

		$placeholders                     = init_plugin_suite_pulse_for_discord_wc_product_placeholders( $product );
		$placeholders['{rating}']         = $rating ? (string) $rating : '—';
		$placeholders['{rating_stars}']   = $rating ? str_repeat( '★', $rating ) . str_repeat( '☆', 5 - $rating ) : '';
		$placeholders['{review_excerpt}'] = $excerpt;
		$placeholders['{reviewer_name}']  = $comment->comment_author ? $comment->comment_author : __( 'Anonymous', 'init-pulse-for-discord' );
		$placeholders['{verified}']       = get_comment_meta( $comment->comment_ID, 'verified', true ) ? ' ' . __( '(verified owner)', 'init-pulse-for-discord' ) : '';

		$template = init_plugin_suite_pulse_for_discord_wc_get( 'template_review' );
		/* translators: %s: product name. */
		$title   = sprintf( __( 'New review: %s', 'init-pulse-for-discord' ), $product->get_name() );
		$url     = get_comment_link( $comment );
		$post_id = $product->get_id();

		if ( $rating >= 4 ) {
			$color = $green;
		} elseif ( $rating > 0 && $rating <= 2 ) {
			$color = $red;
		} elseif ( 3 === $rating ) {
			$color = 0xF1C40F;
		}
	} else {
		return false;
	}

	$rendered = strtr( (string) $template, $placeholders );
	$mentions = array_values( array_unique( array_filter( $mentions ) ) );
	$mention  = implode(
		' ',
		array_map(
			function ( $rid ) {
				return '<@&' . $rid . '>';
			},
			$mentions
		)
	);

	if ( '1' === get_option( 'init_plugin_suite_pulse_for_discord_enable_rich_embed', '1' ) ) {
		$payload = array(
			'content' => $mention,
			'embeds'  => array(
				array(
					'type'        => 'rich',
					'title'       => mb_substr( $title, 0, 256 ),
					'url'         => esc_url_raw( $url ),
					'description' => mb_substr( $rendered, 0, 2048 ),
					'color'       => (int) $color,
					'footer'      => array( 'text' => mb_substr( get_bloginfo( 'name' ), 0, 2048 ) ),
					'timestamp'   => $timestamp,
				),
			),
		);
	} else {
		$content = '**' . $title . "**\n" . $rendered;
		$payload = array( 'content' => mb_substr( $mention ? $mention . "\n" . $content : $content, 0, 2000 ) );
	}

	/**
	 * Filter the payload of a WooCommerce notification before it is sent.
	 *
	 * @param array  $payload   Discord webhook payload (username/avatar are added later).
	 * @param string $event     new_order, status, refund, low_stock, out_of_stock, back_in_stock or review.
	 * @param int    $object_id Order, product or comment ID.
	 * @param array  $extra     Extra event data.
	 */
	$payload = apply_filters( 'init_plugin_suite_pulse_for_discord_wc_payload', $payload, $event, $object_id, $extra );

	if ( empty( $payload ) || ! is_array( $payload ) ) {
		return false;
	}

	return array(
		'payload'   => $payload,
		'log_title' => $title,
		'post_id'   => $post_id,
	);
}

/**
 * Resolve the destination for store events: the WooCommerce webhook, or the
 * global webhook when it is left blank. Identity falls back the same way.
 *
 * @return array|false Target array{webhook, username, avatar} or false.
 */
function init_plugin_suite_pulse_for_discord_wc_target() {
	$webhook = trim( (string) init_plugin_suite_pulse_for_discord_wc_get( 'webhook_url' ) );
	if ( '' === $webhook ) {
		$webhook = trim( (string) get_option( 'init_plugin_suite_pulse_for_discord_webhook_url', '' ) );
	}
	if ( '' === $webhook ) {
		return false;
	}

	$username = trim( (string) init_plugin_suite_pulse_for_discord_wc_get( 'username' ) );
	$avatar   = trim( (string) init_plugin_suite_pulse_for_discord_wc_get( 'avatar' ) );

	return array(
		'webhook'  => $webhook,
		'username' => '' !== $username ? $username : (string) get_option( 'init_plugin_suite_pulse_for_discord_username', get_bloginfo( 'name' ) ),
		'avatar'   => '' !== $avatar ? $avatar : (string) get_option( 'init_plugin_suite_pulse_for_discord_avatar', '' ),
	);
}

/**
 * Build and deliver a store event, then record it in the Delivery Log.
 * Also the Action Scheduler callback for background delivery.
 *
 * @param string $event     Event key.
 * @param int    $object_id Order, product or comment ID.
 * @param array  $extra     Extra event data.
 */
function init_plugin_suite_pulse_for_discord_wc_send_event( $event, $object_id, $extra = array() ) {
	if ( ! init_plugin_suite_pulse_for_discord_wc_enabled() ) {
		return;
	}

	$target = init_plugin_suite_pulse_for_discord_wc_target();
	if ( ! $target ) {
		return;
	}

	$built = init_plugin_suite_pulse_for_discord_wc_build_event( (string) $event, (int) $object_id, (array) $extra );
	if ( ! $built ) {
		return;
	}

	$payload             = $built['payload'];
	$payload['username'] = $target['username'];
	if ( '' !== $target['avatar'] ) {
		$payload['avatar_url'] = esc_url_raw( $target['avatar'] );
	}

	$result = init_plugin_suite_pulse_for_discord_send_webhook(
		$target['webhook'],
		$payload,
		absint( get_option( 'init_plugin_suite_pulse_for_discord_timeout', 8 ) ),
		absint( get_option( 'init_plugin_suite_pulse_for_discord_retry', 1 ) )
	);

	init_plugin_suite_pulse_for_discord_add_log_entry(
		array(
			'context' => 'wc_' . $event,
			'post_id' => (int) $built['post_id'],
			'title'   => '[WooCommerce] ' . $built['log_title'],
			'status'  => is_wp_error( $result ) ? 'error' : 'success',
			'message' => is_wp_error( $result ) ? $result->get_error_message() : __( 'Delivered', 'init-pulse-for-discord' ),
		)
	);
}

// ==========================================================
// Product publish/update enrichment
// ==========================================================

/**
 * Extra placeholders for product posts in the regular post template.
 *
 * @param array   $placeholders Placeholder => value.
 * @param WP_Post $post         Post.
 * @return array
 */
function init_plugin_suite_pulse_for_discord_wc_post_placeholders( $placeholders, $post ) {
	if ( 'product' !== $post->post_type ) {
		return $placeholders;
	}

	$product = wc_get_product( $post->ID );
	if ( ! $product ) {
		return $placeholders;
	}

	$sale = $product->is_on_sale() && ! $product->is_type( 'variable' ) ? $product->get_sale_price() : '';

	$placeholders['{price}']              = init_plugin_suite_pulse_for_discord_wc_product_price( $product );
	$placeholders['{regular_price}']      = init_plugin_suite_pulse_for_discord_wc_product_price( $product, 'regular' );
	$placeholders['{sale_price}']         = '' !== (string) $sale ? init_plugin_suite_pulse_for_discord_wc_price( $sale ) : '';
	$placeholders['{sku}']                = $product->get_sku() ? $product->get_sku() : '—';
	$placeholders['{stock_status}']       = init_plugin_suite_pulse_for_discord_wc_stock_status_label( $product );
	$placeholders['{stock_quantity}']     = init_plugin_suite_pulse_for_discord_wc_stock_quantity( $product );
	$placeholders['{product_categories}'] = init_plugin_suite_pulse_for_discord_get_term_names( $post->ID, 'product_cat' );
	$placeholders['{product_tags}']       = init_plugin_suite_pulse_for_discord_get_term_names( $post->ID, 'product_tag' );

	return $placeholders;
}

/**
 * Add Price / Stock / SKU fields to product publish/update embeds.
 *
 * @param array  $payload Payload.
 * @param int    $post_id Post ID.
 * @param string $context publish or update.
 * @return array
 */
function init_plugin_suite_pulse_for_discord_wc_product_embed_fields( $payload, $post_id, $context ) {
	unset( $context );

	if ( ! init_plugin_suite_pulse_for_discord_wc_enabled() || ! init_plugin_suite_pulse_for_discord_wc_is_on( 'product_details' ) ) {
		return $payload;
	}

	if ( 'product' !== get_post_type( $post_id ) || empty( $payload['embeds'][0]['title'] ) ) {
		return $payload;
	}

	$product = wc_get_product( $post_id );
	if ( ! $product ) {
		return $payload;
	}

	$fields = array(
		array(
			'name'   => __( 'Price', 'init-pulse-for-discord' ),
			'value'  => init_plugin_suite_pulse_for_discord_wc_product_price( $product ),
			'inline' => true,
		),
		array(
			'name'   => __( 'Stock', 'init-pulse-for-discord' ),
			'value'  => init_plugin_suite_pulse_for_discord_wc_stock_status_label( $product ),
			'inline' => true,
		),
	);

	if ( $product->get_sku() ) {
		$fields[] = array(
			'name'   => __( 'SKU', 'init-pulse-for-discord' ),
			'value'  => $product->get_sku(),
			'inline' => true,
		);
	}

	$existing                       = isset( $payload['embeds'][0]['fields'] ) ? (array) $payload['embeds'][0]['fields'] : array();
	$payload['embeds'][0]['fields'] = array_merge( $existing, $fields );

	return $payload;
}

/**
 * Optionally route product publish/update (and milestone) notifications to
 * the WooCommerce webhook instead of the global one. Per-term webhooks are
 * left untouched.
 *
 * @param array $targets Resolved destinations.
 * @param int   $post_id Post ID.
 * @return array
 */
function init_plugin_suite_pulse_for_discord_wc_route_product_targets( $targets, $post_id ) {
	if ( ! init_plugin_suite_pulse_for_discord_wc_enabled() || ! init_plugin_suite_pulse_for_discord_wc_is_on( 'route_products' ) ) {
		return $targets;
	}

	$webhook = trim( (string) init_plugin_suite_pulse_for_discord_wc_get( 'webhook_url' ) );
	if ( '' === $webhook || 'product' !== get_post_type( $post_id ) ) {
		return $targets;
	}

	$wc_target = init_plugin_suite_pulse_for_discord_wc_target();
	$routed    = array();
	$has_wc    = false;

	foreach ( $targets as $target ) {
		if ( isset( $target['source'] ) && 'global' === $target['source'] ) {
			$target = array_merge(
				$target,
				$wc_target,
				array(
					'label'  => 'WooCommerce',
					'source' => 'woocommerce',
				)
			);
		}

		if ( $target['webhook'] === $webhook ) {
			if ( $has_wc ) {
				continue; // Same channel already targeted by a term.
			}
			$has_wc = true;
		}

		$routed[] = $target;
	}

	return $routed;
}

/**
 * Defer product publish/update notifications to the end of the request:
 * WooCommerce saves price, SKU, stock and gallery AFTER the post status
 * changes, so sending right away would miss them (and could send twice).
 *
 * @param bool    $defer Whether to defer.
 * @param WP_Post $post  Post.
 * @return bool
 */
function init_plugin_suite_pulse_for_discord_wc_defer_products( $defer, $post ) {
	return ( $post instanceof WP_Post && 'product' === $post->post_type ) ? true : $defer;
}

/**
 * Add Role ID / per-term webhook support to Product categories and tags.
 *
 * @param string[] $taxonomies Taxonomies.
 * @return string[]
 */
function init_plugin_suite_pulse_for_discord_wc_taxonomies( $taxonomies ) {
	$taxonomies[] = 'product_cat';
	$taxonomies[] = 'product_tag';

	return array_values( array_unique( $taxonomies ) );
}

// ==========================================================
// Bootstrap (only when WooCommerce is active)
// ==========================================================

/**
 * Register every WooCommerce hook once all plugins are loaded.
 */
function init_plugin_suite_pulse_for_discord_wc_bootstrap() {
	if ( ! init_plugin_suite_pulse_for_discord_wc_active() ) {
		return;
	}

	// Store events.
	add_action( 'woocommerce_order_status_changed', 'init_plugin_suite_pulse_for_discord_wc_on_status_changed', 20, 3 );
	add_action( 'woocommerce_new_order', 'init_plugin_suite_pulse_for_discord_wc_on_new_order', 20, 1 );
	add_action( 'woocommerce_order_refunded', 'init_plugin_suite_pulse_for_discord_wc_on_refund', 20, 2 );
	add_action( 'woocommerce_low_stock', 'init_plugin_suite_pulse_for_discord_wc_on_low_stock', 20, 1 );
	add_action( 'woocommerce_no_stock', 'init_plugin_suite_pulse_for_discord_wc_on_out_of_stock', 20, 1 );
	add_action( 'woocommerce_product_set_stock_status', 'init_plugin_suite_pulse_for_discord_wc_on_stock_status', 20, 3 );
	add_action( 'woocommerce_variation_set_stock_status', 'init_plugin_suite_pulse_for_discord_wc_on_stock_status', 20, 3 );
	add_action( 'comment_post', 'init_plugin_suite_pulse_for_discord_wc_on_comment_post', 20, 2 );
	add_action( 'transition_comment_status', 'init_plugin_suite_pulse_for_discord_wc_on_comment_status', 20, 3 );

	// Background delivery.
	add_action( INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_WC_ASYNC_HOOK, 'init_plugin_suite_pulse_for_discord_wc_send_event', 10, 3 );

	// Product publish/update enrichment.
	add_filter( 'init_plugin_suite_pulse_for_discord_defer_dispatch', 'init_plugin_suite_pulse_for_discord_wc_defer_products', 10, 2 );
	add_filter( 'init_plugin_suite_pulse_for_discord_placeholders', 'init_plugin_suite_pulse_for_discord_wc_post_placeholders', 10, 2 );
	add_filter( 'init_plugin_suite_pulse_for_discord_payload', 'init_plugin_suite_pulse_for_discord_wc_product_embed_fields', 5, 3 );
	add_filter( 'init_plugin_suite_pulse_for_discord_webhook_targets', 'init_plugin_suite_pulse_for_discord_wc_route_product_targets', 10, 2 );
	add_filter( 'init_plugin_suite_pulse_for_discord_taxonomies', 'init_plugin_suite_pulse_for_discord_wc_taxonomies' );
}
add_action( 'plugins_loaded', 'init_plugin_suite_pulse_for_discord_wc_bootstrap', 20 );
