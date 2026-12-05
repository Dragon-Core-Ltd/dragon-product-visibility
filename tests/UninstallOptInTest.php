<?php
/**
 * Uninstall removes data only when the stored opt-in is a clear yes.
 *
 * @package DragonProductVisibility
 */

namespace DragonProductVisibility\Tests;

use PHPUnit\Framework\TestCase;

defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'dragon-product-visibility/dragon-product-visibility.php' );

final class UninstallOptInTest extends TestCase {

	private Fake_Wpdb $wpdb;

	protected function setUp(): void {
		$this->wpdb = \dpv_test_reset();
	}

	public static function opt_in_values(): array {
		return array(
			'true'          => array( true, true ),
			'int 1'         => array( 1, true ),
			'string 1'      => array( '1', true ),
			'string true'   => array( 'true', true ),
			'upper TRUE'    => array( 'TRUE', true ),
			'padded yes'    => array( ' yes ', true ),
			'on'            => array( 'on', true ),
			'false'         => array( false, false ),
			'int 0'         => array( 0, false ),
			'empty string'  => array( '', false ),
			'string 0'      => array( '0', false ),
			'string false'  => array( 'false', false ),
			'no'            => array( 'no', false ),
			'off'           => array( 'off', false ),
			'capital No'    => array( 'No', false ),
			'random string' => array( 'random', false ),
			'null'          => array( null, false ),
			'empty array'   => array( array(), false ),
		);
	}

	/**
	 * @dataProvider opt_in_values
	 *
	 * @param mixed $stored  Stored option value.
	 * @param bool  $deletes Whether uninstall removes the data.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'opt_in_values' )]
	public function test_only_a_clear_yes_deletes_the_data( $stored, bool $deletes ): void {
		$GLOBALS['dpv_test_options'] = array( 'dragonproductvisibility_delete_data_on_uninstall' => $stored );

		include __DIR__ . '/../uninstall.php';

		$this->assert_deleted( $deletes );
	}

	/**
	 * @dataProvider opt_in_values
	 *
	 * @param mixed $stored  Stored option value.
	 * @param bool  $deletes Whether uninstall removes the data.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'opt_in_values' )]
	public function test_the_pre_1015_opt_in_name_still_counts( $stored, bool $deletes ): void {
		$GLOBALS['dpv_test_options'] = array( 'dpv_delete_data_on_uninstall' => $stored );

		include __DIR__ . '/../uninstall.php';

		$this->assert_deleted( $deletes );
	}

	public function test_the_current_opt_in_name_wins_over_the_old_one(): void {
		$GLOBALS['dpv_test_options'] = array(
			'dragonproductvisibility_delete_data_on_uninstall' => 'no',
			'dpv_delete_data_on_uninstall'                     => '1',
		);

		include __DIR__ . '/../uninstall.php';

		$this->assert_deleted( false );
	}

	public function test_a_missing_opt_in_keeps_the_data(): void {
		include __DIR__ . '/../uninstall.php';

		$this->assertSame( array(), $this->wpdb->queries );
	}

	public function test_only_the_plugins_own_names_are_deleted(): void {
		$own_options = array(
			'dragonproductvisibility_version'                  => '1.0.15',
			'dragonproductvisibility_db_version'               => '1.0.15',
			'dragonproductvisibility_bulk_rules'               => array(),
			'dragonproductvisibility_legacy_prefix_migrated'   => 1,
			'dragonproductvisibility_meta_keys_migrated'       => 1,
			'dragonproductvisibility_delete_data_on_uninstall' => '1',
			'dpv_version'                                      => '1.0.0',
			'dpv_delete_data_on_uninstall'                     => '1',
		);
		$foreign_options = array(
			'dpv_other_plugin_setting'            => 'keep',
			'dragonproductvisibility_unknown_key' => 'keep',
		);
		$GLOBALS['dpv_test_options']    = $own_options + $foreign_options;
		$GLOBALS['dpv_test_transients'] = array(
			'dragonproductvisibility_activated'     => 1,
			'dragonproductvisibility_table_checked' => 1,
			'dpv_other_plugin_cache'                => 'keep',
		);
		$GLOBALS['dpv_test_meta']       = array(
			10 => array(
				'_dragonproductvisibility_restriction_mode' => 'whitelist',
				'_dragonproductvisibility_visible_roles'    => array( 'customer' ),
				'_dpv_restriction_mode'                     => 'blacklist',
				'_dpv_visible_roles'                        => array( 'customer' ),
				'_dpv_other_plugin'                         => 'keep',
				'dpv_other_plugin'                          => 'keep',
			),
		);
		$GLOBALS['dpv_test_user_meta']  = array(
			3 => array(
				'dragonproductvisibility_wc_notice_dismissed'      => 1,
				'dragonproductvisibility_recent_customer_searches' => array( 4 ),
				'dpv_wc_notice_dismissed'                          => 1,
				'dpv_recent_customer_searches'                     => array( 4 ),
				'dpv_other_plugin'                                 => 'keep',
			),
		);

		include __DIR__ . '/../uninstall.php';

		$this->assertSame( $foreign_options, $GLOBALS['dpv_test_options'] );
		$this->assertSame( array( 'dpv_other_plugin_cache' => 'keep' ), $GLOBALS['dpv_test_transients'] );
		$this->assertSame(
			array(
				'_dpv_other_plugin' => 'keep',
				'dpv_other_plugin'  => 'keep',
			),
			$GLOBALS['dpv_test_meta'][10]
		);
		$this->assertSame( array( 'dpv_other_plugin' => 'keep' ), $GLOBALS['dpv_test_user_meta'][3] );
		$this->assertSame( array( 'DROP TABLE IF EXISTS `wp_dpv_customer_visibility`' ), $this->wpdb->queries, 'no wildcard DELETE runs' );
	}

	private function assert_deleted( bool $deletes ): void {
		if ( $deletes ) {
			$this->assertSame( array( 'DROP TABLE IF EXISTS `wp_dpv_customer_visibility`' ), $this->wpdb->queries );
			$this->assertArrayNotHasKey( 'dragonproductvisibility_delete_data_on_uninstall', $GLOBALS['dpv_test_options'] );
			$this->assertArrayNotHasKey( 'dpv_delete_data_on_uninstall', $GLOBALS['dpv_test_options'] );
		} else {
			$this->assertSame( array(), $this->wpdb->queries );
		}
	}
}
