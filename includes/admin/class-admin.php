<?php
/**
 * Admin Class
 *
 * @package DragonProductVisibility
 */

namespace DragonProductVisibility;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin Class
 */
class Admin {

	/**
	 * Single instance
	 *
	 * @var Admin|null
	 */
	private static ?Admin $instance = null;

	/**
	 * Get instance
	 */
	public static function instance(): Admin {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_notices', array( $this, 'activation_notice' ) );
		add_action( 'admin_notices', array( $this, 'save_error_notice' ) );
	}

	/**
	 * Enqueue admin scripts and styles
	 *
	 * @param string $hook Current admin page
	 */
	public function enqueue_scripts( string $hook ): void {
		global $post_type;

		// Only load on product edit pages
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || 'product' !== $post_type ) {
			return;
		}

		// Enqueue Select2 (WooCommerce includes this)
		wp_enqueue_script( 'select2' );
		wp_enqueue_style( 'select2' );

		// Enqueue our admin script
		wp_enqueue_script(
			'dragonproductvisibility-admin',
			DRAGONPRODUCTVISIBILITY_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery', 'select2' ),
			DRAGONPRODUCTVISIBILITY_VERSION,
			true
		);

		// Enqueue our admin styles
		wp_enqueue_style(
			'dragonproductvisibility-admin',
			DRAGONPRODUCTVISIBILITY_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			DRAGONPRODUCTVISIBILITY_VERSION
		);

		// Localize script
		wp_localize_script(
			'dragonproductvisibility-admin',
			'dragonproductvisibility_admin',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'dragonproductvisibility_admin_nonce' ),
				'i18n'     => array(
					'search_customers' => __( 'Search for customers...', 'dragon-product-visibility' ),
					'select_roles'     => __( 'Select roles...', 'dragon-product-visibility' ),
					'no_results'       => __( 'No results found', 'dragon-product-visibility' ),
					'searching'        => __( 'Searching...', 'dragon-product-visibility' ),
					'input_too_short'  => __( 'Type at least one character to search.', 'dragon-product-visibility' ),
					'error_loading'    => __( 'The results could not be loaded.', 'dragon-product-visibility' ),
					'save_success'     => __( 'Visibility rules saved successfully!', 'dragon-product-visibility' ),
					'save_error'       => __( 'Error saving visibility rules.', 'dragon-product-visibility' ),
				),
			)
		);
	}

	/**
	 * Show activation notice
	 */
	public function activation_notice(): void {
		if ( get_transient( 'dragonproductvisibility_activated' ) ) {
			delete_transient( 'dragonproductvisibility_activated' );
			?>
			<div class="notice notice-success is-dismissible">
				<p>
					<?php
					echo wp_kses_post(
						__( '<strong>Dragon Product Visibility</strong> has been activated. Edit any product to configure visibility restrictions.', 'dragon-product-visibility' )
					);
					?>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Show the product-save failure flagged on the post-save redirect.
	 */
	public function save_error_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag set by the plugin's own redirect; no state change.
		if ( empty( $_GET[ Product_Metabox::ERROR_FLAG ] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		$outcome = sanitize_key( wp_unslash( $_GET[ Product_Metabox::ERROR_FLAG ] ) );

		// Only the flag travels through the redirect, so the wording stays general
		// where the rules changed: the Visibility Restrictions tab below shows what
		// is actually stored.
		if ( Product_Metabox::ERROR_PARTIAL === $outcome ) {
			?>
			<div class="notice notice-error">
				<p><?php esc_html_e( 'Visibility restrictions could not be saved, and the rules that were there before could not be fully restored. Check this product\'s Visibility Restrictions tab before relying on it.', 'dragon-product-visibility' ); ?></p>
			</div>
			<?php
			return;
		}
		?>
		<div class="notice notice-error is-dismissible">
			<p><?php esc_html_e( 'Visibility restrictions could not be saved. The product keeps its previous rules.', 'dragon-product-visibility' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Get all WordPress roles
	 */
	public static function get_all_roles(): array {
		$roles = array();

		foreach ( wp_roles()->roles as $role_key => $role ) {
			$roles[ $role_key ] = translate_user_role( $role['name'] );
		}

		return $roles;
	}
}
