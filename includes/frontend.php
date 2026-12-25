<?php
/**
 * Skit Consent — frontend: assets, head scripts, banner markup, FAB, shortcode.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Enqueue frontend assets. Only the storage key, consent versioning and the
 * REST log endpoint are passed to JS — the banner markup is fully
 * server-rendered.
 */
function skit_consent_enqueue_assets() {
    $css_path = SKIT_CONSENT_PATH . 'assets/consent.css';
    $js_path  = SKIT_CONSENT_PATH . 'assets/consent.js';

    wp_enqueue_style(
        'skit-consent',
        SKIT_CONSENT_URL . 'assets/consent.css',
        array(),
        file_exists( $css_path ) ? (string) filemtime( $css_path ) : SKIT_CONSENT_VERSION
    );

    wp_enqueue_script(
        'skit-consent',
        SKIT_CONSENT_URL . 'assets/consent.js',
        array(),
        file_exists( $js_path ) ? (string) filemtime( $js_path ) : SKIT_CONSENT_VERSION,
        true
    );

    $opts = skit_consent_get_options();
    // Service ID → category map for per-service consent handling in JS.
    $svc_map = array();
    foreach ( skit_consent_active_services() as $id => $svc ) {
        $svc_map[ $id ] = $svc['category'];
    }
    wp_localize_script( 'skit-consent', 'SKIT_CONSENT_SETTINGS', array(
        'storageKey' => sanitize_key( $opts['storage_key'] ),
        'ttlDays'    => max( 1, (int) $opts['consent_ttl_days'] ),
        'version'    => max( 1, (int) $opts['consent_version'] ),
        'logUrl'     => esc_url_raw( rest_url( 'skc/v1/consent' ) ),
        'services'   => $svc_map,
        'serviceToggles' => ! empty( $opts['service_toggles'] ),
        // Pro A/B test: variant-B overrides for client-side application —
        // null in the free build and when the test is off.
        'ab' => apply_filters( 'skit_consent_ab_config', null ),
        'geo' => apply_filters( 'skit_consent_geo_payload', null ),
    ) );
}
add_action( 'wp_enqueue_scripts', 'skit_consent_enqueue_assets' );

/**
 * Check stored consent before first paint: add `dkc-consent-given` to <html>
 * only when a stored decision exists, matches the current consent version and
 * has not expired — so the server-rendered banner stays hidden for returning
 * visitors and re-appears when consent lapses.
 */
function skit_consent_head_storage_check() {
    $opts = skit_consent_get_options();
    $payload = array(
        'key' => sanitize_key( $opts['storage_key'] ),
        'v'   => max( 1, (int) $opts['consent_version'] ),
        'ttl' => max( 1, (int) $opts['consent_ttl_days'] ) * 86400000,
        // Pro geo mode: {mode:'regulated_only', eu:[aliases], nonEu:[zones]}
        // — null in the free build and when the feature is off.
        'geo' => apply_filters( 'skit_consent_geo_payload', null ),
    );
    ?>
    <script>
      (function(){var c=<?php echo wp_json_encode( $payload ); ?>;
      try{var o=JSON.parse(localStorage.getItem(c.key)||'null');
      var given=o&&o.v===c.v&&(Date.now()-o.ts)<c.ttl;
      if(!given&&c.geo&&c.geo.mode==='regulated_only'){
        var tz='';try{tz=Intl.DateTimeFormat().resolvedOptions().timeZone||'';}catch(x){}
        if(tz){
          var reg=c.geo.eu.indexOf(tz)>-1||(/^Europe\//.test(tz)&&c.geo.nonEu.indexOf(tz)===-1);
          if(!reg)given=true;
        }
      }
      if(given)document.documentElement.classList.add('dkc-consent-given');}catch(e){}})();
    </script>
    <?php
}
add_action( 'wp_head', 'skit_consent_head_storage_check', 0 );

/**
 * gtag stub + Consent Mode v2 defaults — as early as possible.
 *
 * Region split (Google's recommended pattern): an unscoped `granted`
 * default keeps measurement working outside regulated regions, while a
 * region-scoped `denied` default covers EEA + UK + CH until consent.
 * Return an empty array from `skit_consent_denied_regions` to fall
 * back to a single worldwide `denied` default.
 */
function skit_consent_head_gtag_stub() {
    $granted = apply_filters( 'skit_consent_granted_state', array(
        'ad_storage'            => 'granted',
        'analytics_storage'     => 'granted',
        'ad_user_data'          => 'granted',
        'ad_personalization'    => 'granted',
        'functionality_storage' => 'granted',
        'security_storage'      => 'granted',
    ) );
    $denied = apply_filters( 'skit_consent_default_state', array(
        'ad_storage'            => 'denied',
        'analytics_storage'     => 'denied',
        'ad_user_data'          => 'denied',
        'ad_personalization'    => 'denied',
        'functionality_storage' => 'granted',
        'security_storage'      => 'granted',
        'wait_for_update'       => 500,
    ) );
    // EEA (30) + UK + CH — regions where prior opt-in is required.
    $regions = apply_filters( 'skit_consent_denied_regions', array(
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR',
        'DE', 'GR', 'HU', 'IS', 'IE', 'IT', 'LV', 'LI', 'LT', 'LU',
        'MT', 'NL', 'NO', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
        'GB', 'CH',
    ) );
    if ( ! empty( $regions ) ) {
        $denied['region'] = array_values( array_map( 'strtoupper', $regions ) );
    }
    ?>
    <script>
      window.dataLayer = window.dataLayer || [];
      function gtag(){dataLayer.push(arguments);}
      <?php if ( ! empty( $regions ) ) : ?>
      gtag('consent', 'default', <?php echo wp_json_encode( $granted ); ?>);
      <?php endif; ?>
      gtag('consent', 'default', <?php echo wp_json_encode( $denied ); ?>);
    </script>
    <?php
}
add_action( 'wp_head', 'skit_consent_head_gtag_stub', 1 );

/**
 * GTM / GA4 IDs via options, constants or filters.
 */
function skit_consent_get_gtm_id() {
    $opts = skit_consent_get_options();
    $id = ! empty( $opts['gtm_id'] ) ? $opts['gtm_id'] : ( defined( 'SK_GTM_ID' ) ? SK_GTM_ID : '' );
    return apply_filters( 'skit_consent_gtm_id', $id );
}

function skit_consent_get_ga4_id() {
    $opts = skit_consent_get_options();
    $id = ! empty( $opts['ga4_id'] ) ? $opts['ga4_id'] : ( defined( 'SK_GA4_ID' ) ? SK_GA4_ID : '' );
    return apply_filters( 'skit_consent_ga4_id', $id );
}

/**
 * GTM bootstrap deferred to window.load — keeps it off the critical render
 * path. Consent Mode defaults were already set, so compliance is preserved.
 */
function skit_consent_output_gtm_head() {
    $gtm = skit_consent_get_gtm_id();
    if ( ! $gtm ) return;
    ?>
    <!-- Google Tag Manager (deferred to window.load) -->
    <script data-dkc-own>
      window.addEventListener('load', function(){
        (function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
        new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
        j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
        'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
        })(window,document,'script','dataLayer','<?php echo esc_js( $gtm ); ?>');
      });
    </script>
    <!-- End Google Tag Manager -->
    <?php
}
add_action( 'wp_head', 'skit_consent_output_gtm_head', 2 );

function skit_consent_output_gtm_noscript() {
    $gtm = skit_consent_get_gtm_id();
    if ( ! $gtm ) return;
    ?>
    <!-- Google Tag Manager (noscript) -->
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=<?php echo esc_attr( $gtm ); ?>"
    height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    <!-- End Google Tag Manager (noscript) -->
    <?php
}
add_action( 'wp_body_open', 'skit_consent_output_gtm_noscript', 1 );

/**
 * GA4 loader deferred to window.load. Optional — usually GTM is preferred.
 */
function skit_consent_output_ga4() {
    $ga4 = skit_consent_get_ga4_id();
    if ( ! $ga4 ) return;
    ?>
    <!-- Google Analytics 4 (deferred to window.load) -->
    <script data-dkc-own>
      window.addEventListener('load', function(){
        var s = document.createElement('script');
        s.async = true;
        s.src = 'https://www.googletagmanager.com/gtag/js?id=<?php echo esc_js( $ga4 ); ?>';
        document.head.appendChild(s);
        gtag('js', new Date());
        gtag('config', '<?php echo esc_js( $ga4 ); ?>', { 'anonymize_ip': true });
      });
    </script>
    <!-- End Google Analytics 4 -->
    <?php
}
add_action( 'wp_head', 'skit_consent_output_ga4', 3 );

/**
 * Render the banner markup server-side in the footer. Visible from first
 * paint for new visitors; hidden via CSS for returning visitors
 * (html.dkc-consent-given). consent.js binds events only.
 */
/**
 * Collapsible "Details" block for one service row in the banner:
 * purpose, provider + privacy link, cookie/storage names.
 */
function skit_consent_render_service_details( $svc ) {
    if ( empty( $svc['purpose'] ) && empty( $svc['provider'] ) && empty( $svc['cookies'] ) ) {
        return;
    }
    ?>
    <details class="dkc-svc-details">
        <summary><?php esc_html_e( 'Details', 'skit-consent' ); ?></summary>
        <?php if ( ! empty( $svc['purpose'] ) ) : ?>
            <p class="dkc-svc-purpose"><?php echo esc_html( $svc['purpose'] ); ?></p>
        <?php endif; ?>
        <?php if ( ! empty( $svc['provider'] ) || ! empty( $svc['policy_url'] ) ) : ?>
        <p class="dkc-svc-provider">
            <?php if ( ! empty( $svc['provider'] ) ) : ?>
                <?php
                /* translators: %s: provider name and address */
                printf( esc_html__( 'Provider: %s', 'skit-consent' ), esc_html( $svc['provider'] ) ); ?>
            <?php endif; ?>
            <?php if ( ! empty( $svc['policy_url'] ) ) : ?>
                <a href="<?php echo esc_url( $svc['policy_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Provider’s privacy policy', 'skit-consent' ); ?></a>
            <?php endif; ?>
        </p>
        <?php endif; ?>
        <?php if ( ! empty( $svc['exempt'] ) ) : ?>
            <p class="dkc-svc-cookies"><?php esc_html_e( 'Sets no cookies and runs without consent.', 'skit-consent' ); ?></p>
        <?php elseif ( ! empty( $svc['cookies'] ) ) : ?>
            <p class="dkc-svc-cookies"><?php
                /* translators: %s: comma-separated cookie names */
                printf( esc_html__( 'Cookies/storage: %s', 'skit-consent' ), esc_html( implode( ', ', wp_list_pluck( $svc['cookies'], 'name' ) ) ) ); ?></p>
        <?php endif; ?>
    </details>
    <?php
}

function skit_consent_render_banner() {
    $opts = skit_consent_get_options();

    $template = in_array( $opts['ui_template'], skit_consent_templates(), true ) ? $opts['ui_template'] : 'card';
    $position = ( 'top' === $opts['ui_position'] ) ? ' top' : '';
    $scheme   = in_array( $opts['ui_scheme'], array( 'light', 'dark', 'auto' ), true ) ? $opts['ui_scheme'] : 'auto';

    // Primary color always applies; bg/text only in explicit light scheme —
    // for dark/auto the dark palette must win over inherited inline vars.
    $style = '';
    if ( ! empty( $opts['ui_primary_color'] ) ) $style .= '--dkc-primary:' . $opts['ui_primary_color'] . ';';
    if ( 'light' === $scheme ) {
        if ( ! empty( $opts['ui_text_color'] ) )       $style .= '--dkc-text:' . $opts['ui_text_color'] . ';';
        if ( ! empty( $opts['ui_background_color'] ) ) $style .= '--dkc-bg:' . $opts['ui_background_color'] . ';';
    }

    // aria-modal only makes sense when the rest of the page is inert
    // (modal template with backdrop); bar/card/corner stay non-modal.
    $aria_modal = ( 'modal' === $template );

    $all_categories = array(
        'necessary'  => array( 'label' => $opts['lbl_necessary'],  'desc' => $opts['desc_necessary'],  'checked' => true,  'disabled' => true ),
        'functional' => array( 'label' => $opts['lbl_functional'], 'desc' => $opts['desc_functional'], 'checked' => false, 'disabled' => false ),
        'analytics'  => array( 'label' => $opts['lbl_analytics'],  'desc' => $opts['desc_analytics'],  'checked' => false, 'disabled' => false ),
        'marketing'  => array( 'label' => $opts['lbl_marketing'],  'desc' => $opts['desc_marketing'],  'checked' => false, 'disabled' => false ),
    );
    // Only show categories that actually have something behind them.
    $used         = skit_consent_used_categories();
    $categories   = array_intersect_key( $all_categories, array_flip( $used ) );

    // Read-only disclosure lists: the plugin's own consent storage under
    // "Notwendig", consent-exempt services (cookieless analytics …) in an
    // extra locked row right after it.
    $locked_lists = array( 'necessary' => array( 'skit_consent_storage' => skit_consent_own_storage_entry() ) );
    $exempt       = skit_consent_exempt_services();
    if ( $exempt ) {
        $locked_lists['exempt'] = $exempt;
        $categories = array_merge(
            array_intersect_key( $categories, array( 'necessary' => 1 ) ),
            array( 'exempt' => array( 'label' => $opts['lbl_exempt'], 'desc' => $opts['desc_exempt'], 'checked' => true, 'disabled' => true ) ),
            array_diff_key( $categories, array( 'necessary' => 1 ) )
        );
    }
    $by_cat       = array();
    foreach ( skit_consent_active_services() as $sid => $s ) {
        $by_cat[ $s['category'] ][ $sid ] = $s;
    }
    $svc_toggles  = ! empty( $opts['service_toggles'] );
    $show_svcs    = apply_filters( 'skit_consent_banner_show_services', true );
    $branding     = apply_filters( 'skit_consent_show_branding', ! empty( $opts['show_branding'] ) );
    $branding_url = apply_filters( 'skit_consent_branding_url', 'https://diviskit.com' );
    ?>
    <div id="dkc-banner-root" class="dkc-scheme-<?php echo esc_attr( $scheme ); ?>"<?php if ( $style ) : ?> style="<?php echo esc_attr( $style ); ?>"<?php endif; ?>>
        <?php if ( 'modal' === $template ) : ?>
        <div class="dkc-backdrop" aria-hidden="true"></div>
        <?php endif; ?>
        <div class="dkc-dialog dkc-tpl-<?php echo esc_attr( $template . $position ); ?>" role="dialog"<?php if ( $aria_modal ) : ?> aria-modal="true"<?php endif; ?> aria-labelledby="dkc-title" aria-describedby="dkc-text" tabindex="-1">
            <div class="dkc-inner">
                <div class="dkc-head">
                    <span class="dkc-head-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"/><path d="M8.5 8.5v.01"/><path d="M16 15.5v.01"/><path d="M12 12v.01"/><path d="M11 17v.01"/><path d="M7 14v.01"/></svg></span>
                    <h2 id="dkc-title" class="dkc-title"><?php echo esc_html( $opts['txt_title'] ); ?></h2>
                </div>

                <div class="dkc-body">
                    <?php /* Layer 1: decision — calm default view, no toggles */ ?>
                    <div class="dkc-view dkc-view-main">
                        <p id="dkc-text" class="dkc-text"><?php echo esc_html( $opts['txt_text'] ); ?></p>
                    </div>

                    <?php /* Layer 2: preferences — hairline accordion rows per category */ ?>
                    <div class="dkc-view dkc-view-prefs" hidden>
                        <button type="button" class="dkc-back" data-dkc-action="back">&larr; <?php echo esc_html( $opts['txt_back'] ); ?></button>
                        <div class="dkc-categories">
                            <?php foreach ( $categories as $key => $cat ) :
                                // Locked rows (Notwendig / Ohne Einwilligung) list their
                                // entries read-only; the others list enabled services.
                                $is_locked = isset( $locked_lists[ $key ] );
                                $list      = $is_locked ? $locked_lists[ $key ] : ( isset( $by_cat[ $key ] ) ? $by_cat[ $key ] : array() );
                                $has_list  = $show_svcs && ! empty( $list );
                            ?>
                            <div class="dkc-cat<?php echo $cat['disabled'] ? ' dkc-cat-locked' : ''; ?>">
                                <div class="dkc-cat-head">
                                    <?php if ( $has_list ) : ?>
                                    <button type="button" class="dkc-cat-expand" data-dkc-expand="<?php echo esc_attr( $key ); ?>" aria-expanded="false" aria-controls="dkc-panel-<?php echo esc_attr( $key ); ?>">
                                        <svg class="dkc-cat-chevron" viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6l4 4 4-4"/></svg>
                                        <span class="dkc-cat-label" id="dkc-lbl-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $cat['label'] ); ?></span>
                                        <span class="dkc-cat-count"><?php echo (int) count( $list ); ?></span>
                                    </button>
                                    <?php else : ?>
                                    <span class="dkc-cat-label" id="dkc-lbl-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $cat['label'] ); ?></span>
                                    <?php endif; ?>
                                    <?php if ( $cat['disabled'] ) : ?>
                                        <span class="dkc-cat-badge"><?php esc_html_e( 'Always active', 'skit-consent' ); ?></span>
                                    <?php else : ?>
                                    <label class="dkc-switch">
                                        <input type="checkbox" data-dkc-cat="<?php echo esc_attr( $key ); ?>"
                                            aria-labelledby="dkc-lbl-<?php echo esc_attr( $key ); ?>"
                                            <?php checked( $cat['checked'] ); ?>>
                                        <span class="dkc-switch-track" aria-hidden="true"></span>
                                    </label>
                                    <?php endif; ?>
                                </div>
                                <p class="dkc-cat-desc"><?php echo esc_html( $cat['desc'] ); ?></p>
                                <?php if ( $has_list ) : ?>
                                <div class="dkc-cat-panel" id="dkc-panel-<?php echo esc_attr( $key ); ?>" hidden>
                                    <?php if ( $svc_toggles || $is_locked ) : ?>
                                    <div class="dkc-service-list">
                                        <?php foreach ( $list as $svc_id => $svc ) : ?>
                                        <div class="dkc-service<?php echo $is_locked ? ' dkc-service-locked' : ''; ?>">
                                            <div class="dkc-service-row">
                                                <span class="dkc-service-label" id="dkc-svc-<?php echo esc_attr( $svc_id ); ?>"><?php echo esc_html( $svc['label'] ); ?></span>
                                                <?php if ( ! $is_locked ) : ?>
                                                <label class="dkc-switch dkc-switch-sm">
                                                    <input type="checkbox" data-dkc-service="<?php echo esc_attr( $svc_id ); ?>"
                                                        data-dkc-service-cat="<?php echo esc_attr( $key ); ?>"
                                                        aria-labelledby="dkc-svc-<?php echo esc_attr( $svc_id ); ?>"
                                                        <?php checked( $cat['checked'] ); ?>>
                                                    <span class="dkc-switch-track" aria-hidden="true"></span>
                                                </label>
                                                <?php endif; ?>
                                            </div>
                                            <?php skit_consent_render_service_details( $svc ); ?>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php else : ?>
                                    <p class="dkc-cat-services"><?php echo esc_html( implode( ', ', wp_list_pluck( $list, 'label' ) ) ); ?></p>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="dkc-foot">
                    <div class="dkc-actions dkc-actions-main">
                        <button class="dkc-btn dkc-btn-ghost" type="button" data-dkc-action="reject"><?php echo esc_html( $opts['txt_btn_reject_all'] ); ?></button>
                        <button class="dkc-btn dkc-btn-secondary" type="button" data-dkc-action="customize"><?php echo esc_html( $opts['txt_btn_customize'] ); ?></button>
                        <button class="dkc-btn dkc-btn-primary" type="button" data-dkc-action="accept"><?php echo esc_html( $opts['txt_btn_accept_all'] ); ?></button>
                    </div>
                    <div class="dkc-actions dkc-actions-prefs" hidden>
                        <button class="dkc-btn dkc-btn-ghost" type="button" data-dkc-action="reject"><?php echo esc_html( $opts['txt_btn_reject_all'] ); ?></button>
                        <button class="dkc-btn dkc-btn-secondary" type="button" data-dkc-action="save"><?php echo esc_html( $opts['txt_btn_save'] ); ?></button>
                        <button class="dkc-btn dkc-btn-primary" type="button" data-dkc-action="accept"><?php echo esc_html( $opts['txt_btn_accept_all'] ); ?></button>
                    </div>
                    <div class="dkc-links">
                        <a href="<?php echo esc_url( $opts['policy_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $opts['txt_link_policy'] ); ?></a>
                        <span aria-hidden="true"> &middot; </span>
                        <a href="<?php echo esc_url( $opts['imprint_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $opts['txt_link_imprint'] ); ?></a>
                    </div>
                    <?php if ( $branding ) : ?>
                    <p class="dkc-branding">
                        <?php
                        printf(
                            /* translators: %s: linked product homepage (diviskit.com) */
                            esc_html__( 'Skit Consent – a product by %s', 'skit-consent' ),
                            '<a href="' . esc_url( $branding_url ) . '" target="_blank" rel="noopener">diviskit.com</a>'
                        );
                        ?>
                    </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php
}
add_action( 'wp_footer', 'skit_consent_render_banner' );

/**
 * Floating preferences button — opens the dialog via data attribute, no
 * inline handlers (CSP-friendly).
 */
/**
 * WCAG-ish contrast pick for text on a custom FAB background:
 * approximate sRGB luminance, threshold keeps mid-tones on white text.
 */
function skit_consent_contrast_color( $hex ) {
    $hex = ltrim( (string) $hex, '#' );
    if ( 3 === strlen( $hex ) ) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
        return '#ffffff';
    }
    $r = hexdec( substr( $hex, 0, 2 ) );
    $g = hexdec( substr( $hex, 2, 2 ) );
    $b = hexdec( substr( $hex, 4, 2 ) );
    $lum = ( 0.2126 * $r + 0.7152 * $g + 0.0722 * $b ) / 255;
    return $lum > 0.6 ? '#111827' : '#ffffff';
}

function skit_consent_render_fab() {
    $opts = skit_consent_get_options();
    $show = apply_filters( 'skit_consent_show_fab', ! empty( $opts['show_fab'] ) );
    if ( ! $show ) return;

    $label = apply_filters( 'skit_consent_fab_label', ! empty( $opts['fab_label'] ) ? $opts['fab_label'] : __( 'Cookie settings', 'skit-consent' ) );
    $pos   = ( 'right' === $opts['fab_position'] ) ? 'dkc-fab-right' : 'dkc-fab-left';
    $style = ( 'text' === $opts['fab_style'] ) ? 'text' : 'icon';
    $avatar_url = ! empty( $opts['fab_avatar_id'] ) ? wp_get_attachment_image_url( (int) $opts['fab_avatar_id'], 'thumbnail' ) : '';

    // Dedicated button color, falling back to the banner's primary color.
    // Resolved in PHP because .dkc-fab renders outside #dkc-banner-root
    // (it must stay visible after consent is given) and therefore never
    // sees the root's CSS variables — a CSS var() chain cannot reach them.
    $fab_color = ! empty( $opts['fab_color'] )
        ? $opts['fab_color']
        : ( ! empty( $opts['ui_primary_color'] ) ? $opts['ui_primary_color'] : '#1d4ed8' );
    $fab_vars  = '--dkc-fab-color:' . $fab_color . ';--dkc-fab-text:' . skit_consent_contrast_color( $fab_color ) . ';';

    if ( 'icon' === $style ) {
        echo '<div class="dkc-fab ' . esc_attr( $pos ) . '" style="' . esc_attr( $fab_vars ) . '">'
            . '<button type="button" class="dkc-fab-btn dkc-fab-icon-btn" data-dkc-action="open" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">'
            . ( $avatar_url
                ? '<img class="dkc-fab-avatar" src="' . esc_url( $avatar_url ) . '" alt="" />'
                : '<svg class="dkc-fab-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"/><path d="M8.5 8.5v.01"/><path d="M16 15.5v.01"/><path d="M12 12v.01"/><path d="M11 17v.01"/><path d="M7 14v.01"/></svg>' )
            . '</button>'
            . '</div>';
        return;
    }

    echo '<div class="dkc-fab ' . esc_attr( $pos ) . '" style="' . esc_attr( $fab_vars ) . '">'
        . '<button type="button" class="dkc-fab-btn" data-dkc-action="open" aria-label="' . esc_attr( $label ) . '">'
        . ( $avatar_url ? '<img class="dkc-fab-avatar" src="' . esc_url( $avatar_url ) . '" alt="" /> ' : '' )
        . esc_html( $label )
        . '</button>'
        . '</div>';
}
add_action( 'wp_footer', 'skit_consent_render_fab', 98 );

/**
 * Shortcode: [skit_consent_preferences label="Cookie-Einstellungen"]
 */
function skit_consent_shortcode_preferences( $atts ) {
    $atts = shortcode_atts( array(
        'label' => __( 'Cookie settings', 'skit-consent' ),
        'class' => 'dkc-btn dkc-btn-ghost',
    ), $atts, 'skit_consent_preferences' );

    return '<button type="button" class="' . esc_attr( $atts['class'] ) . '" data-dkc-action="open">' . esc_html( $atts['label'] ) . '</button>';
}
add_shortcode( 'skit_consent_preferences', 'skit_consent_shortcode_preferences' );
add_shortcode( 'diviskit_consent_preferences', 'skit_consent_shortcode_preferences' ); // legacy alias
add_shortcode( 'sk_consent_preferences', 'skit_consent_shortcode_preferences' ); // legacy alias

/**
 * Shortcode: [skit_consent_services] — service/cookie declaration for the
 * privacy policy page (Cookiebot-style). Lists every enabled service with
 * provider, purpose, provider privacy link and its cookies, plus a button
 * to change/withdraw consent.
 */
function skit_consent_shortcode_services() {
    $services = skit_consent_active_services() + skit_consent_exempt_services();
    if ( ! $services ) {
        return '';
    }
    ob_start();
    ?>
    <div class="dkc-decl">
        <p class="dkc-decl-actions">
            <button type="button" class="dkc-btn dkc-btn-ghost" data-dkc-action="open"><?php esc_html_e( 'Change or withdraw consent', 'skit-consent' ); ?></button>
        </p>
        <?php foreach ( $services as $id => $svc ) : ?>
        <div class="dkc-decl-service">
            <h3 class="dkc-decl-name"><?php echo esc_html( $svc['label'] ); ?></h3>
            <table class="dkc-decl-table">
                <?php if ( ! empty( $svc['provider'] ) ) : ?>
                <tr><th scope="row"><?php esc_html_e( 'Provider', 'skit-consent' ); ?></th><td><?php echo esc_html( $svc['provider'] ); ?></td></tr>
                <?php endif; ?>
                <?php if ( ! empty( $svc['purpose'] ) ) : ?>
                <tr><th scope="row"><?php esc_html_e( 'Purpose', 'skit-consent' ); ?></th><td><?php echo esc_html( $svc['purpose'] ); ?></td></tr>
                <?php endif; ?>
                <tr><th scope="row"><?php esc_html_e( 'Requires consent', 'skit-consent' ); ?></th>
                    <td><?php echo ! empty( $svc['exempt'] )
                        ? esc_html__( 'Not required. Runs without cookies and without accessing your device.', 'skit-consent' )
                        : esc_html__( 'Required. Only loaded after you agree.', 'skit-consent' ); ?></td></tr>
                <?php if ( ! empty( $svc['policy_url'] ) ) : ?>
                <tr><th scope="row"><?php esc_html_e( 'Privacy policy', 'skit-consent' ); ?></th>
                    <td><a href="<?php echo esc_url( $svc['policy_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $svc['policy_url'] ); ?></a></td></tr>
                <?php endif; ?>
            </table>
            <?php if ( ! empty( $svc['cookies'] ) && empty( $svc['exempt'] ) ) : ?>
            <table class="dkc-decl-cookies">
                <thead><tr>
                    <th><?php esc_html_e( 'Cookie', 'skit-consent' ); ?></th>
                    <th><?php esc_html_e( 'Duration', 'skit-consent' ); ?></th>
                    <th><?php esc_html_e( 'Purpose', 'skit-consent' ); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ( $svc['cookies'] as $c ) : ?>
                    <tr>
                        <td><code><?php echo esc_html( isset( $c['name'] ) ? $c['name'] : '' ); ?></code></td>
                        <td><?php echo esc_html( isset( $c['expiry'] ) ? $c['expiry'] : '' ); ?></td>
                        <td><?php echo esc_html( isset( $c['purpose'] ) ? $c['purpose'] : '' ); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'skit_consent_services', 'skit_consent_shortcode_services' );
add_shortcode( 'diviskit_consent_services', 'skit_consent_shortcode_services' ); // legacy alias
add_shortcode( 'sk_consent_services', 'skit_consent_shortcode_services' ); // legacy alias

/**
 * Optional small footer link to reopen preferences.
 */
function skit_consent_footer_link() {
    $opts = skit_consent_get_options();
    if ( empty( $opts['show_footer_link'] ) ) {
        return;
    }
    echo '<div class="dkc-footer-link">'
        . '<button type="button" data-dkc-action="open">' . esc_html__( 'Cookie settings', 'skit-consent' ) . '</button>'
        . '</div>';
}
add_action( 'wp_footer', 'skit_consent_footer_link', 99 );
