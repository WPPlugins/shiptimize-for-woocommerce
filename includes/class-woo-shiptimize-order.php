<?php
/**
 * @package shiptmize
 * @since 1.0.0
 */


defined( 'ABSPATH' ) || exit;

include_once(SHIPTIMIZE_PLUGIN_PATH.'/includes/core/class-shiptimize-order.php');

/**
 * This class translates a woocommerce order object into a shiptimize order object
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- "Woo" identifies this as the WooCommerce-platform implementation of the cross-platform ShiptimizeOrder/{Brand}Order base; the class is namespaced by inheritance and instantiated only from within this plugin, never registered globally by this name
class WooShiptimizeOrder extends ShiptimizeOrder {

    /**
     *
     * @var mixed orderMeta
     */
    private $woo_order = null;

    protected static $billing_fields;
    protected static $shipping_fields;

    // This prevents deprecation warning
    protected $db_prefix;
    protected $shiptimizeOptions;
    protected $carriers;
    protected $serviceLevelOptionId;
    public $ServiceId;

    public static $api_status2wp_status = array(
        1 => 'wp-pending',
        2 => 'wc-processing',
        3 => 'wc-on-hold',
        4 => 'wc-completed',
        5 => 'wc-canceled',
        6 => 'wc-refunded',
        7 => 'wc-failed'
    );

    /**
     *  This order contains only virtual products
     */
    protected $is_virtual = 0;

    /**
     * this order is to be picked up at a physical location owned by the shop
     */
    protected $is_local_pickup = 0;


    /**
     * An array of carrier info & options as returned by the API
     * */
   


    /**
     * return a new instance of a wooshiptimimizeorder
     *
     * @param $order_id
     */
    public function __construct($order_id){
        global $wpdb;

        $this->db_prefix = $wpdb->prefix;
        $this->shiptimizeOptions = ShiptimizeOptions::getInstance();
        parent::__construct($order_id);
    }
private function money($value) {
    return (float) number_format((float) wc_format_decimal($value, wc_get_price_decimals()), 2, '.', '');
}

    /**
     * @override
     * returns the order id
     * @return string  - the order id
     */
    public function get_id( ) {
        return $this->ShopItemId;
    }

    /**
     * @override
     * @return boolean true if this order is valid
     */
    public function is_valid()
    {
        $notvirtual = (get_option('shiptimize_export_virtual_orders') || !$this->is_virtual);

        if(!$notvirtual) {
            array_push($this->errors, "Only virtual products in order");
        }

        if($this->is_local_pickup) {
            array_push($this->errors, "Local Pickup Orders are not shipped, change the shipping method if you wish to ship this order");
        }

        return parent::is_valid() && $notvirtual && !$this->is_local_pickup;
    }

    /**
     * Set the fields necessary for brazilian orders
     */
    public function set_brazilian_fields(){
        $fields_cnpj = get_option('shiptimize_cnpj');
        $fields_cpf = get_option('shiptimize_cpf');
        $fields_neighborhood = get_option('shiptimize_neighborhood');
        $fields_number = get_option('shiptimize_number');

        $data = $this->woo_order->get_data();

        foreach ( $data['meta_data']  as $meta ) {
            $current = $meta->get_data();

            switch ( $current['key'] ) {
                case $fields_cnpj:
                    $this->CNPJ  = $current['value'];
                    break;

                case $fields_number:
                    $this->HouseNumber = $current['value'];
                    break;

                case $fields_neighborhood:
                    $this->Neighborhood = $current['value'];
                    break;

                case $fields_cpf:
                    $this->CPF = $current['value'];
                    break;
            }
        }
    }

    /**
     * @override
     */
    protected function set_client_reference ( ) {
        $this->ClientReferenceCode = apply_filters( 'woocommerce_order_number', $this->ShopItemId, $this->woo_order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook
    }

    private function set_name(){
        $this->CompanyName = $this->woo_order->get_shipping_company()  ? trim( $this->woo_order->get_shipping_company() ) : trim($this->woo_order->get_billing_company() );

        $this->Name =  $this->woo_order->get_shipping_first_name() ? trim( $this->woo_order->get_shipping_first_name().' '.$this->woo_order->get_shipping_last_name() ) : ( $this->woo_order->get_billing_first_name(). ' '. $this->woo_order->get_billing_last_name() );
    }


    /**
     * fill the pickup point info
     */
public function set_meta(){
    $meta = $this->get_order_meta();

    // Fallback 1: wp_shiptimize row exists but pickup_id is empty — read from WC order meta.
    if ( $meta && empty( $meta->pickup_id ) ) {
        $wc_order = wc_get_order( $this->ShopItemId );
        if ( $wc_order ) {
            $wc_pickup_id = $wc_order->get_meta( 'shiptimizepickup', true );
            if ( ! empty( $wc_pickup_id ) ) {
                $meta->pickup_id       = $wc_pickup_id;
                $meta->pickup_label    = $wc_order->get_meta( 'shiptimizepickuplabel',    true );
                $meta->pickup_extended = $wc_order->get_meta( 'shiptimizepickupextended', true );
            }
        }
    }

    // Fallback 2: no wp_shiptimize row at all — build a stub from WC order meta so
    // pickup data still reaches the export payload.
    if ( ! $meta ) {
        $wc_order     = wc_get_order( $this->ShopItemId );
        $wc_pickup_id = $wc_order ? $wc_order->get_meta( 'shiptimizepickup', true ) : '';
        if ( ! empty( $wc_pickup_id ) ) {
            $meta = (object) array(
                'pickup_id'       => $wc_pickup_id,
                'pickup_label'    => $wc_order->get_meta( 'shiptimizepickuplabel',    true ),
                'pickup_extended' => $wc_order->get_meta( 'shiptimizepickupextended', true ),
                'carrier_id'      => 0,
            );
        }
    }

    if ($meta) {
        if (intval($meta->carrier_id) > 0){
            $this->Transporter = $meta->carrier_id;
        }

        // Build pickup option and attach it only when a pickup point was actually selected.
        // ServiceId is also set only for pickup orders — setting it unconditionally on carriers
        // that have an IsPickup option would force the pickup service type on regular shipments.
        foreach($this->carriers as $carrier) {
            if($carrier->Id == $this->Transporter) {
                foreach($carrier->OptionList as $option) {
                    if(isset($option->IsPickup) && $option->IsPickup)  {
                        if ($meta->pickup_id) {
                            // For service-type options (IsPickup, no OptionFields on the option):
                            // the point ID belongs in PickupPoint.PointId, not as an OptionList Value.
                            // Carriers with MapFields use OptionFields instead.
                            $pickupoption = array(
                                'Id' => $option->Id,
                            );

                            if ($meta->pickup_extended && isset($carrier->MapFields)) {
                                $pickupoption['OptionFields'] = array();
                                foreach ( $carrier->MapFields as $mapField ) {
                                    array_push( $pickupoption['OptionFields'], array(
                                        'Id' => $mapField->Id,
                                        'Value' => $meta->pickup_extended
                                    ) );
                                }
                            }

                            $this->ServiceId = $option->Id;
                            array_push($this->OptionList, $pickupoption);
                            $this->PointId = $meta->pickup_id;
                            if ($meta->pickup_extended) {
                                $this->ExtendedInfo = $meta->pickup_extended;
                            }
                        }
                    }
                }
            }
        }

        // Fallback 3: carrier option lookup found nothing (stale/missing carrier data)
        // but the order has a pickup point — always send PointId so the API can
        // route to the correct service type (2Shop vs 2C).
        if ( ! empty( $meta->pickup_id ) && empty( $this->PointId ) ) {
            $this->PointId = $meta->pickup_id;
            if ( ! empty( $meta->pickup_extended ) ) {
                $this->ExtendedInfo = $meta->pickup_extended;
            }
        }
    }
}
    /**
     *
     */
    private function set_address( ) {
        #returns a code as defined in i18n/states/{country_iso2}.php
        $this->State = $this->woo_order->get_shipping_state();
        $countries = new WC_Countries();

//   Some clients hide the shipping country on checkout and belive it or not.. some leave it empty!
        $country =  $this->woo_order->get_shipping_country() ?  $this->woo_order->get_shipping_country() :  $this->woo_order->get_billing_country();

        $states = $countries->get_states($country);

        //States in dropdowns
        if(!isset($states[$this->State])){
            $this->State = '';  # save the iso only
        }

        //It's possible for the shipping address to be entirely blank
        if($this->woo_order->get_shipping_address_1()){
            $this->Streetname1 = $this->woo_order->get_shipping_address_1();
            $this->Streetname2 = $this->woo_order->get_shipping_address_2();
            $this->City = $this->woo_order->get_shipping_city();
            $this->PostalCode = $this->woo_order->get_shipping_postcode();
        }
        else {
            $this->Streetname1 = $this->woo_order->get_billing_address_1();
            $this->Streetname2 = $this->woo_order->get_billing_address_2();
            $this->City = $this->woo_order->get_billing_city();
            $this->PostalCode = $this->woo_order->get_billing_postcode();
        }

        $this->Country = $country;
        $this->Email = $this->woo_order->get_billing_email();
        $this->Phone = $this->woo_order->get_shipping_phone() != "" ? $this->woo_order->get_shipping_phone() : $this->woo_order->get_billing_phone();

        $this->check_custom_checkout_fields();
    }

    /**
     * If plugin is active and we have stored a map for those fields
     * Set them in the order
     **/
    private function check_custom_checkout_fields ( ) {
        # Get our settings for the fields
        $oursettings = get_option('shiptimize_custom_checkout_fields');

        if (!$oursettings) {
            return;
        }

        # Does this order contain any mapped custom fields?
        foreach ($oursettings as $customfield => $apiField) {
            ##Reseno
            $order = wc_get_order( $this->ShopItemId ); // returns WC_Order object.

            $customvalue = $order->get_meta( '_' . $customfield  , true );

            if ($customvalue) {
                $this->{$apiField} = $customvalue;
            }
        }
    }

    /*
     * We have no way to know what box size people are using so we ignore dimensions.
     * We add the weight of the product when available
     * TODO: ask about this, should we set it to zero accross the board or is this method ok?
     */
    private function set_dimensions( ) {
        $items = $this->woo_order->get_items();
        $weight = 0;
        $description = '';
        $this->ShipmentItems = array();
        $exportvirtualproducts = get_option('shiptimize_export_virtual_products');

        $is_virtual = 1;
        foreach( $items as $item ) {
            $product = $item->get_product();

            if (!empty($product) && !is_bool($product)){
                $includeproduct = $exportvirtualproducts || !$product->is_virtual();

        //    Remember that not all items are products
                if($product && $includeproduct){
                    $is_virtual = 0;
                    $qty = $item->get_quantity();
                    $item_weight = 0;

                    $productweight = $product->get_weight();
                    if(is_numeric($qty) && is_numeric($productweight)) {
                        $item_weight = wc_get_weight(floatval($productweight),'g');
                    }

                    $weight += $qty * $item_weight;

                    $description .= $qty . ' - ' . $product->get_name()." ";

                // Get article number (use SKU or product ID as fallback)
                $article_number = $product->get_sku();
                if (empty($article_number)) {
                    $article_number = $product->get_id();
                }

                    $item = [
                        'Count' => $qty,
                        'Id' => $item->get_product_id(),
                        'Name' => $this->escape_text_data($product->get_name()),
                        'Type' => self::CUSTOMS_ITEM_TYPE_OTHER,
                        'Value' => $this->money($product->get_price()),
                        'ArticleNumber' => $article_number,
                    ];

                    $item['Weight'] = floor($item_weight);
                    $woo_shiptimize = WooShiptimize::instance();
                    $htscode = $woo_shiptimize->get_product_htscode($product);
                    $origin  = $woo_shiptimize->get_product_origin($product);

                    // Add HS Code if available (must be integer)
        if (!empty($htscode)) {
        $digits = preg_replace('/\D+/', '', (string) $htscode); // keep digits only

        // API expects Integer, typical length 6–10
        if ($digits !== '' && strlen($digits) >= 6 && strlen($digits) <= 10) {
            $item['HSCode'] = (int) $digits;
        }
        }

// Convert ISO2 to ISO3 using custom mapping
$origin = strtoupper(trim((string) $origin));

if (preg_match('/^[A-Z]{2}$/', $origin)) {
    $iso3 = WooShiptimize::get_country_alpha3($origin);
    if (!empty($iso3)) {
        $origin = $iso3;
    }
}

if (preg_match('/^[A-Z]{3}$/', $origin)) {
    $item['OriginCountry'] = $origin;
}


                    if ($product->has_dimensions()){
                        $height = (float) wc_format_decimal( $product->get_height() ?: 0 );
                        $length = (float) wc_format_decimal( $product->get_length() ?: 0 );
                        $width  = (float) wc_format_decimal( $product->get_width()  ?: 0 );
                        $item['Dimensions'] = [
                            "Height" => $height,
                            "Length" => $length,
                            "Width" => $width,
                            "Weight" => floor($item_weight)
                        ];
                    }
                    array_push($this->ShipmentItems, $item);
                }
            }
        }

        if( $weight > 0 ) {
            $this->Weight  = floor($weight);  // The api receives grams
        }

        $this->is_virtual = $is_virtual;

        // Per-order dimension override: admin can enter custom dimensions on the
        // WC order edit page (shiptimize_height / _length / _width meta fields).
        // These take precedence over product-level dimensions.
        $wc_order_for_dims = wc_get_order( $this->ShopItemId );
        $override_h = $wc_order_for_dims ? (float) $wc_order_for_dims->get_meta( 'shiptimize_height', true ) : 0;
        $override_l = $wc_order_for_dims ? (float) $wc_order_for_dims->get_meta( 'shiptimize_length', true ) : 0;
        $override_w = $wc_order_for_dims ? (float) $wc_order_for_dims->get_meta( 'shiptimize_width',  true ) : 0;

        if ( $override_h || $override_l || $override_w ) {
            $this->Height = $override_h;
            $this->Length = $override_l;
            $this->Width  = $override_w;
        } else {
            // Derive shipment-level dimensions from item dimensions.
            // Carriers such as DHL and UPS require top-level package dimensions.
            // Use the max across all items as a conservative package estimate.
            $max_h = 0; $max_l = 0; $max_w = 0;
            foreach ($this->ShipmentItems as $ship_item) {
                if (isset($ship_item['Dimensions'])) {
                    $max_h = max($max_h, (float)$ship_item['Dimensions']['Height']);
                    $max_l = max($max_l, (float)$ship_item['Dimensions']['Length']);
                    $max_w = max($max_w, (float)$ship_item['Dimensions']['Width']);
                }
            }
            if ($max_h || $max_l || $max_w) {
                $this->Height = $max_h;
                $this->Length = $max_l;
                $this->Width  = $max_w;
            }
        }
    }

    /**
     *  Check if the paymentmethod is COD then:
     *  1) Client has only one carrier and  it has COD => set the COD OPTION
     *  2) It's a shiptimize carrier which supports COD if not set, add the COD Option
     */
    public function set_carrier_cod() {
        $payment_method = $this->woo_order->get_payment_method();

        if ($payment_method != 'cod') {
            return;
        }

        if(count($this->carriers) == 1) {
            $this->Transporter = $this->carriers[0]->Id;
        }

        # client has more than one carrier
        if (!$this->Transporter) {
            foreach ($this->carriers as $carrier) {
                if ($carrier->Id ==  $this->Transporter) {
                    foreach ( $carrier->OptionList as $option) {
                        if ($option->Id == 2) {
                            array_push( $this->OptionList ,
                                array('Id' => 2,
                                    'Value' => $this->money($this->woo_order->get_total()),
                                    'OptionFields' => array(
                                        array('Id'=> 1, 'Value' => $this->money($this->woo_order->get_total()),)
                                    )
                                )
                            );
                        }
                    }
                }
            }
        }
    }


    /**
     * Set carrier associated stuff like service level
     */
    public function set_carrier() {
        // Figure out if this is a local pickup

        ##Reseno
        $order = wc_get_order( $this->ShopItemId ); // returns WC_Order object.

        $shiptimize_carrier = $order->get_meta(  'shiptimize_carrier' , true);
        $settings = '';
        $this->serviceLevelOptionId ='';

        $this->ShippingMethodName = $this->woo_order->get_shipping_method();

//  plugins that don't use instance ids ..
        if( $shiptimize_carrier ) {
            $shiptimize_carrier = json_decode($shiptimize_carrier);

            $this->Transporter = $shiptimize_carrier->carrier_id;

            if( ( defined( 'GLSDK_BRAND' ) && defined( 'SHIPTIMIZE_BRAND' ) && SHIPTIMIZE_BRAND === GLSDK_BRAND ) && isset( $shiptimize_carrier->service_level ) && $shiptimize_carrier->service_level != '-' ){
                $this->serviceLevelOptionId = $shiptimize_carrier->service_level;
            }
            if ( isset( $shiptimize_carrier->extra_option ) ) {
                $this->extraOptionId = $shiptimize_carrier->extra_option;
            }
        }
//  Regular woo shipping methods you add to zones
        else {

            foreach ( $this->woo_order->get_items('shipping') as $item_id => $shipping_item  ) {
                $shipping_method_id = $shipping_item->get_method_id();
                if ( $shipping_method_id == 'local_pickup' ) {
                    $this->is_local_pickup = 1;
                }
                else {
                    $shipping_instance_id = $shipping_item->get_instance_id();
                    $this->ShippingMethodId = $shipping_method_id . '_' . $shipping_instance_id;

                    if (stripos($shipping_method_id, '_weight')) { //wbs
                        $settings =  get_option("wbs_".$shipping_instance_id."_shiptimize");
                    }
                    else { //flat rates
                        $settings = get_option('woocommerce_'.$shipping_method_id.'_'.$shipping_instance_id.'_settings');
                    }

                    $results = array();
                    preg_match( "/shipping_shiptimize_([\d]*)/", $shipping_method_id, $results);
                    if(isset($results[1])){
                        $this->Transporter = $results[1];

                        if( ( defined( 'GLSDK_BRAND' ) && defined( 'SHIPTIMIZE_BRAND' ) && SHIPTIMIZE_BRAND === GLSDK_BRAND ) && isset($settings['service_level']) && $settings['service_level'] && $settings['service_level'] != '-'){
                            $this->serviceLevelOptionId = $settings['service_level'];
                        }
                    }
                }
            } /** for each **/
        }

        $rulebook_carrier_config_only = defined( 'SHIPTIMIZE_RULEBOOK_CARRIER_CONFIG_ONLY' ) && SHIPTIMIZE_RULEBOOK_CARRIER_CONFIG_ONLY;

        if ( ! $rulebook_carrier_config_only && $this->serviceLevelOptionId ) {
            $serviceLevelIds =  get_option( 'shiptimize_servicelevelids' );
            if (isset($serviceLevelIds[$this->Transporter])) {
                $this->add_option($serviceLevelIds[$this->Transporter], $this->serviceLevelOptionId);
            }
        }

        if ( $settings ) {
            $compatible_option_ids = $this->getCompatibleOptionIdsForServiceLevel( ( defined( 'GLSDK_BRAND' ) && defined( 'SHIPTIMIZE_BRAND' ) && SHIPTIMIZE_BRAND === GLSDK_BRAND ) && isset( $settings['service_level'] ) ? (string) $settings['service_level'] : '' );
            $rulebook_extra_options_only = $rulebook_carrier_config_only || ( defined( 'SHIPTIMIZE_RULEBOOK_EXTRA_OPTIONS_ONLY' ) && SHIPTIMIZE_RULEBOOK_EXTRA_OPTIONS_ONLY );
            if ( ! $rulebook_extra_options_only ) {
                $this->addConfiguredCarrierOptions( $settings, $compatible_option_ids );
            }
            $uses_structured_options = (bool) preg_grep( '/^carrier_(?:extra_option|option_)/', array_keys( $settings ) );
            if ( ! $rulebook_extra_options_only && ! $uses_structured_options ) {
                foreach ($this->shiptimizeOptions->getCheckoutStrIds() as  $fieldstr) {
                    $this->checkSimpleOptionWithOrderValue($settings,$fieldstr,$compatible_option_ids);
                }

                $this->checkSimpleOptionWithOrderValue($settings,'extraoptions',$compatible_option_ids);
            }
        }

        $this->set_carrier_cod();
    }

    protected function addConfiguredCarrierOptions( $settings, $compatible_option_ids = null ) {
        $selected_extra_option = isset( $settings['carrier_extra_option'] ) ? (string) $settings['carrier_extra_option'] : '';
        $configured_options    = array();

        foreach ( $settings as $key => $value ) {
            if ( '' === (string) $value ) {
                continue;
            }

            if ( preg_match( '/^carrier_option_(\d+)_field_([^_]+)$/', (string) $key, $matches ) ) {
                $option_id = $matches[1];
                $field_id  = $matches[2];
                if ( ! isset( $configured_options[ $option_id ] ) ) {
                    $configured_options[ $option_id ] = array();
                }
                $configured_options[ $option_id ][ $field_id ] = (string) $value;
            } elseif ( preg_match( '/^carrier_option_(\d+)_enabled$/', (string) $key, $matches ) && 'yes' === $value ) {
                $configured_options[ $matches[1] ] = array();
            }
        }

        if ( '' !== $selected_extra_option && ! isset( $configured_options[ $selected_extra_option ] ) ) {
            $configured_options[ $selected_extra_option ] = array();
        }

        foreach ( $configured_options as $option_id => $fields ) {
            if ( null !== $compatible_option_ids && ! in_array( (string) $option_id, $compatible_option_ids, true ) ) {
                continue;
            }

            $option_type = isset( $settings['carrier_option_' . $option_id . '_type'] ) ? (string) $settings['carrier_option_' . $option_id . '_type'] : '2';
            if ( '0' === $option_type && (string) $option_id !== $selected_extra_option ) {
                continue;
            }

            $option = array(
                'Id'    => is_numeric( $option_id ) ? (int) $option_id : $option_id,
                'Value' => $fields ? reset( $fields ) : 1,
            );

            if ( $fields ) {
                $option['OptionFields'] = array();
                foreach ( $fields as $field_id => $field_value ) {
                    $option['OptionFields'][] = array(
                        'Id'    => is_numeric( $field_id ) ? (int) $field_id : $field_id,
                        'Value' => $field_value,
                    );
                }
            }

            $this->OptionList[] = $option;
        }
    }

    protected function getCompatibleOptionIdsForServiceLevel( $service_level_id ) {
        if ( '' === $service_level_id || ! $this->Transporter ) {
            return null;
        }

        $carriers = json_decode( get_option( 'shiptimize_carriers' ) );
        if ( ! is_array( $carriers ) ) {
            return null;
        }

        foreach ( $carriers as $carrier ) {
            if ( ! isset( $carrier->Id ) || (int) $carrier->Id !== (int) $this->Transporter || ! isset( $carrier->OptionList ) || ! is_array( $carrier->OptionList ) ) {
                continue;
            }

            foreach ( $carrier->OptionList as $option ) {
                if ( 1 !== (int) $option->Type || ! isset( $option->OptionValues ) || ! is_array( $option->OptionValues ) ) {
                    continue;
                }

                foreach ( $option->OptionValues as $service_level ) {
                    if ( (string) $service_level->Id === $service_level_id ) {
                        return property_exists( $service_level, 'CompatibleOptionIds' ) && is_array( $service_level->CompatibleOptionIds )
                            ? array_map( 'strval', $service_level->CompatibleOptionIds )
                            : null;
                    }
                }
            }
        }

        return null;
    }

    protected function add_option ($optionid, $optionvalue) {
        if ($optionid == '-') {
            return;
        }

        if ($optionvalue == '-') {
            return;
        }

        array_push($this->OptionList, array(
            "Id" => $optionid,
            "Value" => $optionvalue
        ));
    }

    /**
     * Options who's value is the order value
     * cash on delivery and insurance
     */
    protected function checkSimpleOptionWithOrderValue($settings,$optionname,$compatible_option_ids = null) {
        if (isset($settings[$optionname]) && $settings[$optionname]) { //can be 0 in checkboxes for "no"

            $optionvalue = $settings[$optionname];
            $childOptionId = 1;

            if (isset($settings[$optionname . $optionvalue])) {
                $childOptionId = $settings[$optionname . $optionvalue];
            }

            if ($optionvalue != '-') {
                $option = $this->shiptimizeOptions->getOptionValue($this,$optionvalue, $childOptionId);

                if (!$option) {
                    return;
                }

                # It's a checkbox or it's an option with a valid value
                if ( null !== $compatible_option_ids && ! in_array( (string) $optionvalue, $compatible_option_ids, true ) ) {
                    return;
                }

                if (!isset($option->Value) || $option->Value != '-') {
                    array_push( $this->OptionList , $option );
                }
            }
        }
    }


    /**
     * https://docs.woocommerce.com/wc-apidocs/class-WC_Order.html
     * @override
     */
    protected function bootstrap ( ) {
        $this->woo_order = wc_get_order($this->ShopItemId);
        $this->carriers = json_decode(get_option('shiptimize_carriers'));

        if(!$this->woo_order){
            return;
        }

        $this->set_name();
        $this->set_address();
        $this->set_dimensions();
        $this->set_client_reference();

        $this->Value = $this->money($this->woo_order->get_total());

        $meta = self::get_shipping_meta($this->ShopItemId);

        if ($meta) {
            $this->shiptimize_message = $meta->message;
            $this->shiptimize_status = $meta->status;
        }

        if ( get_locale() == 'pt_BR' ) {
            $this->set_brazilian_fields();
        }

        $this->set_carrier();

        // Meta must be checked after because we want to check the option id for the point
        $this->set_meta();
    }

    /**
     * @override
     */
    public function set_message ( $message ) {
        global $wpdb;

        if(!$this->ShopItemId){
            return false;
        }

        $this->shiptimize_message = $message;

        if( self::get_shipping_meta( $this->ShopItemId ) ) {
            return $wpdb->query( $wpdb->prepare( "update {$wpdb->prefix}shiptimize set message=%s where id=%d", $message , $this->ShopItemId ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table, db_prefix is an internal constant, not user input
        }
        return $wpdb->query( $wpdb->prepare(" insert into {$wpdb->prefix}shiptimize (`id`,`message`) VALUES(%d, %s)", $this->ShopItemId , $message ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table, db_prefix is an internal constant, not user input
    }

    public function set_shipment_items($items){
        $this->ShipmentItems = $items;
    }

    /**
     * @override
     */
    public function set_status ( $status ) {
        global $wpdb;

        if(!$this->ShopItemId){
            return false;
        }

        $this->shiptimize_status = $status;

        if( self::get_shipping_meta( $this->ShopItemId ) ) {
            return $wpdb->query( $wpdb->prepare( "update {$wpdb->prefix}shiptimize set status=%d where id=%d", $status , $this->ShopItemId ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table, db_prefix is an internal constant, not user input
        }
        return $wpdb->query( $wpdb->prepare(" insert into {$wpdb->prefix}shiptimize (`id`,`status`) VALUES(%d, %d)", $this->ShopItemId , $status ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table, db_prefix is an internal constant, not user input
    }


    /**
     * Used to push status from the api into the plugin
     */
    public function set_status_from_api($status){
        global $shiptimize;

        if(!isset(self::$api_status2wp_status[$status])){
            return;
        }

        $wp_status = self::$api_status2wp_status[ $status ];
        $this->woo_order->update_status($wp_status ,'pushed from the api '.gmdate('d-m-Y H:i'));
        $this->add_message($this->get_formated_message($shiptimize->translate("api sent status").' '.$wp_status) );
    }


    public function set_tracking_id($tracking_id, $tracking_url = ''){
    global $shiptimize;

    $order = wc_get_order($this->ShopItemId);
    if ($tracking_id == $order->get_meta('shiptimize_trackingid', true)) {
        return;
    }

    $this->add_message($this->get_formated_message($shiptimize->translate("api sent trackingId:").' '.$tracking_id));

    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin-owned custom table; immediate persistence is required
    $wpdb->update(
        "{$this->db_prefix}shiptimize",
        array( 'tracking_id' => $tracking_id ),
        array( 'id' => $this->ShopItemId ),
        array( '%s' ),
        array( '%d' )
    );
    
    $this->woo_order->add_order_note("TRACKING$tracking_id");
    
    $order->update_meta_data('shiptimize_trackingid', $tracking_id);
    update_post_meta($this->ShopItemId, 'shiptimize_trackingid', $tracking_id);
    
    // Only set tracking URL if provided from the API
    if ($tracking_url) {
        $order->update_meta_data('shiptimize_trackingurl', $tracking_url);
        update_post_meta($this->ShopItemId, 'shiptimize_trackingurl', $tracking_url);
    } else {
        // Not generating URL locally - will rely on backend to provide it
    }
    
    $order->save();
    $this->set_status(ShiptimizeOrder::$LABEL_STATUS_PRINTED);
}

    /**
     * @return iso2 country
     */
    public function get_country(){
        return $this->Country;
    }

    /**
     * We will use this to generate the notice on the bulk action,
     * Since we are forced to redirect
     *
     * @param object $summary
     *
     * @return a string containing the notifications html
     */
    public static function get_export_summary($summary){
        global $shiptimize;


        if( isset( $summary->message ) ){
            return  '<div class="notice notice-info"><p>' . $summary->message . '</p></div>';
        }

        $html = '<div class="notice notice-info">';

        $html.= '<p>'.sprintf(
                $shiptimize->translate('Sent %d orders. <br/>Exported: %d <br/> With Errors: %d'),
                $summary->nOrders,
                $summary->n_success,
                $summary->nInvalid + $summary->n_errors
            );

        $html.='</p>';

        if( isset($summary->login_url) ) {
            $html.='<p> 
        <strong>'. $shiptimize->translate( 'Click') .' <a href="' . $summary->login_url . '" target="_blank">' . SHIPTIMIZE_BRAND . '</a> ' .$shiptimize->translate('if not opened') . '.</strong></p>';
        }

        $html.= '</div>';

        return $html;
    }

    /**
     * @return array of billing fields
     */
    public static function get_billing_fields( ) {
        if(!self::$billing_fields){
            self::set_woo_extra_fields();
        }

        return self::$billing_fields;
    }

    /**
     * @return array of billing fields
     */
    public static function get_shipping_fields( ) {
        if(!self::$shipping_fields){
            self::set_woo_extra_fields();
        }

        return self::$shipping_fields;
    }

    /**
     *  Some plugins call this function from inside the custom id filter
     *
     * @return the order in which this order was created
     */
    public function get_date_created( ) {
        return $this->woo_order->get_date_created();
    }

    /**
     * @return the order value
     */
    public function getOrderValue(){
        return  number_format($this->Value,2,'.','');
    }

    /**
     *  Get status for this order
     * @param int $post_id
     */
    public static function get_shipping_status( $post_id ) {
        global $wpdb;
        $spMeta = $wpdb->get_row($wpdb->prepare("select status from {$wpdb->prefix}shiptimize where id = %d ",$post_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table, db_prefix is an internal constant, not user input
        return $spMeta ? $spMeta->status : 1;
    }

    /**
     *  Get message for this order
     * @param int $post_id
     */
    public static function get_shipping_message( $post_id) {
        global $wpdb;
        $spMeta = $wpdb->get_row($wpdb->prepare("select message from {$wpdb->prefix}shiptimize where id = %d ",$post_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table, db_prefix is an internal constant, not user input
        return $spMeta ? $spMeta->message : '';
    }

    /**
     *  Get shiptimize metadata associated with this order
     *
     *  @param int $post_id
     *
     *  @return object - the row in the shiptimize order meta  with id post_id
     */
    public static function get_shipping_meta( $post_id ) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("select * from {$wpdb->prefix}shiptimize where id=%d",$post_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table, db_prefix is an internal constant, not user input
    }

    /**
     * return a label for the given status
     *
     * @param int $status
     *
     * @return a string representation of the status
     */
    public static function get_status_label($status){
        global $shiptimize;

        if ($status == ""){
            return ;
        }
        switch($status){
            case ShiptimizeOrder::$STATUS_NOT_EXPORTED:
                return $shiptimize->translate('Not Exported');

            case ShiptimizeOrder::$STATUS_EXPORTED_SUCCESSFULLY:
                return $shiptimize->translate('Exported');

            case ShiptimizeOrder::$STATUS_EXPORT_ERRORS:
                return $shiptimize->translate('Error on Export');

            default:
                return $shiptimize->translate("Unknown status of id"). ' ' . $status;
        }
    }

    /**
     * @return WC_Order the woocommecer order
     */
    public function get_woo_order (){
        return $this->woo_order;
    }

    /**
     * @return string the service level id configured in the plugin for this order, empty if none
     */
    public function get_service_level_id() {
        return $this->serviceLevelOptionId;
    }

    /**
     * Export the specific orders received by param
     * If the orders where already exported patch them!
     *
     * @param Number[] $orders2Export - array containing the ids of the orders to export
     * @param int $try  - iteration. We use this to retry once on auth failed, since the token can expire or be invalidated externally
     * return summary object containing the number of
     */
    public static function export ( $orders2Export, $try = 0, $printLabel = false) {
        global $wpdb;
        $summary = (object)array(
            'n_success' => 0,
            'n_errors' => 0,
            'nOrders' => 0,
            'nInvalid' => 0,
            'errors' => array(),
            'orderresponse' => array()
        );

        if(! count( $orders2Export ) ){
            return $summary;
        }

        $shiptimize_patch_orders = array();
        $shiptimize_orders = array();
        $nInvalid = 0;
        $api = WooShiptimize::get_api();
        foreach($orders2Export as $id){
            $order = new WooShiptimizeOrder($id);
            $ordermeta = $order->get_order_meta();

            if ( isset($ordermeta->status) && $ordermeta->status == ShiptimizeOrder::$STATUS_EXPORTED_SUCCESSFULLY ) {
                array_push( $shiptimize_patch_orders, $order->get_api_props() );
            }
            else if ( $order->is_valid() ){
                array_push( $shiptimize_orders, $order->get_api_props() );
            }
            else {
                ++$nInvalid;
                $order->set_status(WooShiptimizeOrder::$STATUS_EXPORT_ERRORS);
                $order->set_message('<b>Error:</b><br/> ' . $order->get_error_messages());
                //Fetch this posts metadata
                $post_meta = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}postmeta WHERE post_id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- prefix is safe, direct postmeta read needed for export
                $metastr = '<br/><b> Shipping && Billing Metadata</b>';
                foreach($post_meta as $m){
                    if(stripos($m->meta_key, 'shipping') || stripos($m->meta_key, 'billing')){
                        $metastr .= '<br/>';
                    }
                }

                $order->add_message($metastr);
                array_push( $summary->errors ,$order->get_error_messages());
            }
        }
        if (count($shiptimize_orders)) {
            if ($printLabel){
                $response = $api->post_shipments($shiptimize_orders,$order->getClientReferenceCode());
            }
            else{
                $response = $api->post_shipments($shiptimize_orders);
            }

            if ($response->httpCode == 401 && $try < 1) {
                WooShiptimize::refresh_token();
                return self::export($orders2Export, 1,$printLabel);
            }

            $summary = self::shipmentsResponse($response,$printLabel);

            if (isset($response->response->AppLink)) {
                $summary->login_url =$response->response->AppLink;
            }
        }
        $summary->nOrders = count($orders2Export);
        $summary->nInvalid = $nInvalid;

        return $summary;
    }

    /**
     * Export all orders with status != exported sucessfully;
     * We use the id and not the clientReference to identify the order because that's the system identifier.
     * ClientReferences may be manipulated by external plugins and clients may activate and de-activate them at will.
     *
     * @return mixed an object describing the success of the export
     * @return void
     */
    public static function export_all() {
        global $wpdb;

        $export_status = '"'.implode( '","', self::get_valid_status_to_export_all() ).'"';

        $sql = sprintf(
            " select {$wpdb->prefix}wc_orders.id , {$wpdb->prefix}shiptimize.status, {$wpdb->prefix}wc_orders.status
      from {$wpdb->prefix}shiptimize
      right join {$wpdb->prefix}wc_orders
      on {$wpdb->prefix}shiptimize.id = {$wpdb->prefix}wc_orders.id
      where type=%s and ({$wpdb->prefix}shiptimize.status is null or ({$wpdb->prefix}shiptimize.status != %d and {$wpdb->prefix}shiptimize.status != %d)) and {$wpdb->prefix}wc_orders.status in ( %s  ) ",
            '"shop_order"',
            ShiptimizeOrder::$STATUS_EXPORTED_SUCCESSFULLY,
            ShiptimizeOrder::$LABEL_STATUS_PRINTED,
            $export_status
        );
        $orders2Export = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql built from internal constants and $wpdb->prepare() calls, not user input

        $ids = array();
        foreach( $orders2Export as $dbOrder){
            $ids[] = $dbOrder->id;
        }

        $summary = self::export( $ids );

        wp_safe_redirect( WooShiptimizeOrder::get_redirect_from_summary( $summary ) );
        exit;
    }

    /**
     * Print label
     * @param array - array of integers representing orderids
     */
    public static function print_label($orderids) {
        global $shiptimize;
        if (empty($orderids)) {
            return array('error' => 'no order id was provided');
        }

        // Separate orders into already-exported and not-yet-exported
        $already_exported = array();
        $needs_export = array();
        foreach ($orderids as $orderid) {
            $ordermeta = WooShiptimizeOrder::get_shipping_meta($orderid);
            if ($ordermeta && $ordermeta->status == ShiptimizeOrder::$STATUS_EXPORTED_SUCCESSFULLY) {
                array_push($already_exported, $orderid);
            } else {
                array_push($needs_export, $orderid);
            }
        }
        // Export orders that need it
        $summary = null;
        if (!empty($needs_export)) {
            $summary = WooShiptimizeOrder::export($needs_export);
        }

        $labelorders = array();
        $errors = array();

        // Process newly exported orders
        if($summary && isset($summary->orderresponse)) {
            if (isset($summary->message)) {
                array_push($errors, $summary->message);
            }

            // Print Labels for exported orders without errors
            foreach ($summary->orderresponse as $order) {
                if(isset($order->ErrorList)) {
                    foreach($order->ErrorList as $error) {
                        if ($error->Id > 0 && ($error->Id != 200) && ($error->Id != 297)) {
                            array_push($errors, 'Error: ' . $error->Tekst);
                        }
                        else { // error we want to ignore
                            array_push($labelorders, $order->ShopItemId);
                        }
                    }
                }
                else { // print the label
                    array_push($labelorders, $order->ShopItemId);
                }
            }
        }

        // Add already-exported orders directly to label list
        foreach ($already_exported as $orderid) {
            array_push($labelorders, $orderid);
        }

        if (!empty($labelorders)) {
            // The api receives client references make sure we're sending that and not ShopItemIds
            $labelReference = array();
            foreach ($labelorders as $orderid) {
                $reference = apply_filters( 'woocommerce_order_number', $orderid,  wc_get_order( $orderid ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook
                array_push($labelReference, $reference);
            }

            $labelresponse = WooShiptimize::get_api()->post_labels_step1($labelReference);
            if (isset($labelresponse->response->ErrorList)){
                foreach ($labelresponse->response->ErrorList as $error) {
                    array_push($errors, $error->Info);
                }
            }
            return $labelresponse;
        }
        else {
            // Push previous errors to the errors we will display to the user
            array_push($errors, 'no labels to print');
        }

        return array('errors' => $summary ? array_merge($summary->errors, $errors) : $errors);
    }

    /**
     * Return a redirect url string from the summary of the export
     * @return String
     */
    public static function get_redirect_from_summary($summary){
    $url_string = '';
    foreach( (array) $summary as $key=>$value){
        // Encode arrays as JSON for URL
        if(is_array($value)){
            $url_string .= "&shiptimize_$key=" . urlencode(json_encode($value));
        } elseif(is_object($value)) {
            $url_string .= "&shiptimize_$key=" . urlencode(json_encode($value));
        } else {
            $url_string .= "&shiptimize_$key=" . urlencode($value);
        }
    }

    return admin_url("edit.php?post_type=shop_order&paged=".absint( filter_input( INPUT_GET, 'paged') ).$url_string);
}

    /**
     * @override
     * @return mixed - an array of valid status ids
     */
    static public function get_valid_status_to_export_all() {
        $statuses = wc_get_order_statuses();
        $status_list = array();

        foreach( $statuses as $status_key => $status_label ) {
            if ( get_option('shiptimize_export_statuses-'.$status_key) ) {
                array_push($status_list, $status_key);
            }
        }
        return $status_list;
    }

    /**
     * Init billing and shipping fields we display + save.
     * as defined in WC_Meta_Box_Order_Data
     * @param array $fields - an array of declared fields
     */
    public static function set_woo_extra_fields (  ) {
        global $shiptimize;

        self::$billing_fields = apply_filters(
            'woocommerce_admin_billing_fields', array( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook
                'first_name' => array(
                    'label' => $shiptimize->translate( 'First name' ),
                    'show'  => false,
                ),
                'last_name'  => array(
                    'label' => $shiptimize->translate( 'Last name' ),
                    'show'  => false,
                ),
                'company'    => array(
                    'label' => $shiptimize->translate( 'Company' ),
                    'show'  => false,
                ),
                'address_1'  => array(
                    'label' => $shiptimize->translate( 'Address line 1' ),
                    'show'  => false,
                ),
                'address_2'  => array(
                    'label' => $shiptimize->translate( 'Address line 2' ),
                    'show'  => false,
                ),
                'city'       => array(
                    'label' => $shiptimize->translate( 'City' ),
                    'show'  => false,
                ),
                'postcode'   => array(
                    'label' => $shiptimize->translate( 'Postcode / ZIP' ),
                    'show'  => false,
                ),
                'country'    => array(
                    'label'   => $shiptimize->translate( 'Country' ),
                    'show'    => false,
                    'class'   => 'js_field-country select short',
                    'type'    => 'select',
                    'options' => array( '' => $shiptimize->translate( 'Select a country&hellip;' ))
                     + WC()->countries->get_allowed_countries(),
                ),
                'state'      => array(
                    'label' => $shiptimize->translate( 'State / County' ),
                    'class' => 'js_field-state select short',
                    'show'  => false,
                ),
                'email'      => array(
                    'label' => $shiptimize->translate( 'Email address' ),
                ),
                'phone'      => array(
                    'label' => $shiptimize->translate( 'Phone' ),
                ),
            )
        );

        self::$shipping_fields = apply_filters(
            'woocommerce_admin_shipping_fields', array( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook
                'first_name' => array(
                    'label' => $shiptimize->translate( 'First name' ),
                    'show'  => false,
                ),
                'last_name'  => array(
                    'label' => $shiptimize->translate( 'Last name' ),
                    'show'  => false,
                ),
                'company'    => array(
                    'label' => $shiptimize->translate( 'Company' ),
                    'show'  => false,
                ),
                'address_1'  => array(
                    'label' => $shiptimize->translate( 'Address line 1' ),
                    'show'  => false,
                ),
                'address_2'  => array(
                    'label' => $shiptimize->translate( 'Address line 2' ),
                    'show'  => false,
                ),
                'city'       => array(
                    'label' => $shiptimize->translate( 'City' ),
                    'show'  => false,
                ),
                'postcode'   => array(
                    'label' => $shiptimize->translate( 'Postcode / ZIP' ),
                    'show'  => false,
                ),
                'country'    => array(
                    'label'   => $shiptimize->translate( 'Country' ),
                    'show'    => false,
                    'type'    => 'select',
                    'class'   => 'js_field-country select short',
                    'options' => array( '' => $shiptimize->translate( 'Select a country&hellip;' ) )
                    + WC()->countries->get_shipping_countries(),
                ),
                'state'      => array(
                    'label' => $shiptimize->translate( 'State / County' ),
                    'class' => 'js_field-state select short',
                    'show'  => false,
                ),
            )
        );
    }

  public static function shipmentsResponse($response, $printLabel = false)
{
    global $shiptimize;
    $summary = (object) [
        "n_success" => 0,
        "n_errors" => 0,
        "orderresponse" => [],
        "errors" => [],
        'callbackUrl' => ''
    ];

    if ($response->httpCode != 200) {
        return $summary;
    }

    $pending_service_level_checks = array();

    if (isset($response->response->Shipment)) {
        foreach ($response->response->Shipment as $shipment) {
            $orderid = $shipment->ShopItemId;
            $shipmentid = 0;
            if(stripos($shipment->ClientReferenceCode, '--') !== false) {
                $parts = explode('--', $shipment->ClientReferenceCode);
                $orderid = $shipment->ShopItemId;
                $shipmentid = $parts[1];
            }

            $orderReferenceCode = $shipment->ClientReferenceCode;
            $summary->orderresponse[] = $shipment;
            $id = $shipment->ShopItemId;
            $order = new WooShiptimizeOrder($orderid);
            $actualerror = 0;
            $hasErrors = isset($shipment->ErrorList);
            $order->grant_order_meta_exists($orderid);

            if ($hasErrors) {
                $actualerror = 1;
                foreach ($shipment->ErrorList as $error) {
                    
                    // ✅ FIXED: Handle Error 200 properly without recursion
                    if($error->Id == 200) {
                        $order->set_status(ShiptimizeOrder::$STATUS_EXPORTED_SUCCESSFULLY);
                        $order->add_message($order->get_formated_message("Order already exists in system"));
                        $actualerror = 0; // Treat as success
                    }
                    // ✅ FIXED: Handle Error 298 properly
                    else if($error->Id == 298) {
                        $order->set_status(ShiptimizeOrder::$STATUS_NOT_EXPORTED);
                        $order->add_message($order->get_formated_message("Shipment was deleted in app. Please export again"));
                        $actualerror = 1; // This is an actual error
                    }
                    // ✅ FIXED: Handle Error 297 properly
                    else if($error->Id == 297) {
                        $order->add_message($order->get_formated_message("Order already pre-alerted"));
                        $actualerror = 0; 
                    }
                    else {
                $error_text = is_string($error->Tekst) ? $error->Tekst : 
              (is_object($error->Tekst) || is_array($error->Tekst) ? json_encode($error->Tekst) : 
              (string)$error->Tekst);
                    $summary->errors[] = "$id - " . $error_text;
                    }
                }
                
                // Process all errors first, then append them
                $order->append_errors($shipment->ErrorList);
            }

            // Check if Rulebook changed the carrier on an order that had a pickup point.
            // Must run before the final status block so $actualerror is set correctly.
            $meta = $order->get_order_meta();
            $carrier_mismatch_with_pickup = false;

            if (isset($shipment->CarrierSelect) && $shipment->CarrierSelect->Id && $shipment->CarrierSelect->Id != $order->get_carrier_id()) {
                if (!empty($meta->pickup_id)) {
                    // The shipment was created in Shiptimize without the pickup — flag as error.
                    $carrier_mismatch_with_pickup = true;
                    $actualerror = 1;
                    $order->set_message($order->get_formated_message(
                        'Export error: the Rulebook assigned carrier ID ' . esc_html($shipment->CarrierSelect->Id) .
                        ' to this order, but the customer selected a pickup point for a different carrier.' .
                        ' The shipment was created in Shiptimize without the pickup point.' .
                        ' Please update your Rulebook rules or remove the pickup selection and re-export.'
                    ));
                    $summary->errors[] = $order->ShopItemId . ' - Rulebook carrier mismatch: pickup point was lost.';
                } else {
                    $order->add_message($order->get_formated_message($shiptimize->translate("Diferent carrier selected by the api")));
                }
            }

            // Update final status based on error analysis
            if ($actualerror) {
                ++$summary->n_errors;
                $order->set_status(ShiptimizeOrder::$STATUS_EXPORT_ERRORS);
            } else {
                ++$summary->n_success;
                $order->set_status(ShiptimizeOrder::$STATUS_EXPORTED_SUCCESSFULLY);
            }

            // Handle warnings
            $warnings = '';
            if (isset($shipment->WarningList)) {
                foreach ($shipment->WarningList as $warning) {
                    if ($warning->Id != 209 && $warning->Id != 297) {
                        $warnings .= $warning->Tekst . '<br/>';
                    }
                }
            }

            // Add final status message (skip if we already set a mismatch error above)
            if (!$carrier_mismatch_with_pickup && !empty($meta)) {
                $meta           = (object) $meta;
                $statusLabel    = self::getStatusLabel($meta->status);
                $finalMessage   = $warnings . ($warnings ? ' ' : '') . $statusLabel;
                $order->add_message($order->get_formated_message($finalMessage));
            }

            // Queue for the Rulebook service-level check — the POST reply only
            // confirms CarrierSelect, never the service level that was applied.
            if (!$actualerror && $order->get_service_level_id() !== '') {
                $pending_service_level_checks[$orderReferenceCode] = $order;
            }
        }
    }

    if ($pending_service_level_checks) {
        self::verify_rulebook_service_level($pending_service_level_checks, $summary);
    }

    return $summary;
}

/**
 * Confirm the Rulebook applied the configured service level, since
 * POST /shipments/ never reports it (only CarrierSelect). Reads it back from
 * GET /shipments/newsince/, matching by ClientReference, and flags a mismatch
 * as an export error on the order — the closest equivalent to "fail import"
 * available, since the shipment already exists on the platform by this point.
 *
 * @param WooShiptimizeOrder[] $pending_checks - ClientReferenceCode => order
 * @param object $summary - the export summary to append mismatch errors to
 */
private static function verify_rulebook_service_level($pending_checks, $summary) {
    $api = WooShiptimize::get_api();
    $since = gmdate('Y-m-d\TH:i:s\Z', time() - 300);
    $start = 1;

    do {
        $response = $api->get_shipments_since($since, $start);

        if ($response->httpCode != 200 || !isset($response->response->Shipments)) {
            return;
        }

        foreach ($response->response->Shipments as $shipment) {
            if (!isset($shipment->ClientReference, $pending_checks[$shipment->ClientReference])) {
                continue;
            }

            $order = $pending_checks[$shipment->ClientReference];
            $expected = (string) $order->get_service_level_id();
            $actual = isset($shipment->ServiceId) ? (string) $shipment->ServiceId : '';

            if ($actual !== '' && $actual !== $expected) {
                $order->set_status(ShiptimizeOrder::$STATUS_EXPORT_ERRORS);
                $order->add_message($order->get_formated_message(
                    'Export error: the Rulebook assigned service level ' . esc_html($actual) .
                    ' to this order instead of the configured service level ' . esc_html($expected) .
                    '. Any option tied to the configured service level (e.g. pickup) may not have been applied.' .
                    ' Please update your Rulebook rules or the shipping method configuration.'
                ));
                $summary->errors[] = $order->ShopItemId . ' - Rulebook service level mismatch.';
            }

            unset($pending_checks[$shipment->ClientReference]);
        }

        $count = count($response->response->Shipments);
        $start += $count;
    } while ($count >= 25 && $start <= 500 && !empty($pending_checks));
}

    public static function getStatusLabel($status)
    {
        global $shiptimize;
        if ($status == ""){
            return ;
        }
        switch ($status) {
            case ShiptimizeOrder::$STATUS_NOT_EXPORTED:
                return $shiptimize->__('Not Exported');

            case ShiptimizeOrder::$STATUS_EXPORTED_SUCCESSFULLY:
                return $shiptimize->__('Exported');

            case ShiptimizeOrder::$STATUS_EXPORT_ERRORS:
                return $shiptimize->__('Error on Export');

            default:
                return $shiptimize->__("Unknown status of id"). ' ' . $status;
        }
    }
}
