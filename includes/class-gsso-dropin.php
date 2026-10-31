<?php
/**
 * Manages wp-content/advanced-cache.php and the WP_CACHE constant.
 *
 * Safety rules:
 *  - Never overwrite an advanced-cache.php that belongs to another plugin.
 *  - wp-config.php edits are health-checked; any failure is reverted to the original kept in memory.
 *  - If WP_CACHE cannot be enabled, cache is still served from a slightly
 *    later hook inside the plugin (see GSSO_Page_Cache::early_serve()).
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Dropin {

	const SIGNATURE   = 'GSSO-DROPIN';
	const CONFIG_MARK = '// Added by GlobeSign Speed Optimizer';

	public static function path() {
		return WP_CONTENT_DIR . '/advanced-cache.php';
	}

	public static function is_ours() {
		$file = self::path();
		if ( ! is_readable( $file ) ) {
			return false;
		}
		return false !== strpos( (string) file_get_contents( $file, false, null, 0, 300 ), self::SIGNATURE );
	}

	/** Another plugin's drop-in is present. */
	public static function is_foreign() {
		return file_exists( self::path() ) && ! self::is_ours() && filesize( self::path() ) > 0;
	}

	public static function contents() {
		// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Writes safely quoted paths into the generated advanced-cache.php, not debug output.
		$plugin = var_export( GSSO_FILE, true );
		$engine = var_export( GSSO_DIR . 'includes/class-gsso-request.php', true );
		$config = var_export( GSSO_Config_File::path(), true );
		// phpcs:enable

		$lines = array(
			'<?php',
			'/**',
			' * GSSO-DROPIN - advanced-cache.php for GlobeSign Speed Optimization.',
			' * Generated automatically. Removed automatically when the plugin is deactivated.',
			' */',
			'defined( \'ABSPATH\' ) || exit;',
			'',
			'if ( defined( \'GSSO_DISABLE\' ) && GSSO_DISABLE ) {',
			'	return;',
			'}',
			'',
			'try {',
			'	$gsso_plugin = %PLUGIN%;',
			'	$gsso_engine = %ENGINE%;',
			'	$gsso_config = %CONFIG%;',
			'',
			'	// Plugin deleted or moved without being deactivated: do nothing.',
			'	if ( ! is_file( $gsso_plugin ) || ! is_file( $gsso_engine ) ) {',
			'		return;',
			'	}',
			'',
			'	require_once $gsso_engine;',
			'',
			'	GSSO_Request::strip_preload_param();',
			'	$gsso_cfg = GSSO_Request::load_config( $gsso_config );',
			'	if ( $gsso_cfg ) {',
			'		define( \'GSSO_DROPIN_LOADED\', true );',
			'		$gsso_req = new GSSO_Request( $gsso_cfg );',
			'		if ( ! $gsso_req->should_bypass() ) {',
			'			$gsso_req->serve();',
			'		}',
			'		GSSO_Request::start_buffer();',
			'	}',
			'} catch ( \\Throwable $e ) {',
			'	// Never let the cache layer take the site down - fall through to WordPress.',
			'}',
			'',
		);

		return str_replace(
			array( '%PLUGIN%', '%ENGINE%', '%CONFIG%' ),
			array( $plugin, $engine, $config ),
			implode( "\n", $lines )
		);
	}

	/** @return array{ok:bool,message:string} */
	public static function install() {
		if ( self::is_foreign() ) {
			return array( 'ok' => false, 'message' => 'Another plugin\'s advanced-cache.php is present, so it was left untouched. Page cache will run in compatibility mode.' );
		}
		if ( ! self::is_ours() || file_get_contents( self::path() ) !== self::contents() ) {
			if ( ! GSSO_Filesystem::write( self::path(), self::contents() ) ) {
				return array( 'ok' => false, 'message' => 'wp-content is not writable, so page cache will run in compatibility mode.' );
			}
			GSSO_Health::refresh( self::path() );
		}
		return self::enable_wp_cache();
	}

	public static function uninstall() {
		if ( self::is_ours() ) {
			wp_delete_file( self::path() );
		}
		self::disable_wp_cache();
	}

	/* ---------- wp-config.php ---------- */

	public static function config_path() {
		if ( file_exists( ABSPATH . 'wp-config.php' ) ) {
			return ABSPATH . 'wp-config.php';
		}
		$parent = dirname( ABSPATH ) . '/wp-config.php';
		if ( file_exists( $parent ) && ! file_exists( dirname( ABSPATH ) . '/wp-settings.php' ) ) {
			return $parent;
		}
		return '';
	}

	public static function enable_wp_cache() {
		if ( defined( 'WP_CACHE' ) && WP_CACHE ) {
			return array( 'ok' => true, 'message' => '' );
		}
		$file = self::config_path();
		if ( ! $file || ! wp_is_writable( $file ) ) {
			return array( 'ok' => false, 'message' => 'wp-config.php is not writable. Page cache runs in compatibility mode. For maximum speed add define( \'WP_CACHE\', true ); to wp-config.php.' );
		}

		$original = (string) file_get_contents( $file );

		// WP_CACHE defined as false by hand: respect the owner's choice.
		if ( preg_match( '/define\s*\(\s*[\'"]WP_CACHE[\'"]/i', $original ) ) {
			return array( 'ok' => false, 'message' => 'WP_CACHE is set to false in wp-config.php. Page cache runs in compatibility mode.' );
		}

		$line    = "define( 'WP_CACHE', true ); " . self::CONFIG_MARK;
		$updated = preg_replace( '/^<\?php\s*/', "<?php\n" . $line . "\n", $original, 1, $count );
		if ( ! $count || ! $updated ) {
			return array( 'ok' => false, 'message' => 'wp-config.php has an unusual format, so it was not modified. Page cache runs in compatibility mode.' );
		}

		// The original stays in memory; GSSO_Health reverts to it if the site stops responding.
		return GSSO_Health::guarded(
			function () use ( $file, $updated ) {
				return false !== @file_put_contents( $file, $updated, LOCK_EX );
			},
			function () use ( $file, $original ) {
				@file_put_contents( $file, $original, LOCK_EX );
			},
			'Enabling WP_CACHE',
			$file
		);
	}

	public static function disable_wp_cache() {
		$file = self::config_path();
		if ( ! $file || ! wp_is_writable( $file ) ) {
			return;
		}
		$original = (string) file_get_contents( $file );
		if ( false === strpos( $original, self::CONFIG_MARK ) ) {
			return; // We never added it, so we never remove it.
		}
		$updated = preg_replace( '/^.*' . preg_quote( self::CONFIG_MARK, '/' ) . '.*\R?/m', '', $original );
		if ( $updated && $updated !== $original ) {
			@file_put_contents( $file, $updated, LOCK_EX );
			GSSO_Health::refresh( $file );
		}
	}
}
