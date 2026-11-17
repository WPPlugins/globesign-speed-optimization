<?php
/**
 * HTML output optimizer.
 *
 * Each optimization runs as an isolated step. If a step throws, returns
 * nothing, or damages the document structure, that step is discarded and the
 * page continues with the previous (working) HTML. The visitor always gets a
 * page.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Optimizer {

	/** @var array<string,string> Placeholder => protected markup. */
	private $protected = array();

	/** @var bool File optimizations (HTML/CSS/JS) allowed on this request. */
	private $files_allowed = true;

	/* ======================================================================
	 * Entry points
	 * ==================================================================== */

	/** Should the optimizer touch this request at all? Called at template_redirect. */
	public static function should_run() {
		if ( is_admin() || is_feed() || is_robots() || is_trackback() || is_customize_preview() || wp_doing_ajax() ) {
			return false;
		}
		if ( function_exists( 'is_embed' ) && is_embed() ) {
			return false;
		}
		if ( self::is_builder_request() ) {
			return false;
		}
		// AMP pages have strict rules - never touch them.
		if ( ( function_exists( 'amp_is_request' ) && amp_is_request() ) || ( function_exists( 'is_amp_endpoint' ) && is_amp_endpoint() ) ) {
			return false;
		}
		// Logged-in users see the untouched site (protects editors & page builders),
		// unless an admin is explicitly testing with ?gsso_test=1.
		if ( is_user_logged_in() && ! self::is_admin_test() ) {
			return false;
		}
		if ( is_singular() && GSSO_Metabox::is_disabled( get_queried_object_id(), 'optimize' ) ) {
			return false;
		}
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/', PHP_URL_PATH );
		foreach ( GSSO_Settings::lines( 'optimize_exclude_urls' ) as $rule ) {
			if ( GSSO_Request::url_matches( $path, $rule ) ) {
				return false;
			}
		}
		return (bool) apply_filters( 'gsso_should_optimize', true );
	}

	public static function is_admin_test() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['gsso_test'] ) && current_user_can( 'manage_options' );
	}

	private static function is_builder_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$params = array( 'elementor-preview', 'fl_builder', 'et_fb', 'ct_builder', 'bricks', 'vc_editable', 'vcv-action', 'brizy-edit', 'brizy-edit-iframe', 'tve', 'preview', 'customize_changeset_uuid', 'siteorigin_panels_live_editor', 'cs-render', 'zionbuilder-preview', 'breakdance', 'oxygen_iframe' );
		foreach ( $params as $param ) {
			if ( isset( $_GET[ $param ] ) ) {
				return true;
			}
		}
		// phpcs:enable
		return false;
	}

	public function process( $html ) {
		if ( ! is_string( $html ) || '' === $html || false === stripos( $html, '<html' ) || false === stripos( $html, '</html>' ) ) {
			return $html;
		}
		if ( preg_match( '/<html[^>]+\b(amp|⚡)\b/i', $html ) ) {
			return $html;
		}

		$this->files_allowed = ! GSSO_Settings::get( 'test_mode' ) || self::is_admin_test();
		$files_blocked_by    = GSSO_Conflicts::blocks( 'files' );
		$lazy_blocked_by     = GSSO_Conflicts::blocks( 'lazy' );

		$steps = array();

		// Theme compatibility fixes that stop the page jumping (always on: they
		// only change code that would otherwise run a moment later).
		$steps['theme_fixes'] = array( $this, 'theme_fixes' );

		if ( GSSO_Settings::get( 'google_fonts_swap' ) ) {
			$steps['fonts_swap'] = array( $this, 'google_fonts_swap' );
		}
		if ( GSSO_Settings::get( 'font_display_swap' ) ) {
			$steps['font_display'] = array( $this, 'inline_font_display' );
		}
		$steps['resource_hints'] = array( $this, 'resource_hints' );

		if ( ! $lazy_blocked_by && ( GSSO_Settings::get( 'lazy_images' ) || GSSO_Settings::get( 'lazy_iframes' ) ) ) {
			$steps['lazy_load'] = array( $this, 'lazy_load' );
		}
		if ( GSSO_Settings::get( 'image_dimensions' ) ) {
			$steps['image_dimensions'] = array( $this, 'image_dimensions' );
		}

		if ( $this->files_allowed && ! $files_blocked_by ) {
			if ( GSSO_Settings::get( 'combine_css' ) ) {
				$steps['combine_css'] = array( $this, 'combine_css' );
			}
			if ( GSSO_Settings::get( 'minify_css' ) ) {
				$steps['minify_css'] = array( $this, 'minify_css' );
			}
			if ( GSSO_Settings::get( 'minify_js' ) || GSSO_Settings::get( 'delay_js' ) || GSSO_Settings::get( 'defer_js' ) ) {
				$steps['scripts'] = array( $this, 'scripts' );
			}
			if ( GSSO_Settings::get( 'minify_html' ) ) {
				$steps['minify_html'] = array( $this, 'minify_html' );
			}
		}

		$steps = apply_filters( 'gsso_optimizer_steps', $steps, $this );

		foreach ( $steps as $name => $callback ) {
			$html = $this->safe_step( $name, $callback, $html );
		}

		return $html;
	}

	/** Run one step; discard its result if it fails or damages the page. */
	private function safe_step( $name, $callback, $html ) {
		try {
			$this->protected = array();
			$result          = call_user_func( $callback, $html );
			$result          = $this->restore( (string) $result );
		} catch ( \Throwable $e ) {
			GSSO_Logger::error( sprintf( 'Optimization step "%s" failed and was skipped: %s', $name, $e->getMessage() ) );
			return $html;
		}

		if ( ! $this->structure_ok( $html, $result ) ) {
			GSSO_Logger::error( sprintf( 'Optimization step "%s" produced invalid HTML and was skipped on %s.', $name, isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' ) );
			return $html;
		}
		return $result;
	}

	/** Cheap structural sanity checks between before/after. */
	private function structure_ok( $before, $after ) {
		if ( '' === trim( $after ) || false === stripos( $after, '</html>' ) || false === stripos( $after, '</body>' ) ) {
			return false;
		}
		if ( false !== strpos( $after, '%%GSSO_' ) ) {
			return false; // A placeholder was not restored.
		}
		foreach ( array( 'body', 'head' ) as $tag ) {
			if ( preg_match_all( '/<' . $tag . '[\s>]/i', $before ) !== preg_match_all( '/<' . $tag . '[\s>]/i', $after ) ) {
				return false;
			}
		}
		// Shrinking a page by more than half is never expected.
		return strlen( $after ) > strlen( $before ) * 0.5;
	}

	/* ======================================================================
	 * Protection helpers
	 * ==================================================================== */

	private function protect( $html, $pattern ) {
		return preg_replace_callback(
			$pattern,
			function ( $m ) {
				$key                     = '%%GSSO_' . count( $this->protected ) . '_' . wp_rand( 1000, 9999 ) . '%%';
				$this->protected[ $key ] = $m[0];
				return $key;
			},
			$html
		);
	}

	private function restore( $html ) {
		if ( empty( $this->protected ) ) {
			return $html;
		}
		// Restore in reverse so nested protections unwind correctly.
		foreach ( array_reverse( $this->protected, true ) as $key => $value ) {
			$html = str_replace( $key, $value, $html );
		}
		$this->protected = array();
		return $html;
	}

	private static function get_attr( $tag, $name ) {
		if ( preg_match( '/\s' . preg_quote( $name, '/' ) . '\s*=\s*(["\'])(.*?)\1/is', $tag, $m ) ) {
			return $m[2];
		}
		if ( preg_match( '/\s' . preg_quote( $name, '/' ) . '\s*=\s*([^\s"\'>]+)/i', $tag, $m ) ) {
			return $m[1];
		}
		return null;
	}

	private static function has_attr( $tag, $name ) {
		return (bool) preg_match( '/\s' . preg_quote( $name, '/' ) . '(\s|=|>|\/)/i', $tag );
	}

	private static function set_attr( $tag, $name, $value ) {
		$value = esc_attr( $value );
		if ( null !== self::get_attr( $tag, $name ) ) {
			return preg_replace_callback(
				'/(\s' . preg_quote( $name, '/' ) . '\s*=\s*)(["\'])(.*?)\2|(\s' . preg_quote( $name, '/' ) . '\s*=\s*)([^\s"\'>]+)/is',
				function ( $m ) use ( $name, $value ) {
					return ' ' . $name . '="' . $value . '"';
				},
				$tag,
				1
			);
		}
		return preg_replace( '/^<([a-z0-9]+)/i', '<$1 ' . $name . '="' . $value . '"', $tag, 1 );
	}

	private static function add_bool_attr( $tag, $name ) {
		if ( self::has_attr( $tag, $name ) ) {
			return $tag;
		}
		return preg_replace( '/^<([a-z0-9]+)/i', '<$1 ' . $name, $tag, 1 );
	}

	private static function remove_attr( $tag, $name ) {
		return preg_replace( '/\s' . preg_quote( $name, '/' ) . '(\s*=\s*(["\']).*?\2|\s*=\s*[^\s"\'>]+)?(?=[\s>\/])/is', '', $tag );
	}

	private static function matches_any( $haystack, array $needles ) {
		foreach ( $needles as $needle ) {
			if ( '' !== $needle && false !== stripos( $haystack, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/* ======================================================================
	 * Steps
	 * ==================================================================== */

	/** Add display=swap to Google Fonts so text is visible while fonts load. */
	public function google_fonts_swap( $html ) {
		return preg_replace_callback(
			'#(<link[^>]+href=(["\']))(https?:)?//fonts\.googleapis\.com/css2?\?([^"\']*)(\2)#i',
			function ( $m ) {
				if ( false !== stripos( $m[4], 'display=' ) ) {
					return $m[0];
				}
				$sep = false !== strpos( $m[4], '&amp;' ) ? '&amp;' : '&';
				return $m[1] . $m[3] . '//fonts.googleapis.com/css' . ( false !== stripos( $m[0], '/css2?' ) ? '2' : '' ) . '?' . $m[4] . $sep . 'display=swap' . $m[5];
			},
			$html
		);
	}

	/** font-display:swap for @font-face rules in inline <style> blocks. */
	public function inline_font_display( $html ) {
		if ( false === stripos( $html, '@font-face' ) ) {
			return $html;
		}
		$out = preg_replace_callback(
			'#(<style\b[^>]*>)(.*?)(</style>)#is',
			function ( $m ) {
				return $m[1] . GSSO_Minifier::font_display_swap( $m[2] ) . $m[3];
			},
			$html
		);
		return is_string( $out ) ? $out : $html;
	}

	/** dns-prefetch, preconnect, font and image preloads, inserted at the top of <head>. */
	public function resource_hints( $html ) {
		$tags = array();
		foreach ( GSSO_Settings::lines( 'preconnect' ) as $url ) {
			$tags[] = '<link rel="preconnect" href="' . esc_url( $url ) . '" crossorigin>';
		}
		foreach ( GSSO_Settings::lines( 'dns_prefetch' ) as $url ) {
			$tags[] = '<link rel="dns-prefetch" href="' . esc_url( $url ) . '">';
		}
		foreach ( GSSO_Settings::lines( 'preload_fonts' ) as $url ) {
			$ext  = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
			$mime = array(
				'woff2' => 'font/woff2',
				'woff'  => 'font/woff',
				'ttf'   => 'font/ttf',
				'otf'   => 'font/otf',
			);
			if ( isset( $mime[ $ext ] ) ) {
				$tags[] = '<link rel="preload" href="' . esc_url( $url ) . '" as="font" type="' . $mime[ $ext ] . '" crossorigin>';
			}
		}
		foreach ( GSSO_Settings::lines( 'preload_images' ) as $line ) {
			$media = '';
			if ( preg_match( '/^(mobile|desktop)\s*:\s*(.+)$/i', $line, $mm ) ) {
				$media = 'mobile' === strtolower( $mm[1] ) ? '(max-width: 767px)' : '(min-width: 768px)';
				$line  = trim( $mm[2] );
			}
			if ( ! preg_match( '#^(https?:)?//|^/#i', $line ) ) {
				continue;
			}
			$tags[] = '<link rel="preload" as="image" href="' . esc_url( $line ) . '" fetchpriority="high"' . ( $media ? ' media="' . esc_attr( $media ) . '"' : '' ) . '>';
		}
		if ( empty( $tags ) ) {
			return $html;
		}
		$insert = "\n" . implode( "\n", $tags );
		return preg_replace_callback(
			'/<head(\s[^>]*)?>/i',
			function ( $m ) use ( $insert ) {
				return $m[0] . $insert;
			},
			$html,
			1
		);
	}

	/** Native lazy loading. The first N images are left eager to protect LCP. */
	public function lazy_load( $html ) {
		$html     = $this->protect( $html, '#<noscript\b.*?</noscript>|<script\b.*?</script>|<template\b.*?</template>|<!--.*?-->#is' );
		$excludes = GSSO_Settings::lines( 'lazy_exclude' );
		$skip     = (int) GSSO_Settings::get( 'lazy_skip_first' );
		$count    = 0;

		// Only process the body - images in <head> (rare) are left alone.
		$body_pos = stripos( $html, '<body' );
		if ( false === $body_pos ) {
			return $html;
		}
		$head = substr( $html, 0, $body_pos );
		$body = substr( $html, $body_pos );

		if ( GSSO_Settings::get( 'lazy_images' ) ) {
			$body = preg_replace_callback(
				'/<img\b[^>]*>/i',
				function ( $m ) use ( &$count, $skip, $excludes ) {
					$tag = $m[0];
					$count++;
					if ( $count <= $skip ) {
						return $tag;
					}
					if ( self::has_attr( $tag, 'loading' ) || self::has_attr( $tag, 'data-src' ) || self::has_attr( $tag, 'data-lazy-src' )
						|| self::matches_any( $tag, $excludes ) || preg_match( '/class=(["\'])[^"\']*\blazy(load)?\b/i', $tag ) ) {
						return $tag;
					}
					$tag = self::set_attr( $tag, 'loading', 'lazy' );
					if ( ! self::has_attr( $tag, 'decoding' ) ) {
						$tag = self::set_attr( $tag, 'decoding', 'async' );
					}
					return $tag;
				},
				$body
			);
		}

		if ( GSSO_Settings::get( 'lazy_iframes' ) ) {
			$body = preg_replace_callback(
				'/<iframe\b[^>]*>/i',
				function ( $m ) use ( $excludes ) {
					$tag = $m[0];
					if ( self::has_attr( $tag, 'loading' ) || self::has_attr( $tag, 'data-src' ) || self::matches_any( $tag, $excludes ) ) {
						return $tag;
					}
					return self::set_attr( $tag, 'loading', 'lazy' );
				},
				$body
			);
		}

		return $head . $body;
	}

	/** Add missing width/height to local images to prevent layout shift (CLS). */
	public function image_dimensions( $html ) {
		$html = $this->protect( $html, '#<noscript\b.*?</noscript>|<script\b.*?</script>|<!--.*?-->#is' );
		return preg_replace_callback(
			'/<img\b[^>]*>/i',
			function ( $m ) {
				$tag = $m[0];
				if ( self::has_attr( $tag, 'width' ) || self::has_attr( $tag, 'height' ) ) {
					return $tag;
				}
				$src = self::get_attr( $tag, 'src' );
				if ( ! $src || 0 === stripos( $src, 'data:' ) || preg_match( '/\.svg(\?|$)/i', $src ) ) {
					return $tag;
				}
				$file = GSSO_Minifier::local_path( $src );
				if ( ! $file ) {
					return $tag;
				}
				$size = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $file ) : @getimagesize( $file );
				if ( ! $size || empty( $size[0] ) || empty( $size[1] ) ) {
					return $tag;
				}
				$tag = self::set_attr( $tag, 'width', (string) $size[0] );
				return self::set_attr( $tag, 'height', (string) $size[1] );
			},
			$html
		);
	}

	/**
	 * Combine stylesheets in <head> that already load one after another.
	 *
	 * A group only grows while consecutive tags are combinable local
	 * stylesheets with the same media. Any inline style, script, noscript,
	 * conditional comment or other stylesheet ends the group, so the cascade
	 * order is exactly what it was.
	 */
	public function combine_css( $html ) {
		$end = stripos( $html, '</head>' );
		if ( false === $end ) {
			return $html;
		}
		$head     = substr( $html, 0, $end );
		$excludes = GSSO_Settings::lines( 'combine_css_exclude' );
		if ( ! preg_match_all( '#<!--.*?-->|<noscript\b.*?</noscript>|<style\b.*?</style>|<script\b.*?</script>|<template\b.*?</template>|<link\b[^>]*>#is', $head, $tokens, PREG_OFFSET_CAPTURE ) ) {
			return $html;
		}

		$groups  = array();
		$current = array();
		$media   = null;
		$flush   = function () use ( &$groups, &$current, &$media ) {
			if ( count( $current ) > 1 ) {
				$groups[] = array(
					'items' => $current,
					'media' => $media,
				);
			}
			$current = array();
			$media   = null;
		};

		foreach ( $tokens[0] as $token ) {
			list( $tag, $offset ) = $token;
			if ( 0 !== stripos( $tag, '<link' ) ) {
				$flush();
				continue;
			}
			$rel = strtolower( trim( (string) self::get_attr( $tag, 'rel' ) ) );
			if ( 'stylesheet' !== $rel ) {
				// Preloads, icons and other links don't affect styling order.
				continue;
			}
			$href = (string) self::get_attr( $tag, 'href' );
			$m    = strtolower( trim( (string) self::get_attr( $tag, 'media' ) ) );
			$m    = '' === $m ? 'all' : $m;
			$ok   = '' !== $href
				&& ! self::matches_any( $tag, $excludes )
				&& ! self::has_attr( $tag, 'data-no-optimize' )
				&& ! self::has_attr( $tag, 'integrity' )
				&& ! self::has_attr( $tag, 'disabled' )
				&& ! self::has_attr( $tag, 'onload' )
				&& ! self::has_attr( $tag, 'title' )
				&& GSSO_Minifier::can_combine( $href );
			if ( ! $ok ) {
				$flush();
				continue;
			}
			if ( null !== $media && $m !== $media ) {
				$flush();
			}
			$media     = $m;
			$current[] = array(
				'tag'    => $tag,
				'offset' => $offset,
				'href'   => $href,
			);
		}
		$flush();

		if ( ! $groups ) {
			return $html;
		}

		// Replace from the end so earlier offsets stay valid.
		$edits = array();
		foreach ( $groups as $group ) {
			$url = GSSO_Minifier::combined_url( wp_list_pluck( $group['items'], 'href' ) );
			if ( '' === $url ) {
				continue;
			}
			$ids = array();
			foreach ( $group['items'] as $item ) {
				$id = (string) self::get_attr( $item['tag'], 'id' );
				if ( '' !== $id ) {
					$ids[] = $id;
				}
			}
			$link = '<link rel="stylesheet" id="gsso-combined-' . esc_attr( substr( md5( $url ), 0, 8 ) ) . '" href="' . esc_url( $url ) . '"' . ( 'all' !== $group['media'] ? ' media="' . esc_attr( $group['media'] ) . '"' : '' ) . ' data-gsso-combined="' . esc_attr( implode( ' ', array_slice( $ids, 0, 40 ) ) ) . '">';
			foreach ( $group['items'] as $i => $item ) {
				// The combined file takes the place of the first file; the rest are removed.
				$edits[] = array( $item['offset'], strlen( $item['tag'] ), 0 === $i ? $link : '' );
			}
		}
		usort(
			$edits,
			function ( $a, $b ) {
				return $b[0] - $a[0];
			}
		);
		foreach ( $edits as $edit ) {
			$head = substr_replace( $head, $edit[2], $edit[0], $edit[1] );
		}
		return $head . substr( $html, $end );
	}

	public function minify_css( $html ) {
		$html     = $this->protect( $html, '#<!--\[if.*?<!\[endif\]-->|<noscript\b.*?</noscript>#is' );
		$excludes = GSSO_Settings::lines( 'minify_css_exclude' );

		return preg_replace_callback(
			'/<link\b[^>]*>/i',
			function ( $m ) use ( $excludes ) {
				$tag = $m[0];
				$rel = strtolower( (string) self::get_attr( $tag, 'rel' ) );
				if ( 'stylesheet' !== $rel ) {
					return $tag;
				}
				$href = self::get_attr( $tag, 'href' );
				if ( ! $href || self::matches_any( $tag, $excludes ) || self::has_attr( $tag, 'data-no-optimize' ) || self::has_attr( $tag, 'integrity' ) ) {
					return $tag;
				}
				$new = GSSO_Minifier::minified_url( $href, 'css' );
				return $new ? self::set_attr( $tag, 'href', $new ) : $tag;
			},
			$html
		);
	}

	/**
	 * Script handling: minify, delay and defer.
	 *
	 * Defer keeps execution order intact: external scripts get `defer`, and
	 * inline scripts are turned into deferred data: URI scripts so they still
	 * run after the scripts they depend on. Any script that must stay
	 * synchronous (excluded, document.write, etc.) also keeps every script
	 * above it synchronous, because it may depend on them.
	 */
	/**
	 * StylemixThemes themes (Consulting and others) size their "Spacing" blocks
	 * with an inline script right after each block, but only on document ready,
	 * so every spacer is 0px tall at first paint and the page jumps when they
	 * open (370px on the Consulting hero). jQuery is loaded in <head>, so the
	 * script can size its block immediately; the ready/resize handlers stay.
	 * The script is also marked so Defer/Delay leave it in place.
	 */
	public function theme_fixes( $html ) {
		if ( false === strpos( $html, 'stmSpacing' ) ) {
			return $html;
		}
		return preg_replace_callback(
			'#<script\b([^>]*)>(.*?)</script>#is',
			function ( $m ) {
				if ( false !== stripos( $m[1], 'src=' ) || false === strpos( $m[2], 'spacingID' ) ) {
					return $m[0];
				}
				$body = preg_replace(
					'/\$\(\s*document\s*\)\.ready\(\s*function\s*\(\)\s*\{\s*stmSpacing\(\);\s*\}\s*\);/',
					'stmSpacing(); $(document).ready(function() { stmSpacing(); });',
					$m[2],
					1,
					$count
				);
				if ( ! $count ) {
					return $m[0];
				}
				return '<script data-no-defer="1"' . $m[1] . '>' . $body . '</script>';
			},
			$html
		);
	}

	/** Turn a script into one that runs on interaction (or after the timeout). */
	private static function delay_script( array $s ) {
		$open = self::set_attr( $s['open'], 'type', 'gsso/delay' );
		if ( $s['src'] ) {
			$open = self::set_attr( $open, 'data-gsso-src', $s['src'] );
			$open = self::remove_attr( $open, 'src' );
		}
		$s['open']    = $open;
		$s['is_js']   = false; // No longer participates in defer.
		$s['delayed'] = true;
		return $s;
	}

	/**
	 * A script that needs a delayed script must be delayed too, or it runs first
	 * and fails (for example Contact Form 7's reCAPTCHA code when Google's
	 * reCAPTCHA is delayed: "grecaptcha is not defined", and the form never gets
	 * its token). Uses WordPress's own dependency list for enqueued scripts.
	 */
	private static function delay_dependents( array $scripts ) {
		if ( ! function_exists( 'wp_scripts' ) ) {
			return $scripts;
		}
		$registered = wp_scripts()->registered;

		// Script handles on this page, from WordPress's id="{handle}-js" pattern.
		$main   = array(); // handle => index of the script tag.
		$inline = array(); // handle => indexes of its -js-before / -js-after code.
		foreach ( $scripts as $i => $s ) {
			$id = (string) self::get_attr( $s['open'], 'id' );
			if ( preg_match( '/^(.+)-js$/', $id, $m ) ) {
				$main[ $m[1] ] = $i;
			} elseif ( preg_match( '/^(.+)-js-(before|after)$/', $id, $m ) ) {
				$inline[ $m[1] ][] = $i;
			}
		}

		$delayed = array();
		foreach ( $main as $handle => $i ) {
			if ( ! empty( $scripts[ $i ]['delayed'] ) ) {
				$delayed[ $handle ] = true;
			}
		}
		if ( ! $delayed ) {
			return $scripts;
		}

		$needs_delayed = function ( $handle, array $seen = array() ) use ( &$needs_delayed, $registered, &$delayed ) {
			if ( isset( $seen[ $handle ] ) || empty( $registered[ $handle ] ) ) {
				return false;
			}
			$seen[ $handle ] = true;
			foreach ( (array) $registered[ $handle ]->deps as $dep ) {
				if ( isset( $delayed[ $dep ] ) || $needs_delayed( $dep, $seen ) ) {
					return true;
				}
			}
			return false;
		};

		do {
			$added = false;
			foreach ( $main as $handle => $i ) {
				$s = $scripts[ $i ];
				if ( isset( $delayed[ $handle ] ) || ! $s['is_js'] || $s['no_opt'] || $s['module'] ) {
					continue;
				}
				if ( $needs_delayed( $handle ) ) {
					$scripts[ $i ]      = self::delay_script( $s );
					$delayed[ $handle ] = true;
					$added              = true;
					foreach ( isset( $inline[ $handle ] ) ? $inline[ $handle ] : array() as $j ) {
						if ( $scripts[ $j ]['is_js'] && trim( (string) $scripts[ $j ]['body'] ) !== '' ) {
							$scripts[ $j ] = self::delay_script( $scripts[ $j ] );
						}
					}
				}
			}
		} while ( $added );

		return $scripts;
	}

	public function scripts( $html ) {
		$html = $this->protect( $html, '#<!--\[if.*?<!\[endif\]-->|<noscript\b.*?</noscript>|<template\b.*?</template>#is' );

		$minify      = (bool) GSSO_Settings::get( 'minify_js' );
		$defer       = (bool) GSSO_Settings::get( 'defer_js' );
		$delay       = (bool) GSSO_Settings::get( 'delay_js' );
		$delay_all   = 'all' === GSSO_Settings::get( 'delay_js_mode' );
		$delay_list  = GSSO_Settings::lines( 'delay_js_list' );
		$delay_skip  = GSSO_Settings::lines( 'delay_js_exclude' );
		$defer_skip  = GSSO_Settings::lines( 'defer_js_exclude' );
		$minify_skip = GSSO_Settings::lines( 'minify_js_exclude' );

		if ( ! preg_match_all( '#<script\b([^>]*)>(.*?)</script>#is', $html, $found, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			return $html;
		}

		// Build a model of every script.
		$scripts = array();
		foreach ( $found as $match ) {
			$open    = '<script' . $match[1][0] . '>';
			$type    = strtolower( trim( (string) self::get_attr( $open, 'type' ) ) );
			$is_js   = '' === $type || in_array( $type, array( 'text/javascript', 'application/javascript', 'module', 'text/ecmascript' ), true );
			$src     = self::get_attr( $open, 'src' );
			$scripts[] = array(
				'full'     => $match[0][0],
				'offset'   => $match[0][1],
				'open'     => $open,
				'body'     => $match[2][0],
				'src'      => $src,
				'orig'     => (string) $src, // Exclusion rules always match the original URL.
				'is_js'    => $is_js,
				'module'   => 'module' === $type,
				'async'    => self::has_attr( $open, 'async' ),
				'deferred' => self::has_attr( $open, 'defer' ),
				'no_opt'   => self::has_attr( $open, 'data-no-optimize' ) || self::has_attr( $open, 'data-no-defer' ) || self::has_attr( $open, 'data-cfasync' ) || self::has_attr( $open, 'data-pagespeed-no-defer' ),
				'new'      => null,
			);
		}

		// Pass 1: minify.
		if ( $minify ) {
			foreach ( $scripts as $i => $s ) {
				if ( ! $s['is_js'] || $s['no_opt'] || ! $s['src'] || self::matches_any( $s['src'], $minify_skip ) || self::has_attr( $s['open'], 'integrity' ) ) {
					continue;
				}
				$new = GSSO_Minifier::minified_url( $s['src'], 'js' );
				if ( $new ) {
					$scripts[ $i ]['open'] = self::set_attr( $s['open'], 'src', $new );
					$scripts[ $i ]['src']  = $new;
				}
			}
		}

		// Pass 2: delay.
		// "Listed" mode only targets self-contained third-party trackers.
		// "All" mode walks bottom-up: a script that must keep running normally
		// may depend on anything above it, so nothing above it is delayed.
		if ( $delay ) {
			$blocked = false;
			for ( $i = count( $scripts ) - 1; $i >= 0; $i-- ) {
				$s = $scripts[ $i ];
				if ( ! $s['is_js'] ) {
					continue;
				}
				$haystack = $s['src'] ? $s['orig'] : $s['body'];
				if ( '' === trim( (string) $haystack ) ) {
					continue;
				}

				if ( $delay_all ) {
					$keep = $s['no_opt'] || $s['module'] || self::matches_any( $haystack . ' ' . $s['open'], $delay_skip );
					if ( $keep || $blocked ) {
						if ( ! $s['async'] ) {
							$blocked = true;
						}
						continue;
					}
				} elseif ( $s['no_opt'] || $s['module'] || ! self::matches_any( $haystack, $delay_list ) || self::matches_any( $haystack . ' ' . $s['open'], $delay_skip ) ) {
					continue;
				}

				$scripts[ $i ] = self::delay_script( $scripts[ $i ] );
			}

			if ( ! $delay_all ) {
				$scripts = self::delay_dependents( $scripts );
			}
		}

		// Pass 2: defer, walking bottom-up so a blocking script protects everything above it.
		if ( $defer ) {
			$blocked = false;
			for ( $i = count( $scripts ) - 1; $i >= 0; $i-- ) {
				$s = $scripts[ $i ];
				if ( ! $s['is_js'] || $s['module'] ) {
					continue; // Non-JS, delayed and module scripts don't block ordering.
				}
				if ( $s['async'] ) {
					continue; // Async scripts are unordered by design.
				}
				$must_stay_sync = $s['no_opt']
					|| self::matches_any( $s['orig'] . ' ' . $s['open'], $defer_skip )
					|| ( ! $s['src'] && self::matches_any( $s['body'], $defer_skip ) )
					|| ( ! $s['src'] && preg_match( '/document\s*\.\s*write/i', $s['body'] ) )
					|| self::has_attr( $s['open'], 'nomodule' );

				if ( $must_stay_sync || $blocked ) {
					$blocked = true;
					continue;
				}

				if ( $s['src'] ) {
					$scripts[ $i ]['open'] = self::add_bool_attr( $s['open'], 'defer' );
				} elseif ( '' !== trim( $s['body'] ) ) {
					// Inline -> deferred data: URI script, preserving order and global scope.
					$open = self::set_attr( $s['open'], 'src', 'data:text/javascript;base64,' . base64_encode( $s['body'] ) );
					$open = self::add_bool_attr( $open, 'defer' );
					$scripts[ $i ]['open'] = $open;
					$scripts[ $i ]['body'] = '';
				}
			}
		}

		// Rebuild the document from the end so offsets stay valid.
		$needs_loader = false;
		for ( $i = count( $scripts ) - 1; $i >= 0; $i-- ) {
			$s   = $scripts[ $i ];
			$new = $s['open'] . $s['body'] . '</script>';
			if ( ! empty( $s['delayed'] ) ) {
				$needs_loader = true;
			}
			if ( $new !== $s['full'] ) {
				$html = substr_replace( $html, $new, $s['offset'], strlen( $s['full'] ) );
			}
		}

		if ( $needs_loader ) {
			$pos = strripos( $html, '</body>' );
			if ( false !== $pos ) {
				$html = substr_replace( $html, $this->delay_loader() . "\n", $pos, 0 );
			}
		}

		return $html;
	}

	/** Inline loader that runs delayed scripts in order on first interaction. */
	private function delay_loader() {
		$timeout = (int) GSSO_Settings::get( 'delay_js_timeout' );
		$js      = file_get_contents( GSSO_DIR . 'assets/delay.js' );
		$js      = str_replace( '__GSSO_TIMEOUT__', (string) ( $timeout * 1000 ), (string) $js );
		return '<script id="gsso-delay-loader" data-no-optimize="1">' . $js . '</script>';
	}

	/**
	 * Conservative HTML minification: strips comments and collapses whitespace
	 * runs to a single space. Never touches pre/textarea/script/style/code.
	 */
	public function minify_html( $html ) {
		$html = $this->protect( $html, '#<(pre|textarea|script|style|code|svg)\b.*?</\1>#is' );
		// Keep IE conditionals, ESI/indexing directives, and framework hydration markers (<!--[-->, <!---->).
		$html = $this->protect( $html, '#<!--\[if.*?<!\[endif\]-->|<!--\s*(/?esi|noindex|googleoff|googleon|wp:|/wp:).*?-->|<!--[\[\]]?-->|<!--\s+-->#is' );

		// Remove remaining HTML comments.
		$html = preg_replace( '/<!--(?!\s*%%GSSO_).*?-->/s', '', $html );
		// Collapse whitespace (keeps one space, so inline elements stay separated).
		$html = preg_replace( '/[ \t]*(\r\n|\r|\n)[ \t\r\n]*/', "\n", $html );
		$html = preg_replace( '/[ \t]{2,}/', ' ', $html );

		return $html;
	}
}
