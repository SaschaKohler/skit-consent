<?php
/**
 * Skit Consent — options, defaults, service registry, sanitization.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function skit_consent_templates() {
    return array( 'bar', 'card', 'modal', 'corner' );
}

function skit_consent_categories() {
    return array( 'necessary', 'functional', 'analytics', 'marketing' );
}

/**
 * Registry of known third-party services the blocker can intercept.
 * Filterable via 'skit_consent_services' — plugins/themes may add own entries.
 *
 * Each service: label, default category, host pattern (regex without
 * delimiters, matched against the URL host+path), which tag types it
 * applies to ('iframe', 'script'), optionally an 'inline' regex matched
 * against the body of src-less <script> tags (tracking snippets that
 * inject their loader themselves), a hint shown in admin, and legal
 * metadata (provider, privacy policy URL, purpose, cookies) used for
 * the banner detail view and the [skit_consent_services] declaration.
 */
function skit_consent_service_registry() {
    $services = array(
        'youtube' => array(
            'label'    => 'YouTube',
            'category' => 'functional',
            'pattern'  => '(youtube\.com|youtube-nocookie\.com|youtu\.be)',
            'types'    => array( 'iframe' ),
            'default'  => 0,
            'hint'     => __( 'Video embeds (iframe)', 'skit-consent' ),
            'provider'   => __( 'Google Ireland Ltd., Gordon House, Barrow Street, Dublin 4, Ireland', 'skit-consent' ),
            'policy_url' => 'https://policies.google.com/privacy',
            'purpose'    => __( 'Playback of videos hosted on YouTube.', 'skit-consent' ),
            'cookies'    => array(
                array( 'name' => 'YSC',                'expiry' => __( 'Session', 'skit-consent' ),   'purpose' => __( 'Playback statistics', 'skit-consent' ) ),
                array( 'name' => 'VISITOR_INFO1_LIVE', 'expiry' => __( '~6 months', 'skit-consent' ), 'purpose' => __( 'Bandwidth measurement', 'skit-consent' ) ),
                array( 'name' => 'CONSENT',            'expiry' => __( '~2 years', 'skit-consent' ),  'purpose' => __( 'Google consent status', 'skit-consent' ) ),
            ),
        ),
        'vimeo' => array(
            'label'    => 'Vimeo',
            'category' => 'functional',
            'pattern'  => '(player\.vimeo\.com|vimeo\.com)',
            'types'    => array( 'iframe' ),
            'default'  => 0,
            'hint'     => __( 'Video embeds (iframe)', 'skit-consent' ),
            'provider'   => 'Vimeo Inc., 555 West 18th Street, New York, NY 10011, USA',
            'policy_url' => 'https://vimeo.com/privacy',
            'purpose'    => __( 'Playback of videos hosted on Vimeo.', 'skit-consent' ),
            'cookies'    => array(
                array( 'name' => 'vuid', 'expiry' => __( '~2 years', 'skit-consent' ), 'purpose' => __( 'Player usage statistics', 'skit-consent' ) ),
            ),
        ),
        'google_maps' => array(
            'label'    => 'Google Maps',
            'category' => 'functional',
            'pattern'  => '(google\.[a-z.]+/maps|maps\.google\.[a-z.]+|maps\.googleapis\.com)',
            'types'    => array( 'script', 'iframe', 'link' ),
            'default'  => 0,
            'hint'     => __( 'Maps: iframe, Maps API and Divi map module', 'skit-consent' ),
            'provider'   => __( 'Google Ireland Ltd., Gordon House, Barrow Street, Dublin 4, Ireland', 'skit-consent' ),
            'policy_url' => 'https://policies.google.com/privacy',
            'purpose'    => __( 'Display of interactive maps and location information.', 'skit-consent' ),
            'cookies'    => array(
                array( 'name' => 'NID', 'expiry' => __( '~6 months', 'skit-consent' ), 'purpose' => __( 'Google preferences & personalization', 'skit-consent' ) ),
            ),
        ),
        'openstreetmap' => array(
            'label'    => 'OpenStreetMap',
            'category' => 'functional',
            'pattern'  => '(openstreetmap\.org)',
            'types'    => array( 'iframe' ),
            'default'  => 0,
            'hint'     => __( 'Map embeds (iframe)', 'skit-consent' ),
            'provider'   => 'OpenStreetMap Foundation, St John’s Innovation Centre, Cambridge, UK',
            'policy_url' => 'https://wiki.osmfoundation.org/wiki/Privacy_Policy',
            'purpose'    => __( 'Display of interactive maps (open-source map service).', 'skit-consent' ),
            'cookies'    => array(),
        ),
        'spotify' => array(
            'label'    => 'Spotify',
            'category' => 'functional',
            'pattern'  => '(open\.spotify\.com)',
            'types'    => array( 'iframe' ),
            'default'  => 0,
            'hint'     => __( 'Audio embeds (iframe)', 'skit-consent' ),
            'provider'   => __( 'Spotify AB, Regeringsgatan 19, 111 53 Stockholm, Sweden', 'skit-consent' ),
            'policy_url' => 'https://www.spotify.com/legal/privacy-policy/',
            'purpose'    => __( 'Playback of music and podcasts from Spotify.', 'skit-consent' ),
            'cookies'    => array(
                array( 'name' => 'sp_t', 'expiry' => __( '~1 year', 'skit-consent' ), 'purpose' => __( 'Player session', 'skit-consent' ) ),
            ),
        ),
        'soundcloud' => array(
            'label'    => 'SoundCloud',
            'category' => 'functional',
            'pattern'  => '(soundcloud\.com|w\.soundcloud\.com)',
            'types'    => array( 'iframe' ),
            'default'  => 0,
            'hint'     => __( 'Audio embeds (iframe)', 'skit-consent' ),
            'provider'   => __( 'SoundCloud Global Limited & Co. KG, Berlin, Germany', 'skit-consent' ),
            'policy_url' => 'https://soundcloud.com/pages/privacy',
            'purpose'    => __( 'Playback of audio content from SoundCloud.', 'skit-consent' ),
            'cookies'    => array(
                array( 'name' => 'sc_anonymous_id', 'expiry' => __( '~10 years', 'skit-consent' ), 'purpose' => __( 'Anonymous usage ID', 'skit-consent' ) ),
            ),
        ),
        'meta' => array(
            'label'    => 'Meta (Facebook / Instagram)',
            'category' => 'marketing',
            'pattern'  => '(connect\.facebook\.net|facebook\.com|instagram\.com|cdninstagram\.com)',
            // The Meta Pixel base code is an inline snippet that injects
            // fbevents.js; separate event snippets start with fbq( … ).
            // Scripts that merely call fbq() somewhere stay untouched.
            'inline'   => '(connect\.facebook\.net/[^"\'\s]*fbevents\.js|\bfbq\s*\(\s*["\']init["\']|^\s*fbq\s*\()',
            'types'    => array( 'script', 'iframe' ),
            'default'  => 0,
            'hint'     => __( 'Pixel, widgets and embedded posts', 'skit-consent' ),
            'provider'   => __( 'Meta Platforms Ireland Ltd., 4 Grand Canal Square, Dublin 2, Ireland', 'skit-consent' ),
            'policy_url' => 'https://www.facebook.com/privacy/policy/',
            'purpose'    => __( 'Social media embeds, pixel and conversion measurement.', 'skit-consent' ),
            'cookies'    => array(
                array( 'name' => '_fbp', 'expiry' => __( '~3 months', 'skit-consent' ), 'purpose' => __( 'Ad measurement (pixel)', 'skit-consent' ) ),
                array( 'name' => 'fr',   'expiry' => __( '~3 months', 'skit-consent' ), 'purpose' => __( 'Ad personalization', 'skit-consent' ) ),
            ),
        ),
        'x_twitter' => array(
            'label'    => 'X (Twitter)',
            'category' => 'marketing',
            'pattern'  => '(platform\.twitter\.com|syndication\.twitter\.com)',
            'types'    => array( 'script', 'iframe' ),
            'default'  => 0,
            'hint'     => __( 'Widgets and embedded posts', 'skit-consent' ),
            'provider'   => 'X Corp., 1355 Market Street, San Francisco, CA 94103, USA',
            'policy_url' => 'https://x.com/privacy',
            'purpose'    => __( 'Embedded posts and timeline widgets from X (Twitter).', 'skit-consent' ),
            'cookies'    => array(
                array( 'name' => 'guest_id',           'expiry' => __( '~2 years', 'skit-consent' ), 'purpose' => __( 'Guest ID', 'skit-consent' ) ),
                array( 'name' => 'personalization_id', 'expiry' => __( '~2 years', 'skit-consent' ), 'purpose' => __( 'Ad personalization', 'skit-consent' ) ),
            ),
        ),
        // Matomo Cloud first: its tracker files also match the generic
        // self-hosted pattern below, the first match wins.
        'matomo_cloud' => array(
            'label'    => 'Matomo Cloud',
            'category' => 'analytics',
            'pattern'  => '(\.matomo\.cloud(?:/|$))',
            // No own 'inline' signature: the generic Matomo snippet is
            // attributed to this service when its tracker host matches.
            'types'    => array( 'script' ),
            'default'  => 0,
            'hint'     => __( 'Matomo hosted by InnoCraft (*.matomo.cloud).', 'skit-consent' ),
            'provider'   => __( 'InnoCraft Ltd., 150 Willis St, Wellington, New Zealand', 'skit-consent' ),
            'policy_url' => 'https://matomo.org/privacy-policy/',
            'purpose'    => __( 'Audience measurement and website usage analysis.', 'skit-consent' ),
            'cookies'    => array(
                array( 'name' => '_pk_id.*',  'expiry' => __( '~13 months', 'skit-consent' ), 'purpose' => __( 'Visitor ID', 'skit-consent' ) ),
                array( 'name' => '_pk_ses.*', 'expiry' => __( '30 minutes', 'skit-consent' ), 'purpose' => __( 'Session state', 'skit-consent' ) ),
            ),
        ),
        'matomo' => array(
            'label'    => 'Matomo',
            'category' => 'analytics',
            // Self-hosted Matomo lives on an arbitrary (sub)domain, so match
            // the tracker file names instead of a host — plus Matomo Tag
            // Manager containers.
            'pattern'  => '(/(?:matomo|piwik)\.(?:js|php)$|/js/container_[a-z0-9]+(?:_preview)?\.js$)',
            // The standard tracking code is an INLINE snippet that injects
            // matomo.js itself — src matching alone never sees it. The
            // blocker gates inline scripts whose body matches this regex.
            'inline'   => '(\b_paq\s*\.push\s*\(|\b_mtm\s*\.push\s*\(|\b(?:Matomo|Piwik)\.getTracker\s*\()',
            'types'    => array( 'script' ),
            'default'  => 0,
            'hint'     => __( 'Self-hosted Matomo (any domain). Cookieless operation (disableCookies, IP truncation) may be permitted without consent. In that case use the status “Without consent”.', 'skit-consent' ),
            'provider'   => __( 'Operator of this website (self-hosted, not shared with third parties)', 'skit-consent' ),
            'policy_url' => '',
            'purpose'    => __( 'Audience measurement and website usage analysis.', 'skit-consent' ),
            'cookies'    => array(
                array( 'name' => '_pk_id.*',  'expiry' => __( '~13 months', 'skit-consent' ), 'purpose' => __( 'Visitor ID', 'skit-consent' ) ),
                array( 'name' => '_pk_ses.*', 'expiry' => __( '30 minutes', 'skit-consent' ), 'purpose' => __( 'Session state', 'skit-consent' ) ),
            ),
        ),
        'google_analytics' => array(
            'label'    => 'Google Analytics',
            'category' => 'analytics',
            // gtag/js is served from googletagmanager.com — keep this entry
            // BEFORE google_tagmanager so GA4-only embeds map to Analytics.
            'pattern'  => '(googletagmanager\.com/gtag|google-analytics\.com|ssl\.google-analytics\.com|analytics\.google\.com)',
            'types'    => array( 'script' ),
            'default'  => 0,
            'hint'     => __( 'GA4/gtag measurement', 'skit-consent' ),
            'provider'   => __( 'Google Ireland Ltd., Gordon House, Barrow Street, Dublin 4, Ireland', 'skit-consent' ),
            'policy_url' => 'https://policies.google.com/privacy',
            'purpose'    => __( 'Audience measurement and website usage analysis.', 'skit-consent' ),
            'cookies'    => array(
                array( 'name' => '_ga',   'expiry' => __( '~2 years', 'skit-consent' ), 'purpose' => __( 'Distinguishing visitors', 'skit-consent' ) ),
                array( 'name' => '_ga_*', 'expiry' => __( '~2 years', 'skit-consent' ), 'purpose' => __( 'Session state (per property)', 'skit-consent' ) ),
            ),
        ),
        'google_tagmanager' => array(
            'label'    => 'Google Tag Manager',
            'category' => 'marketing',
            'pattern'  => '(googletagmanager\.com)',
            // Standard container snippet (injects gtm.js itself).
            'inline'   => '(googletagmanager\.com/gtm\.js)',
            'types'    => array( 'script', 'iframe' ),
            'default'  => 0,
            'hint'     => __( 'Tag container that can load any script (analytics, ads, pixels). Adjust the category if needed.', 'skit-consent' ),
            'provider'   => __( 'Google Ireland Ltd., Gordon House, Barrow Street, Dublin 4, Ireland', 'skit-consent' ),
            'policy_url' => 'https://policies.google.com/privacy',
            'purpose'    => __( 'Delivery and management of tracking and marketing tags.', 'skit-consent' ),
            'cookies'    => array(),
        ),
        'google_fonts' => array(
            'label'    => 'Google Fonts',
            'category' => 'functional',
            'pattern'  => '(fonts\.googleapis\.com|fonts\.gstatic\.com)',
            'types'    => array( 'link' ),
            'default'  => 0,
            'hint'     => __( 'Externally loaded fonts. Better: host fonts locally, then no consent is needed.', 'skit-consent' ),
            'provider'   => __( 'Google Ireland Ltd., Gordon House, Barrow Street, Dublin 4, Ireland', 'skit-consent' ),
            'policy_url' => 'https://policies.google.com/privacy',
            'purpose'    => __( 'Web fonts loaded from Google servers when a page is opened (IP transfer).', 'skit-consent' ),
            'cookies'    => array(),
        ),
        'recaptcha' => array(
            'label'    => 'Google reCAPTCHA',
            'category' => 'functional',
            'pattern'  => '(google\.com/recaptcha|gstatic\.com/recaptcha|recaptcha\.net)',
            'types'    => array( 'script', 'iframe' ),
            'default'  => 0,
            'hint'     => __( 'Caution: blocking reCAPTCHA can make forms unusable.', 'skit-consent' ),
            'provider'   => __( 'Google Ireland Ltd., Gordon House, Barrow Street, Dublin 4, Ireland', 'skit-consent' ),
            'policy_url' => 'https://policies.google.com/privacy',
            'purpose'    => __( 'Spam protection for forms (bot detection).', 'skit-consent' ),
            'cookies'    => array(
                array( 'name' => '_GRECAPTCHA', 'expiry' => __( '~6 months', 'skit-consent' ), 'purpose' => __( 'Bot risk analysis', 'skit-consent' ) ),
            ),
        ),
    );

    return apply_filters( 'skit_consent_services', $services );
}

/**
 * Admin-defined custom services, stored in the main option. Each entry
 * mirrors a registry service plus `custom` => true.
 */
function skit_consent_get_custom_services() {
    $opts = skit_consent_get_options();
    $raw  = isset( $opts['custom_services'] ) && is_array( $opts['custom_services'] ) ? $opts['custom_services'] : array();
    $out  = array();
    $cats = skit_consent_categories();
    foreach ( $raw as $id => $svc ) {
        if ( empty( $svc['pattern'] ) || empty( $svc['label'] ) ) {
            continue;
        }
        $out[ $id ] = array(
            'label'      => $svc['label'],
            'category'   => isset( $svc['category'] ) && in_array( $svc['category'], $cats, true ) ? $svc['category'] : 'functional',
            'pattern'    => $svc['pattern'],
            'types'      => isset( $svc['types'] ) && is_array( $svc['types'] ) ? array_values( array_intersect( $svc['types'], array( 'script', 'iframe', 'link' ) ) ) : array( 'iframe' ),
            'default'    => ! empty( $svc['default'] ),
            'hint'       => isset( $svc['hint'] ) ? $svc['hint'] : __( 'Custom service', 'skit-consent' ),
            'provider'   => isset( $svc['provider'] ) ? $svc['provider'] : '',
            'policy_url' => isset( $svc['policy_url'] ) ? $svc['policy_url'] : '',
            'purpose'    => isset( $svc['purpose'] ) ? $svc['purpose'] : '',
            'cookies'    => isset( $svc['cookies'] ) && is_array( $svc['cookies'] ) ? $svc['cookies'] : array(),
            'custom'     => true,
        );
    }
    return $out;
}

/**
 * Effective per-service settings: registry defaults overridden by the
 * saved `services` option (enabled flag + category).
 */
function skit_consent_get_services() {
    $opts    = skit_consent_get_options();
    $saved   = isset( $opts['services'] ) && is_array( $opts['services'] ) ? $opts['services'] : array();
    $out     = array();
    $cats    = skit_consent_categories();

    foreach ( array_merge( skit_consent_service_registry(), skit_consent_get_custom_services() ) as $id => $svc ) {
        $enabled  = array_key_exists( $id, $saved ) ? ! empty( $saved[ $id ]['enabled'] ) : ! empty( $svc['default'] );
        // 'exempt' = disclosed in banner + declaration, never blocked
        // (e.g. cookieless Matomo). Mutually exclusive with 'enabled'.
        $exempt   = ! $enabled && ! empty( $saved[ $id ]['exempt'] );
        $category = isset( $saved[ $id ]['category'] ) && in_array( $saved[ $id ]['category'], $cats, true )
            ? $saved[ $id ]['category']
            : $svc['category'];
        $out[ $id ] = array_merge( $svc, array( 'enabled' => $enabled, 'exempt' => $exempt, 'category' => $category ) );
    }
    return $out;
}

/**
 * Enabled services only, grouped for the blocker: which pattern applies to
 * which tag type and category.
 */
function skit_consent_active_services() {
    return array_filter( skit_consent_get_services(), function ( $s ) {
        return ! empty( $s['enabled'] );
    } );
}

/**
 * Services that run without consent but are disclosed to visitors —
 * listed in the banner's "Ohne Einwilligung" row and in the declaration.
 */
function skit_consent_exempt_services() {
    return array_filter( skit_consent_get_services(), function ( $s ) {
        return ! empty( $s['exempt'] );
    } );
}

/**
 * The plugin's own storage entry — always necessary, always disclosed so
 * the "Notwendig" row never claims something vague without naming it.
 */
function skit_consent_own_storage_entry() {
    $opts = skit_consent_get_options();
    $key  = sanitize_key( $opts['storage_key'] );
    return array(
        'label'    => __( 'Consent storage', 'skit-consent' ),
        'provider' => __( 'Operator of this website', 'skit-consent' ),
        'purpose'  => sprintf(
            /* translators: 1: localStorage key, 2: lifetime in days */
            __( 'Stores your choice in this banner (localStorage “%1$s”, %2$d days) so you are not asked again on every visit.', 'skit-consent' ),
            $key,
            max( 1, (int) $opts['consent_ttl_days'] )
        ),
        'cookies'  => array(
            array(
                'name'    => $key,
                /* translators: %d: number of days */
                'expiry'  => sprintf( _n( '%d day', '%d days', max( 1, (int) $opts['consent_ttl_days'] ), 'skit-consent' ), max( 1, (int) $opts['consent_ttl_days'] ) ),
                'purpose' => __( 'Consent decision (localStorage)', 'skit-consent' ),
            ),
        ),
    );
}

/**
 * Enabled services grouped by category, keyed by service ID — used for
 * the "Dienste:" line and the per-service toggle list in the banner.
 */
function skit_consent_services_by_category() {
    $by_cat = array();
    foreach ( skit_consent_active_services() as $id => $svc ) {
        $by_cat[ $svc['category'] ][ $id ] = $svc['label'];
    }
    return $by_cat;
}

/**
 * Categories the banner should actually display. 'necessary' is always
 * shown; optional categories appear only when something is behind them —
 * an enabled service, or tracking IDs (GA4 → analytics; GTM may fire
 * anything → analytics + marketing). Filterable.
 */
function skit_consent_used_categories() {
    $cats = array( 'necessary' );

    foreach ( skit_consent_active_services() as $svc ) {
        $cats[] = $svc['category'];
    }
    if ( skit_consent_get_ga4_id() ) {
        $cats[] = 'analytics';
    }
    if ( skit_consent_get_gtm_id() ) {
        $cats[] = 'analytics';
        $cats[] = 'marketing';
    }

    // Keep canonical order.
    $order = array( 'necessary', 'functional', 'analytics', 'marketing' );
    $cats  = array_values( array_intersect( $order, array_unique( $cats ) ) );

    return apply_filters( 'skit_consent_used_categories', $cats );
}

/**
 * Default options.
 */
function skit_consent_get_default_options() {
    return array(
        'gtm_id'      => '',
        'ga4_id'      => '',
        'policy_url'  => home_url( '/datenschutz' ),
        'imprint_url' => home_url( '/impressum' ),
        'storage_key' => 'skit_consent',
        'consent_ttl_days' => 365,
        'consent_version'  => 1,
        'show_fab'    => 1,
        'fab_label'   => __( 'Cookie settings', 'skit-consent' ),
        'fab_position'=> 'left', // left|right
        'fab_style'   => 'icon', // icon|text
        'fab_avatar_id' => 0,
        'fab_color'    => '', // empty = falls back to --dkc-primary
        'show_footer_link' => 0,
        'show_branding'  => 1,
        // Blocker
        'blocker_enabled'  => 1,
        'service_toggles'  => 1,
        'services'         => array(),
        'custom_services'  => array(),
        // Banner texts
        'txt_title'   => __( 'We respect your privacy', 'skit-consent' ),
        'txt_text'    => __( 'We use cookies & external services. You decide what gets loaded.', 'skit-consent' ),
        'txt_btn_accept_all' => __( 'Accept all', 'skit-consent' ),
        'txt_btn_reject_all' => __( 'Necessary only', 'skit-consent' ),
        'txt_btn_save'       => __( 'Save selection', 'skit-consent' ),
        'txt_btn_customize'  => __( 'Customize', 'skit-consent' ),
        'txt_back'           => __( 'Back', 'skit-consent' ),
        'txt_link_policy'    => __( 'Privacy policy', 'skit-consent' ),
        'txt_link_imprint'   => __( 'Legal notice', 'skit-consent' ),
        // Category labels
        'lbl_necessary'  => __( 'Necessary', 'skit-consent' ),
        'lbl_analytics'  => __( 'Statistics', 'skit-consent' ),
        'lbl_marketing'  => __( 'Marketing', 'skit-consent' ),
        'lbl_functional' => __( 'Functional', 'skit-consent' ),
        'lbl_exempt'     => __( 'Without consent', 'skit-consent' ),
        // Category descriptions
        'desc_necessary'  => __( 'Required for the basic functions of the website.', 'skit-consent' ),
        'desc_analytics'  => __( 'Helps us understand how visitors use the website (e.g. GA4).', 'skit-consent' ),
        'desc_marketing'  => __( 'Used to show personalized advertising.', 'skit-consent' ),
        'desc_functional' => __( 'External content such as videos, maps or music.', 'skit-consent' ),
        'desc_exempt'     => __( 'These services run without consent because they set no cookies and store no information on your device. See the privacy policy for details.', 'skit-consent' ),
        // Appearance — neutral defaults, theme-agnostic
        'ui_template' => 'card', // bar|card|modal|corner
        'ui_position' => 'bottom', // bottom|top (bar/card)
        'ui_scheme'   => 'auto', // light|dark|auto
        'ui_primary_color'     => '#1d4ed8',
        'ui_text_color'        => '#111827',
        'ui_background_color'  => '#ffffff',
    );
}

/**
 * Retrieve merged options (saved options overriding defaults).
 */
function skit_consent_get_options() {
    $saved = get_option( SKIT_CONSENT_OPTION_NAME, array() );
    if ( ! is_array( $saved ) ) {
        $saved = array();
    }
    return wp_parse_args( $saved, skit_consent_get_default_options() );
}

/**
 * Sanitize options before saving. Two forms write into the same option:
 * the main settings form and the services form. A hidden `_form` field
 * tells us which sections were submitted — untouched sections keep their
 * existing values (checkboxes absent from POST would otherwise reset).
 */
function skit_consent_sanitize_options( $input ) {
    $defaults = skit_consent_get_default_options();
    $existing = get_option( SKIT_CONSENT_OPTION_NAME, array() );
    if ( ! is_array( $existing ) ) {
        $existing = array();
    }
    $form  = isset( $input['_form'] ) ? sanitize_key( $input['_form'] ) : 'settings';
    $clean = $existing;

    if ( 'services' === $form ) {
        $clean['blocker_enabled'] = ! empty( $input['blocker_enabled'] ) ? 1 : 0;
        $clean['service_toggles'] = ! empty( $input['service_toggles'] ) ? 1 : 0;
        $clean['services'] = array();
        if ( isset( $input['services'] ) && is_array( $input['services'] ) ) {
            $cats = skit_consent_categories();
            foreach ( $input['services'] as $id => $svc ) {
                $id = sanitize_key( $id );
                // Admin form sends mode=off|consent|exempt; older forms /
                // programmatic callers may still send the enabled flag.
                $mode = isset( $svc['mode'] ) ? sanitize_key( $svc['mode'] ) : ( ! empty( $svc['enabled'] ) ? 'consent' : 'off' );
                $clean['services'][ $id ] = array(
                    'enabled'  => 'consent' === $mode ? 1 : 0,
                    'exempt'   => 'exempt' === $mode ? 1 : 0,
                    'category' => ( isset( $svc['category'] ) && in_array( $svc['category'], $cats, true ) ) ? $svc['category'] : 'functional',
                );
            }
        }

        // Custom services added through the services form (skit_consent_add_service
        // handles deletions separately via admin-post).
        $clean['custom_services'] = isset( $existing['custom_services'] ) && is_array( $existing['custom_services'] )
            ? $existing['custom_services'] : array();
        if ( ! empty( $input['new_service'] ) && is_array( $input['new_service'] ) ) {
            $attempted = ( isset( $input['new_service']['label'] ) && '' !== trim( (string) $input['new_service']['label'] ) )
                || ( isset( $input['new_service']['pattern'] ) && '' !== trim( (string) $input['new_service']['pattern'] ) );
            if ( $attempted ) {
                $new = skit_consent_sanitize_new_service( $input['new_service'], array_keys( array_merge(
                    skit_consent_service_registry(), $clean['custom_services'] ) ) );
                if ( $new ) {
                    $clean['custom_services'][ $new['id'] ] = $new['service'];
                    // A freshly added service starts enabled.
                    $clean['services'][ $new['id'] ] = array( 'enabled' => 1, 'category' => $new['service']['category'] );
                } else {
                    add_settings_error(
                        SKIT_CONSENT_OPTION_NAME,
                        'skit_consent_new_service',
                        __( 'The custom service was not saved. Please check the name and that the host pattern is valid (regex without delimiters).', 'skit-consent' ),
                        'error'
                    );
                }
            }
        }
        return $clean;
    }

    // --- Main settings form ---
    $clean['gtm_id'] = isset( $input['gtm_id'] ) ? strtoupper( preg_replace( '/[^A-Z0-9\-]/', '', wp_strip_all_tags( $input['gtm_id'] ) ) ) : $defaults['gtm_id'];
    $clean['ga4_id'] = isset( $input['ga4_id'] ) ? strtoupper( preg_replace( '/[^A-Z0-9\-]/', '', wp_strip_all_tags( $input['ga4_id'] ) ) ) : $defaults['ga4_id'];

    $clean['policy_url']  = isset( $input['policy_url'] ) ? esc_url_raw( $input['policy_url'] ) : $defaults['policy_url'];
    $clean['imprint_url'] = isset( $input['imprint_url'] ) ? esc_url_raw( $input['imprint_url'] ) : $defaults['imprint_url'];

    $key = isset( $input['storage_key'] ) ? sanitize_key( $input['storage_key'] ) : $defaults['storage_key'];
    $clean['storage_key'] = $key ? $key : 'skit_consent';

    $clean['consent_ttl_days'] = isset( $input['consent_ttl_days'] ) ? min( 3650, max( 1, absint( $input['consent_ttl_days'] ) ) ) : $defaults['consent_ttl_days'];
    $clean['consent_version']  = isset( $input['consent_version'] ) ? max( 1, absint( $input['consent_version'] ) ) : $defaults['consent_version'];

    $clean['show_fab']         = ! empty( $input['show_fab'] ) ? 1 : 0;
    $clean['fab_label']        = isset( $input['fab_label'] ) ? sanitize_text_field( $input['fab_label'] ) : $defaults['fab_label'];
    $clean['fab_position']     = ( isset( $input['fab_position'] ) && in_array( $input['fab_position'], array( 'left', 'right' ), true ) ) ? $input['fab_position'] : $defaults['fab_position'];
    $clean['fab_style']        = ( isset( $input['fab_style'] ) && in_array( $input['fab_style'], array( 'icon', 'text' ), true ) ) ? $input['fab_style'] : $defaults['fab_style'];
    $clean['fab_avatar_id']    = isset( $input['fab_avatar_id'] ) ? absint( $input['fab_avatar_id'] ) : 0;
    $fab_color                 = isset( $input['fab_color'] ) ? sanitize_hex_color( $input['fab_color'] ) : '';
    $clean['fab_color']        = $fab_color ? $fab_color : '';
    $clean['show_footer_link'] = ! empty( $input['show_footer_link'] ) ? 1 : 0;
    $clean['show_branding']    = ! empty( $input['show_branding'] ) ? 1 : 0;

    $clean['ui_template'] = ( isset( $input['ui_template'] ) && in_array( $input['ui_template'], skit_consent_templates(), true ) ) ? $input['ui_template'] : $defaults['ui_template'];
    $clean['ui_position'] = ( isset( $input['ui_position'] ) && in_array( $input['ui_position'], array( 'bottom', 'top' ), true ) ) ? $input['ui_position'] : $defaults['ui_position'];
    $clean['ui_scheme']   = ( isset( $input['ui_scheme'] ) && in_array( $input['ui_scheme'], array( 'light', 'dark', 'auto' ), true ) ) ? $input['ui_scheme'] : $defaults['ui_scheme'];

    $text_keys = array( 'txt_title', 'txt_text', 'txt_btn_accept_all', 'txt_btn_reject_all', 'txt_btn_save', 'txt_btn_customize', 'txt_back', 'txt_link_policy', 'txt_link_imprint' );
    foreach ( $text_keys as $k ) {
        $clean[ $k ] = isset( $input[ $k ] ) ? wp_kses_post( $input[ $k ] ) : $defaults[ $k ];
    }
    $label_keys = array( 'lbl_necessary', 'lbl_analytics', 'lbl_marketing', 'lbl_functional', 'lbl_exempt' );
    foreach ( $label_keys as $k ) {
        $clean[ $k ] = isset( $input[ $k ] ) ? sanitize_text_field( $input[ $k ] ) : $defaults[ $k ];
    }
    $desc_keys = array( 'desc_necessary', 'desc_analytics', 'desc_marketing', 'desc_functional', 'desc_exempt' );
    foreach ( $desc_keys as $k ) {
        $clean[ $k ] = isset( $input[ $k ] ) ? wp_kses_post( $input[ $k ] ) : $defaults[ $k ];
    }
    foreach ( array( 'ui_primary_color', 'ui_text_color', 'ui_background_color' ) as $ck ) {
        $color = isset( $input[ $ck ] ) ? sanitize_hex_color_no_hash( $input[ $ck ] ) : ltrim( $defaults[ $ck ], '#' );
        $clean[ $ck ] = $color ? '#' . $color : $defaults[ $ck ];
    }

    return $clean;
}

/**
 * Validate a "new custom service" submission. Returns array(id, service)
 * or null when the required fields (label + pattern) are missing/invalid.
 */
function skit_consent_sanitize_new_service( $raw, array $existing_ids ) {
    $label   = isset( $raw['label'] ) ? sanitize_text_field( $raw['label'] ) : '';
    // Input is already unslashed by options.php — unslashing again would
    // strip the regex backslashes.
    $pattern = isset( $raw['pattern'] ) ? trim( (string) $raw['pattern'] ) : '';

    // The pattern must be a valid regex — the blocker wraps it in ~...~i.
    if ( '' === $label || '' === $pattern || false === @preg_match( '~' . $pattern . '~i', '' ) ) {
        return null;
    }

    $id  = sanitize_key( str_replace( array( ' ', '.' ), array( '_', '-' ), strtolower( $label ) ) );
    if ( '' === $id ) {
        $id = 'custom_' . substr( md5( $pattern ), 0, 8 );
    }
    if ( in_array( $id, $existing_ids, true ) ) {
        $id .= '_' . substr( md5( $pattern ), 0, 6 );
    }

    $types = array( 'iframe' );
    if ( isset( $raw['types'] ) && is_array( $raw['types'] ) ) {
        $types = array_values( array_intersect( array_map( 'sanitize_key', $raw['types'] ), array( 'script', 'iframe', 'link' ) ) );
        if ( ! $types ) {
            $types = array( 'iframe' );
        }
    }

    $cats     = skit_consent_categories();
    $category = isset( $raw['category'] ) && in_array( $raw['category'], $cats, true ) ? $raw['category'] : 'functional';

    $cookies = array();
    if ( isset( $raw['cookies'] ) && is_array( $raw['cookies'] ) ) {
        foreach ( $raw['cookies'] as $c ) {
            if ( ! is_array( $c ) || empty( $c['name'] ) ) {
                continue;
            }
            $cookies[] = array(
                'name'    => sanitize_text_field( $c['name'] ),
                'expiry'  => isset( $c['expiry'] ) ? sanitize_text_field( $c['expiry'] ) : '',
                'purpose' => isset( $c['purpose'] ) ? sanitize_text_field( $c['purpose'] ) : '',
            );
        }
    }

    return array(
        'id'      => $id,
        'service' => array(
            'label'      => $label,
            'category'   => $category,
            'pattern'    => $pattern,
            'types'      => $types,
            'default'    => 1,
            'provider'   => isset( $raw['provider'] ) ? sanitize_text_field( $raw['provider'] ) : '',
            'policy_url' => isset( $raw['policy_url'] ) ? esc_url_raw( $raw['policy_url'] ) : '',
            'purpose'    => isset( $raw['purpose'] ) ? sanitize_text_field( $raw['purpose'] ) : '',
            'cookies'    => $cookies,
        ),
    );
}
