<?php
/**
 * Rules stored under the pre-1.0.15 dpv_ meta keys are always honoured: a
 * legacy row wins over the current key wherever it exists (an importer, a
 * staging push or a downgrade can write one at any time), saving moves the
 * product onto the current keys, and the background move is repeatable.
 *
 * @package DragonProductVisibility
 */

namespace DragonProductVisibility\Tests;

use DragonProductVisibility\Customer_Visibility;
use DragonProductVisibility\Plugin;
use DragonProductVisibility\Visibility_Filter;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/class-plugin.php';

final class LegacyMetaKeysTest extends TestCase {

	private Fake_Wpdb $wpdb;

	protected function setUp(): void {
		$this->wpdb           = \dpv_test_reset();
		$this->wpdb->tables[] = 'wp_dpv_customer_visibility';
		$GLOBALS['dpv_test_user_roles'] = array( 'customer' );
		$GLOBALS['dpv_test_can']        = static fn( $cap ) => 'manage_woocommerce' !== $cap;
		foreach ( array( 10, 11, 12, 13 ) as $id ) {
			$GLOBALS['dpv_test_posts'][ $id ] = (object) array(
				'ID'          => $id,
				'post_type'   => 'product',
				'post_parent' => 0,
				'post_name'   => 'p' . $id,
			);
		}
	}

	private function filter(): Visibility_Filter {
		return ( new \ReflectionClass( Visibility_Filter::class ) )->newInstanceWithoutConstructor();
	}

	private function move(): void {
		$method = new \ReflectionMethod( Plugin::class, 'move_legacy_keys' );
		$method->setAccessible( true );
		$method->invoke( null );
	}

	public function test_a_legacy_row_wins_over_the_current_key_and_the_current_key_is_read_otherwise(): void {
		$GLOBALS['dpv_test_meta'][10] = array(
			'_dpv_restriction_mode'                     => 'whitelist',
			'_dragonproductvisibility_restriction_mode' => 'blacklist',
		);
		$GLOBALS['dpv_test_meta'][11] = array( '_dragonproductvisibility_restriction_mode' => 'blacklist' );
		$GLOBALS['dpv_test_meta'][12] = array( '_dpv_visible_roles' => array( 'customer' ) );

		$this->assertSame( 'whitelist', Customer_Visibility::meta( 10, Customer_Visibility::MODE_META ) );
		$this->assertSame( 'blacklist', Customer_Visibility::meta( 11, Customer_Visibility::MODE_META ) );
		$this->assertSame( '', Customer_Visibility::meta( 13, Customer_Visibility::MODE_META ) );
		$this->assertSame( array( 'customer' ), Customer_Visibility::meta( 12, Customer_Visibility::ROLES_META ) );
	}

	public function test_a_legacy_rule_written_after_the_move_is_enforced_on_every_route(): void {
		// 10: an importer wrote an old-key whitelist on a product with no rule.
		// 11: the same over a current-key blacklist that let the customer in.
		$GLOBALS['dpv_test_meta'][10] = array( '_dpv_restriction_mode' => 'whitelist' );
		$GLOBALS['dpv_test_meta'][11] = array(
			'_dragonproductvisibility_restriction_mode' => 'blacklist',
			'_dragonproductvisibility_visible_roles'    => array( 'wholesale' ),
			'_dpv_restriction_mode'                     => 'whitelist',
			'_dpv_visible_roles'                        => array( 'wholesale' ),
		);

		$this->assertFalse( $this->filter()->user_can_view_product( 10 ) );
		$this->assertFalse( $this->filter()->user_can_view_product( 11 ) );
		$this->assertTrue( $this->filter()->user_can_view_product( 12 ) );

		$restricted = $this->filter()->get_restricted_product_ids();
		sort( $restricted );
		$this->assertSame( array( 10, 11 ), $restricted );
	}

	public function test_a_legacy_none_overrides_a_current_whitelist(): void {
		$GLOBALS['dpv_test_meta'][10] = array(
			'_dragonproductvisibility_restriction_mode' => 'whitelist',
			'_dpv_restriction_mode'                     => 'none',
		);

		$this->assertTrue( $this->filter()->user_can_view_product( 10 ) );
		$this->assertSame( array(), $this->filter()->get_restricted_product_ids() );
	}

	public function test_saving_writes_the_current_keys_and_removes_the_legacy_ones(): void {
		$GLOBALS['dpv_test_meta'][10] = array(
			'_dpv_restriction_mode' => 'whitelist',
			'_dpv_visible_roles'    => array( 'wholesale' ),
			'_price'                => '5',
		);

		$result = Customer_Visibility::save_rules( 10, 'blacklist', array( 'customer' ), array() );

		$this->assertTrue( $result['saved'] );
		$this->assertSame(
			array(
				'_price'                                    => '5',
				'_dragonproductvisibility_visible_roles'    => array( 'customer' ),
				'_dragonproductvisibility_restriction_mode' => 'blacklist',
			),
			$GLOBALS['dpv_test_meta'][10]
		);
	}

	public function test_a_failed_legacy_delete_keeps_the_previous_rules_in_force(): void {
		$this->wpdb->use_non_transactional_storage();
		$GLOBALS['dpv_test_meta'][10]             = array(
			'_dpv_restriction_mode' => 'whitelist',
			'_dpv_visible_roles'    => array( 'wholesale' ),
		);
		$GLOBALS['dpv_test_meta_delete_fail'] = array( '_dpv_restriction_mode' );

		$result = Customer_Visibility::save_rules( 10, 'none', array(), array() );

		$this->assertFalse( $result['saved'] );
		$this->assertTrue( $result['restored'], $result['message'] );
		$this->assertSame( 'whitelist', Customer_Visibility::meta( 10, Customer_Visibility::MODE_META ) );
		$this->assertSame( array( 'wholesale' ), Customer_Visibility::meta( 10, Customer_Visibility::ROLES_META ) );
		$this->assertFalse( $this->filter()->user_can_view_product( 10 ) );
	}

	public function test_the_move_renames_lone_legacy_rows_and_lets_a_legacy_row_overwrite_a_current_one(): void {
		$GLOBALS['dpv_test_meta'][10] = array(
			'_dpv_restriction_mode' => 'whitelist',
			'_dpv_visible_roles'    => array( 'wholesale' ),
		);
		$GLOBALS['dpv_test_meta'][11] = array(
			'_dragonproductvisibility_restriction_mode' => 'blacklist',
			'_dragonproductvisibility_visible_roles'    => array( 'subscriber' ),
			'_dpv_restriction_mode'                     => 'whitelist',
		);
		$GLOBALS['dpv_test_meta'][12] = array( '_dpv_other_plugin' => 'keep' );

		$this->move();

		$this->assertSame(
			array(
				'_dragonproductvisibility_restriction_mode' => 'whitelist',
				'_dragonproductvisibility_visible_roles'    => array( 'wholesale' ),
			),
			$GLOBALS['dpv_test_meta'][10]
		);
		$this->assertSame(
			array(
				'_dragonproductvisibility_visible_roles'    => array( 'subscriber' ),
				'_dragonproductvisibility_restriction_mode' => 'whitelist',
			),
			$GLOBALS['dpv_test_meta'][11],
			'one current-key row each, holding the legacy value where there was one'
		);
		$this->assertSame( array( '_dpv_other_plugin' => 'keep' ), $GLOBALS['dpv_test_meta'][12] );
		$this->assertSame( 0, $this->wpdb->duplicate_meta_rows );
		foreach ( array( 'post_meta:10', 'post_meta:11' ) as $deleted ) {
			$this->assertContains( $deleted, $GLOBALS['dpv_test_cache_deletes'] );
		}
	}

	public function test_the_move_repeats_when_legacy_rows_appear_again(): void {
		$GLOBALS['dpv_test_meta'][10] = array( '_dpv_restriction_mode' => 'whitelist' );
		$this->move();
		$this->assertSame( 'whitelist', $GLOBALS['dpv_test_meta'][10]['_dragonproductvisibility_restriction_mode'] );

		// A 1.0.14 install, a staging push or an importer writes old keys again.
		$GLOBALS['dpv_test_meta'][10]['_dpv_restriction_mode'] = 'blacklist';
		$this->move();

		$this->assertSame( array( '_dragonproductvisibility_restriction_mode' => 'blacklist' ), $GLOBALS['dpv_test_meta'][10] );
	}

	public function test_with_no_legacy_rows_the_move_only_checks(): void {
		$GLOBALS['dpv_test_meta'][10] = array( '_dragonproductvisibility_restriction_mode' => 'whitelist' );

		$this->move();

		$this->assertSame( array(), $this->wpdb->queries, 'no UPDATE or DELETE runs' );
		$this->assertSame( array(), $GLOBALS['dpv_test_cache_deletes'] );
	}

	public function test_a_failed_rename_leaves_the_legacy_rows_in_force(): void {
		$GLOBALS['dpv_test_meta'][11] = array(
			'_dragonproductvisibility_restriction_mode' => 'blacklist',
			'_dpv_restriction_mode'                     => 'whitelist',
		);
		$this->wpdb->fail_query_containing = array( 'UPDATE `wp_postmeta`' );

		$this->move();

		$this->assertSame( 'whitelist', $GLOBALS['dpv_test_meta'][11]['_dpv_restriction_mode'] );
		$this->assertFalse( $this->filter()->user_can_view_product( 11 ), 'the legacy whitelist still decides' );
	}

	public function test_user_meta_moves_and_is_read_from_either_name(): void {
		$GLOBALS['dpv_test_user_meta'][1] = array(
			'dpv_wc_notice_dismissed'      => 1,
			'dpv_recent_customer_searches' => array( 4 ),
		);
		$this->assertSame( 1, Plugin::user_meta( 1, Plugin::NOTICE_DISMISSED_META ) );

		$this->move();

		$this->assertSame(
			array(
				'dragonproductvisibility_wc_notice_dismissed'      => 1,
				'dragonproductvisibility_recent_customer_searches' => array( 4 ),
			),
			$GLOBALS['dpv_test_user_meta'][1]
		);
		$this->assertSame( array( 4 ), Plugin::user_meta( 1, Plugin::RECENT_SEARCHES_META ) );
		$this->assertContains( 'user_meta:1', $GLOBALS['dpv_test_cache_deletes'] );
	}

	public function test_the_opt_in_is_copied_then_deleted_and_an_existing_new_value_is_kept(): void {
		$GLOBALS['dpv_test_options']['dpv_delete_data_on_uninstall'] = 'yes';
		$this->move();
		$this->assertSame( 'yes', get_option( 'dragonproductvisibility_delete_data_on_uninstall' ) );
		$this->assertFalse( get_option( 'dpv_delete_data_on_uninstall' ) );

		$GLOBALS['dpv_test_options']['dpv_delete_data_on_uninstall'] = '1';
		$GLOBALS['dpv_test_options']['dragonproductvisibility_delete_data_on_uninstall'] = 'no';
		$this->move();
		$this->assertSame( 'no', get_option( 'dragonproductvisibility_delete_data_on_uninstall' ) );
		$this->assertFalse( get_option( 'dpv_delete_data_on_uninstall' ) );
	}

	public function test_the_move_runs_on_admin_cron_and_cli_requests_only(): void {
		$runs = new \ReflectionMethod( Plugin::class, 'moves_legacy_keys_in_this_request' );
		$runs->setAccessible( true );

		$this->assertFalse( $runs->invoke( null ), 'a front-end request only reads' );
		$GLOBALS['dpv_test_is_admin'] = true;
		$this->assertTrue( $runs->invoke( null ) );
		$GLOBALS['dpv_test_is_admin']    = false;
		$GLOBALS['dpv_test_doing_cron'] = true;
		$this->assertTrue( $runs->invoke( null ) );
	}
}
