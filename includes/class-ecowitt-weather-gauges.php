<?php
/**
 * Canvas Gauges integration.
 *
 * @package EcowittWeather
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers gauge shortcodes and assets.
 */
class Ecowitt_Weather_Gauges {

	/**
	 * Canvas Gauges library version.
	 */
	const GAUGE_LIBRARY_VERSION = '2.1.7';

	/**
	 * Generic shortcode.
	 */
	const GAUGE_SHORTCODE = 'ecowitt_gauge';

	/**
	 * Generic shortcode alias.
	 */
	const GAUGE_SHORTCODE_ALIAS = 'ecowitt_sensor_gauge';

	/**
	 * All-sensors gauge shortcode.
	 */
	const ALL_GAUGES_SHORTCODE = 'ecowitt_all_gauges';

	/**
	 * Per-sensor shortcode tag => sensor key map.
	 *
	 * @var array
	 */
	private static $sensor_tags = array();

	/**
	 * Whether hooks have been registered.
	 *
	 * @var bool
	 */
	private static $hooks_registered = false;

	/**
	 * Register shortcodes + read-only AJAX refresh endpoints.
	 */
	public static function init() {
		if ( ! self::$hooks_registered ) {
			add_action( 'wp_ajax_ecowitt_weather_sensors', array( __CLASS__, 'ajax_sensors' ) );
			add_action( 'wp_ajax_nopriv_ecowitt_weather_sensors', array( __CLASS__, 'ajax_sensors' ) );
			self::$hooks_registered = true;
		}

		self::register_shortcodes();
	}

	/**
	 * Register shortcodes.
	 */
	public static function register_shortcodes() {
		if ( ! function_exists( 'add_shortcode' ) ) {
			return;
		}

		self::add( self::GAUGE_SHORTCODE, array( __CLASS__, 'render_gauge_shortcode' ) );
		self::add( self::GAUGE_SHORTCODE_ALIAS, array( __CLASS__, 'render_gauge_shortcode' ) );
		self::add( self::ALL_GAUGES_SHORTCODE, array( __CLASS__, 'render_all_gauges_shortcode' ) );

		if ( ! class_exists( 'Ecowitt_Weather_Shortcodes' ) ) {
			return;
		}

		foreach ( Ecowitt_Weather_Shortcodes::sensor_keys() as $key ) {
			self::register_sensor_shortcode( $key );
		}
	}

	/**
	 * Register a generated per-sensor gauge shortcode.
	 *
	 * @param string $key Sensor key.
	 * @return string Generated shortcode tag, or empty string.
	 */
	public static function register_sensor_shortcode( $key ) {
		if ( ! function_exists( 'add_shortcode' ) || ! class_exists( 'Ecowitt_Weather_Shortcodes' ) ) {
			return '';
		}

		$key = Ecowitt_Weather_Renderer::sanitize_sensor_key( $key );
		if ( '' === $key ) {
			return '';
		}

		$plain_tag = Ecowitt_Weather_Shortcodes::shortcode_name_for_sensor( $key );
		if ( '' === $plain_tag ) {
			return '';
		}

		$tag = $plain_tag . '_gauge';
		if ( ! shortcode_exists( $tag ) ) {
			self::$sensor_tags[ $tag ] = $key;
			add_shortcode( $tag, array( __CLASS__, 'render_registered_gauge' ) );
		} elseif ( ! isset( self::$sensor_tags[ $tag ] ) ) {
			self::$sensor_tags[ $tag ] = $key;
		}

		return $tag;
	}

	/**
	 * Alias called `register` for symmetry with other shortcodes.
	 */
	public static function register() {
		self::register_shortcodes();
	}

	/**
	 * Render `[ecowitt_gauge sensor="outdoor.temperature"]`.
	 *
	 * @param array  $atts Shortcode attributes.
	 * @param string $content Enclosed content (unused).
	 * @param string $tag Shortcode tag.
	 * @return string
	 */
	public static function render_gauge_shortcode( $atts = array(), $content = '', $tag = self::GAUGE_SHORTCODE ) {
		$atts = is_array( $atts ) ? $atts : array();
		$key  = '';

		if ( ! empty( $atts['sensor'] ) ) {
			$key = (string) $atts['sensor'];
		} elseif ( ! empty( $atts['key'] ) ) {
			$key = (string) $atts['key'];
		} elseif ( ! empty( $atts['field'] ) ) {
			$key = (string) $atts['field'];
		}

		return self::render_gauge( $key, $atts, $tag ? $tag : self::GAUGE_SHORTCODE );
	}

	/**
	 * Render a registered per-sensor gauge shortcode.
	 *
	 * @param array  $atts Shortcode attributes.
	 * @param string $content Enclosed content (unused).
	 * @param string $tag Shortcode tag.
	 * @return string
	 */
	public static function render_registered_gauge( $atts = array(), $content = '', $tag = '' ) {
		$atts = is_array( $atts ) ? $atts : array();
		$key  = isset( self::$sensor_tags[ $tag ] ) ? self::$sensor_tags[ $tag ] : '';

		if ( '' === $key && ! empty( $atts['sensor'] ) ) {
			$key = (string) $atts['sensor'];
		}

		return self::render_gauge( $key, $atts, $tag ? $tag : self::GAUGE_SHORTCODE );
	}

	/**
	 * Render `[ecowitt_all_gauges]`.
	 *
	 * @param array  $atts Shortcode attributes.
	 * @param string $content Enclosed content (unused).
	 * @param string $tag Shortcode tag.
	 * @return string
	 */
	public static function render_all_gauges_shortcode( $atts = array(), $content = '', $tag = self::ALL_GAUGES_SHORTCODE ) {
		$atts = is_array( $atts ) ? $atts : array();

		$result = Ecowitt_Weather_API::get_realtime();
		if ( empty( $result['success'] ) ) {
			$message = ! empty( $result['error'] ) ? (string) $result['error'] : __( 'Weather data is currently unavailable.', 'ecowitt-weather' );
			return Ecowitt_Weather_Renderer::render_error( $message, $tag ? $tag : self::ALL_GAUGES_SHORTCODE );
		}

		$sensors = isset( $result['sensors'] ) && is_array( $result['sensors'] ) ? $result['sensors'] : array();
		$sensors = self::numeric_sensors( $sensors );

		if ( ! empty( $atts['group'] ) ) {
			$group   = strtolower( trim( (string) $atts['group'] ) );
			$sensors = array_filter(
				$sensors,
				function ( $sensor, $key ) use ( $group ) {
					$parts = explode( '.', (string) $key );
					return strtolower( (string) $parts[0] ) === $group;
				},
				ARRAY_FILTER_USE_BOTH
			);
		}

		if ( ! empty( $atts['search'] ) ) {
			$search  = strtolower( trim( (string) $atts['search'] ) );
			$sensors = array_filter(
				$sensors,
				function ( $sensor, $key ) use ( $search ) {
					$haystack = strtolower( (string) $key . ' ' . Ecowitt_Weather_Renderer::humanize_sensor_key( (string) $key ) );
					return false !== strpos( $haystack, $search );
				},
				ARRAY_FILTER_USE_BOTH
			);
		}

		ksort( $sensors );

		if ( empty( $sensors ) ) {
			return Ecowitt_Weather_Renderer::render_error( __( 'No numeric sensors found.', 'ecowitt-weather' ), $tag ? $tag : self::ALL_GAUGES_SHORTCODE );
		}

		$classes = array( 'ecowitt-all-gauges', 'ecowitt-weather' );
		if ( ! empty( $atts['class'] ) ) {
			$classes[] = (string) $atts['class'];
		}

		$html = '<div class="' . esc_attr( implode( ' ', array_map( 'sanitize_html_class', $classes ) ) ) . '">';
		foreach ( $sensors as $key => $sensor ) {
			$sensor_atts           = $atts;
			$sensor_atts['sensor'] = (string) $key;
			if ( empty( $sensor_atts['title'] ) ) {
				$sensor_atts['title'] = Ecowitt_Weather_Renderer::humanize_sensor_key( (string) $key );
			}
			$html .= self::render_gauge( (string) $key, $sensor_atts, $tag ? $tag : self::ALL_GAUGES_SHORTCODE );
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * Render one sensor as a canvas gauge.
	 *
	 * @param string $key  Ecowitt sensor key.
	 * @param array  $atts Shortcode attributes.
	 * @param string $tag  Shortcode tag.
	 * @return string
	 */
	public static function render_gauge( $key, $atts = array(), $tag = self::GAUGE_SHORTCODE ) {
		$key = Ecowitt_Weather_Renderer::sanitize_sensor_key( $key );
		if ( '' === $key ) {
			return Ecowitt_Weather_Renderer::render_error( __( 'No sensor specified.', 'ecowitt-weather' ), $tag );
		}

		self::register_sensor_shortcode( $key );
		if ( class_exists( 'Ecowitt_Weather_Shortcodes' ) ) {
			Ecowitt_Weather_Shortcodes::register_sensor_shortcode( $key );
		}

		$result = Ecowitt_Weather_API::get_realtime();
		if ( empty( $result['success'] ) ) {
			$message = ! empty( $result['error'] ) ? (string) $result['error'] : __( 'Weather data is currently unavailable.', 'ecowitt-weather' );
			return Ecowitt_Weather_Renderer::render_error( $message, $tag );
		}

		$sensors = isset( $result['sensors'] ) && is_array( $result['sensors'] ) ? $result['sensors'] : array();
		if ( ! isset( $sensors[ $key ] ) || ! is_array( $sensors[ $key ] ) ) {
			/* translators: %s: Ecowitt sensor key. */
			return Ecowitt_Weather_Renderer::render_error( sprintf( __( 'Sensor not found: %s', 'ecowitt-weather' ), $key ), $tag );
		}

		$sensor = $sensors[ $key ];
		if ( ! isset( $sensor['value'] ) || ! is_scalar( $sensor['value'] ) || ! is_numeric( $sensor['value'] ) ) {
			/* translators: %s: Ecowitt sensor key. */
			return Ecowitt_Weather_Renderer::render_error( sprintf( __( 'Sensor is not numeric: %s', 'ecowitt-weather' ), $key ), $tag );
		}

		$atts   = is_array( $atts ) ? $atts : array();
		if ( self::is_battery_key( $key ) ) {
			if ( empty( $atts['type'] ) || 'auto' === strtolower( trim( (string) $atts['type'] ) ) ) {
				$atts['type'] = 'linear';
			}
		}
		if ( ( self::is_battery_key( $key ) || 'lightning.count' === strtolower( $key ) ) && empty( $atts['orientation'] ) ) {
			$atts['orientation'] = 'horizontal';
		}
		$system = Ecowitt_Weather_Units::current_system();
		if ( ! empty( $atts['unit_system'] ) ) {
			$system = Ecowitt_Weather_Units::normalize_system( $atts['unit_system'] );
		}

		$requested_unit = '';
		$not_unit_words = array( 'false', '0', 'no', 'off', 'hide', 'true', '1', 'yes', 'on', 'show', 'visible' );

		// Convert numeric value + unit together; inferred ranges follow the
		// converted unit. Explicit per-gauge output and range attributes remain
		// authoritative when supplied; otherwise the unit profile controls inference.
		if ( ! empty( $atts['units'] ) ) {
			$requested_unit = trim( (string) $atts['units'] );
			$sensor         = Ecowitt_Weather_Units::convert_sensor_to_unit( $key, $sensor, $requested_unit );
		} elseif ( ! empty( $atts['unit'] ) && ! in_array( strtolower( trim( (string) $atts['unit'] ) ), $not_unit_words, true ) ) {
			$requested_unit = trim( (string) $atts['unit'] );
			$sensor         = Ecowitt_Weather_Units::convert_sensor_to_unit( $key, $sensor, $requested_unit );
		} else {
			$sensor = Ecowitt_Weather_Units::convert_sensor( $key, $sensor, $system );
		}

		$config                   = self::gauge_config( $key, $sensor, $atts, $tag );
		$config['unit_system']    = $system;
		$config['requested_unit'] = $requested_unit;
		$config['unit_override']  = '' !== $requested_unit;
		$id                       = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'ecowitt-gauge-' ) : uniqid( 'ecowitt-gauge-' );

		$classes = array( 'ecowitt-gauge', 'ecowitt-weather-gauge', 'ecowitt-gauge-' . $config['type'] );
		if ( ! empty( $atts['class'] ) ) {
			$classes[] = (string) $atts['class'];
		}
		$class_attr = implode( ' ', array_map( 'sanitize_html_class', $classes ) );

		self::enqueue();

		$value       = (float) $sensor['value'];
		$unit        = ! empty( $config['options']['units'] ) ? (string) $config['options']['units'] : ( isset( $sensor['unit'] ) && is_scalar( $sensor['unit'] ) ? (string) $sensor['unit'] : '' );
		$sensor_name = Ecowitt_Weather_Renderer::humanize_sensor_key( $key );
		$value_dec   = isset( $config['options']['valueDec'] ) && is_numeric( $config['options']['valueDec'] ) ? max( 0, min( 10, (int) $config['options']['valueDec'] ) ) : 1;
		$formatted   = trim( number_format( $value, $value_dec, '.', '' ) . ' ' . $unit );

		$last_updated    = self::sensor_timestamp( $sensor );
		$stale_after     = self::stale_after( $atts );
		$freshness_state = self::freshness_state( $last_updated, $stale_after );
		$freshness       = self::freshness_message( $freshness_state, $last_updated );
		$aria_label      = trim( $config['options']['title'] . ' ' . $formatted . ' ' . $freshness );

		$wrapper_classes = array( 'ecowitt-gauge-wrapper' );
		if ( 'stale' === $freshness_state ) {
			$wrapper_classes[] = 'ecowitt-gauge-stale';
		} elseif ( 'unknown' === $freshness_state ) {
			$wrapper_classes[] = 'ecowitt-gauge-age-unknown';
		} elseif ( 'disabled' === $freshness_state ) {
			$wrapper_classes[] = 'ecowitt-gauge-freshness-disabled';
		}

		$config['stale_after'] = $stale_after;
		// Re-encode after adding freshness metadata; keep Canvas Gauges output stable.
		$json_config = wp_json_encode( $config );
		if ( false === $json_config ) {
			return Ecowitt_Weather_Renderer::render_error( __( 'Unable to encode gauge configuration.', 'ecowitt-weather' ), $tag );
		}

		$canvas_content = 'stale' === $freshness_state ? $formatted . ' ' . __( 'Stale', 'ecowitt-weather' ) : $formatted;
		$freshness_class = 'ecowitt-gauge-freshness';
		if ( 'stale' === $freshness_state ) {
			$freshness_class .= ' ecowitt-gauge-stale-badge';
		} elseif ( 'unknown' === $freshness_state ) {
			$freshness_class .= ' ecowitt-gauge-age-unknown';
		}

		$html  = '<div class="' . esc_attr( implode( ' ', array_map( 'sanitize_html_class', $wrapper_classes ) ) ) . '" data-ecowitt-sensor="' . esc_attr( $key ) . '" data-ecowitt-stale="' . esc_attr( 'stale' === $freshness_state ? 'true' : 'false' ) . '" data-ecowitt-stale-state="' . esc_attr( $freshness_state ) . '" data-ecowitt-last-updated="' . esc_attr( null === $last_updated ? '' : (string) $last_updated ) . '">';
		$html .= '<canvas id="' . esc_attr( $id ) . '" class="' . esc_attr( $class_attr ) . '" width="' . esc_attr( (string) $config['options']['width'] ) . '" height="' . esc_attr( (string) $config['options']['height'] ) . '" data-ecowitt-gauge="' . esc_attr( (string) $json_config ) . '" role="img" aria-label="' . esc_attr( $aria_label ) . '">';
		$html .= esc_html( $canvas_content );
		$html .= '</canvas>';
		$html .= '<span class="' . esc_attr( $freshness_class ) . '" data-ecowitt-freshness>' . esc_html( $freshness ) . '</span>';
		$html .= '<span class="ecowitt-gauge-reading screen-reader-text ecowitt-gauge-fallback" data-ecowitt-value="' . esc_attr( (string) $value ) . '">' . esc_html( $sensor_name . ': ' . $formatted . ' ' . $freshness ) . '</span>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Sensor timestamp as Unix epoch seconds, or null when unavailable.
	 *
	 * @param array $sensor Sensor record.
	 * @return int|null
	 */
	private static function sensor_timestamp( array $sensor ) {
		if ( ! isset( $sensor['time'] ) || ! is_scalar( $sensor['time'] ) ) {
			return null;
		}

		$value = trim( (string) $sensor['time'] );
		if ( '' === $value || '-' === $value ) {
			return null;
		}

		if ( is_numeric( $value ) ) {
			$timestamp = (float) $value;
			if ( ! self::is_finite_number( $timestamp ) || $timestamp <= 0 ) {
				return null;
			}
			// Ecowitt real-time uses epoch seconds. Accept epoch milliseconds defensively.
			if ( $timestamp > 9999999999 ) {
				$timestamp = $timestamp / 1000.0;
			}
			return (int) $timestamp;
		}

		$parsed = strtotime( $value );
		if ( false === $parsed || $parsed <= 0 ) {
			return null;
		}
		return (int) $parsed;
	}

	/**
	 * Seconds after which readings are stale; zero disables checking.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return int
	 */
	private static function stale_after( array $atts ) {
		$fallback = 300;
		if ( function_exists( 'get_option' ) && class_exists( 'Ecowitt_Weather_Plugin' ) ) {
			$saved = get_option( Ecowitt_Weather_Plugin::OPTION_NAME, array() );
			if ( is_array( $saved ) && isset( $saved['stale_after'] ) && is_numeric( $saved['stale_after'] ) ) {
				$fallback = (int) $saved['stale_after'];
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$fallback = (int) apply_filters( 'ecowitt_weather_stale_after', $fallback );
		}

		$value = self::numeric_att( $atts, array( 'stale_after', 'stale_after_seconds', 'max_age' ), $fallback );
		return max( 0, (int) $value );
	}

	/**
	 * Freshness state: fresh, stale, unknown, disabled.
	 *
	 * @param int|null $last_updated Unix timestamp.
	 * @param int      $stale_after  Stale threshold in seconds; zero disables.
	 * @return string
	 */
	private static function freshness_state( $last_updated, $stale_after ) {
		if ( 0 === $stale_after ) {
			return 'disabled';
		}
		if ( null === $last_updated ) {
			return 'unknown';
		}
		if ( ( time() - (int) $last_updated ) > (int) $stale_after ) {
			return 'stale';
		}
		return 'fresh';
	}

	/**
	 * Human-readable freshness and last-updated message.
	 *
	 * @param string   $state        Freshness state.
	 * @param int|null $last_updated Unix timestamp.
	 * @return string
	 */
	private static function freshness_message( $state, $last_updated ) {
		if ( null === $last_updated ) {
			$updated = __( 'unknown', 'ecowitt-weather' );
		} elseif ( class_exists( 'Ecowitt_Weather_Renderer' ) && method_exists( 'Ecowitt_Weather_Renderer', 'format_time' ) ) {
			$updated = Ecowitt_Weather_Renderer::format_time( (int) $last_updated );
		} else {
			$updated = gmdate( 'Y-m-d H:i:s', (int) $last_updated );
		}

		if ( 'stale' === $state ) {
			/* translators: %s: last updated timestamp. */
			return sprintf( __( 'Stale · Last updated %s', 'ecowitt-weather' ), $updated );
		}
		if ( 'unknown' === $state ) {
			return __( 'Last updated unknown', 'ecowitt-weather' );
		}
		/* translators: %s: last updated timestamp. */
		return sprintf( __( 'Last updated %s', 'ecowitt-weather' ), $updated );
	}

	/**
	 * Finite-number check.
	 *
	 * @param float $value Number.
	 * @return bool
	 */
	private static function is_finite_number( $value ) {
		if ( function_exists( 'is_finite' ) ) {
			return is_finite( (float) $value );
		}
		return is_numeric( $value ) && abs( (float) $value ) !== INF;
	}

	/**
	 * Build Canvas Gauges config for a sensor.
	 *
	 * @param string $key    Sensor key.
	 * @param array  $sensor Sensor record.
	 * @param array  $atts   Shortcode attributes.
	 * @param string $tag    Shortcode tag.
	 * @return array
	 */
	private static function gauge_config( $key, array $sensor, array $atts, $tag = '' ) {
		$unit  = isset( $sensor['unit'] ) && is_scalar( $sensor['unit'] ) ? (string) $sensor['unit'] : '';
		$value = isset( $sensor['value'] ) && is_numeric( $sensor['value'] ) ? (float) $sensor['value'] : 0.0;
		$title = ! empty( $atts['title'] ) ? (string) $atts['title'] : ( ! empty( $atts['label'] ) && ! in_array( strtolower( (string) $atts['label'] ), array( 'false', '0', 'no', 'off' ), true ) ? (string) $atts['label'] : Ecowitt_Weather_Renderer::humanize_sensor_key( $key ) );

		$not_unit_words = array( 'false', '0', 'no', 'off', 'hide', 'true', '1', 'yes', 'on', 'show', 'visible' );
		$units_override = '';
		if ( ! empty( $atts['units'] ) ) {
			$units_override = trim( (string) $atts['units'] );
		} elseif ( ! empty( $atts['unit'] ) && ! in_array( strtolower( trim( (string) $atts['unit'] ) ), $not_unit_words, true ) ) {
			$units_override = trim( (string) $atts['unit'] );
		}
		$units = '' !== $units_override ? $units_override : $unit;

		$inferred = self::inferred_profile( $key, $unit, $value );
		$type     = isset( $atts['type'] ) ? strtolower( trim( (string) $atts['type'] ) ) : 'auto';
		if ( ! in_array( $type, array( 'radial', 'linear' ), true ) ) {
			$type = $inferred['type'];
		}

		$min = self::numeric_att( $atts, array( 'min', 'min_value', 'minvalue' ), $inferred['min'] );
		$max = self::numeric_att( $atts, array( 'max', 'max_value', 'maxvalue' ), $inferred['max'] );
		if ( $max <= $min ) {
			$max = $min + max( 1.0, abs( $min ) * 0.1 );
		}

		$size_default = 'linear' === $type ? array( 140, 320 ) : array( 300, 300 );
		if ( 'linear' === $type && ! empty( $atts['orientation'] ) && 'horizontal' === strtolower( (string) $atts['orientation'] ) ) {
			$size_default = array( 320, 140 );
		}
		if ( self::is_battery_key( $key ) && 'linear' === $type && ! empty( $atts['orientation'] ) && 'horizontal' === strtolower( (string) $atts['orientation'] ) ) {
			$size_default = array( 320, 90 );
		}

		$size_raw = isset( $atts['size'] ) ? trim( (string) $atts['size'] ) : '';
		$scale_factor = 1.0;

		if ( '' !== $size_raw ) {
			if ( is_numeric( $size_raw ) ) {
				$size = max( 80.0, (float) $size_raw );
				$size_default = array( $size, $size );
			} elseif ( preg_match( '/^(\\d+(?:\\.\\d+)?)%$/', $size_raw, $size_percent ) ) {
				$scale_factor = max( 0.1, min( 4.0, (float) $size_percent[1] / 100.0 ) );
			}
		}

		if ( isset( $atts['scale'] ) ) {
			$scale_raw = trim( (string) $atts['scale'] );
			if ( preg_match( '/^(\\d+(?:\\.\\d+)?)%$/', $scale_raw, $scale_percent ) ) {
				$scale_factor = max( 0.1, min( 4.0, (float) $scale_percent[1] / 100.0 ) );
			} elseif ( is_numeric( $scale_raw ) && (float) $scale_raw > 0.0 ) {
				$scale_factor = max( 0.1, min( 4.0, (float) $scale_raw ) );
			}
		}

		$width  = isset( $atts['width'] ) && is_numeric( $atts['width'] ) ? max( 80, (int) $atts['width'] ) : $size_default[0];
		$height = isset( $atts['height'] ) && is_numeric( $atts['height'] ) ? max( 80, (int) $atts['height'] ) : $size_default[1];
		$width  = max( 1, (int) round( $width * $scale_factor ) );
		$height = max( 1, (int) round( $height * $scale_factor ) );

		$options = array(
			'width'             => $width,
			'height'            => $height,
			'minValue'          => $min,
			'maxValue'          => $max,
			'value'             => $value,
			'units'             => $units,
			'title'             => $title,
			'majorTicks'        => isset( $inferred['majorTicks'] ) ? $inferred['majorTicks'] : self::default_ticks( $min, $max ),
			'minorTicks'        => isset( $inferred['minorTicks'] ) ? $inferred['minorTicks'] : 10,
			'highlights'        => isset( $inferred['highlights'] ) ? $inferred['highlights'] : array(),
			'animation'         => self::attr_bool( isset( $atts['animation'] ) ? $atts['animation'] : 'true', true ),
			'animationDuration' => self::numeric_att( $atts, array( 'animation_duration' ), 500 ),
			'valueInt'          => 3,
			'valueDec'          => self::numeric_att( $atts, array( 'precision', 'value_dec' ), isset( $inferred['valueDec'] ) ? $inferred['valueDec'] : 1 ),
			'borders'           => self::attr_bool( isset( $atts['borders'] ) ? $atts['borders'] : 'true', true ),
		);

		if ( array_key_exists( 'barProgress', $inferred ) ) {
			// Do not show progress without a real scale.
			// Explicit min + max or bar_progress can re-enable it; bar_progress can disable it.
			$options['barProgress'] = (bool) $inferred['barProgress'];
			if ( ! $inferred['barProgress'] && isset( $atts['min'], $atts['max'] ) && is_numeric( $atts['min'] ) && is_numeric( $atts['max'] ) ) {
				$options['barProgress'] = true;
			}
			if ( isset( $atts['bar_progress'] ) ) {
				$options['barProgress'] = self::attr_bool( $atts['bar_progress'], (bool) $options['barProgress'] );
			}
		}
		if ( ! empty( $inferred['ticksAngle'] ) ) {
			$options['ticksAngle'] = $inferred['ticksAngle'];
		}
		if ( isset( $inferred['startAngle'] ) ) {
			$options['startAngle'] = $inferred['startAngle'];
		}
		if ( ! empty( $inferred['exactTicks'] ) ) {
			$options['exactTicks'] = true;
		}
		if ( 'wind.wind_direction' === $key || self::key_contains( $key, 'wind_direction' ) ) {
			$options['ticksAngle'] = 360;
			$options['startAngle'] = 180;
			$options['majorTicks'] = array( 'N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW', 'N' );
			$options['minorTicks'] = 22;
			$options['highlights'] = array();
			$options['valueDec']   = 0;
		}

		if ( 'linear' === $type ) {
			$options['barBeginCircle'] = false;
			$options['borderRadius']   = self::numeric_att( $atts, array( 'border_radius' ), 4 );
			$options['barWidth']       = self::numeric_att( $atts, array( 'bar_width' ), isset( $inferred['barWidth'] ) ? $inferred['barWidth'] : 8 );
			if ( ! empty( $atts['orientation'] ) && 'horizontal' === strtolower( (string) $atts['orientation'] ) ) {
				$options['width']  = $width;
				$options['height'] = $height;
			}
		} else {
			$options['barWidth']     = self::numeric_att( $atts, array( 'bar_width' ), isset( $inferred['barWidth'] ) ? $inferred['barWidth'] : 0 );
			$options['needleType']   = ! empty( $atts['needle_type'] ) ? (string) $atts['needle_type'] : ( isset( $inferred['needleType'] ) ? $inferred['needleType'] : 'arrow' );
			$options['colorPlate']   = ! empty( $atts['color_plate'] ) ? (string) $atts['color_plate'] : '#fff';
			$options['colorNumbers'] = ! empty( $atts['color_numbers'] ) ? (string) $atts['color_numbers'] : '#444';
		}

		if ( ! empty( $atts['highlights'] ) ) {
			$decoded = json_decode( (string) $atts['highlights'], true );
			if ( is_array( $decoded ) ) {
				$options['highlights'] = self::sanitize_highlights( $decoded );
			}
		}

		if ( ! empty( $atts['major_ticks'] ) ) {
			$major_ticks = array_map( 'trim', explode( ',', (string) $atts['major_ticks'] ) );
			if ( ! empty( $major_ticks ) ) {
				$options['majorTicks'] = $major_ticks;
			}
		}

		// Numeric major ticks are preferable when all entries are numeric.
		if ( isset( $options['majorTicks'] ) && is_array( $options['majorTicks'] ) && count( $options['majorTicks'] ) > 1 ) {
			$all_numeric = true;
			foreach ( $options['majorTicks'] as $tick ) {
				if ( ! is_numeric( $tick ) ) {
					$all_numeric = false;
					break;
				}
			}
			if ( $all_numeric ) {
				$options['majorTicks'] = array_map( 'floatval', $options['majorTicks'] );
			}
		}

		$refresh = self::numeric_att( $atts, array( 'refresh', 'refresh_interval' ), self::refresh_default( $key ) );
		$refresh = max( 0, (int) $refresh );
		if ( $refresh > 0 && $refresh < 30 ) {
			$refresh = 30;
		}

		return array(
			'sensor'  => $key,
			'type'    => $type,
			'refresh' => $refresh,
			'options' => $options,
			'tag'     => $tag,
		);
	}

	/**
	 * Whether a sensor key is an Ecowitt battery reading.
	 *
	 * @param string $key Sensor key.
	 * @return bool
	 */
	private static function is_battery_key( $key ) {
		return 0 === strpos( strtolower( (string) $key ), 'battery.' );
	}

	/**
	 * Identify documented battery encodings without guessing unknown hardware.
	 *
	 * @param string $key_lc Lowercase sensor key.
	 * @param string $unit   Reported unit.
	 * @return string percentage|binary|pentastep|voltage|generic
	 */
	private static function battery_kind( $key_lc, $unit ) {
		$unit_lc = strtolower( trim( (string) $unit ) );
		if ( false !== strpos( $unit_lc, '%' ) || in_array( $key_lc, array( 'battery.ws6006_console' ), true ) ) {
			return 'percentage';
		}
		if ( in_array( $unit_lc, array( 'v', 'volt', 'volts', 'voltage' ), true ) || in_array( $key_lc, self::voltage_battery_keys(), true ) ) {
			return 'voltage';
		}
		if ( in_array( $key_lc, self::pentastep_battery_keys(), true ) ) {
			return 'pentastep';
		}
		if ( in_array( $key_lc, self::binary_battery_keys(), true ) ) {
			return 'binary';
		}
		return 'generic';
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
	 * Horizontal, honestly scaled profile for any Ecowitt battery reading.
	 *
	 * @param string $key_lc Lowercase sensor key.
	 * @param string $unit   Reported unit.
	 * @return array
	 */
	private static function battery_profile( $key_lc, $unit ) {
		$kind = self::battery_kind( $key_lc, $unit );
		$profile = array(
			'type'       => 'linear',
			'min'        => 0.0,
			'max'        => 1.0,
			'valueDec'   => 0,
			'barWidth'   => 12,
			'minorTicks' => 0,
			'highlights' => array(),
			'kind'       => $kind,
		);

		if ( 'percentage' === $kind ) {
			$profile['max']      = 100.0;
			$profile['valueDec'] = 0;
			$profile['majorTicks'] = array( 0, 20, 40, 60, 80, 100 );
			$profile['highlights'] = array(
				array( 'from' => 0, 'to' => 20, 'color' => '#f44336' ),
				array( 'from' => 20, 'to' => 50, 'color' => '#ffc107' ),
				array( 'from' => 50, 'to' => 100, 'color' => '#4caf50' ),
			);
		} elseif ( 'binary' === $kind ) {
			// Ecowitt binary battery: 0 = normal, 1 = low; not percentage remaining.
			$profile['max']        = 1.0;
			$profile['majorTicks'] = array( 'Normal', 'Low' );
			$profile['highlights'] = array(
				array( 'from' => 0, 'to' => 0.5, 'color' => '#4caf50' ),
				array( 'from' => 0.5, 'to' => 1, 'color' => '#f44336' ),
			);
		} elseif ( 'pentastep' === $kind ) {
			// Ecowitt pentastep: 0 almost depleted; 1 = 1~20%; 2~5 progressively fuller.
			$profile['max']        = 5.0;
			$profile['majorTicks'] = array( 0, 1, 2, 3, 4, 5 );
			$profile['highlights'] = array(
				array( 'from' => 0, 'to' => 1, 'color' => '#f44336' ),
				array( 'from' => 1, 'to' => 2, 'color' => '#ffc107' ),
				array( 'from' => 2, 'to' => 5, 'color' => '#4caf50' ),
			);
		} else {
			// Voltage scales are hardware-specific; unknown encodings are numeric,
			// not falsely rendered as percentage remaining. Supply min/max if known.
			$profile['valueDec']   = 'voltage' === $kind ? 2 : 1;
			$profile['barProgress'] = false;
			$profile['majorTicks'] = array();
		}

		return $profile;
	}

	/**
	 * Infer range/type/units/style for known weather sensors.
	 *
	 * @param string $key   Sensor key.
	 * @param string $unit  Ecowitt unit.
	 * @param float  $value Current value.
	 * @return array
	 */
	private static function inferred_profile( $key, $unit, $value ) {
		$key_lc        = strtolower( $key );
		$unit_lc       = strtolower( $unit );

		if ( self::is_battery_key( $key_lc ) ) {
			return self::battery_profile( $key_lc, $unit );
		}
		$is_celsius    = false !== strpos( $unit, 'C' ) || false !== strpos( $unit, '℃' ) || false !== strpos( $unit, '°C' );
		$is_celsius    = $is_celsius || false !== stripos( $unit, 'celsius' );
		$is_fahrenheit = false !== strpos( $unit, 'F' ) || false !== strpos( $unit, '°F' ) || false !== strpos( $unit, 'ºF' ) || false !== strpos( $unit, '℉' );

		$profile = array(
			'type'     => 'radial',
			'min'      => 0.0,
			'max'      => 100.0,
			'valueDec' => 1,
		);

		if ( self::key_contains( $key_lc, 'temperature' ) || self::key_contains( $key_lc, 'app_temp' ) || self::key_contains( $key_lc, 'feels_like' ) || self::key_contains( $key_lc, 'dew_point' ) || self::key_contains( $key_lc, 'app_tempin' ) ) {
			if ( $is_celsius && ! $is_fahrenheit ) {
				$profile['min'] = -10.0;
				$profile['max'] = 45.0;
			} else {
				$profile['min'] = 0.0;
				$profile['max'] = 110.0;
			}
			if ( self::key_contains( $key_lc, 'indoor' ) || self::key_contains( $key_lc, '_ch' ) ) {
				$profile['min'] = $is_celsius ? 10.0 : 50.0;
				$profile['max'] = $is_celsius ? 35.0 : 95.0;
			}
		}

		if ( self::key_contains( $key_lc, 'humidity' ) || self::key_contains( $key_lc, 'soilmoisture' ) || self::key_contains( $key_lc, 'leaf_wetness' ) ) {
			$profile['min']      = 0.0;
			$profile['max']      = 100.0;
			$profile['valueDec'] = 0;
		}

		if ( 'wind.wind_direction' === $key_lc || self::key_contains( $key_lc, 'wind_direction' ) ) {
			$profile = array(
				'type'       => 'radial',
				'min'        => 0.0,
				'max'        => 360.0,
				'ticksAngle' => 360,
				'startAngle' => 180,
				'majorTicks' => array( 'N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW', 'N' ),
				'minorTicks' => 22,
				'valueDec'   => 0,
				'highlights' => array(),
			);
		} elseif ( self::key_contains( $key_lc, 'wind_speed' ) || self::key_contains( $key_lc, 'wind_gust' ) ) {
			$profile['min']        = 0.0;
			$profile['max']        = self::wind_scale( $unit_lc );
			$profile['valueDec']   = 1;
			$profile['highlights'] = array(
				array(
					'from'  => 0,
					'to'    => $profile['max'] * 0.5,
					'color' => '#4caf50',
				),
				array(
					'from'  => $profile['max'] * 0.5,
					'to'    => $profile['max'] * 0.8,
					'color' => '#ffc107',
				),
				array(
					'from'  => $profile['max'] * 0.8,
					'to'    => $profile['max'],
					'color' => '#f44336',
				),
			);
		} elseif ( self::key_contains( $key_lc, 'vpd' ) ) {
			$profile['min']      = 0.0;
			$profile['max']      = false !== strpos( $unit_lc, 'inhg' ) ? 1.0 : 3.0;
			$profile['valueDec'] = 3;
		} elseif ( 'pressure.relative' === $key_lc || 'pressure.absolute' === $key_lc || self::key_contains( $key_lc, 'pressure' ) ) {
			if ( false !== strpos( $unit_lc, 'inhg' ) ) {
				$profile['min'] = 28.0;
				$profile['max'] = 32.0;
			} elseif ( false !== strpos( $unit_lc, 'mmhg' ) ) {
				$profile['min'] = 700.0;
				$profile['max'] = 800.0;
			} else {
				$profile['min'] = 950.0;
				$profile['max'] = 1050.0;
			}
			$profile['valueDec'] = 2;
		} elseif ( 0 === strpos( $key_lc, 'rainfall' ) || 0 === strpos( $key_lc, 'rainfall_piezo' ) || self::key_contains( $key_lc, 'rain' ) ) {
			$profile['type'] = 'linear';
			$profile['min']  = 0.0;
			if ( self::key_contains( $key_lc, 'rain_rate' ) ) {
				$profile['max'] = false !== strpos( $unit_lc, 'mm' ) ? 50.0 : 2.0;
			} else {
				$profile['max'] = false !== strpos( $unit_lc, 'mm' ) ? 100.0 : 4.0;
			}
			$profile['barWidth'] = 8;
		} elseif ( 'solar_and_uvi.uvi' === $key_lc || 'uvi' === $key_lc ) {
			$profile['min']        = 0.0;
			$profile['max']        = 11.0;
			$profile['valueDec']   = 0;
			$profile['highlights'] = array(
				array(
					'from'  => 0,
					'to'    => 3,
					'color' => '#4caf50',
				),
				array(
					'from'  => 3,
					'to'    => 6,
					'color' => '#ffc107',
				),
				array(
					'from'  => 6,
					'to'    => 8,
					'color' => '#f57c00',
				),
				array(
					'from'  => 8,
					'to'    => 11,
					'color' => '#f44336',
				),
			);
		} elseif ( self::key_contains( $key_lc, 'solar' ) ) {
			$profile['type'] = 'linear';
			$profile['min']  = 0.0;
			$profile['max']  = 1000.0;
		} elseif ( self::key_contains( $key_lc, 'co2' ) ) {
			$profile['min']        = 0.0;
			$profile['max']        = 2000.0;
			$profile['valueDec']   = 0;
			$profile['highlights'] = array(
				array(
					'from'  => 0,
					'to'    => 800,
					'color' => '#4caf50',
				),
				array(
					'from'  => 800,
					'to'    => 1200,
					'color' => '#ffc107',
				),
				array(
					'from'  => 1200,
					'to'    => 2000,
					'color' => '#f44336',
				),
			);
		} elseif ( self::key_contains( $key_lc, 'pm25' ) || self::key_contains( $key_lc, 'pm1' ) ) {
			$profile['min']      = 0.0;
			$profile['max']      = 100.0;
			$profile['valueDec'] = 0;
		} elseif ( self::key_contains( $key_lc, 'pm10' ) || self::key_contains( $key_lc, 'pm4' ) ) {
			$profile['min']      = 0.0;
			$profile['max']      = 150.0;
			$profile['valueDec'] = 0;
		} elseif ( self::key_contains( $key_lc, 'lightning_distance' ) || 'lightning.distance' === $key_lc ) {
			$profile['min'] = 0.0;
			$profile['max'] = 50.0;
		} elseif ( self::key_contains( $key_lc, 'lightning_count' ) || 'lightning.count' === $key_lc ) {
			// Ecowitt reports a daily strike counter, not a percentage. Use a
			// simple horizontal bar with readable integer ticks and a dynamic
			// ceiling; exact recent activity is available separately.
			$profile['type']       = 'linear';
			$profile['min']        = 0.0;
			$profile['max']        = 10.0;
			$profile['valueDec']   = 0;
			$profile['barWidth']   = 10;
			$profile['majorTicks'] = array( 0, 1, 5, 10, 25, 50, 100 );
			$profile['minorTicks'] = 0;
			$profile['highlights'] = array();
		}

		// Keep generated scales sensible if current value is outside defaults;
		// explicit shortcode min/max attributes still override this.
		if ( is_numeric( $value ) && $value > $profile['max'] * 0.95 ) {
			$profile['max'] = ceil( $value * 1.1 );
		}
		if ( is_numeric( $value ) && $value < $profile['min'] ) {
			$profile['min'] = floor( $value );
		}

		return $profile;
	}

	/**
	 * Scale wind gauge max based on Ecowitt unit.
	 *
	 * @param string $unit_lc Lowercase unit.
	 * @return float
	 */
	private static function wind_scale( $unit_lc ) {
		if ( false !== strpos( $unit_lc, 'km' ) ) {
			return 80.0;
		}
		if ( false !== strpos( $unit_lc, 'm/s' ) || false !== strpos( $unit_lc, 'm/s' ) ) {
			return 25.0;
		}
		if ( false !== strpos( $unit_lc, 'knot' ) || false !== strpos( $unit_lc, 'kn' ) ) {
			return 45.0;
		}
		if ( false !== strpos( $unit_lc, 'fpm' ) ) {
			return 3000.0;
		}
		return 50.0; // mph default.
	}

	/**
	 * Refresh defaults by sensor group. Ecowitt itself caches API readings.
	 *
	 * @param string $key Sensor key.
	 * @return int Seconds.
	 */
	private static function refresh_default( $key ) {
		unset( $key );
		return 300;
	}

	/**
	 * Generate evenly spaced numeric ticks.
	 *
	 * @param float $min Min.
	 * @param float $max Max.
	 * @return array
	 */
	private static function default_ticks( $min, $max ) {
		$ticks = array();
		$steps = 5;
		for ( $i = 0; $i <= $steps; $i++ ) {
			$ticks[] = round( $min + ( ( $max - $min ) * $i / $steps ), 2 );
		}
		return $ticks;
	}

	/**
	 * Sanitize highlights array.
	 *
	 * @param array $highlights Raw highlights.
	 * @return array
	 */
	private static function sanitize_highlights( array $highlights ) {
		$clean = array();
		foreach ( $highlights as $highlight ) {
			if ( ! is_array( $highlight ) || ! isset( $highlight['from'], $highlight['to'], $highlight['color'] ) ) {
				continue;
			}
			if ( ! is_numeric( $highlight['from'] ) || ! is_numeric( $highlight['to'] ) ) {
				continue;
			}
			$color = sanitize_text_field( (string) $highlight['color'] );
			if ( '' === $color ) {
				continue;
			}
			$clean[] = array(
				'from'  => (float) $highlight['from'],
				'to'    => (float) $highlight['to'],
				'color' => $color,
			);
		}
		return $clean;
	}

	/**
	 * Filter numeric sensors.
	 *
	 * @param array $sensors Sensors.
	 * @return array
	 */
	private static function numeric_sensors( array $sensors ) {
		$numeric = array();
		foreach ( $sensors as $key => $sensor ) {
			if ( ! is_array( $sensor ) ) {
				continue;
			}
			if ( ! isset( $sensor['value'] ) || ! is_scalar( $sensor['value'] ) || ! is_numeric( $sensor['value'] ) ) {
				continue;
			}
			$numeric[ $key ] = $sensor;
		}
		return $numeric;
	}

	/**
	 * Numeric shortcode attribute with aliases.
	 *
	 * @param array $atts    Attributes.
	 * @param array $names   Accepted names.
	 * @param float $fallback Fallback value.
	 * @return float
	 */
	private static function numeric_att( array $atts, array $names, $fallback ) {
		foreach ( $names as $name ) {
			if ( isset( $atts[ $name ] ) && is_numeric( $atts[ $name ] ) ) {
				return (float) $atts[ $name ];
			}
		}
		return (float) $fallback;
	}

	/**
	 * Boolean attribute parser.
	 *
	 * @param string|bool $value   Value.
	 * @param bool        $fallback Fallback.
	 * @return bool
	 */
	private static function attr_bool( $value, $fallback = false ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( null === $value || '' === $value ) {
			return $fallback;
		}
		$value = strtolower( trim( (string) $value ) );
		if ( in_array( $value, array( 'false', '0', 'no', 'off', 'none' ), true ) ) {
			return false;
		}
		if ( in_array( $value, array( 'true', '1', 'yes', 'on' ), true ) ) {
			return true;
		}
		return $fallback;
	}

	/**
	 * Case-insensitive substring check.
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle   Needle.
	 * @return bool
	 */
	private static function key_contains( $haystack, $needle ) {
		return false !== strpos( strtolower( (string) $haystack ), strtolower( (string) $needle ) );
	}

	/**
	 * Add shortcode if unclaimed.
	 *
	 * @param string $tag Tag.
	 * @param mixed  $callback Callback.
	 */
	private static function add( $tag, $callback ) {
		if ( ! shortcode_exists( $tag ) ) {
			add_shortcode( $tag, $callback );
		}
	}

	/**
	 * Enqueue Canvas Gauges + Ecowitt adapter + CSS.
	 */
	public static function enqueue() {
		if ( ! function_exists( 'wp_enqueue_script' ) ) {
			return;
		}

		$plugin_file = defined( 'ECOWITT_WEATHER_FILE' ) ? ECOWITT_WEATHER_FILE : dirname( __DIR__ ) . '/ecowitt-weather.php';
		$plugin_url  = function_exists( 'plugins_url' ) ? plugins_url( 'assets/', $plugin_file ) : '';
		$path        = function_exists( 'plugin_dir_path' ) ? plugin_dir_path( $plugin_file ) : dirname( __DIR__ ) . '/';

		$gauge_js = $path . 'assets/js/gauge.min.js';
		$glue_js  = $path . 'assets/js/ecowitt-gauges.js';
		$css      = $path . 'assets/css/ecowitt-gauges.css';

		if ( is_readable( $gauge_js ) ) {
			wp_enqueue_script( 'canvas-gauges', $plugin_url . 'js/gauge.min.js', array(), self::GAUGE_LIBRARY_VERSION, true );
		}
		if ( is_readable( $glue_js ) ) {
			wp_enqueue_script( 'ecowitt-weather-gauges', $plugin_url . 'js/ecowitt-gauges.js', array( 'canvas-gauges' ), ECOWITT_WEATHER_VERSION, true );
			if ( function_exists( 'wp_localize_script' ) && function_exists( 'admin_url' ) ) {
				wp_localize_script(
					'ecowitt-weather-gauges',
					'ecowittWeatherGauges',
					array(
						'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					)
				);
			}
		}
		if ( is_readable( $css ) && function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( 'ecowitt-weather-gauges', $plugin_url . 'css/ecowitt-gauges.css', array(), ECOWITT_WEATHER_VERSION );
		}
	}

	/**
	 * AJAX: return latest numeric + all sensors for refresh. Read-only.
	 */
	public static function ajax_sensors() {
		$result  = Ecowitt_Weather_API::get_realtime();
		$sensors = ! empty( $result['success'] ) && isset( $result['sensors'] ) && is_array( $result['sensors'] ) ? $result['sensors'] : array();

		if ( ! empty( $result['success'] ) ) {
			$unit_system = Ecowitt_Weather_Units::current_system();
			if ( isset( $_GET['unit_system'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display preference; value is normalised.
				$raw_system  = function_exists( 'wp_unslash' ) ? wp_unslash( $_GET['unit_system'] ) : $_GET['unit_system'];
				$unit_system = Ecowitt_Weather_Units::normalize_system( sanitize_text_field( (string) $raw_system ) );
			}

			$target_key     = '';
			$requested_unit = '';
			if ( isset( $_GET['sensor'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only sensor selector.
				$raw_key   = function_exists( 'wp_unslash' ) ? wp_unslash( $_GET['sensor'] ) : $_GET['sensor'];
				$target_key = sanitize_text_field( (string) $raw_key );
			}
			if ( isset( $_GET['units'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only unit override; checked by conversion.
				$raw_unit       = function_exists( 'wp_unslash' ) ? wp_unslash( $_GET['units'] ) : $_GET['units'];
				$requested_unit = trim( sanitize_text_field( (string) $raw_unit ) );
			}

			$converted_sensors = array();
			foreach ( $sensors as $sensor_key => $sensor ) {
				$sensor_key = (string) $sensor_key;
				if ( ! is_array( $sensor ) ) {
					$converted_sensors[ $sensor_key ] = $sensor;
					continue;
				}

				if ( '' !== $target_key && $target_key === $sensor_key && '' !== $requested_unit ) {
					$converted_sensors[ $sensor_key ] = Ecowitt_Weather_Units::convert_sensor_to_unit( $sensor_key, $sensor, $requested_unit );
				} else {
					$converted_sensors[ $sensor_key ] = Ecowitt_Weather_Units::convert_sensor( $sensor_key, $sensor, $unit_system );
				}
			}

			wp_send_json_success(
				array(
					'sensors'    => $converted_sensors,
					'fetched_at' => isset( $result['fetched_at'] ) ? $result['fetched_at'] : time(),
					'time'       => isset( $result['time'] ) ? $result['time'] : null,
				)
			);
		}

		$message = ! empty( $result['error'] ) ? (string) $result['error'] : __( 'Weather data is currently unavailable.', 'ecowitt-weather' );
		wp_send_json_error( array( 'message' => $message ), 503 );
	}
}
