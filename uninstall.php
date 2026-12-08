<?php
/**
 * Uninstall: remove plugin data, including credentials, when explicitly removed.
 *
 * @package EcowittWeather
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$option_name = 'ecowitt_weather_settings';
$alert_option_name = 'ecowitt_weather_alerts';
$alert_state_name = 'ecowitt_weather_alert_state';
$alert_lock_name = 'ecowitt_weather_alert_lock';
$humidity_history_name = 'ecowitt_weather_indoor_humidity_history';

if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
	wp_clear_scheduled_hook( 'ecowitt_weather_check_alerts' );
}

delete_option( $option_name );
delete_option( $alert_option_name );
delete_option( $alert_state_name );
delete_option( $alert_lock_name );
delete_option( $humidity_history_name );
if ( function_exists( 'delete_metadata' ) ) {
	delete_metadata( 'user', 0, 'ecowitt_weather_alerts_subscribed', '', true );
}
delete_transient( 'ecowitt_weather_realtime_cache' );
delete_transient( 'ecowitt_weather_badge_png' );
delete_transient( 'ecowitt_weather_last_result' );
delete_transient( 'ecowitt_weather_test_result' );

// Multisite cleanup when uninstalling network-wide.
if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
	$sites = get_sites( array( 'number' => 0 ) );
	foreach ( $sites as $site ) {
		if ( function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) ) {
			switch_to_blog( (int) $site->blog_id );
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( 'ecowitt_weather_check_alerts' );
			}
			delete_option( $option_name );
			delete_option( $alert_option_name );
			delete_option( $alert_state_name );
			delete_option( $alert_lock_name );
			delete_option( $humidity_history_name );
			delete_transient( 'ecowitt_weather_realtime_cache' );
			delete_transient( 'ecowitt_weather_badge_png' );
			delete_transient( 'ecowitt_weather_last_result' );
			delete_transient( 'ecowitt_weather_test_result' );
			restore_current_blog();
		}
	}
}
