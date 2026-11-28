<?php
/**
 * A single, polite request for a WordPress.org review.
 *
 * Follows the WordPress.org plugin guidelines: shown only to admins, only on
 * the plugin's own screens, only after two weeks of use, fully dismissible,
 * and never tied to any reward. "Maybe later" asks again once after 30 days;
 * "Leave a review" or "Don't ask again" end it for good.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Review {

	const OPTION     = 'gsso_review';
	const REVIEW_URL = 'https://wordpress.org/support/plugin/globesign-speed-optimization/reviews/#new-post';
	const WAIT       = 14 * DAY_IN_SECONDS;
	const SNOOZE     = 30 * DAY_IN_SECONDS;

	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_init', array( __CLASS__, 'remember_start' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_gsso_review', array( __CLASS__, 'handle' ) );
	}

	/** @return array{since:int,state:string,until:int} */
	private static function data() {
		$data = get_option( self::OPTION );
		return wp_parse_args(
			is_array( $data ) ? $data : array(),
			array(
				'since' => 0,  // When this site started using the plugin (or upgraded to a version that knows).
				'state' => '', // '' | 'later' | 'done' | 'never'.
				'until' => 0,  // Snoozed until this time.
			)
		);
	}

	private static function save( array $data ) {
		update_option( self::OPTION, $data, false );
	}

	public static function remember_start() {
		$data = self::data();
		if ( ! $data['since'] ) {
			$data['since'] = time();
			self::save( $data );
		}
	}

	public static function enabled() {
		// A rebranded build may not want to send its users to GlobeSign's listing.
		return (bool) apply_filters( 'gsso_review_prompt', true );
	}

	/** Should the request be shown right now? */
	public static function due() {
		if ( ! self::enabled() || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		$data = self::data();
		if ( ! $data['since'] || in_array( $data['state'], array( 'done', 'never' ), true ) ) {
			return false;
		}
		if ( time() - $data['since'] < self::WAIT || ( 'later' === $data['state'] && time() < $data['until'] ) ) {
			return false;
		}
		// Never stack it on top of the one-time usage-sharing question.
		if ( class_exists( 'GSSO_Usage' ) && ! GSSO_Usage::asked() ) {
			return false;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && false !== strpos( (string) $screen->id, 'gsso' );
	}

	public static function notice() {
		if ( ! self::due() ) {
			return;
		}
		$brand = GSSO_Brand::get();
		$days  = max( 14, (int) floor( ( time() - self::data()['since'] ) / DAY_IN_SECONDS ) );
		$pages = 0;
		if ( GSSO_Page_Cache::enabled() ) {
			$stats = GSSO_Admin::stats();
			$pages = isset( $stats['pages']['files'] ) ? (int) $stats['pages']['files'] : 0;
		}
		if ( $pages > 0 ) {
			/* translators: 1: product name, 2: number of cached pages, 3: number of days. */
			$lead = sprintf( '%1$s has %2$s pages cached and ready for your visitors after %3$s days on this site.', $brand['product'], number_format_i18n( $pages ), number_format_i18n( $days ) );
		} else {
			/* translators: 1: product name, 2: number of days. */
			$lead = sprintf( 'You have been using %1$s for %2$s days.', $brand['product'], number_format_i18n( $days ) );
		}
		?>
		<div class="notice notice-info gsso-review-notice">
			<p><strong><?php echo esc_html( $lead ); ?></strong></p>
			<p>If it has made your site faster, would you leave a short review on WordPress.org? It takes a minute and helps other site owners find a plugin they can trust.</p>
			<p>
				<?php self::button( 'review', '★ Leave a review', 'button button-primary', true ); ?>
				<?php self::button( 'later', 'Maybe later', 'button' ); ?>
				<?php self::button( 'never', 'Don\'t ask again', 'button-link' ); ?>
			</p>
		</div>
		<script>
		( function () {
			var box = document.querySelector( '.gsso-review-notice' );
			var link = box && box.querySelector( 'a[target="_blank"]' );
			if ( link ) {
				link.addEventListener( 'click', function () { box.style.display = 'none'; } );
			}
		}() );
		</script>
		<?php
	}

	private static function button( $choice, $label, $class, $new_tab = false ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'gsso_review',
					'choice' => $choice,
				),
				admin_url( 'admin-post.php' )
			),
			'gsso_review'
		);
		printf(
			'<a href="%s" class="%s"%s>%s</a> ',
			esc_url( $url ),
			esc_attr( $class ),
			$new_tab ? ' target="_blank" rel="noopener"' : '',
			esc_html( $label )
		);
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'globesign-speed-optimization' ) );
		}
		check_admin_referer( 'gsso_review' );
		$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : '';
		$data   = self::data();

		if ( 'review' === $choice ) {
			$data['state'] = 'done';
			self::save( $data );
			wp_redirect( self::REVIEW_URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Fixed WordPress.org URL.
			exit;
		}
		if ( 'later' === $choice ) {
			// One more ask after the snooze; a second "later" ends it.
			$data['state'] = 'later' === $data['state'] ? 'never' : 'later';
			$data['until'] = time() + self::SNOOZE;
		} elseif ( 'never' === $choice ) {
			$data['state'] = 'never';
		}
		self::save( $data );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : GSSO_Admin::url() );
		exit;
	}

	/** Footer line on the plugin's own screens. */
	public static function footer_link() {
		if ( ! self::enabled() ) {
			return '';
		}
		return ' If you like it, please rate it <a href="' . esc_url( self::REVIEW_URL ) . '" target="_blank" rel="noopener" class="gsso-review-stars" aria-label="Rate it five stars on WordPress.org">★★★★★</a> on WordPress.org.';
	}
}
