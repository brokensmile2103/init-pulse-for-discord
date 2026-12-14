=== Init Pulse For Discord – Webhooks, Roles, Instant ===
Contributors: brokensmile.2103
Tags: discord, webhook, notifications, woocommerce, automation
Requires at least: 5.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send WordPress posts and WooCommerce store events to Discord via webhooks — role mentions, custom post types, and rich embeds.

== Description ==

**Init Pulse For Discord** sends automatic notifications to your Discord channel whenever a post is published or updated.

This plugin is part of the [Init Plugin Suite](https://en.inithtml.com/init-plugin-suite-minimalist-powerful-and-free-wordpress-plugins/) — a collection of minimalist, fast, and developer-focused tools for WordPress.

GitHub repository: [https://github.com/brokensmile2103/init-pulse-for-discord](https://github.com/brokensmile2103/init-pulse-for-discord)

Perfect for:

- Blog / community announcements  
- WooCommerce stores (new orders, refunds, stock alerts, reviews)  
- Internal editorial workflow  
- Discord-driven audiences  

Straightforward configuration:

- Paste your webhook URL  
- (Optional) Configure Discord role IDs — or a dedicated per-term webhook — inside **Categories** or **Tags**  
- Done — your server receives updates instantly  

Clean, minimal, and built for performance — no bloat, no external SDKs.

Key design goals:

- Minimal setup (Webhook + 1 settings page)
- No database clutter
- No JS/CSS overhead on frontend
- Role-aware mentions through taxonomies

== Features ==

- Auto-send notifications when content is **published**
- Optional notifications when content is **updated**
- **Custom Post Type support** — choose exactly which post types (posts, pages, products, or any custom type) should trigger a notification
- Role tagging based on Categories & Tags  
  → When a post is in that taxonomy, that role is mentioned
- **Per-Category/Tag Webhook routing** — optionally send a term's posts to their own dedicated Discord webhook (own Username/Avatar), with a per-term "Only send to this webhook" switch to skip the global webhook entirely
- **Per-post "Do not send to Discord" checkbox** — opt an individual post out of every Discord notification (publish/update and Hot Post Milestones), shown while the post is unpublished, or after publishing if "Notify on update" is enabled
- **Rich Discord embeds** — title, description, accent color, footer, and timestamp (with a plain-text fallback mode)
- **Send Test Message** button on the settings screen — verify your webhook without publishing a post
- **Delivery Log** — a rolling snapshot of the most recent deliveries (success/error) for troubleshooting, stored lightly in `wp_options` with `autoload = no`
- Custom message template with placeholders:
  - `{title}` — post title
  - `{title_url}` — markdown title linking to URL
  - `{url}` — post URL
  - `{excerpt}` — trimmed excerpt
  - `{site_name}` — your site’s name
  - `{author}` — post author display name
  - `{categories}` — comma-separated category names
  - `{tags}` — comma-separated tag names
  - `{post_type}` — post type label
  - `{date}` — published date (site format)
- Optional featured image embed
- Retry logic & timeout controls
- No action removals — plays well with all other plugins
- Compact, modern codebase
- **Hot Post Milestones** *(optional, requires [Init View Count](https://wordpress.org/plugins/init-view-count/))* — automatically notify Discord when a post's total view count crosses a configured threshold (e.g. 1,000 / 10,000 / 100,000 views), with its own message template and `{views}`, `{views_short}`, `{milestone}` placeholders. Each milestone is sent once per post. Gracefully inactive (with a link to install it) when Init View Count isn't active — no errors, no broken settings.
- **WooCommerce integration** *(optional, requires [WooCommerce](https://wordpress.org/plugins/woocommerce/))* — a dedicated webhook (own Username/Avatar, falls back to the global one) and its own settings section for store events:
  - **New orders** — once paid or on hold, with a minimum order total filter, and a **high-value order** highlight (gold embed + its own role mention)
  - **Order status changes** — pick which statuses to notify (completed, cancelled, failed…)
  - **Refunds** — full and partial, with amount and reason
  - **Stock alerts** — low stock, out of stock, back in stock (each sent once, no spam)
  - **Product reviews** — approved reviews with star rating and verified-owner badge
  - Product publish/update notifications gain `{price}`, `{regular_price}`, `{sale_price}`, `{sku}`, `{stock_status}`, `{stock_quantity}`, `{product_categories}`, `{product_tags}` placeholders and Price/Stock/SKU embed fields, and can be routed to the WooCommerce webhook
  - Role IDs and per-term webhooks on **Product categories** and **Product tags**
  - **Privacy-first**: customer emails, phone numbers and street addresses are never sent; last names are shortened by default ("John D.")
  - **Checkout is never slowed down**: events are sent in the background via Action Scheduler (bundled with WooCommerce)
  - Compatible with **HPOS** (High-Performance Order Storage) and the Cart/Checkout blocks
  - When WooCommerce isn't active, the section is shown dimmed and disabled — nothing breaks, and saved values are kept
- **Admin Alerts** — site-administration events (the ones WordPress usually emails you about) sent to a **dedicated, private webhook**, with a checklist to choose exactly which ones you want:
  - **New comments** and **comments awaiting moderation** (including pingbacks and trackbacks)
  - **New user registrations**
  - **Password changed** (profile screen, admin, or reset link) and **password reset requested**
  - **Site admin email changed**
  - **Automatic updates completed** — core, plugins, themes and translations, with failures highlighted
  - **Fatal errors** — alerts you when WordPress sends its recovery mode email
  - **Privacy requests confirmed** — personal data export / erasure
  - **Never falls back to the global webhook**, so sensitive events can't leak into a public channel; email addresses, IP addresses, passwords and reset/recovery links are never sent
  - Untrusted text (comments, names) is escaped and can never ping `@everyone` or users — only your configured role is mentioned
  - Sent in the background through WP-Cron by default, so visitors commenting or registering are never slowed down

== Usage ==

Navigate to:

**Settings → Init Pulse For Discord**

Available fields:

| Field | Purpose |
|-------|---------|
| Post Types | Which post types trigger a notification |
| Webhook URL | Where notifications are sent (with a Send Test Message button) |
| Username | Display name of your bot |
| Avatar URL | Custom bot avatar (optional) |
| Include Featured Image | Adds featured image as embed |
| Use Rich Embed | Toggle formatted embed vs. plain-text message |
| Embed Color | Accent color for the embed sidebar |
| Timeout / Retries | Reliability controls |
| Message Template | Markdown-ready content, used as the embed description or full message |
| Notify on View Milestones | Enable Discord alerts when a post's view count crosses a threshold (requires Init View Count) |
| View Milestones | Comma-separated view counts (e.g. `1000, 5000, 10000`) |
| Milestone Message Template | Separate template for milestone alerts, with `{views}`, `{views_short}`, `{milestone}` placeholders |
| WooCommerce section | Dedicated webhook, events, statuses, order thresholds, product options, privacy and one template per store event (requires WooCommerce) |
| Admin Alerts section | Dedicated private webhook, username/avatar, color, role mention and the list of admin events to send (comments, sign-ups, passwords, updates, fatal errors…) |

The settings screen also shows a **Delivery Log** with the outcome of your most recent notifications.

Role IDs can be configured in:

- Posts → Categories → Edit  
- Posts → Tags → Edit  

Example mention result:

<@&123456789012345678> New post published!

== Filters for Developers ==

`init_plugin_suite_pulse_for_discord_payload`  
Modify the final webhook payload before sending.  
Params: `array $payload`, `int $post_id`, `string $context`

`init_plugin_suite_pulse_for_discord_milestone_payload`  
Modify the webhook payload for a milestone notification before sending.  
Params: `array $payload`, `int $post_id`, `int $views`, `int $milestone`

`init_plugin_suite_pulse_for_discord_wc_payload`  
Modify the payload of a WooCommerce notification before sending.  
Params: `array $payload`, `string $event` (`new_order`, `status`, `refund`, `low_stock`, `out_of_stock`, `back_in_stock`, `review`), `int $object_id`, `array $extra`

`init_plugin_suite_pulse_for_discord_wc_order_placeholders`  
Add or change placeholders of WooCommerce order templates.  
Params: `array $placeholders`, `WC_Order $order`, `array $extra`

`init_plugin_suite_pulse_for_discord_wc_new_order_statuses`  
Order statuses that count as a "new order" (default: `processing`, `on-hold`, `completed`).

`init_plugin_suite_pulse_for_discord_admin_events`  
Add, remove or relabel the events listed in the Admin Alerts section. Params: `array $events` (`key => array( 'label', 'description', 'default' )`). Report a custom event with `init_plugin_suite_pulse_for_discord_admin_notify( $event, $title, $description, $fields, $url, $color )`.

`init_plugin_suite_pulse_for_discord_admin_item`  
Modify an Admin Alert before it is queued, or return `false` to cancel it. Params: `array $item`, `string $event`

`init_plugin_suite_pulse_for_discord_admin_payload`  
Modify the final webhook payload of an Admin Alert before sending. Params: `array $payload`, `array $item`

`init_plugin_suite_pulse_for_discord_placeholders`  
Add placeholders to the publish/update post template. Params: `array $placeholders`, `WP_Post $post`

`init_plugin_suite_pulse_for_discord_webhook_targets`  
Change the webhook destinations resolved for a post. Params: `array $targets`, `int $post_id`, `array $opts`

`init_plugin_suite_pulse_for_discord_taxonomies`  
Taxonomies that get Role ID / per-term webhook fields (default: `category`, `post_tag`; plus `product_cat`, `product_tag` with WooCommerce).

`init_plugin_suite_pulse_for_discord_defer_dispatch`  
Return `true` to send a post's publish/update notification at the end of the request instead of immediately. Params: `bool $defer`, `WP_Post $post`, `string $context`

Example:

add_filter('init_plugin_suite_pulse_for_discord_payload', function($payload) {
    $payload['content'] .= "\nCustom footer";
    return $payload;
});

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`
2. Activate via **Plugins → Init Pulse For Discord**
3. Go to **Settings → Init Pulse For Discord** and paste your webhook URL
4. Optional: Assign Discord Role IDs to categories & tags

== Screenshots ==

1. Global settings — main webhook, identity, post types, embed style and message template
2. WooCommerce settings — dedicated store webhook, store events, thresholds and templates
3. Admin Alerts settings — dedicated private admin webhook and the list of admin events to send
4. Category/Tag edit screen with Role ID and per-term webhook inputs
5. Delivery Log with recent webhook delivery history

== Frequently Asked Questions ==

= Does it support Custom Post Types (CPT)? =  
Yes. Go to **Settings → Init Pulse For Discord → Post Types** and check any public post type you want to notify for (standard posts, pages, WooCommerce products, or any custom type).

= Can I test my webhook without publishing a post? =  
Yes — use the **Send Test Message** button next to the Webhook URL field. It sends a sample message using whatever is currently in the form, even before you save.

= Where can I see if a notification failed to send? =  
The **Delivery Log** section at the bottom of the settings screen shows the most recent deliveries with their status and error detail, if any.

= Can I send different messages for different categories? =  
The message template itself is shared, but you can tailor mentions by assigning different role IDs to categories/tags, and route posts in a given category/tag to a completely different Discord channel — see the next question.

= Can I send one category to a different Discord channel? =  
Yes. Open that **Category** or **Tag** and fill in its own "Discord Webhook URL" (with an optional Username/Avatar override). By default posts in that term are sent there *in addition to* the global webhook; enable "Only send to this webhook" on the term if you want them to skip the global webhook entirely. A post that belongs to several terms with their own webhooks notifies every one of them.

= Can I use the webhook without role mentions? =  
Yes — simply leave the Role ID fields empty.

= Can I stop a specific post from being sent to Discord? =  
Yes. On the post edit screen, tick **"Do not send this post to Discord"** in the Discord Notification box before publishing. It also covers that post's future Hot Post Milestones alerts. Once a post is published, the checkbox stays available only if "Notify on post update" is enabled — otherwise there's nothing left for it to suppress.

= What are Admin Alerts? =
An optional section that sends site-administration events — new comments, new user registrations, password changes, automatic update results, fatal errors and more — to a dedicated Discord webhook. Go to **Settings → Init Pulse For Discord → Admin Alerts**, enable it, paste the webhook of a private channel and tick the events you want. Use **Send Test Message** to verify the channel.

= Why don't Admin Alerts use my global webhook? =
On purpose. These events (sign-ups, password changes, fatal errors…) are sensitive, and a global webhook is often a public or community channel. Admin Alerts are only sent to their own webhook; only the Username/Avatar fall back to the global ones.

= What data do Admin Alerts send to Discord? =
Only what is needed to recognise the event: usernames, roles, comment author name and a short excerpt, post titles, plugin/theme names and a fatal error summary. Email addresses, IP addresses, passwords, password reset links and recovery mode links are never sent. Comment text can't trigger `@everyone` or user mentions.

= Are Admin Alerts sent instantly? =
By default they are queued and sent in the background through WP-Cron, so the visitor who commented or registered never waits for Discord. You can turn this off to send immediately. Fatal errors are always sent immediately. If WP-Cron is disabled on your site (`DISABLE_WP_CRON`), make sure a real server cron calls `wp-cron.php`, or turn background sending off.

= Does this plugin override or remove publish hooks? =  
No. **It never removes actions or filters.**  
Everything is additive and safe-by-default.

= What is "Hot Post Milestones" and do I need another plugin for it? =  
It's an optional feature that sends a Discord alert when a post's total view count crosses a threshold you configure (e.g. 1,000 views). It requires the free [Init View Count](https://wordpress.org/plugins/init-view-count/) plugin to be active, since that's what actually counts the views. If Init View Count isn't installed, the setting is simply inactive (with a link to get it) — nothing breaks, and no other feature of Init Pulse For Discord is affected.

= I installed Init View Count after configuring milestones — do I need to re-save settings? =  
No. The connection is checked automatically on every page load, so milestone notifications start working as soon as Init View Count is active — no re-save needed.

= Does it work with WooCommerce? =  
Yes. Go to **Settings → Init Pulse For Discord → WooCommerce**, enable the section, optionally paste a dedicated webhook for your store channel, and pick the events you want: new orders, status changes, refunds, stock alerts and reviews. Product publish/update notifications also get price, SKU and stock details. If WooCommerce is not installed, the section stays dimmed and disabled.

= Will WooCommerce notifications slow down checkout? =  
No. By default, store events are queued and sent in the background through Action Scheduler, which ships with WooCommerce. You can turn this off in the WooCommerce section if you prefer immediate delivery.

= What customer data is sent to Discord? =  
Only what your templates use: order number, totals, items, payment/shipping method, city and country, and the customer's first name with a shortened last name (configurable). Email addresses, phone numbers and street addresses are never sent.

= Is it compatible with HPOS (High-Performance Order Storage)? =  
Yes. Orders are only accessed through the WooCommerce CRUD API, and compatibility with HPOS and the Cart/Checkout blocks is declared.

== External services ==

This plugin sends data to **Discord** (https://discord.com) through the webhook URL(s) you configure, which is the whole purpose of the plugin. Nothing is sent until you enter a webhook URL and enable notifications.

* **What is sent and when:** when a tracked post is published/updated or reaches a view milestone, its title, link, excerpt, author, terms and featured image URL (as used by your template). When the WooCommerce section is enabled and a store event happens (order, status change, refund, stock change, approved review), the order/product details used by your templates — never customer email addresses, phone numbers or street addresses.
* **Admin Alerts (optional, off by default):** when enabled, selected administration events — a new or held comment (author name and short excerpt, post title), a new user (username, role), a password change or reset request (username), automatic update results (plugin/theme names, versions), a fatal error summary, a confirmed privacy request (request ID) — are sent to the dedicated Admin Webhook. Never email addresses, IP addresses, passwords, or reset/recovery links.
* **Service provider:** Discord Inc. — [Terms of Service](https://discord.com/terms), [Privacy Policy](https://discord.com/privacy).

== Changelog ==

= 1.8 – December 14, 2026 =
* Added: **Admin Alerts** — a new settings section that sends site-administration events (the ones WordPress core usually emails you about) to a **dedicated admin webhook**, with its own Username/Avatar, embed color and role mention (falls back to the global Username/Avatar when left blank) and a "Send Test Message" button.
* Added: Selectable admin events — **new comments**, **comments awaiting moderation**, **new user registrations**, **password changed**, **password reset requested**, **site admin email changed**, **automatic updates completed** (core, plugins, themes, translations — failures highlighted), **fatal errors** (recovery mode) and **privacy requests confirmed**.
* Added: Sensible defaults — the events core also emails the admin about are on out of the box; "Password reset requested" and "Site admin email changed" are opt-in.
* Added: **Privacy-first by design** — Admin Alerts never fall back to the global webhook, and email addresses, IP addresses, passwords, reset links and recovery links are never sent. Untrusted text (comments, names) is escaped and `allowed_mentions` is locked down, so it can never ping `@everyone` or users.
* Added: Background delivery through WP-Cron (on by default), so commenting and registering are never slowed down; fatal errors are always sent immediately.
* Added: Admin Alerts are recorded in the Delivery Log (prefixed with `[Admin]`).
* Added: Developer filters `init_plugin_suite_pulse_for_discord_admin_events`, `..._admin_item`, `..._admin_payload`.
* Improved: Uninstall now also removes the Admin Alerts options and any pending queued alerts; "External services" section of this readme updated.
* No breaking changes — Admin Alerts are off by default, so existing sites behave exactly as before.

= 1.7 – December 9, 2026 =
* Fixed: **Featured image missing from Discord notifications** on some sites. Publish/update notifications were built the moment the post status changed — before the featured image was saved when a post is published through the block editor in a single save, or created by an importer/auto-post plugin. The embed was then sent without an image. Notifications are now sent at the end of the request, once the featured image, terms and meta have been saved.
* Fixed: **Duplicate Discord messages when publishing or updating from the block editor** with "Notify on post update" enabled. The block editor saves a post through the REST API and then sends a second request to save classic meta boxes, which was treated as an extra update. That follow-up request is now ignored; the Classic Editor was never affected.
* Changed: The `init_plugin_suite_pulse_for_discord_defer_dispatch` filter now defaults to `true` for all post types (previously only integrations such as WooCommerce enabled it). Return `false` from it to restore immediate dispatch.
* No breaking changes — notification content, templates and routing are unchanged.

= 1.6 – December 4, 2026 =
* Added: **WooCommerce integration** — its own settings section with a dedicated webhook (own Username/Avatar, embed color and role mention; falls back to the global webhook/identity when left blank) and a "Send Test Message" button.
* Added: Store events — **new orders** (minimum order total filter, **high-value order** highlight with its own role), **order status changes** (selectable statuses), **refunds** (full/partial), **low stock / out of stock / back in stock**, and **approved product reviews** — each with its own message template and placeholders.
* Added: Product publish/update notifications now support `{price}`, `{regular_price}`, `{sale_price}`, `{sku}`, `{stock_status}`, `{stock_quantity}`, `{product_categories}`, `{product_tags}`, Price/Stock/SKU embed fields, and optional routing to the WooCommerce webhook.
* Added: Discord Role ID and per-term webhook fields on **Product categories** and **Product tags**.
* Added: Background delivery of store events through Action Scheduler (on by default), so checkout is never slowed down.
* Added: Privacy defaults — customer last names are shortened, and emails, phones and street addresses are never sent.
* Added: HPOS and Cart/Checkout blocks compatibility declarations.
* Added: When WooCommerce isn't active, the section is dimmed (and disabled) with a notice; previously saved values are preserved.
* Fixed: Product publish/update notifications are now sent once WooCommerce has finished saving the product (correct price/SKU/stock, and no duplicate publish + update message from the same save).
* Added: Developer filters `init_plugin_suite_pulse_for_discord_wc_payload`, `..._wc_order_placeholders`, `..._wc_new_order_statuses`, `..._placeholders`, `..._webhook_targets`, `..._taxonomies`, `..._defer_dispatch`.
* Improved: Uninstall now also removes per-term webhook meta, the per-post opt-out flag and all WooCommerce data; "External services" section added to this readme.
* No breaking changes — sites without WooCommerce behave exactly as before.

= 1.5 – September 14, 2026 =
* Added: **Per-post "Do not send to Discord"** checkbox — opt an individual post out of every Discord notification (publish/update, and any future Hot Post Milestones alerts) for that post only.
* The checkbox is shown on the post edit screen while the post hasn't been published yet; once published, it stays visible only if "Notify on post update" is enabled, since that's the only remaining notification left for it to suppress.
* No breaking changes — posts are notified exactly as before unless this checkbox is explicitly ticked.

= 1.4 – September 13, 2026 =
* Added: **Per-Category/Tag Webhook** — set a dedicated Discord Webhook URL (with its own Username/Avatar override) directly on any Category or Tag edit screen.
* Added: **"Only send to this webhook"** per-term switch — when enabled, posts in that term skip the global webhook and are sent only to the term's own webhook.
* Changed: A post belonging to several categories/tags with their own webhooks now notifies each one (deduplicated by webhook URL), in addition to the global webhook unless a matching term opts out of it.
* Changed: Hot Post Milestone notifications now respect the same per-term webhook routing as publish/update notifications.
* Changed: The Delivery Log now records a separate entry per destination webhook when a post routes to more than one, making multi-webhook setups easier to troubleshoot.
* No breaking changes — sites that don't configure any per-term webhook keep sending to the global webhook exactly as before.

= 1.3 – September 1, 2026 =
* Fixed: The shared checkbox sanitizer treated any present value as enabled, causing every unchecked checkbox to be saved as `1` on the first save. Tightened to require an explicit `'1'` before treating a checkbox as on.

= 1.2 – August 4, 2026 =
- Added: **Hot Post Milestones** — optional cross-plugin integration with Init View Count. Sends a Discord notification (with its own message template) when a tracked post's total view count crosses a configured threshold. Each milestone fires once per post.
  - Soft dependency only: detected via `defined('INIT_PLUGIN_SUITE_VIEW_COUNT_VERSION')` on `plugins_loaded` (priority 20), so plugin load order never matters and nothing errors if Init View Count is inactive or later deactivated.
  - When Init View Count isn't active, the settings screen shows a notice with a link to it; fields remain configurable and take effect automatically once the plugin is installed.
- Added: `init_plugin_suite_pulse_for_discord_milestone_payload` filter for developers to customize the milestone webhook payload.

= 1.1 – July 14, 2026 =
- Added: Custom Post Type support — select which post types trigger notifications
- Added: Rich Discord embeds (title, description, color, footer, timestamp) with a plain-text fallback toggle
- Added: "Send Test Message" button on the settings screen
- Added: Delivery Log — rolling snapshot of recent deliveries, stored with `autoload = no`
- Added: Extra template placeholders — `{author}`, `{categories}`, `{tags}`, `{post_type}`, `{date}`
- Changed: "Notify On" labels are now generic (no longer hardcoded to "post")
- No breaking changes — existing webhook, template, and role settings are preserved as-is

= 1.0 – November 12, 2025 =  
- Initial release  
- Publish/update notifications  
- Role-ID fields for categories & tags  
- Template placeholders: `{title}`, `{title_url}`, `{url}`, `{excerpt}`, `{site_name}`  
- Featured image embed support  
- Timeout + retry logic (includes 429 Retry-After handling)  
- Small, efficient, and avoids overriding core/hooks  

== License ==

This plugin is licensed under the GPLv2 or later.  
You are free to use, modify, and distribute it under the same license.
