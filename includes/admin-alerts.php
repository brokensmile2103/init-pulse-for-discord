<?php
/**
 * Admin Alerts
 *
 * Optional module that sends site-administration events — the ones WordPress
 * core normally reports by email — to a DEDICATED Discord webhook:
 * - New comments and comments awaiting moderation.
 * - New user registrations.
 * - Password changes and password reset requests.
 * - Site admin email changes.
 * - Automatic update results (core, plugins, themes, translations).
 * - Fatal errors (WordPress recovery mode).
 * - Confirmed privacy requests (personal data export / erasure).
 *
 * Privacy-first by design:
 * - These alerts NEVER fall back to the global webhook: sensitive events must
 *   not leak into a public or community channel by accident.
 * - Email addresses, IP addresses, passwords, reset links and recovery links
 *   are never sent.
 * - Untrusted text (comment content, names) is escaped and cannot trigger
 *   mentions (allowed_mentions is locked down on every payload).
 *
 * Events are delivered in the background through WP-Cron by default, so the
 * request that caused them (a visitor commenting, registering...) is never
 * slowed down by Discord.
 *
 * @package Init_Pulse_For_Discord
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_ADMIN_PREFIX' ) ) {
	define( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_ADMIN_PREFIX', 'init_plugin_suite_pulse_for_discord_admin_' );
}

// WP-Cron hook used for background delivery.
if ( ! defined( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_ADMIN_ASYNC_HOOK' ) ) {
	define( 'INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_ADMIN_ASYNC_HOOK', 'init_plugin_suite_pulse_for_discord_admin_async' );
}

// ==========================================================
// Events & settings helpers
// ==========================================================

/**
 * Events an admin can choose from.
 *
 * Each event: label, description, default (whether it is on out of the box —
 * on for the events core also emails the site admin about).
 *
 * @return array[] Event key => array{label:string, description:string, default:bool}.
 */
function init_plugin_suite_pulse_for_discord_admin_events() {
	$events = array(
		'comment_new'            => array(
			'label'       => __( 'New comment', 'init-pulse-for-discord' ),
			'description' => __( 'A comment, pingback or trackback is published.', 'init-pulse-for-discord' ),
			'default'     => true,
		),
		'comment_moderation'     => array(
			'label'       => __( 'Comment awaiting moderation', 'init-pulse-for-discord' ),
			'description' => __( 'A comment is held for approval.', 'init-pulse-for-discord' ),
			'default'     => true,
		),
		'user_register'          => array(
			'label'       => __( 'New user registration', 'init-pulse-for-discord' ),
			'description' => __( 'A user account is created (by sign-up or by an administrator).', 'init-pulse-for-discord' ),
			'default'     => true,
		),
		'password_changed'       => array(
			'label'       => __( 'Password changed', 'init-pulse-for-discord' ),
			'description' => __( 'A user changes their password, or sets a new one with a reset link.', 'init-pulse-for-discord' ),
			'default'     => true,
		),
		'password_reset_request' => array(
			'label'       => __( 'Password reset requested', 'init-pulse-for-discord' ),
			'description' => __( 'Someone requests a password reset link (can be noisy on busy sites).', 'init-pulse-for-discord' ),
			'default'     => false,
		),
		'admin_email_changed'    => array(
			'label'       => __( 'Site admin email changed', 'init-pulse-for-discord' ),
			'description' => __( 'The administration email address in Settings → General is changed.', 'init-pulse-for-discord' ),
			'default'     => false,
		),
		'auto_updates'           => array(
			'label'       => __( 'Automatic updates completed', 'init-pulse-for-discord' ),
			'description' => __( 'Results of background updates for core, plugins, themes and translations.', 'init-pulse-for-discord' ),
			'default'     => true,
		),
		'fatal_error'            => array(
			'label'       => __( 'Fatal error (recovery mode)', 'init-pulse-for-discord' ),
			'description' => __( 'WordPress detects a fatal error and sends its recovery mode email.', 'init-pulse-for-discord' ),
			'default'     => true,
		),
		'privacy_request'        => array(
			'label'       => __( 'Privacy request confirmed', 'init-pulse-for-discord' ),
			'description' => __( 'A user confirms a personal data export or erasure request.', 'init-pulse-for-discord' ),
			'default'     => true,
		),
	);

	/**
	 * Filter the list of selectable admin alert events.
	 *
	 * A custom event shows up in the settings screen and can be sent with
	 * init_plugin_suite_pulse_for_discord_admin_notify().
	 *
	 * @param array[] $events Event key => array{label, description, default}.
	 */
	$events = apply_filters( 'init_plugin_suite_pulse_for_discord_admin_events', $events );

	return is_array( $events ) ? $events : array();
}

/**
 * Default value of every Admin Alerts setting (option name without prefix => default).
 *
 * @return array
 */
function init_plugin_suite_pulse_for_discord_admin_defaults() {
	$default_events = array();
	foreach ( init_plugin_suite_pulse_for_discord_admin_events() as $key => $event ) {
		if ( ! empty( $event['default'] ) ) {
			$default_events[] = $key;
		}
	}

	return array(
		'enable'      => '0',
		'webhook_url' => '',
		'username'    => '',
		'avatar'      => '',
		'embed_color' => '#F59E0B',
		'role_id'     => '',
		'events'      => $default_events,
		'background'  => '1',
	);
}

/**
 * Read one Admin Alerts setting, falling back to its default.
 *
 * @param string $key Setting key without prefix.
 * @return mixed
 */
function init_plugin_suite_pulse_for_discord_admin_get( $key ) {
	$defaults = init_plugin_suite_pulse_for_discord_admin_defaults();
	$default  = isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';

	return get_option( INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_ADMIN_PREFIX . $key, $default );
}

/**
 * Whether Admin Alerts are switched on: the plugin's master switch, the Admin
 * Alerts switch, and a dedicated webhook URL.
 *
 * @return bool
 */
function init_plugin_suite_pulse_for_discord_admin_enabled() {
	return '1' === get_option( 'init_plugin_suite_pulse_for_discord_enable', '0' )
		&& '1' === (string) init_plugin_suite_pulse_for_discord_admin_get( 'enable' )
		&& '' !== trim( (string) init_plugin_suite_pulse_for_discord_admin_get( 'webhook_url' ) );
}

/**
 * Whether an event should be reported right now (module enabled + event selected).
 *
 * @param string $event Event key.
 * @return bool
 */
function init_plugin_suite_pulse_for_discord_admin_should_notify( $event ) {
	if ( ! init_plugin_suite_pulse_for_discord_admin_enabled() ) {
		return false;
	}

	return in_array( $event, (array) init_plugin_suite_pulse_for_discord_admin_get( 'events' ), true );
}

// ==========================================================
// Settings registration
// ==========================================================

/**
 * Sanitize a checkbox value.
 *
 * @param mixed $value Raw value.
 * @return string '1' or '0'.
 */
function init_plugin_suite_pulse_for_discord_admin_sanitize_bool( $value ) {
	return ( isset( $value ) && '1' === $value ) ? '1' : '0';
}

/**
 * Sanitize the embed color.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_admin_sanitize_color( $value ) {
	$color = sanitize_hex_color( (string) $value );
	return $color ? $color : '#F59E0B';
}

/**
 * Keep only digits of a Discord role ID.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_admin_sanitize_role( $value ) {
	return preg_replace( '/\D+/', '', (string) $value );
}

/**
 * Keep only known event keys.
 *
 * @param mixed $value Raw value.
 * @return string[]
 */
function init_plugin_suite_pulse_for_discord_admin_sanitize_events( $value ) {
	if ( ! is_array( $value ) ) {
		return array();
	}

	$valid = array_keys( init_plugin_suite_pulse_for_discord_admin_events() );
	$clean = array();

	foreach ( $value as $event ) {
		if ( ! is_scalar( $event ) ) {
			continue;
		}
		$event = sanitize_key( $event );
		if ( in_array( $event, $valid, true ) ) {
			$clean[] = $event;
		}
	}

	return array_values( array_unique( $clean ) );
}

/**
 * Register the Admin Alerts settings (same option group as the main form).
 */
function init_plugin_suite_pulse_for_discord_admin_register_settings() {
	$group    = INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_OPTION;
	$prefix   = INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_ADMIN_PREFIX;
	$defaults = init_plugin_suite_pulse_for_discord_admin_defaults();

	$callbacks = array(
		'enable'      => 'init_plugin_suite_pulse_for_discord_admin_sanitize_bool',
		'webhook_url' => 'esc_url_raw',
		'username'    => 'sanitize_text_field',
		'avatar'      => 'esc_url_raw',
		'embed_color' => 'init_plugin_suite_pulse_for_discord_admin_sanitize_color',
		'role_id'     => 'init_plugin_suite_pulse_for_discord_admin_sanitize_role',
		'events'      => 'init_plugin_suite_pulse_for_discord_admin_sanitize_events',
		'background'  => 'init_plugin_suite_pulse_for_discord_admin_sanitize_bool',
	);

	foreach ( $callbacks as $key => $callback ) {
		$args = array(
			'sanitize_callback' => $callback,
			'default'           => $defaults[ $key ],
		);
		if ( 'events' === $key ) {
			$args['type'] = 'array';
		}
		register_setting( $group, $prefix . $key, $args );
	}
}
add_action( 'admin_init', 'init_plugin_suite_pulse_for_discord_admin_register_settings' );

// ==========================================================
// Settings UI
// ==========================================================

/**
 * Render the Admin Alerts rows inside the main settings table (called from
 * includes/settings-page.php).
 */
function init_plugin_suite_pulse_for_discord_admin_render_settings_rows() {
	$prefix = INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_ADMIN_PREFIX;
	$saved  = (array) init_plugin_suite_pulse_for_discord_admin_get( 'events' );
	?>
	<tr class="idh-dependent"><th colspan="2"><h2><?php esc_html_e( 'Admin Alerts', 'init-pulse-for-discord' ); ?></h2></th></tr>

	<tr class="idh-dependent">
		<th colspan="2">
			<div class="notice notice-info inline" style="margin:0 0 12px;">
				<p><?php esc_html_e( 'Send site-administration events — the ones WordPress usually emails you about — to a private Discord channel. Admin alerts are only ever sent to the dedicated webhook below and never fall back to the global webhook, so sensitive events cannot leak into a public channel.', 'init-pulse-for-discord' ); ?></p>
			</div>
		</th>
	</tr>

	<tr class="idh-dependent">
		<th scope="row"><label for="<?php echo esc_attr( $prefix . 'enable' ); ?>"><?php esc_html_e( 'Enable Admin Alerts', 'init-pulse-for-discord' ); ?></label></th>
		<td>
			<label>
				<input type="checkbox"
					name="<?php echo esc_attr( $prefix . 'enable' ); ?>"
					id="<?php echo esc_attr( $prefix . 'enable' ); ?>"
					value="1" <?php checked( init_plugin_suite_pulse_for_discord_admin_get( 'enable' ), '1' ); ?>>
				<?php esc_html_e( 'Send the selected admin events to the Admin Webhook below.', 'init-pulse-for-discord' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Requires "Enable Discord Notifications" above to be on as well.', 'init-pulse-for-discord' ); ?></p>
		</td>
	</tr>

	<tr class="idh-dependent">
		<th scope="row"><label for="<?php echo esc_attr( $prefix . 'webhook_url' ); ?>"><?php esc_html_e( 'Admin Webhook URL', 'init-pulse-for-discord' ); ?></label></th>
		<td>
			<input type="url" class="regular-text ltr"
				name="<?php echo esc_attr( $prefix . 'webhook_url' ); ?>"
				id="<?php echo esc_attr( $prefix . 'webhook_url' ); ?>"
				value="<?php echo esc_attr( init_plugin_suite_pulse_for_discord_admin_get( 'webhook_url' ) ); ?>"
				placeholder="https://discord.com/api/webhooks/XXX/YYY" />
			<button type="button" class="button init-pulse-for-discord-test-btn"
				data-context="admin"
				data-webhook="<?php echo esc_attr( $prefix . 'webhook_url' ); ?>"
				data-username="<?php echo esc_attr( $prefix . 'username' ); ?>,init_plugin_suite_pulse_for_discord_username"
				data-avatar="<?php echo esc_attr( $prefix . 'avatar' ); ?>,init_plugin_suite_pulse_for_discord_avatar"
				data-color="<?php echo esc_attr( $prefix . 'embed_color' ); ?>"
				data-result="init-pulse-for-discord-admin-test-result">
				<?php esc_html_e( 'Send Test Message', 'init-pulse-for-discord' ); ?>
			</button>
			<p class="description"><?php esc_html_e( 'A private channel only administrators can read. Required — there is no fallback to the global webhook.', 'init-pulse-for-discord' ); ?></p>
			<p><span id="init-pulse-for-discord-admin-test-result"></span></p>
		</td>
	</tr>

	<tr class="idh-dependent">
		<th scope="row"><label for="<?php echo esc_attr( $prefix . 'username' ); ?>"><?php esc_html_e( 'Username & Avatar', 'init-pulse-for-discord' ); ?></label></th>
		<td>
			<input type="text" class="regular-text"
				name="<?php echo esc_attr( $prefix . 'username' ); ?>"
				id="<?php echo esc_attr( $prefix . 'username' ); ?>"
				value="<?php echo esc_attr( init_plugin_suite_pulse_for_discord_admin_get( 'username' ) ); ?>"
				placeholder="<?php esc_attr_e( 'e.g. Admin Bot', 'init-pulse-for-discord' ); ?>" />
			<br>
			<input type="url" class="regular-text ltr" style="margin-top:6px;"
				name="<?php echo esc_attr( $prefix . 'avatar' ); ?>"
				id="<?php echo esc_attr( $prefix . 'avatar' ); ?>"
				aria-label="<?php esc_attr_e( 'Avatar URL', 'init-pulse-for-discord' ); ?>"
				value="<?php echo esc_attr( init_plugin_suite_pulse_for_discord_admin_get( 'avatar' ) ); ?>"
				placeholder="https://example.com/admin-avatar.png" />
			<p class="description"><?php esc_html_e( 'Optional. Leave blank to use the global Default Username / Avatar URL.', 'init-pulse-for-discord' ); ?></p>
		</td>
	</tr>

	<tr class="idh-dependent">
		<th scope="row"><label for="<?php echo esc_attr( $prefix . 'embed_color' ); ?>"><?php esc_html_e( 'Embed Color', 'init-pulse-for-discord' ); ?></label></th>
		<td>
			<input type="color"
				name="<?php echo esc_attr( $prefix . 'embed_color' ); ?>"
				id="<?php echo esc_attr( $prefix . 'embed_color' ); ?>"
				value="<?php echo esc_attr( init_plugin_suite_pulse_for_discord_admin_get( 'embed_color' ) ); ?>">
			<p class="description"><?php esc_html_e( 'Default accent color. Fatal errors and failed updates are always shown in red, successful updates in green.', 'init-pulse-for-discord' ); ?></p>
		</td>
	</tr>

	<tr class="idh-dependent">
		<th scope="row"><label for="<?php echo esc_attr( $prefix . 'role_id' ); ?>"><?php esc_html_e( 'Mention Role ID', 'init-pulse-for-discord' ); ?></label></th>
		<td>
			<input type="text" class="regular-text ltr"
				name="<?php echo esc_attr( $prefix . 'role_id' ); ?>"
				id="<?php echo esc_attr( $prefix . 'role_id' ); ?>"
				value="<?php echo esc_attr( init_plugin_suite_pulse_for_discord_admin_get( 'role_id' ) ); ?>"
				placeholder="123456789012345678" />
			<p class="description"><?php esc_html_e( 'Optional. Discord role mentioned on every admin alert (e.g. your admin team).', 'init-pulse-for-discord' ); ?></p>
		</td>
	</tr>

	<tr class="idh-dependent">
		<th scope="row"><?php esc_html_e( 'Admin Events', 'init-pulse-for-discord' ); ?></th>
		<td>
			<?php foreach ( init_plugin_suite_pulse_for_discord_admin_events() as $key => $event ) : ?>
				<label style="display:block;margin-bottom:6px;">
					<input type="checkbox"
						name="<?php echo esc_attr( $prefix . 'events[]' ); ?>"
						value="<?php echo esc_attr( $key ); ?>"
						<?php checked( in_array( $key, $saved, true ) ); ?>>
					<?php echo esc_html( isset( $event['label'] ) ? $event['label'] : $key ); ?>
					<?php if ( ! empty( $event['description'] ) ) : ?>
						<span class="description" style="display:block;margin-left:24px;"><?php echo esc_html( $event['description'] ); ?></span>
					<?php endif; ?>
				</label>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Choose which events are sent to the Admin Webhook.', 'init-pulse-for-discord' ); ?></p>
		</td>
	</tr>

	<tr class="idh-dependent">
		<th scope="row"><?php esc_html_e( 'Privacy & Performance', 'init-pulse-for-discord' ); ?></th>
		<td>
			<label style="display:block;margin-bottom:6px;">
				<input type="checkbox"
					name="<?php echo esc_attr( $prefix . 'background' ); ?>"
					id="<?php echo esc_attr( $prefix . 'background' ); ?>"
					value="1" <?php checked( init_plugin_suite_pulse_for_discord_admin_get( 'background' ), '1' ); ?>>
				<?php esc_html_e( 'Send admin alerts in the background (recommended)', 'init-pulse-for-discord' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Email addresses, IP addresses, passwords and reset links are never sent to Discord. Background sending uses WP-Cron, so visitors commenting or registering are never slowed down. Fatal errors are always sent immediately.', 'init-pulse-for-discord' ); ?></p>
		</td>
	</tr>
	<?php
}

// ==========================================================
// Text helpers
// ==========================================================

/**
 * Make untrusted text safe for Discord: strip tags, collapse whitespace,
 * shorten, and escape Markdown/mention syntax.
 *
 * @param mixed $text Raw text.
 * @param int   $max  Maximum length before escaping.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_admin_clean( $text, $max = 200 ) {
	// Decode entities too: WordPress stores/returns titles and comments HTML-encoded, Discord would show them literally.
	$text = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ) );

	if ( mb_strlen( $text ) > $max ) {
		$text = mb_substr( $text, 0, max( 1, $max - 3 ) ) . '...';
	}

	return preg_replace( '/([\\\\*_~|`>\[\]<])/', '\\\\$1', $text );
}

/**
 * Human-readable role names of a user.
 *
 * @param string[] $roles Role slugs.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_admin_role_label( $roles ) {
	$wp_roles = wp_roles();
	$names    = array();

	foreach ( (array) $roles as $role ) {
		$names[] = isset( $wp_roles->role_names[ $role ] ) ? translate_user_role( $wp_roles->role_names[ $role ] ) : $role;
	}

	return $names ? implode( ', ', $names ) : __( 'None', 'init-pulse-for-discord' );
}

/**
 * Who is performing the current action, as text.
 *
 * @param int $subject_id Optional user the action is about; "Themselves" when equal.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_admin_actor( $subject_id = 0 ) {
	$actor_id = get_current_user_id();

	if ( ! $actor_id ) {
		return __( 'System (no logged-in user)', 'init-pulse-for-discord' );
	}
	if ( $subject_id && (int) $subject_id === $actor_id ) {
		return __( 'The user themselves', 'init-pulse-for-discord' );
	}

	$actor = get_userdata( $actor_id );

	return $actor ? init_plugin_suite_pulse_for_discord_admin_clean( $actor->user_login, 60 ) : __( 'Unknown', 'init-pulse-for-discord' );
}

// ==========================================================
// Queue & delivery
// ==========================================================

/**
 * Report an admin event: queue it for background delivery or send it now.
 * Public so other plugins can report their own events (register them with the
 * 'init_plugin_suite_pulse_for_discord_admin_events' filter).
 *
 * @param string   $event       Event key.
 * @param string   $title       Embed title (plain text).
 * @param string   $description Embed description (already cleaned/escaped).
 * @param array[]  $fields      Optional embed fields: array{name:string, value:string, inline?:bool}.
 * @param string   $url         Optional link opened by the title.
 * @param int|null $color       Optional embed color (integer); defaults to the configured one.
 */
function init_plugin_suite_pulse_for_discord_admin_notify( $event, $title, $description = '', $fields = array(), $url = '', $color = null ) {
	if ( ! init_plugin_suite_pulse_for_discord_admin_should_notify( $event ) ) {
		return;
	}

	$item = array(
		'event'       => (string) $event,
		'title'       => (string) $title,
		'description' => (string) $description,
		'fields'      => is_array( $fields ) ? array_values( $fields ) : array(),
		'url'         => (string) $url,
		'color'       => is_int( $color ) ? $color : null,
		'time'        => gmdate( 'c' ),
		'uid'         => wp_generate_uuid4(), // Keeps WP-Cron from dropping identical events.
	);

	/**
	 * Filter an admin alert before it is queued. Return false to cancel it.
	 *
	 * @param array  $item  Event data: event, title, description, fields, url, color, time.
	 * @param string $event Event key.
	 */
	$item = apply_filters( 'init_plugin_suite_pulse_for_discord_admin_item', $item, $event );
	if ( empty( $item ) || ! is_array( $item ) ) {
		return;
	}

	// Already inside WP-Cron (e.g. automatic updates): we are in the background. Fatal errors never wait.
	$background = '1' === (string) init_plugin_suite_pulse_for_discord_admin_get( 'background' )
		&& ! wp_doing_cron()
		&& 'fatal_error' !== $event;

	if ( $background && true === wp_schedule_single_event( time(), INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_ADMIN_ASYNC_HOOK, array( $item ) ) ) {
		// Start cron at the end of this request instead of waiting for the next visit.
		if ( ! has_action( 'shutdown', 'spawn_cron' ) ) {
			add_action( 'shutdown', 'spawn_cron' );
		}
		return;
	}

	init_plugin_suite_pulse_for_discord_admin_deliver( $item );
}

/**
 * Resolve the Admin Alerts destination. Never falls back to the global webhook;
 * only the identity (username/avatar) does.
 *
 * @return array|false Target array{webhook, username, avatar} or false.
 */
function init_plugin_suite_pulse_for_discord_admin_target() {
	$webhook = trim( (string) init_plugin_suite_pulse_for_discord_admin_get( 'webhook_url' ) );
	if ( '' === $webhook ) {
		return false;
	}

	$username = trim( (string) init_plugin_suite_pulse_for_discord_admin_get( 'username' ) );
	$avatar   = trim( (string) init_plugin_suite_pulse_for_discord_admin_get( 'avatar' ) );

	return array(
		'webhook'  => $webhook,
		'username' => '' !== $username ? $username : (string) get_option( 'init_plugin_suite_pulse_for_discord_username', get_bloginfo( 'name' ) ),
		'avatar'   => '' !== $avatar ? $avatar : (string) get_option( 'init_plugin_suite_pulse_for_discord_avatar', '' ),
	);
}

/**
 * Build the Discord payload of a queued item.
 *
 * @param array $item Queued event data.
 * @return array
 */
function init_plugin_suite_pulse_for_discord_admin_build_payload( $item ) {
	$role = init_plugin_suite_pulse_for_discord_admin_sanitize_role( init_plugin_suite_pulse_for_discord_admin_get( 'role_id' ) );

	$mention = $role ? '<@&' . $role . '>' : '';
	$title   = isset( $item['title'] ) ? (string) $item['title'] : '';
	$desc    = isset( $item['description'] ) ? (string) $item['description'] : '';
	$fields  = isset( $item['fields'] ) && is_array( $item['fields'] ) ? $item['fields'] : array();
	$color   = isset( $item['color'] ) && is_int( $item['color'] )
		? $item['color']
		: hexdec( ltrim( init_plugin_suite_pulse_for_discord_admin_sanitize_color( init_plugin_suite_pulse_for_discord_admin_get( 'embed_color' ) ), '#' ) );

	if ( '1' === get_option( 'init_plugin_suite_pulse_for_discord_enable_rich_embed', '1' ) ) {
		$embed_fields = array();
		foreach ( array_slice( $fields, 0, 25 ) as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['name'], $field['value'] ) ) {
				continue;
			}
			$embed_fields[] = array(
				'name'   => mb_substr( (string) $field['name'], 0, 256 ),
				'value'  => mb_substr( (string) $field['value'], 0, 1024 ),
				'inline' => ! empty( $field['inline'] ),
			);
		}

		$embed = array(
			'type'        => 'rich',
			'title'       => mb_substr( $title, 0, 256 ),
			'description' => mb_substr( $desc, 0, 2048 ),
			'color'       => $color,
			'footer'      => array( 'text' => mb_substr( get_bloginfo( 'name' ), 0, 2048 ) ),
			'timestamp'   => isset( $item['time'] ) ? (string) $item['time'] : gmdate( 'c' ),
		);
		if ( ! empty( $item['url'] ) ) {
			$embed['url'] = esc_url_raw( $item['url'] );
		}
		if ( $embed_fields ) {
			$embed['fields'] = $embed_fields;
		}

		$payload = array(
			'content' => $mention,
			'embeds'  => array( $embed ),
		);
	} else {
		$lines = array( '**' . $title . '**' );
		if ( '' !== $desc ) {
			$lines[] = $desc;
		}
		foreach ( $fields as $field ) {
			if ( is_array( $field ) && isset( $field['name'], $field['value'] ) ) {
				$lines[] = '**' . $field['name'] . ':** ' . $field['value'];
			}
		}
		if ( ! empty( $item['url'] ) ) {
			$lines[] = esc_url_raw( $item['url'] );
		}

		$content = implode( "\n", $lines );
		$payload = array( 'content' => mb_substr( $mention ? $mention . "\n" . $content : $content, 0, 2000 ) );
	}

	// Untrusted text (comments, names) must never ping anyone: only the configured role may be mentioned.
	$payload['allowed_mentions'] = array(
		'parse' => array(),
		'roles' => $role ? array( $role ) : array(),
	);

	/**
	 * Filter the payload of an admin alert before it is sent.
	 *
	 * @param array $payload Discord webhook payload (username/avatar are added later).
	 * @param array $item    Queued event data.
	 */
	$payload = apply_filters( 'init_plugin_suite_pulse_for_discord_admin_payload', $payload, $item );

	return is_array( $payload ) ? $payload : array();
}

/**
 * Deliver one admin alert and record it in the Delivery Log.
 * Also the WP-Cron callback for background delivery.
 *
 * @param array $item Queued event data.
 */
function init_plugin_suite_pulse_for_discord_admin_deliver( $item ) {
	if ( ! is_array( $item ) || empty( $item['event'] ) || ! init_plugin_suite_pulse_for_discord_admin_enabled() ) {
		return;
	}

	$target = init_plugin_suite_pulse_for_discord_admin_target();
	if ( ! $target ) {
		return;
	}

	$payload = init_plugin_suite_pulse_for_discord_admin_build_payload( $item );
	if ( empty( $payload ) ) {
		return;
	}

	$payload['username'] = $target['username'];
	if ( '' !== $target['avatar'] ) {
		$payload['avatar_url'] = esc_url_raw( $target['avatar'] );
	}

	// A crashing site should not wait on retries.
	$retry = 'fatal_error' === $item['event'] ? 0 : absint( get_option( 'init_plugin_suite_pulse_for_discord_retry', 1 ) );

	$result = init_plugin_suite_pulse_for_discord_send_webhook(
		$target['webhook'],
		$payload,
		absint( get_option( 'init_plugin_suite_pulse_for_discord_timeout', 8 ) ),
		$retry
	);

	init_plugin_suite_pulse_for_discord_add_log_entry(
		array(
			'context' => 'admin_' . sanitize_key( $item['event'] ),
			'post_id' => 0,
			'title'   => '[Admin] ' . ( isset( $item['title'] ) ? wp_strip_all_tags( (string) $item['title'] ) : $item['event'] ),
			'status'  => is_wp_error( $result ) ? 'error' : 'success',
			'message' => is_wp_error( $result ) ? $result->get_error_message() : __( 'Delivered', 'init-pulse-for-discord' ),
		)
	);
}
add_action( INIT_PLUGIN_SUITE_PULSE_FOR_DISCORD_ADMIN_ASYNC_HOOK, 'init_plugin_suite_pulse_for_discord_admin_deliver' );

// ==========================================================
// Event: comments
// ==========================================================

/**
 * New comment saved: published, or held for moderation.
 *
 * @param int        $comment_id Comment ID.
 * @param int|string $approved   1, 0 or 'spam'.
 */
function init_plugin_suite_pulse_for_discord_admin_on_comment_post( $comment_id, $approved ) {
	if ( 1 === $approved || '1' === $approved ) {
		$event = 'comment_new';
	} elseif ( 0 === $approved || '0' === $approved ) {
		$event = 'comment_moderation';
	} else {
		return; // Spam or trash.
	}

	if ( ! init_plugin_suite_pulse_for_discord_admin_should_notify( $event ) ) {
		return;
	}

	$comment = get_comment( $comment_id );
	if ( ! $comment ) {
		return;
	}

	// Product reviews and other comment types (e.g. WooCommerce order notes) have their own handling.
	if ( ! in_array( $comment->comment_type, array( 'comment', '', 'pingback', 'trackback' ), true ) ) {
		return;
	}

	// Moderators replying to comments do not need to be told about their own replies.
	if ( $comment->user_id && user_can( (int) $comment->user_id, 'moderate_comments' ) ) {
		return;
	}

	$post_title = init_plugin_suite_pulse_for_discord_admin_clean( get_the_title( $comment->comment_post_ID ), 120 );
	$type       = 'comment' === $comment->comment_type || '' === $comment->comment_type
		? __( 'comment', 'init-pulse-for-discord' )
		: $comment->comment_type;
	$author     = '' !== $comment->comment_author ? $comment->comment_author : __( 'Anonymous', 'init-pulse-for-discord' );

	if ( 'comment_new' === $event ) {
		/* translators: %s: comment type (comment, pingback or trackback). */
		$title = sprintf( __( 'New %s', 'init-pulse-for-discord' ), $type );
		$url   = get_comment_link( $comment );
	} else {
		/* translators: %s: comment type (comment, pingback or trackback). */
		$title = sprintf( __( 'Awaiting moderation: %s', 'init-pulse-for-discord' ), $type );
		$url   = admin_url( 'comment.php?action=editcomment&c=' . (int) $comment->comment_ID );
	}

	init_plugin_suite_pulse_for_discord_admin_notify(
		$event,
		$title,
		'> ' . init_plugin_suite_pulse_for_discord_admin_clean( $comment->comment_content, 400 ),
		array(
			array(
				'name'   => __( 'Author', 'init-pulse-for-discord' ),
				'value'  => init_plugin_suite_pulse_for_discord_admin_clean( $author, 100 ),
				'inline' => true,
			),
			array(
				'name'   => __( 'Post', 'init-pulse-for-discord' ),
				'value'  => '' !== $post_title ? $post_title : '#' . (int) $comment->comment_post_ID,
				'inline' => true,
			),
		),
		$url
	);
}
add_action( 'comment_post', 'init_plugin_suite_pulse_for_discord_admin_on_comment_post', 10, 2 );

// ==========================================================
// Events: users & passwords
// ==========================================================

/**
 * Admin URL of a user's edit screen (get_edit_user_link() depends on the
 * current user's capabilities, which a visitor registering does not have).
 *
 * @param int $user_id User ID.
 * @return string
 */
function init_plugin_suite_pulse_for_discord_admin_user_url( $user_id ) {
	return add_query_arg( 'user_id', (int) $user_id, self_admin_url( 'user-edit.php' ) );
}

/**
 * New user account.
 *
 * @param int $user_id User ID.
 */
function init_plugin_suite_pulse_for_discord_admin_on_user_register( $user_id ) {
	if ( ! init_plugin_suite_pulse_for_discord_admin_should_notify( 'user_register' ) ) {
		return;
	}

	$user = get_userdata( $user_id );
	if ( ! $user ) {
		return;
	}

	init_plugin_suite_pulse_for_discord_admin_notify(
		'user_register',
		__( 'New user registration', 'init-pulse-for-discord' ),
		/* translators: %s: username. */
		sprintf( __( '**%s** has just registered.', 'init-pulse-for-discord' ), init_plugin_suite_pulse_for_discord_admin_clean( $user->user_login, 60 ) ),
		array(
			array(
				'name'   => __( 'Username', 'init-pulse-for-discord' ),
				'value'  => init_plugin_suite_pulse_for_discord_admin_clean( $user->user_login, 60 ),
				'inline' => true,
			),
			array(
				'name'   => __( 'Role', 'init-pulse-for-discord' ),
				'value'  => init_plugin_suite_pulse_for_discord_admin_clean( init_plugin_suite_pulse_for_discord_admin_role_label( $user->roles ), 100 ),
				'inline' => true,
			),
			array(
				'name'   => __( 'Created by', 'init-pulse-for-discord' ),
				'value'  => get_current_user_id() ? init_plugin_suite_pulse_for_discord_admin_actor( $user->ID ) : __( 'Self-registration', 'init-pulse-for-discord' ),
				'inline' => true,
			),
		),
		init_plugin_suite_pulse_for_discord_admin_user_url( $user->ID ),
		0x2ECC71
	);
}
add_action( 'user_register', 'init_plugin_suite_pulse_for_discord_admin_on_user_register', 10, 1 );

/**
 * Report a password change.
 *
 * @param WP_User $user   User whose password changed.
 * @param string  $source Where it happened (already translated).
 * @param string  $actor  Optional. Who did it (already translated); defaults to the current user.
 */
function init_plugin_suite_pulse_for_discord_admin_password_changed( $user, $source, $actor = '' ) {
	init_plugin_suite_pulse_for_discord_admin_notify(
		'password_changed',
		__( 'Password changed', 'init-pulse-for-discord' ),
		/* translators: %s: username. */
		sprintf( __( 'The password of **%s** was changed.', 'init-pulse-for-discord' ), init_plugin_suite_pulse_for_discord_admin_clean( $user->user_login, 60 ) ),
		array(
			array(
				'name'   => __( 'Username', 'init-pulse-for-discord' ),
				'value'  => init_plugin_suite_pulse_for_discord_admin_clean( $user->user_login, 60 ),
				'inline' => true,
			),
			array(
				'name'   => __( 'Via', 'init-pulse-for-discord' ),
				'value'  => $source,
				'inline' => true,
			),
			array(
				'name'   => __( 'Changed by', 'init-pulse-for-discord' ),
				'value'  => '' !== $actor ? $actor : init_plugin_suite_pulse_for_discord_admin_actor( $user->ID ),
				'inline' => true,
			),
		),
		init_plugin_suite_pulse_for_discord_admin_user_url( $user->ID ),
		0xE67E22
	);
}

/**
 * Password set through a password reset link.
 *
 * @param WP_User $user User object.
 */
function init_plugin_suite_pulse_for_discord_admin_on_password_reset( $user ) {
	if ( ! $user instanceof WP_User || ! init_plugin_suite_pulse_for_discord_admin_should_notify( 'password_changed' ) ) {
		return;
	}

	init_plugin_suite_pulse_for_discord_admin_password_changed( $user, __( 'Reset link', 'init-pulse-for-discord' ), __( 'The user themselves', 'init-pulse-for-discord' ) );
}
add_action( 'after_password_reset', 'init_plugin_suite_pulse_for_discord_admin_on_password_reset', 10, 1 );

/**
 * Profile updated: report a changed password (profile screen, admin, WooCommerce, API...).
 * Password resets through a link do not fire this hook, so nothing is sent twice.
 *
 * @param int     $user_id       User ID.
 * @param WP_User $old_user_data Object containing user data before the update.
 */
function init_plugin_suite_pulse_for_discord_admin_on_profile_update( $user_id, $old_user_data ) {
	if ( ! $old_user_data instanceof WP_User || ! init_plugin_suite_pulse_for_discord_admin_should_notify( 'password_changed' ) ) {
		return;
	}

	$user = get_userdata( $user_id );
	if ( ! $user || $user->user_pass === $old_user_data->user_pass ) {
		return;
	}

	init_plugin_suite_pulse_for_discord_admin_password_changed( $user, __( 'Profile update', 'init-pulse-for-discord' ) );
}
add_action( 'profile_update', 'init_plugin_suite_pulse_for_discord_admin_on_profile_update', 10, 2 );

/**
 * Password reset link requested for an existing account.
 *
 * @param string $user_login Username.
 */
function init_plugin_suite_pulse_for_discord_admin_on_retrieve_password( $user_login ) {
	if ( ! init_plugin_suite_pulse_for_discord_admin_should_notify( 'password_reset_request' ) ) {
		return;
	}

	$user = get_user_by( 'login', $user_login );

	init_plugin_suite_pulse_for_discord_admin_notify(
		'password_reset_request',
		__( 'Password reset requested', 'init-pulse-for-discord' ),
		/* translators: %s: username. */
		sprintf( __( 'A password reset link was requested for **%s**.', 'init-pulse-for-discord' ), init_plugin_suite_pulse_for_discord_admin_clean( $user_login, 60 ) ),
		array(),
		$user ? init_plugin_suite_pulse_for_discord_admin_user_url( $user->ID ) : '',
		0xE67E22
	);
}
add_action( 'retrieve_password', 'init_plugin_suite_pulse_for_discord_admin_on_retrieve_password', 10, 1 );

// ==========================================================
// Event: admin email changed
// ==========================================================

/**
 * Site admin email changed (the addresses themselves are never sent).
 */
function init_plugin_suite_pulse_for_discord_admin_on_admin_email_changed() {
	if ( ! init_plugin_suite_pulse_for_discord_admin_should_notify( 'admin_email_changed' ) ) {
		return;
	}

	init_plugin_suite_pulse_for_discord_admin_notify(
		'admin_email_changed',
		__( 'Site admin email changed', 'init-pulse-for-discord' ),
		__( 'The administration email address of the site was changed.', 'init-pulse-for-discord' ),
		array(
			array(
				'name'   => __( 'Changed by', 'init-pulse-for-discord' ),
				'value'  => init_plugin_suite_pulse_for_discord_admin_actor(),
				'inline' => true,
			),
		),
		admin_url( 'options-general.php' ),
		0xE67E22
	);
}
add_action( 'update_option_admin_email', 'init_plugin_suite_pulse_for_discord_admin_on_admin_email_changed', 10, 0 );

// ==========================================================
// Event: automatic updates
// ==========================================================

/**
 * Results of background updates.
 *
 * @param array $update_results Results keyed by type (core, plugin, theme, translation), each a list of objects with name and result.
 */
function init_plugin_suite_pulse_for_discord_admin_on_auto_updates( $update_results ) {
	if ( ! is_array( $update_results ) || ! init_plugin_suite_pulse_for_discord_admin_should_notify( 'auto_updates' ) ) {
		return;
	}

	$labels = array(
		'core'        => __( 'WordPress', 'init-pulse-for-discord' ),
		'plugin'      => __( 'Plugins', 'init-pulse-for-discord' ),
		'theme'       => __( 'Themes', 'init-pulse-for-discord' ),
		'translation' => __( 'Translations', 'init-pulse-for-discord' ),
	);

	$fields   = array();
	$ok_total = 0;
	$ko_total = 0;

	foreach ( $labels as $type => $label ) {
		if ( empty( $update_results[ $type ] ) || ! is_array( $update_results[ $type ] ) ) {
			continue;
		}

		$ok = array();
		$ko = array();

		foreach ( $update_results[ $type ] as $update ) {
			if ( ! is_object( $update ) ) {
				continue;
			}

			$name = isset( $update->name ) ? init_plugin_suite_pulse_for_discord_admin_clean( $update->name, 60 ) : __( 'Unknown', 'init-pulse-for-discord' );

			if ( isset( $update->result ) && ! is_wp_error( $update->result ) && false !== $update->result ) {
				$version = isset( $update->item->new_version ) ? ' ' . init_plugin_suite_pulse_for_discord_admin_clean( $update->item->new_version, 20 ) : '';
				$ok[]    = $name . $version;
			} else {
				$ko[] = $name;
			}
		}

		$ok_total += count( $ok );
		$ko_total += count( $ko );

		if ( $ok ) {
			$fields[] = array(
				/* translators: %s: update type (WordPress, Plugins, Themes or Translations). */
				'name'  => sprintf( __( '%s — updated', 'init-pulse-for-discord' ), $label ),
				'value' => implode( ', ', $ok ),
			);
		}
		if ( $ko ) {
			$fields[] = array(
				/* translators: %s: update type (WordPress, Plugins, Themes or Translations). */
				'name'  => sprintf( __( '%s — failed', 'init-pulse-for-discord' ), $label ),
				'value' => implode( ', ', $ko ),
			);
		}
	}

	if ( 0 === $ok_total + $ko_total ) {
		return;
	}

	init_plugin_suite_pulse_for_discord_admin_notify(
		'auto_updates',
		$ko_total ? __( 'Automatic updates: some failed', 'init-pulse-for-discord' ) : __( 'Automatic updates completed', 'init-pulse-for-discord' ),
		sprintf(
			/* translators: 1: number of successful updates, 2: number of failed updates. */
			__( '%1$d succeeded, %2$d failed.', 'init-pulse-for-discord' ),
			$ok_total,
			$ko_total
		),
		$fields,
		admin_url( 'update-core.php' ),
		$ko_total ? 0xE74C3C : 0x2ECC71
	);
}
add_action( 'automatic_updates_complete', 'init_plugin_suite_pulse_for_discord_admin_on_auto_updates', 10, 1 );

// ==========================================================
// Event: fatal error (recovery mode)
// ==========================================================

/**
 * WordPress is about to email the recovery mode link. Report the crash — never
 * the link itself — and leave the email untouched. WordPress rate-limits this
 * email, so alerts are not repeated for every failing request.
 *
 * @param array $email Recovery mode email data.
 * @return array The unchanged email data.
 */
function init_plugin_suite_pulse_for_discord_admin_on_recovery_mode_email( $email ) {
	if ( ! init_plugin_suite_pulse_for_discord_admin_should_notify( 'fatal_error' ) ) {
		return $email;
	}

	$fields = array();
	$error  = error_get_last();

	if ( is_array( $error ) && isset( $error['message'] ) ) {
		$message  = strtok( str_replace( ABSPATH, '', (string) $error['message'] ), "\n" );
		$fields[] = array(
			'name'  => __( 'Error', 'init-pulse-for-discord' ),
			'value' => init_plugin_suite_pulse_for_discord_admin_clean( $message, 500 ),
		);
		if ( ! empty( $error['file'] ) ) {
			$fields[] = array(
				'name'  => __( 'Location', 'init-pulse-for-discord' ),
				'value' => init_plugin_suite_pulse_for_discord_admin_clean( str_replace( ABSPATH, '', (string) $error['file'] ) . ( isset( $error['line'] ) ? ':' . (int) $error['line'] : '' ), 300 ),
			);
		}
	}

	init_plugin_suite_pulse_for_discord_admin_notify(
		'fatal_error',
		__( '🚨 Fatal error detected', 'init-pulse-for-discord' ),
		__( 'WordPress hit a fatal error and sent the recovery mode email to the site administrator.', 'init-pulse-for-discord' ),
		$fields,
		admin_url(),
		0xE74C3C
	);

	return $email;
}
add_filter( 'recovery_mode_email', 'init_plugin_suite_pulse_for_discord_admin_on_recovery_mode_email', 10, 1 );

// ==========================================================
// Event: privacy requests
// ==========================================================

/**
 * A user confirmed a personal data export / erasure request.
 *
 * @param int $request_id Request ID.
 */
function init_plugin_suite_pulse_for_discord_admin_on_privacy_request( $request_id ) {
	if ( ! init_plugin_suite_pulse_for_discord_admin_should_notify( 'privacy_request' ) || ! function_exists( 'wp_get_user_request' ) ) {
		return;
	}

	$request = wp_get_user_request( $request_id );
	if ( ! $request ) {
		return;
	}

	$is_export = 'export_personal_data' === $request->action_name;

	init_plugin_suite_pulse_for_discord_admin_notify(
		'privacy_request',
		$is_export ? __( 'Data export request confirmed', 'init-pulse-for-discord' ) : __( 'Data erasure request confirmed', 'init-pulse-for-discord' ),
		__( 'A user confirmed a privacy request. Review it in the admin area.', 'init-pulse-for-discord' ),
		array(
			array(
				'name'   => __( 'Request ID', 'init-pulse-for-discord' ),
				'value'  => '#' . (int) $request->ID,
				'inline' => true,
			),
		),
		admin_url( $is_export ? 'export-personal-data.php' : 'erase-personal-data.php' ),
		0x3498DB
	);
}
add_action( 'user_request_action_confirmed', 'init_plugin_suite_pulse_for_discord_admin_on_privacy_request', 10, 1 );
