<?php
/**
 * Removes WordPress features most sites don't need on the front end.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Bloat {

	public static function init() {
		if ( GSSO_Settings::get( 'disable_emojis' ) ) {
			self::disable_emojis();
		}
		if ( GSSO_Settings::get( 'remove_head_junk' ) ) {
			remove_action( 'wp_head', 'rsd_link' );
			remove_action( 'wp_head', 'wlwmanifest_link' );
			remove_action( 'wp_head', 'wp_generator' );
			remove_action( 'wp_head', 'wp_shortlink_wp_head' );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
			add_filter( 'the_generator', '__return_empty_string' );
		}
		if ( GSSO_Settings::get( 'disable_embeds' ) ) {
			add_action( 'init', array( __CLASS__, 'disable_embeds' ), 9999 );
		}
		if ( GSSO_Settings::get( 'disable_dashicons' ) ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'dequeue_dashicons' ), 100 );
		}
		if ( GSSO_Settings::get( 'remove_jquery_migrate' ) ) {
			add_action( 'wp_default_scripts', array( __CLASS__, 'remove_jquery_migrate' ) );
		}
		if ( GSSO_Settings::get( 'disable_xmlrpc' ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'wp_headers', array( __CLASS__, 'remove_pingback_header' ) );
			remove_action( 'wp_head', 'rsd_link' );
		}
		if ( 'default' !== GSSO_Settings::get( 'heartbeat' ) ) {
			add_action( 'init', array( __CLASS__, 'heartbeat' ), 1 );
			add_filter( 'heartbeat_settings', array( __CLASS__, 'heartbeat_settings' ) );
		}
		$revisions = (int) GSSO_Settings::get( 'limit_revisions' );
		if ( $revisions > 0 ) {
			add_filter(
				'wp_revisions_to_keep',
				function () use ( $revisions ) {
					return $revisions;
				}
			);
		}
	}

	private static function disable_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter(
			'tiny_mce_plugins',
			function ( $plugins ) {
				return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
			}
		);
		add_filter(
			'wp_resource_hints',
			function ( $urls, $relation ) {
				if ( 'dns-prefetch' === $relation ) {
					$urls = array_filter(
						$urls,
						function ( $url ) {
							return false === strpos( is_array( $url ) ? (string) ( $url['href'] ?? '' ) : (string) $url, 'core/emoji' );
						}
					);
				}
				return $urls;
			},
			10,
			2
		);
	}

	public static function disable_embeds() {
		if ( is_admin() ) {
			return; // Keep embeds working inside the editor.
		}
		wp_deregister_script( 'wp-embed' );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
	}

	public static function dequeue_dashicons() {
		if ( ! is_user_logged_in() ) {
			wp_dequeue_style( 'dashicons' );
			wp_deregister_style( 'dashicons' );
		}
	}

	public static function remove_jquery_migrate( $scripts ) {
		if ( is_admin() || empty( $scripts->registered['jquery'] ) ) {
			return;
		}
		$scripts->registered['jquery']->deps = array_diff( (array) $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) );
	}

	public static function remove_pingback_header( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	public static function heartbeat() {
		$mode = GSSO_Settings::get( 'heartbeat' );
		if ( 'disable_all' === $mode ) {
			// Keep it in the post editor: it powers autosave and post locking.
			global $pagenow;
			if ( ! in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) ) {
				wp_deregister_script( 'heartbeat' );
			}
		} elseif ( 'disable_front' === $mode && ! is_admin() ) {
			wp_deregister_script( 'heartbeat' );
		}
	}

	public static function heartbeat_settings( $settings ) {
		$settings['interval'] = 60;
		return $settings;
	}
}
