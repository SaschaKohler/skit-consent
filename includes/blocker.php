<?php
/**
 * Skit Consent — content blocker.
 *
 * Rewrites third-party <script> and <iframe> tags in the rendered HTML into
 * inert markup before the page leaves the server. consent.js re-activates
 * them once the visitor has consented to the matching category, so the
 * blocked output is safe to serve from full-page caches.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Start the output buffer on front-end page loads only.
 */
function skit_consent_blocker_start() {
    $opts = skit_consent_get_options();
    if ( empty( $opts['blocker_enabled'] ) || ! skit_consent_active_services() ) {
        return;
    }
    if ( is_admin() || wp_doing_ajax() || is_feed() || is_robots() || is_trackback()
        || is_customize_preview() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
        return;
    }
    // Divi builder / preview contexts — never touch builder markup.
    if ( isset( $_GET['et_fb'] ) || isset( $_GET['et_bfb'] ) || isset( $_GET['et_pb_preview'] ) ) {
        return;
    }
    // Debug escape hatch: ?dkc_noblock=1
    if ( isset( $_GET['dkc_noblock'] ) ) {
        return;
    }
    ob_start( 'skit_consent_buffer_rewrite' );
}
add_action( 'template_redirect', 'skit_consent_blocker_start', 0 );

/**
 * Strip scheme/query so host patterns match reliably.
 */
function skit_consent_url_key( $url ) {
    $url = preg_replace( '~^https?://~i', '', trim( $url ) );
    $url = preg_replace( '~^//~', '', $url );
    $url = strtok( $url, '?' );
    $url = strtok( $url, '#' );
    return $url;
}

/**
 * Find the first enabled service whose pattern matches the URL for the
 * given tag type ('script'|'iframe'). Returns array(service_id, service).
 */
function skit_consent_match_service( $url, $type ) {
    $key = skit_consent_url_key( $url );
    if ( '' === $key ) {
        return null;
    }
    foreach ( skit_consent_active_services() as $id => $svc ) {
        if ( ! in_array( $type, $svc['types'], true ) ) {
            continue;
        }
        if ( @preg_match( '~' . $svc['pattern'] . '~i', $key ) ) {
            return array( $id, $svc );
        }
    }
    return null;
}

/**
 * Parse a tag's attribute string into name => value.
 */
function skit_consent_parse_attrs( $attr_string ) {
    $attrs = wp_kses_hair( $attr_string, wp_allowed_protocols() );
    $out   = array();
    foreach ( $attrs as $name => $a ) {
        $out[ strtolower( $name ) ] = $a['value'];
    }
    return $out;
}

/**
 * Rebuild an attribute string, skipping given names.
 */
function skit_consent_attrs_to_string( $attrs, $skip = array() ) {
    $out = '';
    foreach ( $attrs as $name => $value ) {
        if ( in_array( $name, $skip, true ) ) {
            continue;
        }
        $out .= ' ' . $name . '="' . esc_attr( $value ) . '"';
    }
    return $out;
}

/**
 * Tracker host named in an inline snippet: first absolute or
 * protocol-relative URL (JSON-escaped slashes allowed), lowercased.
 */
function skit_consent_inline_host( $body ) {
    $body = str_replace( '\\/', '/', $body );
    return preg_match( '~(?:https?:)?//([a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,})~i', $body, $m )
        ? strtolower( $m[1] )
        : '';
}

/**
 * Enabled service an inline snippet belongs to. A snippet counts only if
 * some known service's 'inline' signature matches (enabled or not). The
 * tracker host then decides between services sharing one snippet format
 * (self-hosted vs. cloud Matomo); without a host match the first enabled
 * service with a matching signature wins. Returns array(id, service)|null.
 */
function skit_consent_match_inline_service( $body ) {
    $body = str_replace( '\\/', '/', $body ); // JSON-escaped URLs
    if ( '' === trim( $body ) ) {
        return null;
    }
    $sig_ids = array();
    foreach ( skit_consent_get_services() as $id => $svc ) {
        if ( ! empty( $svc['inline'] ) && @preg_match( '~' . $svc['inline'] . '~i', $body ) ) {
            $sig_ids[] = $id;
        }
    }
    if ( ! $sig_ids ) {
        return null;
    }
    $host = skit_consent_inline_host( $body );
    if ( '' !== $host ) {
        $by_host = skit_consent_match_service( 'https://' . $host . '/', 'script' );
        if ( $by_host ) {
            return $by_host;
        }
    }
    $active = skit_consent_active_services();
    foreach ( $sig_ids as $id ) {
        if ( isset( $active[ $id ] ) && in_array( 'script', $active[ $id ]['types'], true ) ) {
            return array( $id, $active[ $id ] );
        }
    }
    return null;
}

/**
 * Gate an inline tracking snippet (e.g. Matomo's _paq loader): keep the
 * body, switch it to type="text/plain" — consent.js re-runs the text of
 * src-less blocked scripts on consent. Non-classic types (JSON-LD, modules,
 * importmaps) are never touched.
 */
function skit_consent_rewrite_inline_script( $tag, $attrs, $body ) {
    $type = isset( $attrs['type'] ) ? strtolower( trim( $attrs['type'] ) ) : '';
    if ( '' !== $type && ! in_array( $type, array( 'text/javascript', 'application/javascript' ), true ) ) {
        return $tag;
    }
    // The plugin's own GTM/GA4 loader (ID fields) runs in Consent Mode
    // "advanced" by design — see skit_consent_output_gtm_head().
    if ( isset( $attrs['data-dkc-own'] ) ) {
        return $tag;
    }
    $match = skit_consent_match_inline_service( $body );
    if ( ! $match ) {
        return $tag;
    }
    list( $id, $svc ) = $match;
    $rest = skit_consent_attrs_to_string( $attrs, array( 'type' ) );
    return '<script type="text/plain"'
        . ' data-dkc-category="' . esc_attr( $svc['category'] ) . '"'
        . ' data-dkc-service="' . esc_attr( $id ) . '"' . $rest . '>' . $body . '</script>';
}

/**
 * Rewrite matching <script src> tags to inert type="text/plain" markers.
 */
function skit_consent_rewrite_scripts( $html ) {
    return preg_replace_callback(
        '#<script\b([^>]*)>(.*?)</script>#is',
        function ( $m ) {
            $attrs = skit_consent_parse_attrs( $m[1] );
            // Already gated manually — leave untouched.
            if ( isset( $attrs['type'] ) && 'text/plain' === strtolower( $attrs['type'] ) ) {
                return $m[0];
            }
            if ( empty( $attrs['src'] ) ) {
                return skit_consent_rewrite_inline_script( $m[0], $attrs, $m[2] );
            }
            $match = skit_consent_match_service( $attrs['src'], 'script' );
            if ( ! $match ) {
                return $m[0];
            }
            list( $id, $svc ) = $match;
            $rest = skit_consent_attrs_to_string( $attrs, array( 'src', 'type' ) );
            // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- rewrites a tag that is already on the page.
            return '<script type="text/plain" data-dkc-src="' . esc_url( $attrs['src'] ) . '"'
                . ' data-dkc-category="' . esc_attr( $svc['category'] ) . '"'
                . ' data-dkc-service="' . esc_attr( $id ) . '"' . $rest . '></script>';
        },
        $html
    );
}

/**
 * Drop tracking pixels (<noscript><img>, e.g. facebook.com/tr) of enabled
 * services. Visitors without JavaScript cannot consent, and with
 * JavaScript the browser never loads them, so nothing has to be restored.
 */
function skit_consent_rewrite_noscript_pixels( $html ) {
    return preg_replace_callback(
        '#<noscript\b[^>]*>.*?</noscript>#is',
        function ( $m ) {
            return preg_replace_callback(
                '#<img\b([^>]*)>#i',
                function ( $img ) {
                    $attrs = skit_consent_parse_attrs( $img[1] );
                    return ! empty( $attrs['src'] ) && skit_consent_match_service( $attrs['src'], 'script' ) ? '' : $img[0];
                },
                $m[0]
            );
        },
        $html
    );
}

/**
 * Visible placeholder box with the "load content" buttons. $extra is an
 * already escaped attribute string.
 */
function skit_consent_placeholder( $id, $svc, $class, $extra ) {
    $note = sprintf(
        /* translators: %s: service name, e.g. YouTube */
        __( 'This content is loaded from %s. Loading it transfers data to the provider.', 'skit-consent' ),
        $svc['label']
    );

    return '<div class="' . esc_attr( $class ) . '" data-dkc-embed'
        . ' data-dkc-category="' . esc_attr( $svc['category'] ) . '"'
        . ' data-dkc-service="' . esc_attr( $id ) . '"' . $extra . '>'
        . '<div class="dkc-embed-inner">'
        . '<p class="dkc-embed-service">' . esc_html( $svc['label'] ) . '</p>'
        . '<p class="dkc-embed-note">' . esc_html( $note ) . '</p>'
        . '<div class="dkc-embed-actions">'
        . '<button type="button" class="dkc-btn dkc-btn-secondary" data-dkc-embed="once">'
        . esc_html__( 'Load content', 'skit-consent' ) . '</button>'
        . '<button type="button" class="dkc-btn dkc-btn-primary" data-dkc-embed="always">'
        . sprintf(
            /* translators: %s: service name */
            esc_html__( 'Always allow %s', 'skit-consent' ),
            esc_html( $svc['label'] )
        ) . '</button>'
        . '</div></div></div>';
}

/**
 * Gate Divi's map modules. Divi loads the Maps API two ways: a <script>
 * tag for maps above the fold, and a URL in data-deferred-maps-script that
 * its map library injects on scroll — the script blocker never sees the
 * latter. Divi skips containers carrying data-map-initialized, so that
 * attribute is the lock; consent.js removes the placeholder and
 * initializes the map with Divi's own function.
 */
function skit_consent_rewrite_divi_maps( $html ) {
    if ( false === strpos( $html, 'et_pb_map_container' ) ) {
        return $html;
    }
    $match = skit_consent_match_service( 'https://maps.googleapis.com/maps/api/js', 'script' );
    if ( ! $match ) {
        return $html;
    }
    list( $id, $svc ) = $match;
    $box = skit_consent_placeholder( $id, $svc, 'dkc-embed dkc-embed-map', ' data-dkc-map' );
    return preg_replace_callback(
        '#<div\b([^>]*\sclass=(["\'])(?:(?!\2)[^>])*\bet_pb_map_container\b[^>]*)>#i',
        function ( $m ) use ( $box ) {
            $attrs = preg_replace( '#\sdata-deferred-maps-script=#i', ' data-dkc-maps-src=', $m[1] );
            return '<div' . $attrs . ' data-map-initialized="dkc">' . $box;
        },
        $html
    );
}

/**
 * Rewrite matching <iframe> tags to placeholder boxes. The original
 * whitelisted attributes travel as JSON in data-dkc-attrs so consent.js can
 * rebuild the iframe verbatim on consent.
 */
function skit_consent_rewrite_iframes( $html ) {
    return preg_replace_callback(
        '#<iframe\b([^>]*)(?:/>|>(.*?)</iframe>)#is',
        function ( $m ) {
            $attrs = skit_consent_parse_attrs( $m[1] );
            if ( empty( $attrs['src'] ) ) {
                return $m[0];
            }
            $match = skit_consent_match_service( $attrs['src'], 'iframe' );
            if ( ! $match ) {
                return $m[0];
            }
            list( $id, $svc ) = $match;

            $keep  = array( 'src', 'width', 'height', 'allow', 'allowfullscreen', 'frameborder',
                'loading', 'referrerpolicy', 'title', 'class', 'id', 'style' );
            $embed = array_intersect_key( $attrs, array_flip( $keep ) );

            // Sizing: keep explicit width/height, fall back to a video ratio.
            $w = isset( $attrs['width'] )  && preg_match( '/^\d+$/', $attrs['width'] )  ? (int) $attrs['width']  : 0;
            $h = isset( $attrs['height'] ) && preg_match( '/^\d+$/', $attrs['height'] ) ? (int) $attrs['height'] : 0;

            // Invisible iframes (tracking pixels, GTM noscript) get an
            // inert hidden marker instead of a visible placeholder box —
            // consent.js restores the iframe verbatim on consent.
            $invisible = ( $w === 0 && $h === 0 && isset( $attrs['width'], $attrs['height'] ) )
                || ( isset( $attrs['style'] ) && preg_match( '/display\s*:\s*none|visibility\s*:\s*hidden/i', $attrs['style'] ) );
            if ( $invisible ) {
                return '<div data-dkc-embed'
                    . ' data-dkc-category="' . esc_attr( $svc['category'] ) . '"'
                    . ' data-dkc-service="' . esc_attr( $id ) . '"'
                    . ' data-dkc-attrs="' . esc_attr( wp_json_encode( $embed ) ) . '"'
                    . ' hidden></div>';
            }

            $size = 'width:100%;';
            if ( $w && $h ) {
                $size .= 'max-width:' . $w . 'px;aspect-ratio:' . $w . '/' . $h . ';';
            } else {
                $size .= 'min-height:220px;';
            }

            return skit_consent_placeholder(
                $id,
                $svc,
                'dkc-embed',
                ' data-dkc-attrs="' . esc_attr( wp_json_encode( $embed ) ) . '" style="' . esc_attr( $size ) . '"'
            );
        },
        $html
    );
}

/**
 * Rewrite matching <link> tags (external stylesheets, e.g. Google Fonts)
 * by moving the href into a data attribute — an href-less link loads
 * nothing until consent.js restores it.
 */
function skit_consent_rewrite_links( $html ) {
    return preg_replace_callback(
        '#<link\b([^>]*?)/?\s*>#is',
        function ( $m ) {
            $attrs = skit_consent_parse_attrs( $m[1] );
            if ( empty( $attrs['href'] ) ) {
                return $m[0];
            }
            $match = skit_consent_match_service( $attrs['href'], 'link' );
            if ( ! $match ) {
                return $m[0];
            }
            list( $id, $svc ) = $match;
            $rest = skit_consent_attrs_to_string( $attrs, array( 'href', '/' ) );
            return '<link data-dkc-href="' . esc_url( $attrs['href'] ) . '"'
                . ' data-dkc-category="' . esc_attr( $svc['category'] ) . '"'
                . ' data-dkc-service="' . esc_attr( $id ) . '"' . $rest . '>';
        },
        $html
    );
}

/**
 * Output buffer callback.
 */
function skit_consent_buffer_rewrite( $html ) {
    if ( ! is_string( $html ) || '' === $html || false === stripos( $html, '<' ) ) {
        return $html;
    }
    $out = skit_consent_rewrite_scripts( $html );
    $out = skit_consent_rewrite_noscript_pixels( $out );
    $out = skit_consent_rewrite_iframes( $out );
    $out = skit_consent_rewrite_divi_maps( $out );
    $out = skit_consent_rewrite_links( $out );
    return is_string( $out ) ? $out : $html;
}
