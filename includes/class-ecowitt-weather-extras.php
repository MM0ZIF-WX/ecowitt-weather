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
			'ecowitt_trend_chart'          => array( __CLASS__, 'render_trend_chart' ),
			'ecowitt_pressure_chart'       => array( __CLASS__, 'render_pressure_chart' ),
			'ecowitt_lightning_chart'      => array( __CLASS__, 'render_lightning_chart' ),
			'ecowitt_lightning_distance_chart' => array( __CLASS__, 'render_lightning_distance_chart' ),
			'ecowitt_indoor_humidity_chart' => array( __CLASS__, 'render_indoor_humidity_chart' ),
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
	// Trend charts (SVG fallback + bundled optional uPlot; local or Ecowitt history).
	// ------------------------------------------------------------------

	/**
	 * `[ecowitt_trend_chart]`.
	 *
	 * metric=pressure|indoor_humidity|lightning|lightning_count|lightning_activity|lightning_distance
 * source=local|ecowitt cycle_type=auto|5min|30min|4hour|1day
 * pressure_source=auto|relative|absolute pressure_unitid="..." call_back="..."
	 * hours=24 width=640 height=240 title="..." class="..."
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_trend_chart( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'metric' => 'pressure',
				'hours'  => '24',
				'width'  => '640',
				'height' => '240',
				'title'  => '',
				'class'  => '',
				'unknown' => '',
				'source' => 'local', // local | ecowitt (Ecowitt device/history).
				'cycle_type' => 'auto', // auto | 5min | 30min | 4hour | 1day.
				'pressure_source' => 'auto', // auto | relative | absolute.
				'pressure_unitid' => '', // Optional Ecowitt pressure unit ID.
				'call_back' => '', // Optional Ecowitt call_back override.
			),
			is_array( $atts ) ? $atts : array(),
			'ecowitt_trend_chart'
		);

		$metric = sanitize_key( (string) $atts['metric'] );
		$hours  = max( 1, min( 720, (int) $atts['hours'] ) );
		$width  = max( 240, min( 1200, (int) $atts['width'] ) );
		$height = max( 140, min( 800, (int) $atts['height'] ) );
		$now    = time();
		$cutoff = $now - ( $hours * 3600 );
		$samples = array();
		$unit   = '';
		$default_title = '';
		$history_error = '';

		$source = sanitize_key( (string) $atts['source'] );
		if ( '' === $source ) {
			$source = 'local';
		}
		if ( in_array( $source, array( 'api', 'history', 'cloud' ), true ) ) {
			$source = 'ecowitt';
		}
		if ( ! in_array( $source, array( 'local', 'ecowitt' ), true ) ) {
			return self::render_unknown( __( 'Trend chart unavailable; unknown source. Use local or ecowitt.', 'ecowitt-weather' ) );
		}
		$use_ecowitt = 'ecowitt' === $source;

		if ( 'pressure' === $metric || 'pressure_drop' === $metric ) {
			$metric = 'pressure';
			$unit   = 'hPa';
			$default_title = __( 'Pressure trend', 'ecowitt-weather' );
			if ( $use_ecowitt ) {
				$history_result = self::ecowitt_trend_samples( $metric, $hours, $now, $atts, $cutoff );
				$samples = $history_result['samples'];
				$history_error = $history_result['error'];
			} else {
				$history = self::pressure_history();
				foreach ( $history as $sample ) {
					if ( ! is_array( $sample ) || ! isset( $sample['timestamp'], $sample['pressure_hpa'] ) || ! is_numeric( $sample['pressure_hpa'] ) ) {
						continue;
					}
					$timestamp = (int) $sample['timestamp'];
					$value = (float) $sample['pressure_hpa'];
					if ( $timestamp < $cutoff || $timestamp > $now || ! self::is_finite( $value ) ) {
						continue;
					}
					$samples[] = array( $timestamp, $value );
				}
			}
		} elseif ( 'indoor_humidity' === $metric || 'mould' === $metric || 'mold' === $metric || 'humidity' === $metric ) {
			$metric = 'indoor_humidity';
			$unit   = '%';
			$default_title = __( 'Indoor humidity trend', 'ecowitt-weather' );
			if ( $use_ecowitt ) {
				$history_result = self::ecowitt_trend_samples( $metric, $hours, $now, $atts, $cutoff );
				$samples = $history_result['samples'];
				$history_error = $history_result['error'];
			} else {
				$history = function_exists( 'get_option' ) ? get_option( self::HUMIDITY_OPTION, array() ) : array();
				if ( ! is_array( $history ) ) {
					$history = array();
				}
				foreach ( $history as $sample ) {
					if ( ! is_array( $sample ) || ! isset( $sample['timestamp'], $sample['humidity'] ) || ! is_numeric( $sample['humidity'] ) ) {
						continue;
					}
					$timestamp = (int) $sample['timestamp'];
					$value = (float) $sample['humidity'];
					if ( $timestamp < $cutoff || $timestamp > $now || ! self::is_finite( $value ) ) {
						continue;
					}
					$samples[] = array( $timestamp, $value );
				}
			}
		} elseif ( 'lightning' === $metric || 'lightning_count' === $metric || 'lightning_activity' === $metric ) {
			$metric = 'lightning_activity';
			$unit   = __( 'strikes', 'ecowitt-weather' );
			$default_title = __( 'Observed lightning activity', 'ecowitt-weather' );
			if ( $use_ecowitt ) {
				$history_result = self::ecowitt_trend_samples( $metric, $hours, $now, $atts, $cutoff );
				$samples = $history_result['samples'];
				$history_error = $history_result['error'];
			} else {
				$samples = self::lightning_activity_series( self::lightning_events(), $hours, $now );
			}
		} elseif ( 'lightning_distance' === $metric || 'lightning_distance_km' === $metric ) {
			$metric = 'lightning_distance';
			$unit   = 'km';
			$default_title = __( 'Lightning distance trend', 'ecowitt-weather' );
			if ( $use_ecowitt ) {
				$history_result = self::ecowitt_trend_samples( $metric, $hours, $now, $atts, $cutoff );
				$samples = $history_result['samples'];
				$history_error = $history_result['error'];
			} else {
				$events = self::lightning_events();
				foreach ( $events as $event ) {
					if ( ! is_array( $event ) || ! isset( $event['timestamp'], $event['distance_km'] ) || ! is_numeric( $event['distance_km'] ) ) {
						continue;
					}
					$timestamp = (int) $event['timestamp'];
					$value = (float) $event['distance_km'];
					if ( $timestamp < $cutoff || $timestamp > $now || ! self::is_finite( $value ) || $value < 0 ) {
						continue;
					}
					$samples[] = array( $timestamp, $value );
				}
			}
		} else {
			return self::render_unknown( __( 'Trend chart unavailable; unknown metric. Use pressure, indoor_humidity, lightning, or lightning_distance.', 'ecowitt-weather' ) );
		}

		// Keep only real, finite readings inside the requested trailing window.
		$clean_samples = array();
		foreach ( $samples as $sample ) {
			if ( ! is_array( $sample ) || ! isset( $sample[0], $sample[1] ) || ! is_numeric( $sample[1] ) ) {
				continue;
			}
			$timestamp = (int) $sample[0];
			$value     = (float) $sample[1];
			if ( $timestamp < $cutoff || $timestamp > $now || ! self::is_finite( $value ) ) {
				continue;
			}
			$clean_samples[] = array( $timestamp, $value );
		}
		$samples = $clean_samples;

		$title = '' !== trim( (string) $atts['title'] ) ? (string) $atts['title'] : $default_title;
		self::enqueue_trend_chart_assets();
		if ( empty( $samples ) ) {
			$message = '' !== trim( (string) $atts['unknown'] )
				? (string) $atts['unknown']
				: sprintf( __( 'Not enough recorded %s readings for a %d-hour trend chart.', 'ecowitt-weather' ), $metric, $hours );
			if ( '' === trim( (string) $atts['unknown'] ) && '' !== trim( (string) $history_error ) ) {
				$message = (string) $history_error;
			}
			return self::render_unknown( $message );
		}

		$classes = array( 'ecowitt-weather', 'ecowitt-trend-chart', 'ecowitt-trend-chart-' . $metric );
		if ( '' !== trim( (string) $atts['class'] ) ) {
			$classes[] = sanitize_html_class( (string) $atts['class'] );
		}

		return self::svg_trend_chart( $samples, $title, $unit, $width, $height, implode( ' ', array_map( 'sanitize_html_class', $classes ) ), $hours );
	}


	/**
	 * Retrieve + normalise Ecowitt history for one trend-chart metric.
	 *
	 * @param string $metric Normalised metric.
	 * @param int    $hours  Requested hours.
	 * @param int    $now    Current Unix timestamp.
	 * @param array  $atts   Shortcode attributes.
	 * @param int    $cutoff Earliest output timestamp.
	 * @return array `samples`, `error`.
	 */
	private static function ecowitt_trend_samples( $metric, $hours, $now, array $atts, $cutoff ) {
		if ( ! class_exists( 'Ecowitt_Weather_API' ) ) {
			return array( 'samples' => array(), 'error' => __( 'Ecowitt history unavailable; Ecowitt Weather API class is not loaded.', 'ecowitt-weather' ) );
		}

		$lightning = in_array( $metric, array( 'lightning_activity', 'lightning_distance' ), true );
		if ( 'pressure' === $metric ) {
			$call_back = 'pressure';
		} elseif ( 'indoor_humidity' === $metric ) {
			$call_back = 'indoor.humidity';
		} else {
			$call_back = 'lightning';
		}
		if ( isset( $atts['call_back'] ) && '' !== trim( (string) $atts['call_back'] ) ) {
			$call_back = trim( (string) $atts['call_back'] );
		}

		$query_start = $cutoff;
		if ( $lightning ) {
			// Fetch one earlier reading, when available, to establish the count baseline at the window edge.
			$query_start = $cutoff - 300;
		}
		$query_end = $now;
		$cycle_type = isset( $atts['cycle_type'] ) && '' !== trim( (string) $atts['cycle_type'] ) ? trim( (string) $atts['cycle_type'] ) : 'auto';
		if ( '' === sanitize_key( $cycle_type ) ) {
			$cycle_type = 'auto';
		}

		$query = array(
			'start_date' => self::history_datetime( $query_start ),
			'end_date'   => self::history_datetime( $query_end ),
			'call_back'  => $call_back,
			'cycle_type' => $cycle_type,
		);
		if ( isset( $atts['pressure_unitid'] ) && '' !== (string) $atts['pressure_unitid'] ) {
			$query['pressure_unitid'] = (int) $atts['pressure_unitid'];
		}

		$result = Ecowitt_Weather_API::get_history( $query );
		if ( empty( $result['success'] ) ) {
			$api_error = '';
			if ( isset( $result['error'] ) && '' !== trim( (string) $result['error'] ) ) {
				$api_error = trim( (string) $result['error'] );
			} elseif ( isset( $result['msg'] ) && '' !== trim( (string) $result['msg'] ) ) {
				$api_error = trim( (string) $result['msg'] );
			}
			$message = __( 'Ecowitt history unavailable.', 'ecowitt-weather' );
			if ( '' !== $api_error ) {
				/* translators: %s: scrubbed Ecowitt API error. */
				$message = sprintf( __( 'Ecowitt history unavailable: %s', 'ecowitt-weather' ), $api_error );
			}
			return array( 'samples' => array(), 'error' => $message );
		}

		$data = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();
		if ( empty( $data ) ) {
			return array( 'samples' => array(), 'error' => '' );
		}

		if ( 'pressure' === $metric ) {
			$relative = Ecowitt_Weather_API::history_series_at( $data, 'pressure.relative', 'hPa', 'pressure' );
			$absolute = Ecowitt_Weather_API::history_series_at( $data, 'pressure.absolute', 'hPa', 'pressure' );
			$pressure_source = isset( $atts['pressure_source'] ) ? strtolower( trim( (string) $atts['pressure_source'] ) ) : 'auto';
			$pressure_source = str_replace( array( 'pressure.', 'pressure_' ), '', $pressure_source );
			if ( in_array( $pressure_source, array( 'relative', 'rel', 'pressure.relative' ), true ) ) {
				$samples = $relative;
			} elseif ( in_array( $pressure_source, array( 'absolute', 'abs', 'pressure.absolute' ), true ) ) {
				$samples = $absolute;
			} elseif ( ! empty( $relative ) ) {
				$samples = $relative;
			} else {
				$samples = $absolute;
			}
			return array( 'samples' => $samples, 'error' => '' );
		}

		if ( 'indoor_humidity' === $metric ) {
			$raw_samples = Ecowitt_Weather_API::history_series_at( $data, 'indoor.humidity' );
			$samples = array();
			foreach ( $raw_samples as $sample ) {
				$value = (float) $sample[1];
				if ( $value < 0.0 || $value > 100.0 ) {
					continue;
				}
				$samples[] = array( (int) $sample[0], $value );
			}
			return array( 'samples' => $samples, 'error' => '' );
		}

		$raw_counts = Ecowitt_Weather_API::history_series_at( $data, 'lightning.count' );
		$counts = array();
		foreach ( $raw_counts as $sample ) {
			$value = (float) $sample[1];
			if ( $value < 0.0 || floor( $value ) !== $value ) {
				continue;
			}
			$counts[] = array( (int) $sample[0], $value );
		}

		if ( empty( $counts ) ) {
			return array( 'samples' => array(), 'error' => '' );
		}

		$raw_distances = Ecowitt_Weather_API::history_series_at( $data, 'lightning.distance', 'km', 'distance' );
		$distances = array();
		foreach ( $raw_distances as $sample ) {
			$value = (float) $sample[1];
			if ( $value < 0.0 ) {
				continue;
			}
			$distances[ (string) (int) $sample[0] ] = $value;
		}

		$events = self::derive_lightning_events( $counts, $distances );
		if ( 'lightning_distance' === $metric ) {
			$samples = array();
			foreach ( $events as $event ) {
				if ( ! isset( $event['distance_km'] ) || ! is_numeric( $event['distance_km'] ) ) {
					continue;
				}
				$samples[] = array( (int) $event['timestamp'], (float) $event['distance_km'] );
			}
		} else {
			$samples = self::lightning_activity_series( $events, $hours, $now );
		}

		return array( 'samples' => $samples, 'error' => '' );
	}

	/**
	 * Derive observed strike increases from Ecowitt's running daily count.
	 * Reset/drop, unchanged, unknown, and invalid readings are not negative strikes.
	 *
	 * @param array[] $counts    `[ timestamp, count ]`, sorted or unsorted.
	 * @param array   $distances timestamp-string keyed readable distances in km.
	 * @return array[] Observed events; `count_delta`, optional `distance_km`.
	 */
	private static function derive_lightning_events( array $counts, array $distances = array() ) {
		usort(
			$counts,
			function ( $a, $b ) {
				if ( $a[0] === $b[0] ) {
					return 0;
				}
				return $a[0] < $b[0] ? -1 : 1;
			}
		);

		$events = array();
		$previous_count = null;
		foreach ( $counts as $sample ) {
			if ( ! is_array( $sample ) || ! isset( $sample[0], $sample[1] ) || ! is_numeric( $sample[1] ) ) {
				continue;
			}
			$timestamp = (int) $sample[0];
			$current_count = (float) $sample[1];
			if ( $current_count < 0.0 || floor( $current_count ) !== $current_count ) {
				continue;
			}

			if ( null !== $previous_count ) {
				if ( $current_count > $previous_count ) {
					$distance_km = null;
					if ( isset( $distances[ (string) $timestamp ] ) && is_numeric( $distances[ (string) $timestamp ] ) ) {
						$distance_km = (float) $distances[ (string) $timestamp ];
					}
					$events[] = array(
						'timestamp'   => $timestamp,
						'count_delta' => $current_count - $previous_count,
						'count'       => $current_count,
						'distance_km' => $distance_km,
					);
				}
				// Count reset/rollover, unchanged count, or lower count: no new inference.
			}
			$previous_count = $current_count;
		}
		return $events;
	}

	/**
	 * WordPress-local `Y-m-d H:i:s` for Ecowitt history requests.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	private static function history_datetime( $timestamp ) {
		$timestamp = (int) $timestamp;
		if ( function_exists( 'wp_date' ) ) {
			return (string) wp_date( 'Y-m-d H:i:s', $timestamp );
		}
		return date( 'Y-m-d H:i:s', $timestamp ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
	}

	/**
	 * `[ecowitt_pressure_chart]`.
	 */
	public static function render_pressure_chart( $atts = array() ) {
		$atts = is_array( $atts ) ? $atts : array();
		$atts['metric'] = 'pressure';
		if ( empty( $atts['title'] ) ) {
			$atts['title'] = __( 'Pressure trend', 'ecowitt-weather' );
		}
		return self::render_trend_chart( $atts );
	}

	/**
	 * `[ecowitt_lightning_chart]`.
	 */
	public static function render_lightning_chart( $atts = array() ) {
		$atts = is_array( $atts ) ? $atts : array();
		$atts['metric'] = 'lightning';
		if ( empty( $atts['title'] ) ) {
			$atts['title'] = __( 'Observed lightning activity', 'ecowitt-weather' );
		}
		return self::render_trend_chart( $atts );
	}

	/**
	 * `[ecowitt_lightning_distance_chart]`.
	 */
	public static function render_lightning_distance_chart( $atts = array() ) {
		$atts = is_array( $atts ) ? $atts : array();
		$atts['metric'] = 'lightning_distance';
		if ( empty( $atts['title'] ) ) {
			$atts['title'] = __( 'Lightning distance trend', 'ecowitt-weather' );
		}
		return self::render_trend_chart( $atts );
	}

	/**
	 * `[ecowitt_indoor_humidity_chart]`.
	 */
	public static function render_indoor_humidity_chart( $atts = array() ) {
		$atts = is_array( $atts ) ? $atts : array();
		$atts['metric'] = 'indoor_humidity';
		if ( empty( $atts['title'] ) ) {
			$atts['title'] = __( 'Indoor humidity trend', 'ecowitt-weather' );
		}
		return self::render_trend_chart( $atts );
	}

	/**
	 * Retained lightning events.
	 *
	 * @return array
	 */
	private static function lightning_events() {
		if ( ! function_exists( 'get_option' ) || ! class_exists( 'Ecowitt_Weather_Alerts' ) ) {
			return array();
		}
		$state = get_option( Ecowitt_Weather_Alerts::STATE_OPTION, array() );
		if ( ! is_array( $state ) || empty( $state['lightning_events'] ) || ! is_array( $state['lightning_events'] ) ) {
			return array();
		}
		return $state['lightning_events'];
	}

	/**
	 * Hourly observed lightning activity series. `count_delta`, when available, counts reported strikes; otherwise one observed event per count increase.
	 *
	 * @param array $events Events.
	 * @param int   $hours Hours.
	 * @param int   $now Timestamp.
	 * @return array
	 */
	public static function lightning_activity_series( array $events, $hours, $now = null ) {
		$hours = max( 1, min( 720, (int) $hours ) );
		$now   = null === $now ? time() : (int) $now;
		$bucket_count = $hours;
		$cutoff = $now - ( $hours * 3600 );

		// Build hourly buckets across the requested trailing window.
		$bucket_start = $cutoff;
		$buckets = array();
		for ( $i = 0; $i < $bucket_count; $i++ ) {
			$buckets[ (string) ( $bucket_start + ( $i * 3600 ) ) ] = 0.0;
		}

		foreach ( $events as $event ) {
			if ( ! is_array( $event ) || ! isset( $event['timestamp'] ) ) {
				continue;
			}
			$timestamp = (int) $event['timestamp'];
			if ( $timestamp < $cutoff || $timestamp > $now ) {
				continue;
			}
			$index = (int) floor( ( $timestamp - $cutoff ) / 3600 );
			if ( $index < 0 || $index >= $bucket_count ) {
				continue;
			}
			$key = (string) ( $cutoff + ( $index * 3600 ) );
			$amount = 1.0;
			if ( isset( $event['count_delta'] ) && is_numeric( $event['count_delta'] ) && (float) $event['count_delta'] > 0 ) {
				$amount = (float) $event['count_delta'];
			}
			$buckets[ $key ] += $amount;
		}

		$series = array();
		foreach ( $buckets as $timestamp => $value ) {
			$series[] = array( (int) $timestamp, (float) $value );
		}
		return $series;
	}

	/**
	 * Enqueue optional uPlot adapter + uPlot itself when bundled/registered; SVG remains fallback.
	 */
	public static function enqueue_trend_chart_assets() {
		if ( ! function_exists( 'wp_enqueue_script' ) ) {
			return;
		}

		$plugin_file = defined( 'ECOWITT_WEATHER_FILE' ) ? ECOWITT_WEATHER_FILE : dirname( __DIR__ ) . '/ecowitt-weather.php';
		$plugin_path = function_exists( 'plugin_dir_path' ) ? plugin_dir_path( $plugin_file ) : dirname( __DIR__ ) . '/';
		$plugin_url  = function_exists( 'plugins_url' ) ? plugins_url( 'assets/', $plugin_file ) : '';
		$version     = defined( 'ECOWITT_WEATHER_VERSION' ) ? ECOWITT_WEATHER_VERSION : '1.0.0';

		$uplot_registered = false;
		if ( function_exists( 'wp_script_is' ) ) {
			$uplot_registered = wp_script_is( 'uplot', 'registered' ) || wp_script_is( 'uPlot', 'registered' ) || wp_script_is( 'uplot', 'enqueued' ) || wp_script_is( 'uPlot', 'enqueued' );
		}

		if ( $uplot_registered ) {
			if ( wp_script_is( 'uplot', 'registered' ) ) {
				wp_enqueue_script( 'uplot' );
			} elseif ( wp_script_is( 'uPlot', 'registered' ) ) {
				wp_enqueue_script( 'uPlot' );
			}
		} else {
			$script_candidates = array(
				'vendor/uPlot/dist/uPlot.iife.min.js',
				'vendor/uplot/dist/uPlot.iife.min.js',
				'vendor/uPlot/dist/uPlot.min.js',
				'vendor/uPlot/dist/uPlot.iife.js',
				'vendor/uplot/dist/uPlot.min.js',
				'js/uPlot.iife.min.js',
				'js/uPlot.min.js',
			);
			$script_relative = '';
			foreach ( $script_candidates as $candidate ) {
				if ( is_readable( $plugin_path . 'assets/' . $candidate ) ) {
					$script_relative = $candidate;
					break;
				}
			}

			if ( '' !== $script_relative && '' !== $plugin_url ) {
				wp_enqueue_script( 'uplot', $plugin_url . $script_relative, array(), '1.6.32', true );
				$uplot_registered = true;

				$style_candidates = array(
					'vendor/uPlot/dist/uPlot.min.css',
					'vendor/uplot/dist/uPlot.min.css',
					'vendor/uPlot/dist/uPlot.css',
					'vendor/uplot/dist/uPlot.css',
					'js/uPlot.min.css',
				);
				if ( function_exists( 'wp_enqueue_style' ) ) {
					foreach ( $style_candidates as $style_candidate ) {
						if ( ! is_readable( $plugin_path . 'assets/' . $style_candidate ) ) {
							continue;
						}
						wp_enqueue_style( 'uplot-css', $plugin_url . $style_candidate, array(), '1.6.32' );
						break;
					}
				}
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$uplot_registered = (bool) apply_filters( 'ecowitt_weather_uplot_available', $uplot_registered );
		}

		// Enqueue CSS registered by a separate uPlot plugin when available.
		if ( $uplot_registered && function_exists( 'wp_style_is' ) && function_exists( 'wp_enqueue_style' ) ) {
			if ( wp_style_is( 'uplot-css', 'registered' ) ) {
				wp_enqueue_style( 'uplot-css' );
			} elseif ( wp_style_is( 'uPlot-css', 'registered' ) ) {
				wp_enqueue_style( 'uPlot-css' );
			} elseif ( wp_style_is( 'uplot', 'registered' ) ) {
				wp_enqueue_style( 'uplot' );
			}
		}

		$adapter = $plugin_path . 'assets/js/ecowitt-uplot.js';
		if ( is_readable( $adapter ) && '' !== $plugin_url ) {
			$dependencies = $uplot_registered ? array( 'uplot' ) : array();
			// Another plugin may register `uPlot` instead of `uplot`.
			if ( $uplot_registered && function_exists( 'wp_script_is' ) && ! wp_script_is( 'uplot', 'registered' ) && ! wp_script_is( 'uplot', 'enqueued' ) ) {
				if ( wp_script_is( 'uPlot', 'registered' ) || wp_script_is( 'uPlot', 'enqueued' ) ) {
					$dependencies = array( 'uPlot' );
				}
			}
			wp_enqueue_script( 'ecowitt-weather-uplot', $plugin_url . 'js/ecowitt-uplot.js', $dependencies, $version, true );
		}
	}

	/**
	 * Build simple accessible SVG line chart.
	 *
	 * @param array  $samples timestamp/value samples.
	 * @param string $title Chart title.
	 * @param string $unit Unit label.
	 * @param int    $width Width.
	 * @param int    $height Height.
	 * @param string $class Classes.
	 * @param int    $hours Window hours.
	 * @return string
	 */
	private static function svg_trend_chart( array $samples, $title, $unit, $width, $height, $class = '', $hours = 24 ) {
		usort(
			$samples,
			function ( $a, $b ) {
				return (int) $a[0] - (int) $b[0];
			}
		);

		$clean = array();
		foreach ( $samples as $sample ) {
			if ( ! isset( $sample[0], $sample[1] ) || ! is_numeric( $sample[1] ) || ! self::is_finite( (float) $sample[1] ) ) {
				continue;
			}
			$clean[] = array( (int) $sample[0], (float) $sample[1] );
		}
		if ( empty( $clean ) ) {
			return self::render_unknown( __( 'No usable trend data.', 'ecowitt-weather' ) );
		}

		$values = array();
		$timestamps = array();
		foreach ( $clean as $sample ) {
			$timestamps[] = $sample[0];
			$values[] = $sample[1];
		}
		$min_value = min( $values );
		$max_value = max( $values );
		if ( $min_value === $max_value ) {
			$padding = max( 0.5, abs( $min_value ) * 0.05 );
			$min_value -= $padding;
			$max_value += $padding;
		}
		// Small numeric headroom; keep zero baselines for non-negative data when close.
		$value_span = $max_value - $min_value;
		if ( $value_span <= 0 ) {
			$value_span = 1.0;
		}

		$min_time = min( $timestamps );
		$max_time = max( $timestamps );
		if ( $min_time === $max_time ) {
			$min_time -= 3600;
			$max_time += 3600;
		}
		$time_span = max( 1, $max_time - $min_time );

		$left   = 52;
		$right  = 16;
		$top    = 30;
		$bottom = 34;
		$plot_w = max( 1, $width - $left - $right );
		$plot_h = max( 1, $height - $top - $bottom );

		$points = array();
		$point_circles = '';
		$count = count( $clean );
		foreach ( $clean as $i => $sample ) {
			$x = $left + ( ( $sample[0] - $min_time ) / $time_span ) * $plot_w;
			$y = $top + $plot_h - ( ( $sample[1] - $min_value ) / $value_span ) * $plot_h;
			$x = max( $left, min( $left + $plot_w, $x ) );
			$y = max( $top, min( $top + $plot_h, $y ) );
			$points[] = self::format_number( $x, 2 ) . ',' . self::format_number( $y, 2 );
			// Avoid clutter on dense series; circles only for small series.
			if ( $count <= 60 ) {
				$point_circles .= '<circle cx="' . esc_attr( self::format_number( $x, 2 ) ) . '" cy="' . esc_attr( self::format_number( $y, 2 ) ) . '" r="2.5" fill="#2563eb"><title>' . esc_html( self::format_local( $sample[0], 'Y-m-d H:i' ) . ': ' . self::format_number( $sample[1], 2 ) . ' ' . $unit ) . '</title></circle>';
			}
		}

		$title_id = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'ecowitt-trend-' ) : uniqid( 'ecowitt-trend-' );
		$svg_title = $title . ( '' !== $unit ? ' (' . $unit . ')' : '' );
		$first_label = self::format_local( $min_time, 'M j H:i' );
		$last_label  = self::format_local( $max_time, 'M j H:i' );
		$current   = self::format_number( $clean[ count( $clean ) - 1 ][1], 2 );
		$min_label = self::format_number( min( array_column( $clean, 1 ) ), 2 );
		$max_label = self::format_number( max( array_column( $clean, 1 ) ), 2 );
		$summary   = sprintf( __( '%1$s. %2$d readings over %3$d hours. Latest %4$s %5$s. Range %6$s to %7$s.', 'ecowitt-weather' ), $title, $count, (int) $hours, $current, $unit, $min_label, $max_label );

		$grid = '';
		$grid .= '<line x1="' . esc_attr( (string) $left ) . '" y1="' . esc_attr( (string) $top ) . '" x2="' . esc_attr( (string) $left ) . '" y2="' . esc_attr( (string) ( $top + $plot_h ) ) . '" stroke="#d1d5db"/>';
		$grid .= '<line x1="' . esc_attr( (string) $left ) . '" y1="' . esc_attr( (string) ( $top + $plot_h ) ) . '" x2="' . esc_attr( (string) ( $left + $plot_w ) ) . '" y2="' . esc_attr( (string) ( $top + $plot_h ) ) . '" stroke="#d1d5db"/>';
		$grid .= '<line x1="' . esc_attr( (string) $left ) . '" y1="' . esc_attr( (string) $top ) . '" x2="' . esc_attr( (string) ( $left + $plot_w ) ) . '" y2="' . esc_attr( (string) $top ) . '" stroke="#f3f4f6"/>';
		$grid .= '<text x="4" y="' . esc_attr( (string) ( $top + 4 ) ) . '" font-size="11" fill="#4b5563">' . esc_html( $max_label ) . '</text>';
		$grid .= '<text x="4" y="' . esc_attr( (string) ( $top + $plot_h ) ) . '" font-size="11" fill="#4b5563">' . esc_html( $min_label ) . '</text>';

		$uplot_payload = array(
			'title'  => $title,
			'unit'   => $unit,
			'width'  => $width,
			'height' => $height,
			'data'   => array( $timestamps, $values ),
		);
		$uplot_json    = function_exists( 'wp_json_encode' ) ? wp_json_encode( $uplot_payload ) : json_encode( $uplot_payload );
		$uplot_attr    = is_string( $uplot_json ) && '' !== $uplot_json ? ' data-ecowitt-uplot="' . esc_attr( $uplot_json ) . '"' : '';

		$html  = '<figure class="' . esc_attr( $class ) . '" style="margin:0;max-width:100%;">';
		$html .= '<div class="ecowitt-uplot-target ecowitt-trend-scroll"' . $uplot_attr . '>';
		$html .= '<svg viewBox="0 0 ' . esc_attr( (string) $width ) . ' ' . esc_attr( (string) $height ) . '" width="' . esc_attr( (string) $width ) . '" height="' . esc_attr( (string) $height ) . '" role="img" aria-labelledby="' . esc_attr( $title_id ) . '" style="max-width:100%;height:auto;background:#fff;">';
		$html .= '<title id="' . esc_attr( $title_id ) . '">' . esc_html( $summary ) . '</title>';
		$html .= '<desc>' . esc_html( sprintf( __( 'Time series chart. Earliest %s; latest %s.', 'ecowitt-weather' ), $first_label, $last_label ) ) . '</desc>';
		$html .= '<rect x="0" y="0" width="100%" height="100%" fill="#fff"/>';
		$html .= '<text x="' . esc_attr( (string) $left ) . '" y="18" font-size="14" font-weight="600" fill="#111827">' . esc_html( $title ) . '</text>';
		$html .= '<text x="' . esc_attr( (string) ( $width - $right ) ) . '" y="18" font-size="12" fill="#4b5563" text-anchor="end">' . esc_html( $unit ) . '</text>';
		$html .= $grid;
		$html .= '<polyline fill="none" stroke="#2563eb" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" points="' . esc_attr( implode( ' ', $points ) ) . '"/>';
		$html .= $point_circles;
		$html .= '<text x="' . esc_attr( (string) $left ) . '" y="' . esc_attr( (string) ( $height - 10 ) ) . '" font-size="11" fill="#4b5563">' . esc_html( $first_label ) . '</text>';
		$html .= '<text x="' . esc_attr( (string) ( $left + $plot_w ) ) . '" y="' . esc_attr( (string) ( $height - 10 ) ) . '" font-size="11" fill="#4b5563" text-anchor="end">' . esc_html( $last_label ) . '</text>';
		$html .= '</svg>';
		$html .= '</div>';
		$html .= '<figcaption class="ecowitt-trend-summary">' . esc_html( $summary ) . '</figcaption>';
		$html .= '</figure>';
		return $html;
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
