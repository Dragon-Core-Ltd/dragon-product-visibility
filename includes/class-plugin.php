<?php
/**
 * Main plugin class
 *
 * @package DragonProductVisibility
 */

namespace DragonProductVisibility;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class
 */
final class Plugin {

	/**
	 * Single instance of the class
	 *
	 * @var Plugin
	 */
	private static $instance = null;

	/**
	 * Get single instance of the class
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		self::migrate_legacy_prefix();
		$this->includes();
		if ( self::moves_legacy_keys_in_this_request() ) {
			self::move_legacy_keys();
		}
		$this->init_hooks();
	}

	/**
	 * Move options off the pre-1.0.1 three-letter (dpv_) prefix.
	 *
	 * The option prefix was renamed to the namespace-derived
	 * `dragonproductvisibility_` to satisfy the WordPress.org uniqueness rule.
	 * Stored option values are carried across once, on the first load after the
	 * update. Database tables and post/user meta keep their original keys (they
	 * are matched by exact name and are not covered by the naming rule), so no
	 * per-row product data is touched.
	 *
	 * Runs once: a done flag (autoloaded, so reading it costs no query) stops
	 * the legacy lookups repeating on every request.
	 */
	private static function migrate_legacy_prefix(): void {
		if ( get_option( 'dragonproductvisibility_legacy_prefix_migrated' ) ) {
			return;
		}

		// db_version is a schema marker managed by activation, not user data.
		delete_option( 'dpv_db_version' );

		$options = array(
			'version',
			'restriction_mode',
			'hide_restricted_completely',
			'show_message_on_direct_access',
			'restricted_redirect',
		);

		// Copy each legacy value onto the new name, then remove the legacy copy,
		// per option, with no shared db_version guard, so the settings are carried
		// even on a deactivate/reactivate update (where activation would otherwise
		// re-stamp the new db_version before the copy could run).
		foreach ( $options as $name ) {
			$legacy = get_option( 'dpv_' . $name, null );
			if ( null !== $legacy ) {
				update_option( 'dragonproductvisibility_' . $name, $legacy );
				delete_option( 'dpv_' . $name );
			}
		}

		update_option( 'dragonproductvisibility_legacy_prefix_migrated', 1, true );
	}

	/**
	 * User meta: the WooCommerce-required notice was dismissed.
	 */
	const NOTICE_DISMISSED_META = 'dragonproductvisibility_wc_notice_dismissed';

	/**
	 * User meta: customers recently picked in the product screen search.
	 */
	const RECENT_SEARCHES_META = 'dragonproductvisibility_recent_customer_searches';

	/**
	 * User meta keys renamed in 1.0.15, old => new.
	 */
	const USER_META_RENAMES = array(
		'dpv_wc_notice_dismissed'      => self::NOTICE_DISMISSED_META,
		'dpv_recent_customer_searches' => self::RECENT_SEARCHES_META,
	);

	/**
	 * Uninstall opt-in option, before and since 1.0.15.
	 */
	const LEGACY_OPT_IN_OPTION = 'dpv_delete_data_on_uninstall';
	const OPT_IN_OPTION        = 'dragonproductvisibility_delete_data_on_uninstall';

	/**
	 * The user meta value in force: the legacy row when there is one (written
	 * later by an older copy of the plugin), the current key otherwise.
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     self::NOTICE_DISMISSED_META or self::RECENT_SEARCHES_META.
	 * @return mixed As get_user_meta( $user_id, $key, true ).
	 */
	public static function user_meta( int $user_id, string $key ) {
		$legacy = get_user_meta( $user_id, (string) array_search( $key, self::USER_META_RENAMES, true ), false );

		if ( is_array( $legacy ) && array() !== $legacy ) {
			return $legacy[0];
		}

		return get_user_meta( $user_id, $key, true );
	}

	/**
	 * Whether this request moves data off the dpv_ names: admin, cron and
	 * WP-CLI requests. Front-end requests only read, and reads honour the
	 * legacy names, so shoppers never wait on the move.
	 */
	private static function moves_legacy_keys_in_this_request(): bool {
		return is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI );
	}

	/**
	 * Move the uninstall opt-in, the product meta and the user meta off the
	 * three-letter dpv_ names used before 1.0.15.
	 *
	 * Not a one-shot migration: an older copy of the plugin, an import or a
	 * staging push can write legacy rows at any time, so every admin, cron and
	 * CLI request makes one indexed existence check per meta table and moves
	 * whatever it finds. Reads never depend on this having run (a legacy row
	 * always wins, see Customer_Visibility::meta()), so a move that fails or
	 * has not happened yet changes nothing for shoppers.
	 */
	private static function move_legacy_keys(): void {
		// The opt-in: copied unless the new name is already set, and the old
		// name removed once the new one reads back. uninstall.php reads both.
		$legacy_opt_in = get_option( self::LEGACY_OPT_IN_OPTION, null );
		if ( null !== $legacy_opt_in ) {
			add_option( self::OPT_IN_OPTION, $legacy_opt_in, '', false );
			if ( null !== get_option( self::OPT_IN_OPTION, null ) ) {
				delete_option( self::LEGACY_OPT_IN_OPTION );
			}
		}

		global $wpdb;

		self::move_meta_keys( $wpdb->usermeta, 'user_id', 'user_meta', self::USER_META_RENAMES );
		self::move_meta_keys(
			$wpdb->postmeta,
			'post_id',
			'post_meta',
			array_flip( Customer_Visibility::LEGACY_KEYS )
		);
	}

	/**
	 * Move two legacy meta keys onto their current keys.
	 *
	 * Where an object has both, the current row is deleted first and the legacy
	 * row then renamed, so the legacy value (the one in force) is kept and no
	 * object ends up with two current rows. Between the two statements the
	 * legacy row still exists and still decides, so no read sees a gap.
	 *
	 * @param string                $table     Meta table.
	 * @param string                $id_column Object ID column (post_id or user_id).
	 * @param string                $group     Object cache group of the meta.
	 * @param array<string, string> $renames   Two legacy key => current key pairs.
	 * @return bool True when no legacy row is left afterwards.
	 */
	private static function move_meta_keys( string $table, string $id_column, string $group, array $renames ): bool {
		global $wpdb;

		list( $old_a, $old_b ) = array_keys( $renames );
		list( $new_a, $new_b ) = array_values( $renames );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Moves the plugin's own meta keys; meta_key is indexed.
		$wpdb->last_error = '';
		$found            = $wpdb->get_var(
			$wpdb->prepare( 'SELECT 1 FROM %i WHERE meta_key IN (%s, %s) LIMIT 1', $table, $old_a, $old_b )
		);
		if ( null === $found ) {
			return '' === (string) $wpdb->last_error;
		}

		$ids = $wpdb->get_col(
			$wpdb->prepare( 'SELECT DISTINCT %i FROM %i WHERE meta_key IN (%s, %s)', $id_column, $table, $old_a, $old_b )
		);

		$cleared = $wpdb->query(
			$wpdb->prepare(
				'DELETE cur_meta FROM %i AS cur_meta INNER JOIN %i AS old_meta ON old_meta.%i = cur_meta.%i WHERE ( cur_meta.meta_key = %s AND old_meta.meta_key = %s ) OR ( cur_meta.meta_key = %s AND old_meta.meta_key = %s )',
				$table,
				$table,
				$id_column,
				$id_column,
				$new_a,
				$old_a,
				$new_b,
				$old_b
			)
		);

		$renamed = false === $cleared ? false : $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET meta_key = CASE meta_key WHEN %s THEN %s WHEN %s THEN %s ELSE meta_key END WHERE meta_key IN (%s, %s)',
				$table,
				$old_a,
				$new_a,
				$old_b,
				$new_b,
				$old_a,
				$old_b
			)
		);

		foreach ( (array) $ids as $id ) {
			wp_cache_delete( (int) $id, $group );
		}

		if ( false === $renamed ) {
			return false;
		}

		$wpdb->last_error = '';
		$left             = $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE meta_key IN (%s, %s)', $table, $old_a, $old_b )
		);
		// phpcs:enable

		return '' === (string) $wpdb->last_error && '0' === (string) $left;
	}

	/**
	 * Include required files
	 */
	private function includes(): void {
		// Core classes.
		require_once DRAGONPRODUCTVISIBILITY_PLUGIN_PATH . 'includes/class-install.php';
		require_once DRAGONPRODUCTVISIBILITY_PLUGIN_PATH . 'includes/class-bulk-rules.php';
		require_once DRAGONPRODUCTVISIBILITY_PLUGIN_PATH . 'includes/class-customer-visibility.php';
		require_once DRAGONPRODUCTVISIBILITY_PLUGIN_PATH . 'includes/class-visibility-filter.php';
		require_once DRAGONPRODUCTVISIBILITY_PLUGIN_PATH . 'includes/class-ajax.php';

		// Admin classes.
		if ( is_admin() ) {
			require_once DRAGONPRODUCTVISIBILITY_PLUGIN_PATH . 'includes/admin/class-admin.php';
			require_once DRAGONPRODUCTVISIBILITY_PLUGIN_PATH . 'includes/admin/class-product-metabox.php';
			require_once DRAGONPRODUCTVISIBILITY_PLUGIN_PATH . 'includes/admin/class-bulk-rules-admin.php';
		}
	}

	/**
	 * Initialize hooks
	 */
	private function init_hooks(): void {
		// Init hook.
		add_action( 'init', array( $this, 'init' ), 0 );

		// Check if WooCommerce is active.
		add_action( 'admin_notices', array( $this, 'check_woocommerce' ) );

		// Declare HPOS compatibility.
		add_action( 'before_woocommerce_init', array( $this, 'declare_hpos_compatibility' ) );
	}

	/**
	 * Initialize plugin
	 */
	public function init(): void {
		// Schema upgrades do not depend on WooCommerce.
		if ( is_admin() ) {
			Install::maybe_upgrade();
		}

		// Without WooCommerce loaded (inactive, or switched off for a single
		// request by a profiler) there are no products to filter, and every
		// WooCommerce function and class the filters call is undefined.
		if ( ! self::woocommerce_loaded() ) {
			return;
		}

		// Initialize visibility filter (frontend).
		if ( ! is_admin() || wp_doing_ajax() ) {
			Visibility_Filter::instance();
		}

		// Initialize AJAX handlers.
		Ajax::instance();

		// Initialize admin.
		if ( is_admin() ) {
			Admin::instance();
			Product_Metabox::instance();
			Bulk_Rules_Admin::instance();
		}
	}

	/**
	 * Whether WooCommerce is loaded in this request.
	 */
	public static function woocommerce_loaded(): bool {
		return class_exists( 'WooCommerce', false ) && function_exists( 'WC' );
	}

	/**
	 * Check if WooCommerce is active
	 */
	public function check_woocommerce(): void {
		// Don't show if WooCommerce is active.
		if ( self::woocommerce_loaded() ) {
			return;
		}

		// Only where someone can act on it: the plugins list. Without WooCommerce
		// the plugin has no screens of its own, so nowhere else is relevant.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}

		// Don't show if user dismissed the notice.
		$dismissed = self::user_meta( get_current_user_id(), self::NOTICE_DISMISSED_META );
		if ( $dismissed ) {
			return;
		}

		// Handle dismissal via AJAX.
		if ( isset( $_GET['dragonproductvisibility_dismiss_wc_notice'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'dragonproductvisibility_dismiss_notice' ) ) {
			update_user_meta( get_current_user_id(), self::NOTICE_DISMISSED_META, 1 );
			return;
		}

		$dismiss_url = wp_nonce_url( add_query_arg( 'dragonproductvisibility_dismiss_wc_notice', '1' ), 'dragonproductvisibility_dismiss_notice' );
		?>
		<div class="notice notice-warning is-dismissible" data-dpv-notice="wc-required">
			<p>
				<?php echo esc_html__( 'Dragon Product Visibility requires WooCommerce to be installed and active.', 'dragon-product-visibility' ); ?>
				<a href="<?php echo esc_url( $dismiss_url ); ?>" style="margin-left: 10px;"><?php esc_html_e( 'Dismiss permanently', 'dragon-product-visibility' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Declare HPOS (High-Performance Order Storage) compatibility
	 */
	public function declare_hpos_compatibility(): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', DRAGONPRODUCTVISIBILITY_PLUGIN_FILE, true );
		}
	}

	/**
	 * Get plugin URL
	 */
	public function plugin_url(): string {
		return DRAGONPRODUCTVISIBILITY_PLUGIN_URL;
	}

	/**
	 * Get plugin path
	 */
	public function plugin_path(): string {
		return DRAGONPRODUCTVISIBILITY_PLUGIN_PATH;
	}
}
