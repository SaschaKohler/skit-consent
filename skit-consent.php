<?php
/**
 * Plugin Name: Skit Consent – Cookie Banner & Content Blocker
 * Plugin URI: https://github.com/SaschaKohler/skit-consent
 * Description: GDPR consent plugin: cookie banner, Google Consent Mode v2, script and iframe blocker with placeholders, consent log. Works with any theme, accessible, no external services.
 * Version: 1.9.2
 * Author: Sascha Kohler
 * License: GPLv2 or later
 * Text Domain: skit-consent
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Update URI: https://shop.diviskit.com/item/skit-consent/
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'SKIT_CONSENT_VERSION' ) ) {
    define( 'SKIT_CONSENT_VERSION', '1.9.2' );
}
if ( ! defined( 'SKIT_CONSENT_DB_VERSION' ) ) {
    define( 'SKIT_CONSENT_DB_VERSION', '3' );
}
if ( ! defined( 'SKIT_CONSENT_URL' ) ) {
    define( 'SKIT_CONSENT_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'SKIT_CONSENT_PATH' ) ) {
    define( 'SKIT_CONSENT_PATH', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'SKIT_CONSENT_OPTION_NAME' ) ) {
    define( 'SKIT_CONSENT_OPTION_NAME', 'skit_consent_options' );
}

/* ==========================================================================
   LICENSE (Diviskit store)
   ========================================================================== */

/**
 * License + update client. Talks to the store's ?vendokit-license=* API.
 * Store URL: define SKIT_CONSENT_STORE_URL in wp-config.php to override
 * (e.g. the production k3s store), or filter skit_consent_store_url.
 * Legacy DIVISKIT_CONSENT_STORE_URL / SK_CONSENT_STORE_URL and the
 * diviskit_consent_* / sk_consent_* filters are still honored.
 * 'item' is the vk_product slug on the store — filterable for
 * production via skit_consent_license_item.
 */
if ( ! function_exists( 'skit_consent_store_url' ) ) {
    function skit_consent_store_url() {
        if ( defined( 'SKIT_CONSENT_STORE_URL' ) ) {
            return SKIT_CONSENT_STORE_URL;
        }
        if ( defined( 'DIVISKIT_CONSENT_STORE_URL' ) ) {
            return DIVISKIT_CONSENT_STORE_URL;
        }
        if ( defined( 'SK_CONSENT_STORE_URL' ) ) {
            return SK_CONSENT_STORE_URL;
        }
        $url = apply_filters( 'diviskit_consent_store_url', 'https://shop.diviskit.com' );
        return apply_filters( 'skit_consent_store_url', $url );
    }
}
if ( ! function_exists( 'skit_consent_license_item' ) ) {
    function skit_consent_license_item() {
        $item = apply_filters( 'diviskit_consent_license_item', 'skit-consent' );
        return (string) apply_filters( 'skit_consent_license_item', $item );
    }
}
if ( ! function_exists( 'skit_consent_purchase_url' ) ) {
    function skit_consent_purchase_url() {
        $url = apply_filters( 'diviskit_consent_purchase_url', 'https://shop.diviskit.com/item/skit-consent/' );
        return apply_filters( 'skit_consent_purchase_url', $url );
    }
}

/**
 * Edition — decided by what the build ships:
 *   pro   /includes/pro    store zip (bin/release.sh): license + support
 *                          clients and every Pro feature
 *   free  /includes/free   direct-download zip (bin/build-free.sh):
 *                          anonymous dashboard updates, no license
 *   wporg neither          wordpress.org build (.distignore)
 * Without /includes/pro the admin shows a "Pro" upsell tab.
 */
if ( file_exists( SKIT_CONSENT_PATH . 'includes/pro/loader.php' ) ) {
    define( 'SKIT_CONSENT_EDITION', 'pro' );
    require_once SKIT_CONSENT_PATH . 'includes/pro/loader.php';
} elseif ( file_exists( SKIT_CONSENT_PATH . 'includes/free/class-diviskit-license-client.php' ) ) {
    define( 'SKIT_CONSENT_EDITION', 'free' );
    require_once SKIT_CONSENT_PATH . 'includes/free/loader.php';
} else {
    define( 'SKIT_CONSENT_EDITION', 'wporg' );
}

/**
 * Free and Pro share the plugin folder and the SDK's update cache. After
 * an edition switch, drop cached offers — otherwise a Pro install could
 * be "updated" with the free package (or vice versa).
 */
if ( get_option( 'skit_consent_edition' ) !== SKIT_CONSENT_EDITION ) {
    update_option( 'skit_consent_edition', SKIT_CONSENT_EDITION );
    delete_transient( 'dklc_update_skit-consent' );
    delete_site_transient( 'update_plugins' );
}

require_once SKIT_CONSENT_PATH . 'includes/options.php';
require_once SKIT_CONSENT_PATH . 'includes/frontend.php';
require_once SKIT_CONSENT_PATH . 'includes/blocker.php';
require_once SKIT_CONSENT_PATH . 'includes/consent-log.php';
require_once SKIT_CONSENT_PATH . 'includes/scanner.php';
require_once SKIT_CONSENT_PATH . 'includes/admin.php';

/**
 * Divi 5 integration — native "Cookie-Einstellungen" module + scanner
 * coverage of Divi layouts. Registers hooks only; module classes load
 * lazily once Divi's autoloader exists, so this is a no-op without Divi.
 */
require_once SKIT_CONSENT_PATH . 'includes/divi/class-integration.php';
DKC_Divi_Integration::init();

/**
 * Plugin text domain. Sources are English; German ships with the plugin.
 * Every German locale (de_AT, de_CH, de_DE_formal …) without its own file
 * uses de_DE. Runs again on locale switches.
 */
function skit_consent_load_textdomain() {
    load_plugin_textdomain( 'skit-consent', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
    $locale = determine_locale();
    if ( 0 === strpos( $locale, 'de' ) && ! is_textdomain_loaded( 'skit-consent' ) ) {
        load_textdomain( 'skit-consent', SKIT_CONSENT_PATH . 'languages/skit-consent-de_DE.mo', $locale );
    }
}
add_action( 'init', 'skit_consent_load_textdomain', 1 );
add_action( 'change_locale', 'skit_consent_load_textdomain' );

/**
 * On activation: create the consent log table, carry over settings from a
 * legacy jzl-consent install so swapping plugins doesn't lose configuration,
 * and flag the first-steps admin notice. Stored visitor consent is
 * intentionally NOT carried over — the new storage key + version format
 * triggers a clean re-prompt.
 */
function skit_consent_activate() {
    skit_consent_migrate_legacy();
    skit_consent_log_create_table();

    if ( ! get_option( SKIT_CONSENT_OPTION_NAME ) ) {
        $old = get_option( 'jzl_consent_options' );
        if ( is_array( $old ) ) {
            $keep = array( 'gtm_id', 'ga4_id', 'policy_url', 'imprint_url', 'fab_label',
                'fab_position', 'fab_avatar_id', 'show_fab', 'show_footer_link',
                'txt_title', 'txt_text', 'txt_btn_accept_all', 'txt_btn_reject_all',
                'txt_btn_save', 'txt_link_policy', 'txt_link_imprint',
                'lbl_necessary', 'lbl_analytics', 'lbl_marketing', 'lbl_functional',
                'desc_necessary', 'desc_analytics', 'desc_marketing', 'desc_functional',
                'ui_position', 'ui_primary_color', 'ui_text_color', 'ui_background_color' );
            $migrated = array_intersect_key( $old, array_flip( $keep ) );
            // Old pseudo-templates (1-4) → new templates: 4 was full-width → bar.
            if ( isset( $old['ui_template'] ) ) {
                $migrated['ui_template'] = ( 'template4' === $old['ui_template'] ) ? 'bar' : 'card';
            }
            update_option( SKIT_CONSENT_OPTION_NAME, $migrated );
        }
    }

    set_transient( 'skit_consent_activated', 1, DAY_IN_SECONDS );
}
register_activation_hook( __FILE__, 'skit_consent_activate' );

/**
 * On deactivation: drop the scheduled weekly scan.
 */
function skit_consent_deactivate() {
    wp_clear_scheduled_hook( 'skit_consent_weekly_scan' );
}
register_deactivation_hook( __FILE__, 'skit_consent_deactivate' );

/**
 * Carry over state from the diviskit-consent and sk-consent eras (options,
 * scan results, license state, log table, scheduled scan). Runs before the
 * version check so a zip-replaced upgrade migrates instead of starting empty.
 */
function skit_consent_migrate_legacy() {
    global $wpdb;

    foreach ( array( 'options', 'scan', 'db_version' ) as $suffix ) {
        $new = "skit_consent_{$suffix}";
        foreach ( array( 'sk_consent', 'diviskit_consent' ) as $era ) {
            $old = "{$era}_{$suffix}";
            if ( false === get_option( $new ) && false !== ( $val = get_option( $old ) ) ) {
                // Pin the visitor storage key to the era's default when the
                // saved options don't carry one — keeps existing localStorage
                // consent valid instead of re-prompting every visitor.
                if ( 'options' === $suffix && is_array( $val ) && empty( $val['storage_key'] ) ) {
                    $val['storage_key'] = $era;
                }
                update_option( $new, $val );
                delete_option( $old );
            }
        }
    }

    // License state lives under the store-facing slug (dklc_state_<slug>).
    foreach ( array( 'dklc_state_sk-consent', 'dklc_state_diviskit-consent' ) as $old ) {
        if ( false === get_option( 'dklc_state_skit-consent' ) && false !== ( $val = get_option( $old ) ) ) {
            update_option( 'dklc_state_skit-consent', $val, false );
            delete_option( $old );
        }
    }

    // Log table: dkc_ (diviskit-consent era) → skc_. An ancient skc_ table
    // (sk-consent era, never migrated to dkc_) is already the new name.
    // INSERT IGNORE + the (consent_id, consent_version) unique key dedupes
    // the pathological both-tables case; dkc_ is dropped once merged.
    $old_table = $wpdb->prefix . 'dkc_consent_log';
    $new_table = $wpdb->prefix . 'skc_consent_log';
    $new_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_table ) ) === $new_table;
    $old_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_table ) ) === $old_table;
    if ( ! $new_exists && $old_exists ) {
        $wpdb->query( "RENAME TABLE {$old_table} TO {$new_table}" );
    } elseif ( $new_exists && $old_exists ) {
        $wpdb->query( "INSERT IGNORE INTO {$new_table} (id, consent_id, categories, services, consent_version, created_at)
            SELECT id, consent_id, categories, services, consent_version, created_at FROM {$old_table}" );
        $wpdb->query( "DROP TABLE {$old_table}" );
    }

    foreach ( array( 'sk_consent_weekly_scan', 'diviskit_consent_weekly_scan' ) as $old_hook ) {
        if ( $ts = wp_next_scheduled( $old_hook ) ) {
            wp_clear_scheduled_hook( $old_hook );
            if ( ! wp_next_scheduled( 'skit_consent_weekly_scan' ) ) {
                wp_schedule_event( $ts, 'weekly', 'skit_consent_weekly_scan' );
            }
        }
    }

    delete_transient( 'sk_consent_activated' );
    delete_transient( 'diviskit_consent_activated' );
}

/**
 * Upgrade path: create the log table if the plugin was updated without
 * re-activation (e.g. files replaced via ZIP upload).
 */
function skit_consent_maybe_upgrade() {
    skit_consent_migrate_legacy();
    if ( get_option( 'skit_consent_db_version' ) !== SKIT_CONSENT_DB_VERSION ) {
        skit_consent_log_create_table();
    }
}
add_action( 'plugins_loaded', 'skit_consent_maybe_upgrade' );
