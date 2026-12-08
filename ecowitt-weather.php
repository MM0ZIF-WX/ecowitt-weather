<?php
/**
 * Plugin Name:       Ecowitt Weather
 * Plugin URI:        https://www.ecowitt.net
 * Description:       Displays Ecowitt.net weather sensors with per-sensor + all-sensor shortcodes, scalable radial + linear + battery gauges, scheduled email alerts, local/Ecowitt history trend charts, and public weather displays. Admin settings include API connection, device identity, location, alerts, and test connection.
 * Version:           1.2.8
 * Requires at least: 5.8
 * Requires PHP:     7.4
 * Author:           Marcus Hazel-McGown - MM0ZIF - https://mm0zif.radio
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ecowitt-weather
 * Update URI:        https://github.com/MM0ZIF-WX/ecowitt-weather
 *
 * @package EcowittWeather
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ECOWITT_WEATHER_VERSION', '1.2.8' );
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
require_once ECOWITT_WEATHER_PATH . 'includes/class-ecowitt-weather-blocks.php';
require_once ECOWITT_WEATHER_PATH . 'includes/class-ecowitt-weather-plugin.php';
require_once ECOWITT_WEATHER_PATH . 'includes/class-ecowitt-weather-updater.php';

/**
 * Boot the plugin.
 */
function ecowitt_weather_boot() {
	Ecowitt_Weather_Plugin::init();
	Ecowitt_Weather_Updater::init();
}
add_action( 'plugins_loaded', 'ecowitt_weather_boot' );

register_activation_hook( __FILE__, array( 'Ecowitt_Weather_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Ecowitt_Weather_Plugin', 'deactivate' ) );
