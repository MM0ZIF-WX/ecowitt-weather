<?php
/**
 * Email alerts for Ecowitt Weather.
 *
 * @package EcowittWeather
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scheduled weather email alerts.
 *
 * Subscriber alerts are edge-triggered: one message per contiguous event.
 * A failed wp_mail() attempt is retried while the event remains active; once
 * wp_mail() accepts a message no further messages are sent until conditions
 * clearly clear. Unknown readings never clear an active event.
 */
class Ecowitt_Weather_Alerts {

	/**
	 * Saved alert settings.
	 */
	const OPTION_NAME = 'ecowitt_weather_alerts';

	/**
	 * Saved runtime state, including per-event latches and short trend history.
	 */
	const STATE_OPTION = 'ecowitt_weather_alert_state';

	/**
	 * Short-lived lock preventing overlapping cron runs.
	 */
	const LOCK_OPTION = 'ecowitt_weather_alert_lock';

	/**
	 * WP-Cron hook.
	 */
	const EVENT_HOOK = 'ecowitt_weather_check_alerts';

	/**
	 * WP-Cron schedule name.
	 */
	const SCHEDULE_NAME = 'ecowitt_weather_alerts';

	/**
	 * Per-user opt-out meta key for WordPress-subscriber inclusion.
	 */
	const USER_META_KEY = 'ecowitt_weather_alerts_subscribed';

	/**
	 * Settings group shared with the existing Ecowitt Weather admin form.
	 */
	const SETTINGS_GROUP = 'ecowitt_weather';

	/**
	 * Parent admin page slug.
	 */
	const PARENT_PAGE_SLUG = 'ecowitt-weather';

	/**
	 * Settings section.
	 */
	const SETTINGS_SECTION_ADMIN = 'ecowitt_weather_admin_alerts';

	/**
	 * Subscriber settings section.
	 */
	const SETTINGS_SECTION_SUBSCRIBERS = 'ecowitt_weather_subscriber_alerts';

	/**
	 * Email template section.
	 */
	const SETTINGS_SECTION_TEMPLATE = 'ecowitt_weather_alert_template';

	/**
	 * Dedicated Email Alerts admin page slug.
	 */
	const PAGE_SLUG = 'ecowitt-weather-alerts';

	/**
	 * Subscriber alert keys.
	 *
	 * @return array key => label
	 */
	public static function alert_types() {
		return array(
			'frost'        => __( 'Frost warning', 'ecowitt-weather' ),
			'lightning'    => __( 'Lightning nearby', 'ecowitt-weather' ),
			'pressure_drop' => __( 'Pressure dropping fast', 'ecowitt-weather' ),
			'fog'          => __( 'Fog likely (risk, not detection)', 'ecowitt-weather' ),
			'extreme_heat' => __( 'Extreme heat', 'ecowitt-weather' ),
		);
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		$subscriber_alerts = array();
		foreach ( array_keys( self::alert_types() ) as $key ) {
			$subscriber_alerts[ $key ] = true;
		}

		return array(
			'check_interval'               => 300,
			'admin_battery_enabled'        => false,
			'battery_low_percent'          => 20,
			'battery_low_voltage'          => 1.1,
			'subscribers_enabled'          => false,
			'subscriber_emails'            => '',
			'include_wordpress_subscribers' => false,
			'subscriber_alerts'            => $subscriber_alerts,
			'frost_threshold_c'            => 2,
			'lightning_distance_km'        => 16,
			'lightning_window_minutes'     => 15,
			'pressure_drop_hpa'            => 4,
			'pressure_drop_minutes'        => 60,
			'fog_temperature_margin_c'     => 1,
			'fog_humidity_min'             => 95,
			'fog_wind_max_kmh'             => 5,
			'extreme_heat_threshold_c'     => 30,
			'subscriber_email_subject'     => '[{site_name}] Weather alert: {alert_name}',
			'subscriber_email_body'        => self::default_email_body(),
		);
	}

	/**
	 * Default reusable subscriber template. Plain text; placeholders use {name}.
	 *
	 * @return string
	 */
	public static function default_email_body() {
		return "Hello,\n\nA weather alert has been triggered on {site_name}.\n\nAlert: {alert_name}\nCondition: {message}\nCurrent reading: {current_value} {unit}\nTriggered at: {triggered_at}\nSite: {site_url}\n\n{details}\n\nYou will not receive another email for this alert until it has passed and then triggered again.\n\nEcowitt Weather";
	}

	/**
	 * Saved settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$saved = function_exists( 'get_option' ) ? get_option( self::OPTION_NAME, array() ) : array();
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$defaults = self::defaults();
		$settings = array_merge( $defaults, $saved );

		$saved_subscriber_alerts = array();
		if ( isset( $saved['subscriber_alerts'] ) && is_array( $saved['subscriber_alerts'] ) ) {
			$saved_subscriber_alerts = $saved['subscriber_alerts'];
		}
		$settings['subscriber_alerts'] = array_merge( $defaults['subscriber_alerts'], $saved_subscriber_alerts );

		// Coerce saved numeric values without discarding optional integrations.
		foreach ( array_keys( $defaults ) as $key ) {
			if ( ! array_key_exists( $key, $settings ) ) {
				$settings[ $key ] = $defaults[ $key ];
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$settings = apply_filters( 'ecowitt_weather_alert_settings', $settings );
		}

		return is_array( $settings ) ? $settings : $defaults;
	}

	/**
	 * Register hooks.
	 */
	public static function init() {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}

		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		}
		add_action( self::EVENT_HOOK, array( __CLASS__, 'run_checks' ) );
		add_action( 'init', array( __CLASS__, 'schedule_events' ) );
		add_action( 'update_option_' . self::OPTION_NAME, array( __CLASS__, 'reschedule' ), 10, 0 );
		add_action( 'add_option_' . self::OPTION_NAME, array( __CLASS__, 'reschedule' ), 10, 0 );

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
			add_action( 'admin_menu', array( __CLASS__, 'correct_menu_url' ), PHP_INT_MAX );
			add_action( 'admin_init', array( __CLASS__, 'redirect_wrong_menu_url' ), 1 );
			add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
			add_action( 'admin_footer', array( __CLASS__, 'print_menu_url_correction' ) );
			add_action( 'show_user_profile', array( __CLASS__, 'render_user_option' ) );
			add_action( 'edit_user_profile', array( __CLASS__, 'render_user_option' ) );
			add_action( 'personal_options_update', array( __CLASS__, 'save_user_option' ) );
			add_action( 'edit_user_profile_update', array( __CLASS__, 'save_user_option' ) );
		}
	}

	/**
	 * Register dedicated Email Alerts submenu page.
	 */
	public static function register_menu() {
		if ( ! function_exists( 'add_submenu_page' ) ) {
			return;
		}

		add_submenu_page(
			self::PARENT_PAGE_SLUG,
			__( 'Ecowitt Weather Email Alerts', 'ecowitt-weather' ),
			__( 'Email Alerts', 'ecowitt-weather' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Whether a request path is the observed directory-style Email Alerts URL.
	 *
	 * @param string $request_uri Request URI.
	 * @param string $admin_path WordPress admin path, e.g. /wp-admin/.
	 * @return bool
	 */
	public static function is_wrong_menu_path( $request_uri, $admin_path = '/wp-admin/' ) {
		if ( ! is_string( $request_uri ) || '' === $request_uri ) {
			return false;
		}
		$request_path = parse_url( $request_uri, PHP_URL_PATH );
		if ( ! is_string( $request_path ) || '' === $request_path ) {
			return false;
		}

		$request_path = rtrim( $request_path, '/' ) . '/';
		$admin_path   = rtrim( (string) $admin_path, '/' ) . '/';
		$wrong_path   = $admin_path . self::PAGE_SLUG . '/';

		return strtolower( $request_path ) === strtolower( $wrong_path );
	}

	/**
	 * Redirect `/wp-admin/ecowitt-weather-alerts/` to the real WordPress plugin-page route.
	 */
	public static function redirect_wrong_menu_url() {
		if ( ! function_exists( 'admin_url' ) ) {
			return;
		}
		if ( isset( $_GET['page'] ) && self::PAGE_SLUG === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing check only; no state change.
			return;
		}

		$request_uri = '';
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$request_uri = (string) ( function_exists( 'wp_unslash' ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : stripslashes( $_SERVER['REQUEST_URI'] ) );
		}

		$admin_path = '/wp-admin/';
		if ( function_exists( 'admin_url' ) ) {
			$admin_url_path = parse_url( admin_url(), PHP_URL_PATH );
			if ( is_string( $admin_url_path ) && '' !== $admin_url_path ) {
				$admin_path = $admin_url_path;
			}
		}

		if ( ! self::is_wrong_menu_path( $request_uri, $admin_path ) ) {
			return;
		}

		$target = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		if ( function_exists( 'wp_safe_redirect' ) ) {
			wp_safe_redirect( $target );
		} else {
			header( 'Location: ' . $target );
		}
		exit;
	}

	/**
	 * Defensive normalization for Email Alerts menu href generation.
	 *
	 * Core WordPress normally receives `menu_slug=self::PAGE_SLUG`; this also
	 * repairs a wrong `/wp-admin/ecowitt-weather-alerts/` URL or matching title
	 * produced by host menu customization before WordPress renders `$submenu`.
	 */
	public static function correct_menu_url() {
		global $submenu, $_parent_pages, $_registered_pages, $_wp_submenu_nopriv; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableName -- WordPress core globals.

		if ( is_array( $_parent_pages ) ) {
			$_parent_pages[ self::PAGE_SLUG ] = self::PARENT_PAGE_SLUG;
		}

		if ( is_array( $_registered_pages ) && function_exists( 'get_plugin_page_hookname' ) ) {
			$_registered_pages[ get_plugin_page_hookname( self::PAGE_SLUG, self::PARENT_PAGE_SLUG ) ] = true;
		}

		if ( is_array( $_wp_submenu_nopriv ) && isset( $_wp_submenu_nopriv[ self::PARENT_PAGE_SLUG ][ self::PAGE_SLUG ] ) ) {
			unset( $_wp_submenu_nopriv[ self::PARENT_PAGE_SLUG ][ self::PAGE_SLUG ] );
		}

		$parent_items = array();
		if ( isset( $submenu[ self::PARENT_PAGE_SLUG ] ) && is_array( $submenu[ self::PARENT_PAGE_SLUG ] ) ) {
			$parent_items = $submenu[ self::PARENT_PAGE_SLUG ];
		}

		// WordPress uses submenu[0] for the top-level parent link when submenus exist.
		$first_item = ! empty( $parent_items ) && is_array( reset( $parent_items ) ) ? reset( $parent_items ) : array();
		$first_slug = isset( $first_item[2] ) ? (string) $first_item[2] : '';
		if ( self::PARENT_PAGE_SLUG !== $first_slug ) {
			$home_item   = null;
			$home_index  = null;
			$menu_title  = __( 'Ecowitt Weather', 'ecowitt-weather' );
			$page_title  = __( 'Ecowitt Weather', 'ecowitt-weather' );
			foreach ( $parent_items as $index => $item ) {
				if ( ! is_array( $item ) || ! isset( $item[2] ) || self::PARENT_PAGE_SLUG !== (string) $item[2] ) {
					continue;
				}
				$home_item  = $item;
				$home_index = $index;
				break;
			}

			if ( null === $home_item ) {
				$home_item = array( $menu_title, 'manage_options', self::PARENT_PAGE_SLUG, $page_title );
			} else {
				unset( $parent_items[ $home_index ] );
			}

			$home_item[0] = isset( $home_item[0] ) && '' !== (string) $home_item[0] ? $home_item[0] : $menu_title;
			$home_item[1] = isset( $home_item[1] ) && '' !== (string) $home_item[1] ? $home_item[1] : 'manage_options';
			$home_item[2] = self::PARENT_PAGE_SLUG;
			$home_item[3] = isset( $home_item[3] ) && '' !== (string) $home_item[3] ? $home_item[3] : $page_title;

			array_unshift( $parent_items, $home_item );
			$parent_items = array_values( $parent_items );
		}

		$submenu[ self::PARENT_PAGE_SLUG ] = $parent_items;

		$email_alerts_title = __( 'Email Alerts', 'ecowitt-weather' );
		foreach ( $submenu[ self::PARENT_PAGE_SLUG ] as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$title = isset( $item[0] ) ? (string) $item[0] : '';
			$slug  = isset( $item[2] ) ? (string) $item[2] : '';

			$matches_slug  = '' !== $slug && false !== stripos( $slug, self::PAGE_SLUG );
			$matches_title = '' !== $title && ( $title === $email_alerts_title || false !== stripos( $title, 'Email Alerts' ) );
			if ( ! $matches_slug && ! $matches_title ) {
				continue;
			}

			$submenu[ self::PARENT_PAGE_SLUG ][ $index ][1] = 'manage_options';
			$submenu[ self::PARENT_PAGE_SLUG ][ $index ][2] = self::PAGE_SLUG;
		}
	}

	/**
	 * Client-side fallback for host/plugin menu customization.
	 * Core WordPress outputs the correct URL; rewrite only matching Email Alerts links.
	 */
	public static function print_menu_url_correction() {
		if ( ! function_exists( 'admin_url' ) ) {
			return;
		}

		$target_url  = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		$home_url    = admin_url( 'admin.php?page=' . self::PARENT_PAGE_SLUG );
		$target_json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $target_url ) : json_encode( $target_url );
		$slug_json   = function_exists( 'wp_json_encode' ) ? wp_json_encode( self::PAGE_SLUG ) : json_encode( self::PAGE_SLUG );
		$parent_json = function_exists( 'wp_json_encode' ) ? wp_json_encode( self::PARENT_PAGE_SLUG ) : json_encode( self::PARENT_PAGE_SLUG );
		$home_json   = function_exists( 'wp_json_encode' ) ? wp_json_encode( $home_url ) : json_encode( $home_url );
		if ( ! is_string( $target_json ) || ! is_string( $slug_json ) || ! is_string( $parent_json ) || ! is_string( $home_json ) ) {
			return;
		}

		?>
		<script id="ecowitt-weather-alerts-menu-correction">
		(function () {
			var targetUrl = <?php echo $target_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode/json_encode for JS string context. ?>;
			var slug = <?php echo $slug_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode/json_encode for JS string context. ?>;
			var parentSlug = <?php echo $parent_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode/json_encode for JS string context. ?>;
			var homeUrl = <?php echo $home_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode/json_encode for JS string context. ?>;
			var correctMarker = 'admin.php?page=' + slug;

			function correctLinks() {
				var links = document.querySelectorAll('#adminmenu a[href]');
				for (var i = 0; i < links.length; i++) {
					var link = links[i];
					var href = link.getAttribute('href') || '';
					var resolvedHref = link.href || '';
					var label = (link.textContent || link.innerText || '').replace(/\s+/g, ' ').trim().toLowerCase();
					var mentionsSlug = href.indexOf(slug) !== -1 || resolvedHref.indexOf(slug) !== -1;
					var isEmailAlerts = label === 'email alerts';
					if (!mentionsSlug && !isEmailAlerts) { continue; }
					if (href.indexOf(correctMarker) !== -1 || resolvedHref.indexOf(correctMarker) !== -1) { continue; }
					link.setAttribute('href', targetUrl);
				}

				var parentItem = document.getElementById('toplevel_page_' + parentSlug);
				if (parentItem) {
					var parentChildren = parentItem.children || [];
					for (var p = 0; p < parentChildren.length; p++) {
						if ((parentChildren[p].tagName || '').toLowerCase() === 'a') {
							parentChildren[p].setAttribute('href', homeUrl);
						}
					}
				}

				var currentPath = window.location.pathname.replace(/\/+$/, '');
				var currentBase = currentPath.split('/').pop() || '';
				var hasPageArg = window.location.search.indexOf('page=' + slug) !== -1;
				if (currentBase === slug && !hasPageArg) {
					window.location.replace(targetUrl);
				}
			}

			if (document.readyState === 'loading') {
				document.addEventListener('DOMContentLoaded', correctLinks);
			} else {
				correctLinks();
			}
		})();
		</script>
		<?php
	}

	/**
	 * Render dedicated Email Alerts admin page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access Ecowitt Weather email alerts.', 'ecowitt-weather' ) );
		}

		echo '<div class="wrap ecowitt-weather-admin ecowitt-weather-alerts-admin">';
		echo '<h1>' . esc_html__( 'Ecowitt Weather Email Alerts', 'ecowitt-weather' ) . '</h1>';
		echo '<p>' . esc_html__( 'Configure administrator and subscriber email alerts. Core Ecowitt API connection settings remain on the main Ecowitt Weather page.', 'ecowitt-weather' ) . '</p>';

		if ( function_exists( 'settings_errors' ) ) {
			settings_errors();
		}

		echo '<form action="' . esc_url( admin_url( 'options.php' ) ) . '" method="post">';
		settings_fields( self::SETTINGS_GROUP );
		do_settings_sections( self::PAGE_SLUG );
		submit_button( __( 'Save Email Alerts', 'ecowitt-weather' ) );
		echo '</form>';
		echo '</div>';
	}

	/**
	 * Per-user opt-in/out shown on WordPress profile screens.
	 *
	 * @param WP_User $user WordPress user.
	 */
	public static function render_user_option( $user ) {
		if ( ! is_object( $user ) || ! isset( $user->ID ) ) {
			return;
		}
		$user_id = (int) $user->ID;
		$saved   = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, self::USER_META_KEY, true ) : '';
		$checked = '0' !== (string) $saved ? ' checked="checked"' : '';
		$id      = 'ecowitt_weather_alerts_subscribed';

		echo '<h2>' . esc_html__( 'Ecowitt Weather Email Alerts', 'ecowitt-weather' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody><tr>';
		echo '<th scope="row">' . esc_html__( 'Weather alerts', 'ecowitt-weather' ) . '</th>';
		echo '<td><label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::USER_META_KEY ) . '" value="1"' . $checked . ' /> ' . esc_html__( 'Receive Ecowitt Weather alerts when the site administrator has included WordPress Subscribers.', 'ecowitt-weather' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Which alert types are enabled and which thresholds apply are controlled site-wide on Ecowitt Weather → Email Alerts. Uncheck this box to opt out individually.', 'ecowitt-weather' ) . '</p></td>';
		echo '</tr></tbody></table>';
	}

	/**
	 * Save per-user profile choice.
	 *
	 * @param int $user_id User id.
	 */
	public static function save_user_option( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		if ( function_exists( 'check_admin_referer' ) ) {
			check_admin_referer( 'update-user_' . $user_id );
		}
		if ( ! function_exists( 'update_user_meta' ) ) {
			return;
		}
		$value = isset( $_POST[ self::USER_META_KEY ] ) ? '1' : '0'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified immediately above; presence check only for checkbox.
		update_user_meta( $user_id, self::USER_META_KEY, $value );
	}

	/**
	 * Register WordPress settings and admin fields.
	 */
	public static function register_settings() {
		if ( ! function_exists( 'register_setting' ) ) {
			return;
		}

		$page = self::PAGE_SLUG;

		register_setting(
			self::SETTINGS_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);

		// Administrator-only alerts.
		add_settings_section(
			self::SETTINGS_SECTION_ADMIN,
			__( 'Administrator Email Alerts', 'ecowitt-weather' ),
			array( __CLASS__, 'render_admin_intro' ),
			$page
		);
		add_settings_field(
			'check_interval',
			__( 'Check Interval', 'ecowitt-weather' ),
			array( __CLASS__, 'render_number' ),
			$page,
			self::SETTINGS_SECTION_ADMIN,
			array(
				'key'         => 'check_interval',
				'min'         => 60,
				'max'         => 3600,
				'step'        => 60,
				'description' => __( 'Seconds between checks. Most stations update about once per minute; 300 seconds is a good default.', 'ecowitt-weather' ),
			)
		);
		add_settings_field(
			'admin_battery_enabled',
			__( 'Battery Low Levels', 'ecowitt-weather' ),
			array( __CLASS__, 'render_checkbox' ),
			$page,
			self::SETTINGS_SECTION_ADMIN,
			array(
				'key'         => 'admin_battery_enabled',
				'description' => __( 'Email the WordPress administrator once per sensor when a battery is low; re-arm when that sensor returns to normal.', 'ecowitt-weather' ),
			)
		);
		add_settings_field(
			'battery_low_percent',
			__( 'Battery Low Percentage', 'ecowitt-weather' ),
			array( __CLASS__, 'render_number' ),
			$page,
			self::SETTINGS_SECTION_ADMIN,
			array(
				'key'         => 'battery_low_percent',
				'min'         => 0,
				'max'         => 100,
				'step'        => 1,
				'description' => __( 'For battery sensors reported as a percentage, alert at or below this level.', 'ecowitt-weather' ),
			)
		);
		add_settings_field(
			'battery_low_voltage',
			__( 'Battery Low Voltage', 'ecowitt-weather' ),
			array( __CLASS__, 'render_number' ),
			$page,
			self::SETTINGS_SECTION_ADMIN,
			array(
				'key'         => 'battery_low_voltage',
				'min'         => 0,
				'max'         => 30,
				'step'        => '0.01',
				'description' => __( 'For battery sensors reported in volts, alert at or below this voltage. Different sensors use different full/empty voltages; adjust to your hardware.', 'ecowitt-weather' ),
			)
		);

		// Subscriber-level alerts.
		add_settings_section(
			self::SETTINGS_SECTION_SUBSCRIBERS,
			__( 'Subscriber Weather Alerts', 'ecowitt-weather' ),
			array( __CLASS__, 'render_subscriber_intro' ),
			$page
		);
		add_settings_field(
			'subscribers_enabled',
			__( 'Enable Subscriber Alerts', 'ecowitt-weather' ),
			array( __CLASS__, 'render_checkbox' ),
			$page,
			self::SETTINGS_SECTION_SUBSCRIBERS,
			array( 'key' => 'subscribers_enabled' )
		);
		add_settings_field(
			'subscriber_emails',
			__( 'Subscriber Recipients', 'ecowitt-weather' ),
			array( __CLASS__, 'render_textarea' ),
			$page,
			self::SETTINGS_SECTION_SUBSCRIBERS,
			array(
				'key'         => 'subscriber_emails',
				'description' => __( 'One email address per line (commas and semicolons also work). These recipients receive only the subscriber alerts selected below, never administrator-only battery alerts.', 'ecowitt-weather' ),
			)
		);
		add_settings_field(
			'include_wordpress_subscribers',
			__( 'Include WordPress Subscribers', 'ecowitt-weather' ),
			array( __CLASS__, 'render_checkbox' ),
			$page,
			self::SETTINGS_SECTION_SUBSCRIBERS,
			array(
				'key'         => 'include_wordpress_subscribers',
				'description' => __( 'Also send to registered WordPress users in the Subscriber role. Individual subscribers can opt out on their WordPress profile; the selections below apply to every included recipient.', 'ecowitt-weather' ),
			)
		);
		add_settings_field(
			'subscriber_alerts',
			__( 'Subscriber Alert Types', 'ecowitt-weather' ),
			array( __CLASS__, 'render_subscriber_alerts' ),
			$page,
			self::SETTINGS_SECTION_SUBSCRIBERS
		);
		add_settings_field(
			'frost_threshold_c',
			__( 'Frost Threshold (°C)', 'ecowitt-weather' ),
			array( __CLASS__, 'render_number' ),
			$page,
			self::SETTINGS_SECTION_SUBSCRIBERS,
			array(
				'key'         => 'frost_threshold_c',
				'min'         => -50,
				'max'         => 50,
				'step'        => '0.1',
				'description' => __( 'Frost warning when outdoor temperature is at or below this Celsius threshold. Default 2 °C gives gardeners time to act.', 'ecowitt-weather' ),
			)
		);
		add_settings_field(
			'lightning_distance_km',
			__( 'Lightning Distance X (km)', 'ecowitt-weather' ),
			array( __CLASS__, 'render_number' ),
			$page,
			self::SETTINGS_SECTION_SUBSCRIBERS,
			array(
				'key'         => 'lightning_distance_km',
				'min'         => 0.1,
				'max'         => 500,
				'step'        => '0.1',
				'description' => __( 'Trigger for observed strikes at or within this distance. Source distance units are converted to kilometres.', 'ecowitt-weather' ),
			)
		);
		add_settings_field(
			'lightning_window_minutes',
			__( 'Lightning Window Y (minutes)', 'ecowitt-weather' ),
			array( __CLASS__, 'render_number' ),
			$page,
			self::SETTINGS_SECTION_SUBSCRIBERS,
			array(
				'key'         => 'lightning_window_minutes',
				'min'         => 1,
				'max'         => 1440,
				'step'        => 1,
				'description' => __( 'Look for strikes observed in this many minutes. The plugin learns strike timing from increases in Ecowitt’s cumulative lightning count.', 'ecowitt-weather' ),
			)
		);
		add_settings_field(
			'pressure_drop_hpa',
			__( 'Pressure Drop (hPa)', 'ecowitt-weather' ),
			array( __CLASS__, 'render_number' ),
			$page,
			self::SETTINGS_SECTION_SUBSCRIBERS,
			array(
				'key'         => 'pressure_drop_hpa',
				'min'         => 0.1,
				'max'         => 100,
				'step'        => '0.1',
				'description' => __( 'Trigger when pressure has fallen by at least this many hectopascals over the chosen period.', 'ecowitt-weather' ),
			)
		);
		add_settings_field(
			'pressure_drop_minutes',
			__( 'Pressure Trend Window (minutes)', 'ecowitt-weather' ),
			array( __CLASS__, 'render_number' ),
			$page,
			self::SETTINGS_SECTION_SUBSCRIBERS,
			array(
				'key'         => 'pressure_drop_minutes',
				'min'         => 5,
				'max'         => 1440,
				'step'        => 5,
				'description' => __( 'Compare current pressure with the most recent reading at least this many minutes old.', 'ecowitt-weather' ),
			)
		);
		add_settings_field(
			'fog_temperature_margin_c',
			__( 'Fog Temperature Margin (°C)', 'ecowitt-weather' ),
			array( __CLASS__, 'render_number' ),
			$page,
			self::SETTINGS_SECTION_SUBSCRIBERS,
			array(
				'key'         => 'fog_temperature_margin_c',
				'min'         => 0,
				'max'         => 10,
				'step'        => '0.1',
				'description' => __( 'Fog-likely heuristic: temperature within this many degrees Celsius of dew point.', 'ecowitt-weather' ),
			)
		);
		add_settings_field(
			'fog_humidity_min',
			__( 'Fog Humidity Minimum (%)', 'ecowitt-weather' ),
			array( __CLASS__, 'render_number' ),
			$page,
			self::SETTINGS_SECTION_SUBSCRIBERS,
			array(
				'key'         => 'fog_humidity_min',
				'min'         => 0,
				'max'         => 100,
				'step'        => 1,
				'description' => __( 'Fog-likely heuristic: relative humidity at or above this percentage.', 'ecowitt-weather' ),
			)
		);
		add_settings_field(
			'fog_wind_max_kmh',
			__( 'Fog Calm Wind Maximum (km/h)', 'ecowitt-weather' ),
			array( __CLASS__, 'render_number' ),
			$page,
			self::SETTINGS_SECTION_SUBSCRIBERS,
			array(
				'key'         => 'fog_wind_max_kmh',
				'min'         => 0,
				'max'         => 100,
				'step'        => '0.1',
				'description' => __( 'Fog-likely heuristic: current wind speed at or below this speed. This is a risk indicator, not fog detection.', 'ecowitt-weather' ),
			)
		);
		add_settings_field(
			'extreme_heat_threshold_c',
			__( 'Extreme Heat Threshold (°C)', 'ecowitt-weather' ),
			array( __CLASS__, 'render_number' ),
			$page,
			self::SETTINGS_SECTION_SUBSCRIBERS,
			array(
				'key'         => 'extreme_heat_threshold_c',
				'min'         => -50,
				'max'         => 60,
				'step'        => '0.1',
				'description' => __( 'Trigger when outdoor temperature reaches this Celsius threshold; clear when it falls back below.', 'ecowitt-weather' ),
			)
		);

		// Reusable subscriber template.
		add_settings_section(
			self::SETTINGS_SECTION_TEMPLATE,
			__( 'Subscriber Email Template', 'ecowitt-weather' ),
			array( __CLASS__, 'render_template_intro' ),
			$page
		);
		add_settings_field(
			'subscriber_email_subject',
			__( 'Email Subject', 'ecowitt-weather' ),
			array( __CLASS__, 'render_text' ),
			$page,
			self::SETTINGS_SECTION_TEMPLATE,
			array( 'key' => 'subscriber_email_subject' )
		);
		add_settings_field(
			'subscriber_email_body',
			__( 'Email Body', 'ecowitt-weather' ),
			array( __CLASS__, 'render_template_field' ),
			$page,
			self::SETTINGS_SECTION_TEMPLATE,
			array( 'key' => 'subscriber_email_body' )
		);
	}

	/**
	 * Administrator section introduction.
	 */
	public static function render_admin_intro() {
		$admin_email = function_exists( 'get_option' ) ? (string) get_option( 'admin_email', '' ) : '';
		echo '<p>' . esc_html__( 'Administrator alerts are separate from subscriber alerts. The administrator-only alert is Battery Low Levels.', 'ecowitt-weather' ) . '</p>';
		if ( '' !== $admin_email ) {
			echo '<p>' . esc_html__( 'Administrator recipient:', 'ecowitt-weather' ) . ' <code>' . esc_html( $admin_email ) . '</code></p>';
		}
		echo '<p class="description">' . esc_html__( 'Ecowitt battery encodings are read per sensor where documented: 0/1 low-normal fields, pentastep 0–1 low vs 2–5 normal, voltage in V, and percentage in %. Unknown readings are left unchanged rather than incorrectly cleared.', 'ecowitt-weather' ) . '</p>';

		$api_configured = class_exists( 'Ecowitt_Weather_API' ) && Ecowitt_Weather_API::is_configured();
		if ( ! $api_configured ) {
			$settings_url = function_exists( 'admin_url' ) ? admin_url( 'admin.php?page=' . self::PARENT_PAGE_SLUG ) : '';
			$missing      = array();
			if ( class_exists( 'Ecowitt_Weather_API' ) ) {
				$api_settings = Ecowitt_Weather_API::get_settings();
				if ( '' === trim( (string) ( isset( $api_settings['application_key'] ) ? $api_settings['application_key'] : '' ) ) ) {
					$missing[] = __( 'Application Key', 'ecowitt-weather' );
				}
				if ( '' === trim( (string) ( isset( $api_settings['api_key'] ) ? $api_settings['api_key'] : '' ) ) ) {
					$missing[] = __( 'API Key', 'ecowitt-weather' );
				}
				if ( ! Ecowitt_Weather_API::has_device_identifier( $api_settings ) ) {
					$missing[] = __( 'Device MAC Address or Device IMEI', 'ecowitt-weather' );
				}
			}
			echo '<div class="notice notice-warning inline"><p>';
			echo esc_html__( 'Ecowitt Weather API is not configured yet. Email Alerts can be saved, but checks cannot retrieve readings.', 'ecowitt-weather' );
			if ( ! empty( $missing ) ) {
				echo ' ' . esc_html__( 'Missing:', 'ecowitt-weather' ) . ' <strong>' . esc_html( implode( ', ', $missing ) ) . '</strong>.';
			}
			echo ' ' . esc_html__( 'Add required fields on the main Ecowitt Weather page.', 'ecowitt-weather' );
			if ( '' !== $settings_url ) {
				echo ' <a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Open Ecowitt Weather settings', 'ecowitt-weather' ) . '</a>';
			}
			echo '</p></div>';
		}

		$state = function_exists( 'get_option' ) ? get_option( self::STATE_OPTION, array() ) : array();
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		if ( ! empty( $state['last_checked_at'] ) ) {
			echo '<p>' . esc_html__( 'Last check:', 'ecowitt-weather' ) . ' ' . esc_html( self::format_timestamp( (int) $state['last_checked_at'] ) ) . '</p>';
		}
		if ( ! empty( $state['last_error'] ) ) {
			echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'Last check error:', 'ecowitt-weather' ) . '</strong> ' . esc_html( (string) $state['last_error'] ) . '</p></div>';
		}
	}

	/**
	 * Subscriber section introduction.
	 */
	public static function render_subscriber_intro() {
		echo '<p>' . esc_html__( 'Subscriber recipients receive weather-condition alerts, not administrator-only Battery Low Levels. Every event sends at most one accepted message per contiguous event; delivery by your mail server cannot be guaranteed by WordPress.', 'ecowitt-weather' ) . '</p>';
	}

	/**
	 * Template section introduction.
	 */
	public static function render_template_intro() {
		$placeholders = array(
			'alert_name',
			'alert_type',
			'site_name',
			'site_url',
			'current_value',
			'unit',
			'threshold',
			'message',
			'details',
			'triggered_at',
			'sensor_key',
			'source_value',
			'source_unit',
		);
		echo '<p>' . esc_html__( 'Use plain-text placeholders in {curly_braces}. Available placeholders:', 'ecowitt-weather' ) . '</p>';
		$placeholder_html = array();
		foreach ( $placeholders as $placeholder ) {
			$placeholder_html[] = '<code>{' . esc_html( $placeholder ) . '}</code>';
		}
		echo '<p>' . implode( ', ', $placeholder_html ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each placeholder name is escaped above; tags are literal.
		echo '<p class="description">' . esc_html__( 'Some alerts provide additional placeholders, such as pressure_drop, lightning_count, humidity, wind_speed_kmh, temperature_c, dew_point_c, or pressure_drop_hpa.', 'ecowitt-weather' ) . '</p>';
	}

	/**
	 * Checkbox field.
	 *
	 * @param array $args Field args.
	 */
	public static function render_checkbox( $args ) {
		$settings = self::get_settings();
		$key      = $args['key'];
		$id       = 'ecowitt_weather_alerts_' . $key;
		$name     = self::OPTION_NAME . '[' . $key . ']';
		$checked     = ! empty( $settings[ $key ] ) ? ' checked="checked"' : '';
		$desc_id     = $id . '_description';
		$description = isset( $args['description'] ) ? $args['description'] : '';
		$aria        = '' === trim( (string) $description ) ? '' : ' aria-describedby="' . esc_attr( $desc_id ) . '"';

		echo '<label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . $checked . $aria . ' /> ' . esc_html__( 'Enabled', 'ecowitt-weather' ) . '</label>';
		self::render_description( $desc_id, $description );
	}

	/**
	 * Number field.
	 *
	 * @param array $args Field args.
	 */
	public static function render_number( $args ) {
		$settings = self::get_settings();
		$key      = $args['key'];
		$id       = 'ecowitt_weather_alerts_' . $key;
		$name     = self::OPTION_NAME . '[' . $key . ']';
		$value    = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
		$desc_id  = $id . '_description';
		$description = isset( $args['description'] ) ? $args['description'] : '';
		$aria     = '' === trim( (string) $description ) ? '' : ' aria-describedby="' . esc_attr( $desc_id ) . '"';

		$attrs = '';
		foreach ( array( 'min', 'max', 'step' ) as $attr ) {
			if ( isset( $args[ $attr ] ) && '' !== $args[ $attr ] ) {
				$attrs .= ' ' . $attr . '="' . esc_attr( (string) $args[ $attr ] ) . '"';
			}
		}

		echo '<input type="number" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="regular-text"' . $attrs . $aria . ' />';
		self::render_description( $desc_id, $description );
	}

	/**
	 * Single-line text field.
	 *
	 * @param array $args Field args.
	 */
	public static function render_text( $args ) {
		$settings = self::get_settings();
		$key      = $args['key'];
		$id       = 'ecowitt_weather_alerts_' . $key;
		$name     = self::OPTION_NAME . '[' . $key . ']';
		$value    = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
		$desc_id  = $id . '_description';
		$description = isset( $args['description'] ) ? $args['description'] : '';
		$aria     = '' === trim( (string) $description ) ? '' : ' aria-describedby="' . esc_attr( $desc_id ) . '"';

		echo '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="regular-text"' . $aria . ' />';
		self::render_description( $desc_id, $description );
	}

	/**
	 * Textarea field.
	 *
	 * @param array $args Field args.
	 */
	public static function render_textarea( $args ) {
		$settings    = self::get_settings();
		$key         = $args['key'];
		$id          = 'ecowitt_weather_alerts_' . $key;
		$name        = self::OPTION_NAME . '[' . $key . ']';
		$value       = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
		$desc_id     = $id . '_description';
		$description = isset( $args['description'] ) ? $args['description'] : '';
		$aria        = '' === trim( (string) $description ) ? '' : ' aria-describedby="' . esc_attr( $desc_id ) . '"';

		echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="5" class="large-text"' . $aria . '>' . esc_html( (string) $value ) . '</textarea>';
		self::render_description( $desc_id, $description );
	}

	/**
	 * Reusable email body field.
	 *
	 * @param array $args Field args.
	 */
	public static function render_template_field( $args ) {
		self::render_textarea(
			array(
				'key'         => $args['key'],
				'description' => __( 'Plain text. The same template is used for Frost, Lightning, Pressure, Fog-likely, and Extreme Heat; {alert_name} and {message} identify the event.', 'ecowitt-weather' ),
			)
		);
	}

	/**
	 * Subscriber alert type checkboxes.
	 */
	public static function render_subscriber_alerts() {
		$settings = self::get_settings();
		$selected = isset( $settings['subscriber_alerts'] ) && is_array( $settings['subscriber_alerts'] ) ? $settings['subscriber_alerts'] : array();

		foreach ( self::alert_types() as $key => $label ) {
			$id      = 'ecowitt_weather_alerts_subscriber_' . $key;
			$checked = ! empty( $selected[ $key ] ) ? ' checked="checked"' : '';
			echo '<p><label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::OPTION_NAME . '[subscriber_alerts][' . $key . ']' ) . '" value="1"' . $checked . ' /> ' . esc_html( (string) $label ) . '</label></p>';
		}
	}

	/**
	 * Render optional field description.
	 *
	 * @param string $id   Element id.
	 * @param string $text Description.
	 */
	private static function render_description( $id, $text ) {
		if ( '' === (string) $text ) {
			return;
		}
		echo '<p class="description" id="' . esc_attr( $id ) . '">' . esc_html( (string) $text ) . '</p>';
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = self::get_settings();
		$clean   = array();

		// Sanitization should not inherit one-off runtime filters into saved settings.
		$current = array_merge( self::defaults(), $current );

		$clean['check_interval'] = self::sanitize_int( isset( $input['check_interval'] ) ? $input['check_interval'] : $current['check_interval'], 60, 3600, $current['check_interval'] );
		$clean['admin_battery_enabled'] = ! empty( $input['admin_battery_enabled'] );
		$clean['battery_low_percent']   = self::sanitize_float( isset( $input['battery_low_percent'] ) ? $input['battery_low_percent'] : $current['battery_low_percent'], 0, 100, $current['battery_low_percent'] );
		$clean['battery_low_voltage']   = self::sanitize_float( isset( $input['battery_low_voltage'] ) ? $input['battery_low_voltage'] : $current['battery_low_voltage'], 0, 30, $current['battery_low_voltage'] );

		$clean['subscribers_enabled']           = ! empty( $input['subscribers_enabled'] );
		$clean['include_wordpress_subscribers'] = ! empty( $input['include_wordpress_subscribers'] );
		$clean['subscriber_emails']             = self::sanitize_email_list_setting( isset( $input['subscriber_emails'] ) ? $input['subscriber_emails'] : '' );

		$clean['subscriber_alerts'] = array();
		$submitted_alerts           = isset( $input['subscriber_alerts'] ) && is_array( $input['subscriber_alerts'] ) ? $input['subscriber_alerts'] : array();
		foreach ( array_keys( self::alert_types() ) as $key ) {
			$clean['subscriber_alerts'][ $key ] = ! empty( $submitted_alerts[ $key ] );
		}

		$clean['frost_threshold_c']        = self::sanitize_float( isset( $input['frost_threshold_c'] ) ? $input['frost_threshold_c'] : $current['frost_threshold_c'], -50, 50, $current['frost_threshold_c'] );
		$clean['lightning_distance_km']    = self::sanitize_float( isset( $input['lightning_distance_km'] ) ? $input['lightning_distance_km'] : $current['lightning_distance_km'], 0.1, 500, $current['lightning_distance_km'] );
		$clean['lightning_window_minutes'] = self::sanitize_int( isset( $input['lightning_window_minutes'] ) ? $input['lightning_window_minutes'] : $current['lightning_window_minutes'], 1, 1440, $current['lightning_window_minutes'] );
		$clean['pressure_drop_hpa']        = self::sanitize_float( isset( $input['pressure_drop_hpa'] ) ? $input['pressure_drop_hpa'] : $current['pressure_drop_hpa'], 0.1, 100, $current['pressure_drop_hpa'] );
		$clean['pressure_drop_minutes']    = self::sanitize_int( isset( $input['pressure_drop_minutes'] ) ? $input['pressure_drop_minutes'] : $current['pressure_drop_minutes'], 5, 1440, $current['pressure_drop_minutes'] );
		$clean['fog_temperature_margin_c'] = self::sanitize_float( isset( $input['fog_temperature_margin_c'] ) ? $input['fog_temperature_margin_c'] : $current['fog_temperature_margin_c'], 0, 10, $current['fog_temperature_margin_c'] );
		$clean['fog_humidity_min']         = self::sanitize_float( isset( $input['fog_humidity_min'] ) ? $input['fog_humidity_min'] : $current['fog_humidity_min'], 0, 100, $current['fog_humidity_min'] );
		$clean['fog_wind_max_kmh']         = self::sanitize_float( isset( $input['fog_wind_max_kmh'] ) ? $input['fog_wind_max_kmh'] : $current['fog_wind_max_kmh'], 0, 100, $current['fog_wind_max_kmh'] );
		$clean['extreme_heat_threshold_c'] = self::sanitize_float( isset( $input['extreme_heat_threshold_c'] ) ? $input['extreme_heat_threshold_c'] : $current['extreme_heat_threshold_c'], -50, 60, $current['extreme_heat_threshold_c'] );

		$subject_raw = isset( $input['subscriber_email_subject'] ) ? $input['subscriber_email_subject'] : $current['subscriber_email_subject'];
		$body_raw    = isset( $input['subscriber_email_body'] ) ? $input['subscriber_email_body'] : $current['subscriber_email_body'];
		$subject_raw = self::unslash_scalar( $subject_raw );
		$body_raw    = self::unslash_scalar( $body_raw );

		$clean['subscriber_email_subject'] = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( (string) $subject_raw ) : trim( strip_tags( (string) $subject_raw ) );
		$clean['subscriber_email_body']    = function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( (string) $body_raw ) : trim( strip_tags( (string) $body_raw ) );

		if ( '' === $clean['subscriber_email_subject'] ) {
			$clean['subscriber_email_subject'] = $current['subscriber_email_subject'];
		}
		if ( '' === $clean['subscriber_email_body'] ) {
			$clean['subscriber_email_body'] = $current['subscriber_email_body'];
		}

		// Preserve optional settings added by integrations.
		$saved = function_exists( 'get_option' ) ? get_option( self::OPTION_NAME, array() ) : array();
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( $saved, $clean );
	}

	/**
	 * Sanitize integer.
	 *
	 * @param mixed $value Raw.
	 * @param int   $min Minimum.
	 * @param int   $max Maximum.
	 * @param int   $fallback Fallback.
	 * @return int
	 */
	private static function sanitize_int( $value, $min, $max, $fallback ) {
		if ( ! is_scalar( $value ) || ! is_numeric( $value ) ) {
			return (int) $fallback;
		}
		$number = (int) $value;
		if ( $number < $min ) {
			return $min;
		}
		if ( $number > $max ) {
			return $max;
		}
		return $number;
	}

	/**
	 * Sanitize float.
	 *
	 * @param mixed $value Raw.
	 * @param float $min Minimum.
	 * @param float $max Maximum.
	 * @param float $fallback Fallback.
	 * @return float
	 */
	private static function sanitize_float( $value, $min, $max, $fallback ) {
		if ( ! is_scalar( $value ) || ! is_numeric( $value ) ) {
			return (float) $fallback;
		}
		$number = (float) $value;
		if ( ! self::is_finite( $number ) ) {
			return (float) $fallback;
		}
		if ( $number < $min ) {
			return (float) $min;
		}
		if ( $number > $max ) {
			return (float) $max;
		}
		return $number;
	}

	/**
	 * Unslash scalar.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	private static function unslash_scalar( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		if ( function_exists( 'wp_unslash' ) ) {
			return (string) wp_unslash( (string) $value );
		}
		return stripslashes( (string) $value );
	}

	/**
	 * Sanitize subscriber email list for storage.
	 *
	 * @param mixed $raw Raw list.
	 * @return string One valid email per line. Invalid entries are not retained.
	 */
	private static function sanitize_email_list_setting( $raw ) {
		$emails = self::parse_email_list( $raw );
		return implode( "\n", $emails );
	}

	/**
	 * Parse and validate email list.
	 *
	 * @param mixed $raw Raw list.
	 * @return string[]
	 */
	public static function parse_email_list( $raw ) {
		if ( is_array( $raw ) ) {
			if ( function_exists( 'wp_unslash' ) ) {
				$raw = wp_unslash( $raw );
			}
			$parts = array();
			foreach ( $raw as $raw_part ) {
				if ( is_scalar( $raw_part ) ) {
					$parts[] = (string) $raw_part;
				}
			}
		} else {
			$raw   = self::unslash_scalar( $raw );
			$parts = preg_split( '/[\s,;]+/', $raw );
		}
		if ( ! is_array( $parts ) ) {
			$parts = array();
		}

		$emails = array();
		foreach ( $parts as $part ) {
			if ( ! is_scalar( $part ) ) {
				continue;
			}
			$email = trim( (string) $part );
			if ( '' === $email ) {
				continue;
			}
			if ( function_exists( 'sanitize_email' ) ) {
				$email = sanitize_email( $email );
			}
			if ( ! self::is_valid_email( $email ) ) {
				continue;
			}
			$emails[] = $email;
		}

		$emails = array_values( array_unique( $emails ) );
		sort( $emails );
		return $emails;
	}

	/**
	 * Whether value is a valid email.
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	private static function is_valid_email( $email ) {
		if ( function_exists( 'is_email' ) ) {
			return (bool) is_email( $email );
		}
		return false !== filter_var( $email, FILTER_VALIDATE_EMAIL );
	}

	/**
	 * Schedule event.
	 */
	public static function schedule_events() {
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_event' ) ) {
			return;
		}
		if ( wp_next_scheduled( self::EVENT_HOOK ) ) {
			return;
		}
		wp_schedule_event( time() + 60, self::SCHEDULE_NAME, self::EVENT_HOOK );
	}

	/**
	 * Reschedule after settings changes.
	 */
	public static function reschedule() {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::EVENT_HOOK );
		}
		self::schedule_events();
	}

	/**
	 * Activation.
	 */
	public static function activate() {
		if ( function_exists( 'get_option' ) && function_exists( 'add_option' ) && false === get_option( self::OPTION_NAME, false ) ) {
			add_option( self::OPTION_NAME, self::defaults(), '', 'no' );
		}
		if ( function_exists( 'get_option' ) && function_exists( 'add_option' ) && false === get_option( self::STATE_OPTION, false ) ) {
			add_option( self::STATE_OPTION, self::empty_state(), '', 'no' );
		}
		self::schedule_events();
	}

	/**
	 * Deactivation.
	 */
	public static function deactivate() {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::EVENT_HOOK );
		}
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::LOCK_OPTION );
		}
	}

	/**
	 * Register custom cron schedule.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public static function cron_schedules( $schedules ) {
		if ( ! is_array( $schedules ) ) {
			$schedules = array();
		}
		$schedules[ self::SCHEDULE_NAME ] = array(
			'interval' => self::check_interval(),
			'display'  => __( 'Ecowitt Weather alert checks', 'ecowitt-weather' ),
		);
		return $schedules;
	}

	/**
	 * Configured check interval.
	 *
	 * @return int Seconds.
	 */
	public static function check_interval() {
		$settings = self::get_settings();
		$interval = isset( $settings['check_interval'] ) ? (int) $settings['check_interval'] : 300;
		$interval = max( 60, min( 3600, $interval ) );
		if ( function_exists( 'apply_filters' ) ) {
			$interval = (int) apply_filters( 'ecowitt_weather_alert_check_interval', $interval );
		}
		return max( 60, $interval );
	}

	/**
	 * Empty runtime state.
	 *
	 * @return array
	 */
	public static function empty_state() {
		return array(
			'alerts'             => array(),
			'admin_battery'      => array(),
			'pressure_history'   => array(),
			'pressure_source'    => '',
			'lightning_events'   => array(),
			'lightning_count'    => null,
			'lightning_count_at' => null,
			'last_checked_at'    => null,
			'last_error'         => '',
		);
	}

	/**
	 * Run all due checks. Safe to call manually for testing.
	 *
	 * @param int|null $now Optional Unix timestamp.
	 */
	public static function run_checks( $now = null ) {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return;
		}

		$now = null === $now ? time() : (int) $now;
		if ( ! self::acquire_lock( $now ) ) {
			return;
		}

		$settings = self::get_settings();
		$state    = self::normalize_state( get_option( self::STATE_OPTION, array() ) );
		$state['last_checked_at'] = $now;

		try {
			if ( ! class_exists( 'Ecowitt_Weather_API' ) || ! Ecowitt_Weather_API::is_configured() ) {
				$state['last_error'] = __( 'Ecowitt Weather is not configured.', 'ecowitt-weather' );
				update_option( self::STATE_OPTION, $state );
				return;
			}

			$result = Ecowitt_Weather_API::get_realtime( true );
			if ( empty( $result['success'] ) ) {
				$state['last_error'] = ! empty( $result['error'] ) ? (string) $result['error'] : ( ! empty( $result['msg'] ) ? (string) $result['msg'] : __( 'Could not retrieve Ecowitt readings.', 'ecowitt-weather' ) );
				update_option( self::STATE_OPTION, $state );
				return;
			}

			$sensors = isset( $result['sensors'] ) && is_array( $result['sensors'] ) ? $result['sensors'] : array();
			$state['last_error'] = '';

			if ( class_exists( 'Ecowitt_Weather_Extras' ) ) {
				Ecowitt_Weather_Extras::record_indoor_humidity( $sensors, $now );
			}

			$state = self::process_admin_battery( $sensors, $settings, $state, $now );
			$state = self::process_subscriber_alerts( $sensors, $settings, $state, $now );

			update_option( self::STATE_OPTION, $state );
		} catch ( Exception $exception ) {
			$state['last_error'] = $exception->getMessage();
			update_option( self::STATE_OPTION, $state );
		} finally {
			self::release_lock();
		}
	}

	/**
	 * Normalize persistent state.
	 *
	 * @param mixed $state Saved state.
	 * @return array
	 */
	private static function normalize_state( $state ) {
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		$defaults = self::empty_state();
		$state    = array_merge( $defaults, $state );
		if ( ! is_array( $state['alerts'] ) ) {
			$state['alerts'] = array();
		}
		if ( ! is_array( $state['admin_battery'] ) ) {
			$state['admin_battery'] = array();
		}
		if ( ! is_array( $state['pressure_history'] ) ) {
			$state['pressure_history'] = array();
		}
		if ( ! is_array( $state['lightning_events'] ) ) {
			$state['lightning_events'] = array();
		}
		return $state;
	}

	/**
	 * Process administrator per-sensor battery alerts.
	 *
	 * @param array $sensors Sensors.
	 * @param array $settings Settings.
	 * @param array $state State.
	 * @param int   $now Timestamp.
	 * @return array
	 */
	private static function process_admin_battery( array $sensors, array $settings, array $state, $now ) {
		if ( empty( $settings['admin_battery_enabled'] ) ) {
			$state['admin_battery'] = array();
			return $state;
		}

		$latches = $state['admin_battery'];
		foreach ( $sensors as $sensor_key => $sensor ) {
			$sensor_key = (string) $sensor_key;
			if ( 0 !== strpos( strtolower( $sensor_key ), 'battery.' ) || ! is_array( $sensor ) ) {
				continue;
			}

			$condition = self::battery_condition( $sensor_key, $sensor, $settings );
			if ( null === $condition ) {
				continue; // Unknown readings are not proof that a low battery has recovered.
			}

			if ( ! $condition ) {
				unset( $latches[ $sensor_key ] ); // Re-arm only after this sensor returns to normal.
				continue;
			}

			$was_active = isset( $latches[ $sensor_key ] ) && ! empty( $latches[ $sensor_key ]['active'] );
			if ( ! $was_active ) {
				$latches[ $sensor_key ] = array(
					'active'       => true,
					'notified'     => false,
					'triggered_at' => $now,
				);
			}

			$details = self::battery_details( $sensor_key, $sensor, $settings );
			$send_callback = function () use ( $sensor_key, $details, $latches, $sensors, $settings, $now ) {
				return self::send_admin_battery_alert( $sensor_key, $details, $sensors, $settings, $now );
			};

			if ( empty( $latches[ $sensor_key ]['notified'] ) ) {
				$sent = call_user_func( $send_callback );
				$latches[ $sensor_key ]['last_mail_result'] = $sent ? 'accepted' : 'failed';
				if ( $sent ) {
					$latches[ $sensor_key ]['notified']     = true;
					$latches[ $sensor_key ]['last_email_at'] = $now;
				}
			}
		}

		$state['admin_battery'] = $latches;
		return $state;
	}

	/**
	 * Determine whether a battery reading is low, normal, or unknown.
	 *
	 * Official Ecowitt encodings are handled where documented. Unknown numeric
	 * encodings are not guessed. Filters can refine hardware-specific behavior.
	 *
	 * @param string $sensor_key Sensor key.
	 * @param array  $sensor Sensor record.
	 * @param array  $settings Settings.
	 * @return bool|null
	 */
	public static function battery_condition( $sensor_key, array $sensor, array $settings ) {
		$value_raw = array_key_exists( 'value', $sensor ) ? $sensor['value'] : null;
		$unit      = self::sensor_unit( $sensor );
		$key_lc    = strtolower( (string) $sensor_key );
		$unit_lc   = strtolower( trim( $unit ) );

		if ( is_scalar( $value_raw ) && ! is_numeric( $value_raw ) ) {
			$value_lc = strtolower( trim( (string) $value_raw ) );
			if ( in_array( $value_lc, array( 'low', 'low battery', 'battery low', 'empty', 'depleted', 'almost depleted', '1:low battery', 'true', 'yes', 'fault', 'failed' ), true ) ) {
				$result = true;
			} elseif ( in_array( $value_lc, array( 'normal', 'ok', 'okay', 'full', 'good', 'false', 'no', '0:normal' ), true ) ) {
				$result = false;
			} elseif ( '' === $value_lc ) {
				return null;
			} else {
				return null;
			}
		} else {
			$number = self::numeric_value( $sensor, 'value' );
			if ( null === $number ) {
				return null;
			}

			$result = null;
			$pentastep_keys = self::pentastep_battery_keys();
			$binary_keys    = self::binary_battery_keys();
			$voltage_keys   = self::voltage_battery_keys();

			if ( false !== strpos( $unit_lc, '%' ) || in_array( $key_lc, self::percentage_battery_keys(), true ) ) {
				$threshold = isset( $settings['battery_low_percent'] ) ? (float) $settings['battery_low_percent'] : 20;
				$result    = $number <= $threshold;
			} elseif ( in_array( $unit_lc, array( 'v', 'volt', 'volts', 'voltage' ), true ) || in_array( $key_lc, $voltage_keys, true ) ) {
				$threshold = isset( $settings['battery_low_voltage'] ) ? (float) $settings['battery_low_voltage'] : 1.1;
				$result    = $number <= $threshold;
			} elseif ( in_array( $key_lc, $pentastep_keys, true ) ) {
				// Ecowitt pentastep: 0 almost depleted; 1 = 1~20%; 2~5 progressively fuller.
				$result = $number <= 1;
			} elseif ( in_array( $key_lc, $binary_keys, true ) ) {
				// Ecowitt binary: 1 = low battery; 0 = normal.
				$result = 1.0 === $number;
			}
		}

		if ( null !== $result && function_exists( 'apply_filters' ) ) {
			$result = apply_filters( 'ecowitt_weather_battery_low', $result, $sensor_key, $sensor, $settings );
		}

		if ( null === $result ) {
			return null;
		}
		return (bool) $result;
	}

	/**
	 * Battery keys using Ecowitt pentastep 0–5 encoding.
	 *
	 * @return string[]
	 */
	private static function pentastep_battery_keys() {
		$keys = array(
			'battery.lightning_sensor',
			'battery.aqi_combo_sensor',
			'battery.water_leak_sensor_ch1',
			'battery.water_leak_sensor_ch2',
			'battery.water_leak_sensor_ch3',
			'battery.water_leak_sensor_ch4',
			'battery.pm25_sensor_ch1',
			'battery.pm25_sensor_ch2',
			'battery.pm25_sensor_ch3',
			'battery.pm25_sensor_ch4',
		);
		return $keys;
	}

	/**
	 * Battery keys using Ecowitt binary 1-low/0-normal encoding.
	 *
	 * @return string[]
	 */
	private static function binary_battery_keys() {
		$keys = array(
			'battery.t_rh_p_sensor',
			'battery.outdoor_t_rh_sensor',
			'battery.sensor_array',
		);
		for ( $i = 1; $i <= 8; $i++ ) {
			$keys[] = 'battery.temp_humidity_sensor_ch' . $i;
		}
		return $keys;
	}

	/**
	 * Battery keys documented as voltage when no explicit unit is returned.
	 *
	 * @return string[]
	 */
	private static function voltage_battery_keys() {
		$keys = array(
			'battery.ws1900_console',
			'battery.ws1800_console',
			'battery.console',
			'battery.wind_sensor',
			'battery.haptic_array_battery',
			'battery.haptic_array_capacitor',
			'battery.sonic_array',
			'battery.rainfall_sensor',
			'battery.bgt_sensor',
		);
		for ( $i = 1; $i <= 16; $i++ ) {
			$keys[] = 'battery.soilmoisture_sensor_ch' . $i;
			$keys[] = 'battery.soilmoisture_ec_sensor_ch' . $i;
		}
		for ( $i = 1; $i <= 8; $i++ ) {
			$keys[] = 'battery.temperature_sensor_ch' . $i;
			$keys[] = 'battery.leaf_wetness_sensor_ch' . $i;
		}
		for ( $i = 1; $i <= 4; $i++ ) {
			$keys[] = 'battery.ldsbatt_' . $i;
		}
		return $keys;
	}

	/**
	 * Battery keys documented as percentage when no explicit unit is returned.
	 *
	 * @return string[]
	 */
	private static function percentage_battery_keys() {
		return array( 'battery.ws6006_console' );
	}

	/**
	 * Battery event details for email.
	 *
	 * @param string $sensor_key Sensor key.
	 * @param array  $sensor Sensor.
	 * @param array  $settings Settings.
	 * @return array
	 */
	private static function battery_details( $sensor_key, array $sensor, array $settings ) {
		$value  = array_key_exists( 'value', $sensor ) && is_scalar( $sensor['value'] ) ? (string) $sensor['value'] : '';
		$unit   = self::sensor_unit( $sensor );
		$reason = __( 'Ecowitt reports a low battery.', 'ecowitt-weather' );

		if ( false !== strpos( strtolower( $unit ), '%' ) || in_array( strtolower( $sensor_key ), self::percentage_battery_keys(), true ) ) {
			$reason = sprintf( __( 'Battery percentage is at or below %s%%.', 'ecowitt-weather' ), self::format_number( isset( $settings['battery_low_percent'] ) ? $settings['battery_low_percent'] : 20, 0 ) );
		} elseif ( in_array( strtolower( $unit ), array( 'v', 'volt', 'volts', 'voltage' ), true ) || in_array( strtolower( $sensor_key ), self::voltage_battery_keys(), true ) ) {
			$reason = sprintf( __( 'Battery voltage is at or below %s V.', 'ecowitt-weather' ), self::format_number( isset( $settings['battery_low_voltage'] ) ? $settings['battery_low_voltage'] : 1.1, 2 ) );
		} elseif ( in_array( strtolower( $sensor_key ), self::pentastep_battery_keys(), true ) ) {
			$reason = __( 'Ecowitt pentastep battery level is 0 (almost depleted) or 1 (1~20%); levels 2~5 are normal.', 'ecowitt-weather' );
		} elseif ( in_array( strtolower( $sensor_key ), self::binary_battery_keys(), true ) ) {
			$reason = __( 'Ecowitt battery flag is 1 (low); 0 is normal.', 'ecowitt-weather' );
		}

		$label = class_exists( 'Ecowitt_Weather_Renderer' ) ? Ecowitt_Weather_Renderer::humanize_sensor_key( $sensor_key ) : $sensor_key;

		return array(
			'sensor_key'   => $sensor_key,
			'sensor_label' => $label,
			'current_value' => $value,
			'source_value'  => $value,
			'source_unit'   => $unit,
			'unit'          => $unit,
			'reason'        => $reason,
			'message'       => $reason,
			'sensor_time'   => isset( $sensor['time'] ) && is_scalar( $sensor['time'] ) ? (string) $sensor['time'] : '',
		);
	}

	/**
	 * Send administrator battery email.
	 *
	 * @param string $sensor_key Sensor key.
	 * @param array  $details Event details.
	 * @param array  $sensors All sensors.
	 * @param array  $settings Settings.
	 * @param int    $now Timestamp.
	 * @return bool
	 */
	private static function send_admin_battery_alert( $sensor_key, array $details, array $sensors, array $settings, $now ) {
		$recipients = self::admin_recipients( $sensor_key, $sensors, $settings );
		if ( empty( $recipients ) ) {
			return false;
		}

		$site_name = self::site_name();
		$label     = isset( $details['sensor_label'] ) ? (string) $details['sensor_label'] : $sensor_key;
		$subject   = sprintf( __( '[%1$s] Battery low: %2$s', 'ecowitt-weather' ), $site_name, $label );
		$subject   = preg_replace( '/[\r\n]+/', ' ', $subject );

		$lines = array(
			sprintf( __( 'Battery low level reported on %s.', 'ecowitt-weather' ), $site_name ),
			'',
			sprintf( __( 'Sensor: %s', 'ecowitt-weather' ), $label ),
			sprintf( __( 'Sensor key: %s', 'ecowitt-weather' ), $sensor_key ),
			sprintf( __( 'Current value: %1$s %2$s', 'ecowitt-weather' ), isset( $details['current_value'] ) ? (string) $details['current_value'] : '', isset( $details['unit'] ) ? (string) $details['unit'] : '' ),
			sprintf( __( 'Reason: %s', 'ecowitt-weather' ), isset( $details['reason'] ) ? (string) $details['reason'] : '' ),
		);
		if ( ! empty( $details['sensor_time'] ) && class_exists( 'Ecowitt_Weather_Renderer' ) ) {
			$lines[] = sprintf( __( 'Sensor last updated: %s', 'ecowitt-weather' ), Ecowitt_Weather_Renderer::format_time( $details['sensor_time'] ) );
		}
		$lines[] = '';
		$lines[] = sprintf( __( 'Checked at: %s', 'ecowitt-weather' ), self::format_timestamp( $now ) );
		$lines[] = sprintf( __( 'Site: %s', 'ecowitt-weather' ), self::site_url() );
		$lines[] = '';
		$lines[] = __( 'You will not receive another message for this sensor until it returns to normal and then reports low again.', 'ecowitt-weather' );

		$body = implode( "\n", $lines );
		return self::send_mail( $recipients, (string) $subject, $body, $sensor_key, 'admin_battery' );
	}

	/**
	 * Administrator recipients.
	 *
	 * @param string $sensor_key Sensor key.
	 * @param array  $sensors Sensors.
	 * @param array  $settings Settings.
	 * @return string[]
	 */
	private static function admin_recipients( $sensor_key, array $sensors, array $settings ) {
		$admin_email = function_exists( 'get_option' ) ? (string) get_option( 'admin_email', '' ) : '';
		$recipients  = self::is_valid_email( $admin_email ) ? array( $admin_email ) : array();
		if ( function_exists( 'apply_filters' ) ) {
			$recipients = apply_filters( 'ecowitt_weather_admin_battery_recipients', $recipients, $sensor_key, $sensors, $settings );
		}
		if ( ! is_array( $recipients ) ) {
			$recipients = array();
		}
		return self::validate_recipients( $recipients );
	}

	/**
	 * Process subscriber conditions.
	 *
	 * @param array $sensors Sensors.
	 * @param array $settings Settings.
	 * @param array $state State.
	 * @param int   $now Timestamp.
	 * @return array
	 */
	private static function process_subscriber_alerts( array $sensors, array $settings, array $state, $now ) {
		$subscribers_enabled = ! empty( $settings['subscribers_enabled'] );
		$alert_settings      = isset( $settings['subscriber_alerts'] ) && is_array( $settings['subscriber_alerts'] ) ? $settings['subscriber_alerts'] : array();
		$latches             = $state['alerts'];

		$frost_threshold = isset( $settings['frost_threshold_c'] ) ? (float) $settings['frost_threshold_c'] : 2;
		$heat_threshold  = isset( $settings['extreme_heat_threshold_c'] ) ? (float) $settings['extreme_heat_threshold_c'] : 30;
		$temperature_c   = self::temperature_c( $sensors, 'outdoor.temperature' );

		// Frost: at or below threshold; clear only when reading is above it.
		$frost_condition = null === $temperature_c ? null : $temperature_c <= $frost_threshold;
		$frost_details   = array(
			'current_value' => self::format_number( $temperature_c, 1 ),
			'unit'          => '°C',
			'threshold'     => self::format_number( $frost_threshold, 1 ),
			'message'       => sprintf( __( 'Outdoor temperature is at or below the frost threshold of %s °C.', 'ecowitt-weather' ), self::format_number( $frost_threshold, 1 ) ),
			'details'       => sprintf( __( 'Outdoor temperature: %1$s °C. Frost threshold: %2$s °C.', 'ecowitt-weather' ), self::format_number( $temperature_c, 1 ), self::format_number( $frost_threshold, 1 ) ),
			'sensor_key'    => 'outdoor.temperature',
			'temperature_c' => self::format_number( $temperature_c, 1 ),
			'source_value'  => self::sensor_value_string( $sensors, 'outdoor.temperature' ),
			'source_unit'   => self::sensor_unit_string( $sensors, 'outdoor.temperature' ),
		);
		if ( null !== $temperature_c ) {
			$frost_details['message'] = sprintf( __( 'Outdoor temperature %1$s °C is at or below the frost threshold %2$s °C.', 'ecowitt-weather' ), self::format_number( $temperature_c, 1 ), self::format_number( $frost_threshold, 1 ) );
		}

		$latches['frost'] = self::advance_alert(
			isset( $latches['frost'] ) ? $latches['frost'] : array(),
			$frost_condition,
			$subscribers_enabled && ! empty( $alert_settings['frost'] ),
			function ( $payload ) {
				return self::send_subscriber_alert( 'frost', $payload );
			},
			$frost_details,
			$now
		);

		// Lightning: observed count increases, qualifying distance, rolling window.
		$lightning_state    = self::update_lightning_history( $sensors, $state['lightning_events'], $state['lightning_count'], $state['lightning_count_at'], $now );
		$state['lightning_events']   = $lightning_state['events'];
		$state['lightning_count']    = $lightning_state['count'];
		$state['lightning_count_at'] = $lightning_state['count_at'];

		$lightning_distance_km = isset( $settings['lightning_distance_km'] ) ? (float) $settings['lightning_distance_km'] : 16;
		$lightning_window_minutes = isset( $settings['lightning_window_minutes'] ) ? (int) $settings['lightning_window_minutes'] : 15;
		$lightning_window_seconds = max( 60, $lightning_window_minutes * 60 );
		$cutoff      = $now - $lightning_window_seconds;
		$window_events = array();
		foreach ( $state['lightning_events'] as $event ) {
			if ( ! is_array( $event ) || ! isset( $event['timestamp'] ) || (int) $event['timestamp'] < $cutoff ) {
				continue;
			}
			$window_events[] = $event;
		}

		$qualifying_events = array();
		foreach ( $window_events as $event ) {
			if ( ! isset( $event['distance_km'] ) || ! is_numeric( $event['distance_km'] ) ) {
				continue;
			}
			if ( (float) $event['distance_km'] <= $lightning_distance_km ) {
				$qualifying_events[] = $event;
			}
		}
		$lightning_condition = null;
		if ( null === self::numeric_value( isset( $sensors['lightning.count'] ) && is_array( $sensors['lightning.count'] ) ? $sensors['lightning.count'] : array(), 'value' ) ) {
			$lightning_condition = null;
		} elseif ( ! empty( $qualifying_events ) ) {
			$lightning_condition = true;
		} elseif ( null !== $state['lightning_count_at'] ) {
			// We have a readable cumulative count and no qualifying strike in window.
			$lightning_condition = false;
		}

		$closest_distance = null;
		foreach ( $qualifying_events as $event ) {
			if ( null === $closest_distance || (float) $event['distance_km'] < $closest_distance ) {
				$closest_distance = (float) $event['distance_km'];
			}
		}
		$latest_event = ! empty( $qualifying_events ) ? $qualifying_events[ count( $qualifying_events ) - 1 ] : null;
		$lightning_count = count( $qualifying_events );
		$lightning_details = array(
			'current_value' => null === $closest_distance ? self::format_number( self::distance_km( $sensors, 'lightning.distance' ), 1 ) : self::format_number( $closest_distance, 1 ),
			'unit'          => 'km',
			'threshold'     => self::format_number( $lightning_distance_km, 1 ),
			'message'       => sprintf( __( 'Observed lightning strike(s) within %1$s km in the last %2$s minutes.', 'ecowitt-weather' ), self::format_number( $lightning_distance_km, 1 ), $lightning_window_minutes ),
			'details'       => sprintf( __( 'Qualifying strikes observed in window: %1$s. Closest observed distance: %2$s km. Lightning distance threshold: %3$s km. Window: %4$s minutes.', 'ecowitt-weather' ), $lightning_count, null === $closest_distance ? 'n/a' : self::format_number( $closest_distance, 1 ), self::format_number( $lightning_distance_km, 1 ), $lightning_window_minutes ),
			'sensor_key'    => 'lightning.distance',
			'lightning_distance_km' => null === $closest_distance ? '' : self::format_number( $closest_distance, 1 ),
			'lightning_count' => $lightning_count,
			'lightning_window_minutes' => $lightning_window_minutes,
			'lightning_distance_threshold_km' => self::format_number( $lightning_distance_km, 1 ),
			'source_value'  => self::sensor_value_string( $sensors, 'lightning.distance' ),
			'source_unit'   => self::sensor_unit_string( $sensors, 'lightning.distance' ),
			'latest_event_at' => is_array( $latest_event ) && isset( $latest_event['timestamp'] ) ? self::format_timestamp( (int) $latest_event['timestamp'] ) : '',
		);

		$latches['lightning'] = self::advance_alert(
			isset( $latches['lightning'] ) ? $latches['lightning'] : array(),
			$lightning_condition,
			$subscribers_enabled && ! empty( $alert_settings['lightning'] ),
			function ( $payload ) {
				return self::send_subscriber_alert( 'lightning', $payload );
			},
			$lightning_details,
			$now
		);

		// Pressure trend. Convert readings to hPa before comparing.
		$pressure_reading = self::pressure_reading( $sensors );
		if ( null !== $pressure_reading ) {
			if ( ! empty( $state['pressure_source'] ) && $state['pressure_source'] !== $pressure_reading['source'] ) {
				$state['pressure_history'] = array();
			}
			$state['pressure_source'] = $pressure_reading['source'];
			$state['pressure_history'][] = array(
				'timestamp'    => $now,
				'pressure_hpa' => $pressure_reading['pressure_hpa'],
			);
		}

		$pressure_drop_threshold = isset( $settings['pressure_drop_hpa'] ) ? (float) $settings['pressure_drop_hpa'] : 4;
		$pressure_drop_minutes   = isset( $settings['pressure_drop_minutes'] ) ? (int) $settings['pressure_drop_minutes'] : 60;
		$pressure_window_seconds = max( 300, $pressure_drop_minutes * 60 );
		$pressure_result         = self::evaluate_pressure_drop( $state['pressure_history'], $pressure_window_seconds, $pressure_drop_threshold, $now );

		$pressure_details = array(
			'current_value' => null === $pressure_reading ? '' : self::format_number( $pressure_reading['pressure_hpa'], 1 ),
			'unit'          => 'hPa',
			'threshold'     => self::format_number( $pressure_drop_threshold, 1 ),
			'message'       => sprintf( __( 'Pressure has dropped at least %1$s hPa in %2$s minutes.', 'ecowitt-weather' ), self::format_number( $pressure_drop_threshold, 1 ), $pressure_drop_minutes ),
			'details'       => __( 'Waiting for enough pressure history to calculate a trend.', 'ecowitt-weather' ),
			'sensor_key'    => null === $pressure_reading ? 'pressure.relative' : $pressure_reading['source'],
			'pressure_drop_minutes' => $pressure_drop_minutes,
			'pressure_drop_threshold_hpa' => self::format_number( $pressure_drop_threshold, 1 ),
		);
		if ( ! empty( $pressure_result['details'] ) ) {
			$pressure_details = array_merge( $pressure_details, $pressure_result['details'] );
		}
		if ( ! empty( $pressure_result['condition'] ) ) {
			$pressure_details['message'] = sprintf(
				__( 'Pressure has fallen %1$s hPa over %2$s minutes (from %3$s to %4$s hPa); threshold %5$s hPa.', 'ecowitt-weather' ),
				$pressure_details['pressure_drop'] ?? self::format_number( $pressure_result['drop'], 1 ),
				$pressure_drop_minutes,
				$pressure_details['pressure_baseline'] ?? self::format_number( $pressure_result['baseline'], 1 ),
				$pressure_details['current_value'] ?? self::format_number( $pressure_result['current'], 1 ),
				self::format_number( $pressure_drop_threshold, 1 )
			);
		}

		$latches['pressure_drop'] = self::advance_alert(
			isset( $latches['pressure_drop'] ) ? $latches['pressure_drop'] : array(),
			isset( $pressure_result['condition'] ) ? $pressure_result['condition'] : null,
			$subscribers_enabled && ! empty( $alert_settings['pressure_drop'] ),
			function ( $payload ) {
				return self::send_subscriber_alert( 'pressure_drop', $payload );
			},
			$pressure_details,
			$now
		);

		// Prune pressure history after evaluation. Retain enough for trend checks.
		$pressure_retain_seconds = max( 86400, $pressure_window_seconds + 600 );
		$pressure_cutoff         = $now - $pressure_retain_seconds;
		$pressure_history        = array();
		foreach ( $state['pressure_history'] as $sample ) {
			if ( ! is_array( $sample ) || ! isset( $sample['timestamp'], $sample['pressure_hpa'] ) ) {
				continue;
			}
			if ( (int) $sample['timestamp'] < $pressure_cutoff || (int) $sample['timestamp'] > $now ) {
				continue;
			}
			if ( ! is_numeric( $sample['pressure_hpa'] ) || ! self::is_finite( (float) $sample['pressure_hpa'] ) ) {
				continue;
			}
			$pressure_history[] = array(
				'timestamp'    => (int) $sample['timestamp'],
				'pressure_hpa' => (float) $sample['pressure_hpa'],
			);
		}
		usort( $pressure_history, array( __CLASS__, 'sort_samples_by_timestamp' ) );
		$state['pressure_history'] = $pressure_history;

		// Fog-likely heuristic. Never call this confirmed fog.
		$dew_point_c = self::temperature_c( $sensors, 'outdoor.dew_point' );
		$humidity    = self::numeric_sensor( $sensors, 'outdoor.humidity' );
		$wind_kmh    = self::wind_speed_kmh( $sensors, 'wind.wind_speed' );

		$fog_margin   = isset( $settings['fog_temperature_margin_c'] ) ? (float) $settings['fog_temperature_margin_c'] : 1;
		$fog_humidity = isset( $settings['fog_humidity_min'] ) ? (float) $settings['fog_humidity_min'] : 95;
		$fog_wind_max = isset( $settings['fog_wind_max_kmh'] ) ? (float) $settings['fog_wind_max_kmh'] : 5;

		$temp_dewpoint_delta = null;
		if ( null !== $temperature_c && null !== $dew_point_c ) {
			$temp_dewpoint_delta = abs( $temperature_c - $dew_point_c );
		}

		if ( null === $temperature_c || null === $dew_point_c || null === $humidity || null === $wind_kmh ) {
			$fog_condition = null;
		} elseif ( $humidity < 0 || $humidity > 100 ) {
			$fog_condition = null; // Unusable humidity is unknown, not a cleared condition.
		} else {
			$fog_condition = $temp_dewpoint_delta <= $fog_margin
				&& $humidity >= $fog_humidity
				&& $wind_kmh <= $fog_wind_max;
		}

		$fog_details = array(
			'current_value' => null === $temp_dewpoint_delta ? '' : self::format_number( $temp_dewpoint_delta, 1 ),
			'unit'          => '°C difference',
			'threshold'     => self::format_number( $fog_margin, 1 ),
			'message'       => __( 'Fog likely (heuristic risk, not detection): temperature is close to dew point, humidity is high, and wind is calm.', 'ecowitt-weather' ),
			'details'       => sprintf(
				__( 'Temperature–dew-point difference: %1$s °C (maximum %2$s °C). Humidity: %3$s%% (minimum %4$s%%). Wind: %5$s km/h (maximum %6$s km/h). This is a risk indicator, not fog detection.', 'ecowitt-weather' ),
				null === $temp_dewpoint_delta ? 'n/a' : self::format_number( $temp_dewpoint_delta, 1 ),
				self::format_number( $fog_margin, 1 ),
				null === $humidity ? 'n/a' : self::format_number( $humidity, 0 ),
				self::format_number( $fog_humidity, 0 ),
				null === $wind_kmh ? 'n/a' : self::format_number( $wind_kmh, 1 ),
				self::format_number( $fog_wind_max, 1 )
			),
			'sensor_key'    => 'outdoor.temperature',
			'temperature_c' => null === $temperature_c ? '' : self::format_number( $temperature_c, 1 ),
			'dew_point_c'   => null === $dew_point_c ? '' : self::format_number( $dew_point_c, 1 ),
			'temperature_dewpoint_delta_c' => null === $temp_dewpoint_delta ? '' : self::format_number( $temp_dewpoint_delta, 1 ),
			'humidity'      => null === $humidity ? '' : self::format_number( $humidity, 0 ),
			'wind_speed_kmh' => null === $wind_kmh ? '' : self::format_number( $wind_kmh, 1 ),
			'fog_temperature_margin_c' => self::format_number( $fog_margin, 1 ),
			'fog_humidity_min' => self::format_number( $fog_humidity, 0 ),
			'fog_wind_max_kmh' => self::format_number( $fog_wind_max, 1 ),
		);

		$latches['fog'] = self::advance_alert(
			isset( $latches['fog'] ) ? $latches['fog'] : array(),
			$fog_condition,
			$subscribers_enabled && ! empty( $alert_settings['fog'] ),
			function ( $payload ) {
				return self::send_subscriber_alert( 'fog', $payload );
			},
			$fog_details,
			$now
		);

		// Extreme heat.
		$heat_condition = null === $temperature_c ? null : $temperature_c >= $heat_threshold;
		$heat_details   = array(
			'current_value' => self::format_number( $temperature_c, 1 ),
			'unit'          => '°C',
			'threshold'     => self::format_number( $heat_threshold, 1 ),
			'message'       => sprintf( __( 'Outdoor temperature has reached the extreme-heat threshold of %s °C.', 'ecowitt-weather' ), self::format_number( $heat_threshold, 1 ) ),
			'details'       => sprintf( __( 'Outdoor temperature: %1$s °C. Extreme-heat threshold: %2$s °C.', 'ecowitt-weather' ), self::format_number( $temperature_c, 1 ), self::format_number( $heat_threshold, 1 ) ),
			'sensor_key'    => 'outdoor.temperature',
			'temperature_c' => self::format_number( $temperature_c, 1 ),
			'source_value'  => self::sensor_value_string( $sensors, 'outdoor.temperature' ),
			'source_unit'   => self::sensor_unit_string( $sensors, 'outdoor.temperature' ),
		);
		if ( null !== $temperature_c ) {
			$heat_details['message'] = sprintf( __( 'Outdoor temperature %1$s °C has reached the extreme-heat threshold %2$s °C.', 'ecowitt-weather' ), self::format_number( $temperature_c, 1 ), self::format_number( $heat_threshold, 1 ) );
		}

		$latches['extreme_heat'] = self::advance_alert(
			isset( $latches['extreme_heat'] ) ? $latches['extreme_heat'] : array(),
			$heat_condition,
			$subscribers_enabled && ! empty( $alert_settings['extreme_heat'] ),
			function ( $payload ) {
				return self::send_subscriber_alert( 'extreme_heat', $payload );
			},
			$heat_details,
			$now
		);

		$state['alerts'] = $latches;
		return $state;
	}

	/**
	 * Advance a single edge-triggered alert latch.
	 *
	 * Condition values are true, false, or null (unknown). Unknown readings do
	 * not clear an active event. When disabled, latch and notified flags reset.
	 *
	 * @param array         $alert Current latch.
	 * @param bool|null     $condition Current condition.
	 * @param bool          $enabled Whether this alert can send.
	 * @param callable      $send Send callback receiving event payload.
	 * @param array         $details Event details.
	 * @param int           $now Timestamp.
	 * @return array
	 */
	public static function advance_alert( array $alert, $condition, $enabled, callable $send, array $details = array(), $now = null ) {
		$now = null === $now ? time() : (int) $now;
		if ( ! $enabled ) {
			return array();
		}

		if ( null === $condition ) {
			$alert['last_checked_at'] = $now;
			$alert['last_condition']  = null;
			return $alert;
		}

		if ( $condition ) {
			$was_active = ! empty( $alert['active'] );
			if ( ! $was_active ) {
				$alert = array(
					'active'       => true,
					'notified'     => false,
					'triggered_at' => $now,
				);
			}

			$alert['active']        = true;
			$alert['last_checked_at'] = $now;
			$alert['last_condition']  = true;
			if ( empty( $alert['notified'] ) ) {
				$payload = array_merge(
					$details,
					array(
						'triggered_at'           => self::format_timestamp( isset( $alert['triggered_at'] ) ? (int) $alert['triggered_at'] : $now ),
						'triggered_at_timestamp' => isset( $alert['triggered_at'] ) ? (int) $alert['triggered_at'] : $now,
					)
				);
				$sent = call_user_func( $send, $payload );
				$alert['last_mail_result'] = $sent ? 'accepted' : 'failed';
				if ( $sent ) {
					$alert['notified']     = true;
					$alert['last_email_at'] = $now;
				}
			}
			return $alert;
		}

		return array(
			'last_checked_at' => $now,
			'last_condition'  => false,
			'cleared_at'      => $now,
		);
	}

	/**
	 * Send one reusable subscriber template email.
	 *
	 * @param string $alert_key Alert type.
	 * @param array  $details Event details.
	 * @return bool
	 */
	public static function send_subscriber_alert( $alert_key, array $details = array() ) {
		$settings = self::get_settings();
		if ( empty( $settings['subscribers_enabled'] ) ) {
			return false;
		}

		$recipients = self::subscriber_recipients( $settings );
		if ( empty( $recipients ) ) {
			return false;
		}

		$alert_types = self::alert_types();
		$alert_name  = isset( $alert_types[ $alert_key ] ) ? $alert_types[ $alert_key ] : (string) $alert_key;
		$alert_name  = isset( $details['alert_name'] ) ? (string) $details['alert_name'] : $alert_name;

		$replacements = self::template_replacements( $alert_key, $alert_name, $details );
		$subject      = self::render_template( isset( $settings['subscriber_email_subject'] ) ? (string) $settings['subscriber_email_subject'] : '[{site_name}] Weather alert: {alert_name}', $replacements );
		$body         = self::render_template( isset( $settings['subscriber_email_body'] ) ? (string) $settings['subscriber_email_body'] : self::default_email_body(), $replacements );

		$subject = preg_replace( '/[\r\n]+/', ' ', $subject );
		$subject = trim( (string) $subject );
		if ( '' === $subject ) {
			$subject = sprintf( __( '[%s] Weather alert: %s', 'ecowitt-weather' ), self::site_name(), $alert_name );
		}

		return self::send_mail( $recipients, $subject, $body, $alert_key, 'subscriber' );
	}

	/**
	 * Build template replacements.
	 *
	 * @param string $alert_key Alert type.
	 * @param string $alert_name Alert label.
	 * @param array  $details Event details.
	 * @return array
	 */
	private static function template_replacements( $alert_key, $alert_name, array $details ) {
		$replacements = array(
			'alert_name'   => $alert_name,
			'alert_type'   => (string) $alert_key,
			'site_name'    => self::site_name(),
			'site_url'     => self::site_url(),
			'admin_url'    => function_exists( 'admin_url' ) ? admin_url() : '',
			'current_value' => '',
			'unit'         => '',
			'threshold'    => '',
			'message'      => '',
			'details'      => '',
			'triggered_at' => '',
			'sensor_key'   => '',
			'source_value' => '',
			'source_unit'  => '',
		);

		foreach ( $details as $key => $value ) {
			if ( ! is_scalar( $value ) && null !== $value ) {
				continue;
			}
			$replacements[ (string) $key ] = null === $value ? '' : (string) $value;
		}

		return $replacements;
	}

	/**
	 * Replace {placeholder} or {{placeholder}} values.
	 *
	 * @param string $template Template.
	 * @param array  $replacements Replacements.
	 * @return string
	 */
	public static function render_template( $template, array $replacements ) {
		$template = (string) $template;
		$replacements = array_map(
			function ( $value ) {
				return is_scalar( $value ) ? (string) $value : '';
			},
			$replacements
		);
		$double = array();
		$single = array();
		foreach ( $replacements as $key => $value ) {
			$single[ '{' . $key . '}' ]   = $value;
			$double[ '{{' . $key . '}}' ] = $value;
		}
		// Replace double-brace forms first.
		$template = strtr( $template, $double );
		return strtr( $template, $single );
	}

	/**
	 * Subscriber recipient list.
	 *
	 * @param array $settings Settings.
	 * @return string[]
	 */
	private static function subscriber_recipients( array $settings ) {
		$recipients = self::parse_email_list( isset( $settings['subscriber_emails'] ) ? $settings['subscriber_emails'] : '' );

		if ( ! empty( $settings['include_wordpress_subscribers'] ) && function_exists( 'get_users' ) ) {
			$users = get_users(
				array(
					'role'   => 'subscriber',
					'fields' => array( 'ID', 'user_email' ),
				)
			);
			if ( is_array( $users ) ) {
				foreach ( $users as $user ) {
					if ( is_object( $user ) && isset( $user->user_email ) ) {
						$user_id = isset( $user->ID ) ? (int) $user->ID : 0;
						$opted_out = $user_id > 0 && function_exists( 'get_user_meta' ) && '0' === (string) get_user_meta( $user_id, self::USER_META_KEY, true );
						if ( ! $opted_out ) {
							$recipients[] = (string) $user->user_email;
						}
					} elseif ( is_array( $user ) && isset( $user['user_email'] ) ) {
						$user_id = isset( $user['ID'] ) ? (int) $user['ID'] : ( isset( $user['id'] ) ? (int) $user['id'] : 0 );
						$opted_out = $user_id > 0 && function_exists( 'get_user_meta' ) && '0' === (string) get_user_meta( $user_id, self::USER_META_KEY, true );
						if ( ! $opted_out ) {
							$recipients[] = (string) $user['user_email'];
						}
					} elseif ( is_string( $user ) && false !== strpos( $user, '@' ) ) {
						$recipients[] = $user;
					}
				}
			}
		}

		$recipients = self::validate_recipients( $recipients );
		if ( function_exists( 'apply_filters' ) ) {
			$recipients = apply_filters( 'ecowitt_weather_subscriber_recipients', $recipients, $settings );
		}
		if ( ! is_array( $recipients ) ) {
			return array();
		}
		return self::validate_recipients( $recipients );
	}

	/**
	 * Validate recipients and remove duplicates.
	 *
	 * @param array $recipients Recipients.
	 * @return string[]
	 */
	private static function validate_recipients( array $recipients ) {
		$clean = array();
		foreach ( $recipients as $recipient ) {
			if ( ! is_scalar( $recipient ) ) {
				continue;
			}
			$email = trim( (string) $recipient );
			if ( '' === $email ) {
				continue;
			}
			if ( function_exists( 'sanitize_email' ) ) {
				$email = sanitize_email( $email );
			}
			if ( ! self::is_valid_email( $email ) ) {
				continue;
			}
			$clean[] = $email;
		}
		$clean = array_values( array_unique( $clean ) );
		sort( $clean );
		return $clean;
	}

	/**
	 * Send mail with filters.
	 *
	 * @param string[] $recipients Recipients.
	 * @param string   $subject Subject.
	 * @param string   $body Body.
	 * @param string   $alert_key Alert key.
	 * @param string   $audience Audience.
	 * @return bool
	 */
	private static function send_mail( array $recipients, $subject, $body, $alert_key = '', $audience = '' ) {
		if ( empty( $recipients ) || ! function_exists( 'wp_mail' ) ) {
			return false;
		}

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( function_exists( 'apply_filters' ) ) {
			$subject  = apply_filters( 'ecowitt_weather_alert_email_subject', $subject, $alert_key, $audience );
			$body     = apply_filters( 'ecowitt_weather_alert_email_body', $body, $alert_key, $audience );
			$headers  = apply_filters( 'ecowitt_weather_alert_email_headers', $headers, $alert_key, $audience );
			$recipients = apply_filters( 'ecowitt_weather_alert_email_recipients', $recipients, $alert_key, $audience );
		}
		if ( ! is_array( $recipients ) || empty( $recipients ) ) {
			return false;
		}
		$recipients = self::validate_recipients( $recipients );
		if ( empty( $recipients ) ) {
			return false;
		}

		$sent = wp_mail( $recipients, (string) $subject, (string) $body, $headers );
		if ( function_exists( 'do_action' ) ) {
			do_action( 'ecowitt_weather_alert_mail_result', $sent, $recipients, $alert_key, $audience );
		}
		return (bool) $sent;
	}

	/**
	 * Update observed lightning events from Ecowitt's cumulative count.
	 *
	 * We can only infer a strike when the count increases between checks. We
	 * record current distance for observed count increases. Missed intermediate
	 * readings, resets, or hardware-specific count semantics cannot be inferred.
	 *
	 * @param array    $sensors Sensors.
	 * @param array    $events Existing events.
	 * @param mixed    $previous_count Previous count.
	 * @param int|null $previous_count_at Previous observation time.
	 * @param int      $now Timestamp.
	 * @return array events/count/count_at
	 */
	public static function update_lightning_history( array $sensors, array $events, $previous_count, $previous_count_at, $now ) {
		$count_sensor = isset( $sensors['lightning.count'] ) && is_array( $sensors['lightning.count'] ) ? $sensors['lightning.count'] : array();
		$current_count = self::numeric_value( $count_sensor, 'value' );
		$distance_km   = self::distance_km( $sensors, 'lightning.distance' );

		// Retain recent events; evaluation uses a shorter configurable window.
		$retain_cutoff = $now - 86400;
		$clean_events  = array();
		foreach ( $events as $event ) {
			if ( ! is_array( $event ) || ! isset( $event['timestamp'] ) ) {
				continue;
			}
			if ( (int) $event['timestamp'] < $retain_cutoff || (int) $event['timestamp'] > $now ) {
				continue;
			}
			$clean_events[] = $event;
		}

		if ( null === $current_count ) {
			return array(
				'events'   => $clean_events,
				'count'    => $previous_count,
				'count_at' => $previous_count_at,
			);
		}

		if ( null !== $previous_count && is_numeric( $previous_count ) ) {
			$previous_count = (float) $previous_count;
			if ( $current_count > $previous_count ) {
				$count_delta = $current_count - $previous_count;
				$event_timestamp = $now;
				$reported_time = self::sensor_timestamp( $count_sensor );
				if ( null !== $reported_time && $reported_time <= $now && $reported_time > $retain_cutoff ) {
					// Use a sensor-reported reading timestamp when it is plausible;
					// otherwise use observation time. A count increase observed now
					// still proves a strike in this interval, but not its exact time.
					$event_timestamp = max( $now - 60, min( $now, $reported_time ) );
					// Never backdate beyond our previous check if available.
					if ( null !== $previous_count_at && (int) $previous_count_at > 0 ) {
						$event_timestamp = max( (int) $previous_count_at, $event_timestamp );
						$event_timestamp = min( $now, $event_timestamp );
					}
				}

				$event = array(
					'timestamp'    => $event_timestamp,
					'distance_km'  => $distance_km,
					'count_delta'  => $count_delta,
					'count'        => $current_count,
					'distance_raw' => array_key_exists( 'value', isset( $sensors['lightning.distance'] ) && is_array( $sensors['lightning.distance'] ) ? $sensors['lightning.distance'] : array() ) ? 'present' : '',
				);
				$clean_events[] = $event;
			}
			// Count reset/rollover, unchanged count, or lower count: no new inference.
		}

		usort( $clean_events, array( __CLASS__, 'sort_samples_by_timestamp' ) );

		return array(
			'events'   => $clean_events,
			'count'    => $current_count,
			'count_at' => $now,
		);
	}

	/**
	 * Sensor timestamp.
	 *
	 * @param array $sensor Sensor.
	 * @return int|null
	 */
	private static function sensor_timestamp( array $sensor ) {
		if ( ! isset( $sensor['time'] ) || ! is_scalar( $sensor['time'] ) || ! is_numeric( $sensor['time'] ) ) {
			return null;
		}
		$timestamp = (int) $sensor['time'];
		return $timestamp > 0 ? $timestamp : null;
	}

	/**
	 * Sort arrays by timestamp.
	 *
	 * @param array $a First.
	 * @param array $b Second.
	 * @return int
	 */
	public static function sort_samples_by_timestamp( $a, $b ) {
		$a_time = isset( $a['timestamp'] ) ? (int) $a['timestamp'] : 0;
		$b_time = isset( $b['timestamp'] ) ? (int) $b['timestamp'] : 0;
		return $a_time <=> $b_time; // PHP 7.4.
	}

	/**
	 * Evaluate pressure drop. Pure/testable.
	 *
	 * @param array $history History samples timestamp/pressure_hpa.
	 * @param int   $window_seconds Required age for baseline.
	 * @param float $threshold_hpa Drop threshold.
	 * @param int   $now Timestamp.
	 * @return array condition bool|null, details array, drop/baseline/current when known
	 */
	public static function evaluate_pressure_drop( array $history, $window_seconds, $threshold_hpa, $now ) {
		$window_seconds = max( 1, (int) $window_seconds );
		$threshold_hpa  = (float) $threshold_hpa;
		$now            = (int) $now;

		$current = null;
		$current_timestamp = null;

		// Find the current reading explicitly; history need not be pre-sorted.
		foreach ( $history as $sample ) {
			if ( ! is_array( $sample ) || ! isset( $sample['timestamp'], $sample['pressure_hpa'] ) || ! is_numeric( $sample['pressure_hpa'] ) ) {
				continue;
			}
			$timestamp = (int) $sample['timestamp'];
			if ( $timestamp > $now || ! self::is_finite( (float) $sample['pressure_hpa'] ) ) {
				continue;
			}
			if ( null === $current_timestamp || $timestamp >= $current_timestamp ) {
				$current = (float) $sample['pressure_hpa'];
				$current_timestamp = $timestamp;
			}
		}

		if ( null === $current ) {
			return array( 'condition' => null );
		}

		$cutoff = $now - $window_seconds;
		$baseline = null;
		$baseline_timestamp = null;
		foreach ( $history as $sample ) {
			if ( ! is_array( $sample ) || ! isset( $sample['timestamp'], $sample['pressure_hpa'] ) || ! is_numeric( $sample['pressure_hpa'] ) ) {
				continue;
			}
			$timestamp = (int) $sample['timestamp'];
			if ( $timestamp > $cutoff || $timestamp > $now || ! self::is_finite( (float) $sample['pressure_hpa'] ) ) {
				continue;
			}
			if ( null === $baseline_timestamp || $timestamp > $baseline_timestamp ) {
				$baseline = (float) $sample['pressure_hpa'];
				$baseline_timestamp = $timestamp;
			}
		}

		if ( null === $baseline || null === $baseline_timestamp ) {
			return array( 'condition' => null, 'current' => $current );
		}

		$drop = $baseline - $current;
		$elapsed = max( 1, $now - $baseline_timestamp ); // Use observation window, not sensor timestamps.
		$condition = $drop >= $threshold_hpa;
		$details = array(
			'pressure_baseline' => self::format_number( $baseline, 1 ),
			'pressure_drop'     => self::format_number( $drop, 1 ),
			'pressure_drop_hpa' => self::format_number( $drop, 1 ),
			'pressure_drop_rate_per_hour' => self::format_number( $drop / ( $elapsed / 3600.0 ), 1 ),
			'baseline_at'       => self::format_timestamp( $baseline_timestamp ),
			'baseline_at_timestamp' => $baseline_timestamp,
			'window_minutes'    => (int) round( $window_seconds / 60 ),
			'details'           => sprintf(
				__( 'Pressure trend: %1$s hPa at %2$s; now %3$s hPa. Change: %4$s hPa over %5$s minutes. Trigger when pressure falls %6$s hPa.', 'ecowitt-weather' ),
				self::format_number( $baseline, 1 ),
				self::format_timestamp( $baseline_timestamp ),
				self::format_number( $current, 1 ),
				self::format_number( $drop, 1 ),
				(int) round( ( $now - $baseline_timestamp ) / 60 ),
				self::format_number( $threshold_hpa, 1 )
			),
		);

		return array(
			'condition' => $condition,
			'current'   => $current,
			'baseline'  => $baseline,
			'drop'      => $drop,
			'details'   => $details,
		);
	}

	/**
	 * Find current pressure in hPa, preferring relative pressure.
	 *
	 * @param array $sensors Sensors.
	 * @return array|null source/pressure_hpa
	 */
	private static function pressure_reading( array $sensors ) {
		foreach ( array( 'pressure.relative', 'pressure.absolute' ) as $key ) {
			$sensor = isset( $sensors[ $key ] ) && is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
			$value  = self::numeric_value( $sensor, 'value' );
			if ( null === $value ) {
				continue;
			}
			$unit = self::sensor_unit( $sensor );
			if ( '' === $unit ) {
				continue;
			}

			if ( class_exists( 'Ecowitt_Weather_Units' ) ) {
				$converted = Ecowitt_Weather_Units::convert_value( $value, $unit, 'hPa', 'pressure' );
				if ( null === $converted || ! self::is_finite( (float) $converted ) ) {
					continue;
				}
				return array( 'source' => $key, 'pressure_hpa' => (float) $converted );
			}

			// Plugin normally always provides Ecowitt_Weather_Units.
			$unit_lc = strtolower( trim( $unit ) );
			if ( in_array( $unit_lc, array( 'hpa', 'mbar', 'mb', 'millibar' ), true ) ) {
				return array( 'source' => $key, 'pressure_hpa' => $value );
			}
		}
		return null;
	}

	/**
	 * Outdoor or other numeric sensor in Celsius.
	 *
	 * @param array  $sensors Sensors.
	 * @param string $key Sensor key.
	 * @return float|null
	 */
	public static function temperature_c( array $sensors, $key ) {
		$sensor = isset( $sensors[ $key ] ) && is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
		$value  = self::numeric_value( $sensor, 'value' );
		if ( null === $value ) {
			return null;
		}

		$unit = self::sensor_unit( $sensor );
		if ( '' === $unit ) {
			return null;
		}

		if ( class_exists( 'Ecowitt_Weather_Units' ) ) {
			$converted = Ecowitt_Weather_Units::convert_value( $value, $unit, '°C', 'temperature' );
			if ( null !== $converted && self::is_finite( (float) $converted ) ) {
				return (float) $converted;
			}
			return null;
		}

		// Fallback for isolated use; normal plugin runtime uses Ecowitt_Weather_Units.
		$unit_lc = strtolower( trim( $unit ) );
		$unit_lc = str_replace( 'º', '°', $unit_lc );
		if ( in_array( $unit_lc, array( 'c', '°c', 'celsius', 'degc', 'degrees celsius' ), true ) ) {
			return $value;
		}
		if ( in_array( $unit_lc, array( 'f', '°f', 'fahrenheit', 'degf', 'degrees fahrenheit' ), true ) ) {
			return ( $value - 32.0 ) * 5.0 / 9.0;
		}
		if ( in_array( $unit_lc, array( 'k', 'kelvin' ), true ) ) {
			return $value - 273.15;
		}
		return null;
	}

	/**
	 * Numeric sensor value.
	 *
	 * @param array  $sensors Sensors.
	 * @param string $key Sensor key.
	 * @return float|null
	 */
	public static function numeric_sensor( array $sensors, $key ) {
		$sensor = isset( $sensors[ $key ] ) && is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
		return self::numeric_value( $sensor, 'value' );
	}

	/**
	 * Numeric array field.
	 *
	 * @param array  $array Array.
	 * @param string $field Field.
	 * @return float|null
	 */
	private static function numeric_value( array $array, $field ) {
		if ( ! array_key_exists( $field, $array ) || ! is_scalar( $array[ $field ] ) || ! is_numeric( $array[ $field ] ) ) {
			return null;
		}
		$value = (float) $array[ $field ];
		return self::is_finite( $value ) ? $value : null;
	}

	/**
	 * Sensor unit.
	 *
	 * @param array $sensor Sensor.
	 * @return string
	 */
	private static function sensor_unit( array $sensor ) {
		return isset( $sensor['unit'] ) && is_scalar( $sensor['unit'] ) ? trim( (string) $sensor['unit'] ) : '';
	}

	/**
	 * Sensor value as scalar string.
	 *
	 * @param array  $sensors Sensors.
	 * @param string $key Sensor key.
	 * @return string
	 */
	private static function sensor_value_string( array $sensors, $key ) {
		$sensor = isset( $sensors[ $key ] ) && is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
		if ( ! array_key_exists( 'value', $sensor ) || ! is_scalar( $sensor['value'] ) ) {
			return '';
		}
		return (string) $sensor['value'];
	}

	/**
	 * Sensor unit string.
	 *
	 * @param array  $sensors Sensors.
	 * @param string $key Sensor key.
	 * @return string
	 */
	private static function sensor_unit_string( array $sensors, $key ) {
		$sensor = isset( $sensors[ $key ] ) && is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
		return self::sensor_unit( $sensor );
	}

	/**
	 * Distance sensor in kilometres.
	 *
	 * @param array  $sensors Sensors.
	 * @param string $key Sensor key.
	 * @return float|null
	 */
	public static function distance_km( array $sensors, $key ) {
		$sensor = isset( $sensors[ $key ] ) && is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
		$value  = self::numeric_value( $sensor, 'value' );
		if ( null === $value || $value < 0 ) {
			return null;
		}
		$unit = self::sensor_unit( $sensor );
		if ( '' === $unit ) {
			return null;
		}

		if ( class_exists( 'Ecowitt_Weather_Units' ) ) {
			$converted = Ecowitt_Weather_Units::convert_value( $value, $unit, 'km', 'distance' );
			if ( null !== $converted && self::is_finite( (float) $converted ) ) {
				return (float) $converted;
			}
			return null;
		}

		$unit_lc = strtolower( trim( $unit ) );
		if ( 'km' === $unit_lc || 'kilometer' === $unit_lc || 'kilometre' === $unit_lc || 'kilometers' === $unit_lc || 'kilometres' === $unit_lc ) {
			return $value;
		}
		if ( 'mi' === $unit_lc || 'mile' === $unit_lc || 'miles' === $unit_lc ) {
			return $value * 1.609344;
		}
		if ( 'm' === $unit_lc || 'meter' === $unit_lc || 'metre' === $unit_lc || 'meters' === $unit_lc || 'metres' === $unit_lc ) {
			return $value / 1000.0;
		}
		return null;
	}

	/**
	 * Wind speed in km/h.
	 *
	 * @param array  $sensors Sensors.
	 * @param string $key Sensor key.
	 * @return float|null
	 */
	public static function wind_speed_kmh( array $sensors, $key ) {
		$sensor = isset( $sensors[ $key ] ) && is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
		$value  = self::numeric_value( $sensor, 'value' );
		if ( null === $value || $value < 0 ) {
			return null;
		}
		$unit = self::sensor_unit( $sensor );
		if ( '' === $unit ) {
			return null;
		}

		if ( class_exists( 'Ecowitt_Weather_Units' ) ) {
			$converted = Ecowitt_Weather_Units::convert_value( $value, $unit, 'km/h', 'speed' );
			if ( null !== $converted && self::is_finite( (float) $converted ) ) {
				return (float) $converted;
			}
			return null;
		}

		$unit_lc = strtolower( trim( $unit ) );
		$compact = str_replace( ' ', '', $unit_lc );
		if ( 'km/h' === $compact || 'kmh' === $compact || 'kph' === $compact || 'km/hr' === $compact ) {
			return $value;
		}
		if ( 'mph' === $compact || 'mi/h' === $compact || 'miles/h' === $compact || 'miles/hr' === $compact ) {
			return $value * 1.609344;
		}
		if ( 'm/s' === $compact || 'ms-1' === $compact || 'msec' === $compact ) {
			return $value * 3.6;
		}
		if ( 'kn' === $compact || 'kt' === $compact || 'kts' === $compact || 'knots' === $compact ) {
			return $value * 1.852;
		}
		return null;
	}

	/**
	 * Format number or empty for null.
	 *
	 * @param mixed $value Number.
	 * @param int   $decimals Decimals.
	 * @return string
	 */
	public static function format_number( $value, $decimals = 1 ) {
		if ( null === $value || ! is_scalar( $value ) || ! is_numeric( $value ) || ! self::is_finite( (float) $value ) ) {
			return '';
		}
		$decimals = max( 0, min( 10, (int) $decimals ) );
		return number_format( (float) $value, $decimals, '.', '' );
	}

	/**
	 * Site name.
	 *
	 * @return string
	 */
	private static function site_name() {
		$name = function_exists( 'get_option' ) ? (string) get_option( 'blogname', '' ) : '';
		if ( function_exists( 'wp_specialchars_decode' ) ) {
			$name = wp_specialchars_decode( $name, ENT_QUOTES );
		}
		return '' !== $name ? $name : __( 'Ecowitt Weather', 'ecowitt-weather' );
	}

	/**
	 * Site URL.
	 *
	 * @return string
	 */
	private static function site_url() {
		if ( function_exists( 'site_url' ) ) {
			return (string) site_url();
		}
		if ( function_exists( 'home_url' ) ) {
			return (string) home_url();
		}
		return '';
	}

	/**
	 * Format Unix timestamp.
	 *
	 * @param int $timestamp Timestamp.
	 * @return string
	 */
	public static function format_timestamp( $timestamp ) {
		$timestamp = (int) $timestamp;
		if ( $timestamp <= 0 ) {
			return '';
		}

		$date_format = function_exists( 'get_option' ) ? (string) get_option( 'date_format', 'Y-m-d' ) : 'Y-m-d';
		$time_format = function_exists( 'get_option' ) ? (string) get_option( 'time_format', 'H:i' ) : 'H:i';
		$format      = trim( $date_format . ' ' . $time_format );
		if ( '' === $format ) {
			$format = 'Y-m-d H:i';
		}

		if ( function_exists( 'wp_date' ) ) {
			return (string) wp_date( $format, $timestamp );
		}
		if ( function_exists( 'date_i18n' ) ) {
			return (string) date_i18n( $format, $timestamp );
		}
		return gmdate( $format, $timestamp );
	}

	/**
	 * Acquire overlap lock.
	 *
	 * @param int $now Timestamp.
	 * @return bool
	 */
	private static function acquire_lock( $now ) {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'add_option' ) ) {
			return true;
		}

		$existing = get_option( self::LOCK_OPTION, null );
		if ( is_numeric( $existing ) && (int) $existing > $now ) {
			return false;
		}
		if ( null !== $existing && false !== $existing ) {
			if ( function_exists( 'delete_option' ) ) {
				delete_option( self::LOCK_OPTION );
			}
		}

		return (bool) add_option( self::LOCK_OPTION, $now + 300, '', 'no' );
	}

	/**
	 * Release overlap lock.
	 */
	private static function release_lock() {
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::LOCK_OPTION );
		}
	}

	/**
	 * PHP finite check.
	 *
	 * @param float $value Number.
	 * @return bool
	 */
	private static function is_finite( $value ) {
		if ( function_exists( 'is_finite' ) ) {
			return is_finite( (float) $value );
		}
		return is_numeric( $value ) && abs( (float) $value ) !== INF;
	}
}
