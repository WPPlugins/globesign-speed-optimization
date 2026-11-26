<?php
/**
 * Fixes for other plugins and themes that apply to every visitor, logged in
 * or not, whether or not the page is optimized.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Compat {

	/** WPBakery's front-end script handle. */
	const WPB_HANDLE = 'wpb_composer_front_js';

	/** @var bool The page has a WPBakery row set to stretch full width. */
	private static $wpb_stretch = false;

	public static function init() {
		if ( is_admin() ) {
			return;
		}
		add_action( 'plugins_loaded', array( __CLASS__, 'wpbakery_init' ), 20 );
	}

	/* ---------- WPBakery: stretched rows ---------- */

	/**
	 * WPBakery rows set to "Stretch row" or "Stretch row and content" only
	 * become full width when WPBakery's front-end script runs. Some themes'
	 * page templates (StarKid's "Home Page" template, for example) never load
	 * it, so the row stays boxed and its overflow:hidden cuts the sides off
	 * anything full width inside it, such as a Slider Revolution slider.
	 * When a page has a stretched row and the script isn't queued, queue it.
	 * Nothing changes on pages where WPBakery loads its script itself.
	 */
	public static function wpbakery_init() {
		if ( ! defined( 'WPB_VC_VERSION' ) || ! apply_filters( 'gsso_wpbakery_stretch_fix', true ) ) {
			return;
		}
		add_filter( 'do_shortcode_tag', array( __CLASS__, 'wpbakery_detect_row' ), 10, 2 );
		add_action( 'wp_footer', array( __CLASS__, 'wpbakery_enqueue' ), 1 );
		// Again just before footer scripts print, in case something removed it in between.
		add_action( 'wp_print_footer_scripts', array( __CLASS__, 'wpbakery_enqueue' ), 9 );
	}

	/** Note a stretched row as WPBakery renders it. */
	public static function wpbakery_detect_row( $output, $tag ) {
		if ( ! self::$wpb_stretch && in_array( $tag, array( 'vc_row', 'vc_section' ), true ) && is_string( $output ) && false !== strpos( $output, 'data-vc-full-width="true"' ) ) {
			self::$wpb_stretch = true;
		}
		return $output;
	}

	/** Does this page have a stretched WPBakery row? */
	private static function wpbakery_page_has_stretch() {
		if ( self::$wpb_stretch ) {
			return true;
		}
		// Fallback for templates that render rows without the usual shortcode filters.
		if ( is_singular() ) {
			$content = (string) get_post_field( 'post_content', get_queried_object_id() );
			if ( preg_match( '/\[vc_(row|section)\b[^\]]*\bfull_width="stretch_row/', $content ) ) {
				self::$wpb_stretch = true;
			}
		}
		return self::$wpb_stretch;
	}

	public static function wpbakery_enqueue() {
		if ( wp_script_is( self::WPB_HANDLE, 'enqueued' ) || wp_script_is( self::WPB_HANDLE, 'done' ) || ! self::wpbakery_page_has_stretch() ) {
			return;
		}
		if ( ! wp_script_is( self::WPB_HANDLE, 'registered' ) ) {
			$src = function_exists( 'vc_asset_url' )
				? vc_asset_url( 'js/dist/js_composer_front.min.js' )
				: plugins_url( 'js_composer/assets/js/dist/js_composer_front.min.js' );
			wp_register_script( self::WPB_HANDLE, $src, array( 'jquery-core' ), WPB_VC_VERSION, true );
		}
		wp_enqueue_script( self::WPB_HANDLE );
	}
}
