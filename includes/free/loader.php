<?php
/**
 * Skit Consent Free — loader for the direct-download build.
 *
 * Ships only in the zip from diviskit.com (bin/build-free.sh). It brings
 * dashboard updates through the store's free product, without a license.
 * The wordpress.org build excludes /includes/free via .distignore (own
 * updaters are not allowed there); the Pro build uses /includes/pro.
 *
 * class-diviskit-license-client.php is not checked in here: the build
 * copies it from /includes/pro, so the SDK exists only once in the repo.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-diviskit-license-client.php';

if ( ! function_exists( 'skit_consent_free_item' ) ) {
    /** vk_product slug of the free edition on the store. */
    function skit_consent_free_item() {
        return (string) apply_filters( 'skit_consent_free_item', 'skit-consent-free' );
    }
}

/**
 * Update checks of the free edition stay anonymous: neither the site URL
 * field of the SDK nor WordPress' default user agent (which contains the
 * site URL) is sent to the store.
 */
function skit_consent_free_anonymous_request( $args, $url ) {
    if ( 0 !== strpos( $url, trailingslashit( skit_consent_store_url() ) )
        || ! isset( $args['body'] ) || ! is_array( $args['body'] )
        || ( $args['body']['item'] ?? '' ) !== skit_consent_free_item() ) {
        return $args;
    }
    unset( $args['body']['site_url'] );
    $args['user-agent'] = 'Skit Consent/' . SKIT_CONSENT_VERSION;
    return $args;
}
add_filter( 'http_request_args', 'skit_consent_free_anonymous_request', 10, 2 );

Diviskit_License_Client::register( array(
    'item'         => skit_consent_free_item(),
    'api_url'      => skit_consent_store_url(),
    'version'      => SKIT_CONSENT_VERSION,
    'file'         => SKIT_CONSENT_PATH . 'skit-consent.php',
    'slug'         => 'skit-consent',
    'plugin_title' => 'Skit Consent',
    'purchase_url' => 'https://diviskit.com/skit-consent/',
    'free'         => true,
    'license_ui'   => 'none',
) );
