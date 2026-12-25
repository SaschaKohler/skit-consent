<?php
/**
 * Shared plumbing for Skit Consent Divi 5 modules.
 *
 * A concrete module declares —
 *
 *   const SLUG          = 'dkc/<name>';            // block name; module.json must match
 *   const CSS_CLASS     = 'dkc-divi-<name>';       // wrapper class (canvas + frontend)
 *   const SETTINGS_ATTR = '<name>Settings';        // its custom attribute group
 *
 * — and a static render_callback(); everything else (registration,
 * classnames, style/script-data processing, setting reads, placeholders and
 * the Module::render wrapper) is inherited. Modules whose decoration styles
 * cover more than the `module` attribute extend STYLE_ATTRS.
 *
 * All Divi-facing callbacks are static (Divi's convention); late static
 * binding keeps `static::` resolving to the concrete module class.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use ET\Builder\Framework\DependencyManagement\Interfaces\DependencyInterface;
use ET\Builder\FrontEnd\Module\Style;
use ET\Builder\Packages\Module\Layout\Components\ModuleElements\ModuleElements;
use ET\Builder\Packages\Module\Module;
use ET\Builder\Packages\Module\Options\Css\CssStyle;
use ET\Builder\Packages\ModuleLibrary\ModuleRegistration;

abstract class DKC_Divi_Module implements DependencyInterface {

    const YES = 'yes';
    const NO  = 'no';

    /**
     * Attribute names processed by module_styles()/module_script_data() and
     * rendered as style components on the VB canvas. 'module' is always
     * first; modules with styled elements add theirs (e.g. 'button').
     */
    const STYLE_ATTRS = array( 'module' );

    public function load(): void {
        $metadata = json_decode( file_get_contents( $this->module_dir() . '/module.json' ), true );
        if ( ! is_array( $metadata ) ) {
            return;
        }
        $metadata['render_callback'] = array( static::class, 'render_callback' );

        ModuleRegistration::register_module(
            $this->module_dir() . '/',
            $metadata
        );
    }

    /** Directory of the concrete module class (where its module.json lives). */
    protected function module_dir(): string {
        $reflection = new ReflectionClass( static::class );
        return dirname( $reflection->getFileName() );
    }

    public static function module_classnames( array $args ): void {
        $args['classnamesInstance']->add( static::CSS_CLASS );
    }

    public static function module_styles( array $args ): void {
        $attrs    = $args['attrs'];
        $elements = $args['elements'];

        $styles = array(
            $elements->style( array(
                'attrName'   => 'module',
                'styleProps' => array(
                    'disabledOn' => array(
                        'disabledModuleVisibility' => isset( $args['settings']['disabledModuleVisibility'] ) ? $args['settings']['disabledModuleVisibility'] : null,
                    ),
                ),
            ) ),
        );

        foreach ( static::STYLE_ATTRS as $attr_name ) {
            if ( 'module' !== $attr_name ) {
                $styles[] = $elements->style( array( 'attrName' => $attr_name ) );
            }
        }

        $styles[] = CssStyle::style( array(
            'selector' => $args['orderClass'],
            'attr'     => isset( $attrs['css'] ) ? $attrs['css'] : array(),
        ) );

        Style::add( array(
            'id'            => $args['id'],
            'name'          => $args['name'],
            'orderIndex'    => $args['orderIndex'],
            'storeInstance' => $args['storeInstance'],
            'styles'        => $styles,
        ) );
    }

    public static function module_script_data( array $args ): void {
        foreach ( static::STYLE_ATTRS as $attr_name ) {
            $args['elements']->script_data( array( 'attrName' => $attr_name ) );
        }
    }

    /**
     * Read one of the module's own settings from the D5 attribute tree.
     * Custom settings live at <settingsAttr>.decoration.<name>.desktop.value.
     * Fields the user touched in the VB are stored wrapped —
     * {theme: "dark"} instead of "dark" — so unwrap {name: value}.
     */
    protected static function setting( array $attrs, string $name, $default = '' ) {
        $group = static::SETTINGS_ATTR;
        $v     = isset( $attrs[ $group ]['decoration'][ $name ]['desktop']['value'] )
            ? $attrs[ $group ]['decoration'][ $name ]['desktop']['value']
            : $default;
        if ( is_array( $v ) && array_key_exists( $name, $v ) ) {
            $v = $v[ $name ];
        }
        return $v;
    }

    /** Wrap rendered content in Divi's module frame. */
    protected static function wrap( string $inner_content, array $attrs, ModuleElements $elements, WP_Block $block ): string {
        return Module::render( array(
            'attrs'               => $attrs,
            'elements'            => $elements,
            'id'                  => $block->parsed_block['id'],
            'name'                => $block->block_type->name,
            'moduleCategory'      => $block->block_type->category,
            'classnamesFunction'  => array( static::class, 'module_classnames' ),
            'stylesComponent'     => array( static::class, 'module_styles' ),
            'scriptDataComponent' => array( static::class, 'module_script_data' ),
            'tag'                 => 'div',
            'orderIndex'          => $block->parsed_block['orderIndex'],
            'storeInstance'       => $block->parsed_block['storeInstance'],
            'children'            => $inner_content,
        ) );
    }
}
