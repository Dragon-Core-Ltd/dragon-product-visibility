<?php
/**
 * The legacy dpv_ option migration runs once, not on every request.
 *
 * @package DragonProductVisibility
 */

namespace DragonProductVisibility\Tests;

use DragonProductVisibility\Customer_Visibility;
use DragonProductVisibility\Plugin;
use DragonProductVisibility\Visibility_Filter;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/class-plugin.php';
require_once dirname( __DIR__ ) . '/includes/class-customer-visibility.php';
require_once dirname( __DIR__ ) . '/includes/class-bulk-rules.php';
require_once dirname( __DIR__ ) . '/includes/class-visibility-filter.php';

final class PluginMigrationTest extends TestCase {

	protected function setUp(): void {
		\dpv_test_reset();
	}

	private function migrate(): void {
		$method = new \ReflectionMethod( Plugin::class, 'migrate_legacy_prefix' );
		$method->setAccessible( true );
		$method->invoke( null );
	}

	public function test_legacy_options_are_carried_across_and_the_run_is_recorded(): void {
		$GLOBALS['dpv_test_options']['dpv_restriction_mode'] = 'whitelist';

		$this->migrate();

		$this->assertSame( 'whitelist', get_option( 'dragonproductvisibility_restriction_mode' ) );
		$this->assertFalse( get_option( 'dpv_restriction_mode' ) );
		$this->assertNotEmpty( get_option( 'dragonproductvisibility_legacy_prefix_migrated' ) );
	}

	public function test_later_requests_skip_the_legacy_lookups(): void {
		$this->migrate();
		$GLOBALS['dpv_test_options']['dpv_version'] = '1.0.0';

		$this->migrate();

		$this->assertSame( '1.0.0', get_option( 'dpv_version' ), 'the second run must not touch the legacy options' );
		$this->assertFalse( get_option( 'dragonproductvisibility_version' ) );
	}

	private function migrate_keys(): void {
		$method = new \ReflectionMethod( Plugin::class, 'migrate_short_prefix_keys' );
		$method->setAccessible( true );
		$method->invoke( null );
	}

	/** A 1.0.14 site: rules on the dpv_ keys, no 1.0.15 flag. */
	private function plant_1014_site(): void {
		$GLOBALS['dpv_test_options'] = array(
			'dragonproductvisibility_legacy_prefix_migrated' => 1,
			'dpv_delete_data_on_uninstall'                   => 'yes',
		);
		$GLOBALS['dpv_test_meta']      = array(
			10 => array(
				'_dpv_restriction_mode' => 'whitelist',
				'_dpv_visible_roles'    => array( 'wholesale' ),
				'_price'                => '5',
			),
			11 => array(
				'_dpv_restriction_mode' => 'blacklist',
				'_dpv_visible_roles'    => array( 'customer' ),
			),
			12 => array( '_dpv_other_plugin' => 'keep' ),
		);
		$GLOBALS['dpv_test_user_meta'] = array(
			3 => array(
				'dpv_wc_notice_dismissed'      => 1,
				'dpv_recent_customer_searches' => array( 4, 5 ),
				'dpv_other_plugin'             => 'keep',
			),
		);
	}

	public function test_before_the_rename_is_confirmed_the_legacy_keys_are_read(): void {
		$this->plant_1014_site();

		$this->assertSame( '_dpv_restriction_mode', Customer_Visibility::mode_key() );
		$this->assertSame( '_dpv_visible_roles', Customer_Visibility::roles_key() );
	}

	public function test_the_1014_keys_move_to_the_current_prefix_once(): void {
		$this->plant_1014_site();

		$this->migrate_keys();

		$this->assertSame(
			array(
				'_price'                                    => '5',
				'_dragonproductvisibility_restriction_mode' => 'whitelist',
				'_dragonproductvisibility_visible_roles'    => array( 'wholesale' ),
			),
			$GLOBALS['dpv_test_meta'][10]
		);
		$this->assertSame(
			array(
				'_dragonproductvisibility_restriction_mode' => 'blacklist',
				'_dragonproductvisibility_visible_roles'    => array( 'customer' ),
			),
			$GLOBALS['dpv_test_meta'][11]
		);
		$this->assertSame( array( '_dpv_other_plugin' => 'keep' ), $GLOBALS['dpv_test_meta'][12], 'another plugin\'s key is not touched' );
		$this->assertSame(
			array(
				'dpv_other_plugin'                                 => 'keep',
				'dragonproductvisibility_wc_notice_dismissed'      => 1,
				'dragonproductvisibility_recent_customer_searches' => array( 4, 5 ),
			),
			$GLOBALS['dpv_test_user_meta'][3]
		);

		$this->assertSame( 'yes', get_option( 'dragonproductvisibility_delete_data_on_uninstall' ) );
		$this->assertFalse( get_option( 'dpv_delete_data_on_uninstall' ) );
		$this->assertNotEmpty( get_option( Customer_Visibility::META_MIGRATED_OPTION ) );
		$this->assertSame( Customer_Visibility::MODE_META, Customer_Visibility::mode_key() );
		$this->assertSame( Customer_Visibility::ROLES_META, Customer_Visibility::roles_key() );

		// The cached meta of every renamed object is dropped, or a persistent
		// object cache would keep serving the old key names.
		foreach ( array( 'post_meta:10', 'post_meta:11', 'user_meta:3' ) as $deleted ) {
			$this->assertContains( $deleted, $GLOBALS['dpv_test_cache_deletes'] );
		}

		$queries = count( $GLOBALS['wpdb']->queries );
		$this->migrate_keys();
		$this->assertSame( $queries, count( $GLOBALS['wpdb']->queries ), 'a later request does no work' );
	}

	public function test_each_meta_table_is_renamed_in_one_statement(): void {
		$this->plant_1014_site();

		$this->migrate_keys();

		$updates = array_values( preg_grep( '/^UPDATE /', $GLOBALS['wpdb']->queries ) );
		$this->assertCount( 2, $updates );
		$this->assertStringContainsString( 'UPDATE `wp_usermeta`', $updates[0] );
		$this->assertStringContainsString( 'UPDATE `wp_postmeta`', $updates[1] );
		$this->assertStringContainsString( "WHEN '_dpv_restriction_mode' THEN '_dragonproductvisibility_restriction_mode' WHEN '_dpv_visible_roles' THEN '_dragonproductvisibility_visible_roles'", $updates[1] );
	}

	public function test_an_opt_in_already_under_the_new_name_is_kept(): void {
		$this->plant_1014_site();
		$GLOBALS['dpv_test_options']['dragonproductvisibility_delete_data_on_uninstall'] = 'no';

		$this->migrate_keys();

		$this->assertSame( 'no', get_option( 'dragonproductvisibility_delete_data_on_uninstall' ) );
		$this->assertFalse( get_option( 'dpv_delete_data_on_uninstall' ) );
	}

	public function test_a_failed_product_meta_rename_keeps_reading_the_legacy_keys(): void {
		$this->plant_1014_site();
		$GLOBALS['wpdb']->fail_query_containing = array( 'UPDATE `wp_postmeta`' );

		$this->migrate_keys();

		$this->assertFalse( get_option( Customer_Visibility::META_MIGRATED_OPTION ) );
		$this->assertSame( 'whitelist', $GLOBALS['dpv_test_meta'][10]['_dpv_restriction_mode'] );
		$this->assertSame( '_dpv_restriction_mode', Customer_Visibility::mode_key(), 'the rules stay in force' );

		// The next request finishes the job.
		$GLOBALS['wpdb']->fail_query_containing = array();
		$this->migrate_keys();
		$this->assertNotEmpty( get_option( Customer_Visibility::META_MIGRATED_OPTION ) );
		$this->assertSame( 'whitelist', $GLOBALS['dpv_test_meta'][10]['_dragonproductvisibility_restriction_mode'] );
	}

	public function test_a_failed_user_meta_rename_leaves_the_product_meta_alone(): void {
		$this->plant_1014_site();
		$GLOBALS['wpdb']->fail_query_containing = array( 'UPDATE `wp_usermeta`' );

		$this->migrate_keys();

		$this->assertFalse( get_option( Customer_Visibility::META_MIGRATED_OPTION ) );
		$this->assertSame( 'whitelist', $GLOBALS['dpv_test_meta'][10]['_dpv_restriction_mode'] );
		$this->assertSame( array(), preg_grep( '/UPDATE `wp_postmeta`/', $GLOBALS['wpdb']->queries ) );
	}

	public function test_a_site_with_no_legacy_rows_is_marked_done_without_an_update(): void {
		$GLOBALS['dpv_test_options'] = array();

		$this->migrate_keys();

		$this->assertNotEmpty( get_option( Customer_Visibility::META_MIGRATED_OPTION ) );
		$this->assertSame( array(), preg_grep( '/^UPDATE /', $GLOBALS['wpdb']->queries ) );
	}

	public function test_a_whitelisted_product_stays_hidden_before_and_after_the_rename(): void {
		$this->plant_1014_site();
		$GLOBALS['dpv_test_user_roles'] = array( 'customer' );
		$GLOBALS['dpv_test_can']        = static fn( $cap ) => 'manage_woocommerce' !== $cap;
		foreach ( array( 10, 11 ) as $id ) {
			$GLOBALS['dpv_test_posts'][ $id ] = (object) array(
				'ID'          => $id,
				'post_type'   => 'product',
				'post_parent' => 0,
				'post_name'   => 'p' . $id,
			);
		}
		$filter = static fn() => ( new \ReflectionClass( Visibility_Filter::class ) )->newInstanceWithoutConstructor();

		$this->assertSame( array( 10, 11 ), $filter()->get_restricted_product_ids(), 'unmigrated' );

		$this->migrate_keys();

		$this->assertSame( array( 10, 11 ), $filter()->get_restricted_product_ids(), 'migrated' );
	}

	public function test_the_current_keys_are_used_in_the_request_that_moved_them_even_if_the_flag_is_not_stored(): void {
		$this->plant_1014_site();
		$GLOBALS['dpv_test_option_write_fail'] = true;

		$this->migrate_keys();

		$this->assertFalse( get_option( Customer_Visibility::META_MIGRATED_OPTION ) );
		$this->assertSame( 'whitelist', $GLOBALS['dpv_test_meta'][10]['_dragonproductvisibility_restriction_mode'] );
		$this->assertSame( Customer_Visibility::MODE_META, Customer_Visibility::mode_key() );
		$this->assertSame( 'yes', get_option( 'dpv_delete_data_on_uninstall' ), 'an opt-in that could not be copied is kept' );

		// The next request re-checks, finds nothing left and stores the flag.
		\dpv_test_reset_confirmed_sites();
		$GLOBALS['dpv_test_option_write_fail'] = false;
		$this->migrate_keys();
		$this->assertNotEmpty( get_option( Customer_Visibility::META_MIGRATED_OPTION ) );
		$this->assertSame( Customer_Visibility::MODE_META, Customer_Visibility::mode_key() );
	}
}
