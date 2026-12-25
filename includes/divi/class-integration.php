<?php
/**
 * Skit Consent — Divi 5 integration.
 *
 * Registers the plugin's Divi module(s) with the Visual Builder dependency
 * tree, enqueues the editor scripts (module registration + picker icon)
 * and backfills block-parser defaults for renders outside Divi's own
 * pipeline. No-op on sites without Divi 5 — every entry point checks for
 * Divi's classes before loading module code.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use ET\Builder\Framework\DependencyManagement\DependencyTree;
use ET\Builder\Framework\DependencyManagement\Interfaces\DependencyInterface;
use ET\Builder\FrontEnd\BlockParser\BlockParserBlock;
use ET\Builder\FrontEnd\BlockParser\BlockParserStore;

class DKC_Divi_Integration {

    public static function init(): void {
        add_action(
            'divi_module_library_modules_dependency_tree',
            array( __CLASS__, 'register_modules' )
        );

        // App window: module registration + canvas preview styles.
        // The after_* hook runs AFTER Divi's own script loop, so the
        // divi-module-library/divi-module dependencies are registered by
        // then — on before_* they aren't yet and WP 6.9.1+ throws
        // "enqueued with unregistered dependencies".
        add_action(
            'divi_visual_builder_assets_after_enqueue_app_window_scripts',
            array( __CLASS__, 'editor_scripts' )
        );

        // Top window: picker icon (no-op without the vendored wp.hooks).
        add_action(
            'divi_visual_builder_assets_after_enqueue_top_window_scripts',
            array( __CLASS__, 'top_window_scripts' )
        );

        // Divi's render wrapper assumes its own block parser populated
        // parsed_block — backfill for renders outside that pipeline.
        add_filter( 'render_block_data', array( __CLASS__, 'parsed_block_defaults' ) );
    }

    /**
     * The module instances this plugin registers. Empty on non-Divi sites —
     * module classes implement Divi interfaces, so they are only safe to
     * load once Divi's autoloader exists.
     *
     * @return DKC_Divi_Module[]
     */
    public static function modules(): array {
        static $modules = null;

        if ( null === $modules ) {
            $modules = array();
            if ( ! interface_exists( DependencyInterface::class ) ) {
                return $modules;
            }

            require_once SKIT_CONSENT_PATH . 'includes/divi/class-base-module.php';
            foreach ( glob( SKIT_CONSENT_PATH . 'includes/divi/modules/*/module.php' ) as $file ) {
                require_once $file;
            }

            /**
             * Filter the list of Skit Consent module instances registered
             * with Divi.
             *
             * @param DKC_Divi_Module[] $modules
             */
            $modules = apply_filters( 'skit_consent_divi/modules', array(
                new DKC_Consent_Button_Module(),
            ) );
        }

        return $modules;
    }

    /** Block names of all registered modules (from each class's SLUG). */
    private static function module_slugs(): array {
        $slugs = array();
        foreach ( self::modules() as $module ) {
            $constant = get_class( $module ) . '::SLUG';
            if ( defined( $constant ) ) {
                $slugs[] = constant( $constant );
            }
        }
        return $slugs;
    }

    /**
     * Add Skit Consent modules to the Divi dependency tree.
     *
     * @param DependencyTree $dependency_tree
     */
    public static function register_modules( $dependency_tree ): void {
        foreach ( self::modules() as $module ) {
            $dependency_tree->add_dependency( $module );
        }
    }

    /**
     * Editor payload: every module's module.json, default attrs, style
     * attrs, css class and canvas preview kind — consumed by
     * assets/divi-editor.js to register the VB modules.
     */
    private static function editor_payload(): array {
        $modules = array();
        $strings = self::editor_strings();
        foreach ( self::modules() as $module ) {
            $dir      = dirname( ( new ReflectionClass( get_class( $module ) ) )->getFileName() );
            $metadata = json_decode( (string) file_get_contents( $dir . '/module.json' ), true );
            if ( ! is_array( $metadata ) ) {
                continue;
            }
            array_walk_recursive( $metadata, static function ( &$value ) use ( $strings ) {
                if ( is_string( $value ) && isset( $strings[ $value ] ) ) {
                    $value = $strings[ $value ];
                }
            } );

            $defaults = array();
            foreach ( $metadata['attributes'] ?? array() as $attr_name => $attr ) {
                if ( ! empty( $attr['default'] ) ) {
                    $defaults[ $attr_name ] = $attr['default'];
                }
            }

            $class     = get_class( $module );
            $modules[] = array(
                'metadata'    => $metadata,
                'defaults'    => $defaults,
                'cssClass'    => defined( $class . '::CSS_CLASS' ) ? constant( $class . '::CSS_CLASS' ) : '',
                'settingsAttr'=> defined( $class . '::SETTINGS_ATTR' ) ? constant( $class . '::SETTINGS_ATTR' ) : '',
                'styleAttrs'  => defined( $class . '::STYLE_ATTRS' ) ? constant( $class . '::STYLE_ATTRS' ) : array( 'module' ),
                'preview'     => defined( $class . '::PREVIEW' ) ? constant( $class . '::PREVIEW' ) : 'box',
                'previewNote' => defined( $class . '::PREVIEW_NOTE' ) ? ( $strings[ constant( $class . '::PREVIEW_NOTE' ) ] ?? constant( $class . '::PREVIEW_NOTE' ) ) : '',
            );
        }
        return array( 'modules' => $modules, 'fallbackLabel' => $strings['Cookie settings'] );
    }

    /** Texts from module.json (and PREVIEW_NOTE) shown in the Visual Builder. */
    private static function editor_strings(): array {
        return array(
            'Cookie settings' => __( 'Cookie settings', 'skit-consent' ),
            'Button: Background' => __( 'Button: Background', 'skit-consent' ),
            'Button: Border' => __( 'Button: Border', 'skit-consent' ),
            'Button: Shadow' => __( 'Button: Shadow', 'skit-consent' ),
            'Button: Spacing' => __( 'Button: Spacing', 'skit-consent' ),
            'Label' => __( 'Label', 'skit-consent' ),
            'Leave empty to use the floating button text from the plugin settings.' => __( 'Leave empty to use the floating button text from the plugin settings.', 'skit-consent' ),
            'Button style' => __( 'Button style', 'skit-consent' ),
            'Base variant. Fine-tune colors and borders under Design → Button.' => __( 'Base variant. Fine-tune colors and borders under Design → Button.', 'skit-consent' ),
            'Ghost (subtle)' => __( 'Ghost (subtle)', 'skit-consent' ),
            'Secondary' => __( 'Secondary', 'skit-consent' ),
            'Primary' => __( 'Primary', 'skit-consent' ),
            'Consent button' => __( 'Consent button', 'skit-consent' ),
            'Opens the consent window. Visitors can change or withdraw their consent here.' => __( 'Opens the consent window. Visitors can change or withdraw their consent here.', 'skit-consent' ),
        );
    }

    /** App-window assets: module editor + icons + canvas CSS. */
    public static function editor_scripts(): void {
        self::top_window_scripts();

        wp_enqueue_style(
            'skit-consent-divi-canvas',
            SKIT_CONSENT_URL . 'assets/divi-canvas.css',
            array(),
            SKIT_CONSENT_VERSION
        );

        // The localized payload lands on the icons handle (enqueued first),
        // so window.dkConsentDivi exists before the editor bundle runs.
        wp_localize_script( 'skit-consent-divi-icons', 'dkConsentDivi', self::editor_payload() );

        wp_enqueue_script(
            'skit-consent-divi-editor',
            SKIT_CONSENT_URL . 'assets/divi-editor.js',
            array( 'divi-module-library', 'divi-module', 'skit-consent-divi-icons' ),
            SKIT_CONSENT_VERSION,
            true
        );
    }

    /** Picker icon — safe to enqueue in either VB window. */
    public static function top_window_scripts(): void {
        // divi-vendor-wp-hooks only exists in the VB app window (gated by
        // is_vb_app_window() in Divi's AssetsUtility). Declaring it in the
        // top window leaves the dep unresolvable and trips WP 6.9.1's
        // unregistered-dependency notice. divi-icons.js no-ops when the
        // vendor globals are missing, so keep only deps that are actually
        // registered in this request — they exist purely for print order.
        $deps = array_values(
            array_filter(
                array( 'divi-vendor-wp-hooks', 'divi-vendor-react' ),
                static function ( $handle ) {
                    return wp_script_is( $handle, 'registered' );
                }
            )
        );

        wp_enqueue_script(
            'skit-consent-divi-icons',
            SKIT_CONSENT_URL . 'assets/divi-icons.js',
            $deps,
            SKIT_CONSENT_VERSION,
            true
        );
    }

    /**
     * Divi's ModuleRegistration render wrapper reads parsed_block['id'],
     * ['storeInstance'] and ['orderIndex'] — keys populated only when the
     * content went through Divi's own block parser. Anywhere else (REST
     * save/preview, do_blocks in isolation) the keys are absent and the
     * render fatals. Backfill safe defaults for our module blocks only.
     */
    public static function parsed_block_defaults( $parsed_block ) {
        static $module_names = null;
        if ( null === $module_names ) {
            // Without Divi's block parser there is nothing to backfill —
            // and loading module classes without Divi would fatal.
            $module_names = class_exists( BlockParserBlock::class ) ? self::module_slugs() : array();
        }

        if (
            ! $module_names
            || ! is_array( $parsed_block )
            || ! in_array( isset( $parsed_block['blockName'] ) ? $parsed_block['blockName'] : '', $module_names, true )
            || ! empty( $parsed_block['id'] )
        ) {
            return $parsed_block;
        }

        $parser_block = new BlockParserBlock(
            $parsed_block['blockName'],
            isset( $parsed_block['attrs'] ) ? $parsed_block['attrs'] : array(),
            isset( $parsed_block['innerBlocks'] ) ? $parsed_block['innerBlocks'] : array(),
            isset( $parsed_block['innerHTML'] ) ? $parsed_block['innerHTML'] : '',
            isset( $parsed_block['innerContent'] ) ? $parsed_block['innerContent'] : array(),
            null
        );
        BlockParserStore::add( $parser_block );

        $parsed_block['id']            = $parser_block->id;
        $parsed_block['storeInstance'] = $parser_block->storeInstance;
        $parsed_block['orderIndex']    = $parser_block->orderIndex;

        return $parsed_block;
    }
}
