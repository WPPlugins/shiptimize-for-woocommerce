<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/class-shiptimize-address.php';
require_once __DIR__ . '/class-shiptimize-validation-result.php';
require_once __DIR__ . '/class-shiptimize-address-validator.php';
require_once __DIR__ . '/class-shiptimize-option-credentials.php';

/**
 * Keeps the 2 short-lived values of the route: the answer of the service for 1 address,
 * and the counter of 1 caller.
 *
 * The route talks to this interface only, and never to get_transient() itself. A unit
 * test therefore runs with no WordPress and with no database. This is the same seam as
 * ShiptimizeCredentialsProviderInterface.
 */
interface ShiptimizeValidationStoreInterface
{
    /**
     * @param string $key
     * @return array|null The answer of an earlier call, or null when there is none.
     */
    public function read_cache($key);

    /**
     * @param string $key
     * @param array  $value
     * @param int    $seconds
     * @return void
     */
    public function write_cache($key, array $value, $seconds);

    /**
     * @param string $key
     * @return int The number of calls that this caller already made.
     */
    public function read_count($key);

    /**
     * @param string $key
     * @param int    $count
     * @param int    $seconds
     * @return void
     */
    public function write_count($key, $count, $seconds);
}

/**
 * The store of the shop: the transient table of WordPress.
 */
class ShiptimizeTransientStore implements ShiptimizeValidationStoreInterface
{
    public function read_cache($key)
    {
        $value = get_transient($key);
        return is_array($value) ? $value : null;
    }

    public function write_cache($key, array $value, $seconds)
    {
        set_transient($key, $value, (int) $seconds);
    }

    public function read_count($key)
    {
        return (int) get_transient($key);
    }

    public function write_count($key, $count, $seconds)
    {
        set_transient($key, (int) $count, (int) $seconds);
    }
}

/**
 * The route that the checkout calls. The API key stays on the server.
 *
 * The route is advisory. It answers with a status, and it never blocks the checkout and
 * never disables the order button.
 */
class ShiptimizeValidationRoute
{
    const NAMESPACE_NAME    = 'shiptimize/v1';
    const ROUTE             = '/validate-address';
    const CACHE_PREFIX      = 'shiptimize_addr_';
    const CACHE_TIME        = 2592000; // 30 days
    const LIMIT_PREFIX      = 'shiptimize_addr_rate_';
    const LIMIT_COUNT       = 120;
    const LIMIT_TIME        = 3600;
    const IP_LIMIT_PREFIX   = 'shiptimize_addr_ip_';
    const IP_LIMIT_COUNT    = 600;
    const COOKIE_NAME       = 'shiptimize_addr_caller';
    const COOKIE_TIME       = 86400; // 1 day
    const TOKEN_SEPARATOR   = '.';
    const TOKEN_SIGN_LENGTH = 16;

    /** The on/off switch of the whole feature. The default is off. */
    const ENABLED_OPTION = 'shiptimize_address_validation_enabled';

    /** @var ShiptimizeAddressValidatorInterface|null */
    private $validator;
    /** @var ShiptimizeValidationStoreInterface|null */
    private $store;
    /** @var bool True once this request already sent a token to the browser. */
    private $token_sent = false;

    /**
     * Both arguments stay empty in the shop. A unit test gives its own objects.
     *
     * @param ShiptimizeAddressValidatorInterface|null $validator
     * @param ShiptimizeValidationStoreInterface|null  $store
     */
    public function __construct($validator = null, $store = null)
    {
        $this->validator = ($validator instanceof ShiptimizeAddressValidatorInterface) ? $validator : null;
        $this->store     = ($store instanceof ShiptimizeValidationStoreInterface) ? $store : null;
    }

    /**
     * Is the address validation feature on?
     *
     * The shop owner turns the feature on in the settings of the plugin. The default is
     * off, so an upgrade never starts to call bpost without a decision of the shop owner.
     * The feature also needs an API key: with no key the validator answers 'unavailable'.
     *
     * @return bool
     */
    public static function is_enabled()
    {
        if (!function_exists('get_option')) {
            return false;
        }
        return 'yes' === get_option(self::ENABLED_OPTION, 'no');
    }

    public function register()
    {
        // When the feature is off, the plugin does not add the route at all. The endpoint
        // then does not exist, and the checkout makes no call.
        if (!self::is_enabled()) {
            return;
        }
        add_action('rest_api_init', array($this, 'register_route'));
    }

    public function register_route()
    {
        register_rest_route(self::NAMESPACE_NAME, self::ROUTE, array(
            'methods'             => 'POST',
            'callback'            => array($this, 'handle'),
            // The checkout is public, so any visitor may call this route. The nonce
            // and the counter below are the guard, and not a capability.
            'permission_callback' => array($this, 'check_nonce'),
            // A field that is longer than its cap never reaches the callback. This
            // stops a large body before the plugin reads it.
            'args'                => self::route_args(),
        ));
    }

    /**
     * @param WP_REST_Request $request
     * @return bool
     */
    public function check_nonce($request)
    {
        $nonce = $request->get_header('X-WP-Nonce');
        return (bool) wp_verify_nonce($nonce, 'wp_rest');
    }

    /**
     * The longest text that the plugin accepts for each field.
     *
     * @return array<string,int>
     */
    public static function field_caps()
    {
        return array(
            'street'   => 200,
            'extra'    => 200,
            'postcode' => 12,
            'city'     => 100,
            'country'  => 2,
            'language' => 2,
        );
    }

    /**
     * The schema of the body of the route, 1 entry per field.
     *
     * @return array
     */
    public static function route_args()
    {
        $args = array();

        foreach (self::field_caps() as $name => $cap) {
            $args[$name] = array(
                'type'              => 'string',
                'required'          => false,
                'default'           => '',
                'validate_callback' => static function ($value) use ($cap) {
                    return ShiptimizeValidationRoute::field_is_valid($value, $cap);
                },
                'sanitize_callback' => static function ($value) use ($cap) {
                    return ShiptimizeValidationRoute::field_sanitized($value, $cap);
                },
            );
        }

        return $args;
    }

    /**
     * @param mixed $value
     * @param int   $cap
     * @return bool True when the field is short enough to send to the service.
     */
    public static function field_is_valid($value, $cap)
    {
        if (!is_scalar($value)) {
            // An array or an object is not a text. The sanitize step turns it into an
            // empty text, and the callback then answers 'unavailable'.
            return true;
        }

        return self::text_length((string) $value) <= (int) $cap;
    }

    /**
     * @param mixed $value
     * @param int   $cap
     * @return string
     */
    public static function field_sanitized($value, $cap)
    {
        if (!is_scalar($value)) {
            return '';
        }

        return self::cut(sanitize_text_field((string) $value), $cap);
    }

    /**
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function handle($request)
    {
        // The browser gets a token of its own on its very first request, whatever the
        // answer below turns out to be. This only adds a header, so it never changes
        // the body of the answer, and a visitor whose first answer comes from the
        // cache also leaves the shared counter of its address.
        $this->ensure_token();

        $fields = $this->read_fields($request);
        if ($fields === null) {
            // A field is longer than its cap. Nothing is asked, and nothing is kept.
            return rest_ensure_response(ShiptimizeValidationResult::unavailable()->to_array());
        }

        $address = new ShiptimizeAddress(
            $fields['street'],
            $fields['extra'],
            $fields['postcode'],
            $fields['city'],
            $fields['country'],
            $fields['language']
        );

        if (!$address->is_complete() || $address->get_country() !== 'BE') {
            return rest_ensure_response(ShiptimizeValidationResult::unavailable()->to_array());
        }

        // Read the cache first. An answer that is already here costs no quota, so a
        // cache hit never raises the counter.
        $cache_key = self::CACHE_PREFIX . $address->cache_key();
        $cached    = $this->store()->read_cache($cache_key);
        if (is_array($cached)) {
            return rest_ensure_response($cached);
        }

        // Only a call that would really reach the service is counted, and only such a
        // call is refused when the counter is full.
        if (!$this->allow_one_more_call()) {
            return rest_ensure_response(ShiptimizeValidationResult::unavailable()->to_array());
        }

        $result = $this->validator()->validate($address)->to_array();

        // Keep the answer only when bpost answered. An 'unavailable' answer can come
        // from a short fault, and the plugin must ask again the next time. This also
        // keeps the transient table small, because a fault never writes a row.
        if ($result['status'] !== ShiptimizeValidationResult::STATUS_UNAVAILABLE) {
            $this->store()->write_cache($cache_key, $result, self::CACHE_TIME);
        }

        return rest_ensure_response($result);
    }

    /**
     * Reads every field of the body, cuts it at its cap, and refuses the whole request
     * when a field was longer than its cap.
     *
     * @param WP_REST_Request $request
     * @return array<string,string>|null Null when a field is too long.
     */
    private function read_fields($request)
    {
        $fields = array();

        foreach (self::field_caps() as $name => $cap) {
            $raw = $this->read_text($request, $name);
            $cut = self::cut($raw, $cap);
            if ($cut !== $raw) {
                return null;
            }
            $fields[$name] = $cut;
        }

        return $fields;
    }

    /**
     * Reads 1 field as a text.
     *
     * @param WP_REST_Request $request
     * @param string          $name
     * @return string
     */
    private function read_text($request, $name)
    {
        $value = $request->get_param($name);

        // (string) on an array raises 'Array to string conversion'. A value that is not
        // a plain value becomes an empty text instead.
        if (!is_scalar($value)) {
            return '';
        }

        return sanitize_text_field((string) $value);
    }

    /**
     * @param string $value
     * @return int
     */
    private static function text_length($value)
    {
        if (function_exists('mb_strlen')) {
            return (int) mb_strlen($value, 'UTF-8');
        }
        return strlen($value);
    }

    /**
     * @param string $value
     * @param int    $max
     * @return string
     */
    private static function cut($value, $max)
    {
        $max = (int) $max;

        if (self::text_length($value) <= $max) {
            return $value;
        }

        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $max, 'UTF-8');
        }

        return substr($value, 0, $max);
    }

    /**
     * Count the calls of 1 visitor in 1 hour.
     *
     * Two counters guard the quota of the shop, and both must have room:
     *   - the counter of this caller (its token, or its WooCommerce session), 120;
     *   - the counter of the address of the caller, 600. This one is the backstop.
     *
     * A token that this shop never signed is refused by read_token(), so the only way
     * to get a counter of your own is to ask this shop for one. However many you ask
     * for, they all sit under the 1 counter of your address, so rotating the cookie
     * buys no extra quota.
     *
     * 600 is high on purpose. A whole office, or a shop behind a proxy, shares 1
     * address, and the route may never lock such a shop out over a busy hour. A
     * refusal is still only an 'unavailable' answer, and the checkout goes on.
     *
     * @return bool True when the visitor may call the service.
     */
    private function allow_one_more_call()
    {
        $store = $this->store();

        $caller_key   = self::LIMIT_PREFIX . md5($this->caller_id());
        $caller_count = (int) $store->read_count($caller_key);
        if ($caller_count >= self::LIMIT_COUNT) {
            return false;
        }

        $ip_key   = self::IP_LIMIT_PREFIX . md5($this->get_client_ip());
        $ip_count = (int) $store->read_count($ip_key);
        if ($ip_count >= self::IP_LIMIT_COUNT) {
            return false;
        }

        // Both counters rise together, and only for a call that really reaches bpost.
        $store->write_count($caller_key, $caller_count + 1, self::LIMIT_TIME);
        $store->write_count($ip_key, $ip_count + 1, self::LIMIT_TIME);

        return true;
    }

    /**
     * Who is calling?
     *
     * WooCommerce does not load the cart on a REST call, so WC()->session is null there
     * and every visitor of 1 proxy would share 1 counter. A small signed token in a
     * cookie of the plugin gives each browser its own counter. The address of the
     * caller is the last answer, for a browser that keeps no cookie and for one that
     * sends a token this shop never signed.
     *
     * @return string
     */
    private function caller_id()
    {
        if (function_exists('WC')) {
            $wc = WC();
            if (is_object($wc) && isset($wc->session) && is_object($wc->session)) {
                $customer = (string) $wc->session->get_customer_id();
                if ($customer !== '') {
                    return 'wc_' . $customer;
                }
            }
        }

        $token = $this->read_token();
        if ($token !== '') {
            return 'tk_' . $token;
        }

        // No token of this shop. handle() already asked the browser to keep one, and
        // this call counts on the address of the caller.
        return 'ip_' . md5($this->get_client_ip());
    }

    /**
     * Makes sure the browser holds a token of this shop.
     *
     * @return void
     */
    private function ensure_token()
    {
        if ($this->read_token() !== '') {
            return;
        }

        $this->send_token();
    }

    /**
     * Reads the token of the cookie, and keeps it only when this shop signed it.
     *
     * A made-up cookie is worth nothing: such a caller falls back to the counter of
     * its address, so a visitor cannot hand itself a fresh counter.
     *
     * @return string The random half of a token of this shop, or an empty text.
     */
    private function read_token()
    {
        if (!isset($_COOKIE[self::COOKIE_NAME]) || !is_string($_COOKIE[self::COOKIE_NAME])) {
            return '';
        }

        $raw   = sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE_NAME]));
        $parts = explode(self::TOKEN_SEPARATOR, $raw);
        if (count($parts) !== 2) {
            return '';
        }

        $random    = $parts[0];
        $signature = $parts[1];

        if (!preg_match('/^[a-f0-9]{32}$/', $random)) {
            return '';
        }

        return $this->token_is_signed($random, $signature) ? $random : '';
    }

    /**
     * Signs the random half of a token with the salts of this shop.
     *
     * This method and token_is_signed() are the whole signature, and they are the seam
     * of the test: a unit test replaces them with a plain hash and needs no WordPress
     * for it. The store seam stays free of WordPress as well.
     *
     * @param string $random
     * @return string The signature, or an empty text when this shop cannot sign.
     */
    protected function sign_token($random)
    {
        if (!function_exists('wp_hash')) {
            // Better no token at all than one that anybody could write: every caller
            // then simply counts on the address it calls from.
            return '';
        }

        $hash = (string) wp_hash(self::COOKIE_NAME . '|' . $random, 'auth');

        return substr($hash, 0, self::TOKEN_SIGN_LENGTH);
    }

    /**
     * @param string $random
     * @param string $signature
     * @return bool True when this shop signed this token.
     */
    protected function token_is_signed($random, $signature)
    {
        if (!is_string($signature) || $signature === '') {
            return false;
        }

        $expected = $this->sign_token($random);
        if ($expected === '') {
            return false;
        }

        return hash_equals($expected, $signature);
    }

    /**
     * Sends a new signed token to the browser, once per request.
     *
     * @return void
     */
    private function send_token()
    {
        if ($this->token_sent) {
            return;
        }
        $this->token_sent = true;

        $random = self::new_token();
        if ($random === '') {
            return;
        }

        $signature = $this->sign_token($random);
        if ($signature === '') {
            return;
        }

        $this->write_cookie($random . self::TOKEN_SEPARATOR . $signature);
    }

    /**
     * Puts the token in the cookie of the plugin.
     *
     * This writes a header and nothing else, so the answer of the route stays the
     * same. A unit test replaces this method, and then no header leaves the process.
     *
     * @param string $value
     * @return void
     */
    protected function write_cookie($value)
    {
        if (headers_sent()) {
            return;
        }

        $path   = (defined('COOKIEPATH') && COOKIEPATH !== '') ? COOKIEPATH : '/';
        $domain = defined('COOKIE_DOMAIN') ? (string) COOKIE_DOMAIN : '';
        $secure = function_exists('is_ssl') ? (bool) is_ssl() : false;

        // The token says nothing about the visitor, and the browser never reads it.
        setcookie(self::COOKIE_NAME, $value, time() + self::COOKIE_TIME, $path, $domain, $secure, true);
    }

    /**
     * @return string 32 characters of [a-f0-9], or an empty text.
     */
    private static function new_token()
    {
        if (function_exists('random_bytes')) {
            try {
                return bin2hex(random_bytes(16));
            } catch (Exception $e) {
                // No source of random data on this server. The lines below still answer.
                unset($e);
            }
        }

        if (function_exists('wp_generate_password')) {
            return md5(wp_generate_password(32, false, false));
        }

        return md5(uniqid((string) mt_rand(), true));
    }

    /**
     * @return string
     */
    private function get_client_ip()
    {
        if (isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])) {
            return sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
        }
        return '';
    }

    /**
     * @return ShiptimizeAddressValidatorInterface
     */
    private function validator()
    {
        if ($this->validator === null) {
            $this->validator = new ShiptimizeAddressValidator(new ShiptimizeOptionCredentials());
        }
        return $this->validator;
    }

    /**
     * @return ShiptimizeValidationStoreInterface
     */
    private function store()
    {
        if ($this->store === null) {
            $this->store = new ShiptimizeTransientStore();
        }
        return $this->store;
    }
}
