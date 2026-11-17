<?php
/**
 * Asset Manager: stop specific CSS / JS files loading on pages that don't use them.
 *
 * - Scan: an admin picks a page; the plugin requests that page once (as a
 *   logged-out visitor, bypassing caches) and records every stylesheet and
 *   script WordPress printed on it.
 * - Rules: per file (by its WordPress handle) either "unload on these pages"
 *   or "unload everywhere except these pages". Stored in one option.
 * - Apply: on the front end, matching files are dequeued before they print.
 *   A file another loaded file depends on is still loaded by WordPress, so a
 *   rule can never strand a dependent script. Rules follow Test mode and the
 *   same exclusions as the rest of the optimizer.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Assets {

	const OPTION = 'gsso_asset_rules';

	/** Handles that are never unloaded (the admin bar and core essentials). */
	const PROTECTED_HANDLES = array( 'admin-bar', 'jquery', 'jquery-core', 'jquery-migrate', 'wp-hooks', 'wp-i18n', 'dashicons' );

	/** @var bool|null Whether rules apply on this request. */
	private static $active = null;

	public static function init() {
		if ( is_admin() ) {
			add_action( 'wp_ajax_gsso_asset_scan', array( __CLASS__, 'ajax_scan' ) );
			add_action( 'wp_ajax_gsso_asset_rules', array( __CLASS__, 'ajax_save_rules' ) );
			return;
		}
		add_action( 'init', array( __CLASS__, 'maybe_start_scan' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'apply' ), PHP_INT_MAX );
		add_action( 'wp_print_styles', array( __CLASS__, 'apply' ), 0 );
		add_action( 'wp_print_scripts', array( __CLASS__, 'apply' ), 0 );
		add_action( 'wp_print_footer_scripts', array( __CLASS__, 'apply' ), 0 );
	}

	/* ======================================================================
	 * Rules
	 * ==================================================================== */

	/** @return array<int,array{type:string,handle:string,mode:string,paths:string[]}> */
	public static function rules() {
		$rules = get_option( self::OPTION, array() );
		return is_array( $rules ) ? self::sanitize_rules( $rules ) : array();
	}

	public static function sanitize_rules( $rules ) {
		$out  = array();
		$seen = array();
		foreach ( (array) $rules as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$type   = isset( $rule['type'] ) && 'js' === $rule['type'] ? 'js' : 'css';
			$handle = isset( $rule['handle'] ) ? substr( preg_replace( '/[^A-Za-z0-9_\-\.\/]/', '', (string) $rule['handle'] ), 0, 120 ) : '';
			$mode   = isset( $rule['mode'] ) && 'except' === $rule['mode'] ? 'except' : 'page';
			$paths  = array();
			foreach ( (array) ( isset( $rule['paths'] ) ? $rule['paths'] : array() ) as $path ) {
				$path = trim( sanitize_text_field( (string) $path ) );
				if ( '' !== $path ) {
					$paths[] = substr( $path, 0, 300 );
				}
			}
			$paths = array_values( array_unique( $paths ) );
			if ( '' === $handle || in_array( $handle, self::PROTECTED_HANDLES, true ) || ( 'page' === $mode && ! $paths ) || isset( $seen[ $type . ':' . $handle ] ) ) {
				continue;
			}
			$seen[ $type . ':' . $handle ] = true;
			$out[]                         = array(
				'type'   => $type,
				'handle' => $handle,
				'mode'   => $mode,
				'paths'  => array_slice( $paths, 0, 200 ),
			);
		}
		return array_slice( $out, 0, 500 );
	}

	/** Does a rule unload its file on $path? */
	public static function rule_unloads( array $rule, $path ) {
		$hit = false;
		foreach ( $rule['paths'] as $pattern ) {
			if ( GSSO_Request::url_matches( $path, $pattern ) ) {
				$hit = true;
				break;
			}
		}
		return 'page' === $rule['mode'] ? $hit : ! $hit;
	}

	private static function current_path() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		return (string) wp_parse_url( $uri, PHP_URL_PATH );
	}

	/* ======================================================================
	 * Front end
	 * ==================================================================== */

	private static function active() {
		if ( null !== self::$active ) {
			return self::$active;
		}
		self::$active = false;
		if ( self::scanning() || ! did_action( 'wp' ) || GSSO_Conflicts::blocks( 'files' ) ) {
			return false;
		}
		if ( GSSO_Settings::get( 'test_mode' ) && ! GSSO_Optimizer::is_admin_test() ) {
			return false;
		}
		self::$active = GSSO_Optimizer::should_run() && (bool) self::rules();
		return self::$active;
	}

	public static function apply() {
		if ( ! self::active() ) {
			return;
		}
		$path = self::current_path();
		foreach ( self::rules() as $rule ) {
			if ( ! self::rule_unloads( $rule, $path ) ) {
				continue;
			}
			if ( 'css' === $rule['type'] ) {
				wp_dequeue_style( $rule['handle'] );
			} else {
				wp_dequeue_script( $rule['handle'] );
			}
		}
	}

	/* ======================================================================
	 * Scan
	 * ==================================================================== */

	private static function scan_token() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified against a short-lived server-side token instead (loopback request has no user session).
		return isset( $_GET['gsso_scan'] ) ? preg_replace( '/[^a-zA-Z0-9]/', '', sanitize_text_field( wp_unslash( $_GET['gsso_scan'] ) ) ) : '';
	}

	public static function scanning() {
		$token = self::scan_token();
		return '' !== $token && strlen( $token ) === 32 && get_transient( 'gsso_scan_req_' . $token );
	}

	public static function maybe_start_scan() {
		if ( ! self::scanning() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// DONOTCACHEPAGE is the shared constant every page-cache plugin and host cache reads; it can't be prefixed.
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}
		add_action( 'wp_print_footer_scripts', array( __CLASS__, 'record' ), PHP_INT_MAX );
		add_action( 'shutdown', array( __CLASS__, 'record' ), 0 );
	}

	public static function record() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done  = true;
		$token = self::scan_token();
		$found = array();
		foreach ( array( 'css' => wp_styles(), 'js' => wp_scripts() ) as $type => $deps ) {
			foreach ( (array) $deps->done as $handle ) {
				if ( empty( $deps->registered[ $handle ] ) ) {
					continue;
				}
				$item    = $deps->registered[ $handle ];
				$found[] = array(
					'type'   => $type,
					'handle' => (string) $handle,
					'src'    => is_string( $item->src ) ? $item->src : '',
					'deps'   => array_values( array_map( 'strval', (array) $item->deps ) ),
				);
			}
		}
		set_transient( 'gsso_scan_res_' . $token, $found, 5 * MINUTE_IN_SECONDS );
	}

	/** Admin AJAX: scan a page and return its CSS/JS with the rule state of each. */
	public static function ajax_scan() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'gsso_ajax', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Your session expired. Reload the page and try again.' ), 403 );
		}
		$url  = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : home_url( '/' );
		$home = wp_parse_url( home_url() );
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( '' === $host ) {
			$url  = home_url( '/' . ltrim( $url, '/' ) );
			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		}
		if ( strtolower( $host ) !== strtolower( (string) $home['host'] ) ) {
			wp_send_json_error( array( 'message' => 'Enter a page on this website.' ), 400 );
		}

		$token = wp_generate_password( 32, false, false );
		set_transient( 'gsso_scan_req_' . $token, 1, MINUTE_IN_SECONDS );
		$scan_url = add_query_arg(
			array(
				'gsso_scan' => $token,
				'nocache'   => time(),
			),
			$url
		);
		$response = wp_remote_get(
			$scan_url,
			array(
				'timeout'     => 25,
				'redirection' => 3,
				'cookies'     => array(),
			)
		);
		delete_transient( 'gsso_scan_req_' . $token );
		$found = get_transient( 'gsso_scan_res_' . $token );
		delete_transient( 'gsso_scan_res_' . $token );

		if ( ! is_array( $found ) ) {
			$why = is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $response );
			wp_send_json_error( array( 'message' => 'Could not scan that page (' . $why . '). Check the address and try again.' ), 500 );
		}

		$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
		$path  = '' === $path ? '/' : $path;
		$rules = array();
		foreach ( self::rules() as $rule ) {
			$rules[ $rule['type'] . ':' . $rule['handle'] ] = $rule;
		}

		$assets = array();
		foreach ( $found as $item ) {
			if ( '' === $item['src'] ) {
				continue; // Inline-only core styles (block styles, global styles): nothing to download.
			}
			$key       = $item['type'] . ':' . $item['handle'];
			$file      = $item['src'] ? GSSO_Minifier::local_path( self::absolute( $item['src'] ) ) : '';
			$dependent = array();
			foreach ( $found as $other ) {
				if ( $other['type'] === $item['type'] && in_array( $item['handle'], $other['deps'], true ) ) {
					$dependent[] = $other['handle'];
				}
			}
			$state = 'load';
			if ( isset( $rules[ $key ] ) ) {
				$state = self::rule_unloads( $rules[ $key ], $path ) ? $rules[ $key ]['mode'] : 'load-rule';
			}
			$assets[] = array(
				'type'       => $item['type'],
				'handle'     => $item['handle'],
				'src'        => $item['src'] ? self::short_src( $item['src'] ) : '(inline only)',
				'size'       => $file ? size_format( (int) filesize( $file ) ) : '',
				'external'   => $item['src'] && ! $file,
				'requiredBy' => $dependent,
				'protected'  => in_array( $item['handle'], self::PROTECTED_HANDLES, true ),
				'state'      => $state,
			);
		}

		wp_send_json_success(
			array(
				'path'   => $path,
				'assets' => $assets,
				'rules'  => array_values( $rules ),
			)
		);
	}

	/** Admin AJAX: replace the whole rule list. */
	public static function ajax_save_rules() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'gsso_ajax', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Your session expired. Reload the page and try again.' ), 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every field is sanitized by sanitize_rules().
		$raw   = isset( $_POST['rules'] ) ? (string) wp_unslash( $_POST['rules'] ) : '[]';
		$rules = self::sanitize_rules( json_decode( $raw, true ) );
		update_option( self::OPTION, $rules, true );
		GSSO_Purge::purge_all();
		wp_send_json_success(
			array(
				'message' => 'Asset rules saved and cache cleared.',
				'rules'   => $rules,
			)
		);
	}

	private static function absolute( $src ) {
		if ( 0 === strpos( $src, '//' ) ) {
			return ( is_ssl() ? 'https:' : 'http:' ) . $src;
		}
		if ( 0 === strpos( $src, '/' ) ) {
			return site_url( $src );
		}
		return $src;
	}

	private static function short_src( $src ) {
		$src = preg_replace( '#^https?:#i', '', (string) $src );
		foreach ( array( home_url(), site_url() ) as $base ) {
			$host = (string) wp_parse_url( $base, PHP_URL_HOST );
			$port = wp_parse_url( $base, PHP_URL_PORT );
			$src  = str_replace( '//' . $host . ( $port ? ':' . $port : '' ), '', $src );
		}
		$src = preg_replace( '#\?.*$#', '', $src );
		return strlen( $src ) > 90 ? '…' . substr( $src, -88 ) : $src;
	}
}
