<?php
/**
 * Opt-in usage sharing.
 *
 * Nothing is sent unless an administrator explicitly clicks "Allow".
 * When allowed, a small report (site URL, WordPress, PHP and plugin
 * versions, site language) is sent to GlobeSign on opt-in, activation,
 * once a week, and on deactivation. It can be switched off at any time
 * from the Safety & Tools tab.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Usage {

	const OPTION   = 'gsso_usage';      // 'yes' | 'no' | missing (not asked yet).
	const ID       = 'gsso_usage_id';   // Random site ID, so a changed URL stays one site.
	const LAST     = 'gsso_usage_last'; // Time of the last successful report.
	const ENDPOINT = 'https://globesign.com/wp-json/gsinsights/v1/ping';

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_gsso_usage', array( __CLASS__, 'handle' ) );
		add_action( 'gsso_daily', array( __CLASS__, 'heartbeat' ) );
	}

	public static function allowed() {
		return 'yes' === get_option( self::OPTION );
	}

	public static function asked() {
		return in_array( get_option( self::OPTION ), array( 'yes', 'no' ), true );
	}

	/** Exactly what is sent, so the notice, the readme and the code agree. */
	public static function payload( $event ) {
		global $wp_version;
		$id = get_option( self::ID );
		if ( ! $id ) {
			$id = wp_generate_uuid4();
			update_option( self::ID, $id, false );
		}
		return array(
			'plugin'         => 'globesign-speed-optimization',
			'event'          => $event,
			'site_id'        => $id,
			'url'            => home_url( '/' ),
			'plugin_version' => GSSO_VERSION,
			'wp_version'     => $wp_version,
			'php_version'    => PHP_VERSION,
			'locale'         => get_locale(),
			'multisite'      => is_multisite() ? 1 : 0,
		);
	}

	/**
	 * Fire-and-forget report. Never blocks or slows the request it runs in.
	 *
	 * @param string $event optin|activate|heartbeat|deactivate.
	 */
	public static function send( $event ) {
		if ( ! self::allowed() ) {
			return;
		}
		$endpoint = apply_filters( 'gsso_usage_endpoint', self::ENDPOINT );
		if ( ! $endpoint ) {
			return;
		}
		wp_remote_post(
			$endpoint,
			array(
				'timeout'  => 3,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( self::payload( $event ) ),
			)
		);
		update_option( self::LAST, time(), false );
	}

	public static function heartbeat() {
		if ( self::allowed() && ( time() - (int) get_option( self::LAST, 0 ) ) >= 6 * DAY_IN_SECONDS ) {
			self::send( 'heartbeat' );
		}
	}

	/** One-time question, shown only to admins on the plugins screen and our own page. */
	public static function notice() {
		if ( self::asked() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( 'plugins' !== $screen->id && false === strpos( (string) $screen->id, 'gsso' ) ) ) {
			return;
		}
		?>
		<div class="notice notice-info gsso-usage-notice">
			<p><strong>Help improve GlobeSign Speed Optimization?</strong>
			Share your site address, WordPress, PHP and plugin versions, and site language with GlobeSign, once a week.
			No visitor data, content or settings are ever sent. You can turn this off any time under <em>Safety &amp; Tools</em>.</p>
			<p>
				<?php self::button( 'allow', 'Allow', 'button button-primary' ); ?>
				<?php self::button( 'deny', 'No thanks', 'button' ); ?>
			</p>
		</div>
		<?php
	}

	public static function button( $choice, $label, $class ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'gsso_usage',
					'choice' => $choice,
				),
				admin_url( 'admin-post.php' )
			),
			'gsso_usage'
		);
		printf( '<a href="%s" class="%s">%s</a> ', esc_url( $url ), esc_attr( $class ), esc_html( $label ) );
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'globesign-speed-optimization' ) );
		}
		check_admin_referer( 'gsso_usage' );
		$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : '';
		if ( 'allow' === $choice ) {
			update_option( self::OPTION, 'yes', false );
			self::send( 'optin' );
		} elseif ( 'deny' === $choice || 'off' === $choice ) {
			update_option( self::OPTION, 'no', false );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'plugins.php' ) );
		exit;
	}

	/** Settings box for the Safety & Tools tab. */
	public static function box() {
		?>
		<div class="gsso-box">
			<h2>Usage sharing</h2>
			<?php if ( self::allowed() ) : ?>
				<p class="gsso-help"><strong>On.</strong> Once a week this site sends GlobeSign its address, WordPress, PHP and plugin versions, and site language. No visitor data, content or settings are sent.</p>
				<p><?php self::button( 'off', 'Turn off usage sharing', 'gsso-btn gsso-btn-outline' ); ?></p>
			<?php else : ?>
				<p class="gsso-help"><strong>Off.</strong> Nothing is sent. Turning it on shares this site's address, WordPress, PHP and plugin versions, and site language with GlobeSign once a week, so we know which versions to support.</p>
				<p><?php self::button( 'allow', 'Turn on usage sharing', 'gsso-btn gsso-btn-outline' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
