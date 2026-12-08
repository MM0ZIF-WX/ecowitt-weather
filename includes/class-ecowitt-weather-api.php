<?php
/**
 * Ecowitt.net API v3 client.
 *
 * @package EcowittWeather
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches and normalises real-time data from Ecowitt.net.
 */
class Ecowitt_Weather_API {

	/**
	 * Ecowitt API base URL. Alternate Ecowitt domains can be used via filter.
	 */
	const API_BASE_URL = 'https://api.ecowitt.net/api/v3/';

	/**
	 * Real-time endpoint.
	 */
	const REAL_TIME_ENDPOINT = 'device/real_time';

	/**
	 * History endpoint.
	 */
	const HISTORY_ENDPOINT = 'device/history';

	/**
	 * Device list endpoint.
	 */
	const DEVICE_LIST_ENDPOINT = 'device/list';

	/**
	 * Available data groups endpoint.
	 */
	const CALLBACKS_ENDPOINT = 'device/callbacks';

	/**
	 * Device detail endpoint.
	 */
	const DEVICE_INFO_ENDPOINT = 'device/info';

	/**
	 * Transient key holding a cached successful real-time result.
	 */
	const CACHE_KEY = 'ecowitt_weather_realtime_cache';

	/**
	 * Transient key holding the most recent real-time attempt (success or failure).
	 */
	const LAST_RESULT_KEY = 'ecowitt_weather_last_result';

	/**
	 * Option/transient key used by the admin test output.
	 */
	const TEST_RESULT_KEY = 'ecowitt_weather_test_result';

	/**
	 * HTTP timeout in seconds.
	 */
	const HTTP_TIMEOUT = 20;

	/**
	 * Get plugin defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'application_key' => '',
			'api_key'         => '',
			'mac'             => '',
			'imei'            => '',
			'latitude'        => '',
			'longitude'       => '',
			'unit_system'     => 'imperial',
			'stale_after'     => 300,
			'cache_duration'  => 300,
		);
	}

	/**
	 * Get saved settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$option = Ecowitt_Weather_Plugin::OPTION_NAME;
		$saved  = function_exists( 'get_option' ) ? get_option( $option, array() ) : array();

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$settings = array_merge( self::defaults(), $saved );

		// Friendly aliases for callers that use shorter lat/lon names.
		if ( '' === trim( (string) $settings['latitude'] ) && isset( $saved['lat'] ) ) {
			$settings['latitude'] = $saved['lat'];
		}
		if ( '' === trim( (string) $settings['longitude'] ) && isset( $saved['lon'] ) ) {
			$settings['longitude'] = $saved['lon'];
		}

		return $settings;
	}

	/**
	 * Whether credentials and at least one device identifier are present.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		$settings = self::get_settings();

		return '' !== trim( (string) $settings['application_key'] )
			&& '' !== trim( (string) $settings['api_key'] )
			&& self::has_device_identifier( $settings );
	}

	/**
	 * Whether MAC or IMEI is set.
	 *
	 * @param array $settings Settings array.
	 * @return bool
	 */
	public static function has_device_identifier( $settings = null ) {
		if ( null === $settings ) {
			$settings = self::get_settings();
		}

		$mac  = isset( $settings['mac'] ) ? trim( (string) $settings['mac'] ) : '';
		$imei = isset( $settings['imei'] ) ? trim( (string) $settings['imei'] ) : '';

		return '' !== $mac || '' !== $imei;
	}

	/**
	 * Return saved latitude/longitude for weather features.
	 *
	 * Ecowitt real-time retrieval does not require these; they are stored for
	 * weather features. Empty strings are returned when unset.
	 *
	 * @return array{lat:string,lon:string,latitude:string,longitude:string}
	 */
	public static function get_location() {
		$settings = self::get_settings();
		$lat      = isset( $settings['latitude'] ) ? trim( (string) $settings['latitude'] ) : '';
		$lon      = isset( $settings['longitude'] ) ? trim( (string) $settings['longitude'] ) : '';

		return array(
			'lat'       => $lat,
			'lon'       => $lon,
			'latitude'  => $lat,
			'longitude' => $lon,
		);
	}

	/**
	 * Fetch real-time data, using a short cache unless forced.
	 *
	 * @param bool $force_refresh Bypass cache and request fresh data.
	 * @return array Normalised result. `success` is true only when Ecowitt returned code 0.
	 */
	public static function get_realtime( $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = function_exists( 'get_transient' ) ? get_transient( self::CACHE_KEY ) : false;
			if ( is_array( $cached ) && ! empty( $cached['success'] ) ) {
				return $cached;
			}
		}

		$result = self::request_realtime();

		if ( function_exists( 'set_transient' ) ) {
			$last_duration = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;
			set_transient( self::LAST_RESULT_KEY, $result, $last_duration );

			if ( ! empty( $result['success'] ) ) {
				$duration = self::get_cache_duration();
				if ( $duration > 0 ) {
					set_transient( self::CACHE_KEY, $result, $duration );
				}
			}
		}

		return $result;
	}

	/**
	 * Fetch fresh real-time data without touching caches.
	 *
	 * @return array
	 */
	public static function test_connection() {
		$result = self::get_realtime( true );
		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::TEST_RESULT_KEY, $result, 300 );
		}
		return $result;
	}

	/**
	 * Most recent attempt, whether it succeeded or failed.
	 *
	 * @return array
	 */
	public static function get_last_result() {
		if ( function_exists( 'get_transient' ) ) {
			$result = get_transient( self::LAST_RESULT_KEY );
			if ( is_array( $result ) ) {
				return $result;
			}
		}
		return array();
	}

	/**
	 * Last test result for the admin screen.
	 *
	 * @return array
	 */
	public static function get_test_result() {
		if ( function_exists( 'get_transient' ) ) {
			$result = get_transient( self::TEST_RESULT_KEY );
			if ( is_array( $result ) ) {
				return $result;
			}
		}
		return array();
	}

	/**
	 * Cached sensors from a successful result, falling back to the last result.
	 *
	 * @return array key => sensor record. Keys are dot-separated sensor paths.
	 */
	public static function get_cached_sensors() {
		if ( function_exists( 'get_transient' ) ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) && ! empty( $cached['sensors'] ) && is_array( $cached['sensors'] ) ) {
				return $cached['sensors'];
			}
		}

		$last = self::get_last_result();
		if ( ! empty( $last['success'] ) && ! empty( $last['sensors'] ) && is_array( $last['sensors'] ) ) {
			return $last['sensors'];
		}

		$test = self::get_test_result();
		if ( ! empty( $test['success'] ) && ! empty( $test['sensors'] ) && is_array( $test['sensors'] ) ) {
			return $test['sensors'];
		}

		return array();
	}

	/**
	 * Cached sensor keys.
	 *
	 * @return string[]
	 */
	public static function get_cached_sensor_keys() {
		return array_keys( self::get_cached_sensors() );
	}

	/**
	 * Clear cached API data.
	 */
	public static function clear_cache() {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( self::CACHE_KEY );
		}
	}

	/**
	 * Clear cached API data and last result.
	 */
	public static function clear_all_cached_data() {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( self::CACHE_KEY );
			delete_transient( self::LAST_RESULT_KEY );
			delete_transient( self::TEST_RESULT_KEY );
		}
	}

	/**
	 * Cache duration in seconds.
	 *
	 * @return int
	 */
	public static function get_cache_duration() {
		$settings = self::get_settings();
		$duration = isset( $settings['cache_duration'] ) ? (int) $settings['cache_duration'] : 300;
		$duration = max( 0, min( 3600, $duration ) );

		if ( function_exists( 'apply_filters' ) ) {
			$duration = (int) apply_filters( 'ecowitt_weather_cache_duration', $duration );
		}

		return max( 0, $duration );
	}

	/**
	 * Make a raw real-time API request.
	 *
	 * @return array
	 */
	public static function request_realtime() {
		$settings = self::get_settings();
		$app_key  = trim( (string) $settings['application_key'] );
		$api_key  = trim( (string) $settings['api_key'] );

		if ( '' === $app_key ) {
			return self::error_result( __( 'Missing Ecowitt application key.', 'ecowitt-weather' ), 40017 );
		}
		if ( '' === $api_key ) {
			return self::error_result( __( 'Missing Ecowitt API key.', 'ecowitt-weather' ), 40018 );
		}
		if ( ! self::has_device_identifier( $settings ) ) {
			return self::error_result( __( 'Missing device identifier. Enter a MAC address or IMEI.', 'ecowitt-weather' ), 40019 );
		}

		$query = array(
			'application_key' => $app_key,
			'api_key'         => $api_key,
			'call_back'       => 'all',
		);

		$mac = isset( $settings['mac'] ) ? trim( (string) $settings['mac'] ) : '';
		if ( '' !== $mac ) {
			$query['mac'] = $mac;
		}

		$imei = isset( $settings['imei'] ) ? trim( (string) $settings['imei'] ) : '';
		if ( '' !== $imei ) {
			$query['imei'] = $imei;
		}

		// Optional unit ids, settable by integrations. See Ecowitt API docs.
		foreach ( array( 'temp_unitid', 'pressure_unitid', 'wind_speed_unitid', 'rainfall_unitid', 'solar_irradiance_unitid', 'capacity_unitid' ) as $unit_param ) {
			if ( ! empty( $settings[ $unit_param ] ) ) {
				$query[ $unit_param ] = (int) $settings[ $unit_param ];
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$query = apply_filters( 'ecowitt_weather_real_time_query', $query, $settings );
		}

		$base_url = self::API_BASE_URL;
		if ( function_exists( 'apply_filters' ) ) {
			$base_url = apply_filters( 'ecowitt_weather_api_base_url', $base_url );
		}
		$endpoint = rtrim( (string) $base_url, '/' ) . '/' . self::REAL_TIME_ENDPOINT;

		if ( function_exists( 'add_query_arg' ) ) {
			$url = add_query_arg( $query, $endpoint );
		} else {
			$url = $endpoint . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
		}

		$timeout = self::HTTP_TIMEOUT;
		if ( function_exists( 'apply_filters' ) ) {
			$timeout = (int) apply_filters( 'ecowitt_weather_http_timeout', $timeout );
		}

		$request_args = array(
			'timeout'     => max( 1, $timeout ),
			'redirection' => 3,
			'user-agent'  => 'EcowittWeatherWordPress/' . ( defined( 'ECOWITT_WEATHER_VERSION' ) ? ECOWITT_WEATHER_VERSION : '1.0.0' ),
		);

		if ( ! function_exists( 'wp_remote_get' ) ) {
			return self::error_result( __( 'WordPress HTTP API is not available.', 'ecowitt-weather' ) );
		}

		$response = wp_remote_get( $url, $request_args );

		if ( is_wp_error( $response ) ) {
			$message = method_exists( $response, 'get_error_message' ) ? $response->get_error_message() : __( 'HTTP request failed.', 'ecowitt-weather' );
			/* translators: %s: HTTP error message. */
			return self::error_result( sprintf( __( 'Could not reach Ecowitt: %s', 'ecowitt-weather' ), $message ) );
		}

		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$body      = wp_remote_retrieve_body( $response );
		$decoded   = json_decode( (string) $body, true );

		if ( $http_code < 200 || $http_code >= 300 ) {
			$detail = '';
			if ( is_array( $decoded ) && ! empty( $decoded['msg'] ) ) {
				$detail = ' ' . sanitize_text_field( (string) $decoded['msg'] );
			}
			/* translators: 1: HTTP status code, 2: optional Ecowitt error detail. */
			$http_error_message = sprintf( __( 'Ecowitt returned HTTP %1$d.%2$s', 'ecowitt-weather' ), $http_code, $detail );
			return self::error_result(
				$http_error_message,
				is_array( $decoded ) && ! empty( $decoded['code'] ) ? (int) $decoded['code'] : $http_code,
				is_array( $decoded ) ? $decoded : null,
				(string) $body
			);
		}

		if ( ! is_array( $decoded ) ) {
			return self::error_result( __( 'Ecowitt returned invalid JSON.', 'ecowitt-weather' ), -1, null, (string) $body );
		}

		$api_code = isset( $decoded['code'] ) ? (int) $decoded['code'] : -1;
		$api_msg  = isset( $decoded['msg'] ) ? self::scrub_secrets( sanitize_text_field( (string) $decoded['msg'] ) ) : '';

		if ( 0 !== $api_code ) {
			/* translators: %d: Ecowitt API result code. */
			$api_error_message = sprintf( __( 'Ecowitt API error %d.', 'ecowitt-weather' ), $api_code );
			return self::error_result(
				'' !== $api_msg ? $api_msg : $api_error_message,
				$api_code,
				$decoded,
				(string) $body
			);
		}

		$data     = isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? self::scrub_secrets( $decoded['data'] ) : array();
		$sensors  = self::extract_sensors( $data );
		$fetched  = time();
		$api_time = isset( $decoded['time'] ) ? $decoded['time'] : null;

		return array(
			'success'     => true,
			'code'        => $api_code,
			'msg'         => '' !== $api_msg ? $api_msg : 'success',
			'time'        => $api_time,
			'fetched_at'  => $fetched,
			'data'        => $data,
			'sensors'     => $sensors,
			'sensor_keys' => array_keys( $sensors ),
			'raw'         => self::scrub_secrets( $decoded ),
			'error'       => '',
		);
	}

	/**
	 * Build a normalised error result.
	 *
	 * @param string     $message Error message.
	 * @param int        $code    Ecowitt or HTTP code.
	 * @param array|null $raw     Decoded raw response if any.
	 * @param string     $body    Raw response body if any.
	 * @return array
	 */
	private static function error_result( $message, $code = -1, $raw = null, $body = '' ) {
		$message = self::scrub_secrets( (string) $message );

		return array(
			'success'     => false,
			'code'        => (int) $code,
			'msg'         => $message,
			'error'       => $message,
			'time'        => null,
			'fetched_at'  => time(),
			'data'        => array(),
			'sensors'     => array(),
			'sensor_keys' => array(),
			'raw'         => self::scrub_secrets( $raw ),
			'body'        => '' !== $body ? self::scrub_secrets( (string) $body ) : '',
		);
	}

	/**
	 * Best-effort scrubbing before any API response retention/output.
	 *
	 * Request URLs (which contain keys) are never returned. This scrubs raw
	 * responses only if Ecowitt ever echoes credentials in a diagnostic payload.
	 *
	 * @param mixed $value Value to scrub.
	 * @return mixed
	 */
	private static function scrub_secrets( $value ) {
		if ( is_array( $value ) ) {
			$scrubbed = array();
			foreach ( $value as $key => $item ) {
				$scrubbed[ $key ] = self::scrub_secrets( $item );
			}
			return $scrubbed;
		}

		if ( ! is_string( $value ) ) {
			return $value;
		}

		$settings = self::get_settings();
		foreach ( array( 'application_key', 'api_key' ) as $key ) {
			$secret = isset( $settings[ $key ] ) ? trim( (string) $settings[ $key ] ) : '';
			if ( '' !== $secret ) {
				$value = str_replace( $secret, '[redacted]', $value );
			}
		}
		return $value;
	}

	/**
	 * Flatten Ecowitt real-time `data` into sensor records keyed by dot path.
	 *
	 * Leaves are arrays containing `value`, `unit`, `time`. Values are kept in
	 * their original scalar form; rendering escapes output. Non-sensor scalar
	 * fields are ignored.
	 *
	 * @param array  $data   Ecowitt `data` array.
	 * @param string $prefix Current dot-separated key prefix.
	 * @return array
	 */
	public static function extract_sensors( array $data, $prefix = '' ) {
		$sensors = array();

		foreach ( $data as $key => $value ) {
			$key = (string) $key;
			if ( '' === $key ) {
				continue;
			}

			$path = '' === $prefix ? $key : $prefix . '.' . $key;

			if ( ! is_array( $value ) ) {
				continue;
			}

			if ( array_key_exists( 'value', $value ) || array_key_exists( 'unit', $value ) || array_key_exists( 'time', $value ) ) {
				$sensor_value = array_key_exists( 'value', $value ) ? $value['value'] : '';
				if ( null === $sensor_value ) {
					$sensor_value = '';
				} elseif ( ! is_scalar( $sensor_value ) ) {
					$sensor_value = '';
				}

				$sensors[ $path ] = array(
					'key'   => $path,
					'value' => $sensor_value,
					'unit'  => isset( $value['unit'] ) && is_scalar( $value['unit'] ) ? (string) $value['unit'] : '',
					'time'  => isset( $value['time'] ) && is_scalar( $value['time'] ) ? (string) $value['time'] : '',
					'raw'   => $value,
				);
				continue;
			}

			$children = self::extract_sensors( $value, $path );
			if ( ! empty( $children ) ) {
				$sensors = array_merge( $sensors, $children );
			}
		}

		ksort( $sensors );
		return $sensors;
	}

	/**
	 * Fetch historical device data from Ecowitt `device/history`.
	 *
	 * Required `$args`: `start_date`, `end_date`, `call_back`.
	 * Optional `$args`: `cycle_type`, `mac`, `imei`, `pressure_unitid`, `temp_unitid`, etc.
	 *
	 * @param array $args History request arguments.
	 * @return array Normalised envelope. Successful empty history has `data: array()`; errors use `error`.
	 */
	public static function get_history( array $args = array() ) {
		$settings = self::get_settings();
		$app_key  = trim( (string) $settings['application_key'] );
		$api_key  = trim( (string) $settings['api_key'] );

		if ( '' === $app_key ) {
			return self::error_result( __( 'Missing Ecowitt application key.', 'ecowitt-weather' ), 40017 );
		}
		if ( '' === $api_key ) {
			return self::error_result( __( 'Missing Ecowitt API key.', 'ecowitt-weather' ), 40018 );
		}

		$saved_mac  = isset( $settings['mac'] ) ? trim( (string) $settings['mac'] ) : '';
		$saved_imei = isset( $settings['imei'] ) ? trim( (string) $settings['imei'] ) : '';
		$mac        = isset( $args['mac'] ) && '' !== trim( (string) $args['mac'] ) ? trim( (string) $args['mac'] ) : $saved_mac;
		$imei       = isset( $args['imei'] ) && '' !== trim( (string) $args['imei'] ) ? trim( (string) $args['imei'] ) : $saved_imei;

		if ( '' === $mac && '' === $imei ) {
			return self::error_result( __( 'Missing device identifier. Enter a MAC address or IMEI.', 'ecowitt-weather' ), 40019 );
		}

		$start_date = isset( $args['start_date'] ) ? trim( (string) $args['start_date'] ) : '';
		$end_date   = isset( $args['end_date'] ) ? trim( (string) $args['end_date'] ) : '';
		$call_back  = isset( $args['call_back'] ) ? trim( (string) $args['call_back'] ) : '';
		$cycle_type = isset( $args['cycle_type'] ) && '' !== trim( (string) $args['cycle_type'] ) ? trim( (string) $args['cycle_type'] ) : 'auto';

		if ( '' === $start_date ) {
			return self::error_result( __( 'Missing history start date.', 'ecowitt-weather' ) );
		}
		if ( '' === $end_date ) {
			return self::error_result( __( 'Missing history end date.', 'ecowitt-weather' ) );
		}
		if ( '' === $call_back ) {
			return self::error_result( __( 'Missing history call_back field selection.', 'ecowitt-weather' ) );
		}

		$query = array(
			'application_key' => $app_key,
			'api_key'         => $api_key,
			'start_date'      => $start_date,
			'end_date'        => $end_date,
			'call_back'       => $call_back,
			'cycle_type'      => $cycle_type,
		);

		if ( '' !== $mac ) {
			$query['mac'] = $mac;
		}
		if ( '' !== $imei ) {
			$query['imei'] = $imei;
		}

		// Optional Ecowitt unit IDs. Returned `unit` values are also converted in `history_series()`.
		foreach ( array( 'temp_unitid', 'pressure_unitid', 'wind_speed_unitid', 'rainfall_unitid', 'solar_irradiance_unitid', 'capacity_unitid' ) as $unit_param ) {
			if ( isset( $args[ $unit_param ] ) && '' !== (string) $args[ $unit_param ] && 0 !== (int) $args[ $unit_param ] ) {
				$query[ $unit_param ] = (int) $args[ $unit_param ];
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$query = apply_filters( 'ecowitt_weather_history_query', $query, $args, $settings );
		}

		$result = self::request( self::HISTORY_ENDPOINT, $query );
		if ( ! empty( $result['success'] ) ) {
			$result['fetched_at'] = time();
		}
		return $result;
	}

	/**
	 * Convert an Ecowitt history series at a dot-separated field path to timestamped samples.
	 *
	 * @param array  $data        Ecowitt history `data`.
	 * @param string $field       Dot-separated field, e.g. `pressure.relative`.
	 * @param string $target_unit Optional output unit (`hPa`, `%`, `km`, etc.). Empty preserves numeric source value.
	 * @param string $quantity    Unit quantity for conversion (`pressure`, `distance`, `temperature`, etc.).
	 * @return array[] `[ timestamp, value ]` samples; invalid, missing, `"-"`, and null readings are omitted.
	 */
	public static function history_series_at( array $data, $field, $target_unit = '', $quantity = '' ) {
		$series = self::history_path( $data, $field );
		return self::history_series( $series, $target_unit, $quantity );
	}

	/**
	 * Convert one Ecowitt `{ unit, list }` history series to timestamped samples.
	 *
	 * @param array  $series      Ecowitt series. `list` may contain `"-"`, null, invalid values, or be empty.
	 * @param string $target_unit Optional output unit. Source unit is read from `series.unit`.
	 * @param string $quantity    Unit quantity for conversion. Required when `$target_unit` is non-empty.
	 * @return array[] `[ timestamp, value ]` samples sorted by timestamp.
	 */
	public static function history_series( array $series, $target_unit = '', $quantity = '' ) {
		$target_unit = trim( (string) $target_unit );
		$quantity    = trim( (string) $quantity );
		if ( '' !== $target_unit && '' === $quantity ) {
			return array();
		}

		$list = isset( $series['list'] ) && is_array( $series['list'] ) ? $series['list'] : array();
		if ( empty( $list ) ) {
			return array();
		}

		$source_unit = isset( $series['unit'] ) && is_scalar( $series['unit'] ) ? trim( (string) $series['unit'] ) : '';
		$samples     = array();

		foreach ( $list as $timestamp_raw => $value_raw ) {
			$timestamp = self::history_timestamp( $timestamp_raw );
			$value     = self::history_number( $value_raw );
			if ( null === $timestamp || null === $value ) {
				continue;
			}

			if ( '' === $target_unit ) {
				$converted = $value;
			} else {
				if ( '' === $source_unit ) {
					continue;
				}
				$converted = null;
				if ( class_exists( 'Ecowitt_Weather_Units' ) ) {
					$converted = Ecowitt_Weather_Units::convert_value( $value, $source_unit, $target_unit, $quantity );
				}
				if ( null === $converted || ! self::history_finite( $converted ) || ! is_numeric( $converted ) ) {
					continue;
				}
				$converted = (float) $converted;
			}

			// Same timestamp readings are not duplicated; the last valid returned reading wins.
			$samples[ (string) $timestamp ] = array( $timestamp, $converted );
		}

		$samples = array_values( $samples );
		usort(
			$samples,
			function ( $a, $b ) {
				if ( $a[0] === $b[0] ) {
					return 0;
				}
				return $a[0] < $b[0] ? -1 : 1;
			}
		);
		return $samples;
	}

	/**
	 * Read an array at a dot-separated path.
	 *
	 * @param array  $data  Source data.
	 * @param string $field Dot-separated field.
	 * @return array
	 */
	private static function history_path( array $data, $field ) {
		$current = $data;
		$parts   = explode( '.', (string) $field );
		foreach ( $parts as $part ) {
			if ( '' === $part || ! is_array( $current ) || ! array_key_exists( $part, $current ) ) {
				return array();
			}
			$current = $current[ $part ];
		}
		return is_array( $current ) ? $current : array();
	}

	/**
	 * Valid Unix timestamp from an Ecowitt list key, or a readable timestamp.
	 *
	 * @param mixed $value Timestamp.
	 * @return int|null
	 */
	private static function history_timestamp( $value ) {
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$raw = trim( (string) $value );
		if ( '' === $raw || '-' === $raw ) {
			return null;
		}
		if ( is_numeric( $raw ) ) {
			$timestamp = (int) $raw;
			return $timestamp > 0 ? $timestamp : null;
		}
		if ( function_exists( 'strtotime' ) ) {
			$timestamp = strtotime( $raw );
			if ( false !== $timestamp && $timestamp > 0 ) {
				return (int) $timestamp;
			}
		}
		return null;
	}

	/**
	 * Valid numeric reading. `"-"`, null, invalid, NAN, and INF are unknown, not zero.
	 *
	 * @param mixed $value Value.
	 * @return float|null
	 */
	private static function history_number( $value ) {
		if ( ! is_scalar( $value ) || ! is_numeric( $value ) ) {
			return null;
		}
		$number = (float) $value;
		return self::history_finite( $number ) ? $number : null;
	}

	/**
	 * PHP 7.4-compatible finite check.
	 *
	 * @param float $value Number.
	 * @return bool
	 */
	private static function history_finite( $value ) {
		if ( ! is_numeric( $value ) ) {
			return false;
		}
		if ( function_exists( 'is_finite' ) ) {
			return is_finite( (float) $value );
		}
		return abs( (float) $value ) !== INF;
	}


	/**
	 * Fetch account device list from Ecowitt (for admin diagnostics / discovery).
	 *
	 * @param int $limit Devices per page.
	 * @param int $page  Page number.
	 * @return array
	 */
	public static function get_device_list( $limit = 50, $page = 1 ) {
		$settings = self::get_settings();
		if ( '' === trim( (string) $settings['application_key'] ) || '' === trim( (string) $settings['api_key'] ) ) {
			return self::error_result( __( 'Application key and API key are required.', 'ecowitt-weather' ) );
		}

		$query = array(
			'application_key' => trim( (string) $settings['application_key'] ),
			'api_key'         => trim( (string) $settings['api_key'] ),
			'limit'           => max( 1, (int) $limit ),
			'page'            => max( 1, (int) $page ),
		);

		return self::request( self::DEVICE_LIST_ENDPOINT, $query );
	}

	/**
	 * Fetch which sensor groups/fields are available for the device.
	 *
	 * @return array
	 */
	public static function get_available_callbacks() {
		$settings = self::get_settings();
		if ( '' === trim( (string) $settings['application_key'] ) || '' === trim( (string) $settings['api_key'] ) ) {
			return self::error_result( __( 'Application key and API key are required.', 'ecowitt-weather' ) );
		}
		if ( ! self::has_device_identifier( $settings ) ) {
			return self::error_result( __( 'Missing device identifier. Enter a MAC address or IMEI.', 'ecowitt-weather' ) );
		}

		$query = array(
			'application_key' => trim( (string) $settings['application_key'] ),
			'api_key'         => trim( (string) $settings['api_key'] ),
		);

		$mac = isset( $settings['mac'] ) ? trim( (string) $settings['mac'] ) : '';
		if ( '' !== $mac ) {
			$query['mac'] = $mac;
		}
		$imei = isset( $settings['imei'] ) ? trim( (string) $settings['imei'] ) : '';
		if ( '' !== $imei ) {
			$query['imei'] = $imei;
		}

		return self::request( self::CALLBACKS_ENDPOINT, $query );
	}

	/**
	 * Generic Ecowitt GET request returning a normalised envelope.
	 *
	 * @param string $endpoint Endpoint path relative to base.
	 * @param array  $query    Query parameters.
	 * @return array
	 */
	private static function request( $endpoint, array $query ) {
		$base_url = self::API_BASE_URL;
		if ( function_exists( 'apply_filters' ) ) {
			$base_url = apply_filters( 'ecowitt_weather_api_base_url', $base_url );
		}
		$url = rtrim( (string) $base_url, '/' ) . '/' . ltrim( $endpoint, '/' );

		if ( function_exists( 'add_query_arg' ) ) {
			$url = add_query_arg( $query, $url );
		} else {
			$url = $url . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
		}

		if ( ! function_exists( 'wp_remote_get' ) ) {
			return self::error_result( __( 'WordPress HTTP API is not available.', 'ecowitt-weather' ) );
		}

		$response = wp_remote_get( $url, array( 'timeout' => self::HTTP_TIMEOUT ) );

		if ( is_wp_error( $response ) ) {
			$message = method_exists( $response, 'get_error_message' ) ? $response->get_error_message() : __( 'HTTP request failed.', 'ecowitt-weather' );
			return self::error_result( $message );
		}

		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$body    = wp_remote_retrieve_body( $response );
		$decoded = json_decode( (string) $body, true );

		if ( $http_code < 200 || $http_code >= 300 ) {
			$detail = '';
			if ( is_array( $decoded ) && ! empty( $decoded['msg'] ) ) {
				$detail = ' ' . sanitize_text_field( (string) $decoded['msg'] );
			}
			/* translators: 1: HTTP status code, 2: optional Ecowitt error detail. */
			$http_error_message = sprintf( __( 'Ecowitt returned HTTP %1$d.%2$s', 'ecowitt-weather' ), $http_code, $detail );
			return self::error_result(
				$http_error_message,
				is_array( $decoded ) && ! empty( $decoded['code'] ) ? (int) $decoded['code'] : $http_code,
				is_array( $decoded ) ? $decoded : null,
				(string) $body
			);
		}

		if ( ! is_array( $decoded ) ) {
			return self::error_result( __( 'Ecowitt returned invalid JSON.', 'ecowitt-weather' ), -1, null, (string) $body );
		}

		$code = isset( $decoded['code'] ) ? (int) $decoded['code'] : -1;
		$msg  = isset( $decoded['msg'] ) ? self::scrub_secrets( sanitize_text_field( (string) $decoded['msg'] ) ) : '';

		if ( 0 !== $code ) {
			/* translators: %d: Ecowitt API result code. */
			$api_error_message = sprintf( __( 'Ecowitt API error %d.', 'ecowitt-weather' ), $code );
			return self::error_result( '' !== $msg ? $msg : $api_error_message, $code, $decoded );
		}

		return array(
			'success' => true,
			'code'    => $code,
			'msg'     => $msg,
			'data'    => isset( $decoded['data'] ) ? self::scrub_secrets( $decoded['data'] ) : array(),
			'raw'     => self::scrub_secrets( $decoded ),
			'error'   => '',
		);
	}
}
