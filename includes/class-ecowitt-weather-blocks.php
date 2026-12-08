<?php
/**
 * Gutenberg blocks reusing existing Ecowitt Weather renderers.
 *
 * @package EcowittWeather
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Server-rendered Gutenberg blocks; shortcodes remain supported.
 */
class Ecowitt_Weather_Blocks {

	/**
	 * Register blocks + editor assets.
	 */
	public static function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		self::register_editor_assets();

		$common = array(
			'className' => array( 'type' => 'string', 'default' => '' ),
			'align'     => array( 'type' => 'string', 'default' => '' ),
		);

		$sensor_attributes = array_merge(
			$common,
			array(
				'sensor'      => array( 'type' => 'string', 'default' => 'outdoor.temperature' ),
				'label'       => array( 'type' => 'string', 'default' => 'true' ),
				'unit'        => array( 'type' => 'string', 'default' => 'true' ),
				'time'        => array( 'type' => 'boolean', 'default' => false ),
				'precision'   => array( 'type' => 'number', 'default' => 1 ),
				'unit_system' => array( 'type' => 'string', 'default' => '' ),
			)
		);

		$gauge_attributes = array_merge(
			$common,
			array(
				'sensor'      => array( 'type' => 'string', 'default' => 'outdoor.temperature' ),
				'type'        => array( 'type' => 'string', 'default' => 'auto' ),
				'title'       => array( 'type' => 'string', 'default' => '' ),
				'label'       => array( 'type' => 'string', 'default' => '' ),
				'units'       => array( 'type' => 'string', 'default' => '' ),
				'min'         => array( 'type' => 'string', 'default' => '' ),
				'max'         => array( 'type' => 'string', 'default' => '' ),
				'size'        => array( 'type' => 'string', 'default' => '' ),
				'scale'       => array( 'type' => 'string', 'default' => '' ),
				'width'       => array( 'type' => 'string', 'default' => '' ),
				'height'      => array( 'type' => 'string', 'default' => '' ),
				'orientation' => array( 'type' => 'string', 'default' => '' ),
				'precision'   => array( 'type' => 'number', 'default' => 1 ),
				'value_dec'   => array( 'type' => 'number', 'default' => 1 ),
				'bar_width'   => array( 'type' => 'string', 'default' => '' ),
				'stale_after' => array( 'type' => 'string', 'default' => '' ),
				'unit_system' => array( 'type' => 'string', 'default' => '' ),
				'animation'   => array( 'type' => 'boolean', 'default' => true ),
				'refresh'     => array( 'type' => 'string', 'default' => '' ),
				'major_ticks' => array( 'type' => 'string', 'default' => '' ),
				'highlights'  => array( 'type' => 'string', 'default' => '' ),
			)
		);

		$all_sensor_attributes = array_merge(
			$common,
			array(
				'group'       => array( 'type' => 'string', 'default' => '' ),
				'search'      => array( 'type' => 'string', 'default' => '' ),
				'label'       => array( 'type' => 'string', 'default' => 'true' ),
				'unit'        => array( 'type' => 'string', 'default' => 'true' ),
				'time'        => array( 'type' => 'boolean', 'default' => false ),
				'precision'   => array( 'type' => 'number', 'default' => 1 ),
				'unit_system' => array( 'type' => 'string', 'default' => '' ),
			)
		);

		$all_gauge_attributes = array_merge(
			$common,
			array(
				'group'       => array( 'type' => 'string', 'default' => '' ),
				'search'      => array( 'type' => 'string', 'default' => '' ),
				'type'        => array( 'type' => 'string', 'default' => 'auto' ),
				'size'        => array( 'type' => 'string', 'default' => '' ),
				'scale'       => array( 'type' => 'string', 'default' => '' ),
				'width'       => array( 'type' => 'string', 'default' => '' ),
				'height'      => array( 'type' => 'string', 'default' => '' ),
				'orientation' => array( 'type' => 'string', 'default' => '' ),
				'unit_system' => array( 'type' => 'string', 'default' => '' ),
				'precision'   => array( 'type' => 'number', 'default' => 1 ),
				'animation'   => array( 'type' => 'boolean', 'default' => true ),
				'refresh'     => array( 'type' => 'string', 'default' => '' ),
			)
		);

		$trend_attributes = array_merge(
			$common,
			array(
				'metric'          => array( 'type' => 'string', 'default' => 'pressure' ),
				'hours'           => array( 'type' => 'number', 'default' => 24 ),
				'width'           => array( 'type' => 'number', 'default' => 640 ),
				'height'          => array( 'type' => 'number', 'default' => 240 ),
				'title'           => array( 'type' => 'string', 'default' => '' ),
				'unknown'         => array( 'type' => 'string', 'default' => '' ),
				'source'          => array( 'type' => 'string', 'default' => 'local' ),
				'cycle_type'      => array( 'type' => 'string', 'default' => 'auto' ),
				'pressure_source' => array( 'type' => 'string', 'default' => 'auto' ),
				'pressure_unitid' => array( 'type' => 'string', 'default' => '' ),
				'call_back'       => array( 'type' => 'string', 'default' => '' ),
			)
		);

		$blocks = array(
			array(
				'name'       => 'ecowitt-weather/sensor',
				'title'      => __( 'Ecowitt Sensor', 'ecowitt-weather' ),
				'description'=> __( 'Show one Ecowitt reading with optional unit, timestamp, precision, and unit system.', 'ecowitt-weather' ),
				'icon'       => 'cloud',
				'keywords'   => array( 'ecowitt', 'sensor', 'weather' ),
				'attributes' => $sensor_attributes,
				'render'     => array( __CLASS__, 'render_sensor' ),
				'shortcode'  => 'ecowitt_sensor',
			),
			array(
				'name'       => 'ecowitt-weather/sensor-gauge',
				'title'      => __( 'Ecowitt Sensor Gauge', 'ecowitt-weather' ),
				'description'=> __( 'Scaled radial, linear, or battery gauge for any numeric Ecowitt sensor.', 'ecowitt-weather' ),
				'icon'       => 'chart-bar',
				'keywords'   => array( 'ecowitt', 'gauge', 'battery', 'dial' ),
				'attributes' => $gauge_attributes,
				'render'     => array( __CLASS__, 'render_sensor_gauge' ),
				'shortcode'  => 'ecowitt_gauge',
			),
			array(
				'name'       => 'ecowitt-weather/all-sensors',
				'title'      => __( 'Ecowitt All Sensors', 'ecowitt-weather' ),
				'description'=> __( 'Table of all returned Ecowitt readings, with group, search, unit, timestamp, and precision.', 'ecowitt-weather' ),
				'icon'       => 'list-view',
				'keywords'   => array( 'ecowitt', 'sensors', 'weather', 'table' ),
				'attributes' => $all_sensor_attributes,
				'render'     => array( __CLASS__, 'render_all_sensors' ),
				'shortcode'  => 'ecowitt_all_sensors',
			),
			array(
				'name'       => 'ecowitt-weather/all-gauges',
				'title'      => __( 'Ecowitt All Gauges', 'ecowitt-weather' ),
				'description'=> __( 'Scaled gauges for all numeric sensors; battery sensors use appropriate battery profiles.', 'ecowitt-weather' ),
				'icon'       => 'chart-bar',
				'keywords'   => array( 'ecowitt', 'gauges', 'battery', 'dials' ),
				'attributes' => $all_gauge_attributes,
				'render'     => array( __CLASS__, 'render_all_gauges' ),
				'shortcode'  => 'ecowitt_all_gauges',
			),
			array(
				'name'       => 'ecowitt-weather/trend-chart',
				'title'      => __( 'Ecowitt Trend Chart', 'ecowitt-weather' ),
				'description'=> __( 'Pressure, humidity, lightning, or lightning-distance history from local or Ecowitt data.', 'ecowitt-weather' ),
				'icon'       => 'chart-area',
				'keywords'   => array( 'ecowitt', 'chart', 'trend', 'history', 'lightning', 'pressure', 'humidity' ),
				'attributes' => $trend_attributes,
				'render'     => array( __CLASS__, 'render_trend_chart' ),
				'shortcode'  => 'ecowitt_trend_chart',
			),
			array(
				'name'       => 'ecowitt-weather/pressure-chart',
				'title'      => __( 'Ecowitt Pressure Chart', 'ecowitt-weather' ),
				'description'=> __( 'Pressure trend in hPa from local scheduled checks or Ecowitt device history.', 'ecowitt-weather' ),
				'icon'       => 'chart-area',
				'keywords'   => array( 'ecowitt', 'pressure', 'chart' ),
				'attributes' => $trend_attributes,
				'render'     => array( __CLASS__, 'render_pressure_chart' ),
				'shortcode'  => 'ecowitt_pressure_chart',
			),
			array(
				'name'       => 'ecowitt-weather/indoor-humidity-chart',
				'title'      => __( 'Ecowitt Indoor Humidity Chart', 'ecowitt-weather' ),
				'description'=> __( 'Indoor humidity percentage trend from local checks or Ecowitt history.', 'ecowitt-weather' ),
				'icon'       => 'chart-area',
				'keywords'   => array( 'ecowitt', 'humidity', 'indoor', 'chart' ),
				'attributes' => $trend_attributes,
				'render'     => array( __CLASS__, 'render_indoor_humidity_chart' ),
				'shortcode'  => 'ecowitt_indoor_humidity_chart',
			),
			array(
				'name'       => 'ecowitt-weather/lightning-chart',
				'title'      => __( 'Ecowitt Lightning Activity Chart', 'ecowitt-weather' ),
				'description'=> __( 'Observed lightning count increases per hourly bucket; no invented strikes.', 'ecowitt-weather' ),
				'icon'       => 'chart-area',
				'keywords'   => array( 'ecowitt', 'lightning', 'storm', 'chart' ),
				'attributes' => $trend_attributes,
				'render'     => array( __CLASS__, 'render_lightning_chart' ),
				'shortcode'  => 'ecowitt_lightning_chart',
			),
			array(
				'name'       => 'ecowitt-weather/lightning-distance-chart',
				'title'      => __( 'Ecowitt Lightning Distance Chart', 'ecowitt-weather' ),
				'description'=> __( 'Observed lightning-event distance in km; events without readable distance are omitted.', 'ecowitt-weather' ),
				'icon'       => 'chart-area',
				'keywords'   => array( 'ecowitt', 'lightning', 'distance', 'chart' ),
				'attributes' => $trend_attributes,
				'render'     => array( __CLASS__, 'render_lightning_distance_chart' ),
				'shortcode'  => 'ecowitt_lightning_distance_chart',
			),
			array(
				'name'       => 'ecowitt-weather/current-conditions',
				'title'      => __( 'Ecowitt Current Conditions', 'ecowitt-weather' ),
				'description'=> __( 'Concise current weather sentence using readings actually returned.', 'ecowitt-weather' ),
				'icon'       => 'cloud',
				'keywords'   => array( 'ecowitt', 'weather', 'conditions' ),
				'attributes' => array_merge(
					$common,
					array(
						'label'   => array( 'type' => 'string', 'default' => '' ),
						'unknown' => array( 'type' => 'string', 'default' => '' ),
					)
				),
				'render'     => array( __CLASS__, 'render_current_conditions' ),
				'shortcode'  => 'ecowitt_current_conditions',
			),
			array(
				'name'       => 'ecowitt-weather/alert-banner',
				'title'      => __( 'Ecowitt Alert Banner', 'ecowitt-weather' ),
				'description'=> __( 'Public Frost + Lightning warnings using saved thresholds; no email latch is changed.', 'ecowitt-weather' ),
				'icon'       => 'warning',
				'keywords'   => array( 'ecowitt', 'alert', 'frost', 'lightning' ),
				'attributes' => array_merge(
					$common,
					array(
						'frost'    => array( 'type' => 'boolean', 'default' => true ),
						'lightning'=> array( 'type' => 'boolean', 'default' => true ),
						'title'    => array( 'type' => 'string', 'default' => '' ),
						'empty'    => array( 'type' => 'string', 'default' => '' ),
					)
				),
				'render'     => array( __CLASS__, 'render_alert_banner' ),
				'shortcode'  => 'ecowitt_alert_banner',
			),
			array(
				'name'       => 'ecowitt-weather/weather-badge',
				'title'      => __( 'Ecowitt Weather Badge', 'ecowitt-weather' ),
				'description'=> __( 'Dynamically generated current-weather PNG badge; PHP GD required.', 'ecowitt-weather' ),
				'icon'       => 'format-image',
				'keywords'   => array( 'ecowitt', 'badge', 'image', 'weather' ),
				'attributes' => array_merge(
					$common,
					array(
						'alt'    => array( 'type' => 'string', 'default' => '' ),
						'label'  => array( 'type' => 'string', 'default' => '' ),
						'width'  => array( 'type' => 'number', 'default' => 480 ),
						'height' => array( 'type' => 'number', 'default' => 150 ),
					)
				),
				'render'     => array( __CLASS__, 'render_weather_badge' ),
				'shortcode'  => 'ecowitt_weather_badge',
			),
			array(
				'name'       => 'ecowitt-weather/shortcode',
				'title'      => __( 'Ecowitt Shortcode', 'ecowitt-weather' ),
				'description'=> __( 'Render any existing Ecowitt shortcode; shortcode support remains unchanged.', 'ecowitt-weather' ),
				'icon'       => 'editor-code',
				'keywords'   => array( 'ecowitt', 'shortcode', 'weather' ),
				'attributes' => array_merge(
					$common,
					array(
						'shortcode' => array( 'type' => 'string', 'default' => '[ecowitt_current_conditions]' ),
					)
				),
				'render'     => array( __CLASS__, 'render_any_shortcode' ),
				'shortcode'  => 'ecowitt_shortcode',
			),
		);

		foreach ( $blocks as $block ) {
			$render = $block['render'];
			register_block_type(
				$block['name'],
				array(
					'api_version'    => 2,
					'title'          => $block['title'],
					'description'    => $block['description'],
					'category'       => 'widgets',
					'icon'           => $block['icon'],
					'keywords'       => $block['keywords'],
					'attributes'     => $block['attributes'],
					'supports'       => array(
						'html'            => false,
						'align'           => true,
						'className'       => true,
						'customClassName' => true,
					),
					'editor_script'  => 'ecowitt-weather-blocks',
					'render_callback'=> $render,
				)
			);
		}
	}

	/**
	 * Register plain JavaScript editor.
	 */
	private static function register_editor_assets() {
		if ( ! function_exists( 'wp_register_script' ) ) {
			return;
		}

		$plugin_file = defined( 'ECOWITT_WEATHER_FILE' ) ? (string) ECOWITT_WEATHER_FILE : dirname( __DIR__ ) . '/ecowitt-weather.php';
		$script      = dirname( __DIR__ ) . '/assets/js/ecowitt-blocks.js';
		if ( ! is_readable( $script ) ) {
			return;
		}

		$url = function_exists( 'plugins_url' ) ? plugins_url( 'assets/js/ecowitt-blocks.js', $plugin_file ) : '';
		if ( '' === $url ) {
			return;
		}

		$version = defined( 'ECOWITT_WEATHER_VERSION' ) ? (string) ECOWITT_WEATHER_VERSION : '1.0.0';
		if ( is_readable( $script ) ) {
			$mtime = filemtime( $script );
			if ( false !== $mtime ) {
				$version = (string) $mtime;
			}
		}

		wp_register_script(
			'ecowitt-weather-blocks',
			$url,
			array(
				'wp-blocks',
				'wp-element',
				'wp-i18n',
				'wp-components',
				'wp-block-editor',
				'wp-server-side-render',
			),
			$version,
			true
		);
	}

	/**
	 * Single sensor.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	public static function render_sensor( $atts = array() ) {
		if ( ! class_exists( 'Ecowitt_Weather_Shortcodes' ) ) {
			return '';
		}
		$atts = self::block_atts( $atts );
		$atts['class'] = self::block_class( $atts );
		return Ecowitt_Weather_Shortcodes::render_generic_sensor( $atts, '', 'ecowitt_sensor' );
	}

	/**
	 * Single gauge.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	public static function render_sensor_gauge( $atts = array() ) {
		if ( ! class_exists( 'Ecowitt_Weather_Gauges' ) ) {
			return '';
		}
		$atts = self::block_atts( $atts );
		$sensor = isset( $atts['sensor'] ) ? trim( (string) $atts['sensor'] ) : '';
		$atts['class'] = self::block_class( $atts );
		if ( '' === $sensor ) {
			return '';
		}
		return Ecowitt_Weather_Gauges::render_gauge( $sensor, $atts, 'ecowitt_gauge' );
	}

	/**
	 * All sensors.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	public static function render_all_sensors( $atts = array() ) {
		if ( ! class_exists( 'Ecowitt_Weather_Shortcodes' ) ) {
			return '';
		}
		$atts = self::block_atts( $atts );
		$atts['class'] = self::block_class( $atts );
		return Ecowitt_Weather_Shortcodes::render_all_sensors( $atts, '', 'ecowitt_all_sensors' );
	}

	/**
	 * All gauges.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	public static function render_all_gauges( $atts = array() ) {
		if ( ! class_exists( 'Ecowitt_Weather_Gauges' ) ) {
			return '';
		}
		$atts = self::block_atts( $atts );
		$atts['class'] = self::block_class( $atts );
		return Ecowitt_Weather_Gauges::render_all_gauges_shortcode( $atts, '', 'ecowitt_all_gauges' );
	}

	/**
	 * Trend chart.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	public static function render_trend_chart( $atts = array() ) {
		if ( ! class_exists( 'Ecowitt_Weather_Extras' ) ) {
			return '';
		}
		$atts = self::block_atts( $atts );
		$atts['class'] = self::block_class( $atts );
		return Ecowitt_Weather_Extras::render_trend_chart( $atts );
	}

	/**
	 * Pressure chart convenience.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	public static function render_pressure_chart( $atts = array() ) {
		if ( ! class_exists( 'Ecowitt_Weather_Extras' ) ) {
			return '';
		}
		$atts = self::block_atts( $atts );
		$atts['class'] = self::block_class( $atts );
		return Ecowitt_Weather_Extras::render_pressure_chart( $atts );
	}

	/**
	 * Indoor humidity chart convenience.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	public static function render_indoor_humidity_chart( $atts = array() ) {
		if ( ! class_exists( 'Ecowitt_Weather_Extras' ) ) {
			return '';
		}
		$atts = self::block_atts( $atts );
		$atts['class'] = self::block_class( $atts );
		return Ecowitt_Weather_Extras::render_indoor_humidity_chart( $atts );
	}

	/**
	 * Lightning activity convenience.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	public static function render_lightning_chart( $atts = array() ) {
		if ( ! class_exists( 'Ecowitt_Weather_Extras' ) ) {
			return '';
		}
		$atts = self::block_atts( $atts );
		$atts['class'] = self::block_class( $atts );
		return Ecowitt_Weather_Extras::render_lightning_chart( $atts );
	}

	/**
	 * Lightning distance convenience.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	public static function render_lightning_distance_chart( $atts = array() ) {
		if ( ! class_exists( 'Ecowitt_Weather_Extras' ) ) {
			return '';
		}
		$atts = self::block_atts( $atts );
		$atts['class'] = self::block_class( $atts );
		return Ecowitt_Weather_Extras::render_lightning_distance_chart( $atts );
	}

	/**
	 * Current conditions.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	public static function render_current_conditions( $atts = array() ) {
		if ( ! class_exists( 'Ecowitt_Weather_Extras' ) ) {
			return '';
		}
		$atts = self::block_atts( $atts );
		$atts['class'] = self::block_class( $atts );
		return Ecowitt_Weather_Extras::render_current_conditions( $atts );
	}

	/**
	 * Public alert banner.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	public static function render_alert_banner( $atts = array() ) {
		if ( ! class_exists( 'Ecowitt_Weather_Extras' ) ) {
			return '';
		}
		$atts = self::block_atts( $atts );
		$atts['class'] = self::block_class( $atts );
		return Ecowitt_Weather_Extras::render_public_alert_banner( $atts );
	}

	/**
	 * Weather badge.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	public static function render_weather_badge( $atts = array() ) {
		if ( ! class_exists( 'Ecowitt_Weather_Badge' ) ) {
			return '';
		}
		$atts = self::block_atts( $atts );
		$atts['class'] = self::block_class( $atts );
		return Ecowitt_Weather_Badge::render_shortcode( $atts );
	}

	/**
	 * Universal shortcode.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	public static function render_any_shortcode( $atts = array() ) {
		if ( ! function_exists( 'do_shortcode' ) ) {
			return '';
		}
		$atts = self::block_atts( $atts );
		$shortcode = isset( $atts['shortcode'] ) ? trim( (string) $atts['shortcode'] ) : '';
		if ( '' === $shortcode ) {
			return '';
		}

		// Keep this convenience block scoped to this plugin's shortcodes.
		if ( ! preg_match( '/^\[(?:\s*)ecowitt[a-z0-9_]*(?:\s|\]|\/\])/i', $shortcode ) && ! preg_match( '/^\[(?:\s*)ecowitt[a-z0-9_]*(?:\s|\]|\/\])/i', $shortcode ) ) {
			return '';
		}

		return do_shortcode( $shortcode );
	}

	/**
	 * Convert block attributes to scalar renderer attributes.
	 *
	 * @param mixed $atts Attributes.
	 * @return array
	 */
	private static function block_atts( $atts ) {
		$atts = is_array( $atts ) ? $atts : array();
		$clean = array();
		foreach ( $atts as $key => $value ) {
			if ( null === $value ) {
				continue;
			}
			if ( is_bool( $value ) ) {
				$clean[ $key ] = $value ? 'true' : 'false';
				continue;
			}
			if ( is_scalar( $value ) ) {
				$clean[ $key ] = (string) $value;
				continue;
			}
		}
		return $clean;
	}

	/**
	 * WordPress generated + user classes + block layout alignment.
	 *
	 * @param array $atts Block attributes.
	 * @return string
	 */
	private static function block_class( array $atts ) {
		$classes = array();
		if ( ! empty( $atts['className'] ) && is_scalar( $atts['className'] ) ) {
			$classes[] = trim( (string) $atts['className'] );
		}
		if ( ! empty( $atts['class'] ) && is_scalar( $atts['class'] ) ) {
			$classes[] = trim( (string) $atts['class'] );
		}
		if ( ! empty( $atts['align'] ) && is_scalar( $atts['align'] ) ) {
			$align = preg_replace( '/[^a-z0-9_\-]/', '', strtolower( trim( (string) $atts['align'] ) ) );
			if ( '' !== $align ) {
				$classes[] = 'align' . $align;
			}
		}
		return trim( implode( ' ', array_filter( $classes ) ) );
	}

}
