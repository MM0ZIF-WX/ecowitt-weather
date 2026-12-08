<?php
/**
 * Dynamically generated PNG weather badge for forum signatures.
 *
 * @package EcowittWeather
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public PNG badge + shortcode + shortcode URL helper.
 */
class Ecowitt_Weather_Badge {

	/**
	 * Shortcode tag.
	 */
	const SHORTCODE = 'ecowitt_weather_badge';

	/**
	 * Public admin-post action. `admin_post_nopriv_` makes it available logged out.
	 */
	const ACTION = 'ecowitt_weather_badge';

	/**
	 * Transient key for generated PNG.
	 */
	const CACHE_KEY = 'ecowitt_weather_badge_png';

	/**
	 * Cache duration in seconds.
	 */
	const CACHE_DURATION = 300;

	/**
	 * Badge width.
	 */
	const WIDTH = 480;

	/**
	 * Badge height.
	 */
	const HEIGHT = 150;

	/**
	 * Register routes + shortcode.
	 */
	public static function init() {
		if ( function_exists( 'add_shortcode' ) && ! shortcode_exists( self::SHORTCODE ) ) {
			add_shortcode( self::SHORTCODE, array( __CLASS__, 'render_shortcode' ) );
		}
		if ( function_exists( 'add_shortcode' ) && ! shortcode_exists( 'ecowitt_badge' ) ) {
			add_shortcode( 'ecowitt_badge', array( __CLASS__, 'render_shortcode' ) );
		}
		if ( function_exists( 'add_action' ) ) {
			add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'render_http_badge' ) );
			add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'render_http_badge' ) );
		}
	}

	/**
	 * Public badge URL for forum signatures.
	 *
	 * @return string
	 */
	public static function badge_url() {
		$base = function_exists( 'admin_url' ) ? admin_url( 'admin-post.php' ) : 'admin-post.php';
		$url  = $base . '?action=' . self::ACTION;
		if ( function_exists( 'apply_filters' ) ) {
			$url = apply_filters( 'ecowitt_weather_badge_url', $url );
		}
		return (string) $url;
	}

	/**
	 * `[ecowitt_weather_badge]` / `[ecowitt_badge]`.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_shortcode( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'class' => '',
				'alt'   => __( 'Ecowitt Weather current conditions', 'ecowitt-weather' ),
				'label' => '',
				'width' => (string) self::WIDTH,
				'height' => (string) self::HEIGHT,
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		$url = self::badge_url();
		if ( '' !== trim( (string) $atts['label'] ) ) {
			// `label` is a convenience alias for alt text, not text baked into the image.
			$atts['alt'] = $atts['label'];
		}

		$classes = array( 'ecowitt-weather-badge' );
		if ( '' !== trim( (string) $atts['class'] ) ) {
			$classes[] = sanitize_html_class( (string) $atts['class'] );
		}

		$width  = max( 1, (int) $atts['width'] );
		$height = max( 1, (int) $atts['height'] );

		return '<img class="' . esc_attr( implode( ' ', array_map( 'sanitize_html_class', $classes ) ) ) . '" src="' . esc_url( $url ) . '" width="' . esc_attr( (string) $width ) . '" height="' . esc_attr( (string) $height ) . '" alt="' . esc_attr( (string) $atts['alt'] ) . '" />';
	}

	/**
	 * Send raw PNG response. No login required; no credentials are exposed.
	 */
	public static function render_http_badge() {
		$force_refresh = isset( $_GET['refresh'] ) && current_user_can( 'manage_options' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only image refresh for admins; no state change.
		$png = self::render_png( $force_refresh );

		if ( null === $png || '' === $png ) {
			if ( function_exists( 'status_header' ) ) {
				status_header( 503 );
			}
			if ( function_exists( 'nocache_headers' ) ) {
				nocache_headers();
			}
			header( 'Content-Type: text/plain; charset=UTF-8' );
			echo esc_html__( 'PNG badge requires PHP GD; PNG generation failed.', 'ecowitt-weather' );
			exit;
		}

		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		header( 'Content-Type: image/png' );
		header( 'Content-Length: ' . strlen( $png ) );
		header( 'Cache-Control: public, max-age=300, s-maxage=300' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: inline; filename="ecowitt-weather.png"' );
		echo $png; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw PNG bytes, not HTML.
		exit;
	}

	/**
	 * Generate PNG bytes. Returns null when PHP GD is unavailable or rendering fails.
	 *
	 * @param bool $force_refresh Bypass cache.
	 * @return string|null
	 */
	public static function render_png( $force_refresh = false ) {
		if ( ! self::gd_available() ) {
			return null;
		}

		$cache_available = function_exists( 'get_transient' ) && function_exists( 'set_transient' );
		if ( ! $force_refresh && $cache_available ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}
		}

		$image = imagecreatetruecolor( self::WIDTH, self::HEIGHT );
		if ( ! is_resource( $image ) && ! ( is_object( $image ) && 'GdImage' === get_class( $image ) ) ) {
			return null;
		}

		$background = imagecolorallocate( $image, 11, 45, 62 );
		$panel      = imagecolorallocate( $image, 17, 64, 84 );
		$accent     = imagecolorallocate( $image, 78, 195, 247 );
		$white      = imagecolorallocate( $image, 245, 250, 252 );
		$muted      = imagecolorallocate( $image, 190, 220, 230 );

		imagefilledrectangle( $image, 0, 0, self::WIDTH - 1, self::HEIGHT - 1, $background );
		imagefilledrectangle( $image, 0, 0, self::WIDTH - 1, 32, $panel );
		imagefilledrectangle( $image, 0, 32, self::WIDTH - 1, 34, $accent );
		imagerectangle( $image, 1, 1, self::WIDTH - 2, self::HEIGHT - 2, $accent );

		$sensors = class_exists( 'Ecowitt_Weather_Extras' ) ? Ecowitt_Weather_Extras::sensors() : array();
		$conditions = class_exists( 'Ecowitt_Weather_Extras' ) ? Ecowitt_Weather_Extras::current_conditions( $sensors ) : '';
		if ( '' === $conditions ) {
			$conditions = __( 'Weather data unavailable', 'ecowitt-weather' );
		}

		$details = array();
		if ( class_exists( 'Ecowitt_Weather_Extras' ) ) {
			$temp = Ecowitt_Weather_Extras::temperature_c( $sensors, 'outdoor.temperature' );
			$dew  = Ecowitt_Weather_Extras::temperature_c( $sensors, 'outdoor.dew_point' );
			if ( null !== $temp && null !== $dew ) {
				$details[] = sprintf( __( 'Cloud base %s m', 'ecowitt-weather' ), Ecowitt_Weather_Extras::format_number( Ecowitt_Weather_Extras::cloud_base_estimate_m( $temp, $dew ), 0 ) );
			}

			$current_pressure = Ecowitt_Weather_Extras::current_pressure_hpa( $sensors );
			if ( null !== $current_pressure ) {
				$history = Ecowitt_Weather_Extras::pressure_history();
				$trend = Ecowitt_Weather_Extras::pressure_trend( $history, Ecowitt_Weather_Extras::TREND_WINDOW_SECONDS, Ecowitt_Weather_Extras::TREND_STEADY_THRESHOLD_HPA, time(), $current_pressure );
				if ( 'unknown' !== $trend['status'] ) {
					$details[] = sprintf( __( 'Pressure %s', 'ecowitt-weather' ), $trend['status'] );
				}
			}
		}

		$detail_line = ! empty( $details ) ? implode( ' • ', $details ) : __( 'Ecowitt Weather • weather station badge', 'ecowitt-weather' );

		self::draw_text( $image, 12, 14, 8, $white, __( 'Ecowitt Weather', 'ecowitt-weather' ), true );
		self::draw_text( $image, 18, 16, 48, $white, self::truncate( $conditions, 44 ), true );
		self::draw_text( $image, 11, 16, 82, $muted, self::truncate( $detail_line, 62 ) );
		self::draw_text( $image, 10, 16, 108, $muted, self::truncate( __( 'Dynamic PNG for forum signatures • readings from your Ecowitt station', 'ecowitt-weather' ), 70 ) );
		self::draw_text( $image, 10, 16, 128, $muted, self::truncate( self::badge_url(), 72 ) );

		ob_start();
		$ok = imagepng( $image );
		$png = ob_get_clean();
		imagedestroy( $image );

		if ( ! $ok || ! is_string( $png ) || '' === $png ) {
			return null;
		}

		if ( $cache_available ) {
			set_transient( self::CACHE_KEY, $png, self::CACHE_DURATION );
		}
		return $png;
	}

	/**
	 * Clear generated badge cache.
	 */
	public static function clear_cache() {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( self::CACHE_KEY );
		}
	}

	/**
	 * Whether PHP GD rendering is available.
	 *
	 * @return bool
	 */
	private static function gd_available() {
		return extension_loaded( 'gd' )
			&& function_exists( 'imagecreatetruecolor' )
			&& function_exists( 'imagecolorallocate' )
			&& function_exists( 'imagefilledrectangle' )
			&& function_exists( 'imagepng' );
	}

	/**
	 * Draw text with TrueType when available, otherwise GD's built-in font.
	 *
	 * @param resource|object $image GD image.
	 * @param int    $size Font size.
	 * @param int    $x X.
	 * @param int    $y Top-ish Y.
	 * @param int    $color Color.
	 * @param string $text Text.
	 * @param bool   $bold Bold when TTF.
	 */
	private static function draw_text( $image, $size, $x, $y, $color, $text, $bold = false ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return;
		}

		$font = self::font_path( $bold );
		if ( '' !== $font && function_exists( 'imagettftext' ) ) {
			imagettftext( $image, $size, 0, $x, $y + $size, $color, $font, $text );
			return;
		}

		$font_size = max( 1, min( 5, (int) round( $size / 3 ) ) );
		if ( function_exists( 'imagestring' ) ) {
			imagestring( $image, $font_size, $x, $y, self::ascii_fallback( $text ), $color );
		}
	}

	/**
	 * Find a readable TTF font.
	 *
	 * @param bool $bold Bold.
	 * @return string
	 */
	private static function font_path( $bold = false ) {
		$font_name = $bold ? 'Arial Bold.ttf' : 'Arial.ttf';
		$candidates = array(
			'C:\\Windows\\Fonts\\' . ( $bold ? 'arialbd.ttf' : 'arial.ttf' ),
			'C:\\Windows\\Fonts\\' . ( $bold ? 'segoeuib.ttf' : 'segoeui.ttf' ),
			'/usr/share/fonts/truetype/dejavu/DejaVuSans' . ( $bold ? '-Bold' : '' ) . '.ttf',
			'/usr/share/fonts/truetype/liberation2/LiberationSans-' . ( $bold ? 'Bold' : 'Regular' ) . '.ttf',
			'/usr/share/fonts/truetype/liberation/LiberationSans-' . ( $bold ? 'Bold' : 'Regular' ) . '.ttf',
			'/usr/share/fonts/truetype/freefont/FreeSans' . ( $bold ? 'Bold' : '' ) . '.ttf',
			'/usr/share/fonts/dejavu/DejaVuSans' . ( $bold ? '-Bold' : '' ) . '.ttf',
			$font_name,
		);
		foreach ( $candidates as $candidate ) {
			if ( is_readable( $candidate ) ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * Truncate by characters where mbstring exists, otherwise bytes.
	 *
	 * @param string $text Text.
	 * @param int    $length Max.
	 * @return string
	 */
	private static function truncate( $text, $length ) {
		$text = preg_replace( '/\s+/', ' ', trim( (string) $text ) );
		if ( null === $text ) {
			$text = trim( (string) $text );
		}
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $text ) <= $length ) {
				return $text;
			}
			return mb_substr( $text, 0, max( 1, $length - 1 ) ) . '…';
		}
		if ( strlen( $text ) <= $length ) {
			return $text;
		}
		return substr( $text, 0, max( 1, $length - 1 ) ) . '…';
	}

	/**
	 * Built-in GD fallback cannot render UTF-8; replace common symbols.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function ascii_fallback( $text ) {
		$replacements = array(
			'°' => '',
			'—' => '-',
			'•' => '-',
			'…' => '...',
			'²' => '2',
			'‘' => "'",
			'’' => "'",
			'“' => '"',
			'”' => '"',
		);
		$text = strtr( (string) $text, $replacements );
		return preg_replace( '/[^\x20-\x7E]/', '?', $text );
	}
}
