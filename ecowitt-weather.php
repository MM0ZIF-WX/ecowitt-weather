<?php
/**
 * Plugin Name:       Ecowitt Weather
 * Plugin URI:        https://www.ecowitt.net
 * Description:       Displays Ecowitt.net sensor readings. Every sensor gets its own shortcode, plus an all-sensors shortcode. Admin settings hold Ecowitt API credentials, device identity, and latitude/longitude, with a test button that fetches the last set of records.
 * Version:           1.2.6
 * Requires at least: 5.8
 * Requires PHP:     7.4
 * Author:           Marcus Hazel-McGown - MM0ZIF - https://mm0zif.radio
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ecowitt-weather
 *
 * @package EcowittWeather
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ECOWITT_WEATHER_VERSION', '1.2.6' );
define( 'ECOWITT_WEATHER_FILE', __FILE__ );
define( 'ECOWITT_WEATHER_PATH', plugin_dir_path( __FILE__ ) );
define( 'ECOWITT_WEATHER_URL', plugin_dir_url( __FILE__ ) );

require_once ECOWITT_WEATHER_PATH . 'includes/class-ecowitt-weather-units.php';
require_once ECOWITT_WEATHER_PATH . 'includes/class-ecowitt-weather-api.php';
require_once ECOWITT_WEATHER_PATH . 'includes/class-ecowitt-weather-renderer.php';
require_once ECOWITT_WEATHER_PATH . 'includes/class-ecowitt-weather-shortcodes.php';
require_once ECOWITT_WEATHER_PATH . 'includes/class-ecowitt-weather-gauges.php';
require_once ECOWITT_WEATHER_PATH . 'includes/class-ecowitt-weather-admin.php';
require_once ECOWITT_WEATHER_PATH . 'includes/class-ecowitt-weather-alerts.php';
require_once ECOWITT_WEATHER_PATH . 'includes/class-ecowitt-weather-extras.php';
require_once ECOWITT_WEATHER_PATH . 'includes/class-ecowitt-weather-badge.php';
require_once ECOWITT_WEATHER_PATH . 'includes/class-ecowitt-weather-plugin.php';

/**
 * Boot the plugin.
 */
function ecowitt_weather_boot() {
	Ecowitt_Weather_Plugin::init();
}
add_action( 'plugins_loaded', 'ecowitt_weather_boot' );

register_activation_hook( __FILE__, array( 'Ecowitt_Weather_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Ecowitt_Weather_Plugin', 'deactivate' ) );
