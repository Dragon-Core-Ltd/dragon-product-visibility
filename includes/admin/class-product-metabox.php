<?php
/**
 * Product Metabox Class - Adds visibility settings to WooCommerce product edit page
 *
 * @package DragonProductVisibility
 */

namespace DragonProductVisibility;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product_Metabox Class
 */
class Product_Metabox {

	/**
	 * Single instance
	 *
	 * @var Product_Metabox|null
	 */
	private static ?Product_Metabox $instance = null;

	/**
	 * Get instance
	 */
	public static function instance(): Product_Metabox {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		// Add product data tab
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_product_tab' ) );

		// Add tab content
		add_action( 'woocommerce_product_data_panels', array( $this, 'add_tab_content' ) );

		// Save product data
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_data' ) );

		// Also for simple products
		add_action( 'woocommerce_process_product_meta_simple', array( $this, 'save_product_data' ) );

		// And variable products
		add_action( 'woocommerce_process_product_meta_variable', array( $this, 'save_product_data' ) );
	}

	/**
	 * Add product data tab
	 *
	 * @param array $tabs Existing tabs
	 */
	public function add_product_tab( array $tabs ): array {
		$tabs['visibility_restrictions'] = array(
			'label'    => __( 'Visibility Restrictions', 'dragon-product-visibility' ),
			'target'   => 'visibility_restrictions_data',
			'class'    => array( 'show_if_simple', 'show_if_variable', 'show_if_grouped', 'show_if_external' ),
			'priority' => 80,
		);

		return $tabs;
	}

	/**
	 * Labels ("Name (email)") for the customers on a product's list, keyed by
	 * user ID.
	 *
	 * Email addresses are shown only to users the customer search would serve
	 * (manage_woocommerce or list_users); anyone else gets null and sees a count.
	 * On multisite, accounts that do not belong to this site are left out, as
	 * the customer search leaves them out; other_site_customers() lists them so
	 * the form can keep them.
	 *
	 * @param int[] $customer_ids Customer user IDs.
	 * @return array<int, string>|null
	 */
	public static function selected_customer_labels( array $customer_ids ): ?array {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'list_users' ) ) {
			return null;
		}

		$labels = array();
		foreach ( $customer_ids as $customer_id ) {
			if ( is_multisite() && ! is_user_member_of_blog( (int) $customer_id ) ) {
				continue;
			}

			$user = get_userdata( (int) $customer_id );
			if ( $user ) {
				$labels[ (int) $customer_id ] = $user->display_name . ' (' . $user->user_email . ')';
			}
		}

		return $labels;
	}

	/**
	 * The customers on a product's list that belong to another site of the
	 * network. The picker does not show them, so they travel with the form
	 * unchanged and saving the product keeps them.
	 *
	 * @param int[] $customer_ids Customer user IDs.
	 * @return int[]
	 */
	public static function other_site_customers( array $customer_ids ): array {
		if ( ! is_multisite() ) {
			return array();
		}

		$other = array();
		foreach ( $customer_ids as $customer_id ) {
			if ( ! is_user_member_of_blog( (int) $customer_id ) ) {
				$other[] = (int) $customer_id;
			}
		}

		return $other;
	}

	/**
	 * Whether the customer and role pickers show for a stored mode.
	 *
	 * A product with no saved mode shows "No restrictions" in the mode list,
	 * so its pickers stay hidden too; rules picked under that mode would be
	 * saved without restricting anything.
	 *
	 * @param mixed $mode Stored restriction mode.
	 * @return bool
	 */
	public static function shows_rule_pickers( $mode ): bool {
		return in_array( $mode, array( 'whitelist', 'blacklist' ), true );
	}

	/**
	 * Add tab content
	 */
	public function add_tab_content(): void {
		global $post;

		// Get saved data
		$restriction_mode = Customer_Visibility::meta( $post->ID, Customer_Visibility::MODE_META );
		$visible_roles    = Customer_Visibility::meta( $post->ID, Customer_Visibility::ROLES_META );
		if ( ! is_array( $visible_roles ) ) {
			$visible_roles = array();
		}

		// Get customers from database
		global $wpdb;
		$table_name   = $wpdb->prefix . 'dpv_customer_visibility';
		$customer_ids = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checking table existence.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Loading saved customers.
			$customer_ids = array_map(
				'absint',
				(array) $wpdb->get_col(
					$wpdb->prepare(
						'SELECT customer_id FROM %i WHERE product_id = %d',
						$table_name,
						$post->ID
					)
				)
			);
		}

		// Null when this user may not see customer email addresses.
		$selected_customers = self::selected_customer_labels( $customer_ids );

		// Get all available roles
		$all_roles = Admin::get_all_roles();

		?>
		<div id="visibility_restrictions_data" class="panel woocommerce_options_panel">
			<div class="options_group dpv-options-group">
				<h3 class="dpv-section-title">
					<?php esc_html_e( 'Product Visibility Restrictions', 'dragon-product-visibility' ); ?>
				</h3>
				<p class="dpv-description">
					<?php esc_html_e( 'Control which customers can see and purchase this product. By default, products are visible to everyone.', 'dragon-product-visibility' ); ?>
				</p>

				<?php wp_nonce_field( 'dragonproductvisibility_save_visibility', 'dragonproductvisibility_visibility_nonce' ); ?>

				<!-- Restriction Mode -->
				<p class="form-field dpv-restriction-mode-field">
					<label for="dragonproductvisibility_restriction_mode"><?php esc_html_e( 'Restriction Mode', 'dragon-product-visibility' ); ?></label>
					<select id="dragonproductvisibility_restriction_mode" name="dragonproductvisibility_restriction_mode" class="select short">
						<option value="none" <?php selected( $restriction_mode, 'none' ); ?>>
							<?php esc_html_e( 'No restrictions (visible to all)', 'dragon-product-visibility' ); ?>
						</option>
						<option value="whitelist" <?php selected( $restriction_mode, 'whitelist' ); ?>>
							<?php esc_html_e( 'Whitelist - Only selected can see', 'dragon-product-visibility' ); ?>
						</option>
						<option value="blacklist" <?php selected( $restriction_mode, 'blacklist' ); ?>>
							<?php esc_html_e( 'Blacklist - Hide from selected', 'dragon-product-visibility' ); ?>
						</option>
					</select>
				</p>
			</div>

			<div class="options_group dpv-restrictions-panel" style="<?php echo self::shows_rule_pickers( $restriction_mode ) ? '' : 'display:none;'; ?>" data-mode="<?php echo esc_attr( $restriction_mode ); ?>">

				<!-- Customer Selection -->
				<div class="dpv-section">
					<h4 class="dpv-customers-title"><?php esc_html_e( 'Specific Customers', 'dragon-product-visibility' ); ?></h4>
					<p class="description dpv-customers-desc dpv-whitelist-text" <?php echo ( 'blacklist' === $restriction_mode ) ? 'style="display:none;"' : ''; ?>>
						<?php esc_html_e( 'Search and select individual customers who CAN view this product.', 'dragon-product-visibility' ); ?>
					</p>
					<p class="description dpv-customers-desc dpv-blacklist-text" <?php echo ( 'blacklist' !== $restriction_mode ) ? 'style="display:none;"' : ''; ?>>
						<?php esc_html_e( 'Search and select individual customers who CANNOT view this product.', 'dragon-product-visibility' ); ?>
					</p>

					<p class="form-field">
						<label for="dragonproductvisibility_customers" class="dpv-customers-label">
							<span class="dpv-whitelist-text" <?php echo ( 'blacklist' === $restriction_mode ) ? 'style="display:none;"' : ''; ?>><?php esc_html_e( 'Allowed Customers', 'dragon-product-visibility' ); ?></span>
							<span class="dpv-blacklist-text" <?php echo ( 'blacklist' !== $restriction_mode ) ? 'style="display:none;"' : ''; ?>><?php esc_html_e( 'Blocked Customers', 'dragon-product-visibility' ); ?></span>
						</label>
						<?php if ( null !== $selected_customers ) : ?>
							<select id="dragonproductvisibility_customers" name="dragonproductvisibility_customers[]" class="dpv-customer-select" multiple="multiple" style="width: 100%;">
								<?php foreach ( $selected_customers as $customer_id => $customer_label ) : ?>
									<option value="<?php echo esc_attr( $customer_id ); ?>" selected="selected">
										<?php echo esc_html( $customer_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<?php foreach ( self::other_site_customers( $customer_ids ) as $customer_id ) : ?>
								<input type="hidden" name="dragonproductvisibility_customers[]" value="<?php echo esc_attr( $customer_id ); ?>" />
							<?php endforeach; ?>
						<?php else : ?>
							<?php
							// The saved list travels with the form unchanged, so saving the
							// product keeps it.
							foreach ( $customer_ids as $customer_id ) :
								?>
								<input type="hidden" name="dragonproductvisibility_customers[]" value="<?php echo esc_attr( $customer_id ); ?>" />
							<?php endforeach; ?>
							<span id="dragonproductvisibility_customers">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: number of customers on this product's list. */
										_n( '%s customer selected.', '%s customers selected.', count( $customer_ids ), 'dragon-product-visibility' ),
										number_format_i18n( count( $customer_ids ) )
									)
								);
								?>
							</span>
						<?php endif; ?>
					</p>
				</div>

				<!-- Role Selection -->
				<div class="dpv-section">
					<h4 class="dpv-roles-title"><?php esc_html_e( 'User Roles', 'dragon-product-visibility' ); ?></h4>
					<p class="description dpv-roles-desc dpv-whitelist-text" <?php echo ( 'blacklist' === $restriction_mode ) ? 'style="display:none;"' : ''; ?>>
						<?php esc_html_e( 'Select user roles that CAN view this product.', 'dragon-product-visibility' ); ?>
					</p>
					<p class="description dpv-roles-desc dpv-blacklist-text" <?php echo ( 'blacklist' !== $restriction_mode ) ? 'style="display:none;"' : ''; ?>>
						<?php esc_html_e( 'Select user roles that CANNOT view this product.', 'dragon-product-visibility' ); ?>
					</p>

					<p class="form-field">
						<label for="dragonproductvisibility_roles" class="dpv-roles-label">
							<span class="dpv-whitelist-text" <?php echo ( 'blacklist' === $restriction_mode ) ? 'style="display:none;"' : ''; ?>><?php esc_html_e( 'Allowed Roles', 'dragon-product-visibility' ); ?></span>
							<span class="dpv-blacklist-text" <?php echo ( 'blacklist' !== $restriction_mode ) ? 'style="display:none;"' : ''; ?>><?php esc_html_e( 'Blocked Roles', 'dragon-product-visibility' ); ?></span>
						</label>
						<select id="dragonproductvisibility_roles" name="dragonproductvisibility_roles[]" class="dpv-role-select" multiple="multiple" style="width: 100%;">
							<?php foreach ( $all_roles as $role_key => $role_name ) : ?>
								<option value="<?php echo esc_attr( $role_key ); ?>" <?php selected( in_array( $role_key, $visible_roles, true ) ); ?>>
									<?php echo esc_html( $role_name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</p>
				</div>


				<div class="dpv-info-box dpv-whitelist-text" <?php echo ( 'blacklist' === $restriction_mode ) ? 'style="display:none;"' : ''; ?>>
					<p>
						<strong><?php esc_html_e( 'Whitelist Mode:', 'dragon-product-visibility' ); ?></strong>
						<?php esc_html_e( 'Only users in the allowed list will see this product. Everyone else will be blocked.', 'dragon-product-visibility' ); ?>
					</p>
				</div>
				<div class="dpv-info-box dpv-blacklist-text" <?php echo ( 'blacklist' !== $restriction_mode ) ? 'style="display:none;"' : ''; ?>>
					<p>
						<strong><?php esc_html_e( 'Blacklist Mode:', 'dragon-product-visibility' ); ?></strong>
						<?php esc_html_e( 'Users in the blocked list will NOT see this product. Everyone else can view it normally.', 'dragon-product-visibility' ); ?>
					</p>
				</div>

			</div>
		</div>

		<style>
			#visibility_restrictions_data .dpv-section-title {
				padding: 10px 12px;
				margin: 0;
				border-bottom: 1px solid #eee;
				font-size: 14px;
			}
			#visibility_restrictions_data .dpv-description {
				padding: 10px 12px;
				margin: 0;
				color: #666;
				font-style: italic;
			}
			#visibility_restrictions_data .dpv-section {
				padding: 15px 12px;
				border-bottom: 1px solid #eee;
			}
			#visibility_restrictions_data .dpv-section h4 {
				margin: 0 0 5px 0;
				font-weight: 600;
			}
			#visibility_restrictions_data .dpv-section .description {
				margin: 0 0 10px 0;
				color: #666;
			}
			#visibility_restrictions_data .dpv-info-box {
				background: #f8f9fa;
				padding: 12px;
				margin: 15px 12px;
				border-left: 4px solid #0073aa;
			}
			#visibility_restrictions_data .dpv-info-box p {
				margin: 0;
			}
			#visibility_restrictions_data .select2-container {
				width: 100% !important;
			}
		</style>
		<?php
	}

	/**
	 * Query flag appended to the post-save redirect when the rules did not save.
	 */
	const ERROR_FLAG = 'dragonproductvisibility_save_error';

	/**
	 * Flag value for a failed save whose previous rules are confirmed intact.
	 */
	const ERROR_RESTORED = '1';

	/**
	 * Flag value for a failed save that left the stored rules changed.
	 */
	const ERROR_PARTIAL = '2';

	/**
	 * Products already saved during this request. WooCommerce fires both the
	 * generic and the type-specific process_product_meta actions for one save,
	 * so the second call is skipped rather than re-run.
	 *
	 * @var array<int, bool>
	 */
	private static array $saved_this_request = array();

	/**
	 * Products whose save failed this request, against whether the rules stored
	 * now are the ones that were stored before.
	 *
	 * @var array<int, bool>
	 */
	private static array $failed_saves = array();

	/**
	 * Save product data
	 *
	 * @param int $post_id Product ID
	 */
	public function save_product_data( int $post_id ): void {
		if ( isset( self::$saved_this_request[ $post_id ] ) ) {
			return;
		}

		// Verify nonce
		if ( ! isset( $_POST['dragonproductvisibility_visibility_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dragonproductvisibility_visibility_nonce'] ) ), 'dragonproductvisibility_save_visibility' ) ) {
			return;
		}

		// Check permissions
		if ( ! current_user_can( 'edit_product', $post_id ) ) {
			return;
		}

		$restriction_mode = isset( $_POST['dragonproductvisibility_restriction_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['dragonproductvisibility_restriction_mode'] ) ) : 'none';
		$roles            = isset( $_POST['dragonproductvisibility_roles'] ) ? Customer_Visibility::role_list( map_deep( wp_unslash( $_POST['dragonproductvisibility_roles'] ), 'sanitize_text_field' ) ) : array();
		$customers        = isset( $_POST['dragonproductvisibility_customers'] ) ? wp_parse_id_list( map_deep( wp_unslash( $_POST['dragonproductvisibility_customers'] ), 'absint' ) ) : array();

		self::$saved_this_request[ $post_id ] = true;

		$result = Customer_Visibility::save_rules( $post_id, $restriction_mode, $roles, $customers );

		if ( ! $result['saved'] ) {
			// WordPress redirects after saving. Carrying the outcome on the
			// redirect URL needs no further database write, which may be the
			// very thing that just failed; Admin::save_error_notice() renders it.
			// Which of the two outcomes it is travels with the flag, so the notice
			// only claims the previous rules survived when they did.
			self::$failed_saves[ $post_id ] = (bool) $result['restored'];
			add_filter( 'redirect_post_location', array( $this, 'flag_save_error' ), 10, 2 );
		}
	}

	/**
	 * Append the save-error flag to the post-save redirect.
	 *
	 * @param string $location Redirect URL.
	 * @param int    $post_id  Post being saved.
	 * @return string
	 */
	public function flag_save_error( string $location, int $post_id ): string {
		if ( ! isset( self::$failed_saves[ $post_id ] ) ) {
			return $location;
		}

		return add_query_arg(
			self::ERROR_FLAG,
			self::$failed_saves[ $post_id ] ? self::ERROR_RESTORED : self::ERROR_PARTIAL,
			$location
		);
	}
}
