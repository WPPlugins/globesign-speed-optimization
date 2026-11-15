<?php
/**
 * Admin: settings page, actions, notices and admin bar.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Admin {

	const SLUG       = 'gsso';
	const PLANS_SLUG = 'gsso-plans';
	const NOTICE_KEY = 'gsso_admin_messages';
	const STATS_KEY  = 'gsso_dashboard_stats';
	const DB_KEY     = 'gsso_db_counts';

	/** @var string[] Screen hook names of our own pages. */
	private static $hooks = array();

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_gsso_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_gsso_action', array( __CLASS__, 'action' ) );
		add_action( 'wp_ajax_gsso_save', array( __CLASS__, 'ajax_save' ) );
		add_action( 'wp_ajax_gsso_action', array( __CLASS__, 'ajax_action' ) );
		add_action( 'wp_ajax_gsso_db_counts', array( __CLASS__, 'ajax_db_counts' ) );
		add_action( 'wp_ajax_gsso_toggle_plans', array( __CLASS__, 'ajax_toggle_plans' ) );
		add_action( 'wp_ajax_gsso_host_cache', array( __CLASS__, 'ajax_host_cache' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_init', array( __CLASS__, 'apply_pending' ) );
		add_action( 'admin_page_access_denied', array( __CLASS__, 'legacy_redirect' ) );
		add_action( 'admin_init', array( __CLASS__, 'legacy_redirect' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GSSO_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer_text' ) );
	}

	public static function url( $tab = '', $page = self::SLUG ) {
		return admin_url( 'admin.php?page=' . $page . ( $tab ? '#' . $tab : '' ) );
	}

	public static function menu() {
		$brand = GSSO_Brand::get();
		self::$hooks[] = add_menu_page( $brand['product'], $brand['short'], 'manage_options', self::SLUG, array( __CLASS__, 'page' ), GSSO_Brand::menu_icon(), 81 );
		self::$hooks[] = add_submenu_page( self::SLUG, $brand['product'], 'Settings', 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
		if ( GSSO_Packages::enabled() ) {
			self::$hooks[] = add_submenu_page( self::SLUG, $brand['company'] . ' Care Plans', 'Care Plans', 'manage_options', self::PLANS_SLUG, array( __CLASS__, 'plans_page' ) );
		}
	}

	private static function is_our_screen( $hook = null ) {
		if ( null === $hook ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$hook   = $screen ? $screen->id : '';
		}
		return $hook && in_array( $hook, self::$hooks, true );
	}

	/** v1.0 lived under Settings → GlobeSign Speed; keep old bookmarks working. */
	public static function legacy_redirect() {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'options-general.php' === $pagenow && isset( $_GET['page'] ) && self::SLUG === $_GET['page'] && current_user_can( 'manage_options' ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Settings</a>' );
		return $links;
	}

	public static function footer_text( $text ) {
		if ( ! self::is_our_screen() ) {
			return $text;
		}
		$brand = GSSO_Brand::get();
		return 'Thanks for speeding up with <a href="' . esc_url( GSSO_Brand::link( $brand['site_url'], 'footer' ) ) . '" target="_blank" rel="noopener">' . esc_html( $brand['company'] ) . '</a>.';
	}

	public static function assets( $hook ) {
		if ( ! self::is_our_screen( $hook ) ) {
			return;
		}
		wp_enqueue_style( 'gsso-admin', GSSO_URL . 'assets/admin.css', array(), GSSO_VERSION );
		wp_enqueue_script( 'gsso-admin', GSSO_URL . 'assets/admin.js', array(), GSSO_VERSION, true );
		wp_localize_script(
			'gsso-admin',
			'GSSO',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'nonce'  => wp_create_nonce( 'gsso_ajax' ),
				'rules'  => GSSO_Assets::rules(),
				'home'   => home_url( '/' ),
				'locked' => GSSO_Assets::PROTECTED_HANDLES,
			)
		);
	}

	/** First admin load after activation: write server files and report problems. */
	public static function apply_pending() {
		if ( ! get_transient( 'gsso_apply_pending' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		delete_transient( 'gsso_apply_pending' );
		self::flash( GSSO_Plugin::apply_settings(), 'warning' );
		self::flash( array( 'Active with safe defaults. Open GlobeSign Speed → Settings in the admin menu to fine-tune.' ), 'success' );
	}

	/* ======================================================================
	 * Messages
	 * ==================================================================== */

	public static function flash( array $messages, $type = 'success' ) {
		if ( empty( $messages ) ) {
			return;
		}
		$stored = get_transient( self::NOTICE_KEY );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( $messages as $message ) {
			$stored[] = array( 'type' => $type, 'text' => $message );
		}
		set_transient( self::NOTICE_KEY, $stored, 5 * MINUTE_IN_SECONDS );
	}

	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$stored = get_transient( self::NOTICE_KEY );
		if ( is_array( $stored ) ) {
			delete_transient( self::NOTICE_KEY );
			foreach ( $stored as $notice ) {
				printf( '<div class="notice notice-%s is-dismissible"><p><strong>GlobeSign Speed Optimization:</strong> %s</p></div>', esc_attr( $notice['type'] ), esc_html( $notice['text'] ) );
			}
		}

		// Ongoing status notices are limited to our own pages and the Plugins screen (Guideline 11).
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! self::is_our_screen() && ! ( $screen && 'plugins' === $screen->id ) ) {
			return;
		}

		$conflicts = GSSO_Conflicts::active();
		if ( $conflicts ) {
			$names = wp_list_pluck( $conflicts, 'name' );
			printf(
				'<div class="notice notice-warning"><p><strong>GlobeSign Speed Optimization:</strong> %s is also active. To avoid conflicts, the overlapping GlobeSign Speed features are paused automatically. For best results, use one optimization plugin.</p></div>',
				esc_html( implode( ', ', $names ) )
			);
		}

		if ( GSSO_Settings::get( 'test_mode' ) && ! self::is_our_screen() ) {
			echo '<div class="notice notice-info"><p><strong>GlobeSign Speed Optimization</strong> is in <em>test mode</em>: CSS/JS/HTML optimizations are only visible to you via <code>?gsso_test=1</code>. <a href="' . esc_url( self::url( 'safety' ) ) . '">Turn off test mode</a> when you are happy with the result.</p></div>';
		}
	}

	/* ======================================================================
	 * Admin bar
	 * ==================================================================== */

	public static function admin_bar( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'gsso',
				'title' => '<span class="ab-icon dashicons dashicons-performance" style="top:2px"></span>Speed',
				'href'  => self::url(),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'gsso',
				'id'     => 'gsso-clear-all',
				'title'  => 'Clear all cache',
				'href'   => wp_nonce_url( add_query_arg( 'gsso_bar', 'clear_all' ), 'gsso_bar' ),
			)
		);
		if ( ! is_admin() ) {
			$bar->add_node(
				array(
					'parent' => 'gsso',
					'id'     => 'gsso-clear-page',
					'title'  => 'Clear this page',
					'href'   => wp_nonce_url( add_query_arg( 'gsso_bar', 'clear_page' ), 'gsso_bar' ),
				)
			);
			$bar->add_node(
				array(
					'parent' => 'gsso',
					'id'     => 'gsso-test',
					'title'  => 'Preview optimized version',
					'href'   => add_query_arg( 'gsso_test', '1' ),
				)
			);
		}
	}

	public static function handle_bar_actions() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['gsso_bar'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'gsso_bar' );
		$action = sanitize_key( wp_unslash( $_GET['gsso_bar'] ) );
		// phpcs:enable

		$current = remove_query_arg( array( 'gsso_bar', '_wpnonce' ) );
		if ( 'clear_all' === $action ) {
			GSSO_Purge::purge_all();
			self::flash( array( 'All cache cleared. Pages will be rebuilt in the background.' ) );
		} elseif ( 'clear_page' === $action ) {
			$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : (string) wp_parse_url( home_url(), PHP_URL_HOST );
			GSSO_Purge::purge_url( ( is_ssl() ? 'https://' : 'http://' ) . $host . $current );
		}
		wp_safe_redirect( $current );
		exit;
	}

	/* ======================================================================
	 * Save + actions
	 * ==================================================================== */

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'gsso_save' );

		$problems = self::do_save();
		self::flash( array( 'Settings saved and cache cleared.' ) );
		self::flash( $problems, 'warning' );

		$tab = isset( $_POST['gsso_tab'] ) ? sanitize_key( wp_unslash( $_POST['gsso_tab'] ) ) : '';
		wp_safe_redirect( self::url( $tab ) );
		exit;
	}

	/** @return string[] Problems from applying the settings. */
	private static function do_save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified by both callers (save/ajax_save); values sanitized in GSSO_Settings::sanitize().
		$input = isset( $_POST[ GSSO_Settings::OPTION ] ) && is_array( $_POST[ GSSO_Settings::OPTION ] ) ? wp_unslash( $_POST[ GSSO_Settings::OPTION ] ) : array();
		GSSO_Settings::update( $input );

		$problems = GSSO_Plugin::apply_settings();
		GSSO_Purge::purge_all();
		self::forget_stats();
		return $problems;
	}

	/** AJAX save: same work as save(), but the page doesn't reload. */
	public static function ajax_save() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'gsso_save', '_wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Your session expired. Reload the page and try again.' ), 403 );
		}
		$problems = self::do_save();
		$reminder = GSSO_Host_Cache::reminder();
		if ( $reminder ) {
			$problems[] = $reminder;
		}
		wp_send_json_success(
			array(
				'message'  => 'Settings saved and cache cleared.',
				'problems' => array_values( $problems ),
			)
		);
	}

	/** Quick actions that are safe to run without a page reload. */
	public static function ajax_action() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'gsso_ajax', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Your session expired. Reload the page and try again.' ), 403 );
		}
		$do = isset( $_POST['gsso_do'] ) ? sanitize_key( wp_unslash( $_POST['gsso_do'] ) ) : '';
		if ( ! in_array( $do, array( 'clear_cache', 'preload', 'clear_assets' ), true ) ) {
			wp_send_json_error( array( 'message' => 'Unknown action.' ), 400 );
		}
		$result = self::perform( $do );
		$stats  = self::stats( true );
		$extra  = in_array( $do, array( 'clear_cache', 'clear_assets' ), true ) ? GSSO_Host_Cache::reminder() : '';
		wp_send_json_success(
			array(
				'message' => trim( implode( ' ', $result['messages'] ) . ' ' . $extra ),
				'stats'   => array(
					'pages'      => number_format_i18n( $stats['pages']['files'] ),
					'pages_size' => size_format( $stats['pages']['size'] ) ? size_format( $stats['pages']['size'] ) : '0 B',
					'queue'      => GSSO_Preload::remaining(),
					'assets'     => number_format_i18n( $stats['assets']['files'] ),
				),
			)
		);
	}

	/** Database counts run several COUNT queries, so they load only when the Database tab is opened. */
	public static function ajax_db_counts() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'gsso_ajax', 'nonce', false ) ) {
			wp_send_json_error( null, 403 );
		}
		$counts = get_transient( self::DB_KEY );
		if ( ! is_array( $counts ) ) {
			$counts = GSSO_Database::counts();
			set_transient( self::DB_KEY, $counts, 10 * MINUTE_IN_SECONDS );
		}
		$out = array();
		foreach ( $counts as $key => $count ) {
			$out[ $key ] = array(
				'count' => (int) $count,
				'label' => number_format_i18n( $count ) . ( 'db_optimize_tables' === $key ? ' tables' : '' ),
			);
		}
		wp_send_json_success( $out );
	}

	/** Host cache status for the dashboard and Page Cache tab (loopback request, so loaded on demand). */
	public static function ajax_host_cache() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'gsso_ajax', 'nonce', false ) ) {
			wp_send_json_error( null, 403 );
		}
		$host = GSSO_Host_Cache::detect( ! empty( $_POST['fresh'] ) );
		if ( ! $host ) {
			wp_send_json_success( array( 'html' => '' ) );
		}
		if ( ! empty( $host['purgeable'] ) ) {
			$advice = 'GlobeSign Speed purges it automatically whenever it clears its own cache.';
		} elseif ( GSSO_Settings::get( 'host_cache_nocache' ) ) {
			$advice = 'GlobeSign Speed is telling it not to store pages, so GlobeSign Speed\'s own cache is used. Flush it once so old copies disappear: ' . $host['how'];
		} else {
			$advice = 'It sits in front of WordPress, so visitors and PageSpeed keep getting its stored copy until it is flushed. After changing settings: ' . $host['how'] . ' Or turn on "Let GlobeSign Speed manage page caching" in the Page Cache tab.';
		}
		$html = '<div class="gsso-callout gsso-callout-warn gsso-host-cache"><strong>' . esc_html( $host['name'] ) . ' detected</strong> <span class="gsso-badge gsso-badge-test">' . esc_html( $host['status'] ) . '</span><br>' . esc_html( $advice ) . '</div>';
		wp_send_json_success( array( 'html' => $html ) );
	}

	public static function ajax_toggle_plans() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'gsso_ajax', 'nonce', false ) ) {
			wp_send_json_error( null, 403 );
		}
		$hide = ! empty( $_POST['hide'] );
		update_user_meta( get_current_user_id(), GSSO_Packages::HIDE_META, $hide ? 1 : 0 );
		wp_send_json_success();
	}

	/** Cache/asset file counts walk the cache folder, so cache them briefly. */
	public static function stats( $fresh = false ) {
		$stats = $fresh ? false : get_transient( self::STATS_KEY );
		if ( ! is_array( $stats ) ) {
			$stats = array(
				'pages'  => GSSO_Filesystem::stats( GSSO_CACHE_DIR . '/pages' ),
				'assets' => GSSO_Filesystem::stats( GSSO_CACHE_DIR . '/assets' ),
			);
			set_transient( self::STATS_KEY, $stats, 2 * MINUTE_IN_SECONDS );
		}
		return $stats;
	}

	public static function forget_stats() {
		delete_transient( self::STATS_KEY );
	}

	public static function action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'gsso_action' );
		$do  = isset( $_POST['gsso_do'] ) ? sanitize_key( wp_unslash( $_POST['gsso_do'] ) ) : '';
		$tab = isset( $_POST['gsso_tab'] ) ? sanitize_key( wp_unslash( $_POST['gsso_tab'] ) ) : '';

		$data = array(
			'db'     => isset( $_POST['gsso_db'] ) && is_array( $_POST['gsso_db'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['gsso_db'] ) ) : array(),
			'import' => isset( $_POST['gsso_import'] ) ? sanitize_textarea_field( wp_unslash( $_POST['gsso_import'] ) ) : '',
		);

		$result = self::perform( $do, $data );
		foreach ( $result['flash'] as $type => $messages ) {
			self::flash( $messages, $type );
		}

		wp_safe_redirect( self::url( $tab ) );
		exit;
	}

	/**
	 * Run one maintenance action.
	 *
	 * @return array{messages:string[],flash:array<string,string[]>}
	 */
	private static function perform( $do, array $data = array() ) {
		$flash = array();
		$add   = function ( array $messages, $type = 'success' ) use ( &$flash ) {
			if ( $messages ) {
				$flash[ $type ] = array_merge( isset( $flash[ $type ] ) ? $flash[ $type ] : array(), $messages );
			}
		};

		switch ( $do ) {
			case 'clear_cache':
				GSSO_Purge::purge_all();
				$add( array( 'Page cache cleared. Pages will be rebuilt in the background.' ) );
				break;

			case 'clear_assets':
				GSSO_Minifier::clear_failures();
				GSSO_Purge::purge_assets();
				$add( array( 'Minified CSS/JS files and page cache cleared.' ) );
				break;

			case 'preload':
				GSSO_Preload::schedule_full();
				$add( array( 'Preloading started. Keep this page open to finish faster; otherwise it continues in the background.' ) );
				break;

			case 'db_clean':
				$items = isset( $data['db'] ) ? array_intersect( $data['db'], array_keys( GSSO_Database::items() ) ) : array();
				if ( empty( $items ) ) {
					$add( array( 'Select at least one item to clean.' ), 'warning' );
					break;
				}
				$done  = GSSO_Database::clean( $items );
				delete_transient( self::DB_KEY );
				$parts = array();
				foreach ( $done as $key => $count ) {
					$parts[] = GSSO_Database::items()[ $key ] . ': ' . $count;
				}
				$add( array( 'Database cleaned. ' . implode( ', ', $parts ) ) );
				break;

			case 'reapply':
				$problems = GSSO_Plugin::apply_settings();
				$add( $problems ? $problems : array( 'Server configuration re-applied successfully.' ), $problems ? 'warning' : 'success' );
				break;

			case 'reset':
				update_option( GSSO_Settings::OPTION, GSSO_Settings::defaults() );
				$problems = GSSO_Plugin::apply_settings();
				GSSO_Purge::purge_all();
				$add( array( 'All settings restored to the safe defaults.' ) );
				$add( $problems, 'warning' );
				break;

			case 'import':
				$json     = isset( $data['import'] ) ? (string) $data['import'] : '';
				$imported = json_decode( $json, true );
				if ( ! is_array( $imported ) ) {
					$add( array( 'Import failed: that is not valid settings JSON.' ), 'error' );
					break;
				}
				GSSO_Settings::update( array_merge( GSSO_Settings::all(), array_intersect_key( $imported, GSSO_Settings::defaults() ) ) );
				$problems = GSSO_Plugin::apply_settings();
				GSSO_Purge::purge_all();
				$add( array( 'Settings imported.' ) );
				$add( $problems, 'warning' );
				break;

			case 'clear_log':
				GSSO_Logger::clear();
				break;
		}

		self::forget_stats();
		return array(
			'messages' => isset( $flash['success'] ) ? $flash['success'] : array(),
			'flash'    => $flash,
		);
	}

	/* ======================================================================
	 * Field helpers
	 * ==================================================================== */

	private static function name( $key ) {
		return GSSO_Settings::OPTION . '[' . $key . ']';
	}

	private static function badge( $level ) {
		$labels = array(
			'safe'     => 'Safe',
			'test'     => 'Test first',
			'advanced' => 'Advanced',
		);
		return $level ? '<span class="gsso-badge gsso-badge-' . esc_attr( $level ) . '">' . esc_html( $labels[ $level ] ) . '</span>' : '';
	}

	private static function toggle( $key, $label, $help = '', $level = 'safe' ) {
		$value = GSSO_Settings::get( $key );
		?>
		<div class="gsso-field gsso-toggle-field">
			<label class="gsso-switch">
				<input type="hidden" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="0">
				<input type="checkbox" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="1" <?php checked( 1, (int) $value ); ?>>
				<span class="gsso-slider"></span>
			</label>
			<div class="gsso-field-text">
				<div class="gsso-label"><?php echo esc_html( $label ); ?> <?php echo self::badge( $level ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
				<?php if ( $help ) : ?>
					<p class="gsso-help"><?php echo wp_kses( $help, array( 'code' => array(), 'strong' => array(), 'em' => array(), 'br' => array() ) ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	private static function textarea( $key, $label, $help = '', $rows = 4 ) {
		?>
		<div class="gsso-field gsso-text-field">
			<label class="gsso-label" for="gsso-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<?php if ( $help ) : ?>
				<p class="gsso-help"><?php echo wp_kses( $help, array( 'code' => array(), 'strong' => array(), 'em' => array() ) ); ?></p>
			<?php endif; ?>
			<textarea id="gsso-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>" rows="<?php echo (int) $rows; ?>" class="large-text code" spellcheck="false"><?php echo esc_textarea( (string) GSSO_Settings::get( $key ) ); ?></textarea>
		</div>
		<?php
	}

	private static function number( $key, $label, $help = '', $suffix = '' ) {
		?>
		<div class="gsso-field gsso-text-field">
			<label class="gsso-label" for="gsso-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<div><input type="number" min="0" id="gsso-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="<?php echo esc_attr( (string) GSSO_Settings::get( $key ) ); ?>" class="small-text"> <?php echo esc_html( $suffix ); ?></div>
			<?php if ( $help ) : ?>
				<p class="gsso-help"><?php echo wp_kses( $help, array( 'code' => array(), 'strong' => array(), 'em' => array() ) ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function select( $key, $label, array $options, $help = '' ) {
		$value = GSSO_Settings::get( $key );
		?>
		<div class="gsso-field gsso-text-field">
			<label class="gsso-label" for="gsso-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<select id="gsso-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>">
				<?php foreach ( $options as $option => $text ) : ?>
					<option value="<?php echo esc_attr( $option ); ?>" <?php selected( $value, $option ); ?>><?php echo esc_html( $text ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php if ( $help ) : ?>
				<p class="gsso-help"><?php echo wp_kses( $help, array( 'code' => array(), 'strong' => array(), 'em' => array() ) ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function paused_notice( $feature ) {
		$by = GSSO_Conflicts::blocks( $feature );
		if ( $by ) {
			echo '<div class="gsso-callout gsso-callout-warn">Paused because <strong>' . esc_html( $by ) . '</strong> handles this. Deactivate it to use these settings.</div>';
		}
	}

	private static function action_button( $do, $label, $tab, $class = 'gsso-btn gsso-btn-outline', $confirm = '', $ajax = false ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gsso-inline-form" <?php echo $confirm ? 'data-confirm="' . esc_attr( $confirm ) . '"' : ''; ?> <?php echo $ajax ? 'data-ajax="1"' : ''; ?>>
			<?php wp_nonce_field( 'gsso_action' ); ?>
			<input type="hidden" name="action" value="gsso_action">
			<input type="hidden" name="gsso_do" value="<?php echo esc_attr( $do ); ?>">
			<input type="hidden" name="gsso_tab" value="<?php echo esc_attr( $tab ); ?>">
			<button type="submit" class="<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/* ======================================================================
	 * Page
	 * ==================================================================== */

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array(
			'dashboard' => 'Dashboard',
			'cache'     => 'Page Cache',
			'files'     => 'CSS & JavaScript',
			'assets'    => 'Asset Manager',
			'media'     => 'Media',
			'preload'   => 'Preload',
			'tweaks'    => 'Tweaks',
			'database'  => 'Database',
			'safety'    => 'Safety & Tools',
		);
		$icons = array(
			'dashboard' => 'dashboard',
			'cache'     => 'database',
			'files'     => 'editor-code',
			'assets'    => 'filter',
			'media'     => 'format-image',
			'preload'   => 'controls-forward',
			'tweaks'    => 'admin-tools',
			'database'  => 'database-view',
			'safety'    => 'shield',
		);
		$show_plans = GSSO_Packages::enabled();
		?>
		<div class="wrap gsso-wrap<?php echo $show_plans ? ' has-sidebar' : ''; ?>">
			<?php self::header(); ?>
			<h1 class="screen-reader-text"><?php echo esc_html( GSSO_Brand::get()['product'] ); ?></h1>
			<?php /* WordPress moves notices after the first h1/hr inside .wrap; this keeps them above the tabs. */ ?>
			<hr class="wp-header-end">

			<nav class="gsso-tabs" role="tablist">
				<?php foreach ( $tabs as $id => $label ) : ?>
					<a href="#<?php echo esc_attr( $id ); ?>" class="gsso-tab" data-tab="<?php echo esc_attr( $id ); ?>" role="tab"><span class="dashicons dashicons-<?php echo esc_attr( $icons[ $id ] ); ?>"></span><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
				<div class="gsso-search">
					<span class="dashicons dashicons-search"></span>
					<input type="search" id="gsso-search" placeholder="Find a setting…" aria-label="Find a setting" autocomplete="off">
				</div>
			</nav>

			<div class="gsso-layout">
				<div class="gsso-main">
					<div class="gsso-search-empty" hidden>No settings match your search.</div>

					<?php self::panel_dashboard(); ?>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="gsso-settings-form">
						<?php wp_nonce_field( 'gsso_save' ); ?>
						<input type="hidden" name="action" value="gsso_save">
						<input type="hidden" name="gsso_tab" value="" id="gsso-current-tab">

						<?php
						self::panel_cache();
						self::panel_files();
						self::panel_media();
						self::panel_preload();
						self::panel_tweaks();
						self::panel_database_settings();
						self::panel_safety_settings();
						?>

						<div class="gsso-savebar">
							<button type="submit" class="gsso-btn gsso-btn-primary gsso-btn-lg" id="gsso-save">Save changes</button>
							<span class="gsso-save-status" aria-live="polite">Saving clears the cache so changes show immediately.</span>
						</div>
					</form>

					<?php self::panel_assets(); ?>
					<?php self::panel_database_tools(); ?>
					<?php self::panel_safety_tools(); ?>
				</div>

				<?php if ( $show_plans ) : ?>
					<aside class="gsso-sidebar">
						<?php GSSO_Packages::render_sidebar(); ?>
						<?php self::side_help(); ?>
					</aside>
				<?php endif; ?>
			</div>

			<div class="gsso-toast" role="status" aria-live="polite" hidden></div>
		</div>
		<?php
	}

	private static function header() {
		$brand = GSSO_Brand::get();
		?>
		<div class="gsso-header">
			<a class="gsso-brand" href="<?php echo esc_url( GSSO_Brand::link( $brand['site_url'], 'logo', 'header' ) ); ?>" target="_blank" rel="noopener">
				<?php echo GSSO_Brand::mark( 44 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</a>
			<div class="gsso-header-title">
				<span class="gsso-product"><?php echo esc_html( $brand['product'] ); ?> <span class="gsso-version">v<?php echo esc_html( GSSO_VERSION ); ?></span></span>
				<span class="gsso-tagline"><?php echo esc_html( $brand['tagline'] ); ?></span>
			</div>
			<div class="gsso-header-actions">
				<a class="gsso-btn gsso-btn-ghost" href="<?php echo esc_url( GSSO_Brand::link( $brand['support_url'], 'support', 'header' ) ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-sos"></span> Get help</a>
				<?php if ( GSSO_Packages::enabled() ) : ?>
					<a class="gsso-btn gsso-btn-accent" href="<?php echo esc_url( self::url( '', self::PLANS_SLUG ) ); ?>"><span class="dashicons dashicons-heart"></span> Care Plans</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	private static function side_help() {
		$brand = GSSO_Brand::get();
		?>
		<div class="gsso-side-card gsso-side-help">
			<?php echo GSSO_Brand::mark( 32 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<div>
				<h3>Need a hand?</h3>
				<p class="gsso-side-text">Stuck on a setting or seeing a layout issue? Our team can tune GlobeSign Speed Optimization for your theme.</p>
				<a class="gsso-side-link" href="<?php echo esc_url( GSSO_Brand::link( $brand['support_url'], 'help', 'sidebar' ) ); ?>" target="_blank" rel="noopener">Contact support →</a>
			</div>
		</div>
		<?php
	}

	public static function plans_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap gsso-wrap">
			<?php self::header(); ?>
			<h1 class="screen-reader-text">Care Plans</h1>
			<hr class="wp-header-end">
			<?php GSSO_Packages::render_page(); ?>
		</div>
		<?php
	}

	private static function panel_dashboard() {
		$all        = self::stats();
		$stats      = $all['pages'];
		$assets     = $all['assets'];
		$cache_on   = GSSO_Page_Cache::enabled();
		$dropin     = GSSO_Dropin::is_ours() && defined( 'WP_CACHE' ) && WP_CACHE;
		$server     = GSSO_Conflicts::server_cache();
		$apache     = GSSO_Htaccess::supported();
		$remaining  = GSSO_Preload::remaining();
		?>
		<section class="gsso-panel" data-panel="dashboard">
			<div class="gsso-cards">
				<div class="gsso-card">
					<div class="gsso-card-label">Page cache</div>
					<?php if ( ! $cache_on ) : ?>
						<div class="gsso-card-value gsso-muted">Off</div>
					<?php elseif ( $dropin ) : ?>
						<div class="gsso-card-value gsso-ok">Active</div>
						<div class="gsso-card-meta">Full-speed mode (advanced-cache.php)</div>
					<?php else : ?>
						<div class="gsso-card-value gsso-ok">Active</div>
						<div class="gsso-card-meta">Compatibility mode. <?php echo GSSO_Dropin::is_foreign() ? 'Another plugin owns advanced-cache.php.' : 'WP_CACHE is not enabled.'; ?></div>
					<?php endif; ?>
				</div>
				<div class="gsso-card">
					<div class="gsso-card-label">Cached pages</div>
					<div class="gsso-card-value" data-stat="pages"><?php echo esc_html( number_format_i18n( $stats['files'] ) ); ?></div>
					<div class="gsso-card-meta"><span data-stat="pages_size"><?php echo esc_html( size_format( $stats['size'] ) ? size_format( $stats['size'] ) : '0 B' ); ?></span> on disk<span class="gsso-preload-status" data-remaining="<?php echo (int) $remaining; ?>"<?php echo $remaining ? '' : ' hidden'; ?>> · <span data-stat="queue"><?php echo esc_html( number_format_i18n( $remaining ) ); ?></span> left to preload</span></div>
				</div>
				<div class="gsso-card">
					<div class="gsso-card-label">Minified files</div>
					<div class="gsso-card-value" data-stat="assets"><?php echo esc_html( number_format_i18n( $assets['files'] ) ); ?></div>
					<div class="gsso-card-meta"><?php echo esc_html( size_format( $assets['size'] ) ? size_format( $assets['size'] ) : '0 B' ); ?></div>
				</div>
				<div class="gsso-card">
					<div class="gsso-card-label">Browser cache &amp; GZIP</div>
					<?php if ( $apache ) : ?>
						<div class="gsso-card-value <?php echo GSSO_Settings::get( 'browser_cache' ) ? 'gsso-ok' : 'gsso-muted'; ?>"><?php echo GSSO_Settings::get( 'browser_cache' ) ? 'Active' : 'Off'; ?></div>
						<div class="gsso-card-meta">via .htaccess</div>
					<?php else : ?>
						<div class="gsso-card-value gsso-muted">Server-managed</div>
						<div class="gsso-card-meta">Not Apache/LiteSpeed: configure at host level</div>
					<?php endif; ?>
				</div>
			</div>

			<div data-host-cache></div>

			<div class="gsso-box">
				<h2>Quick actions</h2>
				<div class="gsso-actions">
					<?php self::action_button( 'clear_cache', 'Clear page cache', 'dashboard', 'gsso-btn gsso-btn-primary', '', true ); ?>
					<?php self::action_button( 'preload', 'Preload cache now', 'dashboard', 'gsso-btn gsso-btn-outline', '', true ); ?>
					<?php self::action_button( 'clear_assets', 'Clear minified CSS/JS', 'dashboard', 'gsso-btn gsso-btn-outline', '', true ); ?>
					<a class="gsso-btn gsso-btn-ghost" href="<?php echo esc_url( add_query_arg( 'gsso_test', '1', home_url( '/' ) ) ); ?>" target="_blank" rel="noopener">Preview optimized homepage ↗</a>
				</div>
			</div>

			<?php if ( $server ) : ?>
				<div class="gsso-callout">Your server runs <strong><?php echo esc_html( $server ); ?></strong>. GlobeSign's rules are compatible with it. If you also enable a server-level cache from your hosting panel, clear it after changing settings here.</div>
			<?php endif; ?>

			<div class="gsso-box">
				<h2>Recommended rollout</h2>
				<ol class="gsso-steps">
					<li><strong>Already on:</strong> page cache, browser caching, GZIP, lazy loading, emoji removal. These are safe on virtually every site.</li>
					<li>Go to <em>Safety &amp; Tools</em> and turn on <strong>Test mode</strong>.</li>
					<li>Enable one item at a time in <em>CSS &amp; JavaScript</em> (start with Minify CSS, then Defer JS).</li>
					<li>Use <strong>Preview optimized homepage</strong> and click through your key pages: menus, sliders, forms, checkout.</li>
					<li>Happy? Turn test mode off so visitors get the optimized version.</li>
				</ol>
				<p class="gsso-help">To check caching: open your site in a private window, then look for the <code>X-GSSO-Cache: HIT</code> response header in your browser's developer tools (Network tab).</p>
			</div>
		</section>
		<?php
	}

	private static function panel_cache() {
		?>
		<section class="gsso-panel" data-panel="cache">
			<?php self::paused_notice( 'page_cache' ); ?>
			<div class="gsso-box">
				<h2>Page cache</h2>
				<?php
				self::toggle( 'page_cache', 'Enable page caching', 'Stores a static HTML copy of each page and serves it to visitors, skipping PHP and database work. Logged-in users, carts, checkouts, searches, previews and forms are never cached.' );
				self::number( 'cache_lifespan', 'Cache lifespan', 'Cached pages are rebuilt after this many hours. Keep it under 12 so security tokens in forms stay valid. <code>0</code> = never expire.', 'hours' );
				self::toggle( 'cache_mobile_separate', 'Separate cache for mobile devices', 'Only needed if your theme outputs <em>different HTML</em> for phones (not just responsive CSS).', 'test' );
				?>
			</div>
			<div class="gsso-box">
				<h2>Hosting server cache</h2>
				<div data-host-cache><p class="gsso-help">Checking whether your host caches pages…</p></div>
				<?php self::toggle( 'host_cache_nocache', 'Let GlobeSign Speed manage page caching', 'Some hosts (SiteGround, Kinsta, Cloudflare APO and others) keep their own copy of every page and serve it before WordPress runs, so changes and optimizations don\'t show until that cache is flushed by hand. This tells the host cache not to store pages, and GlobeSign Speed\'s own cache, which clears itself automatically, is used instead. Leave off if your host\'s cache is purged for you (for example by its own plugin).', 'test' ); ?>
			</div>
			<div class="gsso-box">
				<h2>Exclusions</h2>
				<?php
				self::textarea( 'cache_exclude_urls', 'Never cache these URLs', 'One path per line. <code>*</code> is a wildcard, e.g. <code>/members/*</code>.' );
				self::textarea( 'cache_exclude_cookies', 'Never cache when these cookies are present', 'One cookie name (or prefix) per line. Login, password-protected-post and comment-author cookies are always excluded.' );
				self::textarea( 'cache_exclude_agents', 'Never cache for these user agents', 'One user-agent fragment per line.', 2 );
				self::textarea( 'cache_ignore_params', 'Query parameters to ignore', 'URLs with only these parameters still get the cached page (marketing tags). Any other parameter bypasses the cache.' );
				?>
			</div>
			<div class="gsso-box">
				<h2>Browser caching &amp; compression</h2>
				<?php if ( ! GSSO_Htaccess::supported() ) : ?>
					<div class="gsso-callout">Your server is not Apache/LiteSpeed, so these rules cannot be applied from WordPress. Ask your host to enable GZIP/Brotli and static file caching (most do by default).</div>
				<?php endif; ?>
				<?php
				self::toggle( 'browser_cache', 'Browser caching', 'Tells browsers to keep images, fonts, CSS and JS so repeat visits are instant. HTML is never browser-cached, so content updates show immediately.' );
				self::toggle( 'gzip', 'GZIP compression', 'Compresses text files (HTML, CSS, JS, SVG) by roughly 70% before sending.' );
				?>
				<p class="gsso-help">Rules are added to <code>.htaccess</code> between clearly marked comments, wrapped in <code>&lt;IfModule&gt;</code>, and verified with a test request. If your server rejects them they are rolled back automatically.</p>
			</div>
		</section>
		<?php
	}

	private static function panel_files() {
		?>
		<section class="gsso-panel" data-panel="files">
			<?php self::paused_notice( 'files' ); ?>
			<div class="gsso-callout">These options change how your theme's code loads. Turn on <strong>Test mode</strong> (Safety &amp; Tools) first and preview with <code>?gsso_test=1</code> before showing them to visitors.</div>

			<div class="gsso-box">
				<h2>HTML</h2>
				<?php self::toggle( 'minify_html', 'Minify HTML', 'Removes comments and extra whitespace. Content inside <code>pre</code>, <code>textarea</code>, <code>script</code>, <code>style</code> and <code>code</code> is never touched.', 'test' ); ?>
			</div>

			<div class="gsso-box">
				<h2>CSS</h2>
				<?php
				self::toggle( 'minify_css', 'Minify CSS files', 'Creates minified copies of your local stylesheets. Originals are never modified. Files that fail validation keep using the original.', 'test' );
				self::textarea( 'minify_css_exclude', 'Exclude from CSS minification', 'One filename or keyword per line.', 2 );
				self::toggle( 'combine_css', 'Combine CSS files', 'Merges stylesheets in the page head that already load one after another into a single minified file, in the same order. Inline styles, other stylesheets and files using <code>@import</code> are left where they are. If a combined file fails validation, the original files are used. On HTTP/2 servers the gain is usually small; try it with Test mode and compare.', 'test' );
				self::textarea( 'combine_css_exclude', 'Exclude from combining', 'One filename or keyword per line. Excluded files stay separate and keep their position.', 2 );
				self::toggle( 'google_fonts_swap', 'Google Fonts: display=swap', 'Shows text immediately in a fallback font while Google Fonts load (fixes the "Ensure text remains visible" PageSpeed warning).' );
				self::toggle( 'font_display_swap', 'Theme & icon fonts: font-display swap', 'Adds <code>font-display: swap</code> to self-hosted fonts in your theme\'s inline styles and minified stylesheets (fixes the "Font display" PageSpeed insight).' );
				?>
			</div>

			<div class="gsso-box">
				<h2>JavaScript</h2>
				<?php
				self::toggle( 'minify_js', 'Minify JavaScript files', 'Creates minified copies of local scripts. Already-minified files (<code>.min.js</code>) are skipped.', 'test' );
				self::textarea( 'minify_js_exclude', 'Exclude from JS minification', 'One filename or keyword per line.', 2 );

				self::toggle( 'defer_js', 'Defer JavaScript', 'Lets the page render before scripts run (fixes "Eliminate render-blocking resources"). Execution order is preserved, including inline scripts. Any excluded script automatically keeps the scripts it may depend on loading normally.', 'test' );
				self::textarea( 'defer_js_exclude', 'Never defer', 'One filename or keyword per line. jQuery is excluded by default for maximum compatibility; remove it only after testing.', 3 );

				self::toggle( 'delay_js', 'Delay JavaScript until user interaction', 'Scripts load only when the visitor scrolls, clicks, taps or types. Huge gains for analytics, chat widgets and pixels.', 'test' );
				self::select(
					'delay_js_mode',
					'What to delay',
					array(
						'listed' => 'Only the scripts listed below (recommended)',
						'all'    => 'All scripts except exclusions (advanced)',
					),
					'"Only listed" is safe because it targets third-party trackers that don\'t affect how the page looks.'
				);
				self::textarea( 'delay_js_list', 'Scripts to delay', 'One domain, filename or code keyword per line.', 6 );
				self::textarea( 'delay_js_exclude', 'Never delay', 'Scripts matching any of these keywords are never delayed, in either mode. One keyword per line.', 3 );
				self::number( 'delay_js_timeout', 'Load anyway after', 'Seconds after the page has loaded. Delayed scripts then run even if the visitor never scrolls or taps, so analytics still counts them. <code>0</code> = only on interaction (visitors who leave without interacting are not tracked).', 'seconds' );
				?>
				<p class="gsso-help"><strong>Checking a tag?</strong> Delayed scripts are rewritten to <code>type="gsso/delay"</code> with a <code>data-gsso-src</code> address, so tag checkers (Google Tag Assistant, Meta Pixel Helper) and "view source" won't find them until the page has been used. They still run. To load a tag immediately, add its ID (for example <code>G-XXXXXXX</code>) under <em>Never delay</em> or put <code>data-no-optimize="1"</code> on its script tag. Verification meta tags are never changed.</p>
				<?php
				?>
			</div>
		</section>
		<?php
	}

	private static function panel_media() {
		?>
		<section class="gsso-panel" data-panel="media">
			<?php self::paused_notice( 'lazy' ); ?>
			<div class="gsso-box">
				<h2>Lazy loading</h2>
				<?php
				self::toggle( 'lazy_images', 'Lazy load images', 'Uses the browser\'s native <code>loading="lazy"</code>: no JavaScript, works with every theme, and images load normally if a browser doesn\'t support it.' );
				self::toggle( 'lazy_iframes', 'Lazy load iframes & videos', 'YouTube, Vimeo, Google Maps and other embeds load when scrolled into view.' );
				self::number( 'lazy_skip_first', 'Skip the first', 'The first images on the page (logo, hero) load immediately so your Largest Contentful Paint isn\'t delayed.', 'images' );
				self::textarea( 'lazy_exclude', 'Exclude images containing', 'Any class, filename or attribute. One per line.', 3 );
				?>
			</div>
			<div class="gsso-box">
				<h2>Layout stability</h2>
				<?php self::toggle( 'image_dimensions', 'Add missing image dimensions', 'Adds <code>width</code>/<code>height</code> to local images that lack them, reducing layout shift (CLS).', 'test' ); ?>
			</div>
		</section>
		<?php
	}

	private static function panel_preload() {
		?>
		<section class="gsso-panel" data-panel="preload">
			<div class="gsso-box">
				<h2>Cache preloading</h2>
				<?php
				self::toggle( 'preload_cache', 'Preload the cache', 'After the cache is cleared, your homepage and up to 300 most recently updated pages are rebuilt in the background so visitors never hit an empty cache.' );
				self::number( 'preload_batch', 'Pages per batch', 'Pages fetched per minute. Lower this on small hosting plans.', 'pages/minute' );
				?>
			</div>
			<div class="gsso-box">
				<h2>Resource hints</h2>
				<?php
				self::textarea( 'preconnect', 'Preconnect to', 'Third-party origins needed early, e.g. <code>https://fonts.gstatic.com</code>. Keep this short (2–4 entries).', 3 );
				self::textarea( 'dns_prefetch', 'DNS prefetch', 'Origins used later on the page, e.g. <code>https://www.googletagmanager.com</code>.', 3 );
				self::textarea( 'preload_fonts', 'Preload fonts', 'Full URLs of .woff2 fonts used above the fold.', 3 );
				self::textarea( 'preload_images', 'Preload key images (LCP)', 'The main image visitors see first, usually a hero or background image. PageSpeed names it under <em>LCP breakdown</em>. One URL per line. Prefix with <code>mobile:</code> or <code>desktop:</code> to load it only on that screen size, e.g. <code>mobile: https://example.com/wp-content/uploads/hero-mobile.jpg</code>', 3 );
				?>
			</div>
		</section>
		<?php
	}

	private static function panel_tweaks() {
		?>
		<section class="gsso-panel" data-panel="tweaks">
			<div class="gsso-box">
				<h2>Remove unneeded WordPress features</h2>
				<?php
				self::toggle( 'disable_emojis', 'Disable WordPress emoji script', 'Modern browsers display emoji natively. Saves a script and an inline stylesheet on every page.' );
				self::toggle( 'remove_head_junk', 'Clean up &lt;head&gt;', 'Removes the RSD, Windows Live Writer and shortlink tags plus the WordPress version number.' );
				self::toggle( 'disable_embeds', 'Disable WordPress embeds', 'Stops other sites embedding your posts and removes wp-embed.js. YouTube/Twitter embeds in your content still work.', 'test' );
				self::toggle( 'disable_dashicons', 'Remove Dashicons for visitors', 'Some themes use Dashicons on the front end. Check your icons after enabling.', 'test' );
				self::toggle( 'remove_jquery_migrate', 'Remove jQuery Migrate', 'Older themes and plugins may still need it.', 'advanced' );
				self::toggle( 'disable_xmlrpc', 'Disable XML-RPC', 'Breaks the Jetpack connection and some mobile apps.', 'test' );
				?>
			</div>
			<div class="gsso-box">
				<h2>Server load</h2>
				<?php
				self::select(
					'heartbeat',
					'Heartbeat API',
					array(
						'default'       => 'WordPress default',
						'reduce'        => 'Reduce to once a minute',
						'disable_front' => 'Disable on the front end',
						'disable_all'   => 'Disable everywhere except the post editor',
					),
					'Heartbeat sends regular background requests from open admin tabs. Autosave and post locking in the editor are always kept.'
				);
				self::number( 'limit_revisions', 'Limit post revisions', 'Maximum revisions stored per post. <code>0</code> = WordPress default (unlimited).', 'revisions' );
				?>
			</div>
		</section>
		<?php
	}

	private static function panel_database_settings() {
		?>
		<section class="gsso-panel" data-panel="database">
			<div class="gsso-box">
				<h2>Automatic cleanup</h2>
				<?php
				self::select(
					'db_schedule',
					'Run automatic cleanup',
					array(
						'off'     => 'Off',
						'daily'   => 'Daily',
						'weekly'  => 'Weekly',
						'monthly' => 'Monthly',
					)
				);
				?>
				<p class="gsso-help">Automatic cleanup uses the items ticked below.</p>
				<?php
				foreach ( GSSO_Database::items() as $key => $label ) {
					self::toggle( $key, $label, 'db_trashed_posts' === $key ? 'Permanently deletes posts in the trash.' : '', 'db_trashed_posts' === $key ? 'test' : '' );
				}
				?>
				<p class="gsso-help"><strong>Back up your database</strong> before the first cleanup. Deleted data cannot be recovered.</p>
			</div>
		</section>
		<?php
	}

	private static function panel_assets() {
		?>
		<section class="gsso-panel gsso-panel-after" data-panel="assets">
			<?php self::paused_notice( 'files' ); ?>
			<div class="gsso-callout">Stop plugin files from loading on pages that don't use them, for example a contact form's CSS and JavaScript on every page except <code>/contact/</code>. Scan a page to see what it loads, choose what to unload, then save. <?php echo GSSO_Settings::get( 'test_mode' ) ? '<strong>Test mode is on:</strong> rules only apply when you preview with <code>?gsso_test=1</code>.' : 'Preview with <code>?gsso_test=1</code> or a private window after saving.'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup. ?></div>

			<div class="gsso-box">
				<h2>Scan a page</h2>
				<div class="gsso-scan-row">
					<input type="text" id="gsso-scan-url" class="regular-text" value="<?php echo esc_attr( home_url( '/' ) ); ?>" aria-label="Page address to scan" spellcheck="false">
					<button type="button" class="gsso-btn gsso-btn-primary" id="gsso-scan-btn">Scan page</button>
				</div>
				<p class="gsso-help">The page is loaded once as a logged-out visitor. Files another loaded file needs are always kept, and core files such as jQuery can't be unloaded.</p>
				<div id="gsso-scan-results" aria-live="polite"></div>
			</div>

			<div class="gsso-box">
				<h2>Your rules</h2>
				<p class="gsso-help">Paths support <code>*</code> wildcards, for example <code>/shop/*</code>. One path per line.</p>
				<div id="gsso-rules"></div>
				<p class="gsso-rules-actions">
					<button type="button" class="gsso-btn gsso-btn-primary" id="gsso-rules-save">Save rules</button>
					<span class="gsso-save-status" id="gsso-rules-status"></span>
				</p>
			</div>
		</section>
		<?php
	}

	private static function panel_database_tools() {
		// Counts are fetched over AJAX when this tab opens (see admin.js).
		?>
		<section class="gsso-panel gsso-panel-after" data-panel="database">
			<div class="gsso-box">
				<h2>Clean now</h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="This permanently deletes the selected data. Have you backed up your database?">
					<?php wp_nonce_field( 'gsso_action' ); ?>
					<input type="hidden" name="action" value="gsso_action">
					<input type="hidden" name="gsso_do" value="db_clean">
					<input type="hidden" name="gsso_tab" value="database">
					<table class="widefat striped gsso-db-table">
						<tbody>
						<?php foreach ( GSSO_Database::items() as $key => $label ) : ?>
							<tr>
								<td><label><input type="checkbox" name="gsso_db[]" value="<?php echo esc_attr( $key ); ?>" data-autocheck="<?php echo ( 'db_trashed_posts' !== $key && 'db_optimize_tables' !== $key ) ? '1' : '0'; ?>"> <?php echo esc_html( $label ); ?></label></td>
								<td class="gsso-num" data-count="<?php echo esc_attr( $key ); ?>"><span class="gsso-skeleton"></span></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p><button type="submit" class="gsso-btn gsso-btn-primary">Clean selected</button></p>
				</form>
			</div>
		</section>
		<?php
	}

	private static function panel_safety_settings() {
		?>
		<section class="gsso-panel" data-panel="safety">
			<div class="gsso-box">
				<h2>Safety</h2>
				<?php
				self::toggle( 'test_mode', 'Test mode', 'CSS, JavaScript and HTML optimizations are applied <strong>only</strong> when you (an admin) add <code>?gsso_test=1</code> to a URL. Visitors keep seeing the unchanged site. Caching, lazy loading and browser caching keep working normally.' );
				self::textarea( 'optimize_exclude_urls', 'Never optimize these URLs', 'Pages listed here are served exactly as your theme outputs them (they can still be cached). One path per line, <code>*</code> wildcard. You can also switch off optimization on any single page from its editor sidebar.', 3 );
				self::toggle( 'debug_log', 'Debug logging', 'Records informational events in the log below. Errors are always logged.' );
				?>
			</div>
		</section>
		<?php
	}

	private static function panel_safety_tools() {
		$log = GSSO_Logger::entries();
		?>
		<section class="gsso-panel gsso-panel-after" data-panel="safety">
			<?php GSSO_Usage::box(); ?>

			<div class="gsso-box">
				<h2>If something looks wrong</h2>
				<ol class="gsso-steps">
					<li>Turn off the last option you enabled and save. The cache clears automatically.</li>
					<li>Or switch off optimization for just that page from its editor sidebar.</li>
					<li>Or click <strong>Reset to safe defaults</strong> below.</li>
					<li>Locked out entirely? Add <code>define( 'GSSO_DISABLE', true );</code> to <code>wp-config.php</code>, or rename the plugin folder via FTP. Deactivating the plugin removes every change it made to your server files.</li>
				</ol>
				<div class="gsso-actions">
					<?php self::action_button( 'reset', 'Reset to safe defaults', 'safety', 'gsso-btn gsso-btn-danger', 'Restore all GlobeSign Speed Optimization settings to the safe defaults?' ); ?>
					<?php self::action_button( 'reapply', 'Re-apply server configuration', 'safety' ); ?>
				</div>
			</div>

			<div class="gsso-box">
				<h2>Import / export</h2>
				<p class="gsso-help">Copy these settings to another site.</p>
				<textarea readonly rows="4" class="large-text code" onclick="this.select()"><?php echo esc_textarea( wp_json_encode( GSSO_Settings::all() ) ); ?></textarea>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'gsso_action' ); ?>
					<input type="hidden" name="action" value="gsso_action">
					<input type="hidden" name="gsso_do" value="import">
					<input type="hidden" name="gsso_tab" value="safety">
					<textarea name="gsso_import" rows="3" class="large-text code" placeholder="Paste exported settings JSON here"></textarea>
					<p><button type="submit" class="gsso-btn gsso-btn-outline">Import settings</button></p>
				</form>
			</div>

			<div class="gsso-box">
				<h2>Activity log</h2>
				<?php if ( empty( $log ) ) : ?>
					<p class="gsso-help">Nothing logged. Any optimization that is skipped to protect your site will appear here.</p>
				<?php else : ?>
					<table class="widefat striped gsso-log">
						<tbody>
						<?php foreach ( array_slice( $log, 0, 50 ) as $entry ) : ?>
							<tr class="gsso-log-<?php echo esc_attr( $entry['level'] ); ?>">
								<td class="gsso-nowrap"><?php echo esc_html( wp_date( 'Y-m-d H:i', $entry['time'] ) ); ?></td>
								<td><?php echo esc_html( strtoupper( $entry['level'] ) ); ?></td>
								<td><?php echo esc_html( $entry['message'] ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p><?php self::action_button( 'clear_log', 'Clear log', 'safety' ); ?></p>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}
}
