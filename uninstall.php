<?php
/**
 * Skit Consent — uninstall.
 *
 * Drops the consent log table and removes all plugin data.
 * NOTE: the log table is the legal consent record (Art. 7 GDPR) — deleting
 * it destroys your Einwilligungsnachweise. Export CSV (admin → Consent →
 * Log) BEFORE uninstalling if you need to keep the proof.
 *
 * Also removes leftovers from the former diviskit-consent / sk-consent
 * installs, in case their migrations never ran.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'skit_consent_options' );
delete_option( 'skit_consent_scan' );
delete_option( 'skit_consent_db_version' );
delete_option( 'skit_consent_edition' );
delete_option( 'skit_consent_pro_options' );
delete_option( 'skit_consent_initial_scan_done' );
delete_option( 'dklc_state_skit-consent' );
delete_transient( 'skit_consent_activated' );
delete_transient( 'dklc_update_skit-consent' );
wp_clear_scheduled_hook( 'skit_consent_weekly_scan' );
wp_clear_scheduled_hook( 'skit_consent_initial_scan' );

// Legacy diviskit-consent data, in case its migration never ran.
delete_option( 'diviskit_consent_options' );
delete_option( 'diviskit_consent_scan' );
delete_option( 'diviskit_consent_db_version' );
delete_option( 'dklc_state_diviskit-consent' );
delete_transient( 'diviskit_consent_activated' );
delete_transient( 'dklc_update_diviskit-consent' );
wp_clear_scheduled_hook( 'diviskit_consent_weekly_scan' );

// Legacy sk-consent data (pre-rename).
delete_option( 'sk_consent_options' );
delete_option( 'sk_consent_scan' );
delete_option( 'sk_consent_db_version' );
delete_option( 'dklc_state_sk-consent' );
delete_transient( 'sk_consent_activated' );
delete_transient( 'dklc_update_sk-consent' );
wp_clear_scheduled_hook( 'sk_consent_weekly_scan' );

global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- uninstall intentionally drops the plugin tables.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}skc_consent_log" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}dkc_consent_log" );
// phpcs:enable WordPress.DB.DirectDatabaseQuery
