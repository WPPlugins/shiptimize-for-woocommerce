<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'is_plugin_active' ) ) {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

/**
 * Base class for all Shiptimize flat-rate shipping methods.
 *
 * WooCommerce requires a unique class per shipping method. Rather than writing
 * PHP class files to disk at runtime (which WordPress.org prohibits under
 * Guideline 8), we register one named base class and then call class_alias()
 * for each carrier. The alias name is the class name WooCommerce expects;
 * the constructor reads which carrier it represents by matching that alias
 * name back against the shiptimize_carriers option.
 */
// _setup_form_fields() below writes $this->$prop for 'extraoptions{id}' where
// {id} is whatever option ids the live carrier API returns via
// getAllowedExtraOptions() — an open-ended set, not the small fixed list of
// $extraoptions55/$extraoptions73 properties declared below.
#[\AllowDynamicProperties]
class ShiptimizeBaseFlatRate extends WC_Shipping_Flat_Rate {

    public $extraoptions55;
    public $extraoptions73;
    public $fragile;
    public $sendinsured;
    public $activatepickup;
    public $extraoptions;
    public $pickupbehaviour;
    public $service_level;
    public $max_amount;
    public $options;
    public $has_pickup;

    protected $shiptimize_carrier;

    /**
     * class_alias() gives every carrier's shipping method the same underlying
     * class — get_class($this)/static::class always resolve to this base
     * class, never to the per-carrier alias name that was used to construct
     * it, so we can't use the class name to identify the carrier. Instead we
     * resolve it via $instance_id, which WooCommerce assigns per zone-method
     * and records (together with the method_id string we chose ourselves,
     * e.g. "shipping_shiptimize_30") in wp_woocommerce_shipping_zone_methods.
     *
     * Returns null when $instance_id is 0/absent. For method discovery the
     * registry passes the carrier directly to the constructor; real,
     * zone-attached instances resolve it from their genuine instance ID.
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
        global $shiptimize;

        if ( ! $carrier ) {
            $carrier = static::_find_carrier( $instance_id );
        }
        if ( ! $carrier ) {
            parent::__construct( $instance_id );
            return;
        }

        $this->shiptimize_carrier = $carrier;
        $this->instance_id        = absint( $instance_id );
        $this->id                 = 'shipping_shiptimize_' . $carrier->Id;
        $this->has_pickup         = ShiptimizeShipping::is_carrier_pickup_able( $carrier );

        $translate = function( $str ) { return $str; };
        if ( ! $shiptimize && class_exists( 'WooShiptimize' ) ) {
            $shiptimize = WooShiptimize::instance();
        }
        if ( $shiptimize ) {
            $translate = function( $str ) { global $shiptimize; return $shiptimize->translate( $str ); };
        }

        if ( defined( 'BPOST_BRAND' ) ) {
            $display_name             = trim( preg_replace( '/\b(shm|sml)\b/i', '', $carrier->Name ) );
            $this->title              = "{$display_name} Flat Rate";
            $this->method_title       = "{$display_name} Flat Rate";
            $this->method_description = "{$display_name} Flat Rate Shipping";
        } else {
            $this->title              = "{$carrier->Name} Flat Rate";
            $this->method_title       = "shiptimize: {$carrier->Name} Flat Rate";
            $this->method_description = "shiptimize {$carrier->Name} Flat Rate Shipping";
        }

        if ( ( defined( 'DPD_BRAND' ) && defined( 'SHIPTIMIZE_BRAND' ) && SHIPTIMIZE_BRAND === DPD_BRAND ) ) {
            $display_name = 'DPD Netherlands (Connect)';
            $this->title = preg_replace( '/\bDPD\b(?: Connect \(Netherlands\)| Netherlands \(Connect\))?/i', $display_name, $this->title );
            $this->method_title = preg_replace( '/(?:shiptimize:\s*)?\bDPD\b(?: Connect \(Netherlands\)| Netherlands \(Connect\))?/i', $display_name, $this->method_title );
            $this->method_description = preg_replace( '/(?:shiptimize\s*)?\bDPD\b(?: Connect \(Netherlands\)| Netherlands \(Connect\))?/i', $display_name, $this->method_description );
        }

        $this->supports = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );

        $this->init();
        $this->title   = $this->get_instance_option( 'title' ) ?: $this->title;
        $this->options = get_option( $this->id . '_' . $this->instance_id . '_settings' );

        $this->_setup_form_fields( $carrier, $translate );
        $this->instance_form_fields['show_logo'] = ShiptimizeMethodLogo::settings_field( $translate );

        add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
    }

    protected function _setup_form_fields( $carrier, $translate ) {
        $shiptimize_options         = ShiptimizeOptions::getInstance();
        $is_pt                      = in_array( $carrier->Name, ShiptimizeShipping::PT_CARRIERS );
        $extra_option_fields_ids    = $is_pt ? array() : $shiptimize_options->getAllowedExtraOptions();
        $checkbox_option_fields_ids = $shiptimize_options->getCheckboxFieldIds();

        if ( defined( 'BPOST_BRAND' ) ) {
            $this->instance_form_fields['max_amount'] = array(
                'title'   => 'Maximum order amount',
                'type'    => 'text',
                'class'   => 'shiptimize-shipping-level',
                'default' => 0,
            );
            $this->max_amount = $this->get_option( 'max_amount', 0 );
        }

        if ( ! isset( $carrier->OptionList ) ) {
            return;
        }

        if ( $this->has_pickup ) {
            $this->instance_form_fields['pickupbehaviour'] = array(
                'title'   => $translate( 'pickupbehaviour' ),
                'type'    => 'select',
                'class'   => 'shiptimize-pickupbehaviour',
                'default' => 0,
                'options' => array(
                    '0' => $translate( 'pickuppointbehavior0' ),
                    '1' => $translate( 'pickuppointbehavior1' ),
                    '2' => $translate( 'pickuppointbehavior2' ),
                ),
            );
            $this->pickupbehaviour = $this->get_option( 'pickupbehaviour', '' );
        }

        if ( ( defined( 'DPD_BRAND' ) && defined( 'SHIPTIMIZE_BRAND' ) && SHIPTIMIZE_BRAND === DPD_BRAND ) ) {
            $this->instance_form_fields['show_logo'] = array(
                'title' => $translate( 'Show carrier logo' ),
                'type' => 'checkbox',
                'label' => $translate( 'Show the carrier logo beside this shipping method' ),
                'default' => 'no',
            );
            return; // DPD carrier options are configured in DPD Netherlands (Connect).
        }

        $service_level_options = array();
        $optionvalues          = array();

        foreach ( $carrier->OptionList as $option ) {
            switch ( $option->Type ) {
                case 0:
                    if ( ! $is_pt && in_array( $option->Id, $extra_option_fields_ids ) ) {
                        if ( isset( $option->OptionFields ) ) {
                            foreach ( $option->OptionFields as $field ) {
                                $curr = array( 'name' => 'extraoptions' . $option->Id, 'values' => array() );
                                if ( isset( $field->OptionValues ) && is_array( $field->OptionValues ) ) {
                                    foreach ( $field->OptionValues as $ov ) {
                                        $curr['values'][ $ov->Id ] = $ov->Name;
                                    }
                                }
                                $optionvalues[] = $curr;
                            }
                        }
                    }
                    break;

                case 1:
                    if ( ( defined( 'GLSDK_BRAND' ) && defined( 'SHIPTIMIZE_BRAND' ) && SHIPTIMIZE_BRAND === GLSDK_BRAND ) ) {
                        $service_level_options[''] = '-';
                        if ( isset( $option->OptionValues ) ) {
                            foreach ( $option->OptionValues as $sv ) {
                                $service_level_options[ $sv->Id ] = $sv->Name;
                            }
                        }
                    }
                    break;

                default:
                    if ( ! $is_pt ) {
                        foreach ( $checkbox_option_fields_ids as $key => $field_name ) {
                            if ( $key == $option->Id ) {
                                $this->instance_form_fields[ $field_name ] = array(
                                    'title'   => $translate( $field_name ),
                                    'type'    => 'select',
                                    'class'   => 'shiptimize-' . $field_name,
                                    'default' => 0,
                                    'options' => array(
                                        0           => $translate( 'No' ),
                                        $option->Id => $translate( 'Yes' ),
                                    ),
                                );
                                $this->$field_name = $this->get_option( $field_name, '' );
                            }
                        }
                    }
                    break;
            }
        }

        if ( $service_level_options ) {
            $this->instance_form_fields['service_level'] = array(
                'title'   => $translate( 'service_level' ),
                'type'    => 'select',
                'class'   => 'shiptimize-service-level',
                'default' => 0,
                'options' => $service_level_options,
            );
            $this->service_level = $this->get_option( 'service_level', '' );
        }

        if ( ! $is_pt && count( $optionvalues ) > 1 ) {
            foreach ( $optionvalues as $ov ) {
                $prop = $ov['name'];
                $this->instance_form_fields[ $prop ] = array(
                    'title'   => $translate( $prop ),
                    'type'    => 'select',
                    'class'   => 'shiptimize-extra-option-values',
                    'default' => 0,
                    'options' => array_merge( array( '0' => '-' ), $ov['values'] ),
                );
                $this->$prop = $this->get_option( $prop, '' );
            }
        }

        if ( ! $is_pt && is_plugin_active( 'woocommerce-advanced-shipping/woocommerce-advanced-shipping.php' ) ) {
            $this->instance_form_fields['excludeclasses'] = array(
                'title'   => $translate( 'excludeclasses' ),
                'type'    => 'multiplecheckboxes',
                'class'   => 'shiptimize-excludeclasses',
                'default' => 0,
            );
            $this->excludeclasses = $this->get_option( 'excludeclasses', '' );
        }
    }

    public function validate_excludeclasses_field( $key, $value ) {
        if ( $key === 'excludeclasses' ) {
            return empty( $value ) ? '' : implode( ',', $value );
        }
        return $value;
    }

    /**
     * Reject saving "mandatory pickup" on a service level the carrier's own API
     * data marks as non-pickup-capable — the admin form otherwise lets both be
     * selected together, which checkout then silently ignores.
     */
    public function validate_pickupbehaviour_field( $key, $value ) {
        if ( (string) $value === (string) WooShiptimizeOrder::$PICKUP_BEHAVIOUR_MANDATORY ) {
            $post_data         = $this->get_post_data();
            $service_level_key = $this->get_field_key( 'service_level' );
            $service_level     = isset( $post_data[ $service_level_key ] ) ? wc_clean( wp_unslash( $post_data[ $service_level_key ] ) ) : '';

            if ( $service_level !== '' && isset( $this->shiptimize_carrier ) && ! ShiptimizeShipping::is_service_level_pickup_able( $this->shiptimize_carrier, $service_level ) ) {
                throw new Exception( 'The selected service level does not support pickup points, so it cannot be set to mandatory pickup. Choose a service level that supports pickup, or set "Selecting a pickup Point" to Optional or Disabled.' );
            }
        }

        return $value;
    }

    public function get_admin_options_html() {
        if ( $this->instance_id ) {
            $settings_html = $this->generate_settings_html( $this->get_instance_form_fields(), false );
        } else {
            $settings_html = $this->generate_settings_html( $this->get_form_fields(), false );
        }

        $excludeclassesoptions = array();
        $exclude_classes_id    = '';
        if ( is_plugin_active( 'woocommerce-advanced-shipping/woocommerce-advanced-shipping.php' ) ) {
            $shipping            = new WC_Shipping();
            $opt_exclude_classes = explode( ',', $this->get_instance_option( 'excludeclasses' ) );
            foreach ( $shipping->get_shipping_classes() as $sc ) {
                $excludeclassesoptions[] = array(
                    'id'       => $sc->term_id,
                    'name'     => $sc->name,
                    'selected' => in_array( $sc->term_id, $opt_exclude_classes ) ? 'checked' : '',
                );
            }
            $carrier_id         = isset( $this->shiptimize_carrier ) ? $this->shiptimize_carrier->Id : str_replace( 'shipping_shiptimize_', '', $this->id );
            $exclude_classes_id = 'woocommerce_shipping_shiptimize_' . $carrier_id . '_excludeclasses';
        }

        $config = sprintf(
            '<div class="shiptimize-flatrate-config" style="display:none" data-options-id="%1$s" data-exclude-classes-id="%2$s" data-exclude-classes="%3$s"></div>',
            esc_attr( 'woocommerce_' . $this->id . '_extraoptions' ),
            esc_attr( $exclude_classes_id ),
            esc_attr( wp_json_encode( $excludeclassesoptions ) )
        );

        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $settings_html is WooCommerce's own generate_settings_html() output; $config is built entirely via esc_attr()
        return '<table class="form-table">' . $settings_html . '</table>' . $config;
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}
