<?php
/**
 * Cache invalidation. Content changes clear exactly the pages they affect;
 * site-wide changes (theme, menus, widgets, settings) clear everything.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Purge {

	/** @var bool Guard so a burst of hooks only triggers one full purge. */
	private static $purged_all = false;

	/** @var array URLs queued during this request, purged once at shutdown. */
	private static $queue = array();

	public static function init() {
		// Content.
		add_action( 'transition_post_status', array( __CLASS__, 'on_post_status' ), 10, 3 );
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'queue_post' ) );
		add_action( 'wp_trash_post', array( __CLASS__, 'queue_post' ) );
		add_action( 'comment_post', array( __CLASS__, 'on_comment' ), 10, 2 );
		add_action( 'transition_comment_status', array( __CLASS__, 'on_comment_status' ), 10, 3 );
		add_action( 'edit_comment', array( __CLASS__, 'on_comment_edit' ) );
		add_action( 'edited_term', array( __CLASS__, 'on_term' ), 10, 3 );
		add_action( 'delete_term', array( __CLASS__, 'on_term' ), 10, 3 );

		// Site-wide.
		foreach ( array( 'switch_theme', 'customize_save_after', 'wp_update_nav_menu', 'update_option_sidebars_widgets',
			'activated_plugin', 'deactivated_plugin', 'upgrader_process_complete', 'update_option_permalink_structure',
			'update_option_blogname', 'update_option_blogdescription', 'update_option_page_on_front', 'update_option_show_on_front',
			'update_option_posts_per_page', 'update_option_theme_mods_' . get_option( 'stylesheet' ),
			'elementor/core/files/clear_cache', 'et_core_page_resource_auto_clear', 'avada_clear_dynamic_css_cache',
			'update_option_elementor_pro_theme_builder_conditions', 'update_option_elementor_active_kit' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'purge_all_deferred' ) );
		}

		// Templates and code that appear on every page (headers, footers, popups,
		// site settings, custom code). Their post types are not public, so the
		// per-URL purge above never sees them.
		add_action( 'elementor/document/after_save', array( __CLASS__, 'on_elementor_document' ) );

		// WooCommerce stock / product changes.
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'on_product' ) );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'on_product' ) );
		add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'queue_post' ) );

		add_action( 'shutdown', array( __CLASS__, 'flush_queue' ), 0 );
	}

	/* ---------- Hook handlers ---------- */

	/** Post types whose content can appear on any page of the site. */
	public static function sitewide_types() {
		return (array) apply_filters(
			'gsso_sitewide_post_types',
			array(
				'elementor_snippet',  // Elementor Pro Custom Code.
				'elementor_library',  // Elementor templates: header, footer, popup, site settings, loops.
				'elementor_font',     // Elementor Pro custom fonts.
				'elementor_icons',    // Elementor Pro custom icons.
				'wp_template',        // Block theme templates.
				'wp_template_part',   // Block theme header/footer parts.
				'wp_block',           // Synced patterns.
				'wp_navigation',      // Block navigation menus.
				'wp_font_family',     // Font library.
				'et_template',        // Divi Theme Builder templates.
				'et_header_layout',
				'et_footer_layout',
				'et_body_layout',
				'bricks_template',    // Bricks templates.
				'ct_template',        // Oxygen templates.
				'fl-theme-layout',    // Beaver Themer layouts.
			)
		);
	}

	private static function is_sitewide( $post ) {
		return $post && in_array( $post->post_type, self::sitewide_types(), true );
	}

	public static function on_post_status( $new, $old, $post ) {
		if ( self::is_sitewide( $post ) ) {
			// Publishing, unpublishing, scheduling or trashing a template/snippet.
			if ( $new !== $old && ( 'publish' === $new || 'publish' === $old ) ) {
				self::purge_all_deferred();
			}
			return;
		}
		if ( 'publish' === $new || 'publish' === $old ) {
			self::queue_post( $post->ID );
		}
	}

	/** Saved in the Elementor editor (also covers Site Settings and theme templates). */
	public static function on_elementor_document( $document ) {
		if ( ! is_object( $document ) || ! method_exists( $document, 'get_main_id' ) ) {
			return;
		}
		$post = get_post( $document->get_main_id() );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return; // Drafts and autosaves don't change what visitors see.
		}
		if ( self::is_sitewide( $post ) ) {
			self::purge_all_deferred();
		}
		// Regular pages are handled by save_post.
	}

	public static function on_save_post( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( 'publish' !== $post->post_status ) {
			return;
		}
		if ( self::is_sitewide( $post ) ) {
			self::purge_all_deferred(); // Editing a published template/snippet.
			return;
		}
		self::queue_post( $post_id );
	}

	public static function on_comment( $comment_id, $approved ) {
		if ( 1 === (int) $approved ) {
			$comment = get_comment( $comment_id );
			if ( $comment ) {
				self::queue_post( $comment->comment_post_ID, false );
			}
		}
	}

	public static function on_comment_status( $new, $old, $comment ) {
		if ( $new !== $old ) {
			self::queue_post( $comment->comment_post_ID, false );
		}
	}

	public static function on_comment_edit( $comment_id ) {
		$comment = get_comment( $comment_id );
		if ( $comment ) {
			self::queue_post( $comment->comment_post_ID, false );
		}
	}

	public static function on_term( $term_id, $tt_id, $taxonomy ) {
		$link = get_term_link( (int) $term_id, $taxonomy );
		if ( ! is_wp_error( $link ) ) {
			self::$queue[] = $link;
		}
		self::$queue[] = home_url( '/' );
	}

	public static function on_product( $product ) {
		if ( is_object( $product ) && method_exists( $product, 'get_id' ) ) {
			self::queue_post( $product->get_id() );
		}
	}

	/* ---------- Queueing ---------- */

	/**
	 * Queue a post and everything that lists it.
	 *
	 * @param int  $post_id  Post ID.
	 * @param bool $related  Also purge home, archives, terms, author, feeds.
	 */
	public static function queue_post( $post_id, $related = true ) {
		$post = get_post( $post_id );
		if ( self::is_sitewide( $post ) ) {
			// Trashed/deleted template or snippet (deleted_post, wp_trash_post).
			if ( 'publish' === $post->post_status || 'trash' === $post->post_status ) {
				self::purge_all_deferred();
			}
			return;
		}
		if ( ! $post || in_array( $post->post_type, array( 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'wp_global_styles' ), true ) ) {
			if ( $post && 'wp_global_styles' === $post->post_type ) {
				self::purge_all_deferred();
			}
			return;
		}
		$type = get_post_type_object( $post->post_type );
		if ( ! $type || ! $type->public ) {
			return;
		}

		$permalink = get_permalink( $post );
		if ( $permalink ) {
			self::$queue[] = $permalink;
			// The trashed post's old slug.
			self::$queue[] = str_replace( '__trashed', '', $permalink );
		}

		if ( ! $related ) {
			return;
		}

		self::$queue[] = home_url( '/' );
		$posts_page = (int) get_option( 'page_for_posts' );
		if ( $posts_page ) {
			self::$queue[] = get_permalink( $posts_page );
		}

		$archive = get_post_type_archive_link( $post->post_type );
		if ( $archive ) {
			self::$queue[] = $archive;
		}

		self::$queue[] = get_author_posts_url( (int) $post->post_author );

		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$terms = get_the_terms( $post, $taxonomy );
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$link = get_term_link( $term );
					if ( ! is_wp_error( $link ) ) {
						self::$queue[] = $link;
					}
				}
			}
		}

		// Date archives.
		$time          = strtotime( $post->post_date );
		self::$queue[] = get_year_link( gmdate( 'Y', $time ) );
		self::$queue[] = get_month_link( gmdate( 'Y', $time ), gmdate( 'm', $time ) );
	}

	public static function flush_queue() {
		if ( self::$purged_all || defined( 'GSSO_DEACTIVATING' ) ) {
			return;
		}
		$urls = array_unique( array_filter( self::$queue ) );
		if ( empty( $urls ) ) {
			return;
		}
		foreach ( $urls as $url ) {
			self::purge_url( $url );
		}
		self::$queue = array();
		do_action( 'gsso_after_purge_urls', $urls );
		GSSO_Preload::queue_urls( $urls );
	}

	/* ---------- Purging ---------- */

	/** Clear one URL including its paginated children (/page/2/ etc.). */
	public static function purge_url( $url ) {
		$host = GSSO_Request::host( (string) wp_parse_url( $url, PHP_URL_HOST ) . ( wp_parse_url( $url, PHP_URL_PORT ) ? ':' . wp_parse_url( $url, PHP_URL_PORT ) : '' ) );
		$dir  = GSSO_Request::path_dir( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$base = GSSO_CACHE_DIR . '/pages/' . $host . ( '' === $dir ? '' : '/' . $dir );

		foreach ( (array) glob( $base . '/index*.html' ) as $file ) {
			if ( $file && filesize( $file ) > 0 ) {
				wp_delete_file( $file );
			}
		}
		foreach ( array( 'page', 'comment-page-1', 'comment-page-2' ) as $child ) {
			if ( is_dir( $base . '/' . $child ) ) {
				GSSO_Filesystem::rrmdir( $base . '/' . $child );
			}
		}
	}

	/** Defer a full purge to shutdown so 20 hooks in one request = 1 purge. */
	public static function purge_all_deferred() {
		if ( defined( 'GSSO_DEACTIVATING' ) ) {
			return;
		}
		if ( ! has_action( 'shutdown', array( __CLASS__, 'purge_all' ) ) ) {
			add_action( 'shutdown', array( __CLASS__, 'purge_all' ), 1 );
		}
	}

	public static function purge_all() {
		if ( self::$purged_all ) {
			return;
		}
		self::$purged_all = true;

		GSSO_Filesystem::rrmdir( GSSO_CACHE_DIR . '/pages', true );

		// Be a good neighbour with server/edge caches that expose purge hooks.
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Calling LiteSpeed Cache's public purge hook.
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}

		do_action( 'gsso_after_purge_all' );
		GSSO_Preload::schedule_full();
	}

	/**
	 * Minified CSS/JS are only removed on explicit request: deleting them while
	 * a CDN or browser still holds HTML that points at them would unstyle pages.
	 */
	public static function purge_assets() {
		GSSO_Filesystem::rrmdir( GSSO_CACHE_DIR . '/assets', true );
		self::purge_all();
	}
}
