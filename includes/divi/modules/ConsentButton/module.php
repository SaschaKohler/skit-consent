<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use ET\Builder\Packages\Module\Layout\Components\ModuleElements\ModuleElements;

/**
 * "Cookie-Einstellungen" — a native Divi 5 module that renders a button
 * re-opening the consent preferences (data-dkc-action="open"). Lets
 * editors drop a revoke-access button anywhere in a layout — footer,
 * privacy policy, imprint — styled with Divi's own button controls.
 */
class DKC_Consent_Button_Module extends DKC_Divi_Module {

    const SLUG          = 'dkc/consent-button';
    const CSS_CLASS     = 'dkc-divi-consent-button';
    const SETTINGS_ATTR = 'consentSettings';
    const STYLE_ATTRS   = array( 'module', 'button' );
    const PREVIEW       = 'button';
    const PREVIEW_NOTE  = 'Opens the consent window. Visitors can change or withdraw their consent here.';

    public static function render_callback(
        array $attrs,
        string $child_modules_content,
        WP_Block $block,
        ModuleElements $elements,
        array $default_printed_style_attrs
    ): string {
        $opts  = skit_consent_get_options();
        $label = sanitize_text_field( (string) self::setting( $attrs, 'label', '' ) );
        if ( '' === $label ) {
            $label = ! empty( $opts['fab_label'] ) ? $opts['fab_label'] : __( 'Cookie settings', 'skit-consent' );
        }
        $style = self::setting( $attrs, 'buttonStyle', 'ghost' );
        if ( ! in_array( $style, array( 'primary', 'secondary', 'ghost' ), true ) ) {
            $style = 'ghost';
        }

        $html = '<button type="button" class="dkc-btn dkc-btn-' . esc_attr( $style ) . '" data-dkc-action="open">'
            . esc_html( $label ) . '</button>';

        return self::wrap( $html, $attrs, $elements, $block );
    }
}
