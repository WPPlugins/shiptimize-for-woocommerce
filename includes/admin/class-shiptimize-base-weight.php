<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Base class for all Shiptimize weight-based shipping methods.
 * Used with class_alias() — see ShiptimizeBaseFlatRate for rationale.
 * Only loaded when the Weight Based Shipping plugin is active.
 */
class ShiptimizeBaseWeightBased extends \Wbs\ShippingMethod {

    public $pickupbehaviour;
    public $has_pickup;

    protected $shiptimize_carrier;

    /**
     * class_alias() gives every carrier's shipping method the same underlying
     * class — get_class($this)/static::class always resolve to this base
     * class, never to the per-carrier alias name that was used to construct
     * it, so we can't use the class name to identify the carrier. Instead we
     * resolve it via $instance_id, which WooCommerce/WBS assigns per zone-
     * method and records (together with the method_id string we chose
     * ourselves, e.g. "shipping_shiptimize_30_weight") in
     * wp_woocommerce_shipping_zone_methods.
     *
     * Returns null when $instance_id is 0/absent. Discovery instances receive
     * the carrier directly; zone instances resolve it from the database.
     */
    protected static function _find_carrier( $instance_id ) {
        if ( ! $instance_id ) {
            return null;
        }

        $data_store = WC_Data_Store::load( 'shipping-zone' );
        $method     = $data_store->get_method( $instance_id );
        $method_id  = isset( $method->method_id ) ? $method->method_id : '';
        if ( ! $method_id || ! preg_match( '/^shipping_shiptimize_(\d+)/', $method_id, $m ) ) {
            return null;
        }
        $carrier_id = (int) $m[1];

        $carriers = json_decode( get_option( 'shiptimize_carriers' ) );
        if ( ! is_array( $carriers ) ) {
            return null;
        }
        foreach ( $carriers as $c ) {
            if ( (int) $c->Id === $carrier_id ) {
                return $c;
            }
        }
        return null;
    }

    public function __construct( $instance_id = 0, $carrier = null ) {
        if ( ! $carrier ) {
            $carrier = static::_find_carrier( $instance_id );
        }
        if ( ! $carrier ) {
            // instance_id = 0 means WooCommerce is probing the class during registration;
            // calling parent::__construct(0) triggers a WBS bug (false→array). Skip it.
            if ( $instance_id > 0 ) {
                parent::__construct( $instance_id );
            }
            return;
        }

        $this->shiptimize_carrier = $carrier;
        $this->instance_id        = absint( $instance_id );
        $this->id                 = 'shipping_shiptimize_' . $carrier->Id . '_weight';
        $this->plugin_id          = 'wbs';
        $this->has_pickup         = ShiptimizeShipping::is_carrier_pickup_able( $carrier );

        if ( defined( 'BPOST_BRAND' ) ) {
            $display_name             = trim( preg_replace( '/\b(shm|sml)\b/i', '', $carrier->Name ) );
            $this->title              = "{$display_name} for Weight Based Shipping";
            $this->method_title       = "{$display_name} for Weight Based Shipping";
            $this->method_description = "{$display_name} Weight Based Shipping";
        } else {
            $this->title              = "{$carrier->Name} for Weight Based Shipping";
            $this->method_title       = "shiptimize: {$carrier->Name} for Weight Based Shipping";
            $this->method_description = "shiptimize {$carrier->Name} Weight Based Shipping";
        }

        if ( ( defined( 'DPD_BRAND' ) && defined( 'SHIPTIMIZE_BRAND' ) && SHIPTIMIZE_BRAND === DPD_BRAND ) ) {
            $display_name = 'DPD Netherlands (Connect)';
            $this->title = preg_replace( '/\bDPD\b(?: Connect \(Netherlands\)| Netherlands \(Connect\))?/i', $display_name, $this->title );
            $this->method_title = preg_replace( '/(?:shiptimize:\s*)?\bDPD\b(?: Connect \(Netherlands\)| Netherlands \(Connect\))?/i', $display_name, $this->method_title );
            $this->method_description = preg_replace( '/(?:shiptimize\s*)?\bDPD\b(?: Connect \(Netherlands\)| Netherlands \(Connect\))?/i', $display_name, $this->method_description );
        }

        $this->supports = array( 'shipping-zones', 'instance-settings' );

        if ( $instance_id > 0 ) {
            $this->init_settings();
            $this->title = $this->get_option( 'title' ) ?: $this->title;
        }
    }

    public function get_option_key() {
        if ( ! $this->instance_id ) {
            return '';
        }
        return join( '_', array_filter( array( $this->plugin_id, $this->instance_id, 'config' ) ) );
    }

    public function get_admin_options_html() {
        global $shiptimize;

        $translate = function( $str ) { return $str; };
        if ( ! $shiptimize && class_exists( 'WooShiptimize' ) ) {
            $shiptimize = WooShiptimize::instance();
        }
        if ( $shiptimize ) {
            $translate = function( $str ) { global $shiptimize; return $shiptimize->translate( $str ); };
        }

        $carrier    = $this->shiptimize_carrier;
        $has_pickup = $this->has_pickup;

        // Build carrier JS object with empty OptionList (WBS JS does not use them).
        $carrier_for_js = clone $carrier;
        $carrier_for_js->ShowLogoOption = true;
        if ( isset( $carrier_for_js->OptionList ) ) {
            $carrier_for_js->OptionList = array();
        }

        $shiptimize_saved_options = get_option( 'wbs_' . $this->instance_id . '_shiptimize' );

        $pickup_behaviour_label = '';
        $pickup0 = $pickup1 = $pickup2 = '';
        $extraoptions = $translate( 'extraoptions' );
        $servicelevel = $translate( 'service_level' );

        if ( $has_pickup ) {
            $pickup_behaviour_label = $translate( 'pickupbehaviour' );
            $pickup0                = $translate( 'pickuppointbehavior0' );
            $pickup1                = $translate( 'pickuppointbehavior1' );
            $pickup2                = $translate( 'pickuppointbehavior2' );
        }

        $labels = $has_pickup
            ? array(
                'pickupbehaviour' => $pickup_behaviour_label,
                'pickup0'         => $pickup0,
                'pickup1'         => $pickup1,
                'pickup2'         => $pickup2,
                'extraoptions'    => $extraoptions,
                'servicelevel'    => $servicelevel,
            )
            : array(
                'extraoptions' => $extraoptions,
                'servicelevel' => $servicelevel,
            );

        $labels['showlogo'] = $translate( 'Show carrier logo' );
        $title_raw  = $this->get_option( 'title' ) ?: $this->title;
        $nonce      = wp_create_nonce( 'save_wbs_shipping_method_title' );
        $option_key = $this->get_option_key();

        ob_start();
        echo '<table class="form-table"><tbody><tr valign="top">'
            . '<th scope="row" class="titledesc"><label>' . esc_html( $translate( 'Method title' ) ) . '</label></th>'
            . '<td class="forminp">'
            . '<input type="text" id="shiptimize_wbs_title_' . absint( $this->instance_id ) . '" value="' . esc_attr( $title_raw ) . '" class="input-text regular-input" style="width:300px" />'
            . ' <button type="button" class="button button-primary shiptimize-save-wbs-title" data-option-key="' . esc_attr( $option_key ) . '" data-nonce="' . esc_attr( $nonce ) . '">' . esc_html( $translate( 'Save title' ) ) . '</button>'
            . ' <span class="shiptimize-title-saved" style="display:none;color:#46b450;margin-left:8px">&#10003; Saved</span>'
            . '</td>'
            . '</tr></tbody></table>';

        printf(
            '<div class="shiptimize-wbs-config" style="display:none" data-carrier="%1$s" data-extraoptions="%2$s" data-checkboxes="%3$s" data-labels="%4$s" data-options="%5$s"></div>',
            esc_attr( wp_json_encode( $carrier_for_js ) ),
            esc_attr( wp_json_encode( array() ) ),
            esc_attr( wp_json_encode( array() ) ),
            esc_attr( wp_json_encode( $labels ) ),
            esc_attr( wp_json_encode( $shiptimize_saved_options ) )
        );

        include( \Wbs\Plugin::instance()->meta->paths->tplFile );
        return ob_get_clean();
    }
}
