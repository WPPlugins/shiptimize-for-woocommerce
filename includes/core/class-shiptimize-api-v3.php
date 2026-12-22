<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/**
 * The V3 of the api
 */
class ShiptimizeApiV3
{


    /**
    * @var String servertimezone
    */
    protected static $_server_timezone = 'Europe/Amsterdam';
 
    /**
    * The single instance
    *
    * @var ShiptimizeApi
    * @since 1.0.0
    */
    protected static $_instance = null;

    /**
    * If we are testing only
    *
    * @var Boolean $_test
    * @since 1.0.0
    */
    protected $test = true;

    /**
    * the public key
    * @var Sring $public_key
    */
    protected $public_key = null;

    /**
    * the private key
    * @var String $private_key
    */
    protected $private_key = null;

    /**
    * the token expires date
    * @var date - token expires
    */
    protected $token_expires = null;

    /**
    * the temporary token
    * @var String $token
    */
    protected $token = null;

    /**
    * The Shiptimize identifier for this platform
    *
    * @var number $appclass
    */
    protected $app_id = null;

    /**
    * The api url
    * @var String
    * @since 1.0.0
    */
    protected $api_url = SHIPTIMIZE_API_URL;

    /** 
     * The local dev url 
     */ 
    protected $api_url_dev = null;

    /**
    * @var String
    * @since 1.0.0
    */
    protected $version = '3.0.0';

    /**
     * @var bool - dump requests and other debug info
     */
    protected $debug = false;
    private $is_dev;


    private function __construct($public_key, $private_key, $app_id, $test, $token = '', $token_expires ='')
    {
        $this->private_key = $private_key;
        $this->public_key = $public_key;
        $this->token = $token;
        $this->token_expires = $token_expires;
        
        $this->app_id = $app_id;
        $this->test = $test; 

        // Some white-label brands only provide a production endpoint.
        $this->api_url_dev = defined('SHIPTIMIZE_API_URL_DEV')
            ? SHIPTIMIZE_API_URL_DEV
            : $this->api_url;

        // Test the VALUE and not only the name. defined('SHIPTIMIZE_DEV') alone made
        // define('SHIPTIMIZE_DEV', false) switch the plugin to the development API.
        $this->is_dev = defined('SHIPTIMIZE_DEV') && SHIPTIMIZE_DEV;
    }

    /**
     * @param string token
     */
    public function set_token($token)
    {
        $this->token = $token;
    }

    /**
     * @param string token_expires
     */
  public function set_token_expires($token_expires) {
    $this->token_expires = $token_expires;
    }

    /**
     * Send the orders to shiptimize
     * @since 1.0.0
     *
     * @param ShiptimizeOrder[] $orders - the array of orders to send
     */
    protected function send_to_shiptimize($orders)
    {
        die("waiting for api endpoint ");
    }

    /** 
     * @return bool test
     */ 
    public function isTest(){
        return $this->test;
    }

    /**
     * Singleton pattern ensures only one shiptimize instance
     * @since 3.0.0
     *
     * @param string $public_key
     * @param string $private_key
     * @param string $app_id
     * @param string $test
     *
     * @return ShiptimizeApi - instance.
     */
    public static function instance($public_key, $private_key, $app_id, $test, $token = '', $token_expires ='')
    {
        if (is_null(self::$_instance)) {
            self::$_instance = new self($public_key, $private_key, $app_id, $test, $token, $token_expires);
            if ( defined( 'SHIPTIMIZE_DEV_API_URL' ) ) {
                self::$_instance->api_url_dev = SHIPTIMIZE_DEV_API_URL;
            }
        }
        
        return self::$_instance;
    }

    /**
     * Create a client under the master account of the keys assigned to this plugin 
     * Client
     *  Address : {
     *   AddressType* : 1 - main address 
     *   City*: 
     *   CompanyName: 
     *   Country*: 
     *   Email*:
     *   HouseNumber: * 
     *   Name: * 
     *   Neighborhood: 
     *   NumberExtension: 
     *   Phone*: 
     *   PostalCode*: 
     *   State: 
     *   Streetname1*: 
     *   Streetname2: 
     *   Timezone: Continent/City 
     *  },
     *  Contact {
     *   Email*: 
     *   Name*:
     *   Phone*:  
     *  }
     * User {
     *  Email: 
     *  LoginName*:
     *  Name:
     *  Password*: 10-100 chars  
     * }
     */ 
    public function create_client($clientData) {
        return $this->send_to_api('POST','/clients',$clientData);
    }

    public function get_clients() {
        return $this->send_to_api('GET','/clients');
    }

    /**
     * Retrives a temporary token that replaces the public key in auth for any subsequent requests
     * Make sure we reset the token before requesting a new one, in case there is one 
     *
     * @since 3.0.0
     *
     * @param String $shop_url - a callback url the api can use to say it has updates
     * @param String $plugin_version  - this plugin's version
     * @param String $platform_version - the version of the system
     *
     * @return mixed {String Key - the token, Date Expire - YYYY-mm-dd 00:00 UTC+1}
     */
  public function get_token($shop_url, $platform_version, $plugin_version)
{
    $data = array(
        'PluginVersion'   => $plugin_version,
        'ShopUrl'         => $shop_url,
        'PlatformVersion' => $platform_version,
    );

    $this->token = '';
    $this->token_expires = '';

    $serverResponse = $this->send_to_api('POST', '/keys', $data);

    if ($serverResponse->httpCode == 200 && isset($serverResponse->response->Key)) {
        $this->token = $serverResponse->response->Key;
        $this->token_expires = $serverResponse->response->Expire;
    }

    return $serverResponse;
}

    /** 
     * @return the token string 
     */ 
    public function get_token_string(){
        return $this->token; 
    }

    /** 
     * @return string - the private_key 
     */ 
    public function get_private_key(){
        return $this->private_key;
    }

    /** 
     * @return string - the public key
     */ 
    public function get_public_key(){
        return $this->public_key; 
    }

    /**
     * Determine if the token we have is still valid
     * @since 3.0.0
     *
     * @return boolean - true if the token exists and has not expired
     */
    public function is_token_valid()
    {
        if (!$this->token || !$this->token_expires) {
            return false;
        }

        $expires = new \DateTime($this->token_expires.' 00:00:00 '.self::$_server_timezone);
        $now = new \DateTime();
 
        return $expires > $now;
    }

    /**
     * Generate a base64 hmac using sha256
     * @since 3.0.0
     *
     * Note that to guarante we obtain an equivalent output across all languages used in the shiptimize ecossystem we
     * should set raw_output to true when generating the hash
     * Remember that php adds padding to encoding while perl does not 
     * 
     * @param  String $data - the data to be sent
     * @return String - a hmac_sha256_base64 of the data hashed with the private key
     */
    private function get_request_signature($data)
    {
        $hmac256 = hash_hmac('sha256', $data, $this->private_key, true);
        return rtrim(base64_encode($hmac256), '='); // ✅ no padding
    }


    /**
     * Get the carriers for this contract
     * @return mixed $carriers - an array of carriers or server response {Error:, response} if error
     */
    public function get_carriers()
    {
        if (!$this->token) {
            return null;
        }

        $serverResponse = $this->send_to_api('GET', '/carriers');

        if ('200' == $serverResponse->httpCode) {
            $carrier_list =   $serverResponse->response;
            $this->log(" get_carriers ".wp_json_encode($carrier_list));
            return (!isset($carrier_list->Error) || !$carrier_list->Error->Id) ? $carrier_list->Carrier : $carrier_list;
        }

        return $serverResponse->response;
    }

    /**
 * Return a readable summary of the request (for optional debug use).
 */
private function print_request_data( $method, $endpoint, $data, $headers, $username, $password ) {
    if ( ! ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
        return '';
    }

    $url       = ( $this->is_dev ? $this->api_url_dev : $this->api_url ) . $endpoint;
    $json_data = wp_json_encode( $data );

    // NEVER write a credential to the log in full. Anyone who can read debug.log could
    // otherwise recover the private key, the API token and the request signature, and then
    // sign requests as this shop.
    $mask = function ( $value ) {
        $value = (string) $value;
        if ( '' === $value ) {
            return '(empty)';
        }
        return strlen( $value ) > 8 ? substr( $value, 0, 4 ) . '***' . substr( $value, -4 ) : '***';
    };

    $headers_list = '';
    foreach ( (array) $headers as $key => $value ) {
        // The Authorization header carries the same signature.
        if ( 'Authorization' === $key ) {
            $value = 'Basic <redacted>';
        }
        $headers_list .= "{$key}: {$value}\n";
    }

    return "====  Url: {$url}\n"
        . "Method: {$method}\n"
        . "json_data: {$json_data}\n"
        . 'Username: ' . $mask( $username ) . "\n"
        . "private_key: <redacted>\n"
        . 'token: ' . $mask( $this->token ) . "\n"
        . "token_expires: {$this->token_expires}\n"
        . "password: <redacted>\n"
        . "Headers:\n{$headers_list}";
}


    /** 
     * If the carrier has been meanwhile disabled in the client settings the api will return a 403 
     * If the StreetName2 is a number the api will return an error. 
     * 
     * @param mixed $address - an object in the format described in the documenation that describes this address 
     * @param int carrier_id - the carrier id according to the API NOT the platform 
     * 
     */ 
    /**
     * Read the service level and the extra option of the shipping method that the shopper
     * chose in the checkout.
     *
     * WooCommerce keeps the chosen method in the session as a rate id, for example
     * 'shipping_shiptimize_30:7'. The number after the colon is the instance, and the
     * settings of that instance hold 'service_level' and 'extraoptions'.
     *
     * The method returns empty values when it cannot find the settings. The caller then
     * sends no CarrierServiceId and no CarrierOptionId, and the API answers as before.
     *
     * @param int $carrier_id
     * @return array array('service' => string, 'option' => int)
     */
    protected function get_selected_service_and_option( $carrier_id ) {
        $out = array( 'service' => '', 'option' => 0 );

        if ( ! function_exists( 'WC' ) || ! WC()->session ) {
            return $out;
        }

        $chosen = WC()->session->get( 'chosen_shipping_methods' );
        if ( ! is_array( $chosen ) ) {
            return $out;
        }

        foreach ( $chosen as $rate_id ) {
            if ( ! is_string( $rate_id ) || false === strpos( $rate_id, ':' ) ) {
                continue;
            }

            $parts       = explode( ':', $rate_id, 2 );
            $method_id   = $parts[0];
            $instance_id = absint( $parts[1] );

            // Only a shiptimize method, and only the carrier the caller asked about. A cart
            // can hold more than 1 package, so another carrier must not leak its service id.
            $matches = array();
            if ( ! preg_match( '/^shipping_shiptimize_(\d+)/', $method_id, $matches ) ) {
                continue;
            }
            if ( absint( $matches[1] ) !== absint( $carrier_id ) ) {
                continue;
            }

            if ( false !== stripos( $method_id, '_weight' ) ) {
                $settings = get_option( 'wbs_' . $instance_id . '_shiptimize' );
            } else {
                $settings = get_option( 'woocommerce_' . $method_id . '_' . $instance_id . '_settings' );
            }

            if ( ! is_array( $settings ) ) {
                continue;
            }

            // '-' is the "no service level" value of the settings form.
            if ( ( defined( 'GLSDK_BRAND' ) && defined( 'SHIPTIMIZE_BRAND' ) && SHIPTIMIZE_BRAND === GLSDK_BRAND ) &&  isset( $settings['service_level'] ) && is_scalar( $settings['service_level'] )
                && '' !== (string) $settings['service_level'] && '-' !== (string) $settings['service_level'] ) {
                $out['service'] = (string) $settings['service_level'];
            }

            if ( isset( $settings['extraoptions'] ) && is_numeric( $settings['extraoptions'] )
                && (int) $settings['extraoptions'] > 0 ) {
                $out['option'] = absint( $settings['extraoptions'] );
            }

            break;
        }

        return $out;
    }

    public function get_pickup_locations($address, $carrier_id){
        if(!$carrier_id){
            return array(
                'Error' => array(
                    'Id' => 1111, 
                    'Info' => "Invalid carrier of id $carrier_id"
                )
            );
        }
 
    	if(empty($address['HouseNumber']) && isset($address['Streetname2']) && is_numeric($address['Streetname2'])){
    	  $address['HouseNumber'] = $address['Streetname2'];
    	  $address['Streetname2'] =''; 
    	}
        foreach (WC()->countries->get_countries() as $country_code => $country_name){
            if ($country_name == $address['Country']){
                $address['Country'] = $country_code;
            }
        }

        $dataToSend = [
            "City" => $address['City'],
            "Country" => strtoupper(!empty($address['Country']) 
            ? $address['Country'] : WC()->customer->get_shipping_country()),
           "PostalCode"  => $address['PostalCode'],
    "Streetname1" => $address['Streetname1'],
    "HouseNumber" => isset($address['HouseNumber']) ? (string) $address['HouseNumber'] : '',
    "NumberExtension" => isset($address['NumberExtension']) ? (string) $address['NumberExtension'] : '',
    "Lat"         => (float) $address['Lat'],   // ← cast to float
    "Long"        => (float) $address['Long']   // ← cast to float

        ];

        $data = array(
            'Address' =>  $dataToSend,
            'Language' => substr(get_locale(), 0, 2),
            'CarrierId' => (int) $carrier_id
        );

        // The service and the option of the shipping method that the shopper chose.
        // Both fields are optional for the API, so the plugin sends a field only when it
        // holds a value. The types come from the API document and they differ:
        //   CarrierServiceId  String   — a valid service id for the carrier
        //   CarrierOptionId   Integer  — a valid extra option id for the carrier
        $selected = $this->get_selected_service_and_option( (int) $carrier_id );

        if ( '' !== $selected['service'] ) {
            $data['CarrierServiceId'] = $selected['service'];
        }
        if ( $selected['option'] > 0 ) {
            $data['CarrierOptionId'] = $selected['option'];
        }
        $curl = $this->send_to_api('POST','/pickuppoints', $data);
        if ($curl->response === null && $curl->httpCode === 0) {
            return (object) [
                'Error' => (object) [
                    'Id'   => -2,
                    'Info' => $curl->error ?: 'API request failed (transport error)',
                ],
            ];
        }
        return $curl->response;
    }

    /** 
     * POST Shipments 
     *
     * @param mixed $shiptments - an array of shipments to send to the API 
     * @param string $accept_lang - ex en_US is set messages will be localized, defaults to english  
     * 
     */
    public function post_shipments($shipments, $accept_lang = '') {
        return $this->send_shipments('POST', $shipments, $accept_lang); 
    }

    /**
     * PATCH Shipments
     *
     * @param mixed $shiptments - an array of shipments to send to the API
     * @param string $accept_lang - ex en_US is set messages will be localized, defaults to english
     *
     */
    public function patch_shipments($shipments, $accept_lang = '') {
        return $this->send_shipments('PATCH', $shipments, $accept_lang);
    }

    /**
     * GET shipments imported since a given date/time, paginated at 25 per page.
     * The only way to read back the service level the Rulebook actually applied —
     * POST /shipments/ only returns CarrierSelect, nothing service-level related.
     *
     * @param string $iso_datetime - RFC3339 datetime
     * @param int $start_number - 1 for the first page, then 26, 51, ... for further pages
     */
    public function get_shipments_since($iso_datetime, $start_number = 1) {
        return $this->send_to_api('GET', "/shipments/newsince/{$start_number}::{$iso_datetime}");
    }

    /** 
     * Request the labels  
     * @param array $clientreferences -  an array with the clientreferences to include in the label pdf
     * @param labelstart - where to start 1 is top left 
     * @param labeltype - 0 is whatever is in the client settings 
     **/
    public function post_labels_step1($clientreferences, $labelstart = 1, $labeltype = 0) {
        $data = array(
            'ClientReferenceCodeList' => $clientreferences,
            'LabelStart' => $labelstart, 
            'LabelType' => $labeltype
        ); 

        return $this->send_to_api('POST','/labels', $data); 
    }

    /** 
     *  Monitor the label request, is it finished? 
     */ 
    public function monitor_label_status($callbackurl) {
        return $this->send_to_api('GET', $callbackurl); 
    }

    /** 
     * Send Shipments to the api 
     *
     * @param mixed $shiptments - an array of shipments to send to the API 
     * @param string $accept_lang - ex en_US is set messages will be localized, defaults to english  
     * 
     */
    public function send_shipments($method, $shipments, $accept_lang) {
        $headers = array(
            'accept-language'=> $accept_lang ? $accept_lang : 'en_US', 
        ); 

        $data = (object) array(
            'Shipment' => $shipments
        );
        // var_dump($data);die;
        return $this->send_to_api($method, '/shipments',$data, $headers);
    }

    /** 
     * Grant we are sending utf8 strings to the api 
     * @param String $str - the string to encode 
     * @return String an utf8 encoded string 
     */ 
    public function get_utf8($str){
        if (!function_exists('mb_detect_encoding')) {
            return $str; 
        }

        $enc =  mb_detect_encoding($str, "UTF-8,ASCII,JIS,ISO-8859-1,ISO-8859-2,ISO-8859-3,ISO-8859-4,ISO-8859-5,ISO-8859-6,ISO-8859-7,ISO-8859-8,ISO-8859-9,ISO-8859-10,ISO-8859-13,ISO-8859-14,ISO-8859-15,ISO-8859-16,EUC-JP,SJIS,Windows-1251,Windows-1252");
 
        if ($enc && $enc != 'UTF-8') {
            return iconv($enc, 'UTF-8', $str);
        } else {
            return $str;
        }
    }

/**
 * Send the data to the API using the WordPress HTTP API.
 * Handles GET, POST, PATCH, etc.
 *
 * @param string $method   The HTTP method to use (GET, POST, PATCH, etc).
 * @param string $endpoint API endpoint, e.g. '/keys'.
 * @param mixed  $data     The data to send to the server.
 * @param array  $headers  Optional extra headers.
 *
 * @return stdClass Object { response, error, httpCode }
 */
/**
 * Report OOH activation (§telemetry, Signal A). Merchant configuration only — no personal
 * data. Returns false rather than throwing: the caller runs inside an admin save, which
 * must never fail because our API is unreachable.
 *
 * @param array $payload
 * @return bool sent
 */
public function post_ooh_activation( $payload ) {
    try {
        $res = $this->send_to_api( 'POST', '/ooh-activation', $payload );
        return self::is_accepted( $res );
    } catch ( Exception $e ) {
        return false;
    }
}

/**
 * Forward a batch of staged map-interaction sessions (§telemetry, Signal B). Server to
 * server, with no shopper present — which is why the browser never calls us directly.
 *
 * @param array $batch
 * @return bool sent
 */
public function post_map_sessions( $batch, $envelope = array() ) {
    try {
        $payload = is_array( $envelope ) ? $envelope : array();
        $payload['Sessions'] = $batch;
        $res = $this->send_to_api( 'POST', '/map-sessions', $payload );
        return self::is_accepted( $res );
    } catch ( Exception $e ) {
        return false;
    }
}

/**
 * True when API v3 answered 2xx with no API error in the body. send_to_api() returns an object
 * for every answer: an error answer or a failed connection has httpCode and error set, never an
 * Error property. So the old check (! isset( $res->Error )) read a 500 or no connection as sent,
 * and the staged rows were then marked sent and lost.
 *
 * @param mixed $res the result of send_to_api()
 * @return bool
 */
protected static function is_accepted( $res ) {
    if ( ! is_object( $res ) || ! isset( $res->httpCode ) ) {
        return false;
    }
    $code = (int) $res->httpCode;
    if ( $code < 200 || $code >= 300 ) {
        return false;
    }
    // API v3 answers these calls with a JSON object. A 2xx page that is not JSON (a proxy or a
    // WAF) did not reach it, as PrestaShop and Magento also require.
    if ( ! isset( $res->response ) || ! is_object( $res->response ) ) {
        return false;
    }
    // Some API v3 answers carry { "Error": { "Id": n, ... } } with a 200 (see get_carriers()).
    if ( ! empty( $res->response->Error ) ) {
        $error = $res->response->Error;
        if ( ! is_object( $error ) || ! empty( $error->Id ) ) {
            return false;
        }
    }
    return true;
}

protected function send_to_api( $method = 'GET', $endpoint = '/', $data = '', $headers = array() ) {
    $result = new \stdClass();

    $api_url  = ( $this->is_dev ? $this->api_url_dev : $this->api_url );
    // Strip only an exact leading base URL, never a regex match inside a path.
    if ( strpos( $endpoint, $api_url ) === 0 ) {
        $endpoint = substr( $endpoint, strlen( $api_url ) );
    }
    $url      = $api_url . $endpoint;

    $json_data = $data ? $this->get_utf8( wp_json_encode( $data ) ) : '';

    $username = $this->is_token_valid() ? $this->token : $this->public_key;
    $password = $this->get_request_signature( $username . $json_data );

    $base_headers = array(
        'Content-Type'  => 'application/json',
        'Accept'        => 'application/json',
        'X-APPID'       => $this->app_id,
        'Authorization' => 'Basic ' . base64_encode( $username . ':' . $password ),
    );

    $all_headers = array_merge( $base_headers, (array) $headers );

    // request id first (so it exists everywhere)
    $request_id = 'shiptimize_' . gmdate('Ymd_His') . '_' . wp_generate_password(6, false, false);

    $logged_headers = $all_headers;
    if ( isset($logged_headers['Authorization']) ) {
        $logged_headers['Authorization'] = 'Basic **REDACTED**';
    }
    $args = array(
        'method'    => strtoupper( $method ),
        'headers'   => $all_headers,
        'body'      => $json_data !== '' ? $json_data : null,
        'timeout'   => 30,
        'sslverify' => defined('SHIPTIMIZE_SSLVERIFY') ? (bool) SHIPTIMIZE_SSLVERIFY : true,
    );

    $response = wp_remote_request( $url, $args );

    // --- HANDLE WP ERROR ---
    if ( is_wp_error( $response ) ) {
    $result->requestId = $request_id;
    $result->error     = $response->get_error_message();
    $result->httpCode  = 0; // transport error
    $result->response  = null;
    $result->rawBody   = null;
    $result->headers   = null;
    $result->wpError   = $response->get_error_data();
    return $result;
    }


$http_code    = (int) wp_remote_retrieve_response_code($response);
$http_message = wp_remote_retrieve_response_message($response);
$resp_headers = wp_remote_retrieve_headers($response);
$resp_body    = wp_remote_retrieve_body($response);

$result->requestId = $request_id;
$result->httpCode  = $http_code;
$result->headers   = $resp_headers;
$result->rawBody   = $resp_body;

// decode JSON safely
$decoded = null;
if (is_string($resp_body) && $resp_body !== '') {
    $decoded = json_decode($resp_body);
}
$result->response = $decoded;

// set a readable error message for non-2xx
$result->error = '';
if ($http_code < 200 || $http_code >= 300) {
    // best-effort extraction of an API error message
    $api_msg = null;

    if (is_object($decoded)) {
        // common patterns
        if (isset($decoded->Error) && is_object($decoded->Error)) {
            $api_msg = $decoded->Error->Message ?? $decoded->Error->Info ?? null;
        }
        if (!$api_msg && isset($decoded->message)) $api_msg = $decoded->message;
        if (!$api_msg && isset($decoded->error))   $api_msg = is_string($decoded->error) ? $decoded->error : null;
    }

    $result->error = $api_msg ?: trim("HTTP {$http_code} {$http_message}");
}
return $result;

}

    /** 
     * Remove padding from the hashed string 
     * @param string $encoded_string
     */ 
    public function remove_base64_padding($encoded_string){
        for($i = strlen($encoded_string) -1; substr($encoded_string,$i,1) == '='; --$i );  
        return substr($encoded_string, 0, $i+1);
    }

    /** 
     * Validate a request to update 
     *  
     * @return true if the incoming request is correctly signed 
     */ 
    public function validate_update_request($status,$tracking_id,$url,$hash){
        $string = "{$status},{$tracking_id},{$url}";
        $confirm_hash = $this->get_request_signature($string);
        $confirm_hash_without_padding = $this->remove_base64_padding($confirm_hash);

        return is_string( $hash ) && hash_equals( $confirm_hash_without_padding, $hash );
    }

    private function get_hmac_v2_canonical_string( $signature_version, $action, $shop_item_id, $status, $tracking_id, $tracking_url ) {
        $canonical = '';
        foreach ( array( $signature_version, $action, $shop_item_id, $status, $tracking_id, $tracking_url ) as $field ) {
            $field      = (string) $field;
            $canonical .= strlen( $field ) . ':' . $field;
        }
        return $canonical;
    }

    public function validate_update_request_v2( $signature_version, $action, $shop_item_id, $status, $tracking_id, $tracking_url, $hash ) {
        $canonical    = $this->get_hmac_v2_canonical_string( $signature_version, $action, $shop_item_id, $status, $tracking_id, $tracking_url );
        $confirm_hash = $this->get_request_signature( $canonical );

        // Strict and constant-time: the hash is decoded JSON, and a loose == lets "Hash": true match any signature.
        return is_string( $hash ) && hash_equals( (string) $confirm_hash, $hash );
    }


    private function log($msg){
        if(!$this->is_dev){
            return;
        }
        // ( gmdate('Y-m-d H:i:s') . "\t" . $msg );

    }
}
