<?php
/**
 * Uninstall: remove plugin data, including credentials, when explicitly removed.
 *
 * @package EcowittWeather
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$option_name         = 'ecowitt_weather_settings';
$alert_option_name   = 'ecowitt_weather_alerts';
$alert_state_name    = 'ecowitt_weather_alert_state';
$alert_lock_name     = 'ecowitt_weather_alert_lock';
$humidity_history_name = 'ecowitt_weather_indoor_humidity_history';
$auto_update_name    = 'ecowitt_weather_auto_update';

if ( ! class_exists( 'Ecowitt_Weather_Updater' ) && file_exists( __DIR__ . '/includes/class-ecowitt-weather-updater.php' ) ) {
	require_once __DIR__ . '/includes/class-ecowitt-weather-updater.php';
}

/**
 * Remove per-site Ecowitt Weather data.
 */
function ecowitt_weather_uninstall_site() {
	global $option_name, $alert_option_name, $alert_state_name, $alert_lock_name, $humidity_history_name, $auto_update_name;

	if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
		wp_clear_scheduled_hook( 'ecowitt_weather_check_alerts' );
	}

	delete_option( $option_name );
	delete_option( $alert_option_name );
	delete_option( $alert_state_name );
	delete_option( $alert_lock_name );
	delete_option( $humidity_history_name );
	delete_option( $auto_update_name );
	delete_transient( 'ecowitt_weather_realtime_cache' );
	delete_transient( 'ecowitt_weather_badge_png' );
	delete_transient( 'ecowitt_weather_last_result' );
	delete_transient( 'ecowitt_weather_test_result' );

	if ( class_exists( 'Ecowitt_Weather_Updater' ) ) {
		Ecowitt_Weather_Updater::clear_cache();
	}
}

ecowitt_weather_uninstall_site();

if ( function_exists( 'delete_metadata' ) ) {
	delete_metadata( 'user', 0, 'ecowitt_weather_alerts_subscribed', '', true );
}

// Multisite cleanup when uninstalling network-wide.
if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
	$sites = get_sites( array( 'number' => 0 ) );
	foreach ( $sites as $site ) {
		if ( function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) ) {
			switch_to_blog( (int) $site->blog_id );
			ecowitt_weather_uninstall_site();
			restore_current_blog();
		}
	}
}
