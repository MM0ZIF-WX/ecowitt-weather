<?php
/**
 * Admin settings page and test action.
 *
 * @package EcowittWeather
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers settings, renders the admin interface, handles test requests.
 */
class Ecowitt_Weather_Admin {

	/**
	 * Settings page slug.
	 */
	const PAGE_SLUG = 'ecowitt-weather';

	/**
	 * Settings group.
	 */
	const SETTINGS_GROUP = 'ecowitt_weather';

	/**
	 * Settings section.
	 */
	const SETTINGS_SECTION = 'ecowitt_weather_api';

	/**
	 * Admin-post action for the test button.
	 */
	const TEST_ACTION = 'ecowitt_weather_test';

	/**
	 * Nonce action for the test button.
	 */
	const TEST_NONCE_ACTION = 'ecowitt_weather_test';

	/**
	 * Nonce field name for the test button.
	 */
	const TEST_NONCE_NAME = 'ecowitt_weather_test_nonce';

	/**
	 * Hook admin actions.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_' . self::TEST_ACTION, array( __CLASS__, 'handle_test_request' ) );
	}

	/**
	 * Register admin menu.
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'Ecowitt Weather', 'ecowitt-weather' ),
			__( 'Ecowitt Weather', 'ecowitt-weather' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-cloud',
			81
		);
	}

	/**
	 * Register WordPress settings API fields.
	 */
	public static function register_settings() {
		$option = Ecowitt_Weather_Plugin::OPTION_NAME;

		register_setting(
			self::SETTINGS_GROUP,
			$option,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);

		add_settings_section(
			self::SETTINGS_SECTION,
			__( 'Ecowitt.net API', 'ecowitt-weather' ),
			array( __CLASS__, 'render_section_intro' ),
			self::PAGE_SLUG
		);

		$fields = array(
			array(
				'key'         => 'unit_system',
				'label'       => __( 'Gauge Unit System', 'ecowitt-weather' ),
				'type'        => 'select',
				'description' => __( 'Convert every compatible gauge and readings table. Metric uses °C, hPa, km/h, mm, mm/h, km and kPa; Nautical uses °C, hPa, knots, mm, mm/h, nautical miles and kPa. Unsupported sensors and explicit per-gauge overrides are unchanged.', 'ecowitt-weather' ),
				'options'     => array(
					'imperial' => __( 'Imperial', 'ecowitt-weather' ),
					'metric'   => __( 'Metric', 'ecowitt-weather' ),
					'nautical' => __( 'Nautical', 'ecowitt-weather' ),
				),
			),
			array(
				'key'         => 'stale_after',
				'label'       => __( 'Stale Data Threshold', 'ecowitt-weather' ),
				'type'        => 'number',
				'min'         => '0',
				'step'        => '1',
				'description' => __( 'Seconds since the sensor’s own last-updated timestamp before a gauge is marked Stale. Default: 300. Enter 0 to disable stale checks. Per-gauge stale_after overrides this value.', 'ecowitt-weather' ),
			),
			array(
				'key'         => 'application_key',
				'label'       => __( 'Application Key', 'ecowitt-weather' ),
				'type'        => 'text',
				'description' => __( 'Required. Created in your ecowitt.net Private Center.', 'ecowitt-weather' ),
			),
			array(
				'key'         => 'api_key',
				'label'       => __( 'API Key', 'ecowitt-weather' ),
				'type'        => 'text',
				'description' => __( 'Required. User-specific API key from ecowitt.net (UUID format).', 'ecowitt-weather' ),
			),
			array(
				'key'         => 'mac',
				'label'       => __( 'Device MAC Address', 'ecowitt-weather' ),
				'type'        => 'text',
				'placeholder' => 'FF:FF:FF:FF:FF:FF',
				'description' => __( 'Required unless IMEI is supplied. Device MAC, e.g. FF:FF:FF:FF:FF:FF.', 'ecowitt-weather' ),
			),
			array(
				'key'         => 'imei',
				'label'       => __( 'Device IMEI', 'ecowitt-weather' ),
				'type'        => 'text',
				'placeholder' => '863879049793071',
				'description' => __( 'Alternative device identifier. Required if no MAC address is supplied.', 'ecowitt-weather' ),
			),
			array(
				'key'         => 'latitude',
				'label'       => __( 'Latitude (Lat)', 'ecowitt-weather' ),
				'type'        => 'number',
				'min'         => '-90',
				'max'         => '90',
				'step'        => 'any',
				'description' => __( 'Saved for weather purposes later. Range: -90 to 90.', 'ecowitt-weather' ),
			),
			array(
				'key'         => 'longitude',
				'label'       => __( 'Longitude (Lon)', 'ecowitt-weather' ),
				'type'        => 'number',
				'min'         => '-180',
				'max'         => '180',
				'step'        => 'any',
				'description' => __( 'Saved for weather purposes later. Range: -180 to 180.', 'ecowitt-weather' ),
			),
		);

		foreach ( $fields as $field ) {
			add_settings_field(
				$field['key'],
				$field['label'],
				array( __CLASS__, 'render_field' ),
				self::PAGE_SLUG,
				self::SETTINGS_SECTION,
				$field
			);
		}

		add_settings_field(
			'clear_api_details',
			__( 'Clear saved API details on save', 'ecowitt-weather' ),
			array( __CLASS__, 'render_clear_api_details' ),
			self::PAGE_SLUG,
			self::SETTINGS_SECTION
		);
	}

	/**
	 * Section intro.
	 */
	public static function render_section_intro() {
		echo '<p>' . esc_html__( 'Enter the details Ecowitt.net needs to identify your account and device. Application Key + API Key are required; provide at least one of MAC or IMEI. Latitude and longitude are saved for weather features.', 'ecowitt-weather' ) . '</p>';
		echo '<p><a href="https://www.ecowitt.net/home/user" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open ecowitt.net Private Center to create keys', 'ecowitt-weather' ) . '</a></p>';
	}

	/**
	 * Render a settings field.
	 *
	 * @param array $args Field args.
	 */
	public static function render_field( $args ) {
		$settings    = Ecowitt_Weather_API::get_settings();
		$key         = $args['key'];
		$type        = isset( $args['type'] ) ? $args['type'] : 'text';
		$value       = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
		$name        = Ecowitt_Weather_Plugin::OPTION_NAME . '[' . $key . ']';
		$id          = 'ecowitt_weather_' . $key;
		$described   = $id . '_description';
		$placeholder = isset( $args['placeholder'] ) ? $args['placeholder'] : '';

		$extra_attrs = '';
		foreach ( array( 'min', 'max', 'step' ) as $attr ) {
			if ( isset( $args[ $attr ] ) && '' !== $args[ $attr ] ) {
				$extra_attrs .= ' ' . $attr . '="' . esc_attr( (string) $args[ $attr ] ) . '"';
			}
		}

		if ( 'select' === $type ) {
			$options_html = '';
			$options      = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : array();
			foreach ( $options as $option_value => $option_label ) {
				$options_html .= '<option value="' . esc_attr( (string) $option_value ) . '"' . selected( (string) $value, (string) $option_value, false ) . '>' . esc_html( (string) $option_label ) . '</option>';
			}

			$select_html = '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" class="regular-text" aria-describedby="' . esc_attr( $described ) . '">' . $options_html . '</select>';
			echo wp_kses(
				$select_html,
				array(
					'select' => array(
						'id'               => true,
						'name'             => true,
						'class'            => true,
						'aria-describedby' => true,
					),
					'option' => array(
						'value'    => true,
						'selected' => true,
					),
				)
			);
		} else {
			$input_html = '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="regular-text" autocomplete="off" placeholder="' . esc_attr( $placeholder ) . '" aria-describedby="' . esc_attr( $described ) . '"' . $extra_attrs . ' />';
			echo wp_kses(
				$input_html,
				array(
					'input' => array(
						'type'             => true,
						'id'               => true,
						'name'             => true,
						'value'            => true,
						'class'            => true,
						'autocomplete'     => true,
						'placeholder'      => true,
						'aria-describedby' => true,
						'min'              => true,
						'max'              => true,
						'step'             => true,
					),
				)
			);
		}

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description" id="' . esc_attr( $described ) . '">' . esc_html( (string) $args['description'] ) . '</p>';
		}
	}

	/**
	 * Render explicit clear checkbox. Blank rendered fields preserve saved details by default.
	 */
	public static function render_clear_api_details() {
		$name = Ecowitt_Weather_Plugin::OPTION_NAME . '[clear_api_details]';
		$id   = 'ecowitt_weather_clear_api_details';
		echo '<label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" /> ' . esc_html__( 'Clear saved Application Key, API Key, MAC, and IMEI on save. Leave any fields you want retained blank, or enter replacements.', 'ecowitt-weather' ) . '</label>';
	}

	/**
	 * Sanitize settings input.
	 *
	 * @param array $input Raw settings.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = array();

		// Read current values once; omitted form fields must not become blank.
		$current_for_optional_keys = function_exists( 'get_option' ) ? get_option( Ecowitt_Weather_Plugin::OPTION_NAME, array() ) : array();
		if ( ! is_array( $current_for_optional_keys ) ) {
			$current_for_optional_keys = array();
		}

		$text_keys        = array( 'application_key', 'api_key', 'mac', 'imei' );
		$clear_api_details = ! empty( $input['clear_api_details'] );
		foreach ( $text_keys as $key ) {
			$saved_value = isset( $current_for_optional_keys[ $key ] ) && is_scalar( $current_for_optional_keys[ $key ] ) ? (string) $current_for_optional_keys[ $key ] : '';
			if ( ! array_key_exists( $key, $input ) ) {
				// Preserve saved values when a caller/form omits a field unless clearing was explicitly requested.
				$clean[ $key ] = $clear_api_details ? '' : $saved_value;
				continue;
			}

			$raw = $input[ $key ];
			if ( ! is_scalar( $raw ) ) {
				$raw = '';
			}
			$raw         = function_exists( 'wp_unslash' ) ? wp_unslash( (string) $raw ) : stripslashes( (string) $raw );
			$raw         = trim( (string) $raw );
			$raw_for_set = trim( sanitize_text_field( $raw ) );

			if ( '' === $raw && '' !== $saved_value && ! $clear_api_details ) {
				// Blank rendered/cached fields do not erase saved API details; explicit clearing is separate.
				$clean[ $key ] = $saved_value;
			} elseif ( $clear_api_details && '' === $raw_for_set ) {
				$clean[ $key ] = '';
			} else {
				$clean[ $key ] = $raw_for_set;
			}
		}

		$latitude_raw   = array_key_exists( 'latitude', $input ) ? $input['latitude'] : ( array_key_exists( 'lat', $input ) ? $input['lat'] : '' );
		$longitude_raw  = array_key_exists( 'longitude', $input ) ? $input['longitude'] : ( array_key_exists( 'lon', $input ) ? $input['lon'] : '' );
		$latitude_blank = null === $latitude_raw || ( is_scalar( $latitude_raw ) && '' === trim( (string) $latitude_raw ) );
		$longitude_blank = null === $longitude_raw || ( is_scalar( $longitude_raw ) && '' === trim( (string) $longitude_raw ) );
		$saved_latitude = isset( $current_for_optional_keys['latitude'] ) ? $current_for_optional_keys['latitude'] : '';
		$saved_longitude = isset( $current_for_optional_keys['longitude'] ) ? $current_for_optional_keys['longitude'] : '';

		if ( $latitude_blank && '' !== trim( (string) $saved_latitude ) ) {
			$clean['latitude'] = (string) $saved_latitude;
		} else {
			$clean['latitude'] = self::sanitize_coordinate( $latitude_raw, -90, 90, 'latitude' );
		}
		if ( $longitude_blank && '' !== trim( (string) $saved_longitude ) ) {
			$clean['longitude'] = (string) $saved_longitude;
		} else {
			$clean['longitude'] = self::sanitize_coordinate( $longitude_raw, -180, 180, 'longitude' );
		}

		// Preserve cache duration if it was not rendered, or set a safe default.
		$current_duration = 300;
		$current          = function_exists( 'get_option' ) ? get_option( Ecowitt_Weather_Plugin::OPTION_NAME, array() ) : array();
		if ( is_array( $current ) && isset( $current['cache_duration'] ) ) {
			$current_duration = (int) $current['cache_duration'];
		}

		$current_stale_after = 300;
		if ( is_array( $current ) && isset( $current['stale_after'] ) && is_numeric( $current['stale_after'] ) ) {
			$current_stale_after = max( 0, (int) $current['stale_after'] );
		}
		$clean['stale_after'] = isset( $input['stale_after'] ) && is_numeric( $input['stale_after'] ) ? max( 0, (int) $input['stale_after'] ) : $current_stale_after;

		$unit_choice = 'imperial';
		if ( is_array( $current ) && isset( $current['unit_system'] ) ) {
			$unit_choice = $current['unit_system'];
		}
		if ( isset( $input['unit_system'] ) ) {
			$unit_choice = $input['unit_system'];
		}
		if ( is_scalar( $unit_choice ) ) {
			$unit_choice = sanitize_text_field( function_exists( 'wp_unslash' ) ? wp_unslash( (string) $unit_choice ) : stripslashes( (string) $unit_choice ) );
		}
		$clean['unit_system'] = class_exists( 'Ecowitt_Weather_Units' ) ? Ecowitt_Weather_Units::normalize_system( $unit_choice ) : 'imperial';
		$clean['cache_duration'] = isset( $input['cache_duration'] ) ? max( 0, min( 3600, absint( $input['cache_duration'] ) ) ) : max( 0, min( 3600, $current_duration ) );

		// Preserve optional settings added by integrations; overwrite plugin-owned keys.
		$current = is_array( $current ) ? $current : array();
		return array_merge( $current, $clean );
	}

	/**
	 * Sanitize latitude/longitude numeric coordinate.
	 *
	 * @param mixed  $value Raw value.
	 * @param float  $min   Minimum valid value.
	 * @param float  $max   Maximum valid value.
	 * @param string $field Field name.
	 * @return string Empty string or numeric string.
	 */
	private static function sanitize_coordinate( $value, $min, $max, $field ) {
		if ( is_array( $value ) || is_object( $value ) || null === $value || '' === trim( (string) $value ) ) {
			return '';
		}

		$value = function_exists( 'wp_unslash' ) ? wp_unslash( (string) $value ) : stripslashes( (string) $value );
		$value = trim( sanitize_text_field( $value ) );

		if ( '' === $value ) {
			return '';
		}

		if ( ! is_numeric( $value ) ) {
			/* translators: %s: field name. */
			self::settings_error( $field, sprintf( __( '%s must be a number.', 'ecowitt-weather' ), $field ) );
			return '';
		}

		$number = (float) $value;
		if ( $number < $min || $number > $max ) {
			/* translators: 1: field name, 2: minimum value, 3: maximum value. */
			self::settings_error( $field, sprintf( __( '%1$s must be between %2$s and %3$s.', 'ecowitt-weather' ), $field, (string) $min, (string) $max ) );
			return '';
		}

		return (string) $number;
	}

	/**
	 * Add a settings error if WordPress is loaded.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 */
	private static function settings_error( $code, $message ) {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( Ecowitt_Weather_Plugin::OPTION_NAME, sanitize_key( $code ), $message, 'error' );
		}
	}

	/**
	 * Handle test button admin-post request.
	 */
	public static function handle_test_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to test Ecowitt Weather.', 'ecowitt-weather' ) );
		}

		check_admin_referer( self::TEST_NONCE_ACTION, self::TEST_NONCE_NAME );

		Ecowitt_Weather_API::test_connection();

		$redirect = add_query_arg(
			array(
				'page'         => self::PAGE_SLUG,
				'ecowitt_test' => '1',
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Render admin page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ecowitt-weather' ) );
		}

		$test    = Ecowitt_Weather_API::get_test_result();
		$sensors = Ecowitt_Weather_API::get_cached_sensors();
		$last    = Ecowitt_Weather_API::get_last_result();

		$cached_sensors = array();
		if ( ! empty( $test['success'] ) && ! empty( $test['sensors'] ) && is_array( $test['sensors'] ) ) {
			$cached_sensors = $test['sensors'];
		} elseif ( ! empty( $sensors ) ) {
			$cached_sensors = $sensors;
		}

		echo '<div class="wrap ecowitt-weather-admin">';
		echo '<h1>' . esc_html__( 'Ecowitt Weather', 'ecowitt-weather' ) . '</h1>';

		if ( isset( $_GET['ecowitt_test'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag after admin-post nonce check.
			if ( ! empty( $test['success'] ) ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Test succeeded. The last set of records is shown below.', 'ecowitt-weather' ) . '</p></div>';
			} else {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Test failed. See details below.', 'ecowitt-weather' ) . '</p></div>';
			}
		}

		if ( function_exists( 'settings_errors' ) ) {
			settings_errors();
		}

		// ------------------------------------------------------------------
		// Settings form.
		// ------------------------------------------------------------------
		echo '<form action="' . esc_url( admin_url( 'options.php' ) ) . '" method="post">';
		settings_fields( self::SETTINGS_GROUP );
		do_settings_sections( self::PAGE_SLUG );
		submit_button( __( 'Save Settings', 'ecowitt-weather' ) );
		echo '</form>';

		// ------------------------------------------------------------------
		// Test button.
		// ------------------------------------------------------------------
		echo '<hr />';
		echo '<h2>' . esc_html__( 'Test Connection', 'ecowitt-weather' ) . '</h2>';
		echo '<p>' . esc_html__( 'Save your settings first. This button requests the latest real-time records from Ecowitt and shows the last set returned.', 'ecowitt-weather' ) . '</p>';
		echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::TEST_ACTION ) . '" />';
		wp_nonce_field( self::TEST_NONCE_ACTION, self::TEST_NONCE_NAME );
		echo '<button type="submit" class="button button-secondary" name="ecowitt_test_button" value="1">' . esc_html__( 'Test Connection & Fetch Latest Records', 'ecowitt-weather' ) . '</button>';
		echo '</form>';

		$result_to_show = ! empty( $test ) ? $test : $last;
		self::render_test_result( $result_to_show );

		// ------------------------------------------------------------------
		// Shortcode reference.
		// ------------------------------------------------------------------
		self::render_shortcodes( $cached_sensors );

		echo '<p class="ecowitt-weather-credit description">';
		echo esc_html( 'Developed by Marcus Hazel-McGown, MM0ZIF.' ) . ' ';
		echo '<a href="' . esc_url( 'https://mm0zif.radio' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( 'https://mm0zif.radio' ) . '</a>.';
		echo '</p>';

		echo '</div>';
	}

	/**
	 * Render test output.
	 *
	 * @param array $result API result.
	 */
	private static function render_test_result( array $result ) {
		if ( empty( $result ) ) {
			echo '<p class="ecowitt-test-empty">' . esc_html__( 'No test run yet.', 'ecowitt-weather' ) . '</p>';
			return;
		}

		echo '<h2>' . esc_html__( 'Last Records', 'ecowitt-weather' ) . '</h2>';

		if ( empty( $result['success'] ) ) {
			$error = ! empty( $result['error'] ) ? (string) $result['error'] : ( ! empty( $result['msg'] ) ? (string) $result['msg'] : __( 'Unknown error.', 'ecowitt-weather' ) );
			echo '<div class="notice notice-error inline"><p>' . esc_html( $error ) . '</p></div>';
			$code = isset( $result['code'] ) ? (int) $result['code'] : -1;
			/* translators: %d: Ecowitt API result code. */
			echo '<p><code>' . esc_html( sprintf( __( 'Ecowitt code: %d', 'ecowitt-weather' ), $code ) ) . '</code></p>';
		} else {
			$sensor_count = isset( $result['sensors'] ) && is_array( $result['sensors'] ) ? count( $result['sensors'] ) : 0;
			$api_time     = isset( $result['time'] ) ? Ecowitt_Weather_Renderer::format_time( $result['time'] ) : '';
			/* translators: %d: number of sensor records. */
			echo '<p>' . esc_html( sprintf( __( 'Received %d sensor records.', 'ecowitt-weather' ), $sensor_count ) ) . '</p>';
			if ( '' !== $api_time ) {
				/* translators: %s: Ecowitt response timestamp. */
				echo '<p>' . esc_html( sprintf( __( 'Ecowitt response time: %s', 'ecowitt-weather' ), $api_time ) ) . '</p>';
			}
		}

		$raw = null;
		if ( isset( $result['raw'] ) ) {
			$raw = $result['raw'];
		} elseif ( isset( $result['data'] ) ) {
			$raw = $result['data'];
		}

		if ( null !== $raw ) {
			$flags = 0;
			if ( defined( 'JSON_PRETTY_PRINT' ) ) {
				$flags |= JSON_PRETTY_PRINT;
			}
			if ( defined( 'JSON_UNESCAPED_SLASHES' ) ) {
				$flags |= JSON_UNESCAPED_SLASHES;
			}
			if ( defined( 'JSON_UNESCAPED_UNICODE' ) ) {
				$flags |= JSON_UNESCAPED_UNICODE;
			}
			$json = wp_json_encode( $raw, $flags );
			echo '<h3>' . esc_html__( 'Raw response', 'ecowitt-weather' ) . '</h3>';
			echo '<pre class="ecowitt-test-output" style="max-height:32em;overflow:auto;background:#fff;border:1px solid #ccd0d4;padding:1em;">' . esc_html( (string) $json ) . '</pre>';
		} elseif ( ! empty( $result['body'] ) ) {
			echo '<h3>' . esc_html__( 'Raw response body', 'ecowitt-weather' ) . '</h3>';
			echo '<pre class="ecowitt-test-output" style="max-height:32em;overflow:auto;background:#fff;border:1px solid #ccd0d4;padding:1em;">' . esc_html( (string) $result['body'] ) . '</pre>';
		}
	}

	/**
	 * Render shortcode reference.
	 *
	 * @param array $sensors Discovered sensors.
	 */
	private static function render_shortcodes( array $sensors = array() ) {
		echo '<hr />';
		echo '<h2>' . esc_html__( 'Shortcodes', 'ecowitt-weather' ) . '</h2>';

		echo '<h3>' . esc_html__( 'All sensors', 'ecowitt-weather' ) . '</h3>';
		echo '<p><code>[ecowitt_all_sensors]</code></p>';
		echo '<p class="description">' . esc_html__( 'Aliases: [ecowitt_all]. Optional attributes: group, search, label, unit, time, precision, class.', 'ecowitt-weather' ) . '</p>';

		echo '<h3>' . esc_html__( 'One sensor by key', 'ecowitt-weather' ) . '</h3>';
		echo '<p><code>[ecowitt sensor="outdoor.temperature"]</code></p>';
		echo '<p class="description">' . esc_html__( 'Aliases: [ecowitt_sensor sensor="..."]. Optional attributes: label, unit, time, precision, class.', 'ecowitt-weather' ) . '</p>';

		echo '<h3>' . esc_html__( 'Canvas gauges', 'ecowitt-weather' ) . '</h3>';
		echo '<p><code>[ecowitt_gauge sensor="outdoor.temperature"]</code></p>';
		echo '<p class="description">' . esc_html__( 'Aliases: [ecowitt_sensor_gauge sensor="..."]. Choose type="radial" or type="linear". Optional attributes: title, label, units, min, max, precision, width, height, size, orientation, class, animation, refresh, highlights, major_ticks. Ranges and units are inferred for known weather sensors unless overridden. refresh is seconds; use refresh="0" to disable polling.', 'ecowitt-weather' ) . '</p>';
		echo '<p><code>[ecowitt_all_gauges]</code></p>';
		echo '<p class="description">' . esc_html__( 'One inferred gauge per numeric sensor. Optional attributes: group, search, type, title, units, min, max, precision, width, height, size, orientation, class, animation, refresh.', 'ecowitt-weather' ) . '</p>';

		echo '<h3>' . esc_html__( 'Per-sensor shortcodes', 'ecowitt-weather' ) . '</h3>';

		if ( empty( $sensors ) ) {
			echo '<p>' . esc_html__( 'Run the test (or view a page after data has been fetched) to discover which sensors are active. Known Ecowitt sensors are registered automatically.', 'ecowitt-weather' ) . '</p>';
		}

		if ( ! empty( $sensors ) ) {
			echo '<p>' . esc_html__( 'These shortcodes correspond to the last set of records returned by Ecowitt.', 'ecowitt-weather' ) . '</p>';
			echo '<table class="widefat striped ecowitt-shortcode-table"><thead><tr>';
			echo '<th>' . esc_html__( 'Sensor', 'ecowitt-weather' ) . '</th>';
			echo '<th>' . esc_html__( 'Shortcode', 'ecowitt-weather' ) . '</th>';
			echo '<th>' . esc_html__( 'Gauge', 'ecowitt-weather' ) . '</th>';
			echo '<th>' . esc_html__( 'Value', 'ecowitt-weather' ) . '</th>';
			echo '<th>' . esc_html__( 'Unit', 'ecowitt-weather' ) . '</th>';
			echo '<th>' . esc_html__( 'Updated', 'ecowitt-weather' ) . '</th>';
			echo '</tr></thead><tbody>';

			ksort( $sensors );
			foreach ( $sensors as $key => $sensor ) {
				if ( ! is_array( $sensor ) ) {
					continue;
				}
				$key               = (string) $key;
				$tag               = Ecowitt_Weather_Shortcodes::shortcode_name_for_sensor( $key );
				$unit              = isset( $sensor['unit'] ) && is_scalar( $sensor['unit'] ) ? (string) $sensor['unit'] : '';
				$value             = isset( $sensor['value'] ) && is_scalar( $sensor['value'] ) ? (string) $sensor['value'] : '';
				$time              = isset( $sensor['time'] ) ? Ecowitt_Weather_Renderer::format_time( $sensor['time'] ) : '';
				$has_numeric_value = isset( $sensor['value'] ) && is_scalar( $sensor['value'] ) && is_numeric( $sensor['value'] );

				echo '<tr>';
				echo '<td><strong>' . esc_html( Ecowitt_Weather_Renderer::humanize_sensor_key( $key ) ) . '</strong><br><code>' . esc_html( $key ) . '</code></td>';
				echo '<td><code>[' . esc_html( $tag ) . ']</code></td>';
				if ( $has_numeric_value ) {
					echo '<td><code>[' . esc_html( $tag . '_gauge' ) . ']</code></td>';
				} else {
					echo '<td><span aria-hidden="true">-</span><span class="screen-reader-text">' . esc_html__( 'Not numeric', 'ecowitt-weather' ) . '</span></td>';
				}
				echo '<td>' . esc_html( $value ) . '</td>';
				echo '<td>' . esc_html( $unit ) . '</td>';
				echo '<td>' . esc_html( $time ) . '</td>';
				echo '</tr>';
			}

			echo '</tbody></table>';
		}

		echo '<p class="description">' . esc_html__( 'Per-sensor shortcodes are generated as ecowitt_ + sensor key with dots converted to underscores. Example: outdoor.temperature → [ecowitt_outdoor_temperature].', 'ecowitt-weather' ) . '</p>';
	}
}
