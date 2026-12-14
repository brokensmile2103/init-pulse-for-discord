# Init Pulse For Discord – Webhooks, Roles, Instant

> Send WordPress posts and WooCommerce store events directly to Discord — fast, minimal, and role-aware.

**Automatic alerts. Role mentions. Per-category webhooks. Hot-post milestones. WooCommerce events. Admin alerts. Zero bloat.**

[![Version](https://img.shields.io/badge/stable-v1.8-blue.svg)](https://wordpress.org/plugins/init-pulse-for-discord/)
[![License](https://img.shields.io/badge/license-GPLv2-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)
![Made with ❤️ in HCMC](https://img.shields.io/badge/Made%20with-%E2%9D%A4%EF%B8%8F%20in%20HCMC-blue)

## Overview

**Init Pulse For Discord** automatically sends post publish/update notifications — and, optionally, WooCommerce store events — to your Discord server using webhooks.

- Clean, minimal implementation  
- Zero external SDKs  
- Custom Post Type support — not just standard posts  
- Rich Discord embeds, with a plain-text fallback mode  
- Supports Discord role mentions via Categories & Tags  
- **Per-Category/Tag Webhook routing** — send specific categories/tags to their own Discord channel, with an option to skip the global webhook entirely  
- Markdown-ready message templates  
- Optional **Hot Post Milestones** alerts when a post crosses a view-count threshold (via [Init View Count](https://wordpress.org/plugins/init-view-count/))
- Optional **WooCommerce integration** — new orders, status changes, refunds, stock alerts and product reviews, on a dedicated webhook (via [WooCommerce](https://wordpress.org/plugins/woocommerce/))
- Optional **Admin Alerts** — site-administration events (comments, sign-ups, password changes, updates, fatal errors…) on a separate, private webhook

Perfect for blogs, communities, editorial teams, online stores, or any WordPress site connected to a Discord audience.

## Features

- Auto-send notifications when content is **published**
- Optional notifications when content is **updated**
- **Custom Post Type support**  
  → Choose exactly which post types (posts, pages, products, or any custom type) trigger a notification
- Role-aware mentions  
  → Assign Role IDs to categories/tags for targeted alerts
- **Per-Category/Tag Webhook**  
  → Give any Category or Tag its own dedicated Discord Webhook URL (with its own Username/Avatar override). A post that belongs to several such terms notifies each one, deduplicated by webhook URL.
- **"Only send to this webhook" per-term switch**  
  → When enabled on a term, posts in that term skip the global webhook and are sent only to the term's own webhook
- **Rich Discord embeds**  
  → Title, description, accent color, footer, and timestamp — with a plain-text fallback toggle
- **Send Test Message** button on the settings screen  
  → Verify your webhook instantly, no need to publish a post or save first
- **Delivery Log**  
  → Rolling snapshot of the most recent deliveries (success/error) for troubleshooting, stored lightly in `wp_options` with `autoload = no`. Logs a separate entry per destination webhook when a post routes to more than one.
- **Hot Post Milestones** *(optional, requires [Init View Count](https://wordpress.org/plugins/init-view-count/))*  
  → Automatically notify Discord when a post's total view count crosses a threshold you configure (e.g. 1,000 / 10,000 / 100,000 views), with its own message template. Each milestone is sent once per post, and respects the same per-category/tag webhook routing as publish/update notifications. If Init View Count isn't active, the setting simply stays dormant — no errors, nothing else affected — and starts working the moment it's installed, no re-save needed.
- **WooCommerce integration** *(optional, requires [WooCommerce](https://wordpress.org/plugins/woocommerce/))*  
  → A dedicated webhook and settings section for store events — new orders, order status changes, refunds, low/out-of/back-in stock, and approved product reviews — each with its own template. Sent in the background so checkout is never slowed down. HPOS-compatible. When WooCommerce isn't active, the section is shown dimmed and disabled — nothing breaks, and saved values are kept. See [WooCommerce Integration](#woocommerce-integration) below.
- **Admin Alerts**  
  → Send the site-administration events WordPress usually emails you about — new comments, new user registrations, password changes, automatic updates, fatal errors and more — to a dedicated private webhook. Pick exactly which events you want. Never falls back to the global webhook, never sends emails, IPs or passwords, and runs in the background. See [Admin Alerts](#admin-alerts) below.
- Customizable message template with placeholders:
  - `{title}`
  - `{title_url}`
  - `{url}`
  - `{excerpt}`
  - `{site_name}`
  - `{author}`
  - `{categories}`
  - `{tags}`
  - `{post_type}`
  - `{date}`
- Separate Hot Post Milestones template with its own placeholders:
  - `{views}` — total views, formatted (e.g. `12,345`)
  - `{views_short}` — total views, abbreviated (e.g. `12.3K`)
  - `{milestone}` — the threshold that was just crossed
- Optional featured image embed
- Timeout & retry logic (includes `429 Retry-After`)
- Lightweight codebase with no DB clutter
- No frontend JS/CSS — backend-only, fast by design
- Safe-by-default (doesn’t override hooks)

## How It Works

1. You paste your Discord webhook URL, hit **Send Test Message** to confirm it works  
2. Choose which post types should be tracked  
3. (Optional) Add Discord Role IDs to categories/tags  
4. (Optional) Give a category/tag its own Discord Webhook — with or without skipping the global one  
5. When tracked content is published or updated → webhook(s) trigger instantly  
6. Discord receives a clean, formatted embed (or plain-text message, if you prefer)  
7. (Optional) With [Init View Count](https://wordpress.org/plugins/init-view-count/) active, enable **Notify on View Milestones** to also get an alert the moment a tracked post crosses a view threshold
8. (Optional) With [WooCommerce](https://wordpress.org/plugins/woocommerce/) active, enable the **WooCommerce** section to get orders, refunds, stock and review alerts in your store channel
9. (Optional) Enable **Admin Alerts**, paste a private webhook and tick the admin events you want to be told about

No noise. No extra dependencies. Just pure webhook efficiency.

## Settings

Navigate to:

```
Settings → Init Pulse For Discord
```

Available fields:

- **Post Types** — which post types trigger a notification  
- **Webhook URL** — with a built-in Send Test Message button  
- **Bot Username**  
- **Avatar URL**  
- **Include Featured Image**  
- **Use Rich Embed** — toggle formatted embed vs. plain text  
- **Embed Color**  
- **Timeout / Retries**  
- **Message Template (Markdown)**  
- **Notify on View Milestones** — enable Hot Post Milestones alerts *(requires Init View Count)*  
- **View Milestones** — comma-separated view counts, e.g. `1000, 5000, 10000`  
- **Milestone Message Template (Markdown)** — separate template with `{views}`, `{views_short}`, `{milestone}`
- **WooCommerce** — dedicated webhook, identity, events, statuses, order thresholds, product options, privacy and one template per store event *(requires WooCommerce)*
- **Admin Alerts** — dedicated private webhook, identity, role mention and the list of admin events to send

The settings screen also shows a **Delivery Log** with the outcome of your most recent notifications.

Role IDs and per-term webhooks are configured inside:

- Posts → **Categories** → Edit  
- Posts → **Tags** → Edit  
- Products → **Categories** / **Tags** → Edit *(when WooCommerce is active)*  

## Per-Category/Tag Webhook Routing

An optional feature for sites that want different content to land in different Discord channels — no code required.

- Open any **Category** or **Tag** and fill in **Discord Webhook URL**, plus optional **Username** and **Avatar URL** overrides. Leave a field blank to fall back to the global setting.
- By default, posts in that term are sent to **both** the term's webhook and the global webhook.
- Enable **"Only send to this webhook"** on the term to skip the global webhook entirely for posts in that term.
- A post belonging to several terms with their own webhooks notifies **every** one of them, deduplicated by webhook URL (so setting the same URL on two terms only sends once).
- If none of a post's terms have their own webhook, it behaves exactly as before — sent only to the global webhook.
- Message content, embed style, template, and image settings are always shared from the global settings — only the destination (webhook URL) and identity (Username/Avatar) can differ per term.
- Applies to both publish/update notifications and Hot Post Milestones alerts.

## Hot Post Milestones

An optional feature that turns [Init View Count](https://wordpress.org/plugins/init-view-count/) data into Discord alerts — no extra setup on the Init View Count side, it works out of the box the moment both plugins are active.

- Requires Init View Count to be active (detected automatically, checked on every load — no re-save needed if you install it later)
- Configure a list of thresholds (default: `1000, 5000, 10000, 50000, 100000`)
- A notification is sent **once per post per milestone** — never repeated
- Uses the same Post Types you've already selected for publish/update notifications
- Has its own message template and placeholders, independent from the publish/update template
- Routes through the same per-category/tag webhooks as publish/update notifications (see above)
- If a post's view count jumps past several milestones at once (e.g. a manual import), only one notification is sent, for the highest milestone reached

## WooCommerce Integration

An optional feature for stores — your shop team gets the events that matter in Discord, without touching checkout performance or leaking customer data.

- Requires WooCommerce to be active (detected automatically). Until then, the whole section is shown **dimmed and disabled** with a link to WooCommerce; values saved earlier are kept untouched.
- **Dedicated webhook** with its own Username, Avatar, embed color, role mention and **Send Test Message** button. Leave any field blank to fall back to the global setting.
- **Store events** (each can be toggled on/off):
  - **New order** — once it is paid or on hold, sent once per order. Optional minimum order total, plus a **high-value order** threshold that turns the embed gold and mentions an extra role.
  - **Order status changes** — choose which statuses to notify (e.g. Completed, Cancelled, Failed). Never duplicates the "New order" message.
  - **Refunds** — full and partial, with amount and reason.
  - **Stock alerts** — low stock (throttled), out of stock and back in stock (each sent once per cycle).
  - **Product reviews** — approved reviews with star rating and a verified-owner badge.
- Each event type has its own template, with placeholders such as:
  - Orders: `{order_number}`, `{order_total}`, `{item_count}`, `{items}`, `{payment_method}`, `{shipping_method}`, `{status}`, `{old_status}`, `{customer_name}`, `{billing_city}`, `{billing_country}`, `{coupons}`, `{order_date}`, `{order_url}`, `{refund_amount}`, `{refund_reason}`
  - Products / stock / reviews: `{product_name}`, `{product_link}`, `{sku}`, `{price}`, `{stock_status}`, `{stock_quantity}`, `{stock_label}`, `{edit_url}`, `{rating}`, `{rating_stars}`, `{review_excerpt}`, `{reviewer_name}`, `{verified}`
- **Product publish/update notifications** (when "Product" is a tracked post type):
  - Extra placeholders: `{price}`, `{regular_price}`, `{sale_price}`, `{sku}`, `{stock_status}`, `{stock_quantity}`, `{product_categories}`, `{product_tags}`
  - Optional Price / Stock / SKU embed fields
  - Optionally routed to the WooCommerce webhook instead of the global one
  - Sent only after WooCommerce has finished saving the product — correct price/stock, and never a duplicate publish + update message
- **Product categories & tags** get the same Role ID and per-term webhook fields as post categories & tags.
- **Privacy-first** — customer last names are shortened by default (`John D.`); emails, phone numbers and street addresses are never sent.
- **Fast checkout** — store events are sent in the background through Action Scheduler (bundled with WooCommerce). Can be switched to immediate delivery.
- **Compatible** with HPOS (High-Performance Order Storage) and the Cart/Checkout blocks.

## Admin Alerts

An optional feature that keeps site owners in the loop through Discord instead of the inbox — on a webhook that is separate from your public notifications.

- **Dedicated webhook** with its own Username, Avatar, embed color, role mention and **Send Test Message** button. Required: admin alerts never fall back to the global webhook, so sensitive events can't leak into a community channel.
- **Pick your events** — new comments, comments awaiting moderation, new user registrations, password changes, password reset requests, site admin email changes, automatic update results, fatal errors (recovery mode) and confirmed privacy requests. The ones core also emails the admin about are on by default.
- **Privacy-first** — email addresses, IP addresses, passwords, reset links and recovery links are never sent. Comment text and names are escaped and can never ping `@everyone` or users.
- **Fast** — alerts are sent in the background through WP-Cron (fatal errors are sent immediately), and appear in the Delivery Log.
- **Off by default** — existing sites behave exactly as before.

## Developer Filters

### `init_plugin_suite_pulse_for_discord_payload`

Modify the final webhook payload before sending (publish/update notifications). Runs once per post, **before** the payload is dispatched to each resolved destination — so changes here apply to the global webhook and any per-term webhook the post routes to alike. `username`/`avatar_url` are set per-destination after this filter runs.

**Params:**  
`array $payload`, `int $post_id`, `string $context`

**Example:**

```php
add_filter( 'init_plugin_suite_pulse_for_discord_payload', function( $payload ) {
    $payload['content'] .= "\n— Sent from my custom filter";
    return $payload;
});
```

### `init_plugin_suite_pulse_for_discord_milestone_payload`

Modify the webhook payload for a Hot Post Milestones notification before sending. Same per-destination behavior as above applies.

**Params:**  
`array $payload`, `int $post_id`, `int $views`, `int $milestone`

**Example:**

```php
add_filter( 'init_plugin_suite_pulse_for_discord_milestone_payload', function( $payload, $post_id, $views, $milestone ) {
    $payload['content'] .= "\n🎉 Milestone: {$milestone} views!";
    return $payload;
}, 10, 4 );
```

### `init_plugin_suite_pulse_for_discord_wc_payload`

Modify the payload of a WooCommerce notification before sending. `username`/`avatar_url` are added afterwards.

**Params:**  
`array $payload`, `string $event` (`new_order`, `status`, `refund`, `low_stock`, `out_of_stock`, `back_in_stock`, `review`), `int $object_id`, `array $extra`

**Example:**

```php
add_filter( 'init_plugin_suite_pulse_for_discord_wc_payload', function( $payload, $event, $object_id ) {
    if ( 'new_order' === $event ) {
        $payload['content'] .= "\n📦 Please pack order #{$object_id} today!";
    }
    return $payload;
}, 10, 3 );
```

### More filters

| Filter | Purpose |
|--------|---------|
| `init_plugin_suite_pulse_for_discord_wc_order_placeholders` | Add/change placeholders of WooCommerce order templates (`array $placeholders`, `WC_Order $order`, `array $extra`) |
| `init_plugin_suite_pulse_for_discord_wc_new_order_statuses` | Statuses that count as a "new order" (default: `processing`, `on-hold`, `completed`) |
| `init_plugin_suite_pulse_for_discord_placeholders` | Add placeholders to the publish/update template (`array $placeholders`, `WP_Post $post`) |
| `init_plugin_suite_pulse_for_discord_webhook_targets` | Change the webhook destinations resolved for a post (`array $targets`, `int $post_id`, `array $opts`) |
| `init_plugin_suite_pulse_for_discord_taxonomies` | Taxonomies that get Role ID / per-term webhook fields (default: `category`, `post_tag`) |
| `init_plugin_suite_pulse_for_discord_admin_events` | Add, remove or relabel the events of the Admin Alerts section (`array $events`) |
| `init_plugin_suite_pulse_for_discord_admin_item` | Modify an Admin Alert before it is queued, or return `false` to cancel it (`array $item`, `string $event`) |
| `init_plugin_suite_pulse_for_discord_admin_payload` | Modify the final payload of an Admin Alert before sending (`array $payload`, `array $item`) |
| `init_plugin_suite_pulse_for_discord_defer_dispatch` | Return `true` to send a post's notification at the end of the request (`bool $defer`, `WP_Post $post`, `string $context`) |

## Installation

1. Upload plugin folder to `/wp-content/plugins/`
2. Activate under **Plugins → Init Pulse For Discord**
3. Paste your webhook URL in **Settings → Init Pulse For Discord** and hit **Send Test Message**
4. Choose which post types to track
5. (Optional) Assign role IDs to categories/tags
6. (Optional) Give a category/tag its own Discord Webhook under Posts → Categories/Tags → Edit
7. (Optional) Install [Init View Count](https://wordpress.org/plugins/init-view-count/) and enable **Notify on View Milestones** for hot-post alerts
8. (Optional) With WooCommerce active, enable the **WooCommerce** section and paste a dedicated webhook for your store channel
9. (Optional) Enable **Admin Alerts** and paste a private webhook for administration events

That's it. Your Discord now receives WordPress updates instantly.

## License

GPLv2 or later — open source, minimal, developer-first.

## Part of Init Plugin Suite

Init Pulse For Discord is part of the [Init Plugin Suite](https://en.inithtml.com/init-plugin-suite-minimalist-powerful-and-free-wordpress-plugins/) — a collection of blazing-fast, no-bloat plugins made for WordPress developers who care about quality and speed.
