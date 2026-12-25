<?php
/**
 * Skit Consent — local website scanner.
 *
 * Crawls the site's own content and front-end output for external URLs,
 * matches their hosts against the service registry and reports:
 *  - known services that are used but not enabled,
 *  - unknown third-party hosts (candidates for a custom service).
 *
 * No SaaS, no external requests except fetching the site's own front page
 * — works on localhost, staging and behind HTTP auth.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Scan results option (separate from the main settings option — written
 * by the scanner, not by settings forms).
 */
function skit_consent_scan_results() {
    $scan = get_option( 'skit_consent_scan', array() );
    return is_array( $scan ) ? $scan : array();
}

/**
 * Extract external http(s) URLs that actually LOAD a resource — plain
 * hyperlinks and metadata URIs don't send visitor data on page load, so
 * only resource contexts count:
 *  - src/srcset/poster/data/action attributes of any tag,
 *  - href inside <link> tags (stylesheets, fonts, preconnects),
 *  - URL-bearing keys in block-JSON attrs (Divi embeds: "src", "url",
 *    "oembed", "video", "mp4", "webm") — JSON-escaped slashes are
 *    normalized back so path-sensitive patterns still match.
 */
function skit_consent_scan_extract_urls( $blob ) {
    $urls = array();

    preg_match_all( '~(?:src|srcset|poster|data|action)\s*=\s*["\'](https?://[^"\']+)~i', $blob, $m );
    $urls = array_merge( $urls, $m[1] );

    preg_match_all( '~<link\b[^>]*\bhref\s*=\s*["\'](https?://[^"\']+)~i', $blob, $m );
    $urls = array_merge( $urls, $m[1] );

    preg_match_all( '~"(?:src|url|video|oembed|mp4|webm|source|poster)"\s*:\s*"(https?:\\\\?/\\\\?/[^"]+)"~i', $blob, $m );
    foreach ( $m[1] as $raw ) {
        $urls[] = str_replace( '\\/', '/', $raw );
    }

    $out = array();
    foreach ( $urls as $url ) {
        $url = rtrim( $url, '.,;]' );
        if ( false !== filter_var( $url, FILTER_VALIDATE_URL ) ) {
            $out[] = $url;
        }
    }
    return array_values( array_unique( $out ) );
}

/**
 * Hosts that never constitute a consent-relevant resource load even if
 * they appear in a resource context (metadata namespaces, REST discovery).
 */
function skit_consent_scan_ignored_hosts() {
    return apply_filters( 'skit_consent_scan_ignored_hosts', array(
        'schema.org',
        'www.schema.org',
        'www.w3.org',
        'api.w.org',
        'purl.org',
        'gmpg.org',
        'fonts.gstatic.com', // font binaries — the consent-relevant part is the googleapis stylesheet
    ) );
}

/**
 * Own hosts (site domain + www variant + localhost family) are not
 * third-party services.
 */
function skit_consent_scan_is_own_host( $host ) {
    $own = wp_parse_url( home_url(), PHP_URL_HOST );
    $host = strtolower( $host );
    $own  = strtolower( (string) $own );
    if ( $host === $own || $host === 'www.' . $own || 'www.' . $host === $own ) {
        return true;
    }
    return in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true );
}

/**
 * Inline tracking snippets: src-less <script> bodies matching a service's
 * 'inline' signature (e.g. Matomo's _paq loader, which builds the
 * matomo.js URL in JS and thus never shows up as a src attribute).
 * Returns a list of array( host, service_id ); the host is the first
 * absolute/protocol-relative URL host in the snippet, else the own host
 * (relative tracker path). Works on rendered HTML and on Divi's
 * JSON-escaped block content (code modules).
 */
function skit_consent_scan_inline_hits( $blob ) {
    $sigs = array();
    foreach ( skit_consent_get_services() as $id => $svc ) {
        if ( ! empty( $svc['inline'] ) ) {
            $sigs[ $id ] = $svc['inline'];
        }
    }
    if ( ! $sigs ) {
        return array();
    }
    $blob = str_replace(
        array( '\\u003c', '\\u003e', '\\u0022', '\\u0027', '\\/', '\\"' ),
        array( '<', '>', '"', "'", '/', '"' ),
        $blob
    );
    if ( ! preg_match_all( '#<script\b([^>]*)>(.*?)</script>#is', $blob, $m, PREG_SET_ORDER ) ) {
        return array();
    }
    $own  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
    $hits = array();
    foreach ( $m as $tag ) {
        // src scripts are matched by URL; the plugin's own GTM/GA4 loader is no finding.
        if ( preg_match( '~\bsrc\s*=|\bdata-dkc-own\b~i', $tag[1] ) ) {
            continue;
        }
        // Only classic JS — skip JSON-LD, templates, modules.
        if ( preg_match( '~\btype\s*=\s*["\']?([^"\'\s>]+)~i', $tag[1], $tm )
            && ! in_array( strtolower( $tm[1] ), array( 'text/javascript', 'application/javascript' ), true ) ) {
            continue;
        }
        foreach ( $sigs as $id => $sig ) {
            if ( ! @preg_match( '~' . $sig . '~i', $tag[2] ) ) {
                continue;
            }
            $host = skit_consent_inline_host( $tag[2] );
            if ( '' === $host ) {
                $host = $own;
            }
            // Same snippet, different operator (self-hosted vs. cloud):
            // prefer the service whose host pattern claims the tracker host.
            $by_host = skit_consent_scan_match_url( 'https://' . $host . '/' );
            if ( $by_host ) {
                $id = $by_host;
            }
            $hits[ $host . '|' . $id ] = array( $host, $id );
            break;
        }
    }
    return array_values( $hits );
}

/**
 * Collect candidate URLs per source label:
 *  - post_content of every published post in public post types + Divi
 *    Theme Builder layouts (et_pb_layout). Divi 5 stores module attrs —
 *    including embed URLs in video/map/code modules — as block JSON in
 *    post_content, so the regex catches them without rendering.
 *  - the rendered front page, fetched with ?dkc_noblock=1 so plugin- and
 *    theme-injected head/footer scripts are also seen.
 */
function skit_consent_scan_collect( &$inline = null ) {
    $sources = array();
    $inline  = array(); // label => list of array( host, service_id )

    $post_types = get_post_types( array( 'public' => true ), 'names' );
    $post_types[] = 'et_pb_layout'; // Divi Theme Builder — not public, still rendered.
    $post_types   = array_values( array_unique( $post_types ) );

    $q = new WP_Query( array(
        'post_type'              => $post_types,
        'post_status'            => 'publish',
        'posts_per_page'         => 250,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ) );

    foreach ( $q->posts as $post_id ) {
        $content = get_post_field( 'post_content', $post_id );
        if ( '' === $content ) {
            continue;
        }
        $label = get_the_title( $post_id ) . ' (#' . $post_id . ')';
        $urls  = skit_consent_scan_extract_urls( $content );
        if ( $urls ) {
            $sources[ $label ] = $urls;
        }
        $hits = array_merge( skit_consent_scan_inline_hits( $content ), skit_consent_scan_divi_maps( $content ) );
        if ( $hits ) {
            $inline[ $label ] = $hits;
        }
    }

    $resp = wp_remote_get( add_query_arg( 'dkc_noblock', '1', home_url( '/' ) ), array(
        'timeout'     => 15,
        'redirection' => 3,
        'sslverify'   => false, // own site — local/staging certs may be self-signed.
        'user-agent'  => 'Diviskit-Consent-Scanner/' . SKIT_CONSENT_VERSION,
    ) );
    if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
        $body  = (string) wp_remote_retrieve_body( $resp );
        $label = __( 'Front end (home page)', 'skit-consent' );
        $urls  = skit_consent_scan_extract_urls( $body );
        if ( $urls ) {
            $sources[ $label ] = $urls;
        }
        $hits = skit_consent_scan_inline_hits( $body );
        if ( $hits ) {
            $inline[ $label ] = $hits;
        }
    }

    return $sources;
}

/**
 * Divi map modules store no URL in the content, so detect the module
 * itself (Divi 5 block or Divi 4 shortcode). Same shape as inline hits.
 */
function skit_consent_scan_divi_maps( $content ) {
    return preg_match( '~<!-- wp:divi/(?:fullwidth-)?map\s|\[et_pb_(?:fullwidth_)?map\s~', $content )
        ? array( array( 'maps.googleapis.com', 'google_maps' ) )
        : array();
}

/**
 * Match a URL against ALL known services (enabled or not) for the given
 * tag type. Returns the service id or null.
 */
function skit_consent_scan_match_url( $url ) {
    $key = skit_consent_url_key( $url );
    if ( '' === $key ) {
        return null;
    }
    foreach ( skit_consent_get_services() as $id => $svc ) {
        if ( @preg_match( '~' . $svc['pattern'] . '~i', $key ) ) {
            return $id;
        }
    }
    return null;
}

/**
 * Run the scan and persist results:
 *   option skit_consent_scan = [
 *     'time'  => unix ts,
 *     'hosts' => host => [ 'service' => id|null, 'count' => n, 'sources' => [..] ],
 *   ]
 */
function skit_consent_run_scan() {
    $hosts    = array();
    $ignored  = skit_consent_scan_ignored_hosts();
    $services = skit_consent_get_services();

    $inline = array();
    foreach ( skit_consent_scan_collect( $inline ) as $label => $urls ) {
        foreach ( $urls as $url ) {
            $host = wp_parse_url( $url, PHP_URL_HOST );
            if ( ! $host || skit_consent_scan_is_own_host( $host ) ) {
                continue;
            }
            $host = strtolower( $host );
            if ( in_array( $host, $ignored, true ) ) {
                continue;
            }
            $host = strtolower( $host );
            if ( ! isset( $hosts[ $host ] ) ) {
                $hosts[ $host ] = array(
                    'service' => skit_consent_scan_match_url( $url ),
                    'count'   => 0,
                    'sources' => array(),
                );
            }
            $hosts[ $host ]['count']++;
            if ( ! in_array( $label, $hosts[ $host ]['sources'], true ) ) {
                $hosts[ $host ]['sources'][] = $label;
            }
        }
    }

    // Inline snippets are identified by signature, not host — so they
    // count even on the own host (self-hosted Matomo under /matomo/) and
    // pin the service on hosts the URL patterns didn't resolve.
    foreach ( $inline as $label => $hits ) {
        foreach ( $hits as $hit ) {
            list( $host, $sid ) = $hit;
            if ( '' === $host || in_array( $host, $ignored, true ) ) {
                continue;
            }
            if ( ! isset( $hosts[ $host ] ) ) {
                $hosts[ $host ] = array( 'service' => null, 'count' => 0, 'sources' => array() );
            }
            if ( empty( $hosts[ $host ]['service'] ) ) {
                $hosts[ $host ]['service'] = $sid;
            }
            $hosts[ $host ]['count']++;
            if ( ! in_array( $label, $hosts[ $host ]['sources'], true ) ) {
                $hosts[ $host ]['sources'][] = $label;
            }
        }
    }

    // Sort: known-but-disabled first, then unknown, then enabled; hosts
    // alphabetically within each group.
    uksort( $hosts, function ( $ha, $hb ) use ( $hosts, $services ) {
        $rank = function ( $h ) use ( $hosts, $services ) {
            $sid = $hosts[ $h ]['service'];
            if ( $sid && ( ! empty( $services[ $sid ]['enabled'] ) || ! empty( $services[ $sid ]['exempt'] ) ) ) return 2;
            return $sid ? 0 : 1;
        };
        return ( $rank( $ha ) <=> $rank( $hb ) ) ?: strcmp( $ha, $hb );
    } );

    update_option( 'skit_consent_scan', array(
        'time'  => time(),
        'hosts' => $hosts,
    ), false );

    return $hosts;
}

/**
 * Hosts grouped for the admin UI.
 */
function skit_consent_scan_group( $hosts ) {
    $services  = skit_consent_get_services();
    $suggested = array(); // known service, not enabled
    $unknown   = array();
    $enabled   = array();
    foreach ( $hosts as $host => $h ) {
        $sid = $h['service'];
        if ( ! $sid ) {
            // The stored scan may predate a service added afterwards —
            // re-match on the bare host so the grouping is never stale.
            $sid = skit_consent_scan_match_url( 'https://' . $host . '/' );
        }
        // Consent-gated and consent-exempt services both count as handled.
        if ( $sid && ! empty( $services[ $sid ] ) && ( ! empty( $services[ $sid ]['enabled'] ) || ! empty( $services[ $sid ]['exempt'] ) ) ) {
            $h['service'] = $sid;
            $enabled[ $host ] = $h;
        } elseif ( $sid ) {
            $h['service'] = $sid;
            $suggested[ $host ] = $h;
        } else {
            $unknown[ $host ] = $h;
        }
    }
    return array( 'suggested' => $suggested, 'unknown' => $unknown, 'enabled' => $enabled );
}

/* ==========================================================================
   ADMIN ACTIONS + WEEKLY CRON
   ========================================================================== */

function skit_consent_scan_redirect( $extra = '' ) {
    wp_safe_redirect( admin_url( 'admin.php?page=skit_consent_settings&tab=services' . $extra ) );
    exit;
}

function skit_consent_action_scan() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Forbidden', 403 );
    }
    check_admin_referer( 'skit_consent_scan' );
    skit_consent_run_scan();
    skit_consent_scan_redirect( '&scanned=1' );
}
add_action( 'admin_post_skit_consent_scan', 'skit_consent_action_scan' );

/**
 * Apply scan suggestions: enable the checked services (checkboxes named
 * enable[] with service ids).
 */
function skit_consent_action_apply_scan() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Forbidden', 403 );
    }
    check_admin_referer( 'skit_consent_apply_scan' );

    $opts     = skit_consent_get_options();
    $services = skit_consent_get_services();
    $enable   = isset( $_POST['enable'] ) && is_array( $_POST['enable'] )
        ? array_map( 'sanitize_key', wp_unslash( $_POST['enable'] ) )
        : array();

    $applied = 0;
    foreach ( $enable as $sid ) {
        if ( ! isset( $services[ $sid ] ) ) {
            continue;
        }
        $opts['services'][ $sid ] = array(
            'enabled'  => 1,
            'category' => $services[ $sid ]['category'],
        );
        $applied++;
    }
    if ( $applied ) {
        update_option( SKIT_CONSENT_OPTION_NAME, $opts );
    }
    skit_consent_scan_redirect( '&applied=' . $applied );
}
add_action( 'admin_post_skit_consent_apply_scan', 'skit_consent_action_apply_scan' );

/**
 * Adopt unknown scan hosts as custom services: one checked host = one new
 * service with the exact host as pattern, enabled immediately. The admin
 * can refine label/category/metadata in the services table afterwards.
 */
function skit_consent_action_adopt_hosts() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Forbidden', 403 );
    }
    check_admin_referer( 'skit_consent_adopt_hosts' );

    $opts  = skit_consent_get_options();
    $scan  = skit_consent_scan_results();
    $found = isset( $scan['hosts'] ) && is_array( $scan['hosts'] ) ? $scan['hosts'] : array();
    $cats  = skit_consent_categories();

    $category = isset( $_POST['category'] ) ? sanitize_key( $_POST['category'] ) : 'functional';
    if ( ! in_array( $category, $cats, true ) || 'necessary' === $category ) {
        $category = 'functional';
    }
    $hosts = isset( $_POST['hosts'] ) && is_array( $_POST['hosts'] )
        ? array_map( 'sanitize_text_field', wp_unslash( $_POST['hosts'] ) )
        : array();

    $custom   = isset( $opts['custom_services'] ) && is_array( $opts['custom_services'] ) ? $opts['custom_services'] : array();
    $taken    = array_keys( skit_consent_get_services() );
    $adopted  = array(); // host => new service id — stamped back into the stored scan.

    foreach ( $hosts as $host ) {
        $host = strtolower( trim( $host ) );
        // Only adopt hosts the scan actually reported as unmatched —
        // anything else is either invented input or already resolved.
        if ( ! isset( $found[ $host ] ) || ! empty( $found[ $host ]['service'] ) ) {
            continue;
        }
        $new = skit_consent_sanitize_new_service( array(
            'label'    => preg_replace( '/^www\./', '', $host ),
            'pattern'  => '(' . preg_quote( $host, '~' ) . ')',
            'types'    => array( 'script', 'iframe', 'link' ),
            'category' => $category,
        ), $taken );
        if ( ! $new ) {
            continue;
        }
        $custom[ $new['id'] ]   = $new['service'];
        $opts['services'][ $new['id'] ] = array( 'enabled' => 1, 'category' => $category );
        $taken[]  = $new['id'];
        $adopted[ $host ] = $new['id'];
    }

    if ( $adopted ) {
        $opts['custom_services'] = $custom;
        update_option( SKIT_CONSENT_OPTION_NAME, $opts );
        foreach ( $adopted as $host => $sid ) {
            $scan['hosts'][ $host ]['service'] = $sid;
        }
        update_option( 'skit_consent_scan', $scan, false );
    }
    skit_consent_scan_redirect( '&adopted=' . count( $adopted ) );
}
add_action( 'admin_post_skit_consent_adopt_hosts', 'skit_consent_action_adopt_hosts' );

/**
 * Delete a custom service (and any saved enabled/category override).
 */
function skit_consent_action_delete_service() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Forbidden', 403 );
    }
    $sid = isset( $_GET['service'] ) ? sanitize_key( $_GET['service'] ) : '';
    check_admin_referer( 'skit_consent_delete_service_' . $sid );

    $opts = skit_consent_get_options();
    unset( $opts['custom_services'][ $sid ], $opts['services'][ $sid ] );
    update_option( SKIT_CONSENT_OPTION_NAME, $opts );
    skit_consent_scan_redirect( '&deleted=1' );
}
add_action( 'admin_post_skit_consent_delete_service', 'skit_consent_action_delete_service' );

/**
 * First-run granulation: enable exactly the services the initial scan
 * detected. Registry services ship with `default => 0`, so a fresh
 * install blocks nothing until this single event (or a manual scan +
 * apply) maps real usage — the banner stays granular instead of listing
 * ten services the site never loads. Skipped entirely once the admin
 * saved service states (`services` option non-empty).
 */
function skit_consent_initial_granulation() {
    if ( get_option( 'skit_consent_initial_scan_done' ) ) {
        return;
    }
    update_option( 'skit_consent_initial_scan_done', 1, false );

    $opts = skit_consent_get_options();
    if ( ! empty( $opts['services'] ) ) {
        return;
    }

    $services = skit_consent_get_services();
    $found    = array();
    foreach ( skit_consent_run_scan() as $h ) {
        $sid = is_array( $h ) && ! empty( $h['service'] ) ? $h['service'] : null;
        if ( $sid && isset( $services[ $sid ] ) ) {
            $found[ $sid ] = true;
        }
    }
    foreach ( array_keys( $found ) as $sid ) {
        $opts['services'][ $sid ] = array( 'enabled' => 1, 'category' => $services[ $sid ]['category'] );
    }
    if ( $found ) {
        update_option( SKIT_CONSENT_OPTION_NAME, $opts );
    }
}
add_action( 'skit_consent_initial_scan', 'skit_consent_initial_granulation' );

/**
 * Schedule the granulation pass once per install — covers activation and
 * the upgrade path that switched to granular defaults.
 */
function skit_consent_schedule_initial_scan() {
    if ( get_option( 'skit_consent_initial_scan_done' ) || wp_next_scheduled( 'skit_consent_initial_scan' ) ) {
        return;
    }
    wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'skit_consent_initial_scan' );
}
add_action( 'init', 'skit_consent_schedule_initial_scan' );

/**
 * The scheduled weekly scan is a Pro feature (includes/pro/scan-automation.php).
 * When a store build is replaced by the free (wp.org) build, a previously
 * scheduled event would linger as a dead hook — drop it here. Pro installs
 * skip the cleanup because their scheduler function exists by init time.
 */
function skit_consent_clear_stale_scan_cron() {
    if ( ! function_exists( 'skit_consent_pro_schedule_scan' ) && wp_next_scheduled( 'skit_consent_weekly_scan' ) ) {
        wp_clear_scheduled_hook( 'skit_consent_weekly_scan' );
    }
}
add_action( 'init', 'skit_consent_clear_stale_scan_cron' );
