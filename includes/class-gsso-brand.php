<?php
/**
 * GlobeSign brand: names, links, logo and menu icon in one place.
 *
 * To rebrand, change the constants below (or filter 'gsso_brand').
 * Colours live in assets/admin.css as CSS variables (--gs-*).
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Brand {

	const COMPANY      = 'GlobeSign';
	const PRODUCT      = 'GlobeSign Speed Optimization';
	const SHORT        = 'GlobeSign Speed';
	const TAGLINE      = 'Speed optimization that never breaks your site';
	const SITE_URL     = 'https://www.globesign.com/';
	const SUPPORT_URL  = 'https://www.globesign.com/contact-us/';
	const PLANS_URL    = 'https://www.globesign.com/website-maintenance-packages-toronto/';
	const SIGNUP_URL   = 'https://www.globesign.com/contact-us/';

	/** @return array<string,string> */
	public static function get() {
		return apply_filters(
			'gsso_brand',
			array(
				'company'     => self::COMPANY,
				'product'     => self::PRODUCT,
				'short'       => self::SHORT,
				'tagline'     => self::TAGLINE,
				'site_url'    => self::SITE_URL,
				'support_url' => self::SUPPORT_URL,
				'plans_url'   => self::PLANS_URL,
				'signup_url'  => self::SIGNUP_URL,
			)
		);
	}

	/** Add GlobeSign campaign tags to an outbound link. */
	public static function link( $url, $content = '', $medium = 'plugin' ) {
		return add_query_arg(
			array_filter(
				array(
					'utm_source'   => 'globesign-speed-optimization',
					'utm_medium'   => $medium,
					'utm_campaign' => 'wp-plugin',
					'utm_content'  => $content,
				)
			),
			$url
		);
	}

	/**
	 * GlobeSign Speed icon: the GlobeSign ring with a speed bolt (same art as the WordPress.org icon).
	 *
	 * @param int $size Pixel size.
	 */
	public static function mark( $size = 28 ) {
		static $n = 0;
		$n++;
		$id = 'gsso-i' . $n;
		return '<svg class="gsso-mark" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 256 256" aria-hidden="true" focusable="false">'
			. '<defs>'
			. '<linearGradient id="' . $id . 'a" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#6fa8f0"/><stop offset=".5" stop-color="#0051b0"/><stop offset="1" stop-color="#9cc3f2"/></linearGradient>'
			. '<linearGradient id="' . $id . 'b" x1="1" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0051b0"/><stop offset="1" stop-color="#cfe1f8"/></linearGradient>'
			. '<linearGradient id="' . $id . 'c" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#0051b0"/><stop offset="1" stop-color="#77c043"/></linearGradient>'
			. '</defs>'
			. '<g fill="none" stroke-linecap="round">'
			. '<ellipse cx="128" cy="128" rx="104" ry="95" stroke="url(#' . $id . 'a)" stroke-width="18" transform="rotate(-18 128 128)"/>'
			. '<ellipse cx="128" cy="128" rx="99" ry="88" stroke="url(#' . $id . 'b)" stroke-width="9" opacity=".75" transform="rotate(32 128 128)"/>'
			. '</g>'
			. '<path d="M148 48 L82 140 h40 l-12 68 L178 114 h-42 z" fill="url(#' . $id . 'c)" stroke="#fff" stroke-width="7" stroke-linejoin="round"/>'
			. '</svg>';
	}

	/** Single-colour icon for the admin menu (WordPress recolours it to match the admin scheme). */
	public static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" fill-rule="evenodd" d="M10 1.5a8.5 8.5 0 1 1 0 17 8.5 8.5 0 0 1 0-17zm.6 2.2a6.6 6.6 0 1 0 .01 13.2A6.6 6.6 0 0 0 10.6 3.7z"/><path fill="black" d="M4.2 6.3c2.4-2.7 7.4-3.1 10.3-.4-3-1.6-7-1.1-9.3 1.4z" opacity=".75"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}
