<?php
/**
 * TLDers Core uninstall.
 *
 * Core stores no content of its own, only: the "delete data on uninstall" choice, per-user
 * "Not now" dates for the upgrade notice, and short-lived cache/rate-limit transients.
 * Those housekeeping values are always removed. Other TLDers plugins handle their own data.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
delete_metadata( 'user', 0, 'tlders_upgrade_dismissed', '', true );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_tlders\\_rl\\_%' OR option_name LIKE '\\_transient\\_timeout\\_tlders\\_rl\\_%' OR option_name LIKE '\\_transient\\_tlders\\_http\\_%' OR option_name LIKE '\\_transient\\_timeout\\_tlders\\_http\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
// Keep tlders_delete_data while other TLDers plugins may still read it in their own uninstall.
