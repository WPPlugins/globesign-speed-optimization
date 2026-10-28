<?php
/**
 * Page cache: decides whether the current page may be cached and stores it.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Page_Cache {

	/** @var GSSO_Request|null */
	private static $request = null;

	/** @var bool Set at template_redirect, re-checked at store time. */
	private static $cacheable = false;

	public static function enabled() {
		return (bool) GSSO_Settings::get( 'page_cache' ) && ! GSSO_Conflicts::blocks( 'page_cache' );
	}

	public static function request() {
		if ( null === self::$request ) {
			$config        = GSSO_Request::load_config( GSSO_Config_File::path() );
			self::$request = new GSSO_Request( $config ? $config : GSSO_Config_File::build() );
		}
		return self::$request;
	}

	/**
	 * Compatibility mode: when the drop-in is not active (WP_CACHE off or another
	 * plugin owns advanced-cache.php) serve the cache from here instead. Slower
	 * than the drop-in but still skips the theme and all database queries for
	 * page content.
	 */
	public static function early_serve() {
		if ( defined( 'GSSO_DROPIN_LOADED' ) || ! self::enabled() || is_admin() ) {
			return;
		}
		$request = self::request();
		if ( ! $request->should_bypass() ) {
			$request->serve();
		}
	}

	/** Called on template_redirect: is this page a candidate for caching? */
	public static function evaluate() {
		self::$cacheable = false;

		if ( ! self::enabled() || self::request()->should_bypass() ) {
			return;
		}
		if ( is_user_logged_in() || is_admin() || is_preview() || is_search() || is_404() || is_feed()
			|| is_trackback() || is_robots() || is_customize_preview() || post_password_required() ) {
			return;
		}
		if ( function_exists( 'is_embed' ) && is_embed() ) {
			return;
		}
		if ( self::is_dynamic_commerce_page() ) {
			return;
		}
		if ( is_singular() && GSSO_Metabox::is_disabled( get_queried_object_id(), 'cache' ) ) {
			return;
		}

		self::$cacheable = true;
	}

	private static function is_dynamic_commerce_page() {
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			return true;
		}
		if ( function_exists( 'edd_is_checkout' ) && edd_is_checkout() ) {
			return true;
		}
		return false;
	}

	public static function is_cacheable() {
		return self::$cacheable;
	}

	/** Final checks on the finished response, then write it. */
	public static function maybe_store( $html ) {
		if ( ! self::$cacheable ) {
			return;
		}
		if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
			return;
		}
		if ( 200 !== http_response_code() ) {
			return;
		}
		if ( ! self::is_html_response() || ! self::looks_complete( $html ) ) {
			return;
		}

		$html .= "\n<!-- Cached by GlobeSign Speed Optimization on " . gmdate( 'Y-m-d H:i:s' ) . " UTC -->";

		$file = self::request()->cache_file();
		if ( ! GSSO_Filesystem::write( $file, $html ) ) {
			GSSO_Logger::error( 'Could not write cache file. Check that wp-content/cache is writable.' );
		}
	}

	private static function is_html_response() {
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) && false === stripos( $header, 'text/html' ) ) {
				return false;
			}
		}
		return true;
	}

	/** Never cache a truncated page, an error page or a non-HTML document. */
	public static function looks_complete( $html ) {
		if ( strlen( $html ) < 255 ) {
			return false;
		}
		if ( false === stripos( $html, '</html>' ) || false === stripos( $html, '<body' ) ) {
			return false;
		}
		if ( preg_match( '/<b>(Fatal error|Parse error|Warning)<\/b>:|There has been a critical error on this website/i', $html ) ) {
			return false;
		}
		return true;
	}
}
