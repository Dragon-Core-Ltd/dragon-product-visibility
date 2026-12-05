<?php
/**
 * Uninstall Dragon Product Visibility
 *
 * Removes all plugin data when uninstalled through WordPress admin.
 *
 * @package DragonProductVisibility
 */

// Exit if not called by WordPress uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Respect the site owner's data: nothing is removed unless they explicitly
// opted in (the "Delete all data on uninstall" setting). Without the opt-in,
// tables and options survive so a reinstall picks up exactly where it left off.
// Only a clear yes counts: the words false, no and off are truthy strings.
// The pre-1.0.15 name is read too, for a site that never loaded 1.0.15.
$dragonproductvisibility_opt_in = get_option( 'dragonproductvisibility_delete_data_on_uninstall', null );
if ( null === $dragonproductvisibility_opt_in ) {
	$dragonproductvisibility_opt_in = get_option( 'dpv_delete_data_on_uninstall' );
}
if ( is_string( $dragonproductvisibility_opt_in ) ) {
	$dragonproductvisibility_opt_in = strtolower( trim( $dragonproductvisibility_opt_in ) );
}
if ( ! in_array( $dragonproductvisibility_opt_in, array( true, 1, '1', 'true', 'yes', 'on' ), true ) ) {
	return;
}

global $wpdb;

// Drop the customer visibility table.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'dpv_customer_visibility' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Table removal on uninstall.

// Only the plugin's own names are deleted, current and from earlier releases,
// so another plugin's data under a similar prefix is never touched.
$dragonproductvisibility_options = array(
	'dragonproductvisibility_version',
	'dragonproductvisibility_db_version',
	'dragonproductvisibility_bulk_rules',
	'dragonproductvisibility_legacy_prefix_migrated',
	'dragonproductvisibility_meta_keys_migrated',
	'dragonproductvisibility_restriction_mode',
	'dragonproductvisibility_hide_restricted_completely',
	'dragonproductvisibility_show_message_on_direct_access',
	'dragonproductvisibility_restricted_redirect',
	'dragonproductvisibility_delete_data_on_uninstall',
	'dpv_version',
	'dpv_db_version',
	'dpv_restriction_mode',
	'dpv_hide_restricted_completely',
	'dpv_show_message_on_direct_access',
	'dpv_restricted_redirect',
	'dpv_delete_data_on_uninstall',
);
foreach ( $dragonproductvisibility_options as $dragonproductvisibility_name ) {
	delete_option( $dragonproductvisibility_name );
}

foreach ( array( 'dragonproductvisibility_activated', 'dragonproductvisibility_table_checked', 'dpv_activated' ) as $dragonproductvisibility_name ) {
	delete_transient( $dragonproductvisibility_name );
}

foreach ( array( '_dragonproductvisibility_restriction_mode', '_dragonproductvisibility_visible_roles', '_dpv_restriction_mode', '_dpv_visible_roles' ) as $dragonproductvisibility_name ) {
	delete_post_meta_by_key( $dragonproductvisibility_name );
}

$dragonproductvisibility_user_meta = array(
	'dragonproductvisibility_wc_notice_dismissed',
	'dragonproductvisibility_recent_customer_searches',
	'dpv_wc_notice_dismissed',
	'dpv_recent_customer_searches',
);
foreach ( $dragonproductvisibility_user_meta as $dragonproductvisibility_name ) {
	delete_metadata( 'user', 0, $dragonproductvisibility_name, '', true );
}
