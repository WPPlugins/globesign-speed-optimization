<?php
/**
 * Settings storage, defaults and sanitization.
 *
 * Defaults are deliberately conservative: everything that is safe on virtually
 * every site is ON, everything that can change how scripts/styles execute is OFF.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Settings {

	const OPTION = 'gsso_settings';

	/** Default "Scripts to delay" list (1.2.0 added reCAPTCHA). */
	const DELAY_DEFAULT = "googletagmanager.com\ngoogle-analytics.com\ngtag(\ndataLayer\nfbevents.js\nconnect.facebook.net\nfbq(\nhotjar.com\nhj(\nclarity.ms\nclarity(\nanalytics.tiktok.com\nttq.\nsnap.licdn.com\nlintrk(\njs.hs-scripts.com\n_hsq\nstatic.zdassets.com\nembed.tawk.to\nwidget.intercom.io\nrecaptcha/api.js\nrecaptcha/enterprise.js";

	/** The 1.0/1.1 default, used to upgrade untouched lists. */
	const DELAY_DEFAULT_V1 = "googletagmanager.com\ngoogle-analytics.com\ngtag(\ndataLayer\nfbevents.js\nconnect.facebook.net\nfbq(\nhotjar.com\nhj(\nclarity.ms\nclarity(\nanalytics.tiktok.com\nttq.\nsnap.licdn.com\nlintrk(\njs.hs-scripts.com\n_hsq\nstatic.zdassets.com\nembed.tawk.to\nwidget.intercom.io";

	/** @var array|null */
	private static $cache = null;

	public static function defaults() {
		return array(
			// Page cache.
			'page_cache'            => 1,
			'cache_lifespan'        => 10,   // hours. 0 = never expire.
			'cache_mobile_separate' => 0,
			'cache_exclude_urls'    => "/cart/*\n/checkout/*\n/my-account/*\n/wp-json/*",
			'cache_exclude_cookies' => "woocommerce_items_in_cart\nedd_items_in_cart\nwp_woocommerce_session_\nwordpress_logged_in_\ncomment_author_\nwp-postpass_",
			'cache_exclude_agents'  => '',
			'host_cache_nocache'    => 0,
			'cache_ignore_params'   => "utm_source\nutm_medium\nutm_campaign\nutm_term\nutm_content\nfbclid\ngclid\nmsclkid\n_ga\nref",

			// Browser caching / compression (.htaccess, Apache & LiteSpeed only).
			'browser_cache'         => 1,
			'gzip'                  => 1,

			// HTML.
			'minify_html'           => 0,

			// CSS.
			'minify_css'            => 0,
			'minify_css_exclude'    => '',
			'combine_css'           => 0,
			'combine_css_exclude'   => '',
			'google_fonts_swap'     => 1,
			'font_display_swap'     => 1,

			// JS.
			'minify_js'             => 0,
			'minify_js_exclude'     => '',
			'defer_js'              => 0,
			'defer_js_exclude'      => "jquery.min.js\njquery.js\njquery-migrate",
			'delay_js'              => 0,
			'delay_js_mode'         => 'listed', // 'listed' (safe) or 'all'.
			'delay_js_list'         => self::DELAY_DEFAULT,
			'delay_js_exclude'      => "jquery\nwp-includes/js",
			'delay_js_timeout'      => 10, // seconds after page load; 0 = only on interaction.

			// Media.
			'lazy_images'           => 1,
			'lazy_iframes'          => 1,
			'lazy_skip_first'       => 2,
			'lazy_exclude'          => "skip-lazy\nno-lazy\ndata-no-lazy\nlogo",
			'image_dimensions'      => 0,

			// Preload / resource hints.
			'preload_cache'         => 1,
			'preload_batch'         => 5,
			'dns_prefetch'          => '',
			'preconnect'            => '',
			'preload_fonts'         => '',
			'preload_images'        => '',

			// Bloat.
			'disable_emojis'        => 1,
			'disable_embeds'        => 0,
			'remove_head_junk'      => 1,
			'disable_dashicons'     => 0,
			'remove_jquery_migrate' => 0,
			'disable_xmlrpc'        => 0,
			'heartbeat'             => 'default', // default|reduce|disable_front|disable_all.
			'limit_revisions'       => 0,         // 0 = WordPress default.

			// Database.
			'db_schedule'           => 'off', // off|daily|weekly|monthly.
			'db_revisions'          => 1,
			'db_autodrafts'         => 1,
			'db_trashed_posts'      => 0, // Irreversible - opt in.
			'db_spam_comments'      => 1,
			'db_trashed_comments'   => 1,
			'db_transients'         => 1,
			'db_optimize_tables'    => 0,

			// Safety.
			'test_mode'             => 0, // file optimizations only visible to admins with ?gsso_test=1.
			'optimize_exclude_urls' => '',
			'debug_log'             => 0,
		);
	}

	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/** Multiline setting -> clean array of non-empty lines. */
	public static function lines( $key ) {
		$value = (string) self::get( $key, '' );
		$lines = preg_split( '/\r\n|\r|\n/', $value );
		return array_values( array_filter( array_map( 'trim', $lines ), 'strlen' ) );
	}

	public static function update( array $values ) {
		$clean = self::sanitize( $values );
		update_option( self::OPTION, $clean );
		self::$cache = null;
		return $clean;
	}

	/**
	 * One-off upgrade of untouched defaults that changed between versions.
	 * Lists the site owner edited are left exactly as they are.
	 */
	public static function migrate() {
		$saved = get_option( self::OPTION );
		if ( ! is_array( $saved ) ) {
			return;
		}
		$norm = function ( $text ) {
			return implode( "\n", array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $text ) ), 'strlen' ) ) );
		};
		$changed = false;
		if ( isset( $saved['delay_js_list'] ) && $norm( $saved['delay_js_list'] ) === $norm( self::DELAY_DEFAULT_V1 ) ) {
			$saved['delay_js_list'] = self::DELAY_DEFAULT;
			$changed                = true;
		}
		if ( isset( $saved['delay_js_exclude'] ) && $norm( $saved['delay_js_exclude'] ) === "jquery\nwp-includes/js\nrecaptcha" ) {
			$saved['delay_js_exclude'] = "jquery\nwp-includes/js";
			$changed                   = true;
		}
		// 1.5.1: delayed analytics used to wait for interaction forever, so visitors
		// who never scrolled or tapped were never counted. Give untouched installs
		// the new default once; a value the owner set later is kept.
		if ( ! get_option( 'gsso_mig_delay_timeout' ) ) {
			if ( isset( $saved['delay_js_timeout'] ) && 0 === (int) $saved['delay_js_timeout'] ) {
				$saved['delay_js_timeout'] = 10;
				$changed                   = true;
			}
			update_option( 'gsso_mig_delay_timeout', 1, false );
		}
		if ( $changed ) {
			update_option( self::OPTION, $saved );
			self::$cache = null;
		}
	}

	public static function flush_cache() {
		self::$cache = null;
	}

	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? $input : array();
		$out      = array();

		$choices = array(
			'delay_js_mode' => array( 'listed', 'all' ),
			'heartbeat'     => array( 'default', 'reduce', 'disable_front', 'disable_all' ),
			'db_schedule'   => array( 'off', 'daily', 'weekly', 'monthly' ),
		);

		foreach ( $defaults as $key => $default ) {
			$raw = array_key_exists( $key, $input ) ? $input[ $key ] : null;

			if ( isset( $choices[ $key ] ) ) {
				$out[ $key ] = in_array( $raw, $choices[ $key ], true ) ? $raw : $default;
			} elseif ( is_int( $default ) ) {
				// Checkboxes post nothing when unchecked, so null means 0.
				$out[ $key ] = null === $raw ? 0 : max( 0, (int) $raw );
			} else {
				$text = null === $raw ? '' : (string) wp_unslash( $raw );
				$out[ $key ] = sanitize_textarea_field( $text );
			}
		}

		// Sensible bounds.
		$out['cache_lifespan']   = min( $out['cache_lifespan'], 8760 );
		$out['preload_batch']    = max( 1, min( $out['preload_batch'], 20 ) );
		$out['lazy_skip_first']  = min( $out['lazy_skip_first'], 20 );
		$out['delay_js_timeout'] = min( $out['delay_js_timeout'], 30 );
		$out['limit_revisions']  = min( $out['limit_revisions'], 100 );

		return $out;
	}
}
