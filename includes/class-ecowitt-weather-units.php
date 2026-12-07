<?php
/**
 * Unit conversion for weather gauges.
 *
 * @package EcowittWeather
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts recognised Ecowitt sensor units for gauge output.
 */
class Ecowitt_Weather_Units {

	const IMPERIAL = 'imperial';
	const METRIC   = 'metric';
	const NAUTICAL = 'nautical';

	/**
	 * Supported unit systems.
	 *
	 * @return string[]
	 */
	public static function systems() {
		return array(
			self::IMPERIAL,
			self::METRIC,
			self::NAUTICAL,
		);
	}

	/**
	 * Normalise a unit-system name.
	 *
	 * @param mixed $system Requested system.
	 * @return string
	 */
	public static function normalize_system( $system ) {
		if ( ! is_scalar( $system ) ) {
			return self::IMPERIAL;
		}

		$system = strtolower( trim( (string) $system ) );
		if ( ! in_array( $system, self::systems(), true ) ) {
			return self::IMPERIAL;
		}

		return $system;
	}

	/**
	 * Currently selected unit system.
	 *
	 * @return string
	 */
	public static function current_system() {
		$system = self::IMPERIAL;

		if ( function_exists( 'get_option' ) && class_exists( 'Ecowitt_Weather_Plugin' ) ) {
			$option_name = Ecowitt_Weather_Plugin::OPTION_NAME;
			$saved       = get_option( $option_name, array() );
			if ( is_array( $saved ) && isset( $saved['unit_system'] ) ) {
				$system = $saved['unit_system'];
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$system = apply_filters( 'ecowitt_weather_unit_system', $system );
		}

		return self::normalize_system( $system );
	}

	/**
	 * Convert one numeric sensor to the requested unit system.
	 *
	 * Unknown units, non-numeric values, and quantities with no supported
	 * conversion are returned unchanged. Ecowitt's original `raw` member,
	 * timestamps, unit `time`, and all non-value metadata are left untouched.
	 *
	 * @param string $key    Dot-separated sensor key.
	 * @param array  $sensor Sensor record.
	 * @param string $system Unit system.
	 * @return array
	 */
	public static function convert_sensor( $key, array $sensor, $system = null ) {
		$system = null === $system ? self::current_system() : self::normalize_system( $system );

		if ( ! isset( $sensor['value'] ) || ! is_scalar( $sensor['value'] ) || ! is_numeric( $sensor['value'] ) ) {
			return $sensor;
		}

		$number = (float) $sensor['value'];
		if ( ! self::is_finite( $number ) ) {
			return $sensor;
		}

		$original_unit = isset( $sensor['unit'] ) && is_scalar( $sensor['unit'] ) ? (string) $sensor['unit'] : '';
		$quantity      = self::quantity( (string) $key, $original_unit );
		if ( '' === $quantity ) {
			return $sensor;
		}

		$target_unit = self::target_unit( $quantity, $system );
		if ( '' === $target_unit ) {
			return $sensor;
		}

		$converted = self::convert_value( $number, $original_unit, $target_unit, $quantity );
		if ( null === $converted || ! self::is_finite( $converted ) ) {
			return $sensor;
		}

		$sensor['value'] = $converted;
		$sensor['unit']  = $target_unit;
		return $sensor;
	}

	/**
	 * Convert one numeric sensor to an explicitly requested output unit.
	 *
	 * @param string $key         Dot-separated sensor key.
	 * @param array  $sensor      Sensor record.
	 * @param string $target_unit Requested output unit.
	 * @return array
	 */
	public static function convert_sensor_to_unit( $key, array $sensor, $target_unit ) {
		if ( ! is_scalar( $target_unit ) || '' === trim( (string) $target_unit ) ) {
			return $sensor;
		}
		if ( ! isset( $sensor['value'] ) || ! is_scalar( $sensor['value'] ) || ! is_numeric( $sensor['value'] ) ) {
			return $sensor;
		}

		$number = (float) $sensor['value'];
		if ( ! self::is_finite( $number ) ) {
			return $sensor;
		}

		$original_unit = isset( $sensor['unit'] ) && is_scalar( $sensor['unit'] ) ? (string) $sensor['unit'] : '';
		$quantity      = self::quantity( (string) $key, $original_unit );
		if ( '' === $quantity ) {
			return $sensor;
		}

		$target_unit = trim( (string) $target_unit );
		$converted   = self::convert_value( $number, $original_unit, $target_unit, $quantity );
		if ( null === $converted || ! self::is_finite( $converted ) ) {
			return $sensor;
		}

		$sensor['value'] = $converted;
		$sensor['unit']  = $target_unit;
		return $sensor;
	}

	/**
	 * Convert a numeric value between units for a known quantity.
	 *
	 * @param float  $value    Numeric value.
	 * @param string $from     Source unit.
	 * @param string $to       Target unit.
	 * @param string $quantity One of temperature, pressure, vpd, speed, rain, rain_rate, distance.
	 * @return float|null Converted value, or null when either unit is unsupported.
	 */
	public static function convert_value( $value, $from, $to, $quantity ) {
		if ( ! is_numeric( $value ) ) {
			return null;
		}

		$value    = (float) $value;
		$from_key = self::unit_key( $from );
		$to_key   = self::unit_key( $to );
		if ( ! self::is_finite( $value ) || '' === $from_key || '' === $to_key ) {
			return null;
		}

		if ( $from_key === $to_key ) {
			return $value;
		}

		switch ( $quantity ) {
			case 'temperature':
				return self::convert_temperature( $value, $from, $to );
			case 'pressure':
				return self::convert_pressure( $value, $from, $to );
			case 'vpd':
				return self::convert_vpd( $value, $from, $to );
			case 'speed':
				return self::convert_speed( $value, $from, $to );
			case 'rain':
				return self::convert_rain( $value, $from, $to );
			case 'rain_rate':
				return self::convert_rain_rate( $value, $from, $to );
			case 'distance':
				return self::convert_distance( $value, $from, $to );
		}

		return null;
	}

	/**
	 * Target output unit for a quantity and profile.
	 *
	 * @param string $quantity Quantity key.
	 * @param string $system   Unit system.
	 * @return string
	 */
	private static function target_unit( $quantity, $system ) {
		$system = self::normalize_system( $system );

		$profiles = array(
			self::IMPERIAL => array(
				'temperature' => '°F',
				'pressure'    => 'inHg',
				'vpd'         => 'inHg',
				'speed'       => 'mph',
				'rain'        => 'in',
				'rain_rate'   => 'in/hr',
				'distance'    => 'mi',
			),
			self::METRIC   => array(
				'temperature' => '°C',
				'pressure'    => 'hPa',
				'vpd'         => 'kPa',
				'speed'       => 'km/h',
				'rain'        => 'mm',
				'rain_rate'   => 'mm/h',
				'distance'    => 'km',
			),
			self::NAUTICAL => array(
				'temperature' => '°C',
				'pressure'    => 'hPa',
				'vpd'         => 'kPa',
				'speed'       => 'kn',
				'rain'        => 'mm',
				'rain_rate'   => 'mm/h',
				'distance'    => 'nmi',
			),
		);

		return isset( $profiles[ $system ][ $quantity ] ) ? $profiles[ $system ][ $quantity ] : '';
	}

	/**
	 * Identify a convertible quantity from sensor key and source unit.
	 *
	 * @param string $key  Dot-separated sensor key.
	 * @param string $unit Source unit.
	 * @return string
	 */
	private static function quantity( $key, $unit ) {
		$key_lc = strtolower( trim( (string) $key ) );

		if ( self::key_contains( $key_lc, 'vpd' ) ) {
			if ( self::is_vpd_unit( $unit ) || self::is_pressure_unit( $unit ) ) {
				return 'vpd';
			}
		}

		if ( self::is_temperature_unit( $unit ) ) {
			return 'temperature';
		}
		if ( self::is_speed_unit( $unit ) ) {
			return 'speed';
		}
		if ( self::is_rain_rate_unit( $unit ) ) {
			return 'rain_rate';
		}
		if ( self::is_pressure_unit( $unit ) ) {
			return 'pressure';
		}

		$key_is_distance = self::key_is_distance( $key_lc );
		if ( $key_is_distance && self::is_length_unit( $unit ) ) {
			return 'distance';
		}

		if ( self::key_is_rain( $key_lc ) && ! self::key_is_rain_rate( $key_lc ) && self::is_rain_accumulation_unit( $unit ) ) {
			return 'rain';
		}

		if ( self::is_distance_unit( $unit ) ) {
			return 'distance';
		}

		// Unknown or source-specific numeric sensors must remain untouched.
		return '';
	}

	/**
	 * Whether key names distance/depth output.
	 *
	 * @param string $key_lc Lowercase key.
	 * @return bool
	 */
	private static function key_is_distance( $key_lc ) {
		$needles = array(
			'distance',
			'depth',
			'air_ch',
			'depth_ch',
			'ch_lds',
			'position',
			'flowmeter',
			'lightning.distance',
		);
		foreach ( $needles as $needle ) {
			if ( self::key_contains( $key_lc, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether key names rainfall output.
	 *
	 * @param string $key_lc Lowercase key.
	 * @return bool
	 */
	private static function key_is_rain( $key_lc ) {
		return self::key_contains( $key_lc, 'rain' )
			|| self::key_contains( $key_lc, 'rainfall' )
			|| self::key_contains( $key_lc, 'precip' );
	}

	/**
	 * Whether key names a rain rate.
	 *
	 * @param string $key_lc Lowercase key.
	 * @return bool
	 */
	private static function key_is_rain_rate( $key_lc ) {
		return self::key_contains( $key_lc, 'rain_rate' )
			|| self::key_contains( $key_lc, 'rain rate' )
			|| self::key_contains( $key_lc, 'precip_rate' );
	}

	/**
	 * Convert temperature.
	 *
	 * @param float  $value Numeric value.
	 * @param string $from  Source unit.
	 * @param string $to    Target unit.
	 * @return float|null
	 */
	private static function convert_temperature( $value, $from, $to ) {
		if ( self::is_celsius( $from ) ) {
			$celsius = $value;
		} elseif ( self::is_fahrenheit( $from ) ) {
			$celsius = ( $value - 32.0 ) * 5.0 / 9.0;
		} elseif ( self::is_kelvin( $from ) ) {
			$celsius = $value - 273.15;
		} else {
			return null;
		}

		if ( self::is_celsius( $to ) ) {
			return $celsius;
		}
		if ( self::is_fahrenheit( $to ) ) {
			return ( $celsius * 9.0 / 5.0 ) + 32.0;
		}
		if ( self::is_kelvin( $to ) ) {
			return $celsius + 273.15;
		}

		return null;
	}

	/**
	 * Convert pressure, canonicalised through hPa.
	 *
	 * @param float  $value Numeric value.
	 * @param string $from  Source unit.
	 * @param string $to    Target unit.
	 * @return float|null
	 */
	private static function convert_pressure( $value, $from, $to ) {
		$hpa = self::pressure_to_hpa( $value, $from );
		if ( null === $hpa ) {
			return null;
		}
		return self::pressure_from_hpa( $hpa, $to );
	}

	/**
	 * Convert source pressure to hPa.
	 *
	 * @param float  $value Numeric value.
	 * @param string $unit  Source unit.
	 * @return float|null
	 */
	private static function pressure_to_hpa( $value, $unit ) {
		$u = self::unit_key( $unit );

		if ( self::is_hpa( $unit ) ) {
			return $value;
		}
		if ( 'kpa' === $u ) {
			return $value * 10.0;
		}
		if ( 'pa' === $u ) {
			return $value / 100.0;
		}
		if ( self::is_inhg( $unit ) ) {
			return $value * 33.8638866667;
		}
		if ( self::is_mmhg( $unit ) ) {
			return $value * 1.33322387415;
		}
		if ( 'bar' === $u ) {
			return $value * 1000.0;
		}
		if ( 'psi' === $u || 'lb/in2' === $u || 'lb/in²' === $u ) {
			return $value * 68.9475729317;
		}

		return null;
	}

	/**
	 * Convert hPa to target pressure unit.
	 *
	 * @param float  $hpa  Pressure in hPa.
	 * @param string $unit Target unit.
	 * @return float|null
	 */
	private static function pressure_from_hpa( $hpa, $unit ) {
		$u = self::unit_key( $unit );

		if ( self::is_hpa( $unit ) ) {
			return $hpa;
		}
		if ( 'kpa' === $u ) {
			return $hpa / 10.0;
		}
		if ( 'pa' === $u ) {
			return $hpa * 100.0;
		}
		if ( self::is_inhg( $unit ) ) {
			return $hpa / 33.8638866667;
		}
		if ( self::is_mmhg( $unit ) ) {
			return $hpa / 1.33322387415;
		}
		if ( 'bar' === $u ) {
			return $hpa / 1000.0;
		}
		if ( 'psi' === $u || 'lb/in2' === $u || 'lb/in²' === $u ) {
			return $hpa / 68.9475729317;
		}

		return null;
	}

	/**
	 * Convert vapour-pressure deficit, canonicalised through kPa.
	 *
	 * @param float  $value Numeric value.
	 * @param string $from  Source unit.
	 * @param string $to    Target unit.
	 * @return float|null
	 */
	private static function convert_vpd( $value, $from, $to ) {
		$kpa = self::vpd_to_kpa( $value, $from );
		if ( null === $kpa ) {
			return null;
		}
		return self::vpd_from_kpa( $kpa, $to );
	}

	/**
	 * Convert source VPD to kPa.
	 *
	 * @param float  $value Numeric value.
	 * @param string $unit  Source unit.
	 * @return float|null
	 */
	private static function vpd_to_kpa( $value, $unit ) {
		$u = self::unit_key( $unit );
		if ( 'kpa' === $u ) {
			return $value;
		}
		if ( self::is_hpa( $unit ) ) {
			return $value / 10.0;
		}
		if ( 'pa' === $u ) {
			return $value / 1000.0;
		}
		if ( self::is_inhg( $unit ) ) {
			return $value * 3.38638866667;
		}
		if ( self::is_mmhg( $unit ) ) {
			return $value * 0.133322387415;
		}
		return null;
	}

	/**
	 * Convert kPa VPD to target unit.
	 *
	 * @param float  $kpa  VPD in kPa.
	 * @param string $unit Target unit.
	 * @return float|null
	 */
	private static function vpd_from_kpa( $kpa, $unit ) {
		$u = self::unit_key( $unit );
		if ( 'kpa' === $u ) {
			return $kpa;
		}
		if ( self::is_hpa( $unit ) ) {
			return $kpa * 10.0;
		}
		if ( 'pa' === $u ) {
			return $kpa * 1000.0;
		}
		if ( self::is_inhg( $unit ) ) {
			return $kpa / 3.38638866667;
		}
		if ( self::is_mmhg( $unit ) ) {
			return $kpa / 0.133322387415;
		}
		return null;
	}

	/**
	 * Convert speed, canonicalised through m/s.
	 *
	 * @param float  $value Numeric value.
	 * @param string $from  Source unit.
	 * @param string $to    Target unit.
	 * @return float|null
	 */
	private static function convert_speed( $value, $from, $to ) {
		$mps = self::speed_to_mps( $value, $from );
		if ( null === $mps ) {
			return null;
		}
		return self::speed_from_mps( $mps, $to );
	}

	/**
	 * Convert source speed to m/s.
	 *
	 * @param float  $value Numeric value.
	 * @param string $unit  Source unit.
	 * @return float|null
	 */
	private static function speed_to_mps( $value, $unit ) {
		$u = self::unit_key( $unit );
		$u = str_replace( ' ', '', $u );

		if ( 'm/s' === $u || 'ms-1' === $u || 'msec' === $u ) {
			return $value;
		}
		if ( 'mph' === $u || 'mi/h' === $u || 'mi/hr' === $u || 'mile/h' === $u || 'mile/hr' === $u || 'miles/h' === $u || 'miles/hr' === $u || 'milesperhour' === $u || 'mileperhour' === $u ) {
			return $value * 0.44704;
		}
		if ( 'km/h' === $u || 'kmh' === $u || 'kph' === $u || 'km/hr' === $u || 'km/hour' === $u || 'kmph' === $u || 'kmperhour' === $u || 'kmperhr' === $u ) {
			return $value / 3.6;
		}
		if ( 'kn' === $u || 'kt' === $u || 'kts' === $u || 'knot' === $u || 'knots' === $u || 'nmi/h' === $u || 'nmi/hr' === $u ) {
			return $value * 0.5144444444;
		}
		if ( 'ft/s' === $u || 'fps' === $u || 'ft/sec' === $u ) {
			return $value * 0.3048;
		}
		if ( 'fpm' === $u || 'ft/min' === $u ) {
			return $value * 0.00508;
		}

		return null;
	}

	/**
	 * Convert m/s speed to target unit.
	 *
	 * @param float  $mps  Speed in m/s.
	 * @param string $unit Target unit.
	 * @return float|null
	 */
	private static function speed_from_mps( $mps, $unit ) {
		$u = self::unit_key( $unit );
		$u = str_replace( ' ', '', $u );

		if ( 'm/s' === $u || 'ms-1' === $u || 'msec' === $u ) {
			return $mps;
		}
		if ( 'mph' === $u || 'mi/h' === $u || 'mi/hr' === $u || 'mile/h' === $u || 'mile/hr' === $u || 'miles/h' === $u || 'miles/hr' === $u ) {
			return $mps / 0.44704;
		}
		if ( 'km/h' === $u || 'kmh' === $u || 'kph' === $u || 'km/hr' === $u || 'km/hour' === $u || 'kmph' === $u ) {
			return $mps * 3.6;
		}
		if ( 'kn' === $u || 'kt' === $u || 'kts' === $u || 'knot' === $u || 'knots' === $u || 'nmi/h' === $u || 'nmi/hr' === $u ) {
			return $mps / 0.5144444444;
		}
		if ( 'ft/s' === $u || 'fps' === $u || 'ft/sec' === $u ) {
			return $mps / 0.3048;
		}
		if ( 'fpm' === $u || 'ft/min' === $u ) {
			return $mps / 0.00508;
		}

		return null;
	}

	/**
	 * Convert rain accumulation, canonicalised through mm.
	 *
	 * @param float  $value Numeric value.
	 * @param string $from  Source unit.
	 * @param string $to    Target unit.
	 * @return float|null
	 */
	private static function convert_rain( $value, $from, $to ) {
		$mm = self::rain_to_mm( $value, $from );
		if ( null === $mm ) {
			return null;
		}
		return self::rain_from_mm( $mm, $to );
	}

	/**
	 * Convert source rain accumulation to mm.
	 *
	 * @param float  $value Numeric value.
	 * @param string $unit  Source unit.
	 * @return float|null
	 */
	private static function rain_to_mm( $value, $unit ) {
		$u = self::unit_key( $unit );
		if ( 'mm' === $u || 'millimeter' === $u || 'millimetre' === $u ) {
			return $value;
		}
		if ( self::is_inch( $unit ) ) {
			return $value * 25.4;
		}
		if ( 'cm' === $u ) {
			return $value * 10.0;
		}
		if ( 'm' === $u || 'meter' === $u || 'metre' === $u || 'meters' === $u || 'metres' === $u ) {
			return $value * 1000.0;
		}
		return null;
	}

	/**
	 * Convert mm accumulation to target unit.
	 *
	 * @param float  $mm   Value in mm.
	 * @param string $unit Target unit.
	 * @return float|null
	 */
	private static function rain_from_mm( $mm, $unit ) {
		$u = self::unit_key( $unit );
		if ( 'mm' === $u || 'millimeter' === $u || 'millimetre' === $u ) {
			return $mm;
		}
		if ( self::is_inch( $unit ) ) {
			return $mm / 25.4;
		}
		if ( 'cm' === $u ) {
			return $mm / 10.0;
		}
		if ( 'm' === $u || 'meter' === $u || 'metre' === $u || 'meters' === $u || 'metres' === $u ) {
			return $mm / 1000.0;
		}
		return null;
	}

	/**
	 * Convert rain rate, canonicalised through mm/h.
	 *
	 * @param float  $value Numeric value.
	 * @param string $from  Source unit.
	 * @param string $to    Target unit.
	 * @return float|null
	 */
	private static function convert_rain_rate( $value, $from, $to ) {
		$mmh = self::rain_rate_to_mmh( $value, $from );
		if ( null === $mmh ) {
			return null;
		}
		return self::rain_rate_from_mmh( $mmh, $to );
	}

	/**
	 * Convert source rain rate to mm/h.
	 *
	 * @param float  $value Numeric value.
	 * @param string $unit  Source unit.
	 * @return float|null
	 */
	private static function rain_rate_to_mmh( $value, $unit ) {
		$u = self::unit_key( $unit );
		$u = str_replace( ' ', '', $u );
		if ( 'mm/h' === $u || 'mm/hr' === $u || 'mm/hour' === $u || 'mm/1hr' === $u || 'mm/1h' === $u || 'mmperhour' === $u ) {
			return $value;
		}
		if ( 'in/h' === $u || 'in/hr' === $u || 'in/hour' === $u || 'in/1hr' === $u || 'in/1h' === $u || 'inches/h' === $u || 'inches/hr' === $u || 'inches/hour' === $u || 'inch/h' === $u || 'inch/hr' === $u || 'inch/hour' === $u || 'inperhour' === $u || 'inchesperhour' === $u || 'inchperhour' === $u ) {
			return $value * 25.4;
		}
		if ( 'cm/h' === $u || 'cm/hr' === $u || 'cm/hour' === $u ) {
			return $value * 10.0;
		}
		return null;
	}

	/**
	 * Convert mm/h rate to target unit.
	 *
	 * @param float  $mmh  Rate in mm/h.
	 * @param string $unit Target unit.
	 * @return float|null
	 */
	private static function rain_rate_from_mmh( $mmh, $unit ) {
		$u = self::unit_key( $unit );
		$u = str_replace( ' ', '', $u );
		if ( 'mm/h' === $u || 'mm/hr' === $u || 'mm/hour' === $u || 'mm/1hr' === $u || 'mm/1h' === $u ) {
			return $mmh;
		}
		if ( 'in/h' === $u || 'in/hr' === $u || 'in/hour' === $u || 'in/1hr' === $u || 'in/1h' === $u || 'inches/h' === $u || 'inches/hr' === $u || 'inches/hour' === $u || 'inch/h' === $u || 'inch/hr' === $u || 'inch/hour' === $u ) {
			return $mmh / 25.4;
		}
		if ( 'cm/h' === $u || 'cm/hr' === $u || 'cm/hour' === $u ) {
			return $mmh / 10.0;
		}
		return null;
	}

	/**
	 * Convert distance, canonicalised through km.
	 *
	 * @param float  $value Numeric value.
	 * @param string $from  Source unit.
	 * @param string $to    Target unit.
	 * @return float|null
	 */
	private static function convert_distance( $value, $from, $to ) {
		$km = self::distance_to_km( $value, $from );
		if ( null === $km ) {
			return null;
		}
		return self::distance_from_km( $km, $to );
	}

	/**
	 * Convert source distance to km.
	 *
	 * @param float  $value Numeric value.
	 * @param string $unit  Source unit.
	 * @return float|null
	 */
	private static function distance_to_km( $value, $unit ) {
		$u = self::unit_key( $unit );
		if ( 'km' === $u || 'kilometer' === $u || 'kilometre' === $u || 'kilometers' === $u || 'kilometres' === $u ) {
			return $value;
		}
		if ( 'm' === $u || 'meter' === $u || 'metre' === $u || 'meters' === $u || 'metres' === $u ) {
			return $value / 1000.0;
		}
		if ( 'mi' === $u || 'mile' === $u || 'miles' === $u ) {
			return $value * 1.609344;
		}
		if ( 'nmi' === $u || 'nm' === $u || 'nauticalmile' === $u || 'nauticalmiles' === $u ) {
			return $value * 1.852;
		}
		if ( self::is_inch( $unit ) ) {
			return $value * 0.0000254;
		}
		if ( 'cm' === $u ) {
			return $value / 100000.0;
		}
		if ( 'mm' === $u ) {
			return $value / 1000000.0;
		}
		if ( 'ft' === $u || 'foot' === $u || 'feet' === $u ) {
			return $value * 0.0003048;
		}
		if ( 'yd' === $u || 'yard' === $u || 'yards' === $u ) {
			return $value * 0.0009144;
		}
		return null;
	}

	/**
	 * Convert km distance to target unit.
	 *
	 * @param float  $km   Distance in km.
	 * @param string $unit Target unit.
	 * @return float|null
	 */
	private static function distance_from_km( $km, $unit ) {
		$u = self::unit_key( $unit );
		if ( 'km' === $u || 'kilometer' === $u || 'kilometre' === $u || 'kilometers' === $u || 'kilometres' === $u ) {
			return $km;
		}
		if ( 'm' === $u || 'meter' === $u || 'metre' === $u || 'meters' === $u || 'metres' === $u ) {
			return $km * 1000.0;
		}
		if ( 'mi' === $u || 'mile' === $u || 'miles' === $u ) {
			return $km / 1.609344;
		}
		if ( 'nmi' === $u || 'nm' === $u || 'nauticalmile' === $u || 'nauticalmiles' === $u ) {
			return $km / 1.852;
		}
		if ( self::is_inch( $unit ) ) {
			return $km / 0.0000254;
		}
		if ( 'cm' === $u ) {
			return $km * 100000.0;
		}
		if ( 'mm' === $u ) {
			return $km * 1000000.0;
		}
		if ( 'ft' === $u || 'foot' === $u || 'feet' === $u ) {
			return $km / 0.0003048;
		}
		if ( 'yd' === $u || 'yard' === $u || 'yards' === $u ) {
			return $km / 0.0009144;
		}
		return null;
	}

	/**
	 * Whether unit is Celsius.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_celsius( $unit ) {
		$u = self::unit_key( $unit );
		$aliases = array( 'c', '°c', 'ºc', '℃', 'celsius', 'degc', 'deg c', 'degreesc', 'degrees c', 'degreescelsius', 'degrees celsius' );
		return in_array( $u, $aliases, true );
	}

	/**
	 * Whether unit is Fahrenheit.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_fahrenheit( $unit ) {
		$u = self::unit_key( $unit );
		$aliases = array( 'f', '°f', 'ºf', '℉', 'fahrenheit', 'degf', 'deg f', 'degreesf', 'degrees f', 'degreesfahrenheit', 'degrees fahrenheit' );
		return in_array( $u, $aliases, true );
	}

	/**
	 * Whether unit is Kelvin.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_kelvin( $unit ) {
		$u = self::unit_key( $unit );
		return 'k' === $u || 'kelvin' === $u;
	}

	/**
	 * Whether unit is any supported temperature.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_temperature_unit( $unit ) {
		return self::is_celsius( $unit ) || self::is_fahrenheit( $unit ) || self::is_kelvin( $unit );
	}

	/**
	 * Whether unit is hPa/millibar.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_hpa( $unit ) {
		$u = self::unit_key( $unit );
		return in_array( $u, array( 'hpa', 'mbar', 'mb', 'millibar', 'millibars', 'mbars' ), true );
	}

	/**
	 * Whether unit is inches of mercury.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_inhg( $unit ) {
		$u = self::unit_key( $unit );
		return in_array( $u, array( 'inhg', 'in hg', 'in-hg', 'inches hg', 'inch hg', 'inches of mercury', 'inch of mercury', '"hg' ), true );
	}

	/**
	 * Whether unit is mm mercury.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_mmhg( $unit ) {
		$u = self::unit_key( $unit );
		return in_array( $u, array( 'mmhg', 'mm hg', 'mm-hg', 'millimeter mercury', 'millimetre mercury' ), true );
	}

	/**
	 * Whether unit is any supported pressure.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_pressure_unit( $unit ) {
		$u = self::unit_key( $unit );
		if ( self::is_hpa( $unit ) || self::is_inhg( $unit ) || self::is_mmhg( $unit ) ) {
			return true;
		}
		return in_array( $u, array( 'kpa', 'pa', 'bar', 'psi', 'lb/in2', 'lb/in²' ), true );
	}

	/**
	 * Whether unit is VPD pressure.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_vpd_unit( $unit ) {
		return self::is_pressure_unit( $unit );
	}

	/**
	 * Whether unit is any supported speed.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_speed_unit( $unit ) {
		$u = self::unit_key( $unit );
		$compact = str_replace( ' ', '', $u );
		$aliases = array(
			'm/s', 'ms-1', 'msec', 'mph', 'mi/h', 'mi/hr', 'mile/h', 'mile/hr', 'miles/h', 'miles/hr',
			'km/h', 'kmh', 'kph', 'km/hr', 'km/hour', 'kmph', 'kmperhour', 'kmperhr',
			'kn', 'kt', 'kts', 'knot', 'knots', 'nmi/h', 'nmi/hr',
			'milesperhour', 'mileperhour', 'ft/s', 'fps', 'ft/sec', 'fpm', 'ft/min',
		);
		return in_array( $compact, $aliases, true );
	}

	/**
	 * Whether unit is inch.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_inch( $unit ) {
		$u = self::unit_key( $unit );
		return in_array( $u, array( 'in', 'inch', 'inches', '"' ), true );
	}

	/**
	 * Whether unit is any supported length.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_length_unit( $unit ) {
		$u = self::unit_key( $unit );
		$aliases = array(
			'm', 'meter', 'metre', 'meters', 'metres', 'km', 'kilometer', 'kilometre', 'kilometers', 'kilometres',
			'mi', 'mile', 'miles', 'nmi', 'nm', 'ft', 'foot', 'feet', 'yd', 'yard', 'yards', 'cm', 'mm', 'in', 'inch', 'inches',
		);
		return in_array( $u, $aliases, true );
	}

	/**
	 * Whether unit is rain accumulation.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_rain_accumulation_unit( $unit ) {
		$u = self::unit_key( $unit );
		return in_array( $u, array( 'in', 'inch', 'inches', '"', 'mm', 'cm', 'm', 'meter', 'metre', 'meters', 'metres', 'millimeter', 'millimetre' ), true );
	}

	/**
	 * Whether unit is any supported distance.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_distance_unit( $unit ) {
		$u = self::unit_key( $unit );
		$aliases = array(
			'km', 'kilometer', 'kilometre', 'kilometers', 'kilometres', 'mi', 'mile', 'miles', 'nmi', 'nm',
			'nautical mile', 'nautical miles', 'nauticalmile', 'nauticalmiles', 'ft', 'foot', 'feet', 'yd', 'yard', 'yards',
		);
		return in_array( $u, $aliases, true );
	}

	/**
	 * Whether unit is rain rate.
	 *
	 * @param string $unit Unit.
	 * @return bool
	 */
	private static function is_rain_rate_unit( $unit ) {
		$u = self::unit_key( $unit );
		$compact = str_replace( ' ', '', $u );
		$aliases = array(
			'mm/h', 'mm/hr', 'mm/hour', 'mm/1hr', 'mm/1h', 'in/h', 'in/hr', 'in/hour', 'in/1hr', 'in/1h',
			'inches/h', 'inches/hr', 'inches/hour', 'inch/h', 'inch/hr', 'inch/hour', 'cm/h', 'cm/hr', 'cm/hour',
			'mm per hour', 'inches per hour', 'in per hour', 'in/hr', 'inches/hr',
		);
		return in_array( $compact, $aliases, true ) || in_array( $u, array( 'mm per hour', 'inches per hour', 'in per hour' ), true );
	}

	/**
	 * Normalise unit spelling.
	 *
	 * @param string $unit Unit.
	 * @return string
	 */
	private static function unit_key( $unit ) {
		$unit = is_scalar( $unit ) ? (string) $unit : '';
		$unit = strtolower( trim( $unit ) );
		$unit = str_replace( 'º', '°', $unit );
		$unit = preg_replace( '/\s+/', ' ', $unit );
		return null === $unit ? '' : $unit;
	}

	/**
	 * Case-insensitive substring check.
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle   Needle.
	 * @return bool
	 */
	private static function key_contains( $haystack, $needle ) {
		return false !== strpos( (string) $haystack, (string) $needle );
	}

	/**
	 * PHP 7.4-compatible finite check.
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
