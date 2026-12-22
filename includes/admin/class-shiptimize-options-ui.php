<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
//TODO: this should be included in the main class
include_once (SHIPTIMIZE_PLUGIN_PATH.'/includes/core/class-shiptimize-api-v3.php');

/**
 * The options page  
 *
 * @package shiptimize.admin
 * @since 1.0.0 
 *
 */
abstract class ShiptimizeOptionsUI {
  /** 
   * @param string public_key - a key used to get data from the api 
   */ 
  protected $public_key; 

  /**
   * @param String private_key - a key used to encript data from the api 
   */  
  protected $private_key; 

  /** 
   * @param String token - a temporary key used to get data from the api 
   */ 
  protected $token; 

  /** 
   * @param String token_expires - the date when this token will expire
   */ 
  protected $token_expires;

  /** 
   * @param boolean $test - if the data we send to the api is meant to be saved or just test 
   */
  protected $test; 

  /**
   * @param int autoexport_status - what status should we auto export 
   */ 
  protected $autoexport_status;

  /** 
   * shiptimizeApi $api 
   */ 
  protected $api = null;

  /*** 
   * Exclude virtual products 
   */ 
  protected $exclude_virtual_products = 1;

  /** 
   * Exclude virtual orders 
   * */
  protected $exclude_virtual_orders = 1;
    /**
     * @var false|mixed|null
     */
    protected $hidenotfree;
    protected $carriers;
    /**
     * @var false|mixed|null
     */
    protected $usewpapi;
    protected $is_api_active;
    /**
     * @var false|mixed|string|null
     */
    protected $CallbackUrl;

    /**
     * @param String address_api_key - the key of the bpost address validation service.
     *                                 When it is empty the address validator stays off.
     */
    protected $address_api_key;

    /**
     * @param String address_validation_enabled - 'yes' or 'no'. The default is 'no'.
     */
    protected $address_validation_enabled;


    public function __construct() {   
    $this->actions();   
  }

  public function actions(){
    add_action( 'admin_menu', array( $this, 'add_plugin_page' ) );
    add_action( 'admin_init', array( $this, 'page_init' ) ); 
  } 
 

  public function add_plugin_page( ) {
      global $shiptimize;

      $hook = add_options_page(
        defined('SHIPTIMIZE_DISPLAY_NAME') ? SHIPTIMIZE_DISPLAY_NAME : 'shiptimize',
        defined('SHIPTIMIZE_DISPLAY_NAME') ? SHIPTIMIZE_DISPLAY_NAME : $shiptimize->__('menu_settings'),
        'manage_woocommerce',
        'shiptimize-settings',
        array($this, 'print_options')
      );

  }

  /**
   * Print the settings page.
   *
   * The form belongs here, in the shared parent, not in the child class. A brand
   * overlay replaces the whole child file, so a form printed there exists for the
   * base brand only. Every child closes its settings tab with submit_button(), and a
   * submit button with no form around it does nothing when the shop owner clicks it.
   *
   * The action is the URL that add_options_page() registers. The page hook belongs to
   * options-general.php, so admin.php?page=shiptimize-settings never resolves it. A
   * successful save hid that: save_admin_settings() redirects and exits inside
   * admin_init, which runs before the page dispatch. Every path that does NOT save --
   * a user without manage_options, an expired nonce, a plain GET -- fell through to
   * "Cannot load shiptimize-settings" instead of re-rendering the page.
   */
  public function print_options() {
    $this->loadSettings();

    print '<form method="post" action="' . esc_url( admin_url( 'options-general.php?page=shiptimize-settings' ) ) . '">';
    print '<input type="hidden" name="page" value="shiptimize-settings" />';
    wp_nonce_field( 'shiptimize_save_settings', 'shiptimize_settings_nonce' );
    $this->print_shiptimize_options();

    // Google Maps settings and the pickup map logging switch are intentionally not
    // offered: not part of what this release shipped for. Both print_google_maps_settings()
    // and print_metrics_settings() stay defined (and covered by their own tests) but
    // nothing calls them, here or in the child's print_settings_tab(), so this fallback
    // — which only ever existed to print the metrics section (plus its own submit
    // button) for a subclass that didn't already render one itself — is suppressed too.
    print '</form>';
  }

  /**
   * @var bool metrics_printed - true once the pickup map logging section is on the page
   */
  protected $metrics_printed = false;

  /**
   * The pickup map logging switch (map logging AC-005). It says what is logged, that it is off
   * until the merchant switches it on, and how long each copy is kept. Saved by
   * ShiptimizeShipping::save_metrics_settings().
   */
  public function print_metrics_settings() {
    global $shiptimize;

    $this->metrics_printed = true;

    $on   = ( 'yes' === get_option( 'shiptimize_metrics_enabled', 'no' ) );
    $days = (int) get_option( 'shiptimize_metrics_retention_days', 10 );
    if ( $days <= 0 ) {
      $days = 10; // the same default as the retention sweep in ShiptimizeShipping::prune_map_sessions()
    }

    $content  = '<input type="hidden" name="shiptimize_metrics_section" value="1"/>';
    $content .= '<input type="hidden" name="shiptimize_metrics_enabled" value="no"/>';
    $content .= '<p><label><input type="checkbox" class="shiptimize-checkbox" name="shiptimize_metrics_enabled" value="yes"' . ( $on ? ' checked="checked"' : '' ) . '/> '
      . esc_html( $shiptimize->translate( 'Log how shoppers use the pickup map' ) ) . '</label></p>';
    $content .= '<p><small>' . esc_html( $shiptimize->translate( 'The log records the actions in the pickup map (for example open, search, filter, a change of the map look, Street View and routes) and the IDs of the pickup points that the shopper looks at and selects. It does not record an address, typed text, the location of the shopper or who the shopper is.' ) ) . '</small></p>';
    $content .= '<p><small>' . esc_html( $shiptimize->translate( 'Logging is off until you switch it on.' ) ) . '</small></p>';
    $content .= '<p><small>' . esc_html( $shiptimize->translate( 'Your shop always sends us which pickup methods it has and which of them are on, also when logging is off. These are shop settings, not shopper data.' ) ) . '</small></p>';
    $content .= '<p><small>' . esc_html( sprintf( $shiptimize->translate( 'Your shop sends the log to us usually once a day and deletes its own copy after at most %d days. We keep each map session for 90 days and the monthly totals for 5 years.' ), $days ) ) . '</small></p>';

    $title = $shiptimize->translate( 'Pickup map logging' );
    if ( method_exists( $this, 'print_accordion' ) ) {
      $this->print_accordion( $title, $content, false );
    } else {
      print '<h2>' . esc_html( $title ) . '</h2>' . $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $content is built from escaped parts above
    }
  }

  /**
   * @var bool google_maps_printed - true once the Google Maps section is on the page
   */
  protected $google_maps_printed = false;

  /**
   * The Google Maps section: the browser key, the server key and the Map ID, nothing else.
   * The merchant's own browser key switches every Google feature on.
   * The server key is never printed: its field stays empty and shows "Saved" when a key is stored.
   */
  public function print_google_maps_settings() {
    global $shiptimize;

    $this->google_maps_printed = true;

    $own_key  = get_option( ShiptimizeShipping::GOOGLE_MAPS_KEY_OPTION, '' );
    $own_key  = is_string( $own_key ) ? $own_key : '';
    $has_server_key = '' !== ShiptimizeShipping::google_maps_server_key();

    $content = '<input type="hidden" name="shiptimize_google_maps_section" value="1"/>';

    $content .= '<div class="shiptimize-input-title">' . esc_html( $shiptimize->translate( 'Google Maps API key' ) ) . '</div>';
    $content .= '<input type="text" class="shiptimize-input" name="shiptimize_google_maps_key" value="' . esc_attr( $own_key ) . '" autocomplete="off"/>';
    $content .= '<p><small>' . esc_html( $shiptimize->translate( 'Your own Google Maps key, restricted to your shop\'s website. With it the pickup map uses Google for the map, address search and suggestions, walking times and routes, and Street View; the shopper\'s address is sent to Google, anything your key does not allow falls back to the free map, and Google bills your Google account.' ) ) . '</small></p>';

    // The server key and the Map ID are off for now (ShiptimizeShipping::GOOGLE_MAPS_EXTRAS_ON).
    if ( ShiptimizeShipping::GOOGLE_MAPS_EXTRAS_ON ) {
      $content .= '<div class="shiptimize-input-title">' . esc_html( $shiptimize->translate( 'Server key for address checks' ) ) . '</div>';
      $content .= '<input type="password" class="shiptimize-input" name="shiptimize_google_maps_server_key" value="" autocomplete="new-password"'
        . ( $has_server_key ? ' placeholder="' . esc_attr( $shiptimize->translate( 'Saved' ) ) . '"' : '' ) . '/>';
      $content .= '<p><small>' . esc_html( $shiptimize->translate( 'A second Google key, restricted to the Address Validation API, used only by your shop\'s server to check addresses and never sent to the shopper\'s browser.' ) ) . '</small></p>';
      if ( $has_server_key ) {
        $content .= '<p><label><input type="checkbox" name="shiptimize_google_maps_server_key_remove" value="1"/> '
          . esc_html( $shiptimize->translate( 'Remove the saved server key' ) ) . '</label></p>';
      }

      $map_id = get_option( ShiptimizeShipping::GOOGLE_MAPS_MAP_ID_OPTION, '' );
      $map_id = is_string( $map_id ) ? $map_id : '';
      $content .= '<div class="shiptimize-input-title">' . esc_html( $shiptimize->translate( 'Map ID' ) ) . '</div>';
      $content .= '<input type="text" class="shiptimize-input" name="shiptimize_google_maps_map_id" value="' . esc_attr( $map_id ) . '" autocomplete="off"/>';
      $content .= '<p><small>' . esc_html( $shiptimize->translate( 'Optional Map ID from your Google Cloud console, which lets the Google map use Google\'s newer markers; leave it empty to keep the current markers.' ) ) . '</small></p>';
    }

    $title = $shiptimize->translate( 'Google Maps' );
    if ( method_exists( $this, 'print_accordion' ) ) {
      $this->print_accordion( $title, $content, false );
    } else {
      print '<h2>' . esc_html( $title ) . '</h2>' . $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $content is built from escaped parts above
    }
  }

  public abstract function print_shiptimize_options();

  /** 
   * @param string $select_name 
   * @param string $selected_value
   * 
   * @return string containing a select element with all non default fields (billing and shipping)
   * 
   */ 
  public function get_custom_field_select($select_name, $selected_value){
    $default_fields = array('first_name','last_name','company','address_1','address_2','city','postcode','country','state','email','phone'); 


    $select = '<select name="' . $select_name . '"><option value="">-</option>'; 

    foreach( WooShiptimizeOrder::get_billing_fields() as $field => $options ) {
      if( !in_array( $field, $default_fields ) ) {
        $name = '_billing_' . $field;
        $selected = $name == $selected_value ? 'selected' : '';
        $select .= '<option value="' . $name . '" ' . $selected . '> Cobrança: '.$options['label'].'</option>';
      } 
    }

    foreach( WooShiptimizeOrder::get_shipping_fields() as $field => $options ) {
      if( !in_array( $field, $default_fields ) ) {
        $name = '_shipping_' . $field;
        $selected = $name == $selected_value ? 'selected' : '';
        $select .= '<option value="' . $name . '" ' . $selected . '> Entrega: '.$options['label'].'</option>';
      } 
    }

    return $select.'</select>';
  }

  /** 
   * settings_saved
   */ 
    public function settings_saved($input){

  $this->table_rate_shipping_plus_save();
  $this->custom_checkout_fields_save();

  WooShiptimize::refresh_token();

  return is_array( $input ) ? map_deep( $input, 'sanitize_text_field' ) : sanitize_text_field( $input ?? '' );
}

  public function sanitize_checkbox($input) {
    return isset($input) && $input ? 1 : 0;
}

public function sanitize_text($input) {
    return sanitize_text_field($input);
}

/**
 * Keep only 'yes' or 'no' in the option. Any other value means off.
 *
 * @param mixed $input
 * @return string
 */
public function sanitize_yes_no($input) {
    return 'yes' === $input ? 'yes' : 'no';
}

public function sanitize_array($input) {
    if (is_array($input)) {
        return array_map('sanitize_text_field', $input);
    }
    return sanitize_text_field($input);
}

/**
 * shiptimize_autoexport stores a WooCommerce order status slug (or '' for
 * disabled) picked from a <select>, not a checkbox — whitelist against the
 * real set of registered statuses instead of coercing to a boolean.
 */
public function sanitize_order_status($input) {
    $input = sanitize_text_field($input ?? '');
    if ($input === '') {
        return '';
    }
    $statuses = function_exists('wc_get_order_statuses') ? wc_get_order_statuses() : array();
    return isset($statuses[$input]) ? $input : '';
}

public function sanitize_boolean($input) {
    return in_array( $input, array( 1, '1', true ), true ) ? 1 : 0;
}

/**
 * shiptimize_table_rate_shipping_plus is a { rate_id => [carrier_id, service_level, extra_option] }
 * mapping, not a boolean — sanitize every leaf string value recursively.
 */
public function sanitize_rate_mapping($input) {
    return is_array($input) ? map_deep($input, 'sanitize_text_field') : array();
}

   public function page_init(){
    /** Woo commerce is not installed nothing to do **/ 
    if(!function_exists('wc_get_order_statuses')){
      return;
    } 

    register_setting( 'shiptimize_group','shiptimize_test', 'sanitize_text_field' );
    register_setting( 'shiptimize_group', 'shiptimize_address_api_key', ['sanitize_callback' => [$this, 'sanitize_text']] );
    register_setting( 'shiptimize_group', ShiptimizeValidationRoute::ENABLED_OPTION, ['sanitize_callback' => [$this, 'sanitize_yes_no']] );
        register_setting( 'shiptimize_group', 'shiptimize_pickupdisable', ['sanitize_callback' => [$this, 'sanitize_checkbox']] );
        // Metrics (§telemetry) — the merchant's opt-in. Off unless explicitly turned on, and
        // honoured server side as well as in the browser.
        // 'yes' or 'no': every reader compares with 'yes'. sanitize_checkbox stored 1, which no reader accepts.
        register_setting( 'shiptimize_group', 'shiptimize_metrics_enabled', array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
        register_setting( 'shiptimize_group', 'shiptimize_metrics_retention_days', array( 'sanitize_callback' => 'absint' ) );
        // Google Maps option: the two keys and the Map ID. Saved by ShiptimizeShipping::save_google_maps_settings().
        register_setting( 'shiptimize_group', ShiptimizeShipping::GOOGLE_MAPS_KEY_OPTION, array( 'sanitize_callback' => array( 'ShiptimizeShipping', 'sanitize_google_maps_key' ) ) );
        register_setting( 'shiptimize_group', ShiptimizeShipping::GOOGLE_MAPS_SERVER_KEY_OPTION, array( 'sanitize_callback' => array( 'ShiptimizeShipping', 'sanitize_google_maps_key' ) ) );
        register_setting( 'shiptimize_group', ShiptimizeShipping::GOOGLE_MAPS_MAP_ID_OPTION, array( 'sanitize_callback' => array( 'ShiptimizeShipping', 'sanitize_google_maps_map_id' ) ) );
    register_setting( 'shiptimize_group', 'shiptimize_autoexport', ['sanitize_callback' => [$this, 'sanitize_order_status']] );
    register_setting( 'shiptimize_group', 'shiptimize_hide_not_free', ['sanitize_callback' => [$this, 'sanitize_checkbox']] );

register_setting( 'shiptimize_group','shiptimize_public_key', ['sanitize_callback' => [$this, 'sanitize_public_key']] );
register_setting( 'shiptimize_group','shiptimize_private_key', ['sanitize_callback' => [$this, 'sanitize_private_key']] );
register_setting( 'shiptimize_group', 'shiptimize_usewpapi', ['sanitize_callback' => [$this, 'sanitize_boolean']] );

register_setting( 'shiptimize_group', 'shiptimize_table_rate_shipping_plus', ['sanitize_callback' => [$this, 'sanitize_rate_mapping']] );

register_setting( 'shiptimize_group' , 'shiptimize_cnpj', ['sanitize_callback' => [$this, 'sanitize_text']] );
register_setting( 'shiptimize_group' , 'shiptimize_cpf', ['sanitize_callback' => [$this, 'sanitize_text']] );
register_setting( 'shiptimize_group' , 'shiptimize_neighborhood', ['sanitize_callback' => [$this, 'sanitize_text']] );
register_setting( 'shiptimize_group' , 'shiptimize_number', ['sanitize_callback' => [$this, 'sanitize_text']] );

register_setting( 'shiptimize_group' , 'shiptimize_export_virtual_products', ['sanitize_callback' => [$this, 'sanitize_checkbox']] );
register_setting( 'shiptimize_group' , 'shiptimize_export_virtual_orders', ['sanitize_callback' => [$this, 'sanitize_checkbox']] );

register_setting( 'shiptimize_group' , 'shiptimize_custom_checkout_fields', ['sanitize_callback' => [$this, 'sanitize_array']] );

register_setting( 'shiptimize_group' , 'shiptimize_settings', ['sanitize_callback' => [$this,'settings_saved']] );


    $statuses = wc_get_order_statuses();
foreach($statuses as $key => $label){
  register_setting( 'shiptimize_group','shiptimize_export_statuses-'.$key, ['sanitize_callback' => [$this, 'sanitize_checkbox']] );
}
    
  }

  protected function loadSettings( ) {
    global $shiptimize; 

    $this->private_key = get_option( WooShiptimize::$OPTION_PRIVATE_KEY );
    $this->public_key = get_option( WooShiptimize::$OPTION_SHIPTIMIZE_PUBLIC_KEY );
    $this->test = get_option( 'shiptimize_test' ); 

    $this->token = get_option( WooShiptimize::$OPTION_SHIPTIMIZE_TOKEN ); 
    $this->token_expires = get_option( WooShiptimize::$OPTION_SHIPTIMIZE_TOKEN_EXPIRES ); 
    $this->autoexport_status = get_option( 'shiptimize_autoexport' ); 
    $this->api = $shiptimize->get_api(); 
    $this->hidenotfree = get_option('shiptimize_hide_not_free');
    $this->CallbackUrl = WooShiptimize::get_callback_url();
    $this->is_api_active = WooShiptimize::is_api_active() ? 1 : 0;
    $this->usewpapi = get_option( 'shiptimize_usewpapi' , $this->is_api_active && !get_option('shiptimize_public_key') ? 1 : 0); // Default to use the API if we can 
    $this->carriers = json_decode(get_option( 'shiptimize_carriers' ));
    $this->address_api_key = get_option( 'shiptimize_address_api_key', '' );
    $this->address_validation_enabled = get_option( ShiptimizeValidationRoute::ENABLED_OPTION, 'no' );

    $this->checkToken();
  }

private function friendly_auth_message(array $err): string {
    global $shiptimize;

    $type = $err['type'] ?? '';
    $code = isset($err['http_code']) ? (int) $err['http_code'] : 0;

    // Transport-level failures (DNS, SSL, timeout, blocked outbound)
    if ($type === 'transport' || $code === 0) {
        return __(
            'Could not reach Shiptimize (connection issue). Please check your server internet/firewall/SSL settings.',
            'shiptimize-for-woocommerce'
        );
    }

    // Authentication / authorization
    if (in_array($code, [401, 403], true)) {
        return __(
            'Authentication failed. Please check that your public & private key are correct.',
            'shiptimize-for-woocommerce'
        );
    }

    // Bad request - often wrong keys or malformed auth, but not always
    if ($code === 400) {
        return __(
            'Shiptimize rejected the request (HTTP 400). Please double-check your public & private key. If they are correct, contact support and share the details below.',
            'shiptimize-for-woocommerce'
        );
    }

    // Timeouts / throttling
    if ($code === 408) {
        return __(
            'Request to Shiptimize timed out (HTTP 408). Please try again. If it persists, check your server connectivity/firewall.',
            'shiptimize-for-woocommerce'
        );
    }

    if ($code === 429) {
        return __(
            'Too many requests to Shiptimize (HTTP 429). Please wait a moment and try again.',
            'shiptimize-for-woocommerce'
        );
    }

    // Server-side issues
    if ($code >= 500 && $code <= 599) {
        return __(
            'Shiptimize is temporarily unavailable (server error). Please try again later. If it persists, contact support and share the details below.',
            'shiptimize-for-woocommerce'
        );
    }

    // Fallback
    return sprintf(
        /* translators: %d is the HTTP error code returned by the Shiptimize API */
        $shiptimize->translate('Shiptimize connection failed (HTTP %d). See details for support.'),
        $code
    );
}

  /** 
   * Retrieve and store the token and the token expires date  
   */ 
  protected function checkToken() {
    global $shiptimize;

    // (optional) only show on the plugin settings page
    $page = isset($_GET['page']) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin page check, no state changed
    if ($page !== 'shiptimize-settings') {
        return;
    }

    // If we already have a valid (non-expired) token, or no keys, nothing to do.
    // Checking $this->token alone isn't enough — that's true for an expired token
    // too, which would silently skip the refresh-and-report-error flow below.
    if (($this->token && $this->api->is_token_valid()) || !$this->public_key || !$this->private_key) {
        return;
    }

    WooShiptimize::refresh_token();

    $this->token         = get_option(WooShiptimize::$OPTION_SHIPTIMIZE_TOKEN);
    $this->token_expires = get_option(WooShiptimize::$OPTION_SHIPTIMIZE_TOKEN_EXPIRES);

    // Success path: make sure we don't show any previous stored error
    if ($this->token) {
        WooShiptimize::clear_last_auth_error();
        return;
    }

    // Failure path: show friendly + support info
    $err = WooShiptimize::get_last_auth_error() ?: [];
    $friendly = $this->friendly_auth_message($err);

    $support_bits = [];
    if (!empty($err['http_code']))  $support_bits[] = 'HTTP ' . (int) $err['http_code'];
    if (!empty($err['requestId']))  $support_bits[] = 'Request ID: ' . sanitize_text_field($err['requestId']);
    $support_line = implode(' · ', $support_bits);

    // Redact anything sensitive (just in case)
    $safe_err = $err;
    if (!empty($safe_err['raw']) && is_string($safe_err['raw'])) {
        // keep raw short-ish to avoid massive HTML dumps
        $safe_err['raw'] = substr($safe_err['raw'], 0, 2000);
    }

    ?>
    <div class="notice notice-error">
        <p><strong><?php echo esc_html($friendly); ?></strong></p>

        <?php if ($support_line) : ?>
            <p style="margin-top:6px; opacity:0.85;"><?php echo esc_html($support_line); ?></p>
        <?php endif; ?>

        <?php if (!empty($safe_err)) : ?>
            <details style="margin-top:8px;">
                <summary><?php echo esc_html($shiptimize->translate('Details (for support)')); ?></summary>
                <pre style="white-space:pre-wrap; max-width:100%;"><?php echo esc_html(print_r($safe_err, true)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- safe: output is esc_html()'d, shown only to support staff ?></pre>
            </details>
        <?php endif; ?>
    </div>
    <?php
}

  /** 
   * If zones are defined but no price is set for them, 
   * Then the "Everywhere else won't be applied"
   */ 
  public function table_rate_checks($rates, $zones){
    $zonesWithoutRates = array(); 

    foreach( $zones as $zone ){
      $hasRate = false; 
      foreach($rates as $rate ){
        if( $zone['id'] == $rate['zone']){
          $hasRate = true; 
        }
      }

      if(!$hasRate){
        array_push($zonesWithoutRates,  $zone);
      }
    }


    if(!empty($zonesWithoutRates)){
    echo "<p class='notice' style='max-width:1024px; margin-left:0px; margin-bottom:15px;'><b>
    Some zones are declared but no rate has been declared specifically for them.</b>  
    <a target='_blank' href='" . esc_url(admin_url('admin.php?page=wc-settings&tab=shipping&section=mh_wc_table_rate_plus')) . "'>If that's a mistake add them to a \"Shipping rate\".</a>";

    echo "<br/> ";
    $it = 0;
    foreach($zonesWithoutRates as $zone) {
        echo ($it++ ? ', ' : '') . esc_html($zone['name']);
    } 
    echo "</p>";
}
  }


  /** 
   * Saves a match betwen a table_rate_shipping_plus rate and a shiptimize carrier 
   */ 
  public function table_rate_shipping_plus_save(){
    if( !is_plugin_active( 'mh-woocommerce-table-rate-shipping-plus/mh-wc-table-rate-plus.php') ){
      return;
    }

    $rates = get_option('mh_wc_table_rate_plus_table_rates'); 

    $shiptimize_rates = array(); 

    // WordPress verifies the options-page nonce before this Settings API
    // sanitize callback is invoked.
    // phpcs:disable WordPress.Security.NonceVerification.Missing
    foreach ( $rates as $rate ) {
      $carrier = sanitize_text_field( wp_unslash( $_POST[ 'table_rate_carrier_' . $rate['id'] ] ?? '' ) );

      $options = array();
      $options['carrier_id'] = $carrier;
      $options['service_level'] = sanitize_text_field( wp_unslash( $_POST[ 'shiptimize_service_level_' . $rate['id'] ] ?? '' ) );
      $options['extra_option'] = sanitize_text_field( wp_unslash( $_POST[ 'shiptimize_extra_options_' . $rate['id'] ] ?? '' ) );

      $shiptimize_rates[$rate['id']] = $options;
    }
  
    update_option('shiptimize_table_rate_shipping_plus',  $shiptimize_rates );
    // phpcs:enable WordPress.Security.NonceVerification.Missing
  }

  public function custom_checkout_fields_save ( ) {
    if( !is_plugin_active( 'flexible-checkout-fields/flexible-checkout-fields.php' ) ) {
      return;
    }

    // WordPress verifies the options-page nonce before this Settings API
    // sanitize callback is invoked.
    // phpcs:disable WordPress.Security.NonceVerification.Missing
    $custom_co_settings = get_option('inspire_checkout_fields_settings');
    $fieldmap = array(); 

    if( isset( $custom_co_settings['billing'] ) ) { 
      foreach ( $custom_co_settings['billing'] as $field ) 
      {
        if ( isset( $field['custom_field'] ) ) {
          $matched_value = sanitize_text_field( wp_unslash( $_POST[ 'shiptimize_co_fields_' . $field['name'] ] ?? '' ) );
          $fieldmap[$field['name']] = $matched_value;
        }
      }
    }


    if( isset( $custom_co_settings['shipping'] ) ) { 
      foreach ( $custom_co_settings['shipping'] as $field ) 
      {
        if ( isset( $field['custom_field'] ) ) {
          $matched_value = sanitize_text_field( wp_unslash( $_POST[ 'shiptimize_co_fields_' . $field['name'] ] ?? '' ) );
          $fieldmap[$field['name']] = $matched_value;
        }
      }
    }

    update_option('shiptimize_custom_checkout_fields',  $fieldmap );
    // phpcs:enable WordPress.Security.NonceVerification.Missing
  }

  public function sanitize_private_key($value){
  $value = trim($value);
  $old = get_option('shiptimize_private_key');

  if ($old && $old !== $value) {
    update_option('shiptimize_token', '');
    update_option('shiptimize_token_expires', '');
  }

  return stripos($value, '*')
    ? $old
    : sanitize_text_field($value);
}

public function sanitize_public_key($value){
    $value = trim($value);
    $old = get_option('shiptimize_public_key');

    if ($old && $old !== $value && stripos($value, '*') === false) {
        update_option('shiptimize_token', '');
        update_option('shiptimize_token_expires', '');
        WooShiptimize::clear_last_auth_error();
    }

    return stripos($value, '*')
        ? $old
        : sanitize_text_field($value);
}

  /**
   * Display only about 2/3 of the actual string  
   **/
  public function obfuscate($str) {
    $len = strlen($str); 
    return $len > 8 ? substr($str, 0,4) . '***' . substr($str,$len-4,$len) : ''; 
  }

}
