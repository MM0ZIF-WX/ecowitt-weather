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

delete_option( $option_name );
delete_transient( 'ecowitt_weather_realtime_cache' );
delete_transient( 'ecowitt_weather_last_result' );
delete_transient( 'ecowitt_weather_test_result' );

// Multisite cleanup when uninstalling network-wide.
if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
	$sites = get_sites( array( 'number' => 0 ) );
	foreach ( $sites as $site ) {
		if ( function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) ) {
			switch_to_blog( (int) $site->blog_id );
			delete_option( $option_name );
			delete_transient( 'ecowitt_weather_realtime_cache' );
			delete_transient( 'ecowitt_weather_last_result' );
			delete_transient( 'ecowitt_weather_test_result' );
			restore_current_blog();
		}
	}
}
