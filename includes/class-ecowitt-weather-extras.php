<?php
/**
 * Additional derived readings, shortcodes, and public weather presentation.
 *
 * @package EcowittWeather
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optional shortcodes built from readings already returned by Ecowitt.
 */
class Ecowitt_Weather_Extras {

	/**
	 * Indoor humidity history option. Values are timestamp + humidity percentage.
	 */
	const HUMIDITY_OPTION = 'ecowitt_weather_indoor_humidity_history';

	/**
	 * Classic Zambretti pressure trend window (3 hours).
	 */
	const TREND_WINDOW_SECONDS = 10800;

	/**
	 * Classic Zambretti pressure trend threshold: +/-0.1 hPa/hour over 3 hours.
	 */
	const TREND_STEADY_THRESHOLD_HPA = 0.3;

	/**
	 * Register shortcodes.
	 */
	public static function init() {
		self::register_shortcodes();
	}

	/**
	 * Register shortcodes without replacing shortcodes claimed by other plugins.
	 */
	public static function register_shortcodes() {
		if ( ! function_exists( 'add_shortcode' ) ) {
			return;
		}

		$shortcodes = array(
			'ecowitt_pressure_trend'       => array( __CLASS__, 'render_pressure_trend' ),
			'ecowitt_zambretti'            => array( __CLASS__, 'render_zambretti' ),
			'ecowitt_forecast'             => array( __CLASS__, 'render_zambretti' ),
			'ecowitt_beaufort'             => array( __CLASS__, 'render_beaufort' ),
			'ecowitt_compass_point'        => array( __CLASS__, 'render_compass_point' ),
			'ecowitt_cloud_base'           => array( __CLASS__, 'render_cloud_base' ),
			'ecowitt_sunrise'              => array( __CLASS__, 'render_sunrise' ),
			'ecowitt_sunset'               => array( __CLASS__, 'render_sunset' ),
			'ecowitt_day_length'           => array( __CLASS__, 'render_day_length' ),
			'ecowitt_solar_noon'           => array( __CLASS__, 'render_solar_noon' ),
			'ecowitt_sun'                  => array( __CLASS__, 'render_sun' ),
			'ecowitt_uv_advice'            => array( __CLASS__, 'render_uv_advice' ),
			'ecowitt_soil_moisture_advice' => array( __CLASS__, 'render_soil_moisture_advice' ),
			'ecowitt_vpd_advice'           => array( __CLASS__, 'render_vpd_advice' ),
			'ecowitt_indoor_mould_risk'    => array( __CLASS__, 'render_indoor_mould_risk' ),
			'ecowitt_current_conditions'   => array( __CLASS__, 'render_current_conditions' ),
			'ecowitt_alert_banner'         => array( __CLASS__, 'render_public_alert_banner' ),
		);

		foreach ( $shortcodes as $tag => $callback ) {
			if ( ! shortcode_exists( $tag ) ) {
				add_shortcode( $tag, $callback );
			}
		}
	}

	// ------------------------------------------------------------------
	// Sensor helpers.
	// ------------------------------------------------------------------

	/**
	 * Current sensors from a successful real-time request.
	 *
	 * @return array
	 */
	public static function sensors() {
		if ( ! class_exists( 'Ecowitt_Weather_API' ) ) {
			return array();
		}
		$result = Ecowitt_Weather_API::get_realtime();
		if ( empty( $result['success'] ) || ! isset( $result['sensors'] ) || ! is_array( $result['sensors'] ) ) {
			return array();
		}
		return $result['sensors'];
	}

	/**
	 * Numeric sensor value.
	 *
	 * @param array  $sensors Sensor map.
	 * @param string $key Sensor key.
	 * @return float|null
	 */
	public static function numeric_sensor( array $sensors, $key ) {
		$sensor = isset( $sensors[ $key ] ) && is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
		if ( ! array_key_exists( 'value', $sensor ) || ! is_scalar( $sensor['value'] ) || ! is_numeric( $sensor['value'] ) ) {
			return null;
		}
		$value = (float) $sensor['value'];
		return self::is_finite( $value ) ? $value : null;
	}

	/**
	 * Numeric value converted to Celsius.
	 *
	 * @param array  $sensors Sensors.
	 * @param string $key Sensor key.
	 * @return float|null
	 */
	public static function temperature_c( array $sensors, $key ) {
		if ( class_exists( 'Ecowitt_Weather_Alerts' ) ) {
			return Ecowitt_Weather_Alerts::temperature_c( $sensors, $key );
		}
		return null;
	}

	/**
	 * Sensor unit.
	 *
	 * @param array  $sensors Sensors.
	 * @param string $key Sensor key.
	 * @return string
	 */
	public static function sensor_unit( array $sensors, $key ) {
		$sensor = isset( $sensors[ $key ] ) && is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
		return isset( $sensor['unit'] ) && is_scalar( $sensor['unit'] ) ? trim( (string) $sensor['unit'] ) : '';
	}

	/**
	 * Wind speed in metres per second.
	 *
	 * @param array $sensors Sensors.
	 * @param string $key Sensor key.
	 * @return float|null
	 */
	public static function wind_speed_mps( array $sensors, $key = 'wind.wind_speed' ) {
		$sensor = isset( $sensors[ $key ] ) && is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
		$value  = self::numeric_sensor( $sensors, $key );
		if ( null === $value || $value < 0 ) {
			return null;
		}
		$unit = isset( $sensor['unit'] ) && is_scalar( $sensor['unit'] ) ? (string) $sensor['unit'] : '';
		if ( '' === trim( $unit ) ) {
			return null;
		}

		if ( class_exists( 'Ecowitt_Weather_Units' ) ) {
			$converted = Ecowitt_Weather_Units::convert_value( $value, $unit, 'm/s', 'speed' );
			if ( null !== $converted && self::is_finite( (float) $converted ) ) {
				return (float) $converted;
			}
			return null;
		}

		$unit_lc = strtolower( trim( $unit ) );
		$compact = str_replace( ' ', '', $unit_lc );
		if ( 'm/s' === $compact || 'ms-1' === $compact || 'msec' === $compact ) {
			return $value;
		}
		if ( 'km/h' === $compact || 'kmh' === $compact || 'kph' === $compact || 'km/hr' === $compact ) {
			return $value / 3.6;
		}
		if ( 'mph' === $compact || 'mi/h' === $compact || 'miles/h' === $compact || 'miles/hr' === $compact ) {
			return $value * 0.44704;
		}
		if ( 'kn' === $compact || 'kt' === $compact || 'kts' === $compact || 'knots' === $compact ) {
			return $value * 0.5144444444;
		}
		return null;
	}

	/**
	 * Wind direction in degrees clockwise from north.
	 *
	 * @param array $sensors Sensors.
	 * @param string $key Sensor key.
	 * @return float|null
	 */
	public static function wind_direction( array $sensors, $key = 'wind.wind_direction' ) {
		$value = self::numeric_sensor( $sensors, $key );
		if ( null === $value ) {
			return null;
		}
		$value = fmod( $value, 360.0 );
		if ( $value < 0 ) {
			$value += 360.0;
		}
		return $value;
	}

	/**
	 * Rain rate in mm/h.
	 *
	 * @param array $sensors Sensors.
	 * @param string $key Sensor key.
	 * @return float|null
	 */
	public static function rain_rate_mmh( array $sensors, $key = 'rainfall.rain_rate' ) {
		$sensor = isset( $sensors[ $key ] ) && is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
		$value  = self::numeric_sensor( $sensors, $key );
		if ( null === $value || $value < 0 ) {
			return null;
		}
		$unit = isset( $sensor['unit'] ) && is_scalar( $sensor['unit'] ) ? (string) $sensor['unit'] : '';
		if ( '' === trim( $unit ) ) {
			return null;
		}

		if ( class_exists( 'Ecowitt_Weather_Units' ) ) {
			$converted = Ecowitt_Weather_Units::convert_value( $value, $unit, 'mm/h', 'rain_rate' );
			if ( null !== $converted && self::is_finite( (float) $converted ) ) {
				return (float) $converted;
			}
			return null;
		}
		return null;
	}

	/**
	 * Pressure in hPa from relative pressure, or absolute pressure as fallback.
	 *
	 * @param array $sensors Sensors.
	 * @return float|null
	 */
	public static function current_pressure_hpa( array $sensors ) {
		foreach ( array( 'pressure.relative', 'pressure.absolute' ) as $key ) {
			$sensor = isset( $sensors[ $key ] ) && is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
			$value  = self::numeric_sensor( $sensors, $key );
			if ( null === $value ) {
				continue;
			}
			$unit = isset( $sensor['unit'] ) && is_scalar( $sensor['unit'] ) ? (string) $sensor['unit'] : '';
			if ( '' === trim( $unit ) ) {
				continue;
			}
			if ( class_exists( 'Ecowitt_Weather_Units' ) ) {
				$converted = Ecowitt_Weather_Units::convert_value( $value, $unit, 'hPa', 'pressure' );
				if ( null !== $converted && self::is_finite( (float) $converted ) ) {
					return (float) $converted;
				}
			}
		}
		return null;
	}

	// ------------------------------------------------------------------
	// Beaufort + compass.
	// ------------------------------------------------------------------

	/**
	 * Beaufort force number (0-12) from speed in metres per second.
	 *
	 * @param float $speed_mps Speed in m/s.
	 * @return int
	 */
	public static function beaufort_force( $speed_mps ) {
		$speed = max( 0.0, (float) $speed_mps );
		$thresholds = array( 0.3, 1.6, 3.4, 5.5, 8.0, 10.8, 13.9, 17.2, 20.8, 24.5, 28.5, 32.7 );
		$force = 0;
		foreach ( $thresholds as $threshold ) {
			if ( $speed >= $threshold ) {
				$force++;
			}
		}
		return min( 12, $force );
	}

	/**
	 * Beaufort descriptive name.
	 *
	 * @param int $force Force number.
	 * @return string
	 */
	public static function beaufort_description( $force ) {
		$names = array(
			__( 'Calm', 'ecowitt-weather' ),
			__( 'Light air', 'ecowitt-weather' ),
			__( 'Light breeze', 'ecowitt-weather' ),
			__( 'Gentle breeze', 'ecowitt-weather' ),
			__( 'Moderate breeze', 'ecowitt-weather' ),
			__( 'Fresh breeze', 'ecowitt-weather' ),
			__( 'Strong breeze', 'ecowitt-weather' ),
			__( 'Near gale', 'ecowitt-weather' ),
			__( 'Gale', 'ecowitt-weather' ),
			__( 'Strong gale', 'ecowitt-weather' ),
			__( 'Storm', 'ecowitt-weather' ),
			__( 'Violent storm', 'ecowitt-weather' ),
			__( 'Hurricane', 'ecowitt-weather' ),
		);
		$force = max( 0, min( 12, (int) $force ) );
		return $names[ $force ];
	}

	/**
	 * 16-point compass name from degrees clockwise from north.
	 *
	 * @param float $degrees Direction.
	 * @return string
	 */
	public static function compass_point( $degrees ) {
		$points = array( 'N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW' );
		$degrees = fmod( (float) $degrees, 360.0 );
		if ( $degrees < 0 ) {
			$degrees += 360.0;
		}
		$index = (int) floor( ( $degrees + 11.25 ) / 22.5 ) % 16;
		return $points[ $index ];
	}

	/**
	 * Numeric compass index (0=N, 4=E, 8=S, 12=W).
	 *
	 * @param float $degrees Direction.
	 * @return int
	 */
	public static function compass_index( $degrees ) {
		$point = self::compass_point( $degrees );
		$points = array( 'N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW' );
		$index = array_search( $point, $points, true );
		return false === $index ? 0 : (int) $index;
	}

	/**
	 * `[ecowitt_beaufort]`.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_beaufort( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'sensor'      => 'wind.wind_speed',
				'direction'   => 'wind.wind_direction',
				'show_name'   => 'false',
				'label'       => '',
				'unknown'     => __( 'Wind speed or direction unavailable.', 'ecowitt-weather' ),
			),
			is_array( $atts ) ? $atts : array(),
			'ecowitt_beaufort'
		);

		$sensors   = self::sensors();
		$speed     = self::wind_speed_mps( $sensors, (string) $atts['sensor'] );
		$direction = self::wind_direction( $sensors, (string) $atts['direction'] );
		if ( null === $speed || null === $direction ) {
			return self::render_unknown( $atts['unknown'] );
		}

		$force  = self::beaufort_force( $speed );
		$point  = self::compass_point( $direction );
		$output = sprintf( __( '%1$s, force %2$d', 'ecowitt-weather' ), $point, $force );
		if ( self::attr_bool( $atts['show_name'], false ) ) {
			$output .= ' — ' . self::beaufort_description( $force );
		}
		if ( '' !== trim( (string) $atts['label'] ) ) {
			$output = (string) $atts['label'] . ' ' . $output;
		}

		return '<span class="ecowitt-weather ecowitt-beaufort ecowitt-force-' . esc_attr( (string) $force ) . '">' . esc_html( $output ) . '</span>';
	}

	/**
	 * `[ecowitt_compass_point]`.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_compass_point( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'sensor'  => 'wind.wind_direction',
				'unknown' => __( 'Wind direction unavailable.', 'ecowitt-weather' ),
			),
			is_array( $atts ) ? $atts : array(),
			'ecowitt_compass_point'
		);
		$sensors   = self::sensors();
		$direction = self::wind_direction( $sensors, (string) $atts['sensor'] );
		if ( null === $direction ) {
			return self::render_unknown( $atts['unknown'] );
		}
		return '<span class="ecowitt-weather ecowitt-compass-point">' . esc_html( self::compass_point( $direction ) ) . '</span>';
	}

	// ------------------------------------------------------------------
	// Pressure trend + Zambretti.
	// ------------------------------------------------------------------

	/**
	 * Pressure history saved by scheduled checks.
	 *
	 * @return array
	 */
	public static function pressure_history() {
		if ( ! function_exists( 'get_option' ) || ! class_exists( 'Ecowitt_Weather_Alerts' ) ) {
			return array();
		}
		$state = get_option( Ecowitt_Weather_Alerts::STATE_OPTION, array() );
		if ( ! is_array( $state ) || ! isset( $state['pressure_history'] ) || ! is_array( $state['pressure_history'] ) ) {
			return array();
		}
		return $state['pressure_history'];
	}

	/**
	 * Evaluate pressure trend over a period. Condition `status` is unknown when history is insufficient.
	 *
	 * @param array $history History samples timestamp/pressure_hpa.
	 * @param int   $window_seconds Window.
	 * @param float $steady_threshold_hpa Minimum change to call rising/falling.
	 * @param int   $now Timestamp.
	 * @param float|null $current_pressure Optional current pressure, appended for evaluation.
	 * @return array
	 */
	public static function pressure_trend( array $history, $window_seconds = self::TREND_WINDOW_SECONDS, $steady_threshold_hpa = self::TREND_STEADY_THRESHOLD_HPA, $now = null, $current_pressure = null ) {
		$now = null === $now ? time() : (int) $now;
		$window_seconds = max( 1, (int) $window_seconds );
		$steady_threshold_hpa = max( 0.0, (float) $steady_threshold_hpa );

		if ( null !== $current_pressure && self::is_finite( (float) $current_pressure ) ) {
			$history[] = array(
				'timestamp'    => $now,
				'pressure_hpa' => (float) $current_pressure,
			);
		}

		$current = null;
		$current_timestamp = null;
		foreach ( $history as $sample ) {
			if ( ! is_array( $sample ) || ! isset( $sample['timestamp'], $sample['pressure_hpa'] ) || ! is_numeric( $sample['pressure_hpa'] ) ) {
				continue;
			}
			$timestamp = (int) $sample['timestamp'];
			$pressure  = (float) $sample['pressure_hpa'];
			if ( $timestamp > $now || ! self::is_finite( $pressure ) ) {
				continue;
			}
			if ( null === $current_timestamp || $timestamp >= $current_timestamp ) {
				$current = $pressure;
				$current_timestamp = $timestamp;
			}
		}

		if ( null === $current ) {
			return array( 'status' => 'unknown', 'change_hpa' => null, 'window_seconds' => $window_seconds );
		}

		$cutoff = $now - $window_seconds;
		$baseline = null;
		$baseline_timestamp = null;
		foreach ( $history as $sample ) {
			if ( ! is_array( $sample ) || ! isset( $sample['timestamp'], $sample['pressure_hpa'] ) || ! is_numeric( $sample['pressure_hpa'] ) ) {
				continue;
			}
			$timestamp = (int) $sample['timestamp'];
			$pressure  = (float) $sample['pressure_hpa'];
			if ( $timestamp > $cutoff || $timestamp > $now || ! self::is_finite( $pressure ) ) {
				continue;
			}
			if ( null === $baseline_timestamp || $timestamp > $baseline_timestamp ) {
				$baseline = $pressure;
				$baseline_timestamp = $timestamp;
			}
		}

		if ( null === $baseline || null === $baseline_timestamp ) {
			return array(
				'status'       => 'unknown',
				'current'      => $current,
				'change_hpa'   => null,
				'window_seconds' => $window_seconds,
			);
		}

		$change = $current - $baseline;
		if ( $change >= $steady_threshold_hpa ) {
			$status = 'rising';
		} elseif ( $change <= -$steady_threshold_hpa ) {
			$status = 'falling';
		} else {
			$status = 'steady';
		}

		return array(
			'status'          => $status,
			'change_hpa'      => $change,
			'change_per_hour' => $change / ( $window_seconds / 3600.0 ),
			'current'         => $current,
			'baseline'        => $baseline,
			'baseline_at'     => $baseline_timestamp,
			'window_seconds'  => $window_seconds,
			'threshold_hpa'   => $steady_threshold_hpa,
		);
	}

	/**
	 * `[ecowitt_pressure_trend]`.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_pressure_trend( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'window_minutes'    => '180',
				'steady_threshold'  => (string) self::TREND_STEADY_THRESHOLD_HPA,
				'show_change'       => 'false',
				'unknown'           => __( 'Pressure trend unknown; insufficient 3-hour readings.', 'ecowitt-weather' ),
			),
			is_array( $atts ) ? $atts : array(),
			'ecowitt_pressure_trend'
		);

		$sensors = self::sensors();
		$current = self::current_pressure_hpa( $sensors );
		$window_seconds = max( 60, (int) $atts['window_minutes'] * 60 );
		$threshold = max( 0.0, (float) $atts['steady_threshold'] );
		$result  = self::pressure_trend( self::pressure_history(), $window_seconds, $threshold, time(), $current );

		if ( 'unknown' === $result['status'] ) {
			return self::render_unknown( $atts['unknown'] );
		}

		$output = $result['status'];
		if ( self::attr_bool( $atts['show_change'], false ) && isset( $result['change_hpa'] ) ) {
			$output .= sprintf( ' (%s hPa)', self::format_number( $result['change_hpa'], 1 ) );
		}

		return '<span class="ecowitt-weather ecowitt-pressure-trend ecowitt-pressure-' . esc_attr( $result['status'] ) . '">' . esc_html( $output ) . '</span>';
	}

	/**
	 * Full classic Zambretti code + phrase. Returns null when insufficient data.
	 *
	 * @param array $history Pressure history.
	 * @param float $current_pressure Current relative pressure hPa.
	 * @param float|null $wind_direction Wind direction degrees.
	 * @param float|null $wind_speed_mps Wind speed m/s.
	 * @param int   $month Month 1-12.
	 * @param bool  $north Whether northern hemisphere.
	 * @param int   $now Timestamp.
	 * @param float $steady_threshold Steady threshold hPa over 3h.
	 * @return array|null
	 */
	public static function zambretti( array $history, $current_pressure, $wind_direction = null, $wind_speed_mps = null, $month = null, $north = true, $now = null, $steady_threshold = self::TREND_STEADY_THRESHOLD_HPA ) {
		$trend = self::pressure_trend( $history, self::TREND_WINDOW_SECONDS, $steady_threshold, $now, $current_pressure );
		if ( 'unknown' === $trend['status'] || ! isset( $trend['current'] ) ) {
			return null;
		}

		$month = null === $month ? (int) self::local_date( 'n' ) : max( 1, min( 12, (int) $month ) );
		$code  = self::zambretti_code( $trend['current'], $trend['status'], $wind_direction, $wind_speed_mps, $month, $north );
		if ( '' === $code ) {
			return null;
		}

		return array(
			'code'     => $code,
			'forecast' => self::zambretti_forecast_text( $code ),
			'trend'    => $trend['status'],
			'change_3h' => isset( $trend['change_hpa'] ) ? $trend['change_hpa'] : null,
			'pressure' => $trend['current'],
			'month'    => $month,
			'north'    => (bool) $north,
		);
	}

	/**
	 * Port of classic Zambretti `zambretti_code`, with wind-direction adjustment.
	 *
	 * @param float      $relative_pressure Sea-level/relative pressure in hPa.
	 * @param string     $trend rising|falling|steady.
	 * @param float|null $wind_direction Degrees or 0-15 compass index when integer-like; null/calm accepted.
	 * @param float|null $wind_speed_mps Wind speed m/s; below 0.3 disables wind adjustment.
	 * @param int        $month Month.
	 * @param bool       $north Northern hemisphere.
	 * @return string Single letter code A-Z, or '' when pressure unusable.
	 */
	public static function zambretti_code( $relative_pressure, $trend, $wind_direction = null, $wind_speed_mps = null, $month = 1, $north = true ) {
		if ( ! is_numeric( $relative_pressure ) || ! self::is_finite( (float) $relative_pressure ) ) {
			return '';
		}

		$relative_pressure = (float) $relative_pressure;
		$baro_upper = 1050.0;
		$baro_lower = 950.0;
		$wind = null;

		if ( null !== $wind_speed_mps && is_numeric( $wind_speed_mps ) && (float) $wind_speed_mps >= 0.3 && null !== $wind_direction && is_numeric( $wind_direction ) ) {
			$direction = (float) $wind_direction;
			// Our callers supply degrees. Convert to 16-point index.
			$wind = self::compass_index( $direction );
			if ( ! $north ) {
				$wind = ( $wind + 8 ) % 16;
			}
		}

		$pressure = 950.0 + ( ( 1050.0 - 950.0 ) * ( $relative_pressure - $baro_lower ) / ( $baro_upper - $baro_lower ) );
		if ( null !== $wind ) {
			$wind_adjustment = array( 5.2, 4.2, 3.2, 1.05, -1.1, -3.15, -5.2, -8.35, -11.5, -9.4, -7.3, -5.25, -3.2, -1.15, 0.9, 3.05 );
			$pressure += $wind_adjustment[ $wind ];
		}

		$month = max( 1, min( 12, (int) $month ) );
		$summer = ( (bool) $north ) === ( $month >= 4 && $month <= 9 );
		$trend = strtolower( (string) $trend );

		if ( 'rising' === $trend ) {
			if ( $summer ) {
				$pressure += 3.2;
			}
			$f = 0.1740 * ( 1031.40 - $pressure );
			$lut = array( 'A', 'B', 'B', 'C', 'F', 'G', 'I', 'J', 'L', 'M', 'M', 'Q', 'T', 'Y' );
		} elseif ( 'falling' === $trend ) {
			if ( $summer ) {
				$pressure -= 3.2;
			}
			$f = 0.1553 * ( 1029.95 - $pressure );
			$lut = array( 'B', 'D', 'H', 'O', 'R', 'U', 'V', 'X', 'X', 'Z' );
		} else {
			$f = 0.2314 * ( 1030.81 - $pressure );
			$lut = array( 'A', 'B', 'B', 'B', 'E', 'K', 'N', 'N', 'P', 'P', 'S', 'W', 'W', 'X', 'X', 'X', 'Z' );
		}

		$index = (int) ( $f + 0.5 );
		$index = max( 0, min( count( $lut ) - 1, $index ) );
		return $lut[ $index ];
	}

	/**
	 * Classic Zambretti letter-to-forecast phrases. D uses the requested "fair" wording.
	 *
	 * @return array
	 */
	public static function zambretti_forecast_map() {
		return array(
			'A' => __( 'Settled fine', 'ecowitt-weather' ),
			'B' => __( 'Fine weather', 'ecowitt-weather' ),
			'C' => __( 'Becoming fine', 'ecowitt-weather' ),
			'D' => __( 'Fair, becoming less settled', 'ecowitt-weather' ),
			'E' => __( 'Fine, possible showers', 'ecowitt-weather' ),
			'F' => __( 'Fairly fine, improving', 'ecowitt-weather' ),
			'G' => __( 'Fairly fine, possible showers early', 'ecowitt-weather' ),
			'H' => __( 'Fairly fine, showery later', 'ecowitt-weather' ),
			'I' => __( 'Showery early, improving', 'ecowitt-weather' ),
			'J' => __( 'Changeable, mending', 'ecowitt-weather' ),
			'K' => __( 'Fairly fine, showers likely', 'ecowitt-weather' ),
			'L' => __( 'Rather unsettled clearing later', 'ecowitt-weather' ),
			'M' => __( 'Unsettled, probably improving', 'ecowitt-weather' ),
			'N' => __( 'Showery, bright intervals', 'ecowitt-weather' ),
			'O' => __( 'Showery, becoming less settled', 'ecowitt-weather' ),
			'P' => __( 'Changeable, some rain', 'ecowitt-weather' ),
			'Q' => __( 'Unsettled, short fine intervals', 'ecowitt-weather' ),
			'R' => __( 'Unsettled, rain later', 'ecowitt-weather' ),
			'S' => __( 'Unsettled, some rain', 'ecowitt-weather' ),
			'T' => __( 'Mostly very unsettled', 'ecowitt-weather' ),
			'U' => __( 'Occasional rain, worsening', 'ecowitt-weather' ),
			'V' => __( 'Rain at times, very unsettled', 'ecowitt-weather' ),
			'W' => __( 'Rain at frequent intervals', 'ecowitt-weather' ),
			'X' => __( 'Rain, very unsettled', 'ecowitt-weather' ),
			'Y' => __( 'Stormy, may improve', 'ecowitt-weather' ),
			'Z' => __( 'Stormy, much rain', 'ecowitt-weather' ),
		);
	}

	/**
	 * Forecast phrase for Zambretti letter.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function zambretti_forecast_text( $code ) {
		$map = self::zambretti_forecast_map();
		$code = strtoupper( substr( (string) $code, 0, 1 ) );
		return isset( $map[ $code ] ) ? $map[ $code ] : __( 'Forecast unavailable.', 'ecowitt-weather' );
	}

	/**
	 * `[ecowitt_zambretti]` / `[ecowitt_forecast]`.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_zambretti( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'label'   => '',
				'unknown' => __( 'Zambretti forecast unknown; insufficient 3-hour pressure history.', 'ecowitt-weather' ),
			),
			is_array( $atts ) ? $atts : array(),
			'ecowitt_zambretti'
		);

		$sensors = self::sensors();
		$current = self::current_pressure_hpa( $sensors );
		if ( null === $current ) {
			return self::render_unknown( $atts['unknown'] );
		}

		$wind_direction = self::wind_direction( $sensors, 'wind.wind_direction' );
		$wind_speed     = self::wind_speed_mps( $sensors, 'wind.wind_speed' );
		$location       = class_exists( 'Ecowitt_Weather_API' ) ? Ecowitt_Weather_API::get_location() : array();
		$latitude       = isset( $location['latitude'] ) && is_numeric( $location['latitude'] ) ? (float) $location['latitude'] : ( isset( $location['lat'] ) && is_numeric( $location['lat'] ) ? (float) $location['lat'] : null );
		$north          = null === $latitude ? true : $latitude >= 0;

		$result = self::zambretti( self::pressure_history(), $current, $wind_direction, $wind_speed, null, $north, time() );
		if ( null === $result ) {
			return self::render_unknown( $atts['unknown'] );
		}

		$output = $result['forecast'];
		if ( '' !== trim( (string) $atts['label'] ) ) {
			$output = (string) $atts['label'] . ' ' . $output;
		}

		return '<span class="ecowitt-weather ecowitt-zambretti ecowitt-zambretti-' . esc_attr( strtolower( $result['code'] ) ) . '">' . esc_html( $output ) . '</span>';
	}

	// ------------------------------------------------------------------
	// Cloud base.
	// ------------------------------------------------------------------

	/**
	 * Rough cloud-base estimate in metres: 125 × (temperature °C − dew point °C).
	 *
	 * @param float $temperature_c Temperature Celsius.
	 * @param float $dew_point_c Dew point Celsius.
	 * @param bool  $clamp_zero Clamp negative spread to zero.
	 * @return float
	 */
	public static function cloud_base_estimate_m( $temperature_c, $dew_point_c, $clamp_zero = true ) {
		$spread = (float) $temperature_c - (float) $dew_point_c;
		if ( $clamp_zero ) {
			$spread = max( 0.0, $spread );
		}
		return 125.0 * $spread;
	}

	/**
	 * `[ecowitt_cloud_base]`.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_cloud_base( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'precision' => '0',
				'unknown'   => __( 'Cloud base unavailable; temperature or dew point missing.', 'ecowitt-weather' ),
			),
			is_array( $atts ) ? $atts : array(),
			'ecowitt_cloud_base'
		);

		$sensors    = self::sensors();
		$temp_c     = self::temperature_c( $sensors, 'outdoor.temperature' );
		$dewpoint_c = self::temperature_c( $sensors, 'outdoor.dew_point' );
		if ( null === $temp_c || null === $dewpoint_c ) {
			return self::render_unknown( $atts['unknown'] );
		}

		$metres    = self::cloud_base_estimate_m( $temp_c, $dewpoint_c, true );
		$precision = max( 0, min( 3, (int) $atts['precision'] ) );
		$output    = self::format_number( $metres, $precision ) . ' m';

		return '<span class="ecowitt-weather ecowitt-cloud-base">' . esc_html( $output ) . '</span>';
	}

	// ------------------------------------------------------------------
	// Sunrise / sunset / solar noon.
	// ------------------------------------------------------------------

	/**
	 * Saved latitude/longitude.
	 *
	 * @return array|null
	 */
	public static function location() {
		if ( ! class_exists( 'Ecowitt_Weather_API' ) ) {
			return null;
		}
		$location = Ecowitt_Weather_API::get_location();
		$lat = isset( $location['latitude'] ) && '' !== $location['latitude'] ? $location['latitude'] : ( isset( $location['lat'] ) ? $location['lat'] : null );
		$lon = isset( $location['longitude'] ) && '' !== $location['longitude'] ? $location['longitude'] : ( isset( $location['lon'] ) ? $location['lon'] : null );
		if ( ! is_numeric( $lat ) || ! is_numeric( $lon ) ) {
			return null;
		}
		$lat = (float) $lat;
		$lon = (float) $lon;
		if ( $lat < -90 || $lat > 90 || $lon < -180 || $lon > 180 ) {
			return null;
		}
		return array( 'latitude' => $lat, 'longitude' => $lon );
	}

	/**
	 * Site timezone.
	 *
	 * @return DateTimeZone
	 */
	public static function timezone() {
		if ( function_exists( 'wp_timezone' ) ) {
			$timezone = wp_timezone();
			if ( $timezone instanceof DateTimeZone ) {
				return $timezone;
			}
		}
		if ( function_exists( 'wp_timezone_string' ) ) {
			$name = wp_timezone_string();
			if ( '' !== (string) $name ) {
				try {
					return new DateTimeZone( (string) $name );
				} catch ( Exception $exception ) {
					// Fall through.
				}
			}
		}
		return new DateTimeZone( date_default_timezone_get() );
	}

	/**
	 * Sunrise, sunset, solar noon, day length for a local date. Uses PHP's NOAA-derived sunrise/sunset functions.
	 *
	 * @param string $date Y-m-d local date; empty means today.
	 * @param int|null $now Optional current timestamp for testing.
	 * @return array
	 */
	public static function sun_times( $date = '', $now = null ) {
		$location = self::location();
		if ( null === $location ) {
			return array( 'available' => false, 'reason' => __( 'Latitude and longitude are required.', 'ecowitt-weather' ) );
		}
		if ( ! function_exists( 'date_sunrise' ) || ! function_exists( 'date_sunset' ) ) {
			return array( 'available' => false, 'reason' => __( 'Sunrise/sunset calculation is unavailable.', 'ecowitt-weather' ) );
		}

		$timezone = self::timezone();
		if ( '' === trim( (string) $date ) ) {
			$date = self::local_date( 'Y-m-d', $now );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) ) {
			return array( 'available' => false, 'reason' => __( 'Date must use Y-m-d.', 'ecowitt-weather' ) );
		}

		try {
			$midday = new DateTime( $date . ' 12:00:00', $timezone );
		} catch ( Exception $exception ) {
			return array( 'available' => false, 'reason' => __( 'Invalid date.', 'ecowitt-weather' ) );
		}
		if ( $midday->format( 'Y-m-d' ) !== $date ) {
			return array( 'available' => false, 'reason' => __( 'Invalid calendar date.', 'ecowitt-weather' ) );
		}

		$timestamp = $midday->getTimestamp();
		$offset_hours = $midday->getOffset() / 3600.0;
		$zenith = 90.0 + ( 50.0 / 60.0 ); // Civil horizon + atmospheric refraction; standard sunrise/sunset.
		$latitude = $location['latitude'];
		$longitude = $location['longitude'];

		// Deprecated in PHP 8.1 but still the built-in NOAA-derived calculation in PHP 7.4-8.x; suppress notice.
		$sunrise = @date_sunrise( $timestamp, SUNFUNCS_RET_TIMESTAMP, $latitude, $longitude, $zenith, $offset_hours ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$sunset  = @date_sunset( $timestamp, SUNFUNCS_RET_TIMESTAMP, $latitude, $longitude, $zenith, $offset_hours ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( false === $sunrise || false === $sunset || null === $sunrise || null === $sunset ) {
			return array(
				'available' => false,
				'reason'    => __( 'No sunrise/sunset on this date at this latitude (midnight sun, polar night, or calculation unavailable).', 'ecowitt-weather' ),
				'date'      => $date,
			);
		}

		$sunrise = (int) $sunrise;
		$sunset  = (int) $sunset;
		$solar_noon = (int) floor( ( $sunrise + $sunset ) / 2 );
		$day_length = max( 0, $sunset - $sunrise );

		return array(
			'available'   => true,
			'date'        => $date,
			'sunrise'     => $sunrise,
			'sunset'      => $sunset,
			'solar_noon'  => $solar_noon,
			'day_length'  => $day_length,
			'latitude'    => $latitude,
			'longitude'   => $longitude,
			'timezone'    => $timezone->getName(),
		);
	}

	/**
	 * Local date/time.
	 *
	 * @param string   $format Date format.
	 * @param int|null $timestamp Timestamp.
	 * @return string
	 */
	public static function local_date( $format, $timestamp = null ) {
		$timestamp = null === $timestamp ? time() : (int) $timestamp;
		if ( function_exists( 'wp_date' ) ) {
			return (string) wp_date( $format, $timestamp, self::timezone() );
		}
		$dt = new DateTime( '@' . $timestamp );
		$dt->setTimezone( self::timezone() );
		return $dt->format( $format );
	}

	/**
	 * Format timestamp in site timezone.
	 *
	 * @param int    $timestamp Timestamp.
	 * @param string $format Format.
	 * @return string
	 */
	public static function format_local( $timestamp, $format = 'H:i' ) {
		$timestamp = (int) $timestamp;
		if ( function_exists( 'wp_date' ) ) {
			return (string) wp_date( $format, $timestamp, self::timezone() );
		}
		$dt = new DateTime( '@' . $timestamp );
		$dt->setTimezone( self::timezone() );
		return $dt->format( $format );
	}

	/**
	 * Human duration.
	 *
	 * @param int $seconds Seconds.
	 * @return string
	 */
	public static function format_duration( $seconds ) {
		$seconds = max( 0, (int) $seconds );
		$hours   = (int) floor( $seconds / 3600 );
		$minutes = (int) floor( ( $seconds % 3600 ) / 60 );
		$remaining_seconds = $seconds % 60;
		if ( $hours > 0 ) {
			return sprintf( '%d h %02d m', $hours, $minutes );
		}
		if ( $minutes > 0 ) {
			return sprintf( '%d m %02d s', $minutes, $remaining_seconds );
		}
		return sprintf( '%d s', $remaining_seconds );
	}

	/**
	 * Shared sun shortcode atts.
	 *
	 * @param string $tag Tag.
	 * @param array  $atts Atts.
	 * @return array
	 */
	private static function sun_atts( $tag, $atts ) {
		return shortcode_atts(
			array(
				'date'   => '',
				'format' => 'H:i',
				'unknown' => '',
			),
			is_array( $atts ) ? $atts : array(),
			$tag
		);
	}

	/**
	 * `[ecowitt_sunrise]`.
	 */
	public static function render_sunrise( $atts = array() ) {
		$atts = self::sun_atts( 'ecowitt_sunrise', $atts );
		$sun  = self::sun_times( (string) $atts['date'] );
		if ( empty( $sun['available'] ) ) {
			return self::render_unknown( '' !== (string) $atts['unknown'] ? $atts['unknown'] : ( isset( $sun['reason'] ) ? $sun['reason'] : __( 'Sunrise unavailable.', 'ecowitt-weather' ) ) );
		}
		return '<span class="ecowitt-weather ecowitt-sunrise">' . esc_html( self::format_local( $sun['sunrise'], (string) $atts['format'] ) ) . '</span>';
	}

	/**
	 * `[ecowitt_sunset]`.
	 */
	public static function render_sunset( $atts = array() ) {
		$atts = self::sun_atts( 'ecowitt_sunset', $atts );
		$sun  = self::sun_times( (string) $atts['date'] );
		if ( empty( $sun['available'] ) ) {
			return self::render_unknown( '' !== (string) $atts['unknown'] ? $atts['unknown'] : ( isset( $sun['reason'] ) ? $sun['reason'] : __( 'Sunset unavailable.', 'ecowitt-weather' ) ) );
		}
		return '<span class="ecowitt-weather ecowitt-sunset">' . esc_html( self::format_local( $sun['sunset'], (string) $atts['format'] ) ) . '</span>';
	}

	/**
	 * `[ecowitt_day_length]`.
	 */
	public static function render_day_length( $atts = array() ) {
		$atts = shortcode_atts( array( 'date' => '', 'unknown' => '' ), is_array( $atts ) ? $atts : array(), 'ecowitt_day_length' );
		$sun  = self::sun_times( (string) $atts['date'] );
		if ( empty( $sun['available'] ) ) {
			return self::render_unknown( '' !== (string) $atts['unknown'] ? $atts['unknown'] : ( isset( $sun['reason'] ) ? $sun['reason'] : __( 'Day length unavailable.', 'ecowitt-weather' ) ) );
		}
		return '<span class="ecowitt-weather ecowitt-day-length">' . esc_html( self::format_duration( $sun['day_length'] ) ) . '</span>';
	}

	/**
	 * `[ecowitt_solar_noon]`.
	 */
	public static function render_solar_noon( $atts = array() ) {
		$atts = self::sun_atts( 'ecowitt_solar_noon', $atts );
		$sun  = self::sun_times( (string) $atts['date'] );
		if ( empty( $sun['available'] ) ) {
			return self::render_unknown( '' !== (string) $atts['unknown'] ? $atts['unknown'] : ( isset( $sun['reason'] ) ? $sun['reason'] : __( 'Solar noon unavailable.', 'ecowitt-weather' ) ) );
		}
		return '<span class="ecowitt-weather ecowitt-solar-noon">' . esc_html( self::format_local( $sun['solar_noon'], (string) $atts['format'] ) ) . '</span>';
	}

	/**
	 * `[ecowitt_sun]` combined output.
	 */
	public static function render_sun( $atts = array() ) {
		$atts = self::sun_atts( 'ecowitt_sun', $atts );
		$sun  = self::sun_times( (string) $atts['date'] );
		if ( empty( $sun['available'] ) ) {
			return self::render_unknown( '' !== (string) $atts['unknown'] ? $atts['unknown'] : ( isset( $sun['reason'] ) ? $sun['reason'] : __( 'Sun times unavailable.', 'ecowitt-weather' ) ) );
		}
		$format = (string) $atts['format'];
		$parts  = array(
			sprintf( __( 'Sunrise %s', 'ecowitt-weather' ), self::format_local( $sun['sunrise'], $format ) ),
			sprintf( __( 'Sunset %s', 'ecowitt-weather' ), self::format_local( $sun['sunset'], $format ) ),
			sprintf( __( 'Day length %s', 'ecowitt-weather' ), self::format_duration( $sun['day_length'] ) ),
			sprintf( __( 'Solar noon %s', 'ecowitt-weather' ), self::format_local( $sun['solar_noon'], $format ) ),
		);
		return '<span class="ecowitt-weather ecowitt-sun">' . esc_html( implode( ', ', $parts ) ) . '</span>';
	}

	// ------------------------------------------------------------------
	// UV advice.
	// ------------------------------------------------------------------

	/**
	 * General sun-protection advice from UV index.
	 *
	 * @param float $uvi UV index.
	 * @return string
	 */
	public static function uv_advice( $uvi ) {
		if ( ! is_numeric( $uvi ) || ! self::is_finite( (float) $uvi ) ) {
			return __( 'UV advice unavailable.', 'ecowitt-weather' );
		}
		$uvi = (float) $uvi;
		if ( $uvi < 0 ) {
			return __( 'UV advice unavailable; negative UV reading.', 'ecowitt-weather' );
		}
		if ( $uvi < 3 ) {
			return __( 'Low UV: no sunscreen needed for most people; sunglasses optional. General guidance, not medical advice.', 'ecowitt-weather' );
		}
		if ( $uvi < 6 ) {
			return __( 'Moderate UV: wear sunscreen, a hat, and sunglasses; take shade around midday. General guidance, not medical advice.', 'ecowitt-weather' );
		}
		if ( $uvi < 8 ) {
			return __( 'High UV: use SPF30+ sunscreen, protective clothing, hat and sunglasses; reduce time in sun. General guidance, not medical advice.', 'ecowitt-weather' );
		}
		if ( $uvi < 11 ) {
			return __( 'Very high UV: extra protection; avoid sun during midday, seek shade, and reapply sunscreen. General guidance, not medical advice.', 'ecowitt-weather' );
		}
		return __( 'Extreme UV: avoid sun, seek shade, wear protective clothing, hat, sunglasses, and sunscreen. General guidance, not medical advice.', 'ecowitt-weather' );
	}

	/**
	 * `[ecowitt_uv_advice]`.
	 */
	public static function render_uv_advice( $atts = array() ) {
		$atts = shortcode_atts( array( 'sensor' => 'solar_and_uvi.uvi', 'label' => '' ), is_array( $atts ) ? $atts : array(), 'ecowitt_uv_advice' );
		$sensors = self::sensors();
		$uvi     = self::numeric_sensor( $sensors, (string) $atts['sensor'] );
		if ( null === $uvi ) {
			return self::render_unknown( __( 'UV advice unavailable; UVI reading missing.', 'ecowitt-weather' ) );
		}
		$output = self::uv_advice( $uvi );
		if ( '' !== trim( (string) $atts['label'] ) ) {
			$output = (string) $atts['label'] . ' ' . $output;
		}
		return '<span class="ecowitt-weather ecowitt-uv-advice">' . esc_html( $output ) . '</span>';
	}

	// ------------------------------------------------------------------
	// Soil moisture + VPD guidance.
	// ------------------------------------------------------------------

	/**
	 * Rough gardening guidance from soil-moisture percentage.
	 *
	 * @param float $moisture Percentage.
	 * @return string
	 */
	public static function soil_moisture_advice( $moisture ) {
		if ( ! is_numeric( $moisture ) || ! self::is_finite( (float) $moisture ) ) {
			return __( 'Soil moisture advice unavailable.', 'ecowitt-weather' );
		}
		$moisture = (float) $moisture;
		if ( $moisture < 0 || $moisture > 100 ) {
			return __( 'Soil moisture advice unavailable; reading outside 0–100%.', 'ecowitt-weather' );
		}
		if ( $moisture < 20 ) {
			return __( 'Dry, consider watering — check soil and plant needs first. Rough gardening guidance; calibrate for soil, crop, and weather.', 'ecowitt-weather' );
		}
		if ( $moisture < 40 ) {
			return __( 'Drying, check plants; consider watering if soil checks dry. Rough gardening guidance; calibrate for soil, crop, and weather.', 'ecowitt-weather' );
		}
		if ( $moisture < 60 ) {
			return __( 'Moisture adequate or improving; check plants. Rough gardening guidance; calibrate for soil, crop, and weather.', 'ecowitt-weather' );
		}
		if ( $moisture < 80 ) {
			return __( 'Moist; avoid watering unless plants need it. Rough gardening guidance; calibrate for soil, crop, and weather.', 'ecowitt-weather' );
		}
		return __( 'Wet, avoid watering; check drainage. Rough gardening guidance; calibrate for soil, crop, and weather.', 'ecowitt-weather' );
	}

	/**
	 * `[ecowitt_soil_moisture_advice sensor="soil_ch1.soilmoisture"]`.
	 */
	public static function render_soil_moisture_advice( $atts = array() ) {
		$atts = shortcode_atts( array( 'sensor' => 'soil_ch1.soilmoisture', 'label' => '' ), is_array( $atts ) ? $atts : array(), 'ecowitt_soil_moisture_advice' );
		$sensors  = self::sensors();
		$moisture = self::numeric_sensor( $sensors, (string) $atts['sensor'] );
		if ( null === $moisture ) {
			return self::render_unknown( __( 'Soil moisture advice unavailable; reading missing.', 'ecowitt-weather' ) );
		}
		$output = self::soil_moisture_advice( $moisture );
		if ( '' !== trim( (string) $atts['label'] ) ) {
			$output = (string) $atts['label'] . ' ' . $output;
		}
		return '<span class="ecowitt-weather ecowitt-soil-moisture-advice">' . esc_html( $output ) . '</span>';
	}

	/**
	 * Convert VPD sensor to kPa.
	 *
	 * @param array $sensors Sensors.
	 * @param string $key Sensor key.
	 * @return float|null
	 */
	public static function vpd_kpa( array $sensors, $key = 'outdoor.vpd' ) {
		$sensor = isset( $sensors[ $key ] ) && is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
		$value  = self::numeric_sensor( $sensors, $key );
		if ( null === $value || $value < 0 ) {
			return null;
		}
		$unit = isset( $sensor['unit'] ) && is_scalar( $sensor['unit'] ) ? (string) $sensor['unit'] : '';
		if ( '' === trim( $unit ) ) {
			return null;
		}
		if ( class_exists( 'Ecowitt_Weather_Units' ) ) {
			$converted = Ecowitt_Weather_Units::convert_value( $value, $unit, 'kPa', 'vpd' );
			if ( null !== $converted && self::is_finite( (float) $converted ) ) {
				return (float) $converted;
			}
		}
		return null;
	}

	/**
	 * Rough greenhouse guidance from VPD kPa. Crop-specific targets vary.
	 *
	 * @param float $vpd VPD kPa.
	 * @return string
	 */
	public static function vpd_advice( $vpd ) {
		if ( ! is_numeric( $vpd ) || ! self::is_finite( (float) $vpd ) || (float) $vpd < 0 ) {
			return __( 'VPD advice unavailable.', 'ecowitt-weather' );
		}
		$vpd = (float) $vpd;
		if ( $vpd < 0.4 ) {
			return __( 'Low VPD: humidity high; improve ventilation/drying; fungal risk possible. Rough greenhouse guidance; adjust for crop, airflow, temperature, and substrate.', 'ecowitt-weather' );
		}
		if ( $vpd < 0.8 ) {
			return __( 'Slightly low VPD: monitor humidity and ventilation. Rough greenhouse guidance; adjust for crop, airflow, temperature, and substrate.', 'ecowitt-weather' );
		}
		if ( $vpd < 1.2 ) {
			return __( 'Favorable VPD range. Rough greenhouse guidance; adjust for crop, airflow, temperature, and substrate.', 'ecowitt-weather' );
		}
		if ( $vpd < 1.5 ) {
			return __( 'Slightly high VPD: check irrigation and leaf temperature. Rough greenhouse guidance; adjust for crop, airflow, temperature, and substrate.', 'ecowitt-weather' );
		}
		return __( 'High VPD: plants may need water, cooling, or shade; check irrigation. Rough greenhouse guidance; adjust for crop, airflow, temperature, and substrate.', 'ecowitt-weather' );
	}

	/**
	 * `[ecowitt_vpd_advice]`.
	 */
	public static function render_vpd_advice( $atts = array() ) {
		$atts = shortcode_atts( array( 'sensor' => 'outdoor.vpd', 'label' => '' ), is_array( $atts ) ? $atts : array(), 'ecowitt_vpd_advice' );
		$sensors = self::sensors();
		$vpd     = self::vpd_kpa( $sensors, (string) $atts['sensor'] );
		if ( null === $vpd ) {
			return self::render_unknown( __( 'VPD advice unavailable; reading or supported unit missing.', 'ecowitt-weather' ) );
		}
		$output = self::vpd_advice( $vpd );
		if ( '' !== trim( (string) $atts['label'] ) ) {
			$output = (string) $atts['label'] . ' ' . $output;
		}
		return '<span class="ecowitt-weather ecowitt-vpd-advice">' . esc_html( $output ) . '</span>';
	}

	// ------------------------------------------------------------------
	// Indoor mould risk.
	// ------------------------------------------------------------------

	/**
	 * Record indoor humidity for sustained-risk checks.
	 *
	 * @param array    $sensors Sensors.
	 * @param int|null $now Timestamp.
	 */
	public static function record_indoor_humidity( array $sensors, $now = null ) {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return;
		}
		$humidity = self::numeric_sensor( $sensors, 'indoor.humidity' );
		if ( null === $humidity || $humidity < 0 || $humidity > 100 ) {
			return;
		}
		$now = null === $now ? time() : (int) $now;
		$history = get_option( self::HUMIDITY_OPTION, array() );
		if ( ! is_array( $history ) ) {
			$history = array();
		}

		$clean = array();
		$retain_cutoff = $now - 86400;
		foreach ( $history as $sample ) {
			if ( ! is_array( $sample ) || ! isset( $sample['timestamp'], $sample['humidity'] ) || ! is_numeric( $sample['humidity'] ) ) {
				continue;
			}
			if ( (int) $sample['timestamp'] < $retain_cutoff || (int) $sample['timestamp'] > $now ) {
				continue;
			}
			$clean[] = array( 'timestamp' => (int) $sample['timestamp'], 'humidity' => (float) $sample['humidity'] );
		}

		$clean[] = array( 'timestamp' => $now, 'humidity' => $humidity );
		usort( $clean, array( 'Ecowitt_Weather_Alerts', 'sort_samples_by_timestamp' ) );
		update_option( self::HUMIDITY_OPTION, $clean );
	}

	/**
	 * Sustained indoor humidity risk. `$sustained_minutes` must have readings covering the start and no reading at/below threshold.
	 *
	 * @param array $history Humidity samples.
	 * @param int   $sustained_minutes Sustained period.
	 * @param float $threshold_percent Humidity threshold.
	 * @param int   $now Timestamp.
	 * @param float|null $current_humidity Current reading.
	 * @return array status risk|clear|monitoring|unknown, plus details.
	 */
	public static function mould_risk( array $history, $sustained_minutes = 360, $threshold_percent = 60.0, $now = null, $current_humidity = null ) {
		$now = null === $now ? time() : (int) $now;
		$sustained_minutes = max( 1, (int) $sustained_minutes );
		$window_seconds = $sustained_minutes * 60;
		$threshold_percent = max( 0.0, min( 100.0, (float) $threshold_percent ) );
		$window_start = $now - $window_seconds;

		if ( null === $current_humidity ) {
			foreach ( array_reverse( $history ) as $sample ) {
				if ( is_array( $sample ) && isset( $sample['humidity'] ) && is_numeric( $sample['humidity'] ) ) {
					$current_humidity = (float) $sample['humidity'];
					break;
				}
			}
		}
		$currently_above = null === $current_humidity ? null : ( (float) $current_humidity > $threshold_percent );

		$samples = array();
		foreach ( $history as $sample ) {
			if ( ! is_array( $sample ) || ! isset( $sample['timestamp'], $sample['humidity'] ) || ! is_numeric( $sample['humidity'] ) ) {
				continue;
			}
			$timestamp = (int) $sample['timestamp'];
			$humidity = (float) $sample['humidity'];
			if ( $timestamp > $now || $humidity < 0 || $humidity > 100 || ! self::is_finite( $humidity ) ) {
				continue;
			}
			$samples[] = array( 'timestamp' => $timestamp, 'humidity' => $humidity );
		}
		usort( $samples, array( 'Ecowitt_Weather_Alerts', 'sort_samples_by_timestamp' ) );

		if ( null === $current_humidity ) {
			return array( 'status' => 'unknown', 'currently_above' => null, 'current_humidity' => null, 'window_start' => $window_start, 'sustained_minutes' => $sustained_minutes );
		}

		$baseline = null;
		$baseline_timestamp = null;
		foreach ( $samples as $sample ) {
			if ( $sample['timestamp'] > $window_start ) {
				break;
			}
			$baseline = $sample;
			$baseline_timestamp = $sample['timestamp'];
		}

		if ( null === $baseline ) {
			return array(
				'status' => 'monitoring',
				'currently_above' => $currently_above,
				'current_humidity' => $current_humidity,
				'window_start' => $window_start,
				'sustained_minutes' => $sustained_minutes,
				'reason' => __( 'Need readings covering the full sustained period.', 'ecowitt-weather' ),
			);
		}

		$relevant = array( $baseline );
		foreach ( $samples as $sample ) {
			if ( $sample['timestamp'] > $window_start && $sample['timestamp'] <= $now ) {
				$relevant[] = $sample;
			}
		}

		$all_above = true;
		foreach ( $relevant as $sample ) {
			if ( $sample['humidity'] <= $threshold_percent ) {
				$all_above = false;
				break;
			}
		}

		return array(
			'status' => $all_above ? 'risk' : 'clear',
			'currently_above' => $currently_above,
			'current_humidity' => $current_humidity,
			'window_start' => $window_start,
			'baseline_timestamp' => $baseline_timestamp,
			'sustained_minutes' => $sustained_minutes,
			'threshold_percent' => $threshold_percent,
		);
	}

	/**
	 * `[ecowitt_indoor_mould_risk sustained_minutes="360"]`.
	 */
	public static function render_indoor_mould_risk( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'sustained_minutes' => '360',
				'threshold'         => '60',
				'show_current'      => 'true',
			),
			is_array( $atts ) ? $atts : array(),
			'ecowitt_indoor_mould_risk'
		);

		$sensors = self::sensors();
		$current = self::numeric_sensor( $sensors, 'indoor.humidity' );
		$history = function_exists( 'get_option' ) ? get_option( self::HUMIDITY_OPTION, array() ) : array();
		if ( ! is_array( $history ) ) {
			$history = array();
		}
		$result = self::mould_risk( $history, (int) $atts['sustained_minutes'], (float) $atts['threshold'], time(), $current );

		$current_text = null === $current ? '' : sprintf( __( ' Current humidity %s%%.', 'ecowitt-weather' ), self::format_number( $current, 0 ) );
		if ( 'risk' === $result['status'] ) {
			$output = sprintf( __( 'Indoor mould risk — humidity sustained above %s%% for %d minutes; improve ventilation, heating, or drying.', 'ecowitt-weather' ), self::format_number( $atts['threshold'], 0 ), (int) $atts['sustained_minutes'] );
		} elseif ( 'clear' === $result['status'] ) {
			$output = sprintf( __( 'No sustained indoor mould risk in recorded checks; humidity not above %s%% throughout %d minutes.', 'ecowitt-weather' ), self::format_number( $atts['threshold'], 0 ), (int) $atts['sustained_minutes'] );
		} elseif ( 'monitoring' === $result['status'] ) {
			$output = sprintf( __( 'Monitoring indoor mould risk; need %d minutes of readings.', 'ecowitt-weather' ), (int) $atts['sustained_minutes'] );
		} else {
			$output = __( 'Indoor mould risk unknown; humidity reading or history missing.', 'ecowitt-weather' );
		}
		if ( self::attr_bool( $atts['show_current'], true ) ) {
			$output .= $current_text;
		}

		$class = 'ecowitt-mould-' . sanitize_key( $result['status'] );
		return '<span class="ecowitt-weather ecowitt-indoor-mould-risk ' . esc_attr( $class ) . '">' . esc_html( $output ) . '</span>';
	}

	// ------------------------------------------------------------------
	// Current conditions sentence.
	// ------------------------------------------------------------------

	/**
	 * Build current conditions sentence. Missing components are omitted, never invented.
	 *
	 * @param array $sensors Sensors.
	 * @param int   $now Timestamp.
	 * @return string
	 */
	public static function current_conditions( array $sensors, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		$parts = array();

		$temperature_c = self::temperature_c( $sensors, 'outdoor.temperature' );
		if ( null !== $temperature_c ) {
			$parts[] = self::format_number( $temperature_c, 1 ) . ' °C';
		}

		$wind_speed = self::wind_speed_mps( $sensors, 'wind.wind_speed' );
		$wind_direction = self::wind_direction( $sensors, 'wind.wind_direction' );
		if ( null !== $wind_speed && null !== $wind_direction ) {
			$point = self::compass_point( $wind_direction );
			if ( self::beaufort_force( $wind_speed ) === 0 ) {
				$parts[] = __( 'calm', 'ecowitt-weather' );
			} else {
				$parts[] = $point . ' ' . __( 'breeze', 'ecowitt-weather' );
			}
		} elseif ( null !== $wind_speed && self::beaufort_force( $wind_speed ) === 0 ) {
			$parts[] = __( 'calm', 'ecowitt-weather' );
		}

		$current_pressure = self::current_pressure_hpa( $sensors );
		if ( null !== $current_pressure ) {
			$trend = self::pressure_trend( self::pressure_history(), self::TREND_WINDOW_SECONDS, self::TREND_STEADY_THRESHOLD_HPA, $now, $current_pressure );
			if ( 'unknown' !== $trend['status'] ) {
				$parts[] = sprintf( __( 'pressure %s', 'ecowitt-weather' ), $trend['status'] );
			}
		}

		$rain_rate = self::rain_rate_mmh( $sensors, 'rainfall.rain_rate' );
		if ( null !== $rain_rate ) {
			if ( $rain_rate > 0.05 ) {
				$parts[] = __( 'rain', 'ecowitt-weather' );
			} elseif ( $rain_rate <= 0.05 ) {
				$daily_rain = self::numeric_sensor( $sensors, 'rainfall.daily' );
				if ( null !== $daily_rain && $daily_rain > 0 && $rain_rate === 0.0 ) {
					$parts[] = __( 'rain easing', 'ecowitt-weather' );
				} elseif ( $rain_rate === 0.0 ) {
					$parts[] = __( 'no rain', 'ecowitt-weather' );
				}
			}
		}

		if ( empty( $parts ) ) {
			return '';
		}
		return implode( ', ', $parts );
	}

	/**
	 * `[ecowitt_current_conditions]`.
	 */
	public static function render_current_conditions( $atts = array() ) {
		$atts = shortcode_atts( array( 'label' => '', 'unknown' => __( 'Weather data unavailable.', 'ecowitt-weather' ) ), is_array( $atts ) ? $atts : array(), 'ecowitt_current_conditions' );
		$sentence = self::current_conditions( self::sensors() );
		if ( '' === $sentence ) {
			return self::render_unknown( $atts['unknown'] );
		}
		if ( '' !== trim( (string) $atts['label'] ) ) {
			$sentence = (string) $atts['label'] . ' ' . $sentence;
		}
		return '<span class="ecowitt-weather ecowitt-current-conditions">' . esc_html( $sentence ) . '</span>';
	}

	// ------------------------------------------------------------------
	// Public alert banner.
	// ------------------------------------------------------------------

	/**
	 * Current Frost condition from shared alert thresholds.
	 *
	 * @param array $sensors Sensors.
	 * @param int   $now Timestamp.
	 * @return bool|null
	 */
	public static function frost_condition( array $sensors, $now = null ) {
		$temperature_c = self::temperature_c( $sensors, 'outdoor.temperature' );
		if ( null === $temperature_c ) {
			return null;
		}
		$settings = class_exists( 'Ecowitt_Weather_Alerts' ) ? Ecowitt_Weather_Alerts::get_settings() : array();
		$threshold = isset( $settings['frost_threshold_c'] ) ? (float) $settings['frost_threshold_c'] : 2.0;
		return $temperature_c <= $threshold;
	}

	/**
	 * Whether a qualifying observed lightning event remains in the configured window.
	 *
	 * @param int $now Timestamp.
	 * @return bool
	 */
	public static function lightning_nearby( $now = null ) {
		$now = null === $now ? time() : (int) $now;
		if ( ! function_exists( 'get_option' ) || ! class_exists( 'Ecowitt_Weather_Alerts' ) ) {
			return false;
		}
		$settings = Ecowitt_Weather_Alerts::get_settings();
		$distance_threshold = isset( $settings['lightning_distance_km'] ) ? (float) $settings['lightning_distance_km'] : 16.0;
		$window_minutes     = isset( $settings['lightning_window_minutes'] ) ? (int) $settings['lightning_window_minutes'] : 15;
		$cutoff             = $now - max( 1, $window_minutes ) * 60;

		$state = get_option( Ecowitt_Weather_Alerts::STATE_OPTION, array() );
		if ( ! is_array( $state ) || empty( $state['lightning_events'] ) || ! is_array( $state['lightning_events'] ) ) {
			return false;
		}
		foreach ( $state['lightning_events'] as $event ) {
			if ( ! is_array( $event ) || ! isset( $event['timestamp'], $event['distance_km'] ) || ! is_numeric( $event['distance_km'] ) ) {
				continue;
			}
			if ( (int) $event['timestamp'] < $cutoff || (int) $event['timestamp'] > $now ) {
				continue;
			}
			if ( (float) $event['distance_km'] <= $distance_threshold ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * `[ecowitt_alert_banner]` public Frost + Lightning banner.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_public_alert_banner( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'class'       => '',
				'frost'       => 'true',
				'lightning'   => 'true',
				'empty'       => '',
				'title'       => __( 'Weather alert', 'ecowitt-weather' ),
			),
			is_array( $atts ) ? $atts : array(),
			'ecowitt_alert_banner'
		);

		$sensors = self::sensors();
		$messages = array();
		$has_frost = false;
		$has_lightning = false;
		$settings = class_exists( 'Ecowitt_Weather_Alerts' ) ? Ecowitt_Weather_Alerts::get_settings() : array();

		if ( self::attr_bool( $atts['frost'], true ) && true === self::frost_condition( $sensors ) ) {
			$has_frost = true;
			$threshold = isset( $settings['frost_threshold_c'] ) ? (float) $settings['frost_threshold_c'] : 2.0;
			$temperature = self::temperature_c( $sensors, 'outdoor.temperature' );
			$messages[] = sprintf(
				__( 'Frost warning — outdoor temperature %1$s °C is at or below %2$s °C.', 'ecowitt-weather' ),
				null === $temperature ? 'n/a' : self::format_number( $temperature, 1 ),
				self::format_number( $threshold, 1 )
			);
		}

		if ( self::attr_bool( $atts['lightning'], true ) && self::lightning_nearby() ) {
			$has_lightning = true;
			$distance = isset( $settings['lightning_distance_km'] ) ? (float) $settings['lightning_distance_km'] : 16.0;
			$minutes  = isset( $settings['lightning_window_minutes'] ) ? (int) $settings['lightning_window_minutes'] : 15;
			$messages[] = sprintf( __( 'Lightning nearby — observed strikes within %1$s km in the last %2$d minutes.', 'ecowitt-weather' ), self::format_number( $distance, 1 ), $minutes );
		}

		if ( empty( $messages ) ) {
			if ( '' === trim( (string) $atts['empty'] ) ) {
				return '';
			}
			return '<div class="ecowitt-alert-banner ecowitt-alert-banner-clear">' . esc_html( (string) $atts['empty'] ) . '</div>';
		}

		$classes = array( 'ecowitt-weather', 'ecowitt-alert-banner', 'ecowitt-alert-banner-active' );
		if ( '' !== trim( (string) $atts['class'] ) ) {
			$classes[] = sanitize_html_class( (string) $atts['class'] );
		}
		if ( $has_frost ) {
			$classes[] = 'ecowitt-alert-frost';
		}
		if ( $has_lightning ) {
			$classes[] = 'ecowitt-alert-lightning';
		}
		$classes = array_values( array_unique( $classes ) );

		$html  = '<div class="' . esc_attr( implode( ' ', array_map( 'sanitize_html_class', $classes ) ) ) . '" role="alert" aria-live="polite">';
		$html .= '<strong class="ecowitt-alert-title">' . esc_html( (string) $atts['title'] ) . '</strong>';
		$html .= '<ul>';
		foreach ( $messages as $message ) {
			$html .= '<li>' . esc_html( (string) $message ) . '</li>';
		}
		$html .= '</ul></div>';
		return $html;
	}

	// ------------------------------------------------------------------
	// Utilities.
	// ------------------------------------------------------------------

	/**
	 * Unknown output.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private static function render_unknown( $message ) {
		return '<span class="ecowitt-weather ecowitt-weather-unknown">' . esc_html( (string) $message ) . '</span>';
	}

	/**
	 * Boolean attribute parser.
	 *
	 * @param mixed $value Raw.
	 * @param bool  $fallback Fallback.
	 * @return bool
	 */
	public static function attr_bool( $value, $fallback = false ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( null === $value || '' === $value ) {
			return $fallback;
		}
		$value = strtolower( trim( (string) $value ) );
		if ( in_array( $value, array( 'false', '0', 'no', 'off', 'none', 'hide', 'hidden' ), true ) ) {
			return false;
		}
		if ( in_array( $value, array( 'true', '1', 'yes', 'on', 'show', 'visible' ), true ) ) {
			return true;
		}
		return $fallback;
	}

	/**
	 * Number formatting.
	 *
	 * @param mixed $value Number.
	 * @param int   $decimals Decimals.
	 * @return string
	 */
	public static function format_number( $value, $decimals = 1 ) {
		if ( ! is_scalar( $value ) || ! is_numeric( $value ) || ! self::is_finite( (float) $value ) ) {
			return '';
		}
		$decimals = max( 0, min( 10, (int) $decimals ) );
		return number_format( (float) $value, $decimals, '.', '' );
	}

	/**
	 * Finite check.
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
