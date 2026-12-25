<?php
/**
 * Skit Consent — admin: settings tabs (Erste Schritte / Einstellungen /
 * Dienste / Nachweis), fields, live preview, activation notice.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ==========================================================================
   SETTINGS REGISTRATION
   ========================================================================== */

function skit_consent_admin_init() {
    register_setting( 'skit_consent_settings_group', SKIT_CONSENT_OPTION_NAME, 'skit_consent_sanitize_options' );

    // 1) Setup — the fields every site must touch.
    add_settings_section(
        'skit_consent_setup_section',
        __( 'Setup', 'skit-consent' ),
        function() {
            echo '<p>' . esc_html__( 'First things first: link your legal pages and, if you like, enter tracking IDs.', 'skit-consent' ) . '</p>';
        },
        'skit_consent_settings'
    );

    $setup = array(
        'policy_url'  => array( __( 'Privacy policy URL', 'skit-consent' ), 'skit_consent_field_policy_url' ),
        'imprint_url' => array( __( 'Legal notice URL', 'skit-consent' ), 'skit_consent_field_imprint_url' ),
        'gtm_id'      => array( __( 'Google Tag Manager ID', 'skit-consent' ), 'skit_consent_field_gtm_id' ),
        'ga4_id'      => array( __( 'GA4 Measurement ID', 'skit-consent' ), 'skit_consent_field_ga4_id' ),
    );
    foreach ( $setup as $id => $field ) {
        add_settings_field( 'skit_consent_' . $id, $field[0], $field[1], 'skit_consent_settings', 'skit_consent_setup_section' );
    }

    // 2) Appearance.
    add_settings_section(
        'skit_consent_appearance_section',
        __( 'Banner appearance', 'skit-consent' ),
        function() { echo '<p>' . esc_html__( 'Template, position and colors of the banner.', 'skit-consent' ) . '</p>'; },
        'skit_consent_settings'
    );

    $appearance = array(
        'ui_template' => array( __( 'Banner template', 'skit-consent' ), 'skit_consent_field_ui_template' ),
        'ui_position' => array( __( 'Banner position', 'skit-consent' ), 'skit_consent_field_ui_position' ),
        'ui_scheme'   => array( __( 'Color scheme', 'skit-consent' ), 'skit_consent_field_ui_scheme' ),
        'ui_primary_color'    => array( __( 'Primary color', 'skit-consent' ), 'skit_consent_field_color_primary' ),
        'ui_text_color'       => array( __( 'Text color', 'skit-consent' ), 'skit_consent_field_color_text' ),
        'ui_background_color' => array( __( 'Background color', 'skit-consent' ), 'skit_consent_field_color_background' ),
        'show_branding'       => array( __( 'Branding note', 'skit-consent' ), 'skit_consent_field_show_branding' ),
    );
    foreach ( $appearance as $id => $field ) {
        add_settings_field( 'skit_consent_' . $id, $field[0], $field[1], 'skit_consent_settings', 'skit_consent_appearance_section' );
    }

    // 3) Texts.
    add_settings_section(
        'skit_consent_texts_section',
        __( 'Texts (UI)', 'skit-consent' ),
        function() { echo '<p>' . esc_html__( 'Adjust the texts shown in the cookie banner.', 'skit-consent' ) . '</p>'; },
        'skit_consent_settings'
    );

    $text_fields = array(
        'txt_title'          => __( 'Title', 'skit-consent' ),
        'txt_text'           => __( 'Description text', 'skit-consent' ),
        'txt_btn_accept_all' => __( '“Accept all” button', 'skit-consent' ),
        'txt_btn_reject_all' => __( '“Necessary only” button', 'skit-consent' ),
        'txt_btn_save'       => __( '“Save selection” button', 'skit-consent' ),
        'txt_btn_customize'  => __( '“Customize” button (opens the detail view)', 'skit-consent' ),
        'txt_back'           => __( '“Back” link in the detail view', 'skit-consent' ),
        'txt_link_policy'    => __( 'Privacy policy link text', 'skit-consent' ),
        'txt_link_imprint'   => __( 'Legal notice link text', 'skit-consent' ),
    );
    foreach ( $text_fields as $key => $label ) {
        add_settings_field( 'skit_consent_' . $key, $label, 'skit_consent_field_text_generic', 'skit_consent_settings', 'skit_consent_texts_section', array( 'key' => $key ) );
    }

    // 4) Category texts.
    add_settings_section(
        'skit_consent_categories_section',
        __( 'Categories', 'skit-consent' ),
        function() { echo '<p>' . esc_html__( 'Category labels and descriptions. Note: the banner only shows categories that are actually in use, meaning those with active services (“Services & Blocker” tab) or a tracking ID.', 'skit-consent' ) . '</p>'; },
        'skit_consent_settings'
    );

    $cat_labels = array(
        'lbl_necessary'  => __( 'Label: Necessary', 'skit-consent' ),
        'lbl_analytics'  => __( 'Label: Statistics', 'skit-consent' ),
        'lbl_marketing'  => __( 'Label: Marketing', 'skit-consent' ),
        'lbl_functional' => __( 'Label: Functional', 'skit-consent' ),
        'lbl_exempt'     => __( 'Label: Without consent', 'skit-consent' ),
    );
    foreach ( $cat_labels as $key => $label ) {
        add_settings_field( 'skit_consent_' . $key, $label, 'skit_consent_field_text_generic', 'skit_consent_settings', 'skit_consent_categories_section', array( 'key' => $key ) );
    }

    $cat_descs = array(
        'desc_necessary'  => __( 'Description: Necessary', 'skit-consent' ),
        'desc_analytics'  => __( 'Description: Statistics', 'skit-consent' ),
        'desc_marketing'  => __( 'Description: Marketing', 'skit-consent' ),
        'desc_functional' => __( 'Description: Functional', 'skit-consent' ),
        'desc_exempt'     => __( 'Description: Without consent', 'skit-consent' ),
    );
    foreach ( $cat_descs as $key => $label ) {
        add_settings_field( 'skit_consent_' . $key, $label, 'skit_consent_field_textarea_generic', 'skit_consent_settings', 'skit_consent_categories_section', array( 'key' => $key ) );
    }

    // 5) Revoke access — how visitors re-open their preferences.
    add_settings_section(
        'skit_consent_revoke_section',
        __( 'Withdrawing consent & reopening', 'skit-consent' ),
        function() { echo '<p>' . esc_html__( 'Visitors must be able to change their consent at any time. The floating button and the footer link are there for that.', 'skit-consent' ) . '</p>'; },
        'skit_consent_settings'
    );

    $revoke = array(
        'show_fab'    => array( __( 'Show floating button', 'skit-consent' ), 'skit_consent_field_show_fab' ),
        'fab_label'   => array( __( 'Button label', 'skit-consent' ), 'skit_consent_field_fab_label' ),
        'fab_position'=> array( __( 'Floating button position', 'skit-consent' ), 'skit_consent_field_fab_position' ),
        'fab_style'   => array( __( 'Floating button style', 'skit-consent' ), 'skit_consent_field_fab_style' ),
        'fab_avatar'  => array( __( 'Floating button avatar', 'skit-consent' ), 'skit_consent_field_fab_avatar' ),
        'fab_color'   => array( __( 'Button color', 'skit-consent' ), 'skit_consent_field_fab_color' ),
        'show_footer_link' => array( __( 'Show footer link', 'skit-consent' ), 'skit_consent_field_show_footer_link' ),
    );
    foreach ( $revoke as $id => $field ) {
        add_settings_field( 'skit_consent_' . $id, $field[0], $field[1], 'skit_consent_settings', 'skit_consent_revoke_section' );
    }

    // 6) Advanced — rarely touched, technical.
    add_settings_section(
        'skit_consent_advanced_section',
        __( 'Advanced', 'skit-consent' ),
        function() { echo '<p>' . esc_html__( 'Technical settings. You usually do not need to change these.', 'skit-consent' ) . '</p>'; },
        'skit_consent_settings'
    );

    $advanced = array(
        'consent_ttl_days' => array( __( 'Consent valid for (days)', 'skit-consent' ), 'skit_consent_field_consent_ttl' ),
        'consent_version'  => array( __( 'Consent version', 'skit-consent' ), 'skit_consent_field_consent_version' ),
        'storage_key' => array( __( 'Storage key', 'skit-consent' ), 'skit_consent_field_storage_key' ),
    );
    foreach ( $advanced as $id => $field ) {
        add_settings_field( 'skit_consent_' . $id, $field[0], $field[1], 'skit_consent_settings', 'skit_consent_advanced_section' );
    }
}
add_action( 'admin_init', 'skit_consent_admin_init' );

/**
 * Register the admin menu — a submenu under the Diviskit Agent menu when the
 * agent plugin is present (same pattern as Diviskit Pro), a standalone
 * top-level menu otherwise. The returned page hook is stored for the
 * enqueue guard because it differs per parent (diviskit_page_* /
 * toplevel_page_*).
 */
function skit_consent_admin_menu() {
    if ( class_exists( 'Diviskit_Agent' ) ) {
        $GLOBALS['skit_consent_page_hook'] = add_submenu_page(
            'diviskit',
            __( 'Skit Consent', 'skit-consent' ),
            __( 'Consent', 'skit-consent' ),
            'manage_options',
            'skit_consent_settings',
            'skit_consent_render_settings_page'
        );
    } else {
        $GLOBALS['skit_consent_page_hook'] = add_menu_page(
            __( 'Skit Consent', 'skit-consent' ),
            __( 'Skit Consent', 'skit-consent' ),
            'manage_options',
            'skit_consent_settings',
            'skit_consent_render_settings_page',
            skit_consent_menu_icon(),
            82
        );
    }
}
add_action( 'admin_menu', 'skit_consent_admin_menu' );

/**
 * Diviskit mark as the standalone top-level menu icon — same recoloring
 * trick as in Diviskit Agent/Pro (admin chrome expects light glyphs).
 */
function skit_consent_menu_icon() {
    $svg_path = SKIT_CONSENT_PATH . 'assets/diviskit-mark.svg';
    if ( is_readable( $svg_path ) ) {
        $svg = file_get_contents( $svg_path );
        if ( false !== $svg ) {
            return 'data:image/svg+xml;base64,' . base64_encode( str_replace( 'fill="black"', 'fill="#f0f0f1"', $svg ) );
        }
    }
    return 'dashicons-shield-alt';
}

function skit_consent_admin_assets( $hook ) {
    if ( empty( $GLOBALS['skit_consent_page_hook'] ) || $GLOBALS['skit_consent_page_hook'] !== $hook ) {
        return;
    }
    wp_enqueue_style( 'wp-color-picker' );
    wp_enqueue_style( 'skit-consent-diviskit-admin', SKIT_CONSENT_URL . 'assets/diviskit-admin.css', array( 'dashicons' ), SKIT_CONSENT_VERSION );
    wp_enqueue_style( 'skit-consent', SKIT_CONSENT_URL . 'assets/consent.css', array(), SKIT_CONSENT_VERSION );
    wp_enqueue_style( 'skit-consent-admin', SKIT_CONSENT_URL . 'assets/admin.css', array( 'skit-consent-diviskit-admin' ), SKIT_CONSENT_VERSION );
    wp_enqueue_media();
    wp_enqueue_script( 'skit-consent-admin', SKIT_CONSENT_URL . 'assets/admin.js', array( 'wp-color-picker', 'jquery' ), SKIT_CONSENT_VERSION, true );
    // Mirror the banner: own consent storage under "Notwendig", exempt
    // services in a locked row right after it.
    $prev_cats = skit_consent_used_categories();
    $prev_svcs = skit_consent_services_by_category();
    $own       = skit_consent_own_storage_entry();
    $prev_svcs['necessary'] = array( 'skit_consent_storage' => $own['label'] )
        + ( isset( $prev_svcs['necessary'] ) ? $prev_svcs['necessary'] : array() );
    $exempt = wp_list_pluck( skit_consent_exempt_services(), 'label' );
    if ( $exempt ) {
        $prev_svcs['exempt'] = $exempt;
        array_splice( $prev_cats, 1, 0, array( 'exempt' ) );
    }
    wp_localize_script( 'skit-consent-admin', 'DKC_ADMIN', array(
        'categories'    => $prev_cats,
        'servicesByCat' => $prev_svcs,
        'defaults'      => skit_consent_get_default_options(),
        'i18n'          => array(
            'alwaysActive' => __( 'Always active', 'skit-consent' ),
            /* translators: %s: label of the customize button */
            'detailView'   => __( 'Detail view (after clicking “%s”)', 'skit-consent' ),
            /* translators: %s: diviskit.com */
            'productBy'    => __( 'Skit Consent – a product by %s', 'skit-consent' ),
            'chooseAvatar' => __( 'Choose avatar', 'skit-consent' ),
            'use'          => __( 'Use', 'skit-consent' ),
        ),
    ) );
}
add_action( 'admin_enqueue_scripts', 'skit_consent_admin_assets' );

/**
 * Plugins list: direct links to setup + settings.
 */
function skit_consent_action_links( $links ) {
    $url = admin_url( 'admin.php?page=skit_consent_settings' );
    array_unshift( $links,
        '<a href="' . esc_url( $url . '&tab=start' ) . '">' . esc_html__( 'Getting started', 'skit-consent' ) . '</a>',
        '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'skit-consent' ) . '</a>'
    );
    return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( SKIT_CONSENT_PATH . 'skit-consent.php' ), 'skit_consent_action_links' );

/**
 * One-time notice after activation pointing at the first-steps tab.
 */
function skit_consent_activation_notice() {
    if ( ! get_transient( 'skit_consent_activated' ) || ! current_user_can( 'manage_options' ) ) {
        return;
    }
    delete_transient( 'skit_consent_activated' );
    printf(
        '<div class="notice notice-success is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
        esc_html__( 'Skit Consent is active.', 'skit-consent' ),
        esc_url( admin_url( 'admin.php?page=skit_consent_settings&tab=start' ) ),
        esc_html__( 'Set it up in a few steps →', 'skit-consent' )
    );
}
add_action( 'admin_notices', 'skit_consent_activation_notice' );

/* ==========================================================================
   SETTINGS PAGE (tabs)
   ========================================================================== */

function skit_consent_render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $tabs = array(
        'start'    => __( 'Getting started', 'skit-consent' ),
        'settings' => __( 'Settings', 'skit-consent' ),
        'services' => __( 'Services & Blocker', 'skit-consent' ),
        'log'      => __( 'Consent log', 'skit-consent' ),
    );
    // Pro builds register extra tabs here (e.g. 'automation'); their
    // content renders via do_action( "skit_consent_admin_tab_{$tab}" ).
    $tabs = apply_filters( 'skit_consent_admin_tabs', $tabs );
    // Edition check, not instance(): the direct-download free build also
    // registers a license client, but only for anonymous updates.
    if ( 'pro' === SKIT_CONSENT_EDITION ) {
        $tabs['license'] = __( 'License', 'skit-consent' );
        $tabs['support'] = __( 'Support', 'skit-consent' );
    } else {
        // Free builds: the upsell tab replaces license + support.
        $tabs['pro'] = __( 'Pro', 'skit-consent' );
    }
    $tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'start';
    if ( ! isset( $tabs[ $tab ] ) ) {
        $tab = 'start';
    }
    ?>
    <div class="wrap">
        <h1 class="screen-reader-text"><?php echo esc_html( get_admin_page_title() ); ?></h1>
        <div class="diviskit-admin">
            <header class="diviskit-header">
                <div>
                    <div class="diviskit-brand">
                        <img src="<?php echo esc_url( SKIT_CONSENT_URL . 'assets/diviskit-wordmark.svg' ); ?>" alt="<?php esc_attr_e( 'Diviskit', 'skit-consent' ); ?>" width="166" height="42" />
                        <span class="diviskit-edition"><?php esc_html_e( 'Consent', 'skit-consent' ); ?></span>
                    </div>
                    <p><?php esc_html_e( 'GDPR consent banner, content blocker & Google Consent Mode v2', 'skit-consent' ); ?></p>
                </div>
                <a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer" class="button"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><?php esc_html_e( 'Test banner', 'skit-consent' ); ?></a>
            </header>
            <nav class="diviskit-nav" aria-label="<?php esc_attr_e( 'Skit Consent pages', 'skit-consent' ); ?>">
                <?php foreach ( $tabs as $id => $label ) : ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=skit_consent_settings&tab=' . $id ) ); ?>"<?php if ( $tab === $id ) echo ' aria-current="page"'; ?>><?php echo esc_html( $label ); ?></a>
                <?php endforeach; ?>
            </nav>
            <div class="diviskit-content">
                <?php
                if ( 'settings' === $tab ) {
                    skit_consent_render_settings_tab();
                } elseif ( 'services' === $tab ) {
                    skit_consent_render_services_tab();
                } elseif ( 'log' === $tab ) {
                    skit_consent_render_log_tab();
                } elseif ( 'license' === $tab ) {
                    ?>
                    <section class="diviskit-card" aria-labelledby="dkc-license-title">
                        <h2 id="dkc-license-title"><?php esc_html_e( 'License', 'skit-consent' ); ?></h2>
                        <?php
                        if ( class_exists( 'Diviskit_License_Client' ) ) {
                            Diviskit_License_Client::instance( 'skit-consent' )?->render_license_panel();
                        }
                        ?>
                    </section>
                    <?php
                } elseif ( 'support' === $tab ) {
                    ?>
                    <section class="diviskit-card" aria-labelledby="dkc-support-title">
                        <h2 id="dkc-support-title"><?php esc_html_e( 'Support', 'skit-consent' ); ?></h2>
                        <p class="diviskit-muted"><?php esc_html_e( 'Your direct line to Diviskit support. License key and version details are attached automatically.', 'skit-consent' ); ?></p>
                        <?php
                        if ( class_exists( 'Diviskit_Support_Client' ) ) {
                            Diviskit_Support_Client::instance( 'skit-consent' )?->render_support_panel();
                        }
                        ?>
                    </section>
                    <?php
                } elseif ( 'pro' === $tab ) {
                    skit_consent_render_pro_tab();
                } elseif ( 'start' !== $tab ) {
                    do_action( "skit_consent_admin_tab_{$tab}" );
                } else {
                    skit_consent_render_start_tab();
                }
                ?>
            </div>
        </div>
    </div>
    <?php
}

/* ---- Tab: Erste Schritte ---- */

function skit_consent_render_start_tab() {
    $opts     = skit_consent_get_options();
    $services = skit_consent_get_services();
    $active   = array_filter( $services, function ( $s ) { return ! empty( $s['enabled'] ); } );

    $steps = array(
        array(
            'done'  => ! empty( $opts['policy_url'] ) && ! empty( $opts['imprint_url'] ),
            'title' => __( 'Link your legal pages', 'skit-consent' ),
            'desc'  => __( 'Enter the URLs of your privacy policy and legal notice. They appear in the banner.', 'skit-consent' ),
            'link'  => 'settings',
        ),
        array(
            'done'     => ! empty( $opts['gtm_id'] ) || ! empty( $opts['ga4_id'] ),
            'optional' => true,
            'title'    => __( 'Add tracking (optional)', 'skit-consent' ),
            'desc'     => __( 'Enter a GTM or GA4 ID. The plugin sets up Google Consent Mode v2 with regional defaults automatically (EEA, UK, CH: denied until consent is given, granted elsewhere).', 'skit-consent' ),
            'link'     => 'settings',
        ),
        array(
            'done'  => ! empty( $opts['blocker_enabled'] ),
            'title' => __( 'Turn on the blocker', 'skit-consent' ),
            'desc'  => __( 'The blocker stops external content (YouTube, Google Maps, tracking scripts) from loading without consent. A notice with a “Load content” button takes its place.', 'skit-consent' ),
            'link'  => 'services',
        ),
        array(
            'done'  => ! empty( $active ),
            'title' => __( 'Check services', 'skit-consent' ),
            'desc'  => sprintf(
                /* translators: %d: number of active services */
                __( '%d services are active. Only enable what your website actually embeds.', 'skit-consent' ),
                count( $active )
            ),
            'link'  => 'services',
        ),
        array(
            'done'  => skit_consent_start_scan_clean(),
            'title' => __( 'Scan website', 'skit-consent' ),
            'desc'  => skit_consent_start_scan_desc(),
            'link'  => 'services',
        ),
        array(
            'done'  => true,
            'title' => __( 'Customize appearance', 'skit-consent' ),
            'desc'  => __( 'Template, colors and texts in the “Settings” tab, with live preview.', 'skit-consent' ),
            'link'  => 'settings',
        ),
        array(
            'done'  => skit_consent_log_count() > 0,
            'title' => __( 'Test & check the log', 'skit-consent' ),
            'desc'  => __( 'Open your website in a private window: the banner must appear, embedded content must be blocked and must load after “Accept all”. Every decision is recorded in the “Consent log” tab.', 'skit-consent' ),
            'link'  => 'log',
        ),
    );
    ?>
    <div class="diviskit-intro">
        <h2><?php esc_html_e( 'Getting started', 'skit-consent' ); ?></h2>
        <p><?php esc_html_e( 'These steps get your consent banner working. Check marks appear automatically once a step is done.', 'skit-consent' ); ?></p>
    </div>
    <div class="dkc-steps">
        <?php $i = 0; foreach ( $steps as $step ) : $i++; ?>
            <div class="dkc-step <?php echo $step['done'] ? 'is-done' : ''; ?>">
                <span class="dkc-step-num"><?php echo (int) $i; ?></span>
                <div class="dkc-step-body">
                    <h3>
                        <?php echo esc_html( $step['title'] ); ?>
                        <?php if ( $step['done'] ) : ?>
                            <span class="dkc-badge dkc-badge-ok"><?php esc_html_e( 'Done', 'skit-consent' ); ?></span>
                        <?php elseif ( ! empty( $step['optional'] ) ) : ?>
                            <span class="dkc-badge"><?php esc_html_e( 'Optional', 'skit-consent' ); ?></span>
                        <?php else : ?>
                            <span class="dkc-badge dkc-badge-todo"><?php esc_html_e( 'To do', 'skit-consent' ); ?></span>
                        <?php endif; ?>
                    </h3>
                    <p><?php echo esc_html( $step['desc'] ); ?></p>
                    <a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=skit_consent_settings&tab=' . $step['link'] ) ); ?>">
                        <?php esc_html_e( 'Open', 'skit-consent' ); ?>
                    </a>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="dkc-step">
            <span class="dkc-step-num">?</span>
            <div class="dkc-step-body">
                <h3><?php esc_html_e( 'Help & docs', 'skit-consent' ); ?></h3>
                <p><?php esc_html_e( 'The full guide is available at diviskit.com/en/docs/skit-consent/. It also covers setting up Google Tag Manager and frequently asked questions.', 'skit-consent' ); ?></p>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Start-tab scan step: done when a scan ran and found nothing actionable
 * (no known-but-disabled services, no unknown hosts).
 */
function skit_consent_start_scan_clean() {
    $scan = skit_consent_scan_results();
    if ( empty( $scan['hosts'] ) || ! is_array( $scan['hosts'] ) ) {
        return false;
    }
    $groups = skit_consent_scan_group( $scan['hosts'] );
    return empty( $groups['suggested'] ) && empty( $groups['unknown'] );
}

function skit_consent_start_scan_desc() {
    $scan = skit_consent_scan_results();
    if ( empty( $scan['hosts'] ) ) {
        return __( 'The scanner finds external services in your content (including Divi) automatically, locally and without a cloud.', 'skit-consent' );
    }
    $groups = skit_consent_scan_group( $scan['hosts'] );
    $todo   = count( $groups['suggested'] ) + count( $groups['unknown'] );
    if ( ! $todo ) {
        return __( 'Last scan: no unrecognized or disabled services found.', 'skit-consent' );
    }
    return sprintf(
        /* translators: %d: number of actionable scan findings */
        __( 'Last scan: %d open finding(s). Enable recognized services or check unknown hosts.', 'skit-consent' ),
        $todo
    );
}

/* ---- Tab: Einstellungen ---- */

function skit_consent_render_settings_tab() {
    ?>
    <div class="dkc-settings-grid">
        <div class="dkc-settings-form">
            <form method="post" action="options.php">
                <input type="hidden" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[_form]" value="settings" />
                <?php
                    settings_fields( 'skit_consent_settings_group' );
                    do_settings_sections( 'skit_consent_settings' );
                    submit_button();
                ?>
            </form>
        </div>
        <aside class="dkc-settings-preview">
            <div class="dkc-preview-card">
                <h2><?php esc_html_e( 'Live preview', 'skit-consent' ); ?></h2>
                <p class="description"><?php esc_html_e( 'Updates with every change, even before you save.', 'skit-consent' ); ?></p>
                <div id="skit-consent-admin-preview"></div>
            </div>
        </aside>
    </div>
    <?php
}

/* ---- Tab: Dienste & Blocker ---- */

function skit_consent_render_services_tab() {
    $opts     = skit_consent_get_options();
    $services = skit_consent_get_services();
    $cats     = array(
        'functional' => $opts['lbl_functional'],
        'analytics'  => $opts['lbl_analytics'],
        'marketing'  => $opts['lbl_marketing'],
    );

    settings_errors();

    foreach ( array(
        'scanned' => __( 'Scan complete. Results are below.', 'skit-consent' ),
        'deleted' => __( 'Custom service deleted.', 'skit-consent' ),
    ) as $key => $msg ) {
        if ( isset( $_GET[ $key ] ) ) {
            printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $msg ) );
        }
    }
    if ( isset( $_GET['applied'] ) ) {
        $n = (int) $_GET['applied'];
        printf(
            '<div class="notice %s is-dismissible"><p>%s</p></div>',
            $n ? 'notice-success' : 'notice-warning',
            esc_html( $n
                /* translators: %d: number of enabled services */
                ? sprintf( _n( '%d service enabled.', '%d services enabled.', $n, 'skit-consent' ), $n )
                : __( 'Nothing selected, so no services were enabled.', 'skit-consent' ) )
        );
    }
    if ( isset( $_GET['adopted'] ) ) {
        $n = (int) $_GET['adopted'];
        printf(
            '<div class="notice %s is-dismissible"><p>%s</p></div>',
            $n ? 'notice-success' : 'notice-warning',
            esc_html( $n
                /* translators: %d: number of adopted hosts */
                ? sprintf( _n( '%d host added as a service and enabled.', '%d hosts added as services and enabled.', $n, 'skit-consent' ), $n )
                : __( 'Nothing added. No hosts were selected or they are already assigned.', 'skit-consent' ) )
        );
    }

    // Nothing enabled yet: the granular default needs a scan (or manual
    // checkboxes) before the blocker touches anything — say so plainly.
    if ( ! array_filter( $services, function ( $s ) { return ! empty( $s['enabled'] ) || ! empty( $s['exempt'] ); } ) ) {
        printf(
            '<div class="notice notice-info"><p>%s</p></div>',
            esc_html__( 'No service is active yet. The blocker only works once services are enabled. The website scan above automatically suggests the services your site really embeds.', 'skit-consent' )
        );
    }

    skit_consent_render_scan_section();
    ?>
    <form method="post" action="options.php">
        <input type="hidden" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[_form]" value="services" />
        <?php settings_fields( 'skit_consent_settings_group' ); ?>

        <h2><?php esc_html_e( 'Content blocker', 'skit-consent' ); ?></h2>
        <table class="form-table" role="presentation"><tbody>
        <tr>
            <th scope="row"><?php esc_html_e( 'Blocker active', 'skit-consent' ); ?></th>
            <td>
                <label>
                    <input type="checkbox" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[blocker_enabled]" value="1" <?php checked( ! empty( $opts['blocker_enabled'] ) ); ?> />
                    <?php esc_html_e( 'Block external scripts and embeds until consent is given', 'skit-consent' ); ?>
                </label>
                <p class="description">
                    <?php esc_html_e( 'Replaces recognized iframes (YouTube, maps …) with a placeholder and a “Load content” button, and holds back recognized scripts until their category is allowed. Works with page caches too.', 'skit-consent' ); ?>
                </p>
                <label>
                    <input type="checkbox" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[service_toggles]" value="1" <?php checked( ! empty( $opts['service_toggles'] ) ); ?> />
                    <?php esc_html_e( 'Offer a choice per service in the banner', 'skit-consent' ); ?>
                </label>
                <p class="description">
                    <?php esc_html_e( 'Visitors can expand categories and allow individual services (e.g. only YouTube, not Spotify). Off = category switches only.', 'skit-consent' ); ?>
                </p>
            </td>
        </tr>
        </tbody></table>

        <h2><?php esc_html_e( 'Services', 'skit-consent' ); ?></h2>
        <p class="description"><?php esc_html_e( 'Only enable services your website embeds. Status “Consent”: the blocker holds the service back until its category is allowed. Status “Without consent”: the service always runs and is only disclosed in the banner. Use this only for services without cookies or device access (e.g. cookieless Matomo). Details (provider, purpose, cookies) appear in the banner and in the service declaration ([skit_consent_services]).', 'skit-consent' ); ?></p>
        <table class="widefat striped dkc-services-table">
            <thead><tr>
                <th style="width:170px;"><?php esc_html_e( 'Status', 'skit-consent' ); ?></th>
                <th><?php esc_html_e( 'Service', 'skit-consent' ); ?></th>
                <th><?php esc_html_e( 'Detects', 'skit-consent' ); ?></th>
                <th style="width:180px;"><?php esc_html_e( 'Category', 'skit-consent' ); ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ( $services as $id => $svc ) : ?>
                <tr>
                    <td>
                        <?php $mode = ! empty( $svc['enabled'] ) ? 'consent' : ( ! empty( $svc['exempt'] ) ? 'exempt' : 'off' ); ?>
                        <select name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[services][<?php echo esc_attr( $id ); ?>][mode]">
                            <option value="off" <?php selected( $mode, 'off' ); ?>><?php esc_html_e( 'Off', 'skit-consent' ); ?></option>
                            <option value="consent" <?php selected( $mode, 'consent' ); ?>><?php esc_html_e( 'Requires consent', 'skit-consent' ); ?></option>
                            <option value="exempt" <?php selected( $mode, 'exempt' ); ?>><?php esc_html_e( 'Without consent', 'skit-consent' ); ?></option>
                        </select>
                    </td>
                    <td>
                        <strong><?php echo esc_html( $svc['label'] ); ?></strong>
                        <?php if ( ! empty( $svc['hint'] ) ) : ?>
                            <br /><span class="description"><?php echo esc_html( $svc['hint'] ); ?></span>
                        <?php endif; ?>
                        <?php if ( ! empty( $svc['custom'] ) ) : ?>
                            <br /><a class="dkc-delete-service" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=skit_consent_delete_service&service=' . $id ), 'skit_consent_delete_service_' . $id ) ); ?>"
                                onclick="return confirm('<?php echo esc_js( __( 'Really delete this service?', 'skit-consent' ) ); ?>');"><?php esc_html_e( 'Delete', 'skit-consent' ); ?></a>
                        <?php endif; ?>
                        <?php if ( ! empty( $svc['provider'] ) || ! empty( $svc['purpose'] ) || ! empty( $svc['cookies'] ) ) : ?>
                        <details class="dkc-svc-meta">
                            <summary><?php esc_html_e( 'Details', 'skit-consent' ); ?></summary>
                            <dl>
                                <?php if ( ! empty( $svc['provider'] ) ) : ?>
                                    <dt><?php esc_html_e( 'Provider', 'skit-consent' ); ?></dt><dd><?php echo esc_html( $svc['provider'] ); ?></dd>
                                <?php endif; ?>
                                <?php if ( ! empty( $svc['purpose'] ) ) : ?>
                                    <dt><?php esc_html_e( 'Purpose', 'skit-consent' ); ?></dt><dd><?php echo esc_html( $svc['purpose'] ); ?></dd>
                                <?php endif; ?>
                                <?php if ( ! empty( $svc['policy_url'] ) ) : ?>
                                    <dt><?php esc_html_e( 'Privacy', 'skit-consent' ); ?></dt>
                                    <dd><a href="<?php echo esc_url( $svc['policy_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $svc['policy_url'] ); ?></a></dd>
                                <?php endif; ?>
                                <?php if ( ! empty( $svc['cookies'] ) ) : ?>
                                    <dt><?php esc_html_e( 'Cookies', 'skit-consent' ); ?></dt>
                                    <dd><?php echo esc_html( implode( ', ', wp_list_pluck( $svc['cookies'], 'name' ) ) ); ?></dd>
                                <?php endif; ?>
                            </dl>
                        </details>
                        <?php endif; ?>
                    </td>
                    <td><code><?php echo esc_html( implode( ', ', $svc['types'] ) ); ?></code></td>
                    <td>
                        <select name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[services][<?php echo esc_attr( $id ); ?>][category]">
                            <?php foreach ( $cats as $ckey => $clabel ) : ?>
                                <option value="<?php echo esc_attr( $ckey ); ?>" <?php selected( $svc['category'], $ckey ); ?>><?php echo esc_html( $clabel ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <h2><?php esc_html_e( 'Add a custom service', 'skit-consent' ); ?></h2>
        <p class="description"><?php esc_html_e( 'For services that are not in the list. The host pattern is a regular expression without delimiters, e.g. <code>(player\\.example\\.com)</code>. It is matched against the host and path of the URL.', 'skit-consent' ); ?></p>
        <table class="form-table" role="presentation"><tbody>
        <tr>
            <th scope="row"><?php esc_html_e( 'Name & pattern', 'skit-consent' ); ?></th>
            <td>
                <input type="text" class="regular-text" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[new_service][label]" placeholder="<?php esc_attr_e( 'Service name, e.g. “Matomo”', 'skit-consent' ); ?>" />
                <input type="text" class="regular-text" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[new_service][pattern]" placeholder="(matomo\.example\.com)" />
            </td>
        </tr>
        <tr>
            <th scope="row"><?php esc_html_e( 'Blocks', 'skit-consent' ); ?></th>
            <td>
                <label><input type="checkbox" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[new_service][types][]" value="iframe" checked /> iframe</label>
                <label style="margin-left:12px;"><input type="checkbox" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[new_service][types][]" value="script" /> script</label>
                <label style="margin-left:12px;"><input type="checkbox" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[new_service][types][]" value="link" /> link (Stylesheet)</label>
            </td>
        </tr>
        <tr>
            <th scope="row"><?php esc_html_e( 'Category', 'skit-consent' ); ?></th>
            <td>
                <select name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[new_service][category]">
                    <?php foreach ( $cats as $ckey => $clabel ) : ?>
                        <option value="<?php echo esc_attr( $ckey ); ?>"><?php echo esc_html( $clabel ); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
        <tr>
            <th scope="row"><?php esc_html_e( 'Provider & purpose', 'skit-consent' ); ?></th>
            <td>
                <input type="text" class="regular-text" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[new_service][provider]" placeholder="<?php esc_attr_e( 'Provider (company, address)', 'skit-consent' ); ?>" /><br />
                <input type="url" class="regular-text" style="margin-top:6px;" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[new_service][policy_url]" placeholder="https://…/datenschutz" /><br />
                <input type="text" class="regular-text" style="margin-top:6px;" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[new_service][purpose]" placeholder="<?php esc_attr_e( 'Purpose, e.g. “Statistics without cookies”', 'skit-consent' ); ?>" />
            </td>
        </tr>
        </tbody></table>
        <?php submit_button(); ?>
    </form>

    <?php
    // Pro additions (e.g. the service template library) render here —
    // outside the options form because they post to admin-post.php.
    do_action( 'skit_consent_services_tab_extra' );
    ?>

    <hr />
    <h2><?php esc_html_e( 'Block your own scripts (for developers)', 'skit-consent' ); ?></h2>
    <p class="description">
        <?php esc_html_e( 'You can block scripts that are not in the list manually:', 'skit-consent' ); ?>
        <code>&lt;script type="text/plain" data-dkc-category="marketing" data-dkc-src="https://…"&gt;&lt;/script&gt;</code>
        <?php esc_html_e( 'Inline scripts work the same way, without the src attribute. More services can be registered with the “skit_consent_services” filter.', 'skit-consent' ); ?>
    </p>
    <?php
}

/**
 * Scanner section at the top of the services tab: run button, last scan
 * time and grouped results (suggested / unknown / already enabled).
 */
function skit_consent_render_scan_section() {
    $scan  = skit_consent_scan_results();
    $hosts = isset( $scan['hosts'] ) && is_array( $scan['hosts'] ) ? $scan['hosts'] : array();
    $time  = isset( $scan['time'] ) ? (int) $scan['time'] : 0;
    $services = skit_consent_get_services();
    $opts     = skit_consent_get_options();
    $cats     = array(
        'functional' => $opts['lbl_functional'],
        'analytics'  => $opts['lbl_analytics'],
        'marketing'  => $opts['lbl_marketing'],
    );
    ?>
    <h2><?php esc_html_e( 'Website scan', 'skit-consent' ); ?></h2>
    <p class="description">
        <?php esc_html_e( 'The local scan searches your content (including Divi modules and Theme Builder layouts) and the rendered home page for external services, entirely on your server and without a cloud.', 'skit-consent' ); ?>
        <?php if ( function_exists( 'skit_consent_pro_next_scan' ) && skit_consent_pro_next_scan() ) : ?>
            <?php
                /* translators: %s: date and time */
                printf( esc_html__( 'Next automatic scan: %s', 'skit-consent' ), esc_html( skit_consent_pro_next_scan() ) ); ?>
        <?php else : ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=skit_consent_settings&tab=pro' ) ); ?>"><?php esc_html_e( 'With Skit Consent Pro the scan runs automatically every week and alerts you by email when new services appear.', 'skit-consent' ); ?></a>
        <?php endif; ?>
    </p>
    <p>
        <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=skit_consent_scan' ), 'skit_consent_scan' ) ); ?>">
            <?php esc_html_e( 'Scan now', 'skit-consent' ); ?>
        </a>
        <?php if ( $time ) : ?>
            <span class="description" style="margin-left:10px;">
                <?php
                /* translators: %s: date and time */
                printf( esc_html__( 'Last scan: %s', 'skit-consent' ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ) ); ?>
            </span>
        <?php endif; ?>
    </p>
    <?php
    if ( ! $hosts ) {
        echo '<p class="description">' . esc_html__( 'No scan results yet. Start the scan to detect embedded services.', 'skit-consent' ) . '</p>';
        return;
    }

    $groups = skit_consent_scan_group( $hosts );

    if ( $groups['suggested'] ) : ?>
        <h3><?php esc_html_e( 'Found, not active yet', 'skit-consent' ); ?></h3>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="skit_consent_apply_scan" />
            <?php wp_nonce_field( 'skit_consent_apply_scan' ); ?>
            <table class="widefat striped dkc-scan-table">
                <thead><tr>
                    <th style="width:40px;"></th>
                    <th><?php esc_html_e( 'Host', 'skit-consent' ); ?></th>
                    <th><?php esc_html_e( 'Recognized service', 'skit-consent' ); ?></th>
                    <th><?php esc_html_e( 'Sources', 'skit-consent' ); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ( $groups['suggested'] as $host => $h ) : $sid = $h['service']; ?>
                    <tr>
                        <td><input type="checkbox" name="enable[]" value="<?php echo esc_attr( $sid ); ?>" checked /></td>
                        <td><code><?php echo esc_html( $host ); ?></code></td>
                        <td><?php echo esc_html( isset( $services[ $sid ] ) ? $services[ $sid ]['label'] : $sid ); ?></td>
                        <td><span class="description"><?php echo esc_html( implode( ', ', array_slice( $h['sources'], 0, 3 ) ) ); ?><?php echo count( $h['sources'] ) > 3 ? ' …' : ''; ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p><button type="submit" class="button"><?php esc_html_e( 'Enable selected services', 'skit-consent' ); ?></button></p>
        </form>
    <?php endif;

    if ( $groups['unknown'] ) : ?>
        <h3><?php esc_html_e( 'Unknown third-party hosts', 'skit-consent' ); ?></h3>
        <p class="description"><?php esc_html_e( 'These hosts are embedded but not assigned to a service. Check whether they require consent. You can add selected hosts directly as custom services (blocks script/iframe/link; adjust the details in the service table afterwards).', 'skit-consent' ); ?></p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="skit_consent_adopt_hosts" />
            <?php wp_nonce_field( 'skit_consent_adopt_hosts' ); ?>
            <table class="widefat striped dkc-scan-table">
                <thead><tr>
                    <th style="width:40px;"></th>
                    <th><?php esc_html_e( 'Host', 'skit-consent' ); ?></th>
                    <th><?php esc_html_e( 'Sources', 'skit-consent' ); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ( $groups['unknown'] as $host => $h ) : ?>
                    <tr>
                        <td><input type="checkbox" name="hosts[]" value="<?php echo esc_attr( $host ); ?>" checked /></td>
                        <td><code><?php echo esc_html( $host ); ?></code></td>
                        <td><span class="description"><?php echo esc_html( implode( ', ', array_slice( $h['sources'], 0, 3 ) ) ); ?><?php echo count( $h['sources'] ) > 3 ? ' …' : ''; ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p>
                <label for="dkc-adopt-category" style="margin-right:6px;"><?php esc_html_e( 'Category', 'skit-consent' ); ?></label>
                <select name="category" id="dkc-adopt-category">
                    <?php foreach ( $cats as $ckey => $clabel ) : ?>
                        <option value="<?php echo esc_attr( $ckey ); ?>"><?php echo esc_html( $clabel ); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button" style="margin-left:8px;"><?php esc_html_e( 'Add selected hosts as services', 'skit-consent' ); ?></button>
            </p>
        </form>
    <?php endif;

    if ( $groups['enabled'] ) : ?>
        <details class="dkc-scan-enabled">
            <summary><?php
                /* translators: %d: number of hosts */
                printf( esc_html__( '%d recognized hosts are already assigned to active services', 'skit-consent' ), count( $groups['enabled'] ) ); ?></summary>
            <ul>
            <?php foreach ( $groups['enabled'] as $host => $h ) : $sid = $h['service']; ?>
                <li><code><?php echo esc_html( $host ); ?></code> → <?php echo esc_html( isset( $services[ $sid ] ) ? $services[ $sid ]['label'] : $sid ); ?></li>
            <?php endforeach; ?>
            </ul>
        </details>
    <?php endif;

    if ( ! $groups['suggested'] && ! $groups['unknown'] ) : ?>
        <p><span class="dkc-badge dkc-badge-ok"><?php esc_html_e( 'All clear. No unrecognized or disabled services found.', 'skit-consent' ); ?></span></p>
    <?php endif;
    echo '<hr />';
}

/* ---- Tab: Consent-Nachweis ---- */

function skit_consent_render_log_tab() {
    $entries = skit_consent_log_entries( 50 );
    $count   = skit_consent_log_count();
    // Pro hooks its statistics section in here; the free build shows a
    // one-line pointer to the Pro tab instead.
    if ( has_action( 'skit_consent_log_tab_extra' ) ) {
        do_action( 'skit_consent_log_tab_extra' );
    } else {
        echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=skit_consent_settings&tab=pro' ) ) . '">'
            . esc_html__( 'Opt-in statistics per category and service are part of Skit Consent Pro.', 'skit-consent' )
            . '</a></p>';
    }
    ?>
    <h2><?php esc_html_e( 'Consent log', 'skit-consent' ); ?></h2>
    <p class="description">
        <?php
        printf(
            /* translators: %d: total number of stored consent records */
            esc_html__( '%d consents logged. Stored are an anonymous consent ID, the selected categories, the consent version and the time. No IP addresses or other personal data.', 'skit-consent' ),
            (int) $count
        );
        ?>
    </p>
    <p>
        <a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=skit_consent_export_log' ), 'skit_consent_export_log' ) ); ?>">
            <?php esc_html_e( 'Export CSV', 'skit-consent' ); ?>
        </a>
    </p>
    <?php if ( $entries ) : ?>
    <table class="widefat striped">
        <thead><tr>
            <th><?php esc_html_e( 'Time', 'skit-consent' ); ?></th>
            <th><?php esc_html_e( 'Consent ID', 'skit-consent' ); ?></th>
            <th><?php esc_html_e( 'Categories', 'skit-consent' ); ?></th>
            <th><?php esc_html_e( 'Version', 'skit-consent' ); ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ( $entries as $row ) :
            $cats = json_decode( $row['categories'], true );
            $granted = array();
            if ( is_array( $cats ) ) {
                foreach ( $cats as $k => $v ) {
                    if ( $v ) $granted[] = $k;
                }
            }
            ?>
            <tr>
                <td><?php echo esc_html( $row['created_at'] ); ?></td>
                <td><code><?php echo esc_html( substr( $row['consent_id'], 0, 8 ) ); ?>…</code></td>
                <td><?php echo esc_html( implode( ', ', $granted ) ); ?></td>
                <td><?php echo (int) $row['consent_version']; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else : ?>
        <p><?php esc_html_e( 'No consents logged yet.', 'skit-consent' ); ?></p>
    <?php endif;
}

/* ---- Tab: Pro (upsell — free build only) ---- */

/**
 * Shown instead of license/support when the store clients are absent
 * (wordpress.org build). Lists what the store build adds and explains the
 * upgrade path: the Pro zip replaces this plugin in place — settings and
 * consent records carry over unchanged.
 */
function skit_consent_render_pro_tab() {
    ?>
    <section class="diviskit-card" aria-labelledby="dkc-pro-title">
        <h2 id="dkc-pro-title"><?php esc_html_e( 'Skit Consent Pro', 'skit-consent' ); ?></h2>
        <p class="description">
            <?php esc_html_e( 'The free version covers everything you need to collect consent. Pro takes the ongoing work off your hands and makes the data useful:', 'skit-consent' ); ?>
        </p>
        <ul style="list-style:disc;padding-left:20px;">
            <li><?php esc_html_e( 'Weekly website scan in the background', 'skit-consent' ); ?></li>
            <li><?php esc_html_e( 'Email alert as soon as a new third-party host appears', 'skit-consent' ); ?></li>
            <li><?php esc_html_e( 'Consent statistics: opt-in rates per category and service', 'skit-consent' ); ?></li>
            <li><?php esc_html_e( 'License-managed updates right in the WordPress dashboard', 'skit-consent' ); ?></li>
            <li><?php esc_html_e( 'Priority support with a built-in ticket panel', 'skit-consent' ); ?></li>
        </ul>
        <p>
            <a class="button button-primary" href="<?php echo esc_url( skit_consent_purchase_url() ); ?>" target="_blank" rel="noopener noreferrer">
                <?php esc_html_e( 'Buy Skit Consent Pro', 'skit-consent' ); ?>
            </a>
        </p>
        <p class="description">
            <?php esc_html_e( 'After your purchase, upload the Pro ZIP under Plugins → Add New → Upload Plugin. WordPress replaces the free version, and all settings, services and the consent log are kept.', 'skit-consent' ); ?>
        </p>
    </section>
    <?php
}

/* ==========================================================================
   FIELD RENDER CALLBACKS
   ========================================================================== */

function skit_consent_field_gtm_id() {
    $opts = skit_consent_get_options();
    printf( '<input type="text" class="regular-text" name="%1$s[gtm_id]" value="%2$s" placeholder="GTM-XXXXXXX" />',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( $opts['gtm_id'] ) );
    echo '<p class="description">' . esc_html__( 'Optional. If set, the plugin loads GTM only after the Consent Mode update. Leave empty if you do not use Tag Manager.', 'skit-consent' ) . '</p>';
}

function skit_consent_field_ga4_id() {
    $opts = skit_consent_get_options();
    printf( '<input type="text" class="regular-text" name="%1$s[ga4_id]" value="%2$s" placeholder="G-XXXXXXXX" />',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( $opts['ga4_id'] ) );
    echo '<p class="description">' . esc_html__( 'Optional, only for GA4 without Tag Manager. If you use GTM, set it up there.', 'skit-consent' ) . '</p>';
}

function skit_consent_field_policy_url() {
    $opts = skit_consent_get_options();
    printf( '<input type="url" class="regular-text" name="%1$s[policy_url]" value="%2$s" placeholder="%3$s" />',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( $opts['policy_url'] ), esc_attr( home_url( '/datenschutz' ) ) );
    echo '<p class="description">' . esc_html__( 'Linked in the banner. The page must exist, the link is mandatory.', 'skit-consent' ) . '</p>';
}

function skit_consent_field_imprint_url() {
    $opts = skit_consent_get_options();
    printf( '<input type="url" class="regular-text" name="%1$s[imprint_url]" value="%2$s" placeholder="%3$s" />',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( $opts['imprint_url'] ), esc_attr( home_url( '/impressum' ) ) );
    echo '<p class="description">' . esc_html__( 'Linked in the banner. Mandatory for German websites (§ 5 DDG).', 'skit-consent' ) . '</p>';
}

function skit_consent_field_storage_key() {
    $opts = skit_consent_get_options();
    printf( '<input type="text" class="regular-text" name="%1$s[storage_key]" value="%2$s" />',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( $opts['storage_key'] ) );
    echo '<p class="description">' . esc_html__( 'localStorage key for the stored consent (lowercase letters, numbers and underscores only).', 'skit-consent' ) . '</p>';
}

function skit_consent_field_consent_ttl() {
    $opts = skit_consent_get_options();
    printf( '<input type="number" min="1" max="3650" class="small-text" name="%1$s[consent_ttl_days]" value="%2$s" />',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( (int) $opts['consent_ttl_days'] ) );
    echo '<p class="description">' . esc_html__( 'The banner is shown again after this period. Common: 180–365 days.', 'skit-consent' ) . '</p>';
}

function skit_consent_field_consent_version() {
    $opts = skit_consent_get_options();
    printf( '<input type="number" min="1" class="small-text" name="%1$s[consent_version]" value="%2$s" />',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( (int) $opts['consent_version'] ) );
    echo '<p class="description">' . esc_html__( 'Increase this to ask all visitors for consent again (e.g. after changing your privacy policy).', 'skit-consent' ) . '</p>';
}

function skit_consent_field_show_fab() {
    $opts = skit_consent_get_options();
    printf( '<label><input type="checkbox" name="%1$s[show_fab]" value="1" %2$s /> %3$s</label>',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), checked( ! empty( $opts['show_fab'] ), true, false ),
        esc_html__( 'Show floating button', 'skit-consent' ) );
    echo '<p class="description">' . esc_html__( 'Lets visitors change their consent at any time. This is required by law, so it is on by default.', 'skit-consent' ) . '</p>';
}

function skit_consent_field_fab_label() {
    $opts = skit_consent_get_options();
    printf( '<input type="text" class="regular-text" name="%1$s[fab_label]" value="%2$s" />',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( $opts['fab_label'] ) );
}

function skit_consent_field_fab_position() {
    $opts = skit_consent_get_options();
    $value = ( 'right' === $opts['fab_position'] ) ? 'right' : 'left';
    ?>
    <select name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[fab_position]">
        <option value="left" <?php selected( $value, 'left' ); ?>><?php esc_html_e( 'Left', 'skit-consent' ); ?></option>
        <option value="right" <?php selected( $value, 'right' ); ?>><?php esc_html_e( 'Right', 'skit-consent' ); ?></option>
    </select>
    <?php
}

function skit_consent_field_fab_style() {
    $opts  = skit_consent_get_options();
    $value = ( 'text' === $opts['fab_style'] ) ? 'text' : 'icon';
    ?>
    <select name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[fab_style]">
        <option value="icon" <?php selected( $value, 'icon' ); ?>><?php esc_html_e( 'Icon (small round cookie icon)', 'skit-consent' ); ?></option>
        <option value="text" <?php selected( $value, 'text' ); ?>><?php esc_html_e( 'Text (pill with label)', 'skit-consent' ); ?></option>
    </select>
    <p class="description"><?php esc_html_e( 'The label is kept as aria-label/tooltip. If an avatar is set, it is shown in the icon button.', 'skit-consent' ); ?></p>
    <?php
}

function skit_consent_field_show_branding() {
    $opts = skit_consent_get_options();
    printf( '<label><input type="checkbox" name="%1$s[show_branding]" value="1" %2$s /> %3$s</label>',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), checked( ! empty( $opts['show_branding'] ), true, false ),
        esc_html__( 'Show “Skit Consent – a product by diviskit.com” in the banner', 'skit-consent' ) );
}

function skit_consent_field_show_footer_link() {
    $opts = skit_consent_get_options();
    printf( '<label><input type="checkbox" name="%1$s[show_footer_link]" value="1" %2$s /> %3$s</label>',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), checked( ! empty( $opts['show_footer_link'] ), true, false ),
        esc_html__( 'Show a small footer link', 'skit-consent' ) );
}

function skit_consent_field_text_generic( $args ) {
    $opts = skit_consent_get_options();
    $key  = isset( $args['key'] ) ? $args['key'] : '';
    printf( '<input type="text" class="regular-text" name="%1$s[%2$s]" value="%3$s" />',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( $key ), esc_attr( isset( $opts[ $key ] ) ? $opts[ $key ] : '' ) );
}

function skit_consent_field_textarea_generic( $args ) {
    $opts = skit_consent_get_options();
    $key  = isset( $args['key'] ) ? $args['key'] : '';
    printf( '<textarea class="large-text" rows="3" name="%1$s[%2$s]">%3$s</textarea>',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( $key ), esc_textarea( isset( $opts[ $key ] ) ? $opts[ $key ] : '' ) );
}

function skit_consent_field_ui_template() {
    $opts  = skit_consent_get_options();
    $value = in_array( $opts['ui_template'], skit_consent_templates(), true ) ? $opts['ui_template'] : 'card';
    $templates = array(
        'bar'    => array( __( 'Bar', 'skit-consent' ),    __( 'Full-width bar', 'skit-consent' ) ),
        'card'   => array( __( 'Card', 'skit-consent' ),   __( 'Centered card at the edge', 'skit-consent' ) ),
        'modal'  => array( __( 'Modal', 'skit-consent' ),  __( 'Centered with overlay, blocks the page', 'skit-consent' ) ),
        'corner' => array( __( 'Corner', 'skit-consent' ), __( 'Small box in the corner', 'skit-consent' ) ),
    );
    ?>
    <div class="dkc-tpl-picker">
        <?php foreach ( $templates as $tpl => $t ) : ?>
        <label class="dkc-tpl-option">
            <input type="radio" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[ui_template]"
                   value="<?php echo esc_attr( $tpl ); ?>" <?php checked( $value, $tpl ); ?> />
            <span class="dkc-tpl-thumb dkc-tpl-thumb-<?php echo esc_attr( $tpl ); ?>"><i></i></span>
            <span class="dkc-tpl-name"><?php echo esc_html( $t[0] ); ?></span>
            <span class="dkc-tpl-desc"><?php echo esc_html( $t[1] ); ?></span>
        </label>
        <?php endforeach; ?>
    </div>
    <?php
}

function skit_consent_field_ui_position() {
    $opts  = skit_consent_get_options();
    $value = in_array( $opts['ui_position'], array( 'bottom', 'top' ), true ) ? $opts['ui_position'] : 'bottom';
    ?>
    <select name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[ui_position]">
        <option value="bottom" <?php selected( $value, 'bottom' ); ?>><?php esc_html_e( 'Bottom', 'skit-consent' ); ?></option>
        <option value="top" <?php selected( $value, 'top' ); ?>><?php esc_html_e( 'Top', 'skit-consent' ); ?></option>
    </select>
    <p class="description"><?php esc_html_e( 'Applies to the bar and card templates.', 'skit-consent' ); ?></p>
    <?php
}

function skit_consent_field_ui_scheme() {
    $opts  = skit_consent_get_options();
    $value = in_array( $opts['ui_scheme'], array( 'light', 'dark', 'auto' ), true ) ? $opts['ui_scheme'] : 'auto';
    ?>
    <select name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[ui_scheme]">
        <option value="auto" <?php selected( $value, 'auto' ); ?>><?php esc_html_e( 'Auto (system setting)', 'skit-consent' ); ?></option>
        <option value="light" <?php selected( $value, 'light' ); ?>><?php esc_html_e( 'Light', 'skit-consent' ); ?></option>
        <option value="dark" <?php selected( $value, 'dark' ); ?>><?php esc_html_e( 'Dark', 'skit-consent' ); ?></option>
    </select>
    <?php
}

function skit_consent_field_color_primary() {
    $opts = skit_consent_get_options();
    printf( '<input type="text" class="regular-text dkc-color" name="%1$s[ui_primary_color]" value="%2$s" placeholder="#1d4ed8" />',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( $opts['ui_primary_color'] ) );
}

function skit_consent_field_color_text() {
    $opts = skit_consent_get_options();
    printf( '<input type="text" class="regular-text dkc-color" name="%1$s[ui_text_color]" value="%2$s" placeholder="#111827" />',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( $opts['ui_text_color'] ) );
}

function skit_consent_field_color_background() {
    $opts = skit_consent_get_options();
    printf( '<input type="text" class="regular-text dkc-color" name="%1$s[ui_background_color]" value="%2$s" placeholder="#ffffff" />',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( $opts['ui_background_color'] ) );
}

function skit_consent_field_fab_avatar() {
    $opts = skit_consent_get_options();
    $id   = isset( $opts['fab_avatar_id'] ) ? (int) $opts['fab_avatar_id'] : 0;
    $url  = $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
    ?>
    <div id="dkc-fab-avatar-field">
        <div class="dkc-fab-avatar-preview" style="margin-bottom:8px;">
            <?php if ( $url ) : ?>
                <img src="<?php echo esc_url( $url ); ?>" alt="" style="width:48px;height:48px;border-radius:50%;object-fit:cover;border:1px solid #ccc;" />
            <?php else : ?>
                <span style="display:inline-block;width:48px;height:48px;border-radius:50%;background:#eee;border:1px dashed #ccc;"></span>
            <?php endif; ?>
        </div>
        <input type="hidden" name="<?php echo esc_attr( SKIT_CONSENT_OPTION_NAME ); ?>[fab_avatar_id]" value="<?php echo esc_attr( $id ); ?>" />
        <button type="button" class="button dkc-upload-avatar"><?php esc_html_e( 'Choose avatar', 'skit-consent' ); ?></button>
        <button type="button" class="button link-button dkc-remove-avatar" style="color:#b32d2e;margin-left:8px;" <?php disabled( ! $id ); ?>><?php esc_html_e( 'Remove', 'skit-consent' ); ?></button>
    </div>
    <?php
}

function skit_consent_field_fab_color() {
    $opts = skit_consent_get_options();
    printf( '<input type="text" class="regular-text dkc-color" name="%1$s[fab_color]" value="%2$s" placeholder="#1d4ed8" />',
        esc_attr( SKIT_CONSENT_OPTION_NAME ), esc_attr( $opts['fab_color'] ) );
    echo '<p class="description">' . esc_html__( 'Leave empty to use the banner’s primary color.', 'skit-consent' ) . '</p>';
}
