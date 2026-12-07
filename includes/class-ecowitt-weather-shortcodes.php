<?php
/**
 * Shortcode registration.
 *
 * @package EcowittWeather
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers an individual shortcode for every known/discovered sensor,
 * a generic sensor shortcode, and an all-sensors shortcode.
 */
class Ecowitt_Weather_Shortcodes {

	/**
	 * Single-sensor shortcode tag.
	 */
	const SENSOR_SHORTCODE = 'ecowitt_sensor';

	/**
	 * Single-sensor shortcode alias.
	 */
	const GENERIC_SHORTCODE = 'ecowitt';

	/**
	 * All-sensors shortcode tag.
	 */
	const ALL_SENSORS_SHORTCODE = 'ecowitt_all_sensors';

	/**
	 * All-sensors shortcode alias.
	 */
	const ALL_SENSORS_ALIAS = 'ecowitt_all';

	/**
	 * Per-sensor shortcode tag => sensor key map.
	 *
	 * @var array
	 */
	private static $sensor_tags = array();

	/**
	 * Register shortcodes on init.
	 */
	public static function register() {
		if ( ! function_exists( 'add_shortcode' ) ) {
			return;
		}

		self::add( self::GENERIC_SHORTCODE, array( __CLASS__, 'render_generic_sensor' ) );
		self::add( self::SENSOR_SHORTCODE, array( __CLASS__, 'render_generic_sensor' ) );
		self::add( self::ALL_SENSORS_SHORTCODE, array( __CLASS__, 'render_all_sensors' ) );
		self::add( self::ALL_SENSORS_ALIAS, array( __CLASS__, 'render_all_sensors' ) );

		foreach ( self::sensor_keys() as $key ) {
			self::register_sensor_shortcode( $key );
		}

		// Common friendly aliases.
		$aliases = array(
			'ecowitt_temperature'      => 'outdoor.temperature',
			'ecowitt_humidity'         => 'outdoor.humidity',
			'ecowitt_outdoor_temp'     => 'outdoor.temperature',
			'ecowitt_outdoor_humidity' => 'outdoor.humidity',
			'ecowitt_indoor_temp'      => 'indoor.temperature',
			'ecowitt_indoor_humidity'  => 'indoor.humidity',
			'ecowitt_wind_speed'       => 'wind.wind_speed',
			'ecowitt_wind_gust'        => 'wind.wind_gust',
			'ecowitt_wind_direction'   => 'wind.wind_direction',
			'ecowitt_pressure'         => 'pressure.relative',
			'ecowitt_rain'             => 'rainfall.daily',
			'ecowitt_rainfall'         => 'rainfall.daily',
			'ecowitt_solar'            => 'solar_and_uvi.solar',
			'ecowitt_uvi'              => 'solar_and_uvi.uvi',
		);

		// `ecowitt_outdoor_humidity` is already generated from outdoor.humidity;
		// only register aliases that are not taken.
		foreach ( $aliases as $tag => $key ) {
			if ( shortcode_exists( $tag ) ) {
				continue;
			}
			self::$sensor_tags[ $tag ] = $key;
			add_shortcode( $tag, array( __CLASS__, 'render_registered_sensor' ) );
		}
	}

	/**
	 * Register a per-sensor shortcode for a sensor key.
	 *
	 * @param string $key Sensor key.
	 * @return string Shortcode tag.
	 */
	public static function register_sensor_shortcode( $key ) {
		$key = Ecowitt_Weather_Renderer::sanitize_sensor_key( $key );
		if ( '' === $key ) {
			return '';
		}

		$tag = self::shortcode_name_for_sensor( $key );
		if ( '' === $tag ) {
			return '';
		}

		if ( ! shortcode_exists( $tag ) ) {
			self::$sensor_tags[ $tag ] = $key;
			add_shortcode( $tag, array( __CLASS__, 'render_registered_sensor' ) );
		} elseif ( ! isset( self::$sensor_tags[ $tag ] ) ) {
			self::$sensor_tags[ $tag ] = $key;
		}

		return $tag;
	}

	/**
	 * Shortcode tag for a sensor key.
	 *
	 * `outdoor.temperature` -> `ecowitt_outdoor_temperature`.
	 *
	 * @param string $key Sensor key.
	 * @return string
	 */
	public static function shortcode_name_for_sensor( $key ) {
		$key = Ecowitt_Weather_Renderer::sanitize_sensor_key( $key );
		if ( '' === $key ) {
			return '';
		}

		$name = strtolower( $key );
		$name = str_replace( array( '.', '-', ' ' ), '_', $name );
		$name = preg_replace( '/[^a-z0-9_]/', '_', $name );
		$name = preg_replace( '/_+/', '_', (string) $name );
		$name = trim( (string) $name, '_' );

		if ( '' === $name ) {
			return '';
		}

		return 'ecowitt_' . $name;
	}

	/**
	 * Sensor shortcode keys known at init plus sensors discovered by API calls.
	 *
	 * @return string[]
	 */
	public static function sensor_keys() {
		$known = array();

		$known_file = defined( 'ECOWITT_WEATHER_PATH' ) ? ECOWITT_WEATHER_PATH . 'includes/known-sensors.php' : __DIR__ . '/known-sensors.php';
		if ( is_readable( $known_file ) ) {
			$known = require $known_file;
			if ( ! is_array( $known ) ) {
				$known = array();
			}
		}

		$cached = array();
		if ( class_exists( 'Ecowitt_Weather_API' ) ) {
			$cached = Ecowitt_Weather_API::get_cached_sensor_keys();
		}

		$keys = array_merge( $known, $cached );
		$keys = array_map( array( 'Ecowitt_Weather_Renderer', 'sanitize_sensor_key' ), $keys );
		$keys = array_filter( $keys );
		$keys = array_values( array_unique( $keys ) );
		sort( $keys );

		return $keys;
	}

	/**
	 * Render a registered per-sensor shortcode.
	 *
	 * @param array  $atts Shortcode attributes.
	 * @param string $content Enclosed content (unused).
	 * @param string $tag Shortcode tag.
	 * @return string
	 */
	public static function render_registered_sensor( $atts = array(), $content = '', $tag = '' ) {
		$atts = is_array( $atts ) ? $atts : array();
		$key  = isset( self::$sensor_tags[ $tag ] ) ? self::$sensor_tags[ $tag ] : '';

		if ( '' === $key && ! empty( $atts['sensor'] ) ) {
			$key = (string) $atts['sensor'];
		}

		return Ecowitt_Weather_Renderer::render_sensor( $key, $atts, $tag ? $tag : self::SENSOR_SHORTCODE );
	}

	/**
	 * Render `[ecowitt sensor="outdoor.temperature"]`.
	 *
	 * @param array  $atts Shortcode attributes.
	 * @param string $content Enclosed content (unused).
	 * @param string $tag Shortcode tag.
	 * @return string
	 */
	public static function render_generic_sensor( $atts = array(), $content = '', $tag = self::SENSOR_SHORTCODE ) {
		$atts = is_array( $atts ) ? $atts : array();
		$key  = '';

		if ( ! empty( $atts['sensor'] ) ) {
			$key = (string) $atts['sensor'];
		} elseif ( ! empty( $atts['key'] ) ) {
			$key = (string) $atts['key'];
		} elseif ( ! empty( $atts['field'] ) ) {
			$key = (string) $atts['field'];
		}

		return Ecowitt_Weather_Renderer::render_sensor( $key, $atts, $tag ? $tag : self::SENSOR_SHORTCODE );
	}

	/**
	 * Render `[ecowitt_all_sensors]`.
	 *
	 * @param array  $atts Shortcode attributes.
	 * @param string $content Enclosed content (unused).
	 * @param string $tag Shortcode tag.
	 * @return string
	 */
	public static function render_all_sensors( $atts = array(), $content = '', $tag = self::ALL_SENSORS_SHORTCODE ) {
		return Ecowitt_Weather_Renderer::render_all_sensors( is_array( $atts ) ? $atts : array(), $tag ? $tag : self::ALL_SENSORS_SHORTCODE );
	}

	/**
	 * List registered per-sensor shortcodes for admin display.
	 *
	 * @return array sensor key => shortcode tag.
	 */
	public static function sensor_shortcode_map() {
		$map = array();
		foreach ( self::sensor_keys() as $key ) {
			$tag = self::shortcode_name_for_sensor( $key );
			if ( '' !== $tag ) {
				$map[ $key ] = $tag;
			}
		}
		return $map;
	}

	/**
	 * Register shortcode only if no other plugin has claimed the tag.
	 *
	 * @param string $tag Shortcode tag.
	 * @param mixed  $callback Callback.
	 */
	private static function add( $tag, $callback ) {
		if ( ! shortcode_exists( $tag ) ) {
			add_shortcode( $tag, $callback );
		}
	}
}
