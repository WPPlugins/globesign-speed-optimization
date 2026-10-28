<?php
/**
 * GlobeSign website maintenance packages shown in the plugin sidebar and on
 * the Care Plans page. The list is built into the plugin (no remote requests).
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Packages {

	const HIDE_META = 'gsso_hide_plans';

	/** Agencies reselling the plugin can switch the promo off entirely. */
	public static function enabled() {
		$on = ! ( defined( 'GSSO_WHITE_LABEL' ) && GSSO_WHITE_LABEL );
		return (bool) apply_filters( 'gsso_show_plans', $on );
	}

	/**
	 * GlobeSign's maintenance packages, as listed at
	 * https://www.globesign.com/website-maintenance-packages-toronto/
	 * Update here when pricing changes.
	 */
	public static function defaults() {
		$signup = GSSO_Brand::get()['signup_url'];
		return array(
			'note'     => 'Every plan includes a FREE website evaluation. No lock-in contracts.',
			'packages' => array(
				array(
					'id'        => 'essentials',
					'name'      => 'The Essentials',
					'prefix'    => 'Starting at',
					'price'     => '$149',
					'period'    => '/month',
					'tagline'   => 'Ideal for WordPress websites for small companies.',
					'badge'     => 'Basic',
					'highlight' => false,
					'features'  => array( 'Regular back-ups', 'CMS & software updates', 'Security patch updates', 'Plug-in updates', 'Content updates (up to 1 hour/month)', 'E-mail support', 'Team: Data Entry Expert & CMS Expert' ),
					'url'       => add_query_arg( 'package', 'essentials', $signup ),
				),
				array(
					'id'        => 'gold',
					'name'      => 'The Gold',
					'prefix'    => 'Starting at',
					'price'     => '$249',
					'period'    => '/month',
					'tagline'   => 'Ideal for corporate WordPress websites.',
					'badge'     => 'Standard',
					'highlight' => true,
					'features'  => array( 'Everything in The Essentials', 'Website updates incl. design changes (up to 2 hours/month)', 'Chat & e-mail support', 'Team: Data Entry Expert, CMS Expert & Designer' ),
					'url'       => add_query_arg( 'package', 'gold', $signup ),
				),
				array(
					'id'        => 'premium',
					'name'      => 'The Premium',
					'prefix'    => 'Starting at',
					'price'     => '$399',
					'period'    => '/month',
					'tagline'   => 'Ideal for WooCommerce / e-commerce websites.',
					'badge'     => 'Advanced',
					'highlight' => false,
					'features'  => array( 'Everything in The Essentials & The Gold', 'Website updates incl. design changes (up to 4 hours/month)', 'E-commerce website support', 'Phone, chat & e-mail support', 'Team: Data Entry Expert, CMS Expert, Designer & Developer' ),
					'url'       => add_query_arg( 'package', 'premium', $signup ),
				),
			),
		);
	}

	/** Packages to display. */
	public static function get() {
		return apply_filters( 'gsso_packages', self::defaults() );
	}

	public static function signup_url( array $package, $medium ) {
		return GSSO_Brand::link( $package['url'], $package['id'], $medium );
	}

	public static function hidden_for_user() {
		return (bool) get_user_meta( get_current_user_id(), self::HIDE_META, true );
	}

	/* ======================================================================
	 * Rendering
	 * ==================================================================== */

	/** Compact cards for the settings sidebar. */
	public static function render_sidebar() {
		$data  = self::get();
		$brand = GSSO_Brand::get();
		?>
		<div class="gsso-side-card gsso-plans" data-collapsed="<?php echo self::hidden_for_user() ? '1' : '0'; ?>">
			<div class="gsso-plans-head">
				<div>
					<div class="gsso-eyebrow"><?php echo esc_html( $brand['company'] ); ?> Care Plans</div>
					<h3>Let us maintain your site</h3>
				</div>
				<button type="button" class="gsso-icon-btn gsso-plans-toggle" aria-expanded="<?php echo self::hidden_for_user() ? 'false' : 'true'; ?>" aria-label="Show or hide plans"><span class="dashicons dashicons-arrow-up-alt2"></span></button>
			</div>
			<div class="gsso-plans-body">
				<p class="gsso-side-text">Updates, backups, security patches and content changes, handled by the GlobeSign team.</p>
				<?php foreach ( $data['packages'] as $p ) : ?>
					<div class="gsso-plan<?php echo $p['highlight'] ? ' is-featured' : ''; ?>">
						<div class="gsso-plan-top">
							<span class="gsso-plan-name"><?php echo esc_html( $p['name'] ); ?></span>
							<?php if ( $p['badge'] ) : ?><span class="gsso-plan-badge"><?php echo esc_html( $p['badge'] ); ?></span><?php endif; ?>
						</div>
						<?php if ( ! empty( $p['prefix'] ) ) : ?><div class="gsso-plan-prefix"><?php echo esc_html( $p['prefix'] ); ?></div><?php endif; ?>
						<div class="gsso-plan-price"><?php echo esc_html( $p['price'] ); ?><small><?php echo esc_html( $p['period'] ); ?></small></div>
						<?php if ( $p['tagline'] ) : ?><p class="gsso-plan-tagline"><?php echo esc_html( $p['tagline'] ); ?></p><?php endif; ?>
						<ul class="gsso-plan-features">
							<?php foreach ( array_slice( $p['features'], 0, 5 ) as $f ) : ?>
								<li><?php echo esc_html( $f ); ?></li>
							<?php endforeach; ?>
						</ul>
						<a class="gsso-btn <?php echo $p['highlight'] ? 'gsso-btn-primary' : 'gsso-btn-outline'; ?>" href="<?php echo esc_url( self::signup_url( $p, 'sidebar' ) ); ?>" target="_blank" rel="noopener">Sign up <span aria-hidden="true">→</span></a>
					</div>
				<?php endforeach; ?>
				<a class="gsso-side-link" href="<?php echo esc_url( GSSO_Admin::url( '', 'gsso-plans' ) ); ?>">Compare all plans</a>
				<?php if ( ! empty( $data['note'] ) ) : ?><p class="gsso-side-note"><?php echo esc_html( $data['note'] ); ?></p><?php endif; ?>
			</div>
		</div>
		<?php
	}

	/** Full-width comparison for the "Care Plans" page. */
	public static function render_page() {
		$data  = self::get();
		$brand = GSSO_Brand::get();
		?>
		<div class="gsso-plans-hero">
			<h2>Website maintenance by <?php echo esc_html( $brand['company'] ); ?></h2>
			<p>GlobeSign Speed Optimization makes your site fast. Our team keeps it updated, backed up, secure and looking its best.</p>
		</div>
		<div class="gsso-plans-grid">
			<?php foreach ( $data['packages'] as $p ) : ?>
				<div class="gsso-plan gsso-plan-lg<?php echo $p['highlight'] ? ' is-featured' : ''; ?>">
					<div class="gsso-plan-top">
						<span class="gsso-plan-name"><?php echo esc_html( $p['name'] ); ?></span>
						<?php if ( $p['badge'] ) : ?><span class="gsso-plan-badge"><?php echo esc_html( $p['badge'] ); ?></span><?php endif; ?>
					</div>
					<?php if ( ! empty( $p['prefix'] ) ) : ?><div class="gsso-plan-prefix"><?php echo esc_html( $p['prefix'] ); ?></div><?php endif; ?>
						<div class="gsso-plan-price"><?php echo esc_html( $p['price'] ); ?><small><?php echo esc_html( $p['period'] ); ?></small></div>
					<?php if ( $p['tagline'] ) : ?><p class="gsso-plan-tagline"><?php echo esc_html( $p['tagline'] ); ?></p><?php endif; ?>
					<ul class="gsso-plan-features">
						<?php foreach ( $p['features'] as $f ) : ?>
							<li><?php echo esc_html( $f ); ?></li>
						<?php endforeach; ?>
					</ul>
					<a class="gsso-btn gsso-btn-block <?php echo $p['highlight'] ? 'gsso-btn-primary' : 'gsso-btn-outline'; ?>" href="<?php echo esc_url( self::signup_url( $p, 'plans-page' ) ); ?>" target="_blank" rel="noopener">Sign up for <?php echo esc_html( $p['name'] ); ?> <span aria-hidden="true">→</span></a>
				</div>
			<?php endforeach; ?>
		</div>
		<p class="gsso-plans-foot">
			<?php echo esc_html( $data['note'] ); ?>
			<a href="<?php echo esc_url( GSSO_Brand::link( GSSO_Brand::get()['plans_url'], 'details', 'plans-page' ) ); ?>" target="_blank" rel="noopener">Full package details</a> ·
			Questions? <a href="<?php echo esc_url( GSSO_Brand::link( $brand['support_url'], 'contact', 'plans-page' ) ); ?>" target="_blank" rel="noopener">Talk to our team</a>.
		</p>
		<?php
	}
}
