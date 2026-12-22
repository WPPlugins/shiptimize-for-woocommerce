<?php
/**
 * Woo shiptimize
 * specific woo stuff should be bootstraped here
 *
 * @package shiptimize
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

include_once (SHIPTIMIZE_PLUGIN_PATH.'/includes/core/class-shiptimize.php');
include_once (SHIPTIMIZE_PLUGIN_PATH.'/includes/core/class-shiptimize-api-v3.php');
include_once (SHIPTIMIZE_PLUGIN_PATH.'/includes/class-woo-shiptimize-order.php');
include_once (SHIPTIMIZE_PLUGIN_PATH.'/includes/core/ShiptimizeOptions.php');
include_once (SHIPTIMIZE_PLUGIN_PATH.'includes/admin/class-shiptimize-shipping.php');
require_once(SHIPTIMIZE_PLUGIN_PATH . 'includes/core/class-shiptimize-method-logo.php');
require_once(SHIPTIMIZE_PLUGIN_PATH . 'includes/core/class-shiptimize-validation-route.php');

/**
 * Main shiptimize class
 * @class WooShiptimize
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- "Woo" identifies this as the WooCommerce-platform implementation of the cross-platform ShiptimizeV3/{Brand}V3 base; the class is namespaced by inheritance and instantiated only from within this plugin, never registered globally by this name
class WooShiptimize extends ShiptimizeV3 {

    /**
     * shiptimize version
     *
     * @var string
     */
    public static $version = SHIPTIMIZE_VERSION;

    public static $provinces = array(
        'ES' => array(
            'CN' => 'Canarias'
        ),
        'PT' => array(
            'IL' => 'Ilhas',
            'CT' => 'Continente'
        )
    );
    /**
     * Data version - the datamodel version
     */
    public static $data_version = '1';

    /**
     * The single instance
     *
     * @var shiptimize
     * @since 1.0.0
     */
    protected static $_instance = null;

    /**
     * is this one of our test  machines
     **/
    public static $is_dev = false;

    /**
     * The app class for woo
     *
     * @var Number
     */
    public static $SHIPTIMIZE_WOOCOMMERCE = SHIPTIMIZE_APP_KEY;

    /**
     * We use this to know if the user changed the keys
     */
    public static $OPTION_SHIPTIMIZE_CACHE_KEY = 'shiptimize_cache_key';
    public static $OPTION_SHIPTIMIZE_PUBLIC_KEY = 'shiptimize_public_key';
    public static $OPTION_SHIPTIMIZE_PRIVATE_KEY = 'shiptimize_private_key';
    public static $OPTION_PRIVATE_KEY = 'shiptimize_private_key';
    public static $OPTION_CALLBACK_URL = 'shiptimize_callbackurl';
    public static $OPTION_SHIPTIMIZE_TOKEN = 'shiptimize_token';
    public static $OPTION_SHIPTIMIZE_TOKEN_EXPIRES = 'shiptimize_token_expires';
    public static $OPTION_SHIPTIMIZE_USEWPAPI= 'shiptimize_usewpapi';

    protected $known_issues  = [];

    private function __construct(){
        global $wpdb;

        $this->db_prefix = $wpdb->prefix;
    }
private function clear_pickup_session() {

    if (!WC()->session) return;

    WC()->session->__unset('shipping_pickup_id');
    WC()->session->__unset('shipping_pickup_label');
    WC()->session->__unset('shiptimize_pickup_extended');
    WC()->session->__unset('shipping_carrier_id');
}
private function purge_order_pickup_meta($order) {

    // Must match the exact keys shiptimize_order_submited() / shiptimize_block_order_submited()
    // write (includes/admin/class-shiptimize-shipping.php) — no underscore between the two
    // words. The previous keys here never matched anything actually written, so this never
    // purged real pickup meta from an order.
    $order->delete_meta_data('shiptimizepickup');
    $order->delete_meta_data('shiptimizepickuplabel');
    $order->delete_meta_data('shiptimizepickupextended');
}

    /**
     * Singleton pattern ensures only one shiptimize instance
     * @since 1.0.0
     * @see shiptimize()
     * @return shiptimize - Main instance.
     */
    public static function instance() {

        if ( is_null( self::$_instance ) ) {
            // Test the VALUE and not only the name — defined('SHIPTIMIZE_DEV') alone made
            // define('SHIPTIMIZE_DEV', false) still switch the platform app key to dev,
            // same bug already fixed in ShiptimizeApiV3's own is_dev check.
            self::$is_dev = defined('SHIPTIMIZE_DEV') && SHIPTIMIZE_DEV;
            self::$_instance = new self();
            self::shiptimize_check_upgrade();
        }
        return self::$_instance;
    }

    public static $OPTION_LAST_AUTH_ERROR = 'shiptimize_last_auth_error';

public static function set_last_auth_error(array $data): void {
    $data['time'] = time();
    update_option(self::$OPTION_LAST_AUTH_ERROR, $data, false);
}

public static function get_last_auth_error(): ?array {
    $err = get_option(self::$OPTION_LAST_AUTH_ERROR);
    return is_array($err) ? $err : null;
}

public static function clear_last_auth_error(): void {
    delete_option(self::$OPTION_LAST_AUTH_ERROR);
}

    public function bootstrap() {

        register_activation_hook(SHIPTIMIZE_PLUGIN_FILE, array($this, 'activate'));
        register_deactivation_hook(SHIPTIMIZE_PLUGIN_FILE, array($this, 'deactivate'));
        $active_plugins = (array) get_option( 'active_plugins', array() );
        if ( is_multisite() ) {
            $network_activated_plugins = array_keys( get_site_option( 'active_sitewide_plugins', array() ) );
            $active_plugins            = array_merge( $active_plugins, $network_activated_plugins );
        }

        if ( !in_array( 'woocommerce/woocommerce.php', $active_plugins ) ) {
            add_action( 'admin_notices', array( $this, 'notice_wc_required' ) );
            return;
        }

        shiptimizeShipping::get_instance();

        if( ! $this->is_options_valid() ) {
            add_action( 'admin_notices', array( $this, 'notice_incomplete_options' ) );
        }

        $this->admin_includes();
        $this->actions();
        $this->filters();
    }

    /**
     * Detect and warn the user about known incompatibilities
     */
    public function known_issues() {
        global $shiptimize;

    }

    /**
     * Check if all the mandatory options are set
     *
     * @return bool - true if all required options are set
     * @override
     */
    public function is_options_valid(){
        $username = get_option(self::$OPTION_SHIPTIMIZE_PUBLIC_KEY);
        $password = get_option(self::$OPTION_SHIPTIMIZE_PRIVATE_KEY);

        return $username && $password;
    }

    /**
     * Declare the routes on activation, some plugins will rely on the flush rules to do stuff
     * We can't load it everytime the plugin loads
     * @param $network_wide if it's a network wordpress install denotes install for the entire network
     */
    public static function activate($network_wide) {
        global $wpdb;

        $database_version = get_option('shiptimize_db_version');
        self::log("Activating " . (is_multisite() ? 'multisite' : 'regular') . " network_wide:  $network_wide current_db " . $database_version . "plugindb " . self::$database_version);

        if($database_version < self::$database_version) {

            if ( is_multisite() && $network_wide ) {

                foreach (get_sites( ['fields'=>'ids'] ) as $blog_id) {
                    switch_to_blog($blog_id);

                    self::log("Activating site: " . site_url());

                    //This class is a singleton foreach site we need to update this manually if iterating several sites
                    $shiptimize =  WooShiptimize::instance();
                    $shiptimize->db_prefix = $wpdb->prefix;
                    WooShiptimize::_active_site($network_wide);
                    restore_current_blog();
                }

            } else {
                WooShiptimize::_active_site($network_wide);
            }

            update_option( 'shiptimize_db_version', self::$database_version );
        }
            self::shiptimize_check_upgrade();
    }

    /**
     * Activate a single website in the network
     */
    private static function _active_site($network_wide) {
         delete_option('shiptimize_labelagree');

        self::callback_url();

        // Plugin is not run when we get here..
        $shiptimize = WooShiptimize::instance();
        $shiptimize->create_shiptimize_data_model('bigint(20) unsigned ');
        $shiptimize->create_shiptimize_map_session();

        // Metrics (§telemetry) installed OFF — a merchant opts in; nothing is collected until
        // they do. Retention has a default so an unattended shop still prunes itself.
        add_option( 'shiptimize_metrics_enabled', 'no' );
        add_option( 'shiptimize_metrics_retention_days', 10 );
        add_option( 'shiptimize_ooh_activated', '0' );
    }

    /**
     * Generic plugin actions
     *
     * @return void
     */
    public function actions( ) {
        add_action( 'upgrader_process_complete', array( $this,'upgrade_function' ) ,10, 2);

        add_action('admin_enqueue_scripts', array( $this, 'shiptimize_admin_styles' ) );
        add_action('admin_enqueue_scripts', array( $this, 'shiptimize_admin_scripts' ) );

        add_action( 'wp_enqueue_scripts', array( $this, 'shiptimize_scripts' ) );
        ( new ShiptimizeMethodLogo() )->register();
        ( new ShiptimizeValidationRoute() )->register();
        add_action( 'admin_init', array( $this, 'known_issues' ) );
        add_action( 'admin_notices', array( $this, 'notice_list' ) );

        add_action( 'admin_init', array( $this, 'save_admin_settings' ) );

        add_action('parse_request', array( $this,'parse_request' ) );
        add_filter('query_vars', array( $this,'custom_query_vars' ) );

        add_action( 'rest_api_init', array( $this,'register_api_routes' ) );
        add_action('init', 'WooShiptimize::callback_url');

        add_action('woocommerce_product_options_general_product_data', [$this, 'add_hts_code_admin_field']);
        add_action('woocommerce_process_product_meta', [$this, 'save_hts_code_admin_field']);

        add_action('woocommerce_product_options_general_product_data', [$this, 'add_origin_admin_field']);
        add_action('woocommerce_process_product_meta', [$this, 'save_origin_admin_field']);


        add_action('wp_ajax_SHIPTIMIZE_clear_pickup_session_data', array($this, 'ajax_clear_pickup_session'));
        add_action('wp_ajax_nopriv_SHIPTIMIZE_clear_pickup_session_data', array($this, 'ajax_clear_pickup_session'));
        add_action('wp_ajax_shiptimize_save_wbs_title', array($this, 'ajax_save_wbs_title'));
        add_filter('pre_update_option', array($this, 'preserve_wbs_title_in_config'), 10, 3);

        add_action('woocommerce_after_checkout_validation', array($this, 'validate_mandatory_pickup_point'), 10, 2);
        add_action('woocommerce_checkout_update_order_review',[$this, 'maybe_clear_pickup_on_method_change'],20, 1);
        // Block checkout's live equivalent: fires the moment a shopper picks a different
        // rate via the Store API cart (POST /wc/store/v1/cart/select-shipping-rate), before
        // totals recalculate — confirmed from WooCommerce core (StoreApi/Routes/V1/CartSelectShippingRate.php).
        // woocommerce_checkout_update_order_review (above) is classic-checkout-only and never
        // fires for Block checkout, so without this a stale selection only got caught at order
        // submission (validate_mandatory_pickup_point_block()), never live while still browsing.
        // maybe_clear_pickup_on_method_change() ignores its argument entirely, so the same
        // method is reused as-is rather than duplicated.
        add_action('woocommerce_store_api_cart_select_shipping_rate', [$this, 'maybe_clear_pickup_on_method_change'], 20, 1);
        add_action('woocommerce_checkout_create_order', [$this, 'validate_pickup_before_order_save'], 20, 2);
        add_action('shiptimize_delete_temp_label', function($file_path) {
            if ( file_exists( $file_path ) ) {
                wp_delete_file( $file_path );
            }
        });

        //https://docs.woocommerce.com/wc-apidocs/source-class-WC_Order.html#366
        $autoexport_status = get_option('shiptimize_autoexport');
    if( strlen($autoexport_status) > 0 ){
    $status_name  =  str_replace('wc-', '', $autoexport_status);
    $action_name = 'woocommerce_order_status_' . $status_name;
    add_action( $action_name , array($this, 'auto_export'));
        }
    }

    /**
 * Save settings from WordPress admin form
 * Handles all form submissions from the shiptimize settings page
 */
public function save_admin_settings() {
        
    // Check if form was submitted
    if (!isset($_POST['submit'])) {
        return;
    }
    
    // Check page parameter in either GET or POST
    $page = isset($_GET['page']) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ( isset($_POST['page']) ? sanitize_text_field( wp_unslash( $_POST['page'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- pre-nonce page check to bail early before any data is processed
        
    if ($page !== 'shiptimize-settings') {
        return;
    }

    // Check user permissions
    if (!current_user_can('manage_options')) {
        return;
    }

    // Verify nonce
    if (!isset($_POST['shiptimize_settings_nonce']) ||
        !wp_verify_nonce(sanitize_key( wp_unslash( $_POST['shiptimize_settings_nonce'] ) ), 'shiptimize_save_settings')) {
        return;
    }

    // 1. Save credentials
    $credentials_changed = false;

    if (isset($_POST['shiptimize_public_key'])) {
        $public_key = sanitize_text_field( wp_unslash( $_POST['shiptimize_public_key'] ) );
        // Only update if it's not the obfuscated version (contains ***)
        if (strpos($public_key, '***') === false) {
            update_option('shiptimize_public_key', $public_key);
            $credentials_changed = true;
        }
    }

    if (isset($_POST['shiptimize_private_key'])) {
        $private_key = sanitize_text_field( wp_unslash( $_POST['shiptimize_private_key'] ) );
        // Only update if it's not the obfuscated version
        if (strpos($private_key, '***') === false) {
            update_option('shiptimize_private_key', $private_key);
            $credentials_changed = true;
        }
    }

    // 2. Save export status checkboxes (for preset export)
    $statuses = wc_get_order_statuses();
    foreach ($statuses as $status_key => $status_label) {
        $option_name = 'shiptimize_export_statuses-' . $status_key;
        if (isset($_POST[$option_name])) {
            update_option($option_name, 'export');
        } else {
            delete_option($option_name);
        }
    }
    // 3. Save auto-export status - FIND THE CULPRIT FIRST
if (isset($_POST['shiptimize_autoexport'])) {
    global $wpdb, $wp_filter;
    
    // NOW do the direct SQL save (since it works)
    $autoexport = sanitize_text_field( wp_unslash( $_POST['shiptimize_autoexport'] ) );
    
    // Delete old option
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- direct delete needed to bypass transient caching on options table; $wpdb->options is a WP core property, not user input
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name = %s",
        'shiptimize_autoexport'
    ));
    // phpcs:enable


    // Insert new option directly
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- direct insert needed to bypass option cache; $wpdb->options is a WP core property, not user input
    $wpdb->insert(
        $wpdb->options,
        array(
            'option_name' => 'shiptimize_autoexport',
            'option_value' => $autoexport,
            'autoload' => 'no'
        ),
        array('%s', '%s', '%s')
    );
    // phpcs:enable

           // Clear all caches
    wp_cache_flush();

    // Verify
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- verify write succeeded, cached value may not reflect latest change; $wpdb->options is a WP core property, not user input
    $verify = $wpdb->get_var($wpdb->prepare(
    "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
    'shiptimize_autoexport'
        ));
    // phpcs:enable
    }


    // 5. Save virtual products/orders options
    update_option('shiptimize_export_virtual_products', isset($_POST['shiptimize_export_virtual_products']) ? '1' : '0');
    update_option('shiptimize_export_virtual_orders', isset($_POST['shiptimize_export_virtual_orders']) ? '1' : '0');

    // 7. Save hide not free option
    update_option('shiptimize_hide_not_free', isset($_POST['shiptimize_hide_not_free']) ? '1' : '0');

    // 8. Save WP API preference
    if (isset($_POST['shiptimize_usewpapi'])) {
        update_option('shiptimize_usewpapi', sanitize_text_field( wp_unslash( $_POST['shiptimize_usewpapi'] ) ));
    }

    // 9. Save flexible checkout field mappings
    $custom_co_settings = get_option('inspire_checkout_fields_settings');
    $co_field_mappings = array();
    
    if (isset($custom_co_settings['billing'])) {
        foreach ($custom_co_settings['billing'] as $field) {
            if (isset($field['custom_field']) && isset($_POST['shiptimize_co_fields_' . $field['name']])) {
                $co_field_mappings[$field['name']] = sanitize_text_field( wp_unslash( $_POST['shiptimize_co_fields_' . $field['name']] ) );
            }
        }
    }
    
    if (isset($custom_co_settings['shipping'])) {
        foreach ($custom_co_settings['shipping'] as $field) {
            if (isset($field['custom_field']) && isset($_POST['shiptimize_co_fields_' . $field['name']])) {
                $co_field_mappings[$field['name']] = sanitize_text_field( wp_unslash( $_POST['shiptimize_co_fields_' . $field['name']] ) );
            }
        }
    }
    
    if (!empty($co_field_mappings)) {
        update_option('shiptimize_custom_checkout_fields', $co_field_mappings);
    }

    // 10. Save the key of the bpost address validation service.
    // An empty value keeps the address validator off.
    if (isset($_POST['shiptimize_address_api_key'])) {
        update_option('shiptimize_address_api_key', sanitize_text_field( wp_unslash( $_POST['shiptimize_address_api_key'] ) ));
    }

    // 11. Google Maps option. Only when its section was on the submitted page, so a form
    // without the section never changes the Google Maps settings.
    // A refused key or Map ID keeps its old value; the page then shows the error and no success message.
    $google_key_refused = false;
    $google_map_id_refused = false;
    if (isset($_POST['shiptimize_google_maps_section'])) {
        if (!ShiptimizeShipping::save_google_maps_settings($_POST, $google_map_id_refused)) {
            $google_key_refused = true;
            add_settings_error(
                'shiptimize_messages',
                'shiptimize_google_maps_key',
                $this->translate('A Google key can contain only letters, digits, "-" and "_" (10 to 100 characters).'),
                'error'
            );
        }
        if ($google_map_id_refused) {
            add_settings_error(
                'shiptimize_messages',
                'shiptimize_google_maps_map_id',
                $this->translate('A Map ID can contain only letters, digits, "-" and "_" (up to 64 characters).'),
                'error'
            );
        }
    }

    // 12. Pickup map logging switch (only when its section was on the submitted page).
    ShiptimizeShipping::save_metrics_settings($_POST);

    // Re-register callback URL with the API so the platform always has the current endpoint.
    // Only do this live API call when credentials actually changed or there's no token yet —
    // calling it unconditionally on every save (even with unchanged, masked keys) risked a
    // second back-to-back auth call from checkToken() on the redirected reload, and a
    // transient failure on either call would wipe a perfectly valid token and surface as a
    // false "settings failed" 401 even though nothing about the credentials changed.
    if ( $credentials_changed || ! get_option( 'shiptimize_token' ) ) {
        WooShiptimize::refresh_token();
    }

    // get_settings_errors() below would otherwise merge in a message still pending
    // from a previous save (same transient key WP core itself uses), duplicating the banner.
    global $wp_settings_errors;
    $wp_settings_errors = array();

    if (!$google_key_refused && !$google_map_id_refused) {
        add_settings_error(
            'shiptimize_messages',
            'shiptimize_message',
            $this->translate('Settings saved successfully.'),
            'updated'
        );
    }

    set_transient('settings_errors', get_settings_errors(), 30);
    // Redirect to prevent form resubmission
    wp_safe_redirect(add_query_arg('settings-updated', 'true', wp_get_referer()));
    exit;
}
public function validate_pickup_before_order_save($order, $data) {

    if (!WC()->session) return;

    $chosen_methods = WC()->session->get('chosen_shipping_methods');
    if (empty($chosen_methods)) return;

    $chosen_method = $chosen_methods[0];

    $packages = WC()->shipping()->get_packages();
    if (empty($packages)) return;

    $package = reset($packages);
    $rates   = $package['rates'] ?? [];

    if (!isset($rates[$chosen_method])) {
        $this->purge_order_pickup_meta($order);
        return;
    }

    $rate = $rates[$chosen_method];

    $has_pickup = false;

    // WC_Shipping_Rate::get_meta_data() returns a plain key => value array, not objects
    // with ->key/->value (that's WC_Order_Item::get_meta_data() — a different class).
    // Reading $rate->meta_data directly and expecting ->key/->value made $has_pickup
    // always false, so this ran its "no pickup" branch on every order, unconditionally
    // wiping the session and deleting the order's own pickup meta regardless of whether
    // pickup was actually selected. Confirmed present, byte-identical, in the live 4.1.4
    // release — pre-existing, not introduced this session — but invisible there: classic
    // checkout validated before this hook ran, and block checkout had no mandatory-pickup
    // check at all yet to notice the corruption.
    foreach ($rate->get_meta_data() as $meta_key => $meta_value) {
        if ($meta_key === 'has_pickup' && $meta_value == 1) {
            $has_pickup = true;
        }
    }

    if (!$has_pickup) {
        self::pickup_debug_log('validate_pickup_before_order_save: clearing (has_pickup false on chosen rate)', array(
            'chosen_method'   => $chosen_method,
            'prior_pickup_id' => WC()->session->get('shipping_pickup_id'),
        ));
        $this->clear_pickup_session();
        $this->purge_order_pickup_meta($order);
    }
}

public function maybe_clear_pickup_on_method_change($posted_data) {

    if (!WC()->session) return;

    $chosen_methods = WC()->session->get('chosen_shipping_methods');
    if (empty($chosen_methods)) return;

    $chosen_method = $chosen_methods[0];

    $packages = WC()->shipping()->get_packages();
    if (empty($packages)) return;

    $package = reset($packages);
    $rates   = $package['rates'] ?? [];

    if (!isset($rates[$chosen_method])) {
        self::pickup_debug_log('maybe_clear_pickup_on_method_change: clearing (method not in current rates)', array(
            'chosen_method'   => $chosen_method,
            'prior_pickup_id' => WC()->session->get('shipping_pickup_id'),
        ));
        $this->clear_pickup_session();
        return;
    }

    $rate = $rates[$chosen_method];

    $has_pickup = false;

    $meta_data = $rate->get_meta_data();
    if ( isset( $meta_data['has_pickup'] ) && $meta_data['has_pickup'] == 1 ) {
        $has_pickup = true;
    }

    // If new method does NOT support pickup → clear everything
    if (!$has_pickup) {
        self::pickup_debug_log('maybe_clear_pickup_on_method_change: clearing (rate lacks has_pickup meta)', array(
            'chosen_method'   => $chosen_method,
            'prior_pickup_id' => WC()->session->get('shipping_pickup_id'),
        ));
        $this->clear_pickup_session();
    }
}



    public function upgrade_function( $upgrader_object, $options ) {
        global $shiptimize;

        $current_plugin_path_name = plugin_basename( __FILE__ );

        if ($options['action'] == 'update' && $options['type'] == 'plugin' ){
            if(isset($options['plugins'])){
                foreach($options['plugins'] as $each_plugin){
                    if ($each_plugin==$current_plugin_path_name){
                        self::shiptimize_check_upgrade();
                    }
                }
            }
        }
    }

    /**
     * This hook is only called when a corresponding woocommerce_order_status_ is matched
     */
    public function auto_export($order_id) {
    global $wpdb;

    // error_log("🔥 AUTO EXPORT TRIGGERED! Order ID: $order_id");
    self::log("Auto export order_id: $order_id ");


    // Create a cache key
    $cache_key = 'shiptimize_order_status_' . $order_id;
    $exported = wp_cache_get($cache_key, 'shiptimize');

    if ($exported === false) {
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table, cached above; db_prefix is an internal constant, not user input
        $exported = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT status FROM {$wpdb->prefix}shiptimize WHERE id = %d",
                $order_id
            )
        );
        // phpcs:enable

        wp_cache_set($cache_key, $exported, 'shiptimize', 300);
    }

    self::log("Exported " . var_export($exported, true)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- debug log, dev-mode only

    // Check if not exported, then export
    if (!$exported || empty($exported[0]->status) || ($exported[0]->status != ShiptimizeOrder::$STATUS_EXPORTED_SUCCESSFULLY)) {
        WooShiptimizeOrder::export(array($order_id));
    } elseif (self::$is_dev) {
        self::log("order $order_id was already exported, status is {$exported[0]->status}: ignore");
    }
}

    /**
 * AJAX handler to clear pickup point session data
 */
public function ajax_clear_pickup_session() {
    // Verify nonce for security
    if (!isset($_POST['shiptimize_nonce']) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST['shiptimize_nonce'])), 'shiptimize_nonce')) {
        wp_send_json_error('Invalid nonce', 403);
        return;
    }

    // Clear the pickup session data
    if (WC()->session) {
        WC()->session->set('shiptimize_pickup_id', null);
        WC()->session->set('shiptimize_pickup_label', null);
        WC()->session->set('shiptimize_pickup_carrier_id', null);
    }

    // Return success
    wp_send_json_success('Pickup session data cleared');
}

public function ajax_save_wbs_title() {
    if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ), 'save_wbs_shipping_method_title' ) ) {
        wp_send_json_error( 'Invalid nonce', 403 );
        return;
    }
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_send_json_error( 'Unauthorized', 403 );
        return;
    }
    $option_key = sanitize_text_field( wp_unslash( $_POST['option_key'] ?? '' ) );
    $title      = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
    if ( ! $option_key ) {
        wp_send_json_error( 'Missing option key' );
        return;
    }
    $settings          = get_option( $option_key, array() );
    $settings['title'] = $title;
    update_option( $option_key, $settings );

    // Also persist to our own option so WBS config overwrites don't erase the title.
    if ( preg_match( '/^wbs_(\d+)_config$/', $option_key, $m ) ) {
        $st_opts          = get_option( 'wbs_' . $m[1] . '_shiptimize', array() );
        $st_opts['title'] = $title;
        update_option( 'wbs_' . $m[1] . '_shiptimize', $st_opts );
    }

    wp_send_json_success();
}

public function preserve_wbs_title_in_config( $value, $option_name, $old_value ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
    if ( preg_match( '/^wbs_(\d+)_config$/', $option_name, $m ) ) {
        $st_opts = get_option( 'wbs_' . $m[1] . '_shiptimize', array() );
        // Always inject our saved title — WBS includes its own title key in every save
        // so checking ! isset( $value['title'] ) would never fire.
        if ( ! empty( $st_opts['title'] ) ) {
            $value['title'] = $st_opts['title'];
        }
    }
    return $value;
}

    /**
     * Append stuff
     */
    public function filters(){
        // Totals filter: for emails (no WC endpoint active during email generation).
        add_filter('woocommerce_get_order_item_totals', array($this, 'inject_pickup_into_totals'), 10, 2);
        // Classic checkout: hook fires inside the shipping address <address> block (WC 8.7+).
        add_action('woocommerce_order_details_after_customer_address', array($this, 'output_pickup_in_shipping_address'), 10, 2);
        // Block checkout: filter the rendered shipping address block HTML directly.
        add_filter('render_block', array($this, 'inject_pickup_in_shipping_block'), 10, 2);

        add_filter( 'woocommerce_hidden_order_itemmeta', function( $keys ) {
            return array_merge( $keys, [ 'has_pickup', 'pickup_mandatory', 'is_international', 'carrier_id' ] );
        });

        /**
         * Add spanish special zones like canary islands
         */
        add_filter( 'woocommerce_states', array($this, 'add_states') );

        add_filter( 'woocommerce_package_rates', array( $this, 'rates_filter'), 10, 2 );
    }

    /**
     * Checks exclude classes if defined to determine if the rate is valid
     **/
    public function is_rate_valid( $r , $package ) {
        $options = get_option( 'woocommerce_' . $r->method_id . '_' . $r->instance_id . '_settings' );

        if( isset( $options['excludeclasses'] ) && $options['excludeclasses'] ) {
            WooShiptimize::log( $r->label );
            $opt_exclude_classes = explode( ',', $options['excludeclasses'] );
            $contains_classes_to_exclude = false;

            // Check if the package contains products that have at least one of the selected classes
            foreach ( $package['contents'] as $key => $item ) {
                foreach ( $opt_exclude_classes  as $c2exclude ) {
                    $terms = get_the_terms( $item['product_id'], 'product_shipping_class' );
                    if ( $terms ) {
                        foreach( $terms as $term ) {
                            $contains_classes_to_exclude |=  $term->term_id == $c2exclude ;
                        }
                    }
                }
            }

            WooShiptimize::log("contains class " . ( $contains_classes_to_exclude ? 1 : 0 ));
            return !$contains_classes_to_exclude;
        }

        return true;
    }

    /**
     * Allow users to choose, if free shipping, then hide anything not free
     * Also check if exclude classes is set inside the shipping method
     **/
    public function rates_filter ( $rates, $package ) {
    // Check if hide not free enabled
    $free_not_local = false;
    if ( get_option('shiptimize_hide_not_free') ) {
        $free = array();
        foreach ( $rates as $id => $r) {
            if ( $r->cost == 0 && $this->is_rate_valid( $r, $package ) ) {
                $free_not_local |= ($r->method_id != 'local_pickup');
                $free[$id] = $r;
            }
        }

        if ( !empty( $free ) && $free_not_local) {
            $rates = $free;
        }
    }

    // Check for exclude classes and add pickup metadata
    $newrates = array();
    foreach ( $rates as $id => $r) {

        // Add pickup metadata
        $hasPickup = $this->check_if_has_pickup_safe($r);

        $hasPickup['status'] ? $r->add_meta_data( 'has_pickup', 1, true ) : null;
        isset($hasPickup['is_international']) && $hasPickup['is_international'] ? $r->add_meta_data( 'is_international', 1, true ) : false;
        ($hasPickup['status'] && isset($hasPickup['pickupMandatory']) && $hasPickup['pickupMandatory']) ? $r->add_meta_data( 'pickup_mandatory', 1, true ) : null;

        if( $this->is_rate_valid($r, $package) ) {
            $newrates[$id] = $r ;
        }
    }

    return $newrates;
}


    public function check_if_has_pickup_safe($rate){
    $carrierId = $rate->get_id();
    if (!$carrierId) {
        // STM-374: include 'is_international' in every early return so callers
        // can read it unconditionally without "Undefined array key" warnings.
        return ['status' => 0, 'pickupMandatory' => false, 'is_international' => false];
    }

    // Construct option name from carrier ID (e.g., shipping_shiptimize_30:7 -> woocommerce_shipping_shiptimize_30_7_settings)
    $carrier_id_formatted = str_replace(':', '_', $carrierId);
    $option_name = 'woocommerce_' . $carrier_id_formatted . '_settings';
    $settings = get_option($option_name);

    if (!$settings) {
        // STM-374: include 'is_international' in every early return so callers
        // can read it unconditionally without "Undefined array key" warnings.
        return ['status' => 0, 'pickupMandatory' => false, 'is_international' => false];
    }

    // Extract carrier ID number for response
    preg_match('/\d+/', $carrierId, $matches);
    $carrier_id_number = $matches[0] ?? null;

    if (!$carrier_id_number) {
        // STM-374: include 'is_international' in every early return so callers
        // can read it unconditionally without "Undefined array key" warnings.
        return ['status' => 0, 'pickupMandatory' => false, 'is_international' => false];
    }

    // Get carrier object and check if pickup is available
    $shiptimize_shipping = shiptimizeShipping::get_instance();
    $carrier = $shiptimize_shipping->get_shiptimize_carrier($carrierId);
    $hasPickup = shiptimizeShipping::is_carrier_pickup_able($carrier);

    if (!$hasPickup) {
        // STM-374: include 'is_international' in every early return so callers
        // can read it unconditionally without "Undefined array key" warnings.
        return ['status' => 0, 'pickupMandatory' => false, 'is_international' => false];
    }

    // Build response based on settings
    $response = ['status' => 1, 'carrier_id' => $carrier_id_number, 'pickupMandatory' => false];

    // Check pickup behavior from settings - prioritize service_level
    if ( ( defined( 'GLSDK_BRAND' ) && defined( 'SHIPTIMIZE_BRAND' ) && SHIPTIMIZE_BRAND === GLSDK_BRAND ) && isset($settings['service_level'])) {
        $response['service_level'] = $settings['service_level'];
        $response['is_international'] = false;
        $international_service_levels = [307, 'BPSML04'];

        // Check if this is an international service level
        if (in_array($settings['service_level'], $international_service_levels)) {
            $response['is_international'] = true;
        }

        if (shiptimizeShipping::is_service_level_pickup_able($carrier, $settings['service_level'])) {
            $response['pickupMandatory'] = true;
            $response['status'] = 1; // Show pickup
        } else {
            $response['status'] = 0; // Don't show pickup for other service levels
        }
    } elseif (isset($settings['pickupbehaviour'])) {
        // Fallback to pickupbehaviour setting if service_level not set
        if ($settings['pickupbehaviour'] == WooShiptimizeOrder::$PICKUP_BEHAVIOUR_MANDATORY) {
            $response['pickupMandatory'] = true;
            $response['status'] = 1;
        } elseif ($settings['pickupbehaviour'] == WooShiptimizeOrder::$PICKUP_BEHAVIOUR_IMPOSSIBLE) {
            $response['pickupMandatory'] = false;
            $response['status'] = 0;
        } else {
            // Optional pickup behaviour
            $response['pickupMandatory'] = false;
            $response['status'] = 1;
        }
    } else {
        // Default: no pickup available
        $response['status'] = 0;
    }

    return $response;
}
    /**
     * If user choose to add provinces then display them
     */
    public function add_states ($states) {
        if( !get_option('shiptimize_provinces',false)){
            return $states;
        }

        foreach ( WooShiptimize::$provinces as $country => $values){
            foreach ($values as $code => $name) {
                $states[$country][$code] = $name;
            }
        }
        return $states;
    }


    public function parse_request( $wp ='' ) {

        if( !empty( $wp->query_vars['shiptimize_update'] ) ) {
            // The legacy route (?shiptimize_update=1, /shiptimize-callback) checks the same signature as the REST
            // route does in rest_update_permission_callback(); without it anyone could post a status update.
            if ( ! $this->legacy_update_signed() ) {
                self::log( 'legacy callback: signature missing or invalid — rejected', true );
                wp_send_json( array( 'Error' => 'Invalid Signature' ), 401 );
            }
            $this->api_update();
        }

        if( !empty( $wp->query_vars['shiptimize_create_account'] ) ) {
            $this->create_account();
        }
    }

    /**
     * Is this legacy-route callback signed? Accepted over the current callback URL and over the pre-3.1.45 URL
     * <home>/shiptimize-callback, which a shop registered before 3.1.45 may still be signed with. Both are this
     * shop's own addresses; the signature still needs the private key.
     *
     * @return bool
     */
    private function legacy_update_signed() {
        $data = json_decode( (string) file_get_contents( 'php://input' ) );
        if ( ! $data || ! isset( $data->Hash ) ) {
            return false;
        }
        $api    = self::get_api();
        $status = isset( $data->Status ) ? $data->Status : '';
        $tid    = isset( $data->TrackingId ) ? $data->TrackingId : '';
        $urls   = array( self::get_callback_url(), rtrim( get_home_url(), '/' ) . '/shiptimize-callback' );
        foreach ( $urls as $url ) {
            if ( $api && $api->validate_update_request( $status, $tid, $url, $data->Hash ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * when the api sends an update
     */
    public function api_update( $request = '' ) {
        // GET getshippingmethods — no body, Action comes from query string.
        if ( $request instanceof WP_REST_Request && $request->get_method() === 'GET' ) {
            if ( $request->get_param( 'Action' ) === 'getshippingmethods' ) {
                wp_send_json( shiptimizeShipping::get_shipping_methods() );
            } else {
                wp_send_json_error( [ 'Error' => 'Unknown action' ], 400 );
            }
            return;
        }

        // When called via REST, $request is a WP_REST_Request; body was already
        // HMAC-validated by rest_update_permission_callback before we get here.
        if ( $request instanceof WP_REST_Request ) {
            $content = $request->get_body();
        } else {
            // Legacy rewrite-rule route (registered only when "use WP REST API" is
            // disabled — see callback_url()) has no permission_callback gate the way
            // the REST route does, so it must validate the same HMAC signature itself
            // before doing anything with the payload.
            $content = file_get_contents( 'php://input' );
            if ( ! $this->validate_update_payload( $content ) ) {
                wp_send_json_error( [ 'Error' => 'Unauthorized' ], 401 );
                return;
            }
        }

        self::log( 'API_UPDATE ' . wp_json_encode( $content ) );

        if ( ! trim( $content ) ) {
            wp_send_json_error( [ 'Error' => 'No content' ], 400 );
            return;
        }

        $data = json_decode( $content );
        if ( ! is_object( $data ) ) {
            wp_send_json_error( [ 'Error' => 'Invalid JSON' ], 400 );
            return;
        }

        foreach ( array( 'Action', 'ShopItemId', 'Status', 'TrackingId', 'TrackingUrl' ) as $field ) {
            if ( isset( $data->$field ) && ! is_scalar( $data->$field ) ) {
                wp_send_json_error( array( 'Error' => 'Invalid field: ' . $field ), 400 );
                return;
            }
        }
        $data = self::sanitize_deep( $data );
        if ( isset( $data->TrackingUrl ) ) {
            $data->TrackingUrl = esc_url_raw( $data->TrackingUrl, array( 'http', 'https' ) );
        }

        // Sanitize scalar fields before any use.
        $action      = isset( $data->Action ) ? sanitize_text_field( $data->Action ) : '';
        $shop_item_id = isset( $data->ShopItemId ) ? absint( $data->ShopItemId ) : 0;

        // Fire action only after payload is confirmed valid, passing a sanitized copy —
        // do_action() consumers (built-in or third-party) should never receive raw
        // request-derived strings, even though this endpoint is HMAC-gated above.
        do_action( 'SHIPTIMIZE_api_update', $data );

        if ( $action === 'getshippingmethods' ) {
            wp_send_json( shiptimizeShipping::get_shipping_methods() );
            return;
        }

        if ( empty( $shop_item_id ) ) {
            wp_send_json_error( [ 'Error' => 'Missing ShopItemId' ], 400 );
            return;
        }

        $order = new WooShiptimizeOrder( $shop_item_id );

        if ( ! empty( $data->Status ) ) {
            $order->set_status_from_api( sanitize_text_field( $data->Status ) );
        }

        if ( ! empty( $data->TrackingId ) ) {
            $order->set_tracking_id(
                sanitize_text_field( $data->TrackingId ),
                sanitize_text_field( isset( $data->TrackingUrl ) ? $data->TrackingUrl : '' )
            );
        }

        wp_send_json( [ 'msg' => 'update done' ] );
    }

    public function register_api_routes () {
        // APP Sends updates (POST) and fetches shipping method list (GET).
        // GET retained because the shiptimize backend legacy client uses it;
        // dropping it would cause 404s on the consumer side.
        register_rest_route( 'shiptimize/v1', '/update', array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => array( $this, 'api_update' ),
            'permission_callback' => array( $this, 'rest_update_permission_callback' ),
        ) );

        register_rest_route( 'shiptimize/v1', '/update', array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => array( $this, 'api_update' ),
            'permission_callback' => array( $this, 'rest_update_permission_callback' ),
        ) );
    }

    /**
     * Validate HMAC signature before the REST route callback runs.
     * Returns false (→ 401) for missing payload, missing Hash, or HMAC mismatch.
     * Mirrors the fix applied to the bpost plugin's REST endpoint.
     *
     * @param WP_REST_Request $request
     * @return bool
     */
    public function rest_update_permission_callback( $request ) {
        // GET getshippingmethods is read-only and carries no sensitive payload —
        // method names are not secret and the endpoint URL is already public.
        if ( $request->get_method() === 'GET' && $request->get_param( 'Action' ) === 'getshippingmethods' ) {
            return true;
        }

        $valid = $this->validate_update_payload( $request->get_body() );

        // Signed: send an owed OOH state and run the hourly retention sweep of the map-session
        // table, whether logging is on or off (there is no cron). Before api_update(), which ends
        // the request. Once per request: WordPress can call a permission callback again.
        static $telemetry_done = false;
        if ( $valid && ! $telemetry_done ) {
            $telemetry_done = true;
            ShiptimizeShipping::send_pending_ooh_state();
            ShiptimizeShipping::prune_map_sessions();
        }

        return $valid;
    }

    private function validate_update_payload( $content ) {
        if ( ! $content ) {
            self::log( 'validate_update_payload: empty body — rejected', true );
            return false;
        }

        $data = json_decode( $content );
        if (
            ! is_object( $data ) ||
            ! isset( $data->HashV2, $data->SignatureVersion ) ||
            ! is_int( $data->SignatureVersion ) ||
            2 !== $data->SignatureVersion
        ) {
            self::log( 'validate_update_payload: invalid HashV2/SignatureVersion — rejected', true );
            return false;
        }

        foreach ( array( 'Action', 'ShopItemId', 'Status', 'TrackingId', 'TrackingUrl', 'HashV2' ) as $field ) {
            if ( isset( $data->$field ) && ! is_scalar( $data->$field ) ) {
                self::log( 'validate_update_payload: invalid signed field — rejected', true );
                return false;
            }
        }

        $api                = self::get_api();
        $signature_version  = $data->SignatureVersion;
        $action             = isset( $data->Action )      ? $data->Action      : '';
        $shop_item_id       = isset( $data->ShopItemId )  ? $data->ShopItemId  : '';
        $status             = isset( $data->Status )      ? $data->Status      : '';
        $tid                = isset( $data->TrackingId )  ? $data->TrackingId  : '';
        $turl               = isset( $data->TrackingUrl ) ? $data->TrackingUrl : '';

        $valid = $api->validate_update_request_v2( $signature_version, $action, $shop_item_id, $status, $tid, $turl, $data->HashV2 );
        if ( ! $valid ) {
            self::log( 'validate_update_payload: HMAC v2 mismatch — rejected', true );
        }

        return $valid;
    }

    /**
     * Recursively sanitize every string leaf of a json_decode()'d value, preserving
     * its object/array shape. Used before handing request-derived data to do_action()
     * so hook consumers never see raw, unsanitized request strings.
     *
     * @param mixed $value
     * @return mixed
     */
    private static function sanitize_deep( $value ) {
        if ( is_string( $value ) ) {
            return sanitize_text_field( $value );
        }
        if ( is_array( $value ) ) {
            return array_map( [ __CLASS__, 'sanitize_deep' ], $value );
        }
        if ( is_object( $value ) ) {
            $out = new stdClass();
            foreach ( $value as $k => $v ) {
                $out->$k = self::sanitize_deep( $v );
            }
            return $out;
        }
        return $value;
    }

    /**
     * Define routes
     * - to receive calls from the api
     */
    public static function callback_url(){
        global $wp_rewrite;


        if(!$wp_rewrite || get_option(self::$OPTION_SHIPTIMIZE_USEWPAPI)){
            return;
        }


        $rules = get_option( 'rewrite_rules' );
        $allrulesset = isset( $rules['^shiptimize-callback/?'] ) && isset( $rules['^shiptimize-create-account'] );

        if ( !$rules ||  $allrulesset) {
            return;
        }

        WooShiptimize::log("Add route for shiptimize callback ");
        add_rewrite_rule(
            '^shiptimize-callback/?',
            'index.php?shiptimize_update=1',
            'top'
        );

        $wp_rewrite->flush_rules( true );
    }

    public function custom_query_vars($vars){
        $vars[] = 'shiptimize_update';
        $vars[] = 'shiptimize_create_account';
        return $vars;
    }

    /**
     * Should the checkout load the centralized pickup-map widget (map-widget spec §6.1)?
     *
     * TRUE  -> the built widget bundle is enqueued, under the HISTORICAL `shiptimize_script`
     *          handle, so every existing localization (shiptimize_vars, shiptimize_carriers,
     *          the wp_footer globals) still reaches it and the widget self-boots.
     * FALSE -> the historical assets/js/shiptimize.js loads, unchanged.
     *
     * Merchants/support flip it with the `shiptimize_use_new_pickup_widget` option (0/1);
     * default is ON. The endpoints speak BOTH save protocols (NOTES §1.2), so a persisted
     * selection survives switching either direction.
     *
     * @return bool
     */
    public static function use_new_pickup_widget() {
        $configured = get_option( 'shiptimize_use_new_pickup_widget', null );
        return ( null === $configured || '' === $configured ) ? true : (bool) (int) $configured;
    }

    /**
     * Enqueue frontend scripts && styles
     */
    public function shiptimize_scripts( ) {
        if ( ! function_exists( 'is_checkout' ) || ( ! is_checkout() && ! is_cart() ) ) {
            return;
        }

        if(get_option('shiptimize_pickupdisable')){
            return;
        }

        // wc-blocks-data-store — required because we read wp.data.select('wc/store/cart')
        // in ShiptimizeBlockCheckout. Without this declaration WooCommerce logs a
        // console warning about undeclared access to wcBlocksData.
        // The dependency is optional: if WC Blocks is not active the handle simply
        // does not exist and WordPress silently skips it.
        $deps = array( 'jquery' );
        if ( wp_script_is( 'wc-blocks-data-store', 'registered' ) ) {
            $deps[] = 'wc-blocks-data-store';
        }

        // §6.1: the plugin ships a BUILT widget bundle (assets/map-widget/) and never compiles
        // widget source. Same script HANDLE either way, so every localization below (and the
        // wc-blocks-data-store dep above) attaches to whichever frontend is active.
        $use_widget = self::use_new_pickup_widget();
        $front_js   = $use_widget
            ? 'assets/map-widget/pickup-map-widget.woocommerce.js'
            : 'assets/js/shiptimize.js';

        wp_register_script('shiptimize_script' , SHIPTIMIZE_PLUGIN_URL.$front_js, $deps, SHIPTIMIZE_VERSION, true );
        wp_enqueue_script( 'shiptimize_script');
        wp_localize_script('shiptimize_script', 'shiptimize_vars', array(
            'nonce'    => wp_create_nonce('shiptimize_nonce'),
            'ajax_url' => admin_url('admin-ajax.php'),
        ));

        // API FilterType labels take precedence in the widget. This translation is a
        // fallback for GLS Denmark responses that omit the label dictionary; it does
        // not change a point's numeric Type. Other carriers can supply their labels
        // directly through FilterType (or the supported marker-list filters shape).
        wp_localize_script('shiptimize_script', 'shiptimize_labels', array(
            'point_type_70_0' => $this->translate('Parcel Shop'),
        ));

        // Expose the raw carriers config for the map-widget adapter's synchronous
        // carriers()/mapFields() (map-widget adapters/woocommerce NOTES §1.3). Raw API
        // carriers only — Id/Name/OptionList with IsPickup flags — nothing secret.
        wp_add_inline_script(
            'shiptimize_script',
            'var shiptimize_carriers = ' . wp_json_encode(json_decode(get_option('shiptimize_carriers', '[]'))) . ';',
            'before'
        );

        // Inject initial PUDO state so shiptimize-state.js can bootstrap from
        // a single reliable source rather than reading globals or DOM attributes.
        wp_localize_script(
            'shiptimize_script',
            'shiptimizeInitialState',
            ShiptimizeShipping::get_instance()->get_checkout_initial_state()
        );


        // The widget ships its own stylesheet (the sp-* theme); the legacy one styles the
        // legacy frontend. Leaflet's CSS is NOT enqueued here — the widget injects it with the
        // lazily-loaded map bundle on first open (§6.3).
        $front_css = $use_widget
            ? 'assets/map-widget/pickup-map-widget.css'
            : 'assets/css/shiptimize.css';

        // Assuming you have SHIPTIMIZE_VERSION defined somewhere
        wp_register_style( 'shiptimize_style', SHIPTIMIZE_PLUGIN_URL.$front_css, array(), SHIPTIMIZE_VERSION );
        wp_register_style( 'shiptimize_checkout_style', SHIPTIMIZE_PLUGIN_URL.'assets/css/checkout.css', array(), SHIPTIMIZE_VERSION );
        wp_enqueue_style( 'shiptimize_style' );
        wp_enqueue_style( 'shiptimize_checkout_style' );

    }


    /**
     * Enqueue admin styles
     */
    private function should_load_shiptimize_admin_assets( $hook_suffix ) {
        if ( 'settings_page_shiptimize-settings' === $hook_suffix ) {
            return true;
        }

        $screen = get_current_screen();
        if ( ! $screen ) {
            return false;
        }

        if ( false !== strpos( $screen->id, 'woocommerce' ) ) {
            return true;
        }

        return in_array( $screen->post_type, array( 'shop_order', 'product' ), true );
    }

    public function shiptimize_admin_styles( $hook_suffix ) {
        if ( ! $this->should_load_shiptimize_admin_assets( $hook_suffix ) ) {
            return;
        }

        wp_register_style( 'shiptimize_admin_styles', SHIPTIMIZE_PLUGIN_URL.'assets/css/shiptimize-admin.css', array(), SHIPTIMIZE_VERSION);
        wp_enqueue_style( 'shiptimize_admin_styles' );
    }

    /**
     * Enqueue admin scripts
     */
    public function shiptimize_admin_scripts( $hook_suffix ) {
        if ( ! $this->should_load_shiptimize_admin_assets( $hook_suffix ) ) {
            return;
        }

        wp_register_script('shiptimize_admin_script' , SHIPTIMIZE_PLUGIN_URL.'assets/js/shiptimize-admin.js', array ( 'jquery' ), SHIPTIMIZE_VERSION, true );
        wp_enqueue_script( 'shiptimize_admin_script');
        wp_localize_script('shiptimize_admin_script', 'shiptimize_ajax_object', [
            'nonce'     => wp_create_nonce('label_print_nonce'),
            'wbs_nonce' => wp_create_nonce('shiptimize_wbs_settings'),
        ]);
    }

    /**
     *
     * @return void
     */
    public static function deactivate() {
    }

    /**
     *
     */
    public static function uninstall() {

    }

    /**
     * Only clean the data if people explicitly want to clear it, for it may hinder information preservation
     * if the user wants to say: re-install the plugin.
     */
    public static function clear_SHIPTIMIZE_data(){
        $shiptimize = new WooShiptimize();
        $shiptimize->drop_shiptimize_data_model();
    }


    public function welcome() {
        if (!get_option('SHIPTIMIZE_VERSION')) {
            add_option( 'SHIPTIMIZE_VERSION', WooShiptimize::$version );
            wp_safe_redirect( esc_url( admin_url() ) );
            exit;
        }
    }

    /**
     * bootstrap admin
     */
    public function admin_includes() {
        if( is_admin() ){
            include_once ( SHIPTIMIZE_PLUGIN_PATH . 'includes/admin/class-shiptimize-order-ui.php' );
            include_once ( SHIPTIMIZE_PLUGIN_PATH . 'includes/admin/class-shiptimize-options-ui-default.php' );
        }
    }

    /**
     *  Display a list of notices like known incompatibilities
     */
    public function notice_list(){
        if(! count($this->known_issues) ){
            return;
        }
        ?>
        <div class='notice notice-warning'>
            <?php
            foreach($this->known_issues as $notice){
                echo '<p>' . esc_html( $notice ) . '</p>';
            }
            ?>
        </div>
        <?php
    }

    /**
     * Notify the user that they should set credentials
     *
     */
    public function notice_incomplete_options ( ) {
        ?>
        <div class="notice notice-error">
            <p>
                <?php echo esc_html( $this->translate( 'To use shiptimize you must ' ) ); ?>
                <a href="<?php echo esc_url( admin_url( 'options-general.php?page=shiptimize-settings' ) ); ?>">
                <?php echo esc_html( $this->translate( 'set your credentials' ) ); ?>
                </a>
            </p>
        </div>
        <?php
    }

    /**
     * if wc is not installed notify user
     */
    public function notice_wc_required() {
        ?>
        <div class="error">
            <p><?php echo esc_html( $this->translate( 'shiptimize requires WooCommerce to be installed and activated!' ) ); ?></p>
        </div>
        <?php
    }

    /**
     * Adds pickup point + tracking rows to the order totals section (pages and emails).
     *
     * @param array    $total_rows
     * @param WC_Order $order
     * @return array
     */
    public function inject_pickup_into_totals( $total_rows, $order ) {
        // On pages output_pickup_in_shipping_address() handles display; this runs for emails only.
        if ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'view-order' ) ) {
            return $total_rows;
        }

        global $shiptimize;

        $pickup_id    = $order->get_meta( 'shiptimizepickup',      true );
        $pickup_label = $order->get_meta( 'shiptimizepickuplabel', true );
        $tracking_id  = $order->get_meta( 'shiptimize_tracking_id', true );
        if ( ! $tracking_id ) {
            $tracking_id = $order->get_meta( 'shiptimize_trackingid', true );
        }

        $extra = [];

        if ( $pickup_id && $pickup_label ) {
            $extra['pickup_point'] = [
                'label' => esc_html( $shiptimize ? $shiptimize->translate( 'Pickup Point' ) : __( 'Pickup Point', 'shiptimize-for-woocommerce' ) ) . ':',
                'value' => esc_html( $pickup_label ),
            ];
        }

        if ( $tracking_id ) {
            $trackingurl = $order->get_meta( 'shiptimize_trackingurl', true );
            $extra['shiptimize_tracking'] = [
                'label' => esc_html( $this->translate( 'Tracking' ) ) . ':',
                'value' => $trackingurl
                    ? '<a href="' . esc_url( $trackingurl ) . '" target="_blank">' . esc_html( $tracking_id ) . '</a>'
                    : esc_html( $tracking_id ),
            ];
        }

        if ( empty( $extra ) ) {
            return $total_rows;
        }

        $new_rows = [];
        $inserted = false;
        foreach ( $total_rows as $key => $row ) {
            $new_rows[ $key ] = $row;
            if ( 'shipping' === $key ) {
                foreach ( $extra as $ekey => $erow ) {
                    $new_rows[ $ekey ] = $erow;
                }
                $inserted = true;
            }
        }

        if ( ! $inserted ) {
            foreach ( $extra as $ekey => $erow ) {
                $new_rows[ $ekey ] = $erow;
            }
        }

        return $new_rows;
    }

    /**
     * Outputs the pickup point inside the shipping address column on order pages.
     * Hook woocommerce_order_details_after_customer_address fires inside <address>
     * for both billing and shipping — we only act on the shipping address.
     *
     * @param string   $address_type 'billing' or 'shipping'
     * @param WC_Order $order
     */
    public function output_pickup_in_shipping_address( $address_type, $order ) {
        if ( 'shipping' !== $address_type ) {
            return;
        }

        // Only inject on order-detail pages — not in emails.
        // Emails use inject_pickup_into_totals() instead, which places the pickup
        // point in the order totals table where the phone number cannot follow it.
        if ( ! is_wc_endpoint_url( 'order-received' ) && ! is_wc_endpoint_url( 'view-order' ) ) {
            return;
        }

        $pickup_id    = $order->get_meta( 'shiptimizepickup',      true );
        $pickup_label = $order->get_meta( 'shiptimizepickuplabel', true );

        if ( ! $pickup_id || ! $pickup_label ) {
            return;
        }

        global $shiptimize;
        $title = $shiptimize ? $shiptimize->translate( 'Pickup Point' ) : __( 'Pickup Point', 'shiptimize-for-woocommerce' );
        echo '<p class="shiptimize-pickup-in-address"><strong>' . esc_html( $title ) . '</strong> ' . esc_html( $pickup_label ) . '</p>';
    }

    /**
     * Block-based checkout: appends the pickup label inside the rendered
     * woocommerce/order-confirmation-shipping-address block HTML.
     * Fires on render_block for every block; bails immediately for any other block.
     *
     * @param string $block_content Rendered HTML
     * @param array  $block         Block data
     * @return string
     */
    public function inject_pickup_in_shipping_block( $block_content, $block ) {
        if ( 'woocommerce/order-confirmation-shipping-address' !== $block['blockName'] ) {
            return $block_content;
        }

        $order_id = absint( get_query_var( 'order-received' ) );
        if ( ! $order_id ) {
            return $block_content;
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return $block_content;
        }

        $pickup_id    = $order->get_meta( 'shiptimizepickup',      true );
        $pickup_label = $order->get_meta( 'shiptimizepickuplabel', true );

        if ( ! $pickup_id || ! $pickup_label ) {
            return $block_content;
        }

        global $shiptimize;
        $title       = $shiptimize ? $shiptimize->translate( 'Pickup Point' ) : __( 'Pickup Point', 'shiptimize-for-woocommerce' );
        $pickup_html = '<p class="shiptimize-pickup-in-address"><strong>' . esc_html( $title ) . '</strong> ' . esc_html( $pickup_label ) . '</p>';

        // Insert after the </address> closing tag inside the block.
        return str_replace( '</address>', '</address>' . $pickup_html, $block_content );
    }

    /**
     * Everytime someone requests the api... make sure we have a valid token
     *
     * @param $force_refresh boolean - force refresh always get a new instance
     * - relevant for network activations where we will be iterating through several sites
     * @override
     */
    public static function get_api( $force_refresh = false ){
        if( self::$api != null && !$force_refresh) {
            return self::$api;
        }

        $app_key = self::$is_dev ? SHIPTIMIZE_DEV_APP_KEY : SHIPTIMIZE_APP_KEY;

        self::$api = shiptimizeApiV3::instance(
            get_option( self::$OPTION_SHIPTIMIZE_PUBLIC_KEY),
            get_option( self::$OPTION_SHIPTIMIZE_PRIVATE_KEY),
            $app_key,
            get_option( 'shiptimize_test' ),
            get_option( 'shiptimize_token' ),
            get_option('shiptimize_token_expires') );

        return self::$api;
    }

    /**
     * string return the callback_url used by the api to push updates to the plugin
     */
    public static function get_callback_url() {
        $homeurl     = rtrim( get_home_url(), '/' );
        $callbackurl = $homeurl . '/wp-json/shiptimize/v1/update';

        WooShiptimize::log("Callbackurl $callbackurl");
        update_option('shiptimize_callbackurl', $callbackurl);

        return $callbackurl;
    }

    /**
     * Load the carriers
     *
     */
    protected static function refresh_carriers() {
        if ( self::$api->get_token_string() && self::$api->is_token_valid()  ) {
            $response  = self::$api->get_carriers();

            $carriers = !isset($response->Error) ? $response : null;
            update_option('shiptimize_carriers', wp_json_encode($carriers));

            // because there is only one of each and we don't want to polute the db by repeating it at nausium
            $serviceLevelIds = array();
            if($carriers){
                foreach ( $carriers as $c ){
                    if( isset($c->OptionList)){
                        foreach($c->OptionList as $option){
                            if($option->Type == 1){
                                $serviceLevelIds[$c->Id] = $option->Id;
                            }
                        }
                    }
                }
            }

            update_option('shiptimize_servicelevelids', $serviceLevelIds);

            // Extract Google Maps key from OtherInfo (Type=1) on any carrier that provides it.
            $maps_key = '';
            if ( $carriers ) {
                foreach ( $carriers as $c ) {
                    if ( ! empty( $c->OtherInfo ) && is_array( $c->OtherInfo ) ) {
                        foreach ( $c->OtherInfo as $info ) {
                            if ( isset( $info->Type ) && 1 == $info->Type && ! empty( $info->Value ) ) {
                                $maps_key = $info->Value;
                                break 2;
                            }
                        }
                    }
                }
            }
            // A successful refresh is authoritative, including a removed key.
            if ( is_array( $carriers ) ) {
                update_option( 'shiptimize_maps_key_api', $maps_key );
            }

            if(class_exists('shiptimizeShipping')){
                self::log("clear_carrier_classes");
                shiptimizeShipping::clear_carrier_classes();
            }
            else {
                $message  = "Class shiptimizeShipping not found; can't update the carrier classes. File should be at " . SHIPTIMIZE_PLUGIN_PATH . 'includes/admin/class-shiptimize-shipping.php. Does the file exist? ' . (file_exists(SHIPTIMIZE_PLUGIN_PATH . 'includes/admin/class-shiptimize-shipping.php') ? 'Yes': 'No');
                self::log($message);
            }

            return $carriers;
        }

        return null;
    }

    /**
     * Push all enabled WooCommerce shipping methods to the platform so they
     * appear as suggestions in the Rulebook condition dropdown.
     * Called after a successful token refresh.
     */
    /**
     * Get the pickup points
     * If the token was invalidated try to get it and refresh the carriers
     * @param mixed $address
     * @param int $shipping_method_id
     *
     */
    public static function get_pickup_locations($address, $shipping_method_id){
        $api = self::get_api();
        $pickup_points  = $api->get_pickup_locations( $address, $shipping_method_id);
        if( isset($pickup_points->Error) && $pickup_points->Error->Id == 401 ){
            WooShiptimize::refresh_token(); // Try to get a new token once!
            $pickup_points  = $api->get_pickup_locations( $address, $shipping_method_id);
        }

        return $pickup_points;
    }

    /**
     * Request a new token
     * Since changes to the carrier options in the app will invalidate the token we must also refresh the carriers
     * Every time we refresh the token
     */
public static function refresh_token() {
    global $woocommerce;

    self::log("Refresh Token");

    // Clear previous error so we don't show stale info after a success.
    self::clear_last_auth_error();

    // Ensure api instance exists
    self::get_api();

    $callback = self::get_callback_url();
    $wc_ver   = isset($woocommerce->version) ? $woocommerce->version : '';
    $pl_ver   = WooShiptimize::$version;

    // { httpCode, response, error, rawBody, headers, requestId, ... }
    $tokenresp = self::$api->get_token($callback, $wc_ver, $pl_ver);

    $token = '';
    $tokenexpires = '';

    // 1) Transport errors (wp_remote_request failed)
    // In the improved send_to_api(), transport errors return httpCode = 0 (or missing)
    if (is_object($tokenresp) && (empty($tokenresp->httpCode) || (int)$tokenresp->httpCode === 0)) {
        self::set_last_auth_error([
            'type'      => 'transport',
            'http_code' => $tokenresp->httpCode ?? 0,
            'message'   => $tokenresp->error ?? 'Request failed before reaching API (transport error).',
            'raw'       => $tokenresp->rawBody ?? null,
            'requestId' => $tokenresp->requestId ?? null,
        ]);

        update_option(self::$OPTION_SHIPTIMIZE_TOKEN, $token);
        update_option(self::$OPTION_SHIPTIMIZE_TOKEN_EXPIRES, $tokenexpires);
        return '';
    }

    // 2) API-level failure (401/403/etc) -> store actual HTTP + body for support
    if (is_object($tokenresp) && ((int)$tokenresp->httpCode < 200 || (int)$tokenresp->httpCode >= 300)) {
        self::set_last_auth_error([
            'type'      => 'http',
            'http_code' => (int) $tokenresp->httpCode,
            'message'   => $tokenresp->error ?: 'Token request failed.',
            'raw'       => $tokenresp->rawBody ?? null,
            'requestId' => $tokenresp->requestId ?? null,
        ]);

        update_option(self::$OPTION_SHIPTIMIZE_TOKEN, $token);
        update_option(self::$OPTION_SHIPTIMIZE_TOKEN_EXPIRES, $tokenexpires);
        return '';
    }

    // 3) Success path (200 + Key exists inside ->response)
    if (is_object($tokenresp) && isset($tokenresp->response) && is_object($tokenresp->response) && isset($tokenresp->response->Key)) {
        $token       = (string) $tokenresp->response->Key;
        $tokenexpires = isset($tokenresp->response->Expire) ? (string) $tokenresp->response->Expire : '';

        // cache key sync
        if (get_option(self::$OPTION_SHIPTIMIZE_CACHE_KEY) !== self::$api->get_public_key()) {
            update_option(self::$OPTION_SHIPTIMIZE_CACHE_KEY, self::$api->get_public_key());
        }

        // success: make sure last error is cleared
        self::clear_last_auth_error();

        self::refresh_carriers();
    } else {
        // Unknown response shape -> store it (still helps support)
        self::set_last_auth_error([
            'type'      => 'unknown',
            'http_code' => is_object($tokenresp) && isset($tokenresp->httpCode) ? (int)$tokenresp->httpCode : null,
            'message'   => 'Token request did not return a token key.',
            'raw'       => is_object($tokenresp) ? wp_json_encode($tokenresp) : (string)$tokenresp,
            'requestId' => is_object($tokenresp) ? ($tokenresp->requestId ?? null) : null,
        ]);
    }

    update_option(self::$OPTION_SHIPTIMIZE_TOKEN, $token);
    update_option(self::$OPTION_SHIPTIMIZE_TOKEN_EXPIRES, $tokenexpires);

    return $token;
}



    /**
     * TEMPORARY diagnostic instrumentation for the mandatory-pickup-point checkout
     * investigation (customer-reported: valid selection still blocked at checkout).
     * Off unless a site operator explicitly defines SHIPTIMIZE_PICKUP_DEBUG as true in
     * wp-config.php -- never active by default, never gated only on is_dev. Writes to
     * WooCommerce's own logger under its own 'shiptimize-pickup-debug' source so it's
     * easy to view (WooCommerce > Status > Logs) and easy to grep-remove once the
     * investigation is done.
     *
     * $data is a flat, pre-filtered array of only the identifiers relevant to pickup
     * tracing (rate/method/carrier/point ids, context/mutation ids, version numbers).
     * Callers must never pass addresses, names, emails, API keys, or a raw session dump.
     *
     * @param string $stage short label identifying the call site
     * @param array $data whitelisted identifiers only
     */
    public static function pickup_debug_log($stage, $data)
    {
        if (!defined('SHIPTIMIZE_PICKUP_DEBUG') || !SHIPTIMIZE_PICKUP_DEBUG) {
            return;
        }
        if (!function_exists('wc_get_logger')) {
            return;
        }
        wc_get_logger()->debug(
            $stage . ' ' . wp_json_encode($data),
            array('source' => 'shiptimize-pickup-debug')
        );
    }

    /**
     * Append a message to the log file, used in dev only
     *
     * @param string msg
     * @param bool $force - if true print the message regardless of debug mode
     */
    public static function log($msg, $force = false)
    {

        if (!$force && !self::$is_dev) {
            return;
        }

        if ( function_exists( 'wc_get_logger' ) ) {
            wc_get_logger()->debug( (string) $msg, array( 'source' => 'shiptimize' ) );
        }

    }

    /**
     * @return an iso2 string
     */
    public function get_lang(){
        return $this->get_ISO2_from_localisation(get_locale());
    }

    /**
     * Wordpress picks up our __() calls as strings meant to be translated via wordpress which is incorrect
     * so we should use a function with another name for that
     */
    public function translate($origin){
        return $this->__($origin);
    }

    /***
     * Try to determine programatically if the API is active
     */
    public static function is_api_active() {
    $cached = get_transient('shiptimize_api_active');
    if ($cached !== false) return (bool) $cached;

    $checkapiurl = get_home_url() . '/wp-json';
    $response = wp_remote_get( $checkapiurl, array( 'timeout' => 5 ) );

    $contentvalid = false;
    if ( ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) === 200 ) {
        $json = json_decode( wp_remote_retrieve_body( $response ) );
        $contentvalid = isset( $json->name );
    }

    set_transient('shiptimize_api_active', $contentvalid ? 1 : 0, 300);
    return $contentvalid;
}

    /**
     * Check if we need to run any upgrade functions
     * All elements in this function should be idempotent
     **/
static function shiptimize_check_upgrade() {
        // Upgrading installs never run activation, so without this an upgraded shop gets no
        // metrics table: every insert then fails silently and every session is lost.
        // instance() runs this BEFORE shiptimize.php assigns the global $shiptimize, so the global is
        // still null on the first call: use the instance itself.
        // This runs on EVERY request, so the CREATE TABLE runs once per schema version, not per page view
        // (it is written to the binary log even when the table exists). The flag is set only after the
        // table is really there, so a failed create is retried on the next request.
        global $shiptimize;
        $plugin = self::$_instance ? self::$_instance : $shiptimize;
        $map_session_schema = '1';
        if ( get_option( 'shiptimize_map_session_schema' ) !== $map_session_schema
            && $plugin && method_exists( $plugin, 'create_shiptimize_map_session' ) ) {
            $plugin->create_shiptimize_map_session();
            global $wpdb;
            $map_table = $wpdb->prefix . 'shiptimize_map_session';
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $map_table ) ) === $map_table ) {// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                update_option( 'shiptimize_map_session_schema', $map_session_schema );
            }
        }

        // GLS Denmark only: pickupbehaviour became a derived value (from service_level)
        // instead of a merchant choice. A method configured before this change keeps
        // whatever stale value it had until it's re-saved — recalculate every existing
        // instance once here, so nothing waits on a merchant opening and re-saving the
        // settings page. Gated by its own flag rather than the SHIPTIMIZE_VERSION check
        // below: that check only fires on a genuine version bump, so a shop already
        // recorded at the version this shipped in would never run it. Scoped to GLS
        // Denmark only; every other brand still saves pickupbehaviour as a real
        // merchant choice, so nothing here should touch it.
        if ( defined( 'GLSDK_BRAND' ) && defined( 'SHIPTIMIZE_BRAND' ) && SHIPTIMIZE_BRAND === GLSDK_BRAND
            && get_option( 'shiptimize_pickupbehaviour_recalculated' ) !== '1' ) {
            if ( self::recalculate_pickupbehaviour_from_service_level() ) {
                update_option( 'shiptimize_pickupbehaviour_recalculated', '1' );
            }
        }

    global $wpdb;
    $table_name = $wpdb->prefix . 'shiptimize';
    
    // Check if table exists
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time schema check, table_name is $wpdb->prefix + literal string, not user input
    $table_exists = $wpdb->get_var(
    $wpdb->prepare("SHOW TABLES LIKE %s", $table_name));
    // phpcs:enable
    
    if (!$table_exists) {
        // Table doesn't exist, create it with the labelurl column
        WooShiptimize::log("Table doesn't exist, creating new table with labelurl column", true);
        $shiptimize = WooShiptimize::instance();
        $result = $shiptimize->create_shiptimize_data_model('bigint(20) unsigned');
        
        if ($result === false) {
            WooShiptimize::log("Failed to create table: " . $wpdb->last_error, true);
        } else {
            WooShiptimize::log("Successfully created table", true);
        }
        
        // Set flag to check column below
        $table_exists = true;
    }
    
    // Check for labelurl column (runs for both new and existing tables)
    if ($table_exists) {
        // Check if labelurl column exists
        $column_check = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_name}` LIKE 'labelurl'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table_name is $wpdb->prefix + literal string, not user input

        if (empty($column_check)) {
            WooShiptimize::log("Adding labelurl column to table", true);
            
            // Add the column
            $sql = "ALTER TABLE `{$table_name}` ADD COLUMN `labelurl` VARCHAR(255) NULL";
            $result = $wpdb->query($sql); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table_name is $wpdb->prefix + literal, not user input

            if ($result === false) {
                WooShiptimize::log("CRITICAL: Failed to add labelurl column: " . $wpdb->last_error, true);
            } else {
                WooShiptimize::log("Successfully added labelurl column", true);
            }
        } else {
            WooShiptimize::log("labelurl column already exists", true);
            // ("labelurl column already exists");
        }
    }
    
    // Version upgrade logic
    $current_version = (string) get_option('shiptimize_app_version', '0');

    if (version_compare($current_version, SHIPTIMIZE_VERSION, '>=')) {
        return;
    }

    WooShiptimize::log("shiptimize Upgrade from $current_version", true);
      if (get_option('shiptimize_labelagree', null) !== null) {
    delete_option('shiptimize_labelagree');
    }

    if (!get_option(WooShiptimize::$OPTION_SHIPTIMIZE_CACHE_KEY) && get_option(WooShiptimize::$OPTION_SHIPTIMIZE_PUBLIC_KEY)) {
        update_option(WooShiptimize::$OPTION_SHIPTIMIZE_CACHE_KEY, get_option(WooShiptimize::$OPTION_SHIPTIMIZE_PUBLIC_KEY));
        update_option(WooShiptimize::$OPTION_CALLBACK_URL, WooShiptimize::get_callback_url());
    }

    update_option('shiptimize_app_version', SHIPTIMIZE_VERSION);
}

/**
 * See the GLSDK_BRAND migration note in shiptimize_check_upgrade() above.
 * Covers flat-rate, free-shipping and Weight Based Shipping instances — the
 * three places a carrier's pickupbehaviour is persisted.
 *
 * Returns whether it actually ran its check: false means carrier data wasn't
 * available yet, so the caller must not mark this done — a shop whose first
 * carrier sync hasn't happened yet would otherwise never get corrected once
 * carriers do become available.
 */
private static function recalculate_pickupbehaviour_from_service_level() {
    global $wpdb;

    $carriers = json_decode( get_option( 'shiptimize_carriers' ) );
    if ( ! is_array( $carriers ) ) {
        return false;
    }
    $carriers_by_id = array();
    foreach ( $carriers as $carrier ) {
        if ( isset( $carrier->Id ) ) {
            $carriers_by_id[ (int) $carrier->Id ] = $carrier;
        }
    }
    if ( ! $carriers_by_id ) {
        return false;
    }

    $methods_table = $wpdb->prefix . 'woocommerce_shipping_zone_methods';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration, table name is $wpdb->prefix + literal string
    $rows = $wpdb->get_results(
        $wpdb->prepare( "SELECT instance_id, method_id FROM `{$methods_table}` WHERE method_id LIKE %s", $wpdb->esc_like( 'shipping_shiptimize_' ) . '%' ),
        ARRAY_A
    );

    foreach ( (array) $rows as $row ) {
        if ( ! preg_match( '/^shipping_shiptimize_(\d+)(_free|_weight)?$/', $row['method_id'], $m ) ) {
            continue;
        }
        $carrier_id = (int) $m[1];
        $variant    = $m[2] ?? '';
        if ( ! isset( $carriers_by_id[ $carrier_id ] ) ) {
            continue;
        }
        $carrier = $carriers_by_id[ $carrier_id ];

        $option_name = '_weight' === $variant
            ? 'wbs_' . $row['instance_id'] . '_shiptimize'
            : 'woocommerce_' . $row['method_id'] . '_' . $row['instance_id'] . '_settings';

        $settings = get_option( $option_name );
        if ( ! is_array( $settings ) || empty( $settings['service_level'] ) ) {
            continue;
        }

        $is_pickup_able = ShiptimizeShipping::is_service_level_pickup_able( $carrier, $settings['service_level'] );
        $correct_value  = $is_pickup_able ? ShiptimizeOrder::$PICKUP_BEHAVIOUR_MANDATORY : ShiptimizeOrder::$PICKUP_BEHAVIOUR_IMPOSSIBLE;

        if ( (string) ( $settings['pickupbehaviour'] ?? '' ) === (string) $correct_value ) {
            continue;
        }

        $settings['pickupbehaviour'] = $correct_value;
        update_option( $option_name, $settings );
    }

    return true;
}

    /** Guards against retrying a failed HTS Code attribute creation on every call. */
    const HTS_CODE_ATTR_RETRY_TRANSIENT = 'shiptimize_hts_code_attr_retry';

    /**
     * Initialize HS Code product attribute
     * This creates a custom product attribute for HS codes if it doesn't exist
     */
    public function init_hts_code_attribute() {
        // Check if WooCommerce is loaded and functions are available
        if (!function_exists('wc_get_attribute_taxonomies') || !function_exists('wc_create_attribute')) {
            return;
        }
        
        // Check if HS Code attribute already exists
        $attribute_name = 'htscode';
        $attribute_label = 'HTS Code';
        
        // Get all attribute taxonomies
        $attribute_taxonomies = wc_get_attribute_taxonomies();
        $attribute_exists = false;
        
        if ($attribute_taxonomies) {
            foreach ($attribute_taxonomies as $taxonomy) {
                if ($taxonomy->attribute_name === $attribute_name) {
                    $attribute_exists = true;
                    break;
                }
            }
        }
        
        if (!$attribute_exists) {
            // A previous attempt failed. Do not retry on every call: a bulk export walks
            // every product, so a permanent failure (reserved slug, read-only DB, another
            // plugin owning the slug) would otherwise write one log line per product.
            if (get_transient(self::HTS_CODE_ATTR_RETRY_TRANSIENT)) {
                return;
            }

            // These are the arguments wc_create_attribute() CONSUMES. Do not use
            // attribute_label / attribute_name / attribute_type / attribute_orderby /
            // attribute_public here — those are the DB column names the function PRODUCES
            // from these arguments, and passing them makes it return the WP_Error
            // 'missing_attribute_name' before it writes anything.
            // 'select' is the only type wc_get_attribute_types() declares; anything else is
            // silently coerced to it.
            $attribute_data = array(
                'name'         => $attribute_label,
                'slug'         => $attribute_name,
                'type'         => 'select',
                'order_by'     => 'menu_order',
                'has_archives' => false, // Not visible on product pages by default
            );

            $attribute_id = wc_create_attribute($attribute_data);

            // NOTE: this was ShiptimizeWoo::log(), a class that does not exist — the class
            // declared in this file is WooShiptimize. Both branches therefore raised a fatal
            // "Class ShiptimizeWoo not found" whenever set_hts_code_as_attribute() ran.
            if (is_wp_error($attribute_id)) {
                set_transient(self::HTS_CODE_ATTR_RETRY_TRANSIENT, 1, DAY_IN_SECONDS);
                WooShiptimize::log("Failed to create HTS Code product attribute: " . $attribute_id->get_error_message());
            } else {
                delete_transient(self::HTS_CODE_ATTR_RETRY_TRANSIENT);
                WooShiptimize::log("HTS Code product attribute created successfully with ID: " . $attribute_id);
            }
        }
    }

    /**
     * Get HS Code for a specific product
     * 
     * @param int|WC_Product $product Product ID or WC_Product object
     * @return string|null HS Code or null if not found
     */
    public function get_product_htscode($product) {
    if (is_numeric($product)) {
        $product = wc_get_product($product);
    }
    if (!$product) return null;

    // 1) Attribute (pa_htscode)
    $htscode = $this->get_htscode_from_attribute($product);
    if ($htscode) return $htscode;

    // 2) Meta (optional fallback)
    $htscode = $product->get_meta('_shiptimize_htscode');
    if ($htscode) return $htscode;

    // 3) Legacy key, from before it was namespaced — read-only, never written again
    $htscode = $product->get_meta('_htscode');
    if ($htscode) return $htscode;

    return null;
}

    /**
     * Get HTS Code from product attribute
     * 
     * @param WC_Product $product
     * @return string|null
     */
private function get_htscode_from_attribute($product) {
    foreach ($product->get_attributes() as $attribute) {

        if (!is_object($attribute) || !method_exists($attribute, 'get_name')) {
            continue;
        }

        $name = $attribute->get_name();
        if ($name !== 'pa_htscode' && $name !== 'htscode') {
            continue;
        }

        $options = $attribute->get_options();
        if (empty($options)) {
            return null;
        }

        $value = reset($options);

        if (is_numeric($value)) {
            $term = get_term((int) $value);
            if ($term && !is_wp_error($term)) {
                return $term->name;
            }
            return null;
        }

        return (string) $value;
    }

    return null;
}

    /**
     * Set HS Code for a product
     * 
     * @param int|WC_Product $product Product ID or WC_Product object
     * @param string $htscode HS Code value
     * @param string $method 'attribute' or 'meta' - how to store the HS code
     * @return bool Success status
     */
    public function set_product_hts_code($product, $htscode, $method = 'attribute') {
        if (is_numeric($product)) {
            $product = wc_get_product($product);
        }
        
        if (!$product) {
            return false;
        }
        
        if ($method === 'attribute') {
            return $this->set_hts_code_as_attribute($product, $htscode);
        } else {
            return $this->set_htscode_as_meta($product, $htscode);
        }
    }

    /**
     * Set HS Code as product attribute
     * 
     * @param WC_Product $product
     * @param string $htscode
     * @return bool
     */
    private function set_hts_code_as_attribute($product, $htscode) {
        // Ensure the attribute exists
        $this->init_hts_code_attribute();
        
        // Get current attributes
        $attributes = $product->get_attributes();
        
        // Create or update HTS Code attribute
        $hs_attribute = new WC_Product_Attribute();
        $hs_attribute->set_name('pa_htscode');
        $hs_attribute->set_options(array($htscode));
        $hs_attribute->set_position(0);
        $hs_attribute->set_visible(false);
        $hs_attribute->set_variation(false);
        
        $attributes['pa_htscode'] = $hs_attribute;
        
        $product->set_attributes($attributes);
        $product->save();
        
        return true;
    }

    /**
     * Set HS Code as product meta
     * 
     * @param WC_Product $product
     * @param string $htscode
     * @return bool
     */
    private function set_htscode_as_meta($product, $htscode) {
    $product->update_meta_data('_shiptimize_htscode', sanitize_text_field($htscode));
    $product->save();
    return true;
    }

    /**
     * Get HS Code for all products in cart
     * 
     * @return array Array of HS codes indexed by product ID
     */
    public function get_cart_hts_codes() {
        $htscodes = array();
        
        if (!WC()->cart) {
            return $htscodes;
        }
        
        foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
            $product_id = $cart_item['product_id'];
            $htscode = $this->get_product_htscode($product_id);
            
            if ($htscode) {
                $htscodes[$product_id] = $htscode;
            }
        }
        
        return $htscodes;
    }

    /**
     * Add HS Code field to product admin
     */
    public function add_hts_code_admin_field() {
        global $post;

        echo '<div class="options_group">';

        woocommerce_wp_text_input(
            array(
                'id'          => '_shiptimize_htscode',
                // Pre-filled from get_product_htscode() rather than left to WC's own
                // by-id meta lookup, so a product whose value only exists under the
                // legacy _htscode key still shows it here instead of appearing blank.
                'value'       => $this->get_product_htscode( $post->ID ),
                'label'       => $this->translate('HTS Code'),
                'placeholder' => $this->translate('e.g., 8517120054'),
                'desc_tip'    => true,
                'description' => $this->translate('Harmonized System code for customs declarations'),
            )
        );

        echo '</div>';
    }

    /**
     * Save HS Code from product admin
     */
    public function save_hts_code_admin_field($post_id) {
        if (isset($_POST['_shiptimize_htscode'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- hooked to save_post, nonce already verified by WordPress core
            $htscode = sanitize_text_field(wp_unslash($_POST['_shiptimize_htscode'])); // phpcs:ignore WordPress.Security.NonceVerification.Missing
            update_post_meta($post_id, '_shiptimize_htscode', $htscode);
        }
    }

private function get_origin_from_attribute($product) {
    foreach ($product->get_attributes() as $attribute) {
        if (
            is_object($attribute)
            && method_exists($attribute, 'get_name')
            && $attribute->get_name() === 'pa_origin'
        ) {
            $options = $attribute->get_options();
            if (!empty($options)) {
                $value = reset($options);

                if (is_numeric($value)) {
                    $term = get_term((int) $value);
                    if ($term && !is_wp_error($term)) {
                        return strtoupper($term->slug);
                    }
                }

                return strtoupper((string) $value);
            }
        }
    }
    return null;
}


    /**
     * Get Country of Origin for a specific product
     *
     * @param int|WC_Product $product Product ID or WC_Product object
     * @return string|null Country of Origin or null if not found
     */
    public function get_product_origin($product) {
    if (is_numeric($product)) {
        $product = wc_get_product($product);
    }
    if (!$product) return null;

    // 1) Attribute
    $origin = $this->get_origin_from_attribute($product);
    if ($origin) return $origin;

    // 2) Meta fallback
    $origin = $product->get_meta('_shiptimize_origin');
    if ($origin) return strtoupper($origin);

    // 3) Legacy keys, from before this one was namespaced — read-only, never written again
    $origin = $product->get_meta('_origin');
    if ($origin) return strtoupper($origin);

    $origin = $product->get_meta('origin');
    if ($origin) return strtoupper($origin);

    return null;
}

    /**
     * Set Country of Origin for a product
     *
     * @param int|WC_Product $product Product ID or WC_Product object
     * @param string $country_of_origin Country of Origin value
     * @return bool Success status
     */
   public function set_product_origin($product, $origin) {
    if (is_numeric($product)) {
        $product = wc_get_product($product);
    }
    if (!$product) return false;

    $product->update_meta_data('_shiptimize_origin', sanitize_text_field($origin));
    $product->save();
    return true;
}


    /**
     * Add Country of Origin field to product admin
     */
    public function add_origin_admin_field() {
        global $post;

        echo '<div class="options_group">';

        woocommerce_wp_text_input(
            array(
                'id'          => '_shiptimize_origin',
                // Pre-filled from get_product_origin() rather than left to WC's own
                // by-id meta lookup, so a product whose value only exists under a
                // legacy key still shows it here instead of appearing blank.
                'value'       => $this->get_product_origin( $post->ID ),
                'label'       => $this->translate('Country of Origin'),
                'placeholder' => $this->translate('e.g., BE'),
                'desc_tip'    => true,
                'description' => $this->translate('Country of Origin (2-letter country code) for customs declarations'),
            )
        );

        echo '</div>';
    }

    /**
     * Save Country of Origin from product admin
     */
    public function save_origin_admin_field($post_id) {
        if (isset($_POST['_shiptimize_origin'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- hooked to save_post, nonce already verified by WordPress core
            $country_of_origin = sanitize_text_field(wp_unslash($_POST['_shiptimize_origin'])); // phpcs:ignore WordPress.Security.NonceVerification.Missing
            update_post_meta($post_id, '_shiptimize_origin', $country_of_origin);
        }
    }

    /**
 * Convert 2-letter country code to 3-letter (alpha-3) country code
 * 
 * @param string $country_code_alpha2 - 2-letter country code (e.g., 'PT', 'US')
 * @return string - 3-letter country code (e.g., 'PRT', 'USA') or empty if not found
 */
public static function get_country_alpha3($country_code_alpha2) {
    // Map of 2-letter to 3-letter country codes (ISO 3166-1)
    $country_codes = array(
        'AF' => 'AFG', 'AX' => 'ALA', 'AL' => 'ALB', 'DZ' => 'DZA', 'AS' => 'ASM',
        'AD' => 'AND', 'AO' => 'AGO', 'AI' => 'AIA', 'AQ' => 'ATA', 'AG' => 'ATG',
        'AR' => 'ARG', 'AM' => 'ARM', 'AW' => 'ABW', 'AU' => 'AUS', 'AT' => 'AUT',
        'AZ' => 'AZE', 'BS' => 'BHS', 'BH' => 'BHR', 'BD' => 'BGD', 'BB' => 'BRB',
        'BY' => 'BLR', 'BE' => 'BEL', 'BZ' => 'BLZ', 'BJ' => 'BEN', 'BM' => 'BMU',
        'BT' => 'BTN', 'BO' => 'BOL', 'BQ' => 'BES', 'BA' => 'BIH', 'BW' => 'BWA',
        'BV' => 'BVT', 'BR' => 'BRA', 'IO' => 'IOT', 'BN' => 'BRN', 'BG' => 'BGR',
        'BF' => 'BFA', 'BI' => 'BDI', 'KH' => 'KHM', 'CM' => 'CMR', 'CA' => 'CAN',
        'CV' => 'CPV', 'KY' => 'CYM', 'CF' => 'CAF', 'TD' => 'TCD', 'CL' => 'CHL',
        'CN' => 'CHN', 'CX' => 'CXR', 'CC' => 'CCK', 'CO' => 'COL', 'KM' => 'COM',
        'CG' => 'COG', 'CD' => 'COD', 'CK' => 'COK', 'CR' => 'CRI', 'CI' => 'CIV',
        'HR' => 'HRV', 'CU' => 'CUB', 'CW' => 'CUW', 'CY' => 'CYP', 'CZ' => 'CZE',
        'DK' => 'DNK', 'DJ' => 'DJI', 'DM' => 'DMA', 'DO' => 'DOM', 'EC' => 'ECU',
        'EG' => 'EGY', 'SV' => 'SLV', 'GQ' => 'GNQ', 'ER' => 'ERI', 'EE' => 'EST',
        'ET' => 'ETH', 'FK' => 'FLK', 'FO' => 'FRO', 'FJ' => 'FJI', 'FI' => 'FIN',
        'FR' => 'FRA', 'GF' => 'GUF', 'PF' => 'PYF', 'TF' => 'ATF', 'GA' => 'GAB',
        'GM' => 'GMB', 'GE' => 'GEO', 'DE' => 'DEU', 'GH' => 'GHA', 'GI' => 'GIB',
        'GR' => 'GRC', 'GL' => 'GRL', 'GD' => 'GRD', 'GP' => 'GLP', 'GU' => 'GUM',
        'GT' => 'GTM', 'GG' => 'GGY', 'GN' => 'GIN', 'GW' => 'GNB', 'GY' => 'GUY',
        'HT' => 'HTI', 'HM' => 'HMD', 'VA' => 'VAT', 'HN' => 'HND', 'HK' => 'HKG',
        'HU' => 'HUN', 'IS' => 'ISL', 'IN' => 'IND', 'ID' => 'IDN', 'IR' => 'IRN',
        'IQ' => 'IRQ', 'IE' => 'IRL', 'IM' => 'IMN', 'IL' => 'ISR', 'IT' => 'ITA',
        'JM' => 'JAM', 'JP' => 'JPN', 'JE' => 'JEY', 'JO' => 'JOR', 'KZ' => 'KAZ',
        'KE' => 'KEN', 'KI' => 'KIR', 'KP' => 'PRK', 'KR' => 'KOR', 'KW' => 'KWT',
        'KG' => 'KGZ', 'LA' => 'LAO', 'LV' => 'LVA', 'LB' => 'LBN', 'LS' => 'LSO',
        'LR' => 'LBR', 'LY' => 'LBY', 'LI' => 'LIE', 'LT' => 'LTU', 'LU' => 'LUX',
        'MO' => 'MAC', 'MK' => 'MKD', 'MG' => 'MDG', 'MW' => 'MWI', 'MY' => 'MYS',
        'MV' => 'MDV', 'ML' => 'MLI', 'MT' => 'MLT', 'MH' => 'MHL', 'MQ' => 'MTQ',
        'MR' => 'MRT', 'MU' => 'MUS', 'YT' => 'MYT', 'MX' => 'MEX', 'FM' => 'FSM',
        'MD' => 'MDA', 'MC' => 'MCO', 'MN' => 'MNG', 'ME' => 'MNE', 'MS' => 'MSR',
        'MA' => 'MAR', 'MZ' => 'MOZ', 'MM' => 'MMR', 'NA' => 'NAM', 'NR' => 'NRU',
        'NP' => 'NPL', 'NL' => 'NLD', 'NC' => 'NCL', 'NZ' => 'NZL', 'NI' => 'NIC',
        'NE' => 'NER', 'NG' => 'NGA', 'NU' => 'NIU', 'NF' => 'NFK', 'MP' => 'MNP',
        'NO' => 'NOR', 'OM' => 'OMN', 'PK' => 'PAK', 'PW' => 'PLW', 'PS' => 'PSE',
        'PA' => 'PAN', 'PG' => 'PNG', 'PY' => 'PRY', 'PE' => 'PER', 'PH' => 'PHL',
        'PN' => 'PCN', 'PL' => 'POL', 'PT' => 'PRT', 'PR' => 'PRI', 'QA' => 'QAT',
        'RE' => 'REU', 'RO' => 'ROU', 'RU' => 'RUS', 'RW' => 'RWA', 'BL' => 'BLM',
        'SH' => 'SHN', 'KN' => 'KNA', 'LC' => 'LCA', 'MF' => 'MAF', 'PM' => 'SPM',
        'VC' => 'VCT', 'WS' => 'WSM', 'SM' => 'SMR', 'ST' => 'STP', 'SA' => 'SAU',
        'SN' => 'SEN', 'RS' => 'SRB', 'SC' => 'SYC', 'SL' => 'SLE', 'SG' => 'SGP',
        'SX' => 'SXM', 'SK' => 'SVK', 'SI' => 'SVN', 'SB' => 'SLB', 'SO' => 'SOM',
        'ZA' => 'ZAF', 'GS' => 'SGS', 'SS' => 'SSD', 'ES' => 'ESP', 'LK' => 'LKA',
        'SD' => 'SDN', 'SR' => 'SUR', 'SJ' => 'SJM', 'SZ' => 'SWZ', 'SE' => 'SWE',
        'CH' => 'CHE', 'SY' => 'SYR', 'TW' => 'TWN', 'TJ' => 'TJK', 'TZ' => 'TZA',
        'TH' => 'THA', 'TL' => 'TLS', 'TG' => 'TGO', 'TK' => 'TKL', 'TO' => 'TON',
        'TT' => 'TTO', 'TN' => 'TUN', 'TR' => 'TUR', 'TM' => 'TKM', 'TC' => 'TCA',
        'TV' => 'TUV', 'UG' => 'UGA', 'UA' => 'UKR', 'AE' => 'ARE', 'GB' => 'GBR',
        'US' => 'USA', 'UM' => 'UMI', 'UY' => 'URY', 'UZ' => 'UZB', 'VU' => 'VUT',
        'VE' => 'VEN', 'VN' => 'VNM', 'VG' => 'VGB', 'VI' => 'VIR', 'WF' => 'WLF',
        'EH' => 'ESH', 'YE' => 'YEM', 'ZM' => 'ZMB', 'ZW' => 'ZWE'
    );
    
    $country_code_alpha2 = strtoupper($country_code_alpha2);
    
    if (isset($country_codes[$country_code_alpha2])) {
        return $country_codes[$country_code_alpha2];
    }
    
    return '';
}
/**
     * BUG #5 FIX: Validate that a pickup point is selected when mandatory
     * 
     * @param array $data Posted checkout data
     * @param WP_Error $errors WooCommerce error object
     */
public function validate_mandatory_pickup_point($data, $errors) {

    if (!is_checkout()) {
        return;
    }

    $chosen_methods = WC()->session->get('chosen_shipping_methods');

    if (empty($chosen_methods) && isset($_POST['shipping_method'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checkout context, WooCommerce session handles auth
        $chosen_methods = array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['shipping_method'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    }

    if (empty($chosen_methods)) {
        return;
    }

    $chosen_method = $chosen_methods[0];

    $packages = WC()->shipping()->get_packages();
    if (empty($packages)) {
        return;
    }

    $package = reset($packages);
    $rates   = $package['rates'] ?? [];

    if (!isset($rates[$chosen_method])) {
        return;
    }

    $rate = $rates[$chosen_method];

    $has_pickup = false;
    $pickup_mandatory = false;

    // WC_Shipping_Rate::get_meta_data() returns a plain key => value array
    // (unlike WC_Order_Item::get_meta_data(), which returns WC_Meta_Data objects).
    foreach ($rate->get_meta_data() as $meta_key => $meta_value) {
        if ($meta_key === 'has_pickup' && $meta_value == 1) {
            $has_pickup = true;
        }
        if ($meta_key === 'pickup_mandatory' && $meta_value == 1) {
            $pickup_mandatory = true;
        }
    }

    if (!$pickup_mandatory) {
        return;
    }

    $pickup_id = WC()->session->get('shipping_pickup_id');
    $pickup_id_before = $pickup_id;

    // The stored pickup must belong to the carrier actually chosen now. A shopper who picked
    // a point for carrier A, then switched to carrier B (also mandatory) without picking
    // again, still has A's pickup_id in session — that must not satisfy B's requirement.
    $current_carrier_match = null;
    $cleared_for_mismatch = false;
    if (!empty($pickup_id) && preg_match('/shipping_[A-Za-z][A-Za-z0-9]*_(\d+)/', $chosen_method, $current_carrier_match)) {
        $session_carrier_id = (string) WC()->session->get('shipping_carrier_id', '');
        if ('' !== $session_carrier_id && $session_carrier_id !== $current_carrier_match[1]) {
            $pickup_id = '';
            $cleared_for_mismatch = true;
        }
    }

    self::pickup_debug_log('validate_classic: checkout validation', array(
        'chosen_method'           => $chosen_method,
        'regex_extracted_carrier' => $current_carrier_match[1] ?? null,
        'session_carrier_id'      => WC()->session->get('shipping_carrier_id', ''),
        'pickup_id_before'        => $pickup_id_before,
        'pickup_id_after'         => $pickup_id,
        'cleared_for_mismatch'    => $cleared_for_mismatch,
        'will_block'              => empty($pickup_id),
    ));

    if (empty($pickup_id)) {
        $errors->add(
            'pickup_point_required',
            $this->translate('Please select a pickup point for this shipping method.')
        );
    }
}

}
