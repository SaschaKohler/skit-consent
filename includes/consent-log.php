<?php
/**
 * Skit Consent — consent log (Nachweis, DSGVO Art. 7).
 *
 * Stores a pseudonymous record per consent decision: a random consent ID
 * generated client-side, the chosen categories, the consent version and a
 * timestamp. No IP addresses or user agents are stored — the log proves
 * that a consent with these settings existed, without personal data.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function skit_consent_log_table() {
    global $wpdb;
    return $wpdb->prefix . 'skc_consent_log';
}

/**
 * Create the log table (activation + upgrade path).
 */
function skit_consent_log_create_table() {
    global $wpdb;
    $table   = skit_consent_log_table();
    $charset = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        consent_id char(36) NOT NULL,
        categories text NOT NULL,
        services text NULL,
        consent_version int(11) NOT NULL DEFAULT 1,
        variant char(1) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY consent_version (consent_id, consent_version)
    ) {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
    update_option( 'skit_consent_db_version', SKIT_CONSENT_DB_VERSION );
}

/**
 * Insert or refresh a consent record. One row per consent_id + version:
 * re-saving the same decision updates the timestamp instead of piling up
 * duplicates.
 */
function skit_consent_log_write( $consent_id, array $categories, $version, array $services = array(), $variant = '' ) {
    global $wpdb;
    $cats = array();
    foreach ( skit_consent_categories() as $key ) {
        $cats[ $key ] = ! empty( $categories[ $key ] ) ? 1 : 0;
    }
    $svcs = array();
    foreach ( array_keys( skit_consent_get_services() ) as $sid ) {
        if ( array_key_exists( $sid, $services ) ) {
            $svcs[ $sid ] = ! empty( $services[ $sid ] ) ? 1 : 0;
        }
    }
    $svcs_json = $svcs ? wp_json_encode( $svcs ) : null;
    $variant   = in_array( $variant, array( 'a', 'b' ), true ) ? $variant : '';

    $table = skit_consent_log_table();
    $now   = current_time( 'mysql' );
    $exists = $wpdb->get_var( $wpdb->prepare(
        "SELECT id FROM {$table} WHERE consent_id = %s AND consent_version = %d",
        $consent_id, $version
    ) );

    if ( $exists ) {
        $wpdb->update( $table,
            array( 'categories' => wp_json_encode( $cats ), 'services' => $svcs_json, 'variant' => $variant, 'created_at' => $now ),
            array( 'id' => (int) $exists ),
            array( '%s', '%s', '%s', '%s' ), array( '%d' )
        );
        return (int) $exists;
    }

    $wpdb->insert( $table, array(
        'consent_id'      => $consent_id,
        'categories'      => wp_json_encode( $cats ),
        'services'        => $svcs_json,
        'consent_version' => $version,
        'variant'         => $variant,
        'created_at'      => $now,
    ), array( '%s', '%s', '%s', '%d', '%s', '%s' ) );

    return (int) $wpdb->insert_id;
}

/**
 * REST endpoint — POST /wp-json/skc/v1/consent (dkc/v1 kept as legacy alias
 * for cached copies of consent.js from the diviskit-consent era).
 * Body: { consent_id: uuid, categories: {...}, services?: {...}, version: int }
 * Public by design; input is strictly validated and writes are idempotent.
 */
function skit_consent_log_rest() {
    foreach ( array( 'skc/v1', 'dkc/v1' ) as $ns ) {
        register_rest_route( $ns, '/consent', array(
        'methods'             => 'POST',
        'permission_callback' => '__return_true',
        'args'                => array(
            'consent_id' => array( 'required' => true, 'type' => 'string' ),
            'categories' => array( 'required' => true, 'type' => 'object' ),
            'services'   => array( 'required' => false, 'type' => 'object' ),
            'version'    => array( 'required' => true, 'type' => 'integer' ),
            'variant'    => array( 'required' => false, 'type' => 'string' ),
        ),
        'callback' => function ( WP_REST_Request $req ) {
            $consent_id = sanitize_text_field( $req->get_param( 'consent_id' ) );
            if ( ! preg_match( '/^[a-f0-9\-]{32,36}$/i', $consent_id ) ) {
                return new WP_Error( 'dkc_bad_id', 'Invalid consent ID', array( 'status' => 400 ) );
            }
            $categories = $req->get_param( 'categories' );
            if ( ! is_array( $categories ) ) {
                return new WP_Error( 'dkc_bad_cats', 'Invalid categories', array( 'status' => 400 ) );
            }
            $services = $req->get_param( 'services' );
            $version  = max( 1, (int) $req->get_param( 'version' ) );
            $id = skit_consent_log_write(
                strtolower( $consent_id ), $categories, $version,
                is_array( $services ) ? $services : array(),
                sanitize_key( (string) $req->get_param( 'variant' ) )
            );
            if ( ! $id ) {
                return new WP_Error( 'dkc_log_failed', 'Could not store consent', array( 'status' => 500 ) );
            }
            return array( 'logged' => true );
        },
        ) );
    }
}
add_action( 'rest_api_init', 'skit_consent_log_rest' );

/**
 * Latest log entries for the admin "Nachweis" tab.
 */
function skit_consent_log_entries( $limit = 50 ) {
    global $wpdb;
    $table = skit_consent_log_table();
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
        return array();
    }
    return $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d", (int) $limit
    ), ARRAY_A );
}

function skit_consent_log_count() {
    global $wpdb;
    $table = skit_consent_log_table();
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
        return 0;
    }
    return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
}

/**
 * CSV export of the full log (admin-post.php?action=skit_consent_export_log).
 */
function skit_consent_log_export() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Forbidden', 403 );
    }
    check_admin_referer( 'skit_consent_export_log' );

    global $wpdb;
    $table = skit_consent_log_table();
    $rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY created_at DESC", ARRAY_A );

    nocache_headers();
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="skit-consent-log-' . gmdate( 'Y-m-d' ) . '.csv"' );

    $out = fopen( 'php://output', 'w' );
    // Explicit field order — upgraded tables have `variant` appended at
    // the end while fresh installs get the schema order, so $row order
    // is not stable across installs.
    fputcsv( $out, array( 'id', 'consent_id', 'categories', 'services', 'consent_version', 'variant', 'created_at' ) );
    foreach ( $rows as $row ) {
        fputcsv( $out, array(
            $row['id'], $row['consent_id'], $row['categories'], $row['services'],
            $row['consent_version'], $row['variant'] ?? '', $row['created_at'],
        ) );
    }
    exit; // closes the output stream
}
add_action( 'admin_post_skit_consent_export_log', 'skit_consent_log_export' );

// NOTE: the aggregate opt-in statistics (skit_consent_log_stats) live in
// includes/pro/stats.php — a Pro feature rendered in the log tab via the
// 'skit_consent_log_tab_extra' action.
