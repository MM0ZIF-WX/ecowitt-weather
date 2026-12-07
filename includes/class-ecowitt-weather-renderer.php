<?php
/**
 * Shortcode HTML rendering.
 *
 * @package EcowittWeather
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders escaped sensor output.
 */
class Ecowitt_Weather_Renderer {

	/**
	 * Shared shortcode attributes for a single sensor.
	 *
	 * @return array
	 */
	public static function sensor_atts() {
		return array(
			'sensor'    => '',
			'label'     => '',
			'unit'      => 'true',
			'time'      => 'false',
			'precision'   => '',
			'class'       => '',
			'unit_system' => '',
		);
	}

	/**
	 * Shared shortcode attributes for all sensors.
	 *
	 * @return array
	 */
	public static function all_sensors_atts() {
		return array(
			'group'     => '',
			'search'    => '',
			'label'     => 'true',
			'unit'      => 'true',
			'time'      => 'true',
			'precision'   => '',
			'class'       => '',
			'unit_system' => '',
		);
	}

	/**
	 * Render one sensor.
	 *
	 * @param string $key  Dot-separated Ecowitt sensor key, e.g. outdoor.temperature.
	 * @param array  $atts Shortcode attributes.
	 * @param string $tag  Shortcode tag used.
	 * @return string
	 */
	public static function render_sensor( $key, $atts = array(), $tag = 'ecowitt_sensor' ) {
		$key = self::sanitize_sensor_key( $key );
		if ( '' === $key ) {
			return self::render_error( __( 'No sensor specified.', 'ecowitt-weather' ), $tag );
		}

		$atts = shortcode_atts( self::sensor_atts(), is_array( $atts ) ? $atts : array(), $tag );
		$atts = array_merge( $atts, array( 'sensor' => $key ) );

		$result = Ecowitt_Weather_API::get_realtime();

		if ( empty( $result['success'] ) ) {
			$message = ! empty( $result['error'] ) ? (string) $result['error'] : __( 'Weather data is currently unavailable.', 'ecowitt-weather' );
			return self::render_error( $message, $tag );
		}

		$sensors = isset( $result['sensors'] ) && is_array( $result['sensors'] ) ? $result['sensors'] : array();
		if ( ! isset( $sensors[ $key ] ) ) {
			/* translators: %s: Ecowitt sensor key, e.g. outdoor.temperature. */
			return self::render_error( sprintf( __( 'Sensor not found: %s', 'ecowitt-weather' ), $key ), $tag );
		}

		$sensor = is_array( $sensors[ $key ] ) ? $sensors[ $key ] : array();
		if ( class_exists( 'Ecowitt_Weather_Units' ) ) {
			$sensor = Ecowitt_Weather_Units::convert_sensor( $key, $sensor, self::unit_system( $atts ) );
		}

		return self::single_sensor_html( $key, $sensor, $atts, $tag );
	}

	/**
	 * Render all sensors as a table.
	 *
	 * @param array  $atts Shortcode attributes.
	 * @param string $tag  Shortcode tag used.
	 * @return string
	 */
	public static function render_all_sensors( $atts = array(), $tag = 'ecowitt_all_sensors' ) {
		$atts   = shortcode_atts( self::all_sensors_atts(), is_array( $atts ) ? $atts : array(), $tag );
		$result = Ecowitt_Weather_API::get_realtime();

		if ( empty( $result['success'] ) ) {
			$message = ! empty( $result['error'] ) ? (string) $result['error'] : __( 'Weather data is currently unavailable.', 'ecowitt-weather' );
			return self::render_error( $message, $tag );
		}

		$sensors = isset( $result['sensors'] ) && is_array( $result['sensors'] ) ? $result['sensors'] : array();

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
					$haystack = strtolower( (string) $key . ' ' . self::humanize_sensor_key( (string) $key ) );
					return false !== strpos( $haystack, $search );
				},
				ARRAY_FILTER_USE_BOTH
			);
		}

		if ( class_exists( 'Ecowitt_Weather_Units' ) ) {
			$unit_system = self::unit_system( $atts );
			foreach ( $sensors as $sensor_key => $sensor ) {
				if ( ! is_array( $sensor ) ) {
					continue;
				}
				$sensors[ $sensor_key ] = Ecowitt_Weather_Units::convert_sensor( (string) $sensor_key, $sensor, $unit_system );
			}
		}

		ksort( $sensors );

		$classes = array( 'ecowitt-all-sensors', 'ecowitt-weather' );
		if ( ! empty( $atts['class'] ) ) {
			$classes[] = (string) $atts['class'];
		}

		$show_label = self::attr_bool( $atts['label'], true );
		$show_unit  = self::attr_bool( $atts['unit'], true );
		$show_time  = self::attr_bool( $atts['time'], true );

		$html  = '<table class="' . esc_attr( implode( ' ', array_map( 'sanitize_html_class', $classes ) ) ) . '">';
		$html .= '<caption>' . esc_html__( 'Ecowitt Weather Sensors', 'ecowitt-weather' ) . '</caption>';
		$html .= '<thead><tr>';
		if ( $show_label ) {
			$html .= '<th scope="col">' . esc_html__( 'Sensor', 'ecowitt-weather' ) . '</th>';
		}
		$html .= '<th scope="col">' . esc_html__( 'Value', 'ecowitt-weather' ) . '</th>';
		if ( $show_unit ) {
			$html .= '<th scope="col">' . esc_html__( 'Unit', 'ecowitt-weather' ) . '</th>';
		}
		if ( $show_time ) {
			$html .= '<th scope="col">' . esc_html__( 'Last Updated', 'ecowitt-weather' ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';

		if ( empty( $sensors ) ) {
			$colspan = 1 + ( $show_label ? 1 : 0 ) + ( $show_unit ? 1 : 0 ) + ( $show_time ? 1 : 0 );
			$html   .= '<tr><td colspan="' . esc_attr( (string) $colspan ) . '">' . esc_html__( 'No sensors found.', 'ecowitt-weather' ) . '</td></tr>';
		} else {
			foreach ( $sensors as $key => $sensor ) {
				$key = (string) $key;
				if ( ! is_array( $sensor ) ) {
					continue;
				}
				$html .= '<tr class="' . esc_attr( 'ecowitt-sensor-' . sanitize_html_class( str_replace( '.', '-', $key ) ) ) . '" data-ecowitt-sensor="' . esc_attr( $key ) . '">';
				if ( $show_label ) {
					$html .= '<td class="ecowitt-label">' . esc_html( self::humanize_sensor_key( $key ) );
					$html .= '<br><code class="ecowitt-key">' . esc_html( $key ) . '</code></td>';
				}
				$html .= '<td class="ecowitt-value">' . esc_html( self::format_value( $sensor, $atts['precision'] ) ) . '</td>';
				if ( $show_unit ) {
					$unit  = isset( $sensor['unit'] ) && is_scalar( $sensor['unit'] ) ? (string) $sensor['unit'] : '';
					$html .= '<td class="ecowitt-unit">' . esc_html( $unit ) . '</td>';
				}
				if ( $show_time ) {
					$html .= '<td class="ecowitt-time">' . esc_html( self::format_time( isset( $sensor['time'] ) ? $sensor['time'] : '' ) ) . '</td>';
				}
				$html .= '</tr>';
			}
		}

		$html .= '</tbody></table>';
		return $html;
	}

	/**
	 * Build HTML for a single sensor record.
	 *
	 * @param string $key    Sensor key.
	 * @param array  $sensor Sensor record.
	 * @param array  $atts   Shortcode attributes.
	 * @param string $tag    Shortcode tag.
	 * @return string
	 */
	private static function single_sensor_html( $key, array $sensor, array $atts, $tag ) {
		$classes = array(
			'ecowitt-sensor',
			'ecowitt-weather',
			'ecowitt-sensor-' . str_replace( '.', '-', $key ),
		);
		if ( ! empty( $atts['class'] ) ) {
			$classes[] = (string) $atts['class'];
		}

		$class_attr = implode( ' ', array_map( 'sanitize_html_class', $classes ) );
		$value      = self::format_value( $sensor, isset( $atts['precision'] ) ? $atts['precision'] : '' );
		$unit       = isset( $sensor['unit'] ) && is_scalar( $sensor['unit'] ) ? (string) $sensor['unit'] : '';
		$show_unit  = self::attr_bool( isset( $atts['unit'] ) ? $atts['unit'] : 'true', true ) && '' !== $unit;
		$show_time  = self::attr_bool( isset( $atts['time'] ) ? $atts['time'] : 'false', false );
		$time       = isset( $sensor['time'] ) ? $sensor['time'] : '';

		$label_html = '';
		if ( ! empty( $atts['label'] ) && ! in_array( strtolower( (string) $atts['label'] ), array( 'false', '0', 'no', 'off', 'none' ), true ) ) {
			$label_text = in_array( strtolower( (string) $atts['label'] ), array( 'true', '1', 'yes', 'on' ), true )
				? self::humanize_sensor_key( $key )
				: (string) $atts['label'];
			$label_html = '<span class="ecowitt-label">' . esc_html( $label_text ) . '</span> ';
		}

		$html  = '<span class="' . esc_attr( $class_attr ) . '" data-ecowitt-sensor="' . esc_attr( $key ) . '" data-ecowitt-shortcode="' . esc_attr( $tag ) . '">';
		$html .= $label_html;
		$html .= '<span class="ecowitt-value">' . esc_html( $value ) . '</span>';
		if ( $show_unit ) {
			$html .= ' <span class="ecowitt-unit">' . esc_html( $unit ) . '</span>';
		}
		if ( $show_time ) {
			$html .= ' <span class="ecowitt-time">' . esc_html( self::format_time( $time ) ) . '</span>';
		}
		$html .= '</span>';

		return $html;
	}

	/**
	 * Resolve saved or per-shortcode unit system.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	private static function unit_system( array $atts = array() ) {
		if ( ! class_exists( 'Ecowitt_Weather_Units' ) ) {
			return 'imperial';
		}

		$system = Ecowitt_Weather_Units::current_system();
		if ( ! empty( $atts['unit_system'] ) ) {
			$system = Ecowitt_Weather_Units::normalize_system( $atts['unit_system'] );
		}
		return $system;
	}

	/**
	 * Render an error message.
	 *
	 * @param string $message Error message.
	 * @param string $tag     Shortcode tag.
	 * @return string
	 */
	public static function render_error( $message, $tag = 'ecowitt' ) {
		$can_manage = function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
		if ( ! $can_manage ) {
			$message = __( 'Weather data is currently unavailable.', 'ecowitt-weather' );
		}

		return '<span class="ecowitt-weather-error ecowitt-error" data-ecowitt-shortcode="' . esc_attr( $tag ) . '">' . esc_html( $message ) . '</span>';
	}

	/**
	 * Format sensor value, optionally rounded to precision.
	 *
	 * @param array      $sensor   Sensor record.
	 * @param string|int $precision Number of decimals, or empty string.
	 * @return string
	 */
	public static function format_value( array $sensor, $precision = '' ) {
		$value = array_key_exists( 'value', $sensor ) ? $sensor['value'] : '';
		if ( null === $value || ! is_scalar( $value ) ) {
			return '';
		}

		$value = (string) $value;

		if ( '' !== (string) $precision && is_numeric( $value ) && is_numeric( $precision ) ) {
			$decimals = max( 0, min( 10, (int) $precision ) );
			$rounded  = round( (float) $value, $decimals );
			$value    = number_format( $rounded, $decimals, '.', '' );
		}

		return $value;
	}

	/**
	 * Format Ecowitt epoch timestamp.
	 *
	 * @param string|int $time Epoch seconds.
	 * @return string
	 */
	public static function format_time( $time ) {
		if ( '' === $time || null === $time || ! is_scalar( $time ) ) {
			return '';
		}

		if ( ! is_numeric( $time ) ) {
			return sanitize_text_field( (string) $time );
		}

		$timestamp = (int) $time;
		if ( $timestamp <= 0 ) {
			return '';
		}

		$format = 'Y-m-d H:i:s';
		if ( function_exists( 'get_option' ) ) {
			$date_format = get_option( 'date_format', 'Y-m-d' );
			$time_format = get_option( 'time_format', 'H:i' );
			if ( is_string( $date_format ) && is_string( $time_format ) && '' !== $date_format ) {
				$format = trim( $date_format . ' ' . $time_format );
			}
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
	 * Convert Ecowitt key to a readable label.
	 *
	 * @param string $key Sensor key.
	 * @return string
	 */
	public static function humanize_sensor_key( $key ) {
		$label = str_replace( array( '.', '_', '-' ), ' ', (string) $key );
		$label = preg_replace( '/\s+/', ' ', $label );
		$label = trim( (string) $label );
		if ( '' === $label ) {
			return '';
		}

		$label = ucwords( $label );

		$replacements = array(
			'Soilmoisture'     => 'Soil Moisture',
			'Soilmoisture Ec'  => 'Soil Moisture EC',
			'Pm25'             => 'PM25',
			'Pm10'             => 'PM10',
			'Pm1'              => 'PM1',
			'Pm4'              => 'PM4',
			'Co2'              => 'CO2',
			'Uvi'              => 'UVI',
			'Solar'            => 'Solar',
			'Aqi'              => 'AQI',
			'Ec'               => 'EC',
			'Lds'              => 'LDS',
			'Bgt'              => 'BGT',
			'T Rh'             => 'Temperature & Humidity',
			'24 Hours Average' => '24-Hour Average',
			'24 Hours Aqi'     => '24-Hour AQI',
			'1 Hour'           => '1-Hour',
			'24 Hours'         => '24-Hour',
		);

		return strtr( $label, $replacements );
	}

	/**
	 * Clean a sensor key without allowing markup.
	 *
	 * @param string $key Raw key.
	 * @return string
	 */
	public static function sanitize_sensor_key( $key ) {
		if ( ! is_scalar( $key ) ) {
			return '';
		}
		$key = trim( (string) $key );
		if ( '' === $key ) {
			return '';
		}
		if ( function_exists( 'sanitize_text_field' ) ) {
			$key = sanitize_text_field( $key );
		}
		// Ecowitt keys are dot-separated identifiers. Some sub-device keys can
		// contain spaces or parentheses, e.g. WFC02-0xxxxxx1(WFC02 Default Title).
		// Reject controls/markup; output is escaped at render time.
		if ( preg_match( '/[\x00-\x1F\x7F<>]/', $key ) ) {
			return '';
		}
		return $key;
	}

	/**
	 * Boolean shortcode attribute parser.
	 *
	 * @param string|bool $value   Raw attribute.
	 * @param bool        $fallback Fallback if empty.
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
}
