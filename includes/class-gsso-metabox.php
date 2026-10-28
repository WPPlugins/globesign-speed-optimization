<?php
/**
 * Per-page switches: turn off caching or optimization for a single page if it
 * ever misbehaves, without touching the rest of the site.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Metabox {

	const META = '_gsso_disable';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
	}

	public static function is_disabled( $post_id, $what ) {
		if ( ! $post_id ) {
			return false;
		}
		$value = get_post_meta( $post_id, self::META, true );
		return is_array( $value ) && ! empty( $value[ $what ] );
	}

	public static function add() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			add_meta_box( 'gsso-page', 'GlobeSign Speed Optimization', array( __CLASS__, 'render' ), $type, 'side', 'low' );
		}
	}

	public static function render( $post ) {
		$value = get_post_meta( $post->ID, self::META, true );
		$value = is_array( $value ) ? $value : array();
		wp_nonce_field( 'gsso_metabox', 'gsso_metabox_nonce' );
		?>
		<p><label><input type="checkbox" name="gsso_disable[cache]" value="1" <?php checked( ! empty( $value['cache'] ) ); ?>> Don't cache this page</label></p>
		<p><label><input type="checkbox" name="gsso_disable[optimize]" value="1" <?php checked( ! empty( $value['optimize'] ) ); ?>> Don't optimize this page (CSS/JS/HTML, lazy load)</label></p>
		<p class="description">Use these if this specific page looks or behaves differently with optimizations on.</p>
		<?php
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['gsso_metabox_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gsso_metabox_nonce'] ) ), 'gsso_metabox' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$raw   = isset( $_POST['gsso_disable'] ) && is_array( $_POST['gsso_disable'] ) ? wp_unslash( $_POST['gsso_disable'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$value = array(
			'cache'    => ! empty( $raw['cache'] ) ? 1 : 0,
			'optimize' => ! empty( $raw['optimize'] ) ? 1 : 0,
		);
		if ( $value['cache'] || $value['optimize'] ) {
			update_post_meta( $post_id, self::META, $value );
		} else {
			delete_post_meta( $post_id, self::META );
		}
		$permalink = get_permalink( $post_id );
		if ( $permalink ) {
			GSSO_Purge::purge_url( $permalink );
		}
	}
}
