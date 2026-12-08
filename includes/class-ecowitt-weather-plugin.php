<?php
/**
 * Main plugin wiring.
 *
 * @package EcowittWeather
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central plugin class.
 */
class Ecowitt_Weather_Plugin {

	/**
	 * Settings option name.
	 */
	const OPTION_NAME = 'ecowitt_weather_settings';

	/**
	 * Plugin version.
	 */
	const VERSION = '1.2.8';

	/**
	 * Boot hooks.
	 */
	public static function init() {
		Ecowitt_Weather_Alerts::init();

		add_action( 'init', array( 'Ecowitt_Weather_Shortcodes', 'register' ) );
		add_action( 'init', array( 'Ecowitt_Weather_Extras', 'init' ), 20 );
		add_action( 'init', array( 'Ecowitt_Weather_Blocks', 'register' ), 30 );
		add_action( 'init', array( 'Ecowitt_Weather_Badge', 'init' ), 20 );
		add_action( 'init', array( 'Ecowitt_Weather_Gauges', 'init' ), 20 );

		// Clear cached readings when connection settings change.
		add_action( 'update_option_' . self::OPTION_NAME, array( 'Ecowitt_Weather_API', 'clear_cache' ), 10, 0 );
		add_action( 'add_option_' . self::OPTION_NAME, array( 'Ecowitt_Weather_API', 'clear_cache' ), 10, 0 );
		add_action( 'update_option_' . self::OPTION_NAME, array( 'Ecowitt_Weather_Badge', 'clear_cache' ), 10, 0 );
		add_action( 'add_option_' . self::OPTION_NAME, array( 'Ecowitt_Weather_Badge', 'clear_cache' ), 10, 0 );

		if ( is_admin() ) {
			Ecowitt_Weather_Admin::init();
		}
	}

	/**
	 * Activation: seed defaults without overwriting existing settings.
	 */
	public static function activate() {
		if ( false === get_option( self::OPTION_NAME, false ) ) {
			$value = Ecowitt_Weather_API::defaults();
			add_option( self::OPTION_NAME, $value, '', 'no' );
		}

		Ecowitt_Weather_API::clear_all_cached_data();
		Ecowitt_Weather_Alerts::activate();
		if ( class_exists( 'Ecowitt_Weather_Badge' ) ) {
			Ecowitt_Weather_Badge::clear_cache();
		}
	}

	/**
	 * Deactivation: clear runtime caches; keep user settings.
	 */
	public static function deactivate() {
		Ecowitt_Weather_API::clear_all_cached_data();
		Ecowitt_Weather_Alerts::deactivate();
		if ( class_exists( 'Ecowitt_Weather_Badge' ) ) {
			Ecowitt_Weather_Badge::clear_cache();
		}
	}
}
