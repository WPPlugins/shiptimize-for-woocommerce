<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/**
 * Handle the shipping options
 * Add carriers as shipping methods, register them via class_alias() instead of
 * writing PHP files at runtime (which WordPress.org prohibits under Guideline 8).
 *
 * Furthermore, woo replaces the checkout html so to grant people will see the button when it's available
 * for the selected shipping method we must devide this in to 2 parts :
 * 1. declare an html element in the checkout summary table
 * 2. on update order review fragments send the button if available
 */
class ShiptimizeShipping {

    private static $_instance = null;

    const PT_CARRIERS = [
        'DPD PT',
        'CTT',
        'DHL Express',
        'shiptimize PT/ES',
        'UPS PT','MRW',
        'Correos Express PT',
        'Parcel'
    ];

    /**
     * WC()->session key for the map-widget's versioned pickup-selection sidecar
     * (spec §3.5/§5.3): ONE structured array mirroring the Magento 2 sidecar row.
     * WC sessions are per-cart and DB-persisted, so no extra table is needed, and
     * checkout_init()'s legacy-scalar wipe does not touch it.
     */
    const PICKUP_SELECTION_SESSION_KEY = 'shiptimize_pickup_selection';

    /**
     * Google Maps option. The merchant's own browser key switches every Google feature on; the
     * address check also needs the server key. Without that key nothing uses Google.
     * The browser key goes to the checkout page. The server key never leaves the server.
     * Earlier versions stored switches and map design options; they stay stored and are not read.
     */
    const GOOGLE_MAPS_KEY_OPTION        = 'shiptimize_google_maps_key';
    const GOOGLE_MAPS_SERVER_KEY_OPTION = 'shiptimize_google_maps_server_key';
    const GOOGLE_MAPS_FEATURE_KEYS      = array( 'map', 'geocoding', 'suggestions', 'travelTime', 'streetView', 'addressValidation', 'walkingRoute' );
    const GOOGLE_MAPS_MAP_ID_OPTION     = 'shiptimize_google_maps_map_id';

    /**
     * Off for now (QO1-T6): the settings page hides the server key and the Map ID, and a value
     * saved by an earlier build is not read. Set to true to bring both back.
     */
    const GOOGLE_MAPS_EXTRAS_ON = false;

    /** A Google API key has only these characters. A key that does not match is never stored or printed. */
    const GOOGLE_MAPS_KEY_PATTERN = '/^[A-Za-z0-9_-]{10,100}$/';

    /** A Map ID has only these characters. An empty Map ID is allowed and means "no Map ID". */
    const GOOGLE_MAPS_MAP_ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    /** WC()->session key: address checks of this shopper session, keyed by the address hash. */
    const GOOGLE_ADDRESS_CHECKS_SESSION_KEY = 'shiptimize_google_address_checks';

    /** Distinct addresses one shopper session may check with Google. Each check is billed to the merchant. */
    const GOOGLE_ADDRESS_CHECKS_PER_SESSION = 5;

    /** Google address checks per shop per UTC day, over all shoppers. A new session cannot reset it. */
    const GOOGLE_ADDRESS_CHECKS_PER_DAY = 300;

    /**
     * @var bool wbs_active
     */
    private $wbs_active = false;

    /** Did we init shipping ? **/
    private $started = 0;

    private function __construct(){
        $this->actions();
        $this->filters();
    }

    public static function get_instance() {
        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }

        return self::$_instance;
    }

    public function actions() {
        add_action( 'woocommerce_shipping_init', array( $this, 'shiptimize_init_shipping' ) );
        add_action( 'wp_footer', array( $this, 'script_carriers_with_pickup' ) );
        add_action( 'wp_ajax_nopriv_shiptimize_pickup_locations', array( $this, 'ajax_get_pickup_locations' ) );
        add_action( 'wp_ajax_shiptimize_pickup_locations', array( $this, 'ajax_get_pickup_locations' ) );
        add_action( 'wp_ajax_nopriv_shiptimize_selected_carrier', array( $this, 'ajax_get_selected_carrier' ) );
        add_action( 'wp_ajax_shiptimize_selected_carrier', array( $this, 'ajax_get_selected_carrier' ) );

        add_action( 'wp_ajax_nopriv_shiptimize_set_pickup_point', array( $this, 'ajax_set_pickup_point' ) );
        // No WP-Cron any more: the session endpoint pushes (push_map_sessions_if_due) and the signed
        // status callback sends the OOH state. Clear the events an earlier build scheduled.
        if ( wp_next_scheduled( 'shiptimize_metrics_cron' ) ) {
            wp_clear_scheduled_hook( 'shiptimize_metrics_cron' );
        }
        if ( wp_next_scheduled( self::OOH_REPORT_HOOK ) ) {
            wp_clear_scheduled_hook( self::OOH_REPORT_HOOK );
        }
        // Signal A: every change to a Shiptimize method or to the pickup settings asks for an
        // OOH report. The callbacks only record it; the signed status callback sends it.
        add_action( 'woocommerce_shipping_zone_method_added', array( __CLASS__, 'on_zone_method_added' ), 10, 3 );
        add_action( 'woocommerce_shipping_zone_method_deleted', array( __CLASS__, 'on_zone_method_deleted' ), 10, 3 );
        add_action( 'woocommerce_shipping_zone_method_status_toggled', array( __CLASS__, 'on_zone_method_toggled' ), 10, 4 );
        add_action( 'updated_option', array( __CLASS__, 'on_option_changed' ), 10, 1 );
        add_action( 'added_option', array( __CLASS__, 'on_option_changed' ), 10, 1 );
        add_action( 'deleted_option', array( __CLASS__, 'on_option_changed' ), 10, 1 );
        // Map logging switched off: the staged sessions can never be sent, so they go at once.
        add_action( 'update_option_shiptimize_metrics_enabled', array( __CLASS__, 'on_metrics_switched' ), 10, 2 );
        add_action( 'wp_ajax_nopriv_shiptimize_metrics', array( $this, 'ajax_metrics' ) );
        add_action( 'wp_ajax_shiptimize_metrics', array( $this, 'ajax_metrics' ) );
        // Google Maps option: server-side address check with the merchant's server key.
        add_action( 'wp_ajax_nopriv_shiptimize_validate_address', array( $this, 'ajax_validate_address' ) );
        add_action( 'wp_ajax_shiptimize_validate_address', array( $this, 'ajax_validate_address' ) );
        add_action( 'wp_ajax_shiptimize_set_pickup_point', array( $this, 'ajax_set_pickup_point' ) );

        add_action( 'wp_ajax_nopriv_shiptimize_clear_pickup_session_data', array( $this, 'ajax_clear_pickup_session_data' ) );
        add_action( 'wp_ajax_shiptimize_clear_pickup_session_data', array( $this, 'ajax_clear_pickup_session_data' ) );

        // Read-back for the versioned pickup-selection sidecar (map-widget spec §3.5)
        add_action( 'wp_ajax_nopriv_shiptimize_get_pickup_selection', array( $this, 'ajax_get_pickup_selection' ) );
        add_action( 'wp_ajax_shiptimize_get_pickup_selection', array( $this, 'ajax_get_pickup_selection' ) );

        // Get checkout address data independently of theme
        add_action( 'wp_ajax_nopriv_shiptimize_get_checkout_address', array( $this, 'ajax_get_checkout_address' ) );
        add_action( 'wp_ajax_shiptimize_get_checkout_address', array( $this, 'ajax_get_checkout_address' ) );

        /** save wbs instance properties **/
        add_action('wp_ajax_shiptimize_wbs_settings', array( $this, 'ajax_wbs_settings') );
        add_action( 'woocommerce_checkout_update_order_meta' , array( $this, 'shiptimize_order_submited') );
        // Same priority as shiptimize_block_order_submited() below, registered first so it
        // runs first: a mandatory-pickup order must be refused before any pickup meta is written.
        // validate_mandatory_pickup_point() (classic checkout) never fires here — the block
        // checkout does not trigger woocommerce_after_checkout_validation.
        add_action('woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validate_mandatory_pickup_point_block'), 1);
        // Priority 1 on update_order_from_request: fires before payment processing, so pickup row
        // exists in wp_shiptimize before any auto_export triggered by a status-change hook.
        add_action('woocommerce_store_api_checkout_update_order_from_request', array( $this, 'shiptimize_block_order_submited'), 1);
        // Keep the post-payment hook as a fallback for gateways that don't trigger status changes.
        add_action('woocommerce_store_api_checkout_order_processed', array( $this, 'shiptimize_block_order_submited'));

        // declare the pickup point
        add_action( 'woocommerce_checkout_fields', array( $this, 'checkout_fields'),10, 2);

        // display the pickup point in the order details
        add_action( 'woocommerce_admin_order_data_after_shipping_address', array( $this, 'checkout_pickup_field_display_admin_order_meta') );


        // Validate the pickup points
        add_action( 'woocommerce_after_checkout_validation', array( $this, 'checkout_validation'), 10, 2 );

        // Contextual (§5.1) validation of the versioned pickup selection on classic checkout
        add_action( 'woocommerce_checkout_process', array( $this, 'checkout_process_pickup_selection' ) );


        add_action( 'wp', array($this,'checkout_init') );

    }

    function checkout_init()
    {
        global $wp;
        if ($wp->request == 'checkout'){
            WC()->session->__unset('shipping_pickup_id' );
            WC()->session->__unset('shipping_pickup_label' );
            WC()->session->__unset('shiptimize_pickup_extended');
            WC()->session->__unset('shipping_carrier_id' );
        }
    }

    /**
     * Metrics ingest (§telemetry) — receives ONE map-interaction session and stages it locally.
     *
     * PUBLIC ENDPOINT. It accepts writes from an unauthenticated shopper, so it is written as
     * hostile-input handling: nonce checked, body capped before parsing, events capped after,
     * one row per session id, a global ceiling so the table cannot grow without bound, and every
     * value bound through $wpdb->insert rather than concatenated.
     *
     * Always answers 204 with no body. A telemetry endpoint must not become an oracle that tells
     * a caller whether a nonce was valid or whether a session already existed.
     *
     * @return void
     */
    /**
     * Keep only events this widget can emit, in the shape it emits them.
     *
     * The JavaScript recorder is disciplined — it never captures the search text or coordinates
     * — but JavaScript is not the boundary. The token is printed into the checkout page, so any
     * script on that page can post whatever it likes. Without this list, that content is stored
     * in the merchant's database and forwarded onward.
     *
     * @param mixed $raw
     * @return array
     */
    private static function sanitize_metric_events( $raw ) {
        $allowed = array(
            'open', 'close', 'close_clicked', 'points_loaded', 'search', 'geolocate', 'pin_drop',
            'point_click', 'point_deselect', 'point_hover', 'candidate_pick', 'retry', 'sort',
            'filter', 'use_recent', 'remove_recent', 'view_change', 'confirm', 'error',
            'geocode_outcome', 'geolocate_failed', 'origin_drag',
        );
        $allowed = array_merge( $allowed, array_keys( self::$metric_event_fields ) );
        if ( ! is_array( $raw ) ) {
            return array();
        }
        $out = array();
        foreach ( $raw as $ev ) {
            if ( count( $out ) >= 200 ) {
                break;
            }
            if ( ! is_array( $ev ) || ! isset( $ev['e'] ) || ! is_string( $ev['e'] ) || ! in_array( $ev['e'], $allowed, true ) ) {
                continue;
            }
            $clean = array(
                'e' => $ev['e'],
                't' => isset( $ev['t'] ) ? max( 0, (int) $ev['t'] ) : 0,
            );
            // A pickup point id is a bounded opaque token. An address or an email fails this.
            if ( isset( $ev['p'] ) && is_string( $ev['p'] ) && preg_match( '/^[A-Za-z0-9._:-]{1,64}$/', $ev['p'] ) ) {
                $clean['p'] = $ev['p'];
            }
            if ( isset( $ev['v'] ) && is_string( $ev['v'] ) && preg_match( '/^[a-z_]{1,20}$/', $ev['v'] ) ) {
                $clean['v'] = $ev['v'];
            }
            if ( isset( $ev['n'] ) && is_numeric( $ev['n'] ) ) {
                $clean['n'] = (int) $ev['n'];
            }
            // geocode_outcome: p is the provider, v is "<strategy>_<status>", n is milliseconds.
            // A field outside that shape is dropped; the event itself is kept.
            if ( 'geocode_outcome' === $clean['e'] ) {
                if ( isset( $clean['p'] ) && ! in_array( $clean['p'], array( 'google', 'nominatim', 'provider' ), true ) ) {
                    unset( $clean['p'] );
                }
                if ( isset( $clean['v'] ) && ! preg_match( '/^(full|street|postcode|city|search)_(ok|empty|error|aborted)$/', $clean['v'] ) ) {
                    unset( $clean['v'] );
                }
                if ( isset( $clean['n'] ) ) {
                    $clean['n'] = max( 0, $clean['n'] );
                }
            }
            if ( isset( self::$metric_event_fields[ $clean['e'] ] ) ) {
                $clean = self::apply_metric_event_fields( $clean, self::$metric_event_fields[ $clean['e'] ] );
            }
            $out[] = $clean;
        }
        return $out;
    }

    /**
     * Field rules for every accepted event (map logging spec §1).
     *
     * Each event keeps only the fields the spec gives it. `true` keeps the field under the
     * general rule (p: a point-id token; v: [a-z_]; n: an integer), 'nonneg' clamps n at 0, and
     * a list keeps only a value in that list. Any other field is dropped; the event is kept.
     * Why a list for v and p where the spec names the values: the general token rules still
     * pass a postcode ("1012AB"), a coordinate ("52.37:4.89") or a street name, and no event may
     * carry any of them. The older events follow what the widget records (map-widget
     * src/core/metrics.js RECORDERS and src/index.js): p only on point events, v only from the
     * widget's own closed lists, and no field on search, geolocate, pin_drop or origin_drag.
     *
     * @var array
     */
    private static $metric_event_fields = array(
        'open'             => array(),
        'close'            => array(),
        'close_clicked'    => array(),
        'confirm'          => array( 'p' => true ),
        'search'           => array(),
        'geolocate'        => array(),
        'geolocate_failed' => array( 'v' => array( 'unsupported', 'denied', 'timeout', 'unavailable' ) ),
        'pin_drop'         => array(),
        'point_click'      => array( 'p' => true ),
        'point_hover'      => array( 'p' => true ),
        'point_deselect'   => array(),
        'candidate_pick'   => array(),
        'retry'            => array(),
        'sort'             => array( 'v' => array( 'distance', 'name' ) ),
        'filter'           => array(),
        'use_recent'       => array(),
        'remove_recent'    => array(),
        'view_change'      => array( 'v' => array( 'list', 'map' ) ),
        'points_loaded'    => array( 'n' => 'nonneg' ),
        'origin_drag'      => array(),
        'error'            => array(),
        // p and v already checked against their closed sets in sanitize_metric_events().
        'geocode_outcome'  => array( 'p' => true, 'v' => true, 'n' => 'nonneg' ),
        'marker_click'     => array( 'p' => true ),
        'look_change'      => array( 'v' => 'look' ),
        'streetview_open'  => array( 'p' => true ),
        'streetview_close' => array( 'p' => true ),
        'streetview_none'  => array( 'p' => true ),
        'streetview_fail'  => array( 'p' => true ),
        'directions_click' => array( 'p' => true ),
        'route_shown'      => array( 'p' => true, 'n' => 'nonneg' ),
        'route_failed'     => array( 'p' => true ),
        'travel_shown'     => array( 'p' => true, 'n' => 'nonneg' ),
        'travel_failed'    => array( 'p' => true ),
        'suggest_shown'    => array( 'n' => 'nonneg' ),
        'suggest_pick'     => array(),
        'address_check'    => array( 'v' => array( 'ok', 'corrected', 'failed', 'error', 'skipped' ), 'n' => 'nonneg' ),
        'feature_off'      => array(
            'p' => array( 'auth', 'denied', 'quota', 'error' ),
            'v' => array( 'map', 'geocoding', 'suggestions', 'travel_time', 'street_view', 'address_check', 'walking_route' ),
        ),
        'map_engine'       => array( 'v' => array( 'google', 'google_mapid', 'osm' ) ),
    );

    /**
     * Keep only the fields that $rules allows, in the shape it allows.
     *
     * @param array $ev    an event that already passed the general token rules
     * @param array $rules one entry of $metric_event_fields
     * @return array
     */
    private static function apply_metric_event_fields( $ev, $rules ) {
        foreach ( array( 'p', 'v', 'n' ) as $field ) {
            if ( ! isset( $ev[ $field ] ) ) {
                continue;
            }
            $rule = isset( $rules[ $field ] ) ? $rules[ $field ] : false;
            if ( false === $rule ) {
                unset( $ev[ $field ] );
            } elseif ( is_array( $rule ) && ! in_array( $ev[ $field ], $rule, true ) ) {
                unset( $ev[ $field ] );
            } elseif ( 'look' === $rule && ! preg_match( '/^(roadmap|terrain|satellite|hybrid)_(standard|clean|silver|retro|night)$/', $ev[ $field ] ) ) {
                unset( $ev[ $field ] );
            } elseif ( 'nonneg' === $rule ) {
                $ev[ $field ] = max( 0, (int) $ev[ $field ] );
            }
        }
        return $ev;
    }

    /**
     * Build the stored context from a key whitelist, bounded by construction.
     *
     * @param mixed $raw
     * @return array
     */
    private static function sanitize_metric_context( $raw ) {
        $out = array();
        if ( ! is_array( $raw ) ) {
            return $out;
        }
        foreach ( array( 'platform', 'pluginVersion', 'carrierId', 'country', 'viewport' ) as $k ) {
            if ( ! isset( $raw[ $k ] ) || ! is_scalar( $raw[ $k ] ) ) {
                continue;
            }
            $out[ $k ] = ( 'carrierId' === $k )
                ? (int) $raw[ $k ]
                : substr( preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $raw[ $k ] ), 0, 32 );
        }
        // Country is "XX" on the wire (spec §2). Anything else is left out, not guessed.
        if ( isset( $out['country'] ) ) {
            $out['country'] = strtoupper( $out['country'] );
            if ( ! preg_match( '/^[A-Z]{2}$/', $out['country'] ) ) {
                unset( $out['country'] );
            }
        }
        return $out;
    }

    /**
     * OOH activation reporting (§telemetry, Signal A) for WooCommerce.
     *
     * The triggers are the WooCommerce zone-method actions (added, deleted, status toggled) and
     * the option actions for the pickup settings; see actions() and queue_ooh_report(). They
     * only record the report as owed; send_pending_ooh_state() sends it from the status callback.
     *
     * It also honours `shiptimize_pickupdisable`: with pickup globally off the merchant is NOT
     * OOH-active, whatever methods exist. Reporting otherwise would overstate adoption.
     *
     * Fire-and-forget — an admin pressing Save must never wait for, or fail because of, our API.
     *
     * @param string $trigger method_created | method_enabled | method_disabled | method_removed
     * @return void
     */
    /**
     * The stable identity of THIS installation (§telemetry).
     *
     * The request signature already tells us which ACCOUNT sent a batch. It cannot tell us which
     * INSTALL — one set of keys legitimately runs on production and on a staging copy. Each
     * install therefore mints a random id once and sends it with every batch. Not a secret, and
     * it identifies no person; it is a join key for our own data.
     *
     * Bound to the site url it was minted for, so a database restored onto a different domain
     * mints a new id rather than reporting as the production shop.
     *
     * @return string
     */
    public static function install_id() {
        $url     = home_url();
        $stored  = (string) get_option( 'shiptimize_install_id', '' );
        $bound   = (string) get_option( 'shiptimize_install_id_url', '' );

        if ( '' === $stored || $bound !== $url ) {
            $stored = bin2hex( random_bytes( 8 ) );
            update_option( 'shiptimize_install_id', $stored );
            update_option( 'shiptimize_install_id_url', $url );
        }

        return $stored;
    }

    /**
     * The envelope every forwarded batch carries. Describes the software, not a shopper.
     *
     * @return array
     */
    public static function install_envelope() {
        return array(
            'InstallId'       => self::install_id(),
            'ShopUrl'         => home_url(),
            'PluginVersion'   => WooShiptimize::$version,
            'PlatformVersion' => function_exists( 'WC' ) ? WC()->version : '',
        );
    }

    /** A push is due this many seconds after the last one. */
    const METRICS_PUSH_INTERVAL = 86400;

    /** Sessions per push, and the backlog that makes a push due early. API v3 takes at most 500 (map logging spec §2). */
    const METRICS_FULL_BATCH = 500;

    /** Never two pushes within this many seconds, also not for a full batch. */
    const METRICS_MIN_GAP = 3600;

    /** The retention sweep runs at most once in this many seconds. */
    const METRICS_PRUNE_INTERVAL = 3600;

    /** Unix time of the last push. Autoload off; read and claimed with direct SQL, never get_option(). */
    const METRICS_PUSHED_AT_OPTION = 'shiptimize_metrics_pushed_at';

    /** Unix time of the last retention sweep. Autoload off; read and claimed as the push time is. */
    const METRICS_PRUNED_AT_OPTION = 'shiptimize_metrics_pruned_at';

    /** The WP-Cron event that earlier builds scheduled for the OOH state; actions() clears it. */
    const OOH_REPORT_HOOK = 'shiptimize_ooh_report';

    /** The trigger of the next OOH report, kept until the status callback sends it. */
    const OOH_TRIGGER_OPTION = 'shiptimize_ooh_trigger';

    /** Unix time of the last OOH send attempt. Autoload off; read and claimed as the push time is. */
    const OOH_TRIED_AT_OPTION = 'shiptimize_ooh_tried_at';

    /** At most one OOH send attempt in this many seconds, so a callback does not wait for a failing API every time. */
    const OOH_MIN_GAP = 3600;

    /** The method id of a generated Shiptimize method starts with this; see get_shipping_method_id(). */
    const OOH_METHOD_PREFIX = 'shipping_shiptimize_';

    /**
     * Push staged map-interaction sessions (§telemetry, Signal B) when a push is due. Called from
     * ajax_metrics() after a session was stored; there is no cron.
     *
     * Due 24 hours after the last push, or earlier when 500 sessions wait and at least one hour
     * passed. One request of at most 500 sessions, oldest first, never a second one. The request
     * that sends first claims the push time with one conditional write, so two parallel sessions
     * never both send. A failed request leaves the rows unsent for a later push; no retry now.
     *
     * The sender is the API client (WooShiptimize::get_api()), not the global $shiptimize: that
     * global is the plugin object and has no post_* senders, so looking there sent nothing.
     *
     * @return void
     */
    public static function push_map_sessions_if_due() {
        global $wpdb;
        $table = $wpdb->prefix . 'shiptimize_map_session';

        // With WP_DEBUG on, $wpdb echoes a failing query into the response.
        $prev_suppress = $wpdb->suppress_errors( true );
        try {
            $raw     = self::read_time_option( self::METRICS_PUSHED_AT_OPTION );
            $now     = time();
            $elapsed = $now - (int) $raw; // no row: 0, so a new install is due on its first session

            // A negative value (the clock stepped back, or a bad value) is due: it must not stall.
            if ( $elapsed >= 0 ) {
                if ( $elapsed < self::METRICS_MIN_GAP ) {
                    return;
                }
                if ( $elapsed < self::METRICS_PUSH_INTERVAL ) {
                    // Never in the last hour before the daily push. That is also the hour after a
                    // refused push (the rewind below), so a failing API never gets a request per session.
                    if ( $elapsed >= self::METRICS_PUSH_INTERVAL - self::METRICS_MIN_GAP ) {
                        return;
                    }
                    $full = $wpdb->get_var( "SELECT `session_id` FROM `$table` WHERE `sent_at` IS NULL ORDER BY `created_at` ASC LIMIT 1 OFFSET " . (int) ( self::METRICS_FULL_BATCH - 1 ) ); // phpcs:ignore WordPress.DB
                    if ( null === $full ) {
                        if ( $wpdb->last_error ) {
                            WooShiptimize::log( 'push_map_sessions_if_due: backlog check failed: ' . $wpdb->last_error );
                        }
                        return;
                    }
                }
            }

            // Claim before the send, so a slow or failed send never lets a second request send.
            if ( ! self::claim_time_option( self::METRICS_PUSHED_AT_OPTION, $raw, $now ) ) {
                return;
            }

            $rows = $wpdb->get_results( "SELECT * FROM `$table` WHERE `sent_at` IS NULL ORDER BY `created_at` ASC LIMIT " . (int) self::METRICS_FULL_BATCH, ARRAY_A ); // phpcs:ignore WordPress.DB
            if ( ! $rows ) {
                if ( $wpdb->last_error ) {
                    WooShiptimize::log( 'push_map_sessions_if_due: read failed: ' . $wpdb->last_error );
                }
                return;
            }
            $api = self::metrics_api();
            if ( ! $api ) {
                WooShiptimize::log( 'push_map_sessions_if_due: no API client (credentials missing); sessions stay staged' );
                return;
            }

            $batch = array();
            $ids   = array();
            foreach ( $rows as $r ) {
                $ids[]   = $r['session_id'];
                $batch[] = self::wire_session( $r );
            }

            if ( ! $api->post_map_sessions( $batch, self::install_envelope() ) ) {
                // A failed batch stays unsent and goes in a later push, until the retention sweep removes it.
                WooShiptimize::log( 'push_map_sessions_if_due: API v3 did not accept ' . count( $batch ) . ' sessions; they stay staged' );
                // Retry after MIN_GAP, not after a full interval: move the push time back, but only
                // while it still holds this request's claim.
                self::claim_time_option( self::METRICS_PUSHED_AT_OPTION, (string) $now, $now - self::METRICS_PUSH_INTERVAL + self::METRICS_MIN_GAP );
                return;
            }
            $place = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
            $wpdb->query( $wpdb->prepare( "UPDATE `$table` SET `sent_at` = UTC_TIMESTAMP() WHERE `session_id` IN ($place)", $ids ) ); // phpcs:ignore WordPress.DB
        } catch ( Exception $e ) {
            WooShiptimize::log( 'push_map_sessions_if_due failed: ' . $e->getMessage() );
        } catch ( Throwable $e ) {
            WooShiptimize::log( 'push_map_sessions_if_due failed: ' . $e->getMessage() );
        } finally {
            $wpdb->suppress_errors( $prev_suppress );
        }
    }

    /**
     * The retention sweep, at most once an hour. Called from ajax_metrics() and from the signed
     * status callback, so a shop with logging off or with no shoppers still expires its rows.
     * Runs whether logging is on or off.
     *
     * @return void
     */
    public static function prune_map_sessions() {
        global $wpdb;
        $table = $wpdb->prefix . 'shiptimize_map_session';

        $prev_suppress = $wpdb->suppress_errors( true );
        try {
            $raw     = self::read_time_option( self::METRICS_PRUNED_AT_OPTION );
            $now     = time();
            $elapsed = $now - (int) $raw;
            if ( $elapsed >= 0 && $elapsed < self::METRICS_PRUNE_INTERVAL ) {
                return;
            }
            if ( ! self::claim_time_option( self::METRICS_PRUNED_AT_OPTION, $raw, $now ) ) {
                return;
            }

            // The second sweep is the important one: rows expire whether or not they were ever
            // forwarded, so an offline shop cannot hold behavioural data about its shoppers indefinitely.
            $wpdb->query( "DELETE FROM `$table` WHERE `sent_at` IS NOT NULL AND `sent_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)" ); // phpcs:ignore WordPress.DB
            $days = (int) get_option( 'shiptimize_metrics_retention_days', 10 );
            if ( $days <= 0 ) {
                $days = 10;
            }
            $wpdb->query( $wpdb->prepare( "DELETE FROM `$table` WHERE `created_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)", $days ) ); // phpcs:ignore WordPress.DB
        } catch ( Exception $e ) {
            WooShiptimize::log( 'prune_map_sessions failed: ' . $e->getMessage() );
        } catch ( Throwable $e ) {
            WooShiptimize::log( 'prune_map_sessions failed: ' . $e->getMessage() );
        } finally {
            $wpdb->suppress_errors( $prev_suppress );
        }
    }

    /**
     * update_option_shiptimize_metrics_enabled: when map logging changes to off, delete every
     * staged session. They can never be sent: the push runs only from the session endpoint,
     * which stores and sends nothing while logging is off. Other saves change nothing.
     *
     * @param mixed $old_value
     * @param mixed $value
     * @return void
     */
    public static function on_metrics_switched( $old_value, $value ) {
        if ( 'yes' !== $old_value || 'yes' === $value ) {
            return;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'shiptimize_map_session';

        $prev_suppress = $wpdb->suppress_errors( true );
        try {
            if ( false === $wpdb->query( "DELETE FROM `$table`" ) ) { // phpcs:ignore WordPress.DB
                WooShiptimize::log( 'on_metrics_switched: delete of staged sessions failed: ' . $wpdb->last_error );
            }
        } catch ( Exception $e ) {
            WooShiptimize::log( 'on_metrics_switched failed: ' . $e->getMessage() );
        } catch ( Throwable $e ) {
            WooShiptimize::log( 'on_metrics_switched failed: ' . $e->getMessage() );
        } finally {
            $wpdb->suppress_errors( $prev_suppress );
        }
    }

    /**
     * The raw value of a time option, read with direct SQL: never through get_option() and the
     * object cache, which can hold a value another request already replaced.
     *
     * @param string $option
     * @return string|null null when the row does not exist
     */
    private static function read_time_option( $option ) {
        global $wpdb;
        return $wpdb->get_var( $wpdb->prepare( "SELECT `option_value` FROM `{$wpdb->options}` WHERE `option_name` = %s LIMIT 1", $option ) ); // phpcs:ignore WordPress.DB
    }

    /**
     * Claim a time option: write $now only when it still holds $raw. `option_name` is UNIQUE, so
     * a missing row is claimed with INSERT IGNORE; of two parallel requests only one changes the row.
     *
     * @param string      $option
     * @param string|null $raw the value read by read_time_option()
     * @param int         $now
     * @return bool true when this request claimed it
     */
    private static function claim_time_option( $option, $raw, $now ) {
        global $wpdb;
        if ( null === $raw ) {
            $changed = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, %s, 'no')", $option, (string) $now ) ); // phpcs:ignore WordPress.DB
        } else {
            $changed = $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s", (string) $now, $option, $raw ) ); // phpcs:ignore WordPress.DB
        }
        if ( false === $changed ) {
            WooShiptimize::log( 'claim_time_option ' . $option . ' failed: ' . $wpdb->last_error );
            return false;
        }
        if ( (int) $changed < 1 ) {
            return false; // another request claimed it
        }
        wp_cache_delete( $option, 'options' );
        return true;
    }

    /**
     * One staged row in the wire shape of map logging spec §2.
     *
     * @param array $r a row of the staging table
     * @return array
     */
    private static function wire_session( $r ) {
        $context = json_decode( (string) $r['context'], true );
        $events  = json_decode( (string) $r['events'], true );

        return array(
            'Session'       => (string) $r['session_id'],
            'StartedAt'     => (string) $r['started_at'],
            'DurationMs'    => (int) $r['duration_ms'],
            'Outcome'       => (string) $r['outcome'],
            'CarrierId'     => (int) $r['carrier_id'],
            'Country'       => (string) $r['country'],
            'Viewport'      => (string) $r['viewport'],
            // An empty PHP array encodes as [], and the wire wants an object.
            'Context'       => (object) ( is_array( $context ) ? $context : array() ),
            'Events'        => is_array( $events ) ? array_values( $events ) : array(),
            'SchemaVersion' => (int) $r['schema_version'],
        );
    }

    /**
     * The API v3 client for the two telemetry senders, or null when the shop has no credentials.
     * An expired token is refreshed once first, as get_pickup_locations() does on a 401.
     *
     * @return ShiptimizeApiV3|null
     */
    private static function metrics_api() {
        if ( ! class_exists( 'WooShiptimize' ) || ! method_exists( 'WooShiptimize', 'get_api' ) ) {
            return null;
        }
        if ( '' === (string) get_option( 'shiptimize_public_key', '' ) ) {
            return null;
        }
        $api = WooShiptimize::get_api();
        if ( ! $api || ! method_exists( $api, 'post_map_sessions' ) ) {
            return null;
        }
        if ( method_exists( $api, 'is_token_valid' ) && ! $api->is_token_valid() && method_exists( 'WooShiptimize', 'refresh_token' ) ) {
            WooShiptimize::refresh_token();
        }
        return $api;
    }

    /**
     * Ask for an OOH report (Signal A) after a change. Runs inside the admin request, so it only
     * records the trigger: no API call, nothing to wait for. The next signed status callback
     * sends it through send_pending_ooh_state().
     *
     * A specific trigger (method_created and so on) is kept over config_changed, because one save
     * often fires both.
     *
     * @param string $trigger method_created | method_enabled | method_disabled | method_removed | config_changed
     * @return void
     */
    public static function queue_ooh_report( $trigger ) {
        try {
            $queued = (string) get_option( self::OOH_TRIGGER_OPTION, '' );
            if ( '' === $queued || ( 'config_changed' === $queued && 'config_changed' !== $trigger ) ) {
                update_option( self::OOH_TRIGGER_OPTION, (string) $trigger, false );
            }
        } catch ( Exception $e ) {
            WooShiptimize::log( 'queue_ooh_report failed: ' . $e->getMessage() );
        } catch ( Throwable $e ) {
            WooShiptimize::log( 'queue_ooh_report failed: ' . $e->getMessage() );
        }
    }

    /**
     * @param string $method_id a WooCommerce shipping method type id
     * @return bool true for a generated Shiptimize method (flat rate, _free or _weight)
     */
    private static function is_ooh_method_id( $method_id ) {
        return is_string( $method_id )
            && (bool) preg_match( '/^' . preg_quote( self::OOH_METHOD_PREFIX, '/' ) . '\d+(_free|_weight)?$/', $method_id );
    }

    /** woocommerce_shipping_zone_method_added */
    public static function on_zone_method_added( $instance_id, $type = '', $zone_id = 0 ) {
        if ( self::is_ooh_method_id( $type ) ) {
            self::queue_ooh_report( 'method_created' );
        }
    }

    /** woocommerce_shipping_zone_method_deleted. An id we cannot read still asks for a report; the state decides. */
    public static function on_zone_method_deleted( $instance_id, $method_id = '', $zone_id = 0 ) {
        if ( ! is_string( $method_id ) || '' === $method_id || self::is_ooh_method_id( $method_id ) ) {
            self::queue_ooh_report( 'method_removed' );
        }
    }

    /** woocommerce_shipping_zone_method_status_toggled */
    public static function on_zone_method_toggled( $instance_id, $method_id = '', $zone_id = 0, $is_enabled = 0 ) {
        if ( self::is_ooh_method_id( $method_id ) ) {
            self::queue_ooh_report( $is_enabled ? 'method_enabled' : 'method_disabled' );
        }
    }

    /**
     * updated_option, added_option, deleted_option: the settings that change the OOH state.
     * The global pickup switch, the carrier list, and the pickup behaviour of one method
     * instance (flat rate and free: WooCommerce instance settings; weight based: the WBS option).
     *
     * @param string $option
     * @return void
     */
    public static function on_option_changed( $option ) {
        if ( ! is_string( $option ) ) {
            return;
        }
        $prefix = preg_quote( self::OOH_METHOD_PREFIX, '/' );
        if ( 'shiptimize_pickupdisable' === $option || 'shiptimize_carriers' === $option
            || preg_match( '/^woocommerce_' . $prefix . '\d+(_free)?_\d+_settings$/', $option )
            || preg_match( '/^wbs_\d+_shiptimize$/', $option ) ) {
            self::queue_ooh_report( 'config_changed' );
        }
    }

    /**
     * Send the OOH state when one is owed. Called only from the signed status callback
     * (WooShiptimize::rest_update_permission_callback), whether logging is on or off.
     * A trigger recorded by queue_ooh_report() goes with that trigger; a failed earlier send
     * goes as 'retry'; an install that has never reported sends its state once.
     *
     * At most one attempt an hour: the attempt time is claimed before the send, so while API v3
     * is down a callback does not wait for it every time. A skipped state stays owed.
     *
     * @return void
     */
    public static function send_pending_ooh_state() {
        global $wpdb;
        // With WP_DEBUG on, $wpdb echoes a failing query into the callback's JSON response.
        $prev_suppress = $wpdb->suppress_errors( true );
        try {
            $trigger = (string) get_option( self::OOH_TRIGGER_OPTION, '' );
            if ( '' === $trigger ) {
                if ( '1' === (string) get_option( 'shiptimize_ooh_pending', '0' ) ) {
                    $trigger = 'retry';
                } elseif ( '' === (string) get_option( 'shiptimize_ooh_state_hash', '' ) ) {
                    // An install that has never reported (a new install, or an upgrade from a version
                    // without Signal A) sends its current state once, so the history has a start.
                    $trigger = 'config_changed';
                } else {
                    return; // nothing owed
                }
            }

            $raw     = self::read_time_option( self::OOH_TRIED_AT_OPTION );
            $now     = time();
            $elapsed = $now - (int) $raw;
            // A negative value (the clock stepped back, or a bad value) is due: it must not stall.
            if ( $elapsed >= 0 && $elapsed < self::OOH_MIN_GAP ) {
                return;
            }
            if ( ! self::claim_time_option( self::OOH_TRIED_AT_OPTION, $raw, $now ) ) {
                return;
            }
            // report_ooh_state() deletes a queued trigger once the report is built.
            self::report_ooh_state( $trigger );
        } catch ( Exception $e ) {
            WooShiptimize::log( 'send_pending_ooh_state failed: ' . $e->getMessage() );
        } catch ( Throwable $e ) {
            WooShiptimize::log( 'send_pending_ooh_state failed: ' . $e->getMessage() );
        } finally {
            $wpdb->suppress_errors( $prev_suppress );
        }
    }

    /** API v3 accepts at most this many methods in one OOH report (apiv3 oohactivation.pm $MAX_METHODS). */
    const OOH_MAX_METHODS = 100;

    /**
     * Every Shiptimize pickup method, as identifiers only: each zone method instance of a
     * pickup-capable carrier, zone 0 (locations not covered by a zone) included, as PrestaShop and
     * Magento list theirs. Enabled is true when the instance is enabled, its pickup behaviour is
     * not "Disabled" (2), and pickup is not switched off globally. A removed instance is not listed.
     * Read from the WooCommerce shipping-zone data store, so the generated class files do not have
     * to be loaded.
     *
     * @return array
     * @throws Exception when WooCommerce is not loaded: an empty list would report "not active".
     */
    private static function current_ooh_methods() {
        $out        = array();
        $pickup_off = (bool) get_option( 'shiptimize_pickupdisable' );

        $carriers = get_option( 'shiptimize_carriers' );
        $carriers = is_string( $carriers ) ? json_decode( $carriers ) : $carriers;
        $pickup   = array();
        if ( is_array( $carriers ) ) {
            foreach ( $carriers as $c ) {
                if ( ! is_object( $c ) || ! isset( $c->Id ) ) {
                    continue;
                }
                if ( ! empty( $c->HasPickup ) || self::is_carrier_pickup_able( $c ) ) {
                    $pickup[ (int) $c->Id ] = isset( $c->Name ) ? (string) $c->Name : '';
                }
            }
        }
        if ( ! $pickup ) {
            return $out;
        }

        if ( ! class_exists( 'WC_Data_Store' ) ) {
            throw new Exception( 'WC_Data_Store is not loaded' );
        }
        $store    = WC_Data_Store::load( 'shipping-zone' );
        $zone_ids = array( 0 );
        foreach ( (array) $store->get_zones() as $zone ) {
            $zone_ids[] = (int) $zone->zone_id;
        }

        $pattern = '/^' . preg_quote( self::OOH_METHOD_PREFIX, '/' ) . '(\d+)(_free|_weight)?$/';
        foreach ( $zone_ids as $zone_id ) {
            foreach ( (array) $store->get_methods( $zone_id, false ) as $m ) {
                $matches = array();
                if ( ! preg_match( $pattern, (string) $m->method_id, $matches ) ) {
                    continue;
                }
                $carrier_id = (int) $matches[1];
                if ( ! isset( $pickup[ $carrier_id ] ) ) {
                    continue;
                }
                $instance_id = (int) $m->instance_id;
                $enabled     = ! $pickup_off
                    && 1 === (int) $m->is_enabled
                    && WooShiptimizeOrder::$PICKUP_BEHAVIOUR_IMPOSSIBLE !== self::instance_pickup_behaviour( (string) $m->method_id, $instance_id );
                $out[] = array(
                    'CarrierId' => $carrier_id,
                    'MethodId'  => $m->method_id . ':' . $instance_id,
                    'Network'   => $pickup[ $carrier_id ],
                    'Enabled'   => $enabled,
                );
            }
        }

        usort( $out, array( __CLASS__, 'compare_ooh_methods' ) );
        if ( count( $out ) > self::OOH_MAX_METHODS ) {
            // Enabled methods sort first, so Activated stays right when the tail is cut.
            WooShiptimize::log( 'current_ooh_methods: ' . count( $out ) . ' pickup methods, only the first ' . self::OOH_MAX_METHODS . ' are reported' );
            $out = array_slice( $out, 0, self::OOH_MAX_METHODS );
        }
        return $out;
    }

    /** A stable order, enabled methods first, so the same configuration always gives the same state. */
    private static function compare_ooh_methods( $a, $b ) {
        if ( $a['Enabled'] !== $b['Enabled'] ) {
            return $a['Enabled'] ? -1 : 1;
        }
        return strcmp( $a['MethodId'], $b['MethodId'] );
    }

    /**
     * The pickup behaviour of one method instance: 0 optional, 1 mandatory, 2 disabled.
     * Read without get_settings_from_shipping_method_id(), which writes WBS defaults.
     *
     * @param string $method_id
     * @param int    $instance_id
     * @return int
     */
    private static function instance_pickup_behaviour( $method_id, $instance_id ) {
        $settings = ( false !== strpos( $method_id, '_weight' ) )
            ? get_option( 'wbs_' . $instance_id . '_shiptimize' )
            : get_option( 'woocommerce_' . $method_id . '_' . $instance_id . '_settings' );

        if ( is_array( $settings ) && isset( $settings['pickupbehaviour'] ) && '' !== $settings['pickupbehaviour'] ) {
            return (int) $settings['pickupbehaviour'];
        }
        return WooShiptimizeOrder::$PICKUP_BEHAVIOUR_OPTIONAL;
    }

    /**
     * Send the current OOH state (Signal A) when it differs from the last state recorded, or when
     * an earlier send is still owed. Every change is sent — a second method while the shop is
     * already active too — because API v3 keeps the history of every change (spec §3).
     *
     * Runs from the signed status callback only (send_pending_ooh_state), never in an admin save.
     *
     * @param string $trigger method_created | method_enabled | method_disabled | method_removed | config_changed | retry
     * @return void
     */
    public static function report_ooh_state( $trigger = 'config_changed' ) {
        try {
            $methods   = self::current_ooh_methods();
            $activated = false;
            foreach ( $methods as $m ) {
                $activated = $activated || $m['Enabled'];
            }
            $status    = get_option( 'shiptimize_pickupdisable' ) ? 'disabled' : ( $activated ? 'ok' : 'disabled' );
            $hash      = md5( (string) wp_json_encode( array( $activated, $methods, $status ) ) );

            update_option( 'shiptimize_ooh_activated', $activated ? '1' : '0' );
            update_option( 'shiptimize_ooh_methods', wp_json_encode( $methods ) );

            $pending = ( '1' === (string) get_option( 'shiptimize_ooh_pending', '0' ) );
            if ( ! $pending && $hash === (string) get_option( 'shiptimize_ooh_state_hash', '' ) ) {
                delete_option( self::OOH_TRIGGER_OPTION );
                return; // nothing changed and nothing owed
            }
            update_option( 'shiptimize_ooh_state_hash', $hash );
            update_option( 'shiptimize_ooh_pending', '1' );
            // Only now: an exception before this line keeps the queued trigger, so the report stays owed.
            delete_option( self::OOH_TRIGGER_OPTION );

            $payload = array(
                'Activated'       => $activated,
                'Source'          => 'open-source-plugin',
                'Trigger'         => (string) $trigger,
                'Methods'         => $methods,
                'ConfigStatus'    => $status,
                'PluginVersion'   => WooShiptimize::$version,
                'PlatformVersion' => function_exists( 'WC' ) ? WC()->version : '',
                'ShopUrl'         => home_url(),
                'InstallId'       => self::install_id(),
                'ObservedAt'      => gmdate( 'c' ),
            );

            $api = self::metrics_api();
            if ( $api && method_exists( $api, 'post_ooh_activation' ) && $api->post_ooh_activation( $payload ) ) {
                update_option( 'shiptimize_ooh_pending', '0' );
            } else {
                WooShiptimize::log( 'report_ooh_state: not sent (' . $trigger . '); a status callback after one hour retries' );
            }
        } catch ( Exception $e ) {
            WooShiptimize::log( 'report_ooh_state failed: ' . $e->getMessage() );
        } catch ( Throwable $e ) {
            WooShiptimize::log( 'report_ooh_state failed: ' . $e->getMessage() );
        }
    }

    /** Metrics posts accepted per client IP per minute. A shopper sends one per map session. */
    const METRICS_POSTS_PER_MINUTE = 30;

    /**
     * Per-IP rate limit for the public metrics endpoint (security review H1). The token is on
     * every checkout page, so without a limit one client can fill the staging table and, through
     * the forwarder, the central database.
     *
     * The counter is a transient keyed by a hash of the IP and the minute (the raw IP is never
     * stored), salted with this install's id. REMOTE_ADDR only: a forwarded-for header is set by the caller.
     * Shoppers behind one proxy share its budget; at one post per map session, 30 a minute is
     * far above a real checkout rate.
     *
     * @return bool true when this request is over the limit
     */
    private static function metrics_rate_limited() {
        $ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- hashed, never stored or printed
        // A fixed one-minute window: the minute is part of the key. Re-setting one key would
        // push its expiry forward on every post, so a steady slow client would reach the limit.
        $key = 'shiptimize_mrl_' . substr( md5( self::install_id() . '|' . $ip . '|' . (int) floor( current_time( 'timestamp', true ) / 60 ) ), 0, 24 );

        $count = (int) get_transient( $key );
        if ( $count >= self::METRICS_POSTS_PER_MINUTE ) {
            return true;
        }
        set_transient( $key, $count + 1, 60 );
        return false;
    }

    public function ajax_metrics() {
        status_header( 204 );

        try {
            if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
                wp_die( '', '', array( 'response' => 204 ) ); // a write must not be reachable by GET
            }

            if ( 'yes' !== get_option( 'shiptimize_metrics_enabled', 'no' ) ) {
                wp_die( '', '', array( 'response' => 204 ) ); // server side; the browser is not trusted
            }

            if ( self::metrics_rate_limited() ) {
                wp_die( '', '', array( 'response' => 204 ) ); // same silent answer: no oracle
            }

            $raw = file_get_contents( 'php://input' );
            // 16 KB, as Magento: at 8 KB a long session (up to 200 events) was dropped whole.
            if ( ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 16384 ) {
                wp_die( '', '', array( 'response' => 204 ) );
            }

            $data = json_decode( $raw, true );
            if ( ! is_array( $data ) ) {
                wp_die( '', '', array( 'response' => 204 ) );
            }

            // Not sanitize_key(): it lowercases and strips, so a future token-format change
            // would be masked instead of failing loudly, and a non-scalar would reach
            // strtolower() as a TypeError — an Error, which catch( Exception ) does not catch.
            $token = ( isset( $data['token'] ) && is_string( $data['token'] ) ) ? $data['token'] : '';
            if ( ! wp_verify_nonce( $token, 'shiptimize_metrics' ) ) {
                wp_die( '', '', array( 'response' => 204 ) );
            }

            $session = isset( $data['session'] ) ? (string) $data['session'] : '';
            // Format-checked, not merely escaped: an id is a bounded opaque string or nothing.
            if ( ! preg_match( '/^[A-Za-z0-9._-]{8,64}$/', $session ) ) {
                wp_die( '', '', array( 'response' => 204 ) );
            }

            global $wpdb;
            $table = $wpdb->prefix . 'shiptimize_map_session';

            // Ceiling enforced on the way IN — never trust the retention sweep to have run. Losing the oldest
            // telemetry always beats refusing writes or filling a merchant's disk.
            // Suppressed: with WP_DEBUG on, $wpdb echoes the failing query and the table
            // prefix straight into the response — to an unauthenticated caller.
            $prev_suppress = $wpdb->suppress_errors( true );

            // Sampled: COUNT(*) is a full index scan on InnoDB, so paying it per request lets a
            // caller set the cost. One in 200 keeps the ceiling without the hot-path price.
            $count = ( 1 === wp_rand( 1, 200 ) ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) : 0; // phpcs:ignore WordPress.DB
            if ( $count >= 50000 ) {
                $wpdb->query( $wpdb->prepare( 'DELETE FROM %i ORDER BY created_at ASC LIMIT 500', $table ) ); // phpcs:ignore WordPress.DB
            }

            // The widget reports exactly these three outcomes, and API v3 accepts no other.
            $outcome = ( isset( $data['outcome'] ) && is_string( $data['outcome'] ) ) ? $data['outcome'] : '';
            if ( ! in_array( $outcome, array( 'confirmed', 'abandoned', 'error' ), true ) ) {
                $wpdb->suppress_errors( $prev_suppress );
                wp_die( '', '', array( 'response' => 204 ) );
            }

            $events  = self::sanitize_metric_events( isset( $data['events'] ) ? $data['events'] : null );
            $context = self::sanitize_metric_context( isset( $data['context'] ) ? $data['context'] : null );

            $started = isset( $data['startedAt'] ) ? strtotime( (string) $data['startedAt'] ) : false;
            if ( false === $started || $started <= 0 ) {
                $started = time();
            }

            // INSERT IGNORE via a prepared statement: a replayed session id is a silent no-op.
            $inserted = $wpdb->query( // phpcs:ignore WordPress.DB
                $wpdb->prepare(
                    "INSERT IGNORE INTO %i
                     (`session_id`,`started_at`,`duration_ms`,`outcome`,`carrier_id`,`country`,
                      `viewport`,`context`,`events`,`schema_version`,`created_at`,`sent_at`)
                     VALUES (%s,%s,%d,%s,%d,%s,%s,%s,%s,%d,%s,NULL)",
                    $table,
                    $session,
                    gmdate( 'Y-m-d H:i:s', $started ),
                    isset( $data['durationMs'] ) ? max( 0, (int) $data['durationMs'] ) : 0,
                    $outcome,
                    isset( $context['carrierId'] ) ? (int) $context['carrierId'] : 0,
                    substr( (string) ( isset( $context['country'] ) ? $context['country'] : '' ), 0, 3 ),
                    substr( preg_replace( '/[^a-z]/', '', strtolower( (string) ( isset( $context['viewport'] ) ? $context['viewport'] : '' ) ) ), 0, 10 ),
                    (string) wp_json_encode( $context ),
                    (string) wp_json_encode( $events ),
                    isset( $data['schemaVersion'] ) ? (int) $data['schemaVersion'] : 1,
                    gmdate( 'Y-m-d H:i:s' )
                )
            );

            // A missing table makes $wpdb->query return false with no exception — every session
            // would be lost silently and permanently. Log it instead.
            if ( $wpdb->last_error ) {
                WooShiptimize::log( 'metrics insert failed: ' . $wpdb->last_error );
            }
            $wpdb->suppress_errors( $prev_suppress );

            // A session was stored (a replayed id stores nothing). Close the shopper's connection
            // first: the 204 with no body is complete here. Then push when due and run the hourly
            // retention sweep; both catch and log their own failures and never change the response.
            if ( $inserted ) {
                if ( function_exists( 'fastcgi_finish_request' ) ) {
                    fastcgi_finish_request();
                } elseif ( function_exists( 'litespeed_finish_request' ) ) {
                    litespeed_finish_request();
                }
                self::push_map_sessions_if_due();
                self::prune_map_sessions();
            }
        } catch ( Exception $e ) {
            WooShiptimize::log( 'metrics ingest failed: ' . $e->getMessage() );
        }

        wp_die( '', '', array( 'response' => 204 ) );
    }

    /**
     * The eight Google Maps features, each a boolean: every feature is on, and the address check
     * only with a server key. The caller checks the browser key first. The switches that earlier
     * versions stored are not read.
     *
     * @return array
     */
    public static function google_maps_features() {
        $features = array();
        foreach ( self::GOOGLE_MAPS_FEATURE_KEYS as $feature ) {
            $features[ $feature ] = true;
        }
        $features['addressValidation'] = '' !== self::google_maps_server_key();

        return $features;
    }

    /**
     * The browser key for the Google Maps checkout features, or ''.
     *
     * Platform-supplied only — same source and priority as the legacy map's own
     * shiptimize_scripts(): the key the Shiptimize platform sends via the /carriers API
     * (shiptimize_maps_key_api, auto-refreshed by WooShiptimize::refresh_carriers()), falling
     * back to the older plugin-side option (shiptimize_maps_key) for a shop that still only
     * has that one set. A merchant was never meant to configure this key by hand in the plugin
     * — that was the old way, replaced by the automatic platform fetch — so
     * GOOGLE_MAPS_KEY_OPTION (the settings field this release hides) is deliberately NOT
     * read here: a value left over in it from before must have no effect.
     *
     * @return string
     */
    public static function google_maps_browser_key() {
        // Missing means an older installation; empty means the platform removed its key.
        $key = get_option( 'shiptimize_maps_key_api', null );
        if ( null === $key ) {
            $key = get_option( 'shiptimize_maps_key', '' );
        }
        return is_string( $key ) ? trim( $key ) : '';
    }

    /**
     * The server key for address checks. Server side only: never print it, log it or put it in a URL.
     *
     * @return string
     */
    public static function google_maps_server_key() {
        if ( ! self::GOOGLE_MAPS_EXTRAS_ON ) {
            return '';
        }
        $key = get_option( self::GOOGLE_MAPS_SERVER_KEY_OPTION, '' );
        $key = is_string( $key ) ? trim( $key ) : '';
        // Checked where it is read too: the key goes into a request header.
        return preg_match( self::GOOGLE_MAPS_KEY_PATTERN, $key ) ? $key : '';
    }

    /**
     * The saved Map ID, or '' when none is saved or the saved value is not a Map ID.
     *
     * @return string
     */
    public static function google_maps_map_id() {
        if ( ! self::GOOGLE_MAPS_EXTRAS_ON ) {
            return '';
        }
        $map_id = get_option( self::GOOGLE_MAPS_MAP_ID_OPTION, '' );
        $map_id = is_string( $map_id ) ? trim( $map_id ) : '';
        return preg_match( self::GOOGLE_MAPS_MAP_ID_PATTERN, $map_id ) ? $map_id : '';
    }

    /**
     * The value of the checkout global shiptimize_google_maps, or null when the page must not
     * print it (no valid browser key of the merchant's own).
     *
     * @return array|null
     */
    public static function google_maps_checkout_config() {
        $key = self::google_maps_browser_key();
        if ( ! preg_match( self::GOOGLE_MAPS_KEY_PATTERN, $key ) ) {
            return null;
        }

        $features = self::google_maps_features();

        // Same source as the language of the pickup-point request (get_pickup_locations).
        $language = strtolower( substr( (string) get_locale(), 0, 2 ) );
        if ( ! preg_match( '/^[a-z]{2}$/', $language ) ) {
            $language = '';
        }

        $config = array(
            'key'      => $key,
            'language' => $language,
            'features' => $features,
        );

        // Only with a valid Map ID saved; otherwise the key is absent.
        $map_id = self::google_maps_map_id();
        if ( '' !== $map_id ) {
            $config['mapId'] = $map_id;
        }

        if ( $features['addressValidation'] ) {
            // Root-relative: the widget drops a validate url on another origin, and admin_url()
            // carries the admin host and scheme, which can differ from the storefront's.
            $config['validate'] = array(
                'url'   => admin_url( 'admin-ajax.php?action=shiptimize_validate_address', 'relative' ),
                'token' => wp_create_nonce( 'shiptimize_validate_address' ),
            );
        }

        return $config;
    }

    /**
     * Sanitize callback for a Google key option: the key, or '' when it is not a Google key.
     *
     * @param mixed $value
     * @return string
     */
    public static function sanitize_google_maps_key( $value ) {
        $value = is_string( $value ) ? trim( $value ) : '';
        return preg_match( self::GOOGLE_MAPS_KEY_PATTERN, $value ) ? $value : '';
    }

    /**
     * Sanitize callback for the Map ID option: the Map ID, '' for an empty value, or the saved
     * value when the new value is not a Map ID (a refused value never replaces the old one).
     *
     * @param mixed $value
     * @return string
     */
    public static function sanitize_google_maps_map_id( $value ) {
        $value = is_string( $value ) ? trim( $value ) : '';
        if ( '' === $value || preg_match( self::GOOGLE_MAPS_MAP_ID_PATTERN, $value ) ) {
            return $value;
        }
        return self::google_maps_map_id();
    }

    /**
     * Save the pickup map logging switch. The caller checked the nonce and the capability.
     * Only when the section was on the submitted page, so a form without it never changes the
     * switch. The form sends a hidden 'no' and, when the box is on, 'yes' after it.
     *
     * @param array $post The raw $_POST.
     * @return void
     */
    public static function save_metrics_settings( $post ) {
        if ( ! is_array( $post ) || ! isset( $post['shiptimize_metrics_section'] ) ) {
            return;
        }
        $on = isset( $post['shiptimize_metrics_enabled'] ) && 'yes' === $post['shiptimize_metrics_enabled'];
        update_option( 'shiptimize_metrics_enabled', $on ? 'yes' : 'no' );
    }

    /**
     * Save the Google Maps section of the settings form. The caller checked the nonce and the capability.
     *
     * Browser key: an empty field clears it, and every Google feature is then off.
     * Server key: an empty field keeps the saved key, because the field never shows it;
     * the "remove" box clears it. Stored with autoload off.
     * A value that is not a Google key is not stored, and the saved value stays.
     * Map ID: an empty field clears it; a value that is not a Map ID is not stored, the saved
     * value stays, and $map_id_refused is set to true.
     * Nothing else is saved: switches or map design values that an old form posts are ignored,
     * and the values that earlier versions stored stay as they are.
     *
     * @param array $post The raw $_POST.
     * @param bool  $map_id_refused Receives true when the Map ID was not stored because it is not a Map ID.
     * @return bool False when a key was not stored because it is not a Google key.
     */
    public static function save_google_maps_settings( $post, &$map_id_refused = null ) {
        $all_stored     = true;
        $map_id_refused = false;

        if ( isset( $post['shiptimize_google_maps_key'] ) && is_string( $post['shiptimize_google_maps_key'] ) ) {
            $key = trim( sanitize_text_field( wp_unslash( $post['shiptimize_google_maps_key'] ) ) );
            if ( '' === $key || preg_match( self::GOOGLE_MAPS_KEY_PATTERN, $key ) ) {
                update_option( self::GOOGLE_MAPS_KEY_OPTION, $key );
            } else {
                $all_stored = false;
            }
        }

        if ( ! empty( $post['shiptimize_google_maps_server_key_remove'] ) ) {
            delete_option( self::GOOGLE_MAPS_SERVER_KEY_OPTION );
        } elseif ( isset( $post['shiptimize_google_maps_server_key'] ) && is_string( $post['shiptimize_google_maps_server_key'] ) ) {
            $key = trim( sanitize_text_field( wp_unslash( $post['shiptimize_google_maps_server_key'] ) ) );
            if ( '' !== $key ) {
                if ( preg_match( self::GOOGLE_MAPS_KEY_PATTERN, $key ) ) {
                    update_option( self::GOOGLE_MAPS_SERVER_KEY_OPTION, $key, false );
                } else {
                    $all_stored = false;
                }
            }
        }

        // Checked before any cleaning, so a value with other characters is refused, not trimmed into a Map ID.
        if ( isset( $post['shiptimize_google_maps_map_id'] ) && is_string( $post['shiptimize_google_maps_map_id'] ) ) {
            $map_id = trim( wp_unslash( $post['shiptimize_google_maps_map_id'] ) );
            if ( '' === $map_id || preg_match( self::GOOGLE_MAPS_MAP_ID_PATTERN, $map_id ) ) {
                update_option( self::GOOGLE_MAPS_MAP_ID_OPTION, $map_id );
            } else {
                $map_id_refused = true;
            }
        }

        return $all_stored;
    }

    /**
     * Address check with the Google Address Validation API (Google Maps option).
     *
     * The browser sends only a token and a hash of country and postcode. The address itself
     * comes from the cart, server side, so a caller cannot make the merchant's key check an
     * address of its choice. Every refusal answers {"ok":false} and calls nothing.
     * Accepts a form-encoded body or a JSON body.
     *
     * {"ok":false,"retry":true} means "not ready yet": the session has no shipping country or
     * postcode yet, or the browser's hash is not the session's address (the checkout refresh
     * has not saved the new address yet). The widget does not keep that answer and asks again.
     * Any error answers {"ok":false} with HTTP 200; only a bad token gets 403.
     */
    public function ajax_validate_address() {
        $status = 200;
        try {
            $result = self::address_check_response( $status );
        } catch ( \Exception $e ) {
            $status = 200;
            $result = array( 'ok' => false );
            WooShiptimize::log( 'Google address check: ' . get_class( $e ) );
        } catch ( \Throwable $e ) { // PHP 7+: an Error too. PHP 5.6 never reaches this block.
            $status = 200;
            $result = array( 'ok' => false );
            WooShiptimize::log( 'Google address check: ' . get_class( $e ) );
        }

        if ( 200 !== $status ) {
            status_header( $status );
        }
        wp_send_json( $result );
    }

    /**
     * The answer of the address check. Sends nothing: ajax_validate_address() sends it.
     *
     * @param int $status Receives the HTTP status (403 for a bad token).
     * @return array
     */
    private static function address_check_response( &$status ) {
        $fail  = array( 'ok' => false );
        $retry = array( 'ok' => false, 'retry' => true );

        // 1. POST with a valid token.
        $is_post = isset( $_SERVER['REQUEST_METHOD'] )
            && 'POST' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
        $input = $is_post ? self::read_address_check_input() : array( 'token' => '', 'addressHash' => '' );
        if ( '' === $input['token'] || ! wp_verify_nonce( $input['token'], 'shiptimize_validate_address' ) ) {
            $status = 403;
            return $fail;
        }

        // 2. The new pickup widget is on (the only caller), and the merchant saved a valid own
        // browser key and a server key: the condition that prints `validate` on the checkout.
        // Server side; the browser is not trusted.
        $server_key = self::google_maps_server_key();
        if ( ! WooShiptimize::use_new_pickup_widget() || '' === $server_key
            || ! preg_match( self::GOOGLE_MAPS_KEY_PATTERN, self::google_maps_browser_key() ) ) {
            return $fail;
        }

        // 3. A cart that is not empty, in a Woo session.
        if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session || ! WC()->customer || WC()->cart->is_empty() ) {
            return $fail;
        }

        // 4. The shipping address of the cart, never from the request.
        $customer = WC()->customer;
        $address  = array(
            'country'   => (string) $customer->get_shipping_country(),
            'postcode'  => (string) $customer->get_shipping_postcode(),
            'city'      => (string) $customer->get_shipping_city(),
            'address_1' => (string) $customer->get_shipping_address_1(),
            'address_2' => (string) $customer->get_shipping_address_2(),
        );
        $country  = strtoupper( trim( $address['country'] ) );
        $postcode = preg_replace( '/[\s\x{00A0}\-]+/u', '', strtoupper( $address['postcode'] ) );
        $postcode = is_string( $postcode ) ? $postcode : '';
        if ( '' === $country || '' === $postcode ) {
            return $retry; // no shipping address in the session yet
        }
        if ( ! preg_match( '/^[A-Z]{2}$/', $country ) ) {
            return $fail;
        }

        // 5. The browser looks at the same address as the cart.
        if ( ! preg_match( '/^[a-f0-9]{64}$/', $input['addressHash'] ) ) {
            return $fail;
        }
        $hash = hash( 'sha256', $country . '|' . $postcode );
        if ( ! hash_equals( $hash, $input['addressHash'] ) ) {
            return $retry; // the session does not hold the browser's address yet
        }

        // The cache and the cap are keyed on the FULL cart address (the fields sent to Google),
        // not on the browser's COUNTRY|POSTCODE hash: a corrected street or house number inside
        // the same postcode must get a fresh check, not the answer for the old street.
        $cache_key = self::google_address_cache_key( $country, $postcode, $address );

        // 6. A hit in the session cache does not count against the cap.
        $checks = WC()->session->get( self::GOOGLE_ADDRESS_CHECKS_SESSION_KEY );
        $checks = is_array( $checks ) ? $checks : array();
        if ( isset( $checks[ $cache_key ] ) && is_array( $checks[ $cache_key ] ) ) {
            return $checks[ $cache_key ];
        }

        // 7. At most GOOGLE_ADDRESS_CHECKS_PER_SESSION distinct addresses per shopper session.
        if ( count( $checks ) >= self::GOOGLE_ADDRESS_CHECKS_PER_SESSION ) {
            return $fail;
        }

        // Parallel requests of one session: WC()->session was read at the start of this request
        // and is saved at shutdown, so the checks above cannot see a request that runs next to
        // this one. One request per session holds the lock; the others answer ok:false.
        $session     = WC()->session;
        $customer_id = method_exists( $session, 'get_customer_id' ) ? (string) $session->get_customer_id() : '';
        if ( '' === $customer_id || ! method_exists( $session, 'save_data' ) ) {
            return $fail; // an unknown session handler: no lock, so no billed call
        }
        $lock = self::google_address_lock_acquire( $customer_id );
        if ( ! $lock ) {
            return $fail;
        }

        try {
            // Re-read from the database under the lock: a request that finished while this one
            // ran has saved its hash there.
            $checks = self::google_address_checks_stored( $customer_id, $checks );
            if ( isset( $checks[ $cache_key ] ) && is_array( $checks[ $cache_key ] ) ) {
                $result = $checks[ $cache_key ];
            } elseif ( count( $checks ) >= self::GOOGLE_ADDRESS_CHECKS_PER_SESSION ) {
                $result = $fail;
            } elseif ( ! self::google_address_daily_count_take() ) {
                // Shop-wide ceiling per UTC day, counted before the call.
                $result = $fail;
            } else {
                // Save the pending entry BEFORE the call, so it counts even if this request dies.
                $checks[ $cache_key ] = $fail;
                $session->set( self::GOOGLE_ADDRESS_CHECKS_SESSION_KEY, $checks );
                $session->save_data();

                // 8 and 9. Call Google once for this address. A failed call is cached too, so one
                // address costs the merchant at most one request per session.
                $result               = self::google_validate_address( $server_key, $country, $address );
                $checks[ $cache_key ] = $result;
                $session->set( self::GOOGLE_ADDRESS_CHECKS_SESSION_KEY, $checks );
                $session->save_data();
            }
        } finally {
            self::google_address_lock_release( $lock );
        }

        return $result;
    }

    /**
     * The address lines sent to Google, by the same rule as the PrestaShop module
     * (ShiptimizeGoogleAddressCheck::buildRequest): a purely numeric address_2 is the house
     * number, so it joins the street line. Any other address_2 is a second line. Empty lines are left out.
     *
     * @param string $address_1
     * @param string $address_2
     * @return array
     */
    private static function google_address_lines( $address_1, $address_2 ) {
        $line1 = trim( (string) $address_1 );
        $line2 = trim( (string) $address_2 );

        if ( '' !== $line2 && is_numeric( $line2 ) ) {
            $line1 = trim( $line1 . ' ' . $line2 );
            $line2 = '';
        }

        $lines = array();
        if ( '' !== $line1 ) {
            $lines[] = $line1;
        }
        if ( '' !== $line2 ) {
            $lines[] = $line2;
        }
        return $lines;
    }

    /**
     * Server-side key of one cart address for the session cache and the cap:
     * sha256 of ISO2|POSTCODE|city|line 1|line 2, where the lines are the ones sent to Google
     * (google_address_lines(), '' when absent), with the postcode normalised as for the browser
     * hash, and the city and each line lower case, trimmed, with whitespace collapsed.
     *
     * @param string $country  ISO-2, upper case.
     * @param string $postcode Upper case, without whitespace and '-'.
     * @param array  $address  city, address_1, address_2 as Woo stores them.
     * @return string
     */
    private static function google_address_cache_key( $country, $postcode, $address ) {
        $lines = self::google_address_lines( $address['address_1'], $address['address_2'] );
        $parts = array( $country, $postcode );
        foreach ( array( $address['city'], isset( $lines[0] ) ? $lines[0] : '', isset( $lines[1] ) ? $lines[1] : '' ) as $value ) {
            $value   = trim( (string) $value );
            $value   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
            $value   = preg_replace( '/\s+/u', ' ', $value );
            $parts[] = is_string( $value ) ? $value : '';
        }
        return hash( 'sha256', implode( '|', $parts ) );
    }

    /**
     * The address checks of this session as the database holds them now, or $fallback when
     * the row cannot be read. Read directly: WC keeps the session of the request start in the
     * runtime cache, and WC()->session->get_session() would return that copy.
     *
     * @param string $customer_id
     * @param array  $fallback
     * @return array
     */
    private static function google_address_checks_stored( $customer_id, $fallback ) {
        global $wpdb;

        $prev = $wpdb->suppress_errors( true );
        $raw  = $wpdb->get_var( $wpdb->prepare( "SELECT session_value FROM `{$wpdb->prefix}woocommerce_sessions` WHERE session_key = %s", $customer_id ) ); // phpcs:ignore WordPress.DB
        $wpdb->suppress_errors( $prev );

        if ( ! is_string( $raw ) ) {
            return $fallback;
        }
        $data = maybe_unserialize( $raw );
        if ( ! is_array( $data ) || ! isset( $data[ self::GOOGLE_ADDRESS_CHECKS_SESSION_KEY ] ) ) {
            return $fallback;
        }
        $stored = maybe_unserialize( $data[ self::GOOGLE_ADDRESS_CHECKS_SESSION_KEY ] );
        if ( ! is_array( $stored ) ) {
            return $fallback;
        }

        // Union: an entry this request knows is never dropped.
        return $stored + $fallback;
    }

    /**
     * Take the per-session lock of the address check. INSERT IGNORE on the unique option_name
     * is atomic; add_option() is not, because it runs INSERT ... ON DUPLICATE KEY UPDATE and a
     * second request then also returns true. A lock older than 10 s is stale and is replaced.
     *
     * @param string $customer_id
     * @return array|false The lock (name and value) or false when another request holds it.
     */
    private static function google_address_lock_acquire( $customer_id ) {
        global $wpdb;

        $name  = 'shiptimize_gav_lock_' . md5( $customer_id );
        $value = time() . ':' . wp_rand();
        $sql   = $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, %s, 'no')", $name, $value );

        $prev = $wpdb->suppress_errors( true );
        $got  = 1 === (int) $wpdb->query( $sql ); // phpcs:ignore WordPress.DB
        if ( ! $got ) {
            $held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `{$wpdb->options}` WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB
            if ( is_string( $held ) && (int) $held < time() - 10 ) {
                // Compare-and-delete: only the exact stale value, so two requests cannot both clear it.
                $wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND option_value = %s", $name, $held ) ); // phpcs:ignore WordPress.DB
                $got = 1 === (int) $wpdb->query( $sql ); // phpcs:ignore WordPress.DB
            }
        }
        $wpdb->suppress_errors( $prev );

        return $got ? array( 'name' => $name, 'value' => $value ) : false;
    }

    /**
     * Release the lock, only when it is still this request's lock.
     *
     * @param array $lock
     */
    private static function google_address_lock_release( $lock ) {
        global $wpdb;

        $prev = $wpdb->suppress_errors( true );
        $wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND option_value = %s", $lock['name'], $lock['value'] ) ); // phpcs:ignore WordPress.DB
        $wpdb->suppress_errors( $prev );
    }

    /**
     * Count one Google address check against the shop-wide ceiling of this UTC day.
     * Atomic: a conditional UPDATE only succeeds below the ceiling, and the first check of the
     * day creates the row with INSERT IGNORE. Any database failure refuses the check.
     *
     * @return bool True when the check may run.
     */
    private static function google_address_daily_count_take() {
        global $wpdb;

        $name = 'shiptimize_gav_count_' . gmdate( 'Ymd' );
        $take = $wpdb->prepare( "UPDATE `{$wpdb->options}` SET option_value = option_value + 1 WHERE option_name = %s AND option_value + 0 < %d", $name, self::GOOGLE_ADDRESS_CHECKS_PER_DAY );

        $prev = $wpdb->suppress_errors( true );
        $ok   = 1 === (int) $wpdb->query( $take ); // phpcs:ignore WordPress.DB
        if ( ! $ok ) {
            $exists = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->options}` WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB
            if ( '0' === (string) $exists ) {
                $created = 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, '1', 'no')", $name ) ); // phpcs:ignore WordPress.DB
                if ( $created ) {
                    $ok = true;
                    // Once a day: remove the counters of earlier days.
                    $wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name LIKE %s AND option_name <> %s", $wpdb->esc_like( 'shiptimize_gav_count_' ) . '%', $name ) ); // phpcs:ignore WordPress.DB
                    // And session locks older than one day, left by a request that died hard.
                    // The value starts with the Unix time the lock was taken ("time:random").
                    $wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name LIKE %s AND CAST( SUBSTRING_INDEX( option_value, ':', 1 ) AS UNSIGNED ) < %d", $wpdb->esc_like( 'shiptimize_gav_lock_' ) . '%', time() - DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB
                } else {
                    // Another request created the row first: take a place the atomic way.
                    $ok = 1 === (int) $wpdb->query( $take ); // phpcs:ignore WordPress.DB
                }
            }
        }
        $wpdb->suppress_errors( $prev );

        return $ok;
    }

    /**
     * Read token and addressHash from a form-encoded body, else from a JSON body.
     *
     * @return array { token: string, addressHash: string }
     */
    private static function read_address_check_input() {
        $token = '';
        $hash  = '';

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- this reads the nonce; the caller verifies it
        if ( isset( $_POST['token'] ) || isset( $_POST['addressHash'] ) ) {
            $token = ( isset( $_POST['token'] ) && is_string( $_POST['token'] ) ) ? wp_unslash( $_POST['token'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared by wp_verify_nonce only
            $hash  = ( isset( $_POST['addressHash'] ) && is_string( $_POST['addressHash'] ) ) ? wp_unslash( $_POST['addressHash'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- format-checked by the caller
        } else {
            $raw = file_get_contents( 'php://input' );
            if ( is_string( $raw ) && '' !== $raw && strlen( $raw ) <= 2048 ) {
                $data = json_decode( $raw, true );
                if ( is_array( $data ) ) {
                    $token = ( isset( $data['token'] ) && is_string( $data['token'] ) ) ? $data['token'] : '';
                    $hash  = ( isset( $data['addressHash'] ) && is_string( $data['addressHash'] ) ) ? $data['addressHash'] : '';
                }
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        return array(
            'token'       => $token,
            'addressHash' => strtolower( trim( $hash ) ),
        );
    }

    /**
     * One request to the Google Address Validation API. The key goes in a header, never in the URL.
     * Logs the HTTP status only.
     *
     * @param string $server_key
     * @param string $country ISO-2, upper case.
     * @param array  $address postcode, city, address_1, address_2 as Woo stores them.
     * @return array {"ok":true,"lat":n,"lng":n,"formatted":"…","corrected":bool} or {"ok":false}
     */
    private static function google_validate_address( $server_key, $country, $address ) {
        $fail = array( 'ok' => false );

        $request = array(
            'regionCode' => $country,
            'postalCode' => trim( $address['postcode'] ),
        );
        if ( '' !== trim( $address['city'] ) ) {
            $request['locality'] = trim( $address['city'] );
        }
        $lines = self::google_address_lines( $address['address_1'], $address['address_2'] );
        if ( $lines ) {
            $request['addressLines'] = $lines;
        }

        $body = wp_json_encode( array( 'address' => $request ) );
        if ( ! $body ) {
            return $fail;
        }

        $response = wp_remote_post(
            'https://addressvalidation.googleapis.com/v1:validateAddress',
            array(
                'timeout'     => 2, // the browser waits 3 s; a later answer would be billed and unseen
                'sslverify'   => true,
                'redirection' => 0,
                'headers'     => array(
                    'Content-Type'   => 'application/json',
                    'X-Goog-Api-Key' => $server_key,
                ),
                'body'        => $body,
            )
        );

        if ( is_wp_error( $response ) ) {
            WooShiptimize::log( 'Google address check: no HTTP response' );
            return $fail;
        }

        $status = (int) wp_remote_retrieve_response_code( $response );
        if ( $status < 200 || $status > 299 ) {
            WooShiptimize::log( 'Google address check: HTTP ' . $status );
            return $fail;
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $data ) || ! isset( $data['result'] ) || ! is_array( $data['result'] ) ) {
            WooShiptimize::log( 'Google address check: HTTP ' . $status . ', unreadable body' );
            return $fail;
        }
        $result = $data['result'];

        $lat = isset( $result['geocode']['location']['latitude'] ) ? $result['geocode']['location']['latitude'] : null;
        $lng = isset( $result['geocode']['location']['longitude'] ) ? $result['geocode']['location']['longitude'] : null;
        if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
            return $fail;
        }
        $lat = (float) $lat;
        $lng = (float) $lng;
        if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
            return $fail;
        }

        // Third-party text: plain text only; the widget escapes it again on output.
        $formatted = ( isset( $result['address']['formattedAddress'] ) && is_string( $result['address']['formattedAddress'] ) )
            ? mb_substr( sanitize_text_field( $result['address']['formattedAddress'] ), 0, 300 )
            : '';

        $verdict = ( isset( $result['verdict'] ) && is_array( $result['verdict'] ) ) ? $result['verdict'] : array();

        // Only a house-level or street-level geocode is an answer. Google also geocodes a
        // postcode or a locality match; the widget must then run its own ladder, so ok:false.
        $granularity = ( isset( $verdict['geocodeGranularity'] ) && is_string( $verdict['geocodeGranularity'] ) ) ? $verdict['geocodeGranularity'] : '';
        $precisions  = array( 'PREMISE' => 'house', 'SUB_PREMISE' => 'house', 'ROUTE' => 'street' );
        if ( ! isset( $precisions[ $granularity ] ) ) {
            return $fail;
        }

        $corrected = ! empty( $verdict['hasReplacedComponents'] )
            || ! empty( $verdict['hasInferredComponents'] )
            || ! empty( $verdict['hasSpellCorrectedComponents'] );

        return array(
            'ok'        => true,
            'lat'       => $lat,
            'lng'       => $lng,
            'formatted' => $formatted,
            'corrected' => $corrected,
            'precision' => $precisions[ $granularity ],
        );
    }


    /**
     * Build the initial state object that shiptimize-state.js bootstraps from.
     *
     * Called via wp_localize_script on every checkout page load.
     * Gives the JS state module a reliable starting point so it never has to
     * read from window globals, DOM attributes, or localStorage on init.
     *
     * @return array
     */
    public function get_checkout_initial_state() {
        // shiptimize_scripts() runs on every front-end page via wp_enqueue_scripts,
        // not just checkout. WC()->session is only populated once WooCommerce's
        // frontend bootstrap has run, which some themes/pages (e.g. a 404 template
        // rendered before that) can reach first — guard instead of fataling.
        if ( ! WC()->session ) {
            return array(
                'checkoutType'    => 'classic',
                'carrierId'       => 0,
                'pickupBehaviour' => WooShiptimizeOrder::$PICKUP_BEHAVIOUR_OPTIONAL,
                'pickupPoint'     => null,
            );
        }

        // ── Checkout type ─────────────────────────────────────────────────────
        // Detect whether the site is using the WooCommerce block checkout or
        // the classic shortcode/template checkout.
        $is_block = false;
        if ( function_exists( 'has_block' ) && function_exists( 'wc_get_page_id' ) ) {
            $checkout_page_id = wc_get_page_id( 'checkout' );
            $is_block = has_block( 'woocommerce/checkout', $checkout_page_id );
        }
        $checkout_type = $is_block ? 'block' : 'classic';

        $pickup_id     = sanitize_text_field( WC()->session->get( 'shipping_pickup_id', '' ) );
        $pickup_label  = sanitize_text_field( WC()->session->get( 'shipping_pickup_label', '' ) );
        $pickup_extended = sanitize_text_field( WC()->session->get( 'shiptimize_pickup_extended', '' ) );

        // ── Carrier ID: always derive from the current chosen method ─────────
        // Using the session value alone can leave a stale carrier ID from a
        // previous checkout (e.g. GLS carrier persisting on a CTT page).
        $pickup_behaviour = WooShiptimizeOrder::$PICKUP_BEHAVIOUR_OPTIONAL;
        $chosen_methods   = WC()->session->get( 'chosen_shipping_methods', array() );
        $method_id        = ! empty( $chosen_methods[0] ) ? $chosen_methods[0] : '';

        $carrier_id = 0;
        if ( $method_id && preg_match( '/shipping_[A-Za-z][A-Za-z0-9]*_(\d+)/', $method_id, $m ) ) {
            $carrier_id = absint( $m[1] );
        }
        // Fall back to session value only when the method doesn't embed a carrier ID
        // (e.g. table-rate-plus methods handled separately).
        if ( ! $carrier_id ) {
            $carrier_id = absint( WC()->session->get( 'shipping_carrier_id', 0 ) );
        }

        if ( $method_id ) {
            $settings = $this->get_settings_from_shipping_method_id( $method_id );
            if ( $settings && isset( $settings['pickupbehaviour'] ) ) {
                $pickup_behaviour = intval( $settings['pickupbehaviour'] );
            }
        }

        // ── Build state object ────────────────────────────────────────────────
        $pickup_point = null;
        if ( $pickup_id !== '' ) {
            $pickup_point = array(
                'id'       => $pickup_id,
                'label'    => $pickup_label,
                'extended' => $pickup_extended,
            );
        }

        return array(
            'checkoutType'    => $checkout_type,
            'carrierId'       => $carrier_id,
            'pickupBehaviour' => $pickup_behaviour,
            'pickupPoint'     => $pickup_point,
        );
    }

    public function ajax_set_pickup_point()
    {
        if ( ! check_ajax_referer( 'shiptimize_nonce', 'shiptimize_nonce', false ) ) {
            wp_send_json_error( [ 'code' => 403 ], 403 );
            return;
        }

        // VERSIONED protocol (map-widget spec §4.4): the widget adapter rides the §5.3
        // mutation in the JSON request body (mutationId present) while keeping the legacy
        // scalars in the query string. No mutationId → the historical behavior below,
        // untouched. Runs AFTER the nonce gate above; the widget adapter sends
        // shiptimize_nonce on every call, so the versioned path authenticates too.
        $mutation = $this->read_selection_mutation();
        if ($mutation) {
            $this->apply_selection_mutation($mutation);
            return;
        }

        // Accept both POST (new state module) and GET (legacy widget) so either path works.
        $params = array_merge( $_GET, $_POST ); // POST takes precedence

        WC()->session->set('shipping_pickup_id', isset($params['shipping_pickup_id']) ? sanitize_text_field(wp_unslash($params['shipping_pickup_id'])) : '');


        // Only store carrier_id if it's a valid non-zero value
        $carrier_id = isset($params['shipping_carrier_id']) ? absint($params['shipping_carrier_id']) : 0;
        if ($carrier_id) {
            WC()->session->set('shipping_carrier_id', $carrier_id);
        }

        WC()->session->set('shipping_method', WC()->session->get('chosen_shipping_methods'));
        WC()->session->set('shipping_pickup_label', isset($params['shipping_pickup_label']) ? sanitize_text_field(wp_unslash($params['shipping_pickup_label'])) : '');
        WC()->session->set('shiptimize_pickup_extended', isset($params['shiptimize_pickup_extended']) ? sanitize_text_field(wp_unslash($params['shiptimize_pickup_extended'])) : '');

        wp_send_json_success(['status' => 'Success', 'code' => 200]);
    }


    /**
     * Enforce mandatory pickup selection on the Store API (block checkout) flow.
     *
     * WooShiptimize::validate_mandatory_pickup_point() only runs on the classic-checkout
     * hook woocommerce_after_checkout_validation; the block checkout never fires that hook,
     * so a mandatory-pickup carrier previously let a block-checkout order through with no
     * pickup point selected. Mirrors that method's rate-meta check, but reads the pickup
     * selection from the session the same way shiptimize_block_order_submited() does, since
     * the Store API request body does not carry it.
     *
     * Checks the FIRST shipping package only, same as the classic-checkout validator this
     * mirrors — a cart that splits into several packages (separate shipments) is not fully
     * covered by either path. Does check that the stored pickup belongs to the CARRIER
     * actually chosen now (shipping_carrier_id, set wherever a point is selected): a shopper
     * who picked a point for carrier A and then switched to carrier B, also mandatory, without
     * picking again, is still rejected — the stale pickup_id from A does not satisfy B.
     *
     * @param \WC_Order $order
     * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException
     */
    public function validate_mandatory_pickup_point_block($order) {
        global $shiptimize;

        if (!WC()->session) {
            return;
        }

        $chosen_methods = WC()->session->get('chosen_shipping_methods');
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

        // The chosen method has no pickup at all (e.g. a plain home-delivery method) — a
        // leftover selection from a PREVIOUSLY chosen pickup-capable method must not reach
        // this order. Classic checkout has the equivalent check in
        // validate_pickup_before_order_save() (on woocommerce_checkout_create_order, which
        // never fires for Store API/Block checkout) — this is the block-checkout
        // counterpart, and it must run before shiptimize_block_order_submited() (registered
        // right after, same hook and priority) reads the session and writes stale pickup
        // meta onto an order that was never meant to have one.
        if (!$has_pickup) {
            WooShiptimize::pickup_debug_log('validate_block: clearing stale pickup (chosen rate has no pickup)', array(
                'chosen_method'   => $chosen_method,
                'prior_pickup_id' => WC()->session->get('shipping_pickup_id'),
            ));
            WC()->session->__unset('shipping_pickup_id');
            WC()->session->__unset('shipping_pickup_label');
            WC()->session->__unset('shiptimize_pickup_extended');
            WC()->session->__unset('shipping_carrier_id');
            $order->delete_meta_data('shiptimizepickup');
            $order->delete_meta_data('shiptimizepickuplabel');
            $order->delete_meta_data('shiptimizepickupextended');
            $order->save();
            return;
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

        WooShiptimize::pickup_debug_log('validate_block: checkout validation', array(
            'chosen_method'          => $chosen_method,
            'regex_extracted_carrier'=> $current_carrier_match[1] ?? null,
            'session_carrier_id'     => WC()->session->get('shipping_carrier_id', ''),
            'pickup_id_before'       => $pickup_id_before,
            'pickup_id_after'        => $pickup_id,
            'cleared_for_mismatch'   => $cleared_for_mismatch,
            'will_block'             => empty($pickup_id),
        ));

        if (empty($pickup_id) && class_exists('\Automattic\WooCommerce\StoreApi\Exceptions\RouteException')) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                'shiptimize_pickup_point_required',
                $shiptimize->translate('Please select a pickup point for this shipping method.'),
                400
            );
        }
    }

    public function shiptimize_block_order_submited($order)
    {
        global $wpdb;
        $shipping_pickup_id = WC()->session->get('shipping_pickup_id' );
        $pickup_label = WC()->session->get('shipping_pickup_label' );
        $pickup_extended = WC()->session->get('shiptimize_pickup_extended' );
        $carrier_id = WC()->session->get('shipping_carrier_id' );

	 // If carrier_id not in session, extract from order's shipping method
        if (!$carrier_id) {
            $shipping_items = $order->get_items('shipping');
            foreach ($shipping_items as $item) {
                $method_id = $item->get_method_id();
                // Extract number from "shipping_Bpost_68" format
                if (preg_match('/shipping_[A-Za-z][A-Za-z0-9]*_(\d+)/', $method_id, $matches)) {
                    $carrier_id = absint($matches[1]);
                    break;
                }
            }
        }
	
        #
        # Append this info into the post meta so it can be picked up more easily by third party plugins
        ##Reseno

        if ( !is_null( $shipping_pickup_id) && !is_null( $pickup_label) ) {
            // returns WC_Order object.


            $order->update_meta_data('shiptimizepickup', sanitize_text_field( $shipping_pickup_id ));
            $order->update_meta_data('shiptimizepickuplabel', sanitize_text_field( $pickup_label ) );

            if (is_null($pickup_extended)){
                $pickup_extended = " ";
            }


            $order->update_meta_data('shiptimizepickupextended', sanitize_text_field( $pickup_extended ));


            $order->save();
        }
           $order_id = $order->get_id();
        $selected_pickup = $shipping_pickup_id; // from session

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table, db_prefix is an internal constant, not user input
        $wpdb->query(
    $wpdb->prepare(
        "INSERT INTO {$wpdb->prefix}shiptimize
        (`id`, `status`, `pickup_id`, `carrier_id`, `pickup_label`, `pickup_extended`)
        VALUES (%d, %d, %s, %d, %s, %s)
        ON DUPLICATE KEY UPDATE
          pickup_id    = IF(pickup_id = '' OR pickup_id IS NULL, VALUES(pickup_id), pickup_id),
          pickup_label = IF(pickup_id = '' OR pickup_id IS NULL, VALUES(pickup_label), pickup_label),
          pickup_extended = IF(pickup_id = '' OR pickup_id IS NULL, VALUES(pickup_extended), pickup_extended),
          carrier_id   = IF(carrier_id = 0 OR carrier_id IS NULL, VALUES(carrier_id), carrier_id)",
        $order_id,
        ShiptimizeOrder::$STATUS_NOT_EXPORTED,
        $selected_pickup,
        $carrier_id,
        $pickup_label,
        $pickup_extended
    )
);
        // phpcs:enable

        WC()->session->__unset('shipping_pickup_id' );
        WC()->session->__unset('shipping_pickup_label' );
        WC()->session->__unset('shiptimize_pickup_extended');
        WC()->session->__unset('shipping_carrier_id' );
        // The versioned sidecar (§3.5/§4.4) is deliberately NOT cleared on a page reload
        // mid-checkout (that persistence is the point of it), but an order that has just
        // consumed the selection must not leave it behind for the next cart: its context_key
        // is address-only, so a new cart at the same address would wrongly "match" and
        // restore a point that belongs to the order just placed. Without this, every save
        // attempt in the next cart is also rejected as stale by ShiptimizePickupSelectionGuard,
        // since its expectedVersion starts fresh client-side but the stored row's version
        // does not.
        WC()->session->__unset( self::PICKUP_SELECTION_SESSION_KEY );

    }

    public function ajax_get_selected_carrier()
    {
        // Cart-active gate — bundled JS does not yet send a nonce for this endpoint.
        // Full nonce requires a JS rebuild; cart-active is the interim defence.
        if ( ! WC()->cart || WC()->cart->is_empty() ) {
            wp_send_json_error( [ 'code' => 403 ], 403 );
            return;
        }

        $frontendCarrier = sanitize_text_field( wp_unslash( $_GET['carrier'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup; an active WooCommerce cart is required above.

        $zones = WC_Shipping_Zones::get_zones();

        if ( ! is_array( $zones ) ) {
            return array();
        }

        $shipping_methods = array_column( $zones, 'shipping_methods' );

        $flatten = array_merge( ...$shipping_methods );


        foreach ( $flatten as $value ) {

            if ($value->title == $frontendCarrier){
                $flatRateOption = [
                    'optionId' => $value->id,
                    'pickupbehaviour' => $value->pickupbehaviour,
                    'service_level' => $value->service_level,
                    'instanceId' => $value->instance_id

                ];

            }

            foreach ($value->settings['rules'] as $rule){
                if ($rule['meta']['title'] == $frontendCarrier){
                    $weightOption = [
                        'optionId'=> $value->id,
                        'instanceId' => $value->instance_id,
                    ];
                }
            }

        }

        if (isset($weightOption['instanceId'])) {
    $weightPudoOptions = get_option('wbs_'.$weightOption['instanceId'].'_shiptimize');
}

        // Use a regular expression to find the number
        preg_match('/\d+/', $weightOption['optionId'], $matches);

        // Extract the first match
        $number = $matches[0];

        if (isset($weightPudoOptions['pickupbehaviour'])) {
    if ($weightPudoOptions['pickupbehaviour'] == WooShiptimizeOrder::$PICKUP_BEHAVIOUR_MANDATORY) {
        echo wp_json_encode(['status' => 1, 'carrier_id' => $number, 'pickupMandatory' => true]); die();
    } else if ($weightPudoOptions['pickupbehaviour'] == WooShiptimizeOrder::$PICKUP_BEHAVIOUR_OPTIONAL) {
        echo wp_json_encode(['status' => 1, 'carrier_id' => $number]); die();
    }
}

        if( isset($flatRateOption['optionId']) ) {

            $carrier = $this->get_shiptimize_carrier($flatRateOption['optionId']);

            $HasPickup = self::is_carrier_pickup_able($carrier);


            if($carrier && $HasPickup) {
                // Display the select point button unless it's configured as impossible
                $settings = $this->get_settings_from_shipping_method_id($flatRateOption['optionId'].":".$flatRateOption['instanceId']);

                if($flatRateOption['pickupbehaviour'] != WooShiptimizeOrder::$PICKUP_BEHAVIOUR_IMPOSSIBLE) {
                    if ($flatRateOption['pickupbehaviour'] == WooShiptimizeOrder::$PICKUP_BEHAVIOUR_MANDATORY){
                        echo wp_json_encode(['status' => 1,'carrier_id' => $carrier->Id,'pickupMandatory' => true]);die();
                    }
                    else{
                        echo wp_json_encode(['status' => 1,'carrier_id' => $carrier->Id]);die();
                    }
                }
                else{
                    echo wp_json_encode(0);die();
                }
            }
        }
        echo wp_json_encode(0);die();
    }


    /**
     * This function will be called from ajax
     * http://{domain}/?wc-ajax=checkout
     */
    public function shiptimize_order_submited ( $order_id ) {
        global $wpdb;

        // Block checkout (Store API) fires woocommerce_checkout_update_order_meta as a
        // compatibility shim with empty $_POST. Inserting here would create an empty row
        // that blocks shiptimize_block_order_submited from inserting the correct session data.
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return;
        }

        require_once SHIPTIMIZE_PLUGIN_PATH.'/includes/core/class-shiptimize-order.php';

        // WooCommerce validates its checkout nonce before firing
        // woocommerce_checkout_update_order_meta.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $selected_pickup = sanitize_text_field( wp_unslash( $_POST['shipping_pickup_id'] ?? '' ) );
        $carrier_id = absint( wp_unslash( $_POST['shipping_carrier_id'] ?? 0 ) );
        $carrier_id = $carrier_id > 0 ? $carrier_id : null;
        $shipping_method = isset( $_POST['shipping_method'] ) && is_array( $_POST['shipping_method'] )
            ? array_map( 'sanitize_text_field', wp_unslash( $_POST['shipping_method'] ) )
            : array();
        $pickup_label = sanitize_text_field( wp_unslash( $_POST['shipping_pickup_label'] ?? '' ) );
        $pickup_extended = sanitize_text_field( wp_unslash( $_POST['shiptimize_pickup_extended'] ?? '' ) );

        // Legacy fallback: old JS (pre-4.1.0) submitted 'shiptimizepickup' instead of 'shipping_pickup_id'.
        // Guards against cached JS on client sites sending the old field name.
        if ( empty( $selected_pickup ) ) {
            $selected_pickup = sanitize_text_field( wp_unslash( $_POST['shiptimizepickup'] ?? '' ) );
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        // Session fallback — if the hidden form fields were not submitted (fragment
        // refresh timing, custom templates, or page-builder themes that render the
        // shipping section outside the <form>), use the WC session values set by
        // the ajax_set_pickup_point handler when the customer selected their point.
        if ( empty( $selected_pickup ) && WC()->session ) {
            $selected_pickup = sanitize_text_field( WC()->session->get( 'shipping_pickup_id', '' ) );
        }
        if ( empty( $pickup_label ) && WC()->session ) {
            $pickup_label = sanitize_text_field( WC()->session->get( 'shipping_pickup_label', '' ) );
        }
        if ( empty( $pickup_extended ) && WC()->session ) {
            $pickup_extended = sanitize_text_field( WC()->session->get( 'shiptimize_pickup_extended', '' ) );
        }
        if ( empty( $carrier_id ) && WC()->session ) {
            $carrier_id = absint( WC()->session->get( 'shipping_carrier_id', 0 ) );
        }

        // Legacy fallback: old JS (pre-4.1.0) submitted 'shiptimizepickup' instead of 'shipping_pickup_id'.
        // Guards against cached JS on client sites sending the old field name.
        if ( empty( $selected_pickup ) ) {
            $selected_pickup = filter_input( INPUT_POST, 'shiptimizepickup' );
        }

        // Session fallback — if the hidden form fields were not submitted (fragment
        // refresh timing, custom templates, or page-builder themes that render the
        // shipping section outside the <form>), use the WC session values set by
        // the ajax_set_pickup_point handler when the customer selected their point.
        if ( empty( $selected_pickup ) && WC()->session ) {
            $selected_pickup = sanitize_text_field( WC()->session->get( 'shipping_pickup_id', '' ) );
        }
        if ( empty( $pickup_label ) && WC()->session ) {
            $pickup_label = sanitize_text_field( WC()->session->get( 'shipping_pickup_label', '' ) );
        }
        if ( empty( $pickup_extended ) && WC()->session ) {
            $pickup_extended = sanitize_text_field( WC()->session->get( 'shiptimize_pickup_extended', '' ) );
        }
        if ( empty( $carrier_id ) && WC()->session ) {
            $carrier_id = absint( WC()->session->get( 'shipping_carrier_id', 0 ) );
        }

        #
        # Append this info into the post meta so it can be picked up more easily by third party plugins
        ##Reseno

        if ( ! empty( $selected_pickup ) ) {
            $order = wc_get_order( $order_id ); // returns WC_Order object.

            $order->update_meta_data('shiptimizepickup', sanitize_text_field( $selected_pickup ) );
            $order->update_meta_data('shiptimizepickuplabel', sanitize_text_field( $pickup_label ) );
            $order->update_meta_data('shiptimizepickupextended', sanitize_text_field( $pickup_extended ));

            $order->save();
        }

        if( !is_numeric( $carrier_id ) && isset($shipping_method[0]) && ( $carrier = $this->get_shiptimize_carrier($shipping_method[0], $order_id) ) ){

            $carrier_id = $carrier->Id;
        }

       // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table, db_prefix is an internal constant, not user input
       $wpdb->query(
    $wpdb->prepare(
        "INSERT INTO {$wpdb->prefix}shiptimize
        (`id`, `status`, `pickup_id`, `carrier_id`, `pickup_label`, `pickup_extended`)
        VALUES (%d, %d, %s, %d, %s, %s)
        ON DUPLICATE KEY UPDATE
          pickup_id    = IF(pickup_id = '' OR pickup_id IS NULL, VALUES(pickup_id), pickup_id),
          pickup_label = IF(pickup_id = '' OR pickup_id IS NULL, VALUES(pickup_label), pickup_label),
          pickup_extended = IF(pickup_id = '' OR pickup_id IS NULL, VALUES(pickup_extended), pickup_extended),
          carrier_id   = IF(carrier_id = 0 OR carrier_id IS NULL, VALUES(carrier_id), carrier_id)",
        $order_id,
        ShiptimizeOrder::$STATUS_NOT_EXPORTED,
        $selected_pickup,
        $carrier_id,
        $pickup_label,
        $pickup_extended
    )
);
        // phpcs:enable

        // Classic-checkout counterpart of the cleanup at the end of
        // shiptimize_block_order_submited() above — see its comment for why the sidecar
        // must also be cleared here, not only the legacy scalars. This function previously
        // cleared neither, leaving both behind for the next cart.
        if ( WC()->session ) {
            WC()->session->__unset( 'shipping_pickup_id' );
            WC()->session->__unset( 'shipping_pickup_label' );
            WC()->session->__unset( 'shiptimize_pickup_extended' );
            WC()->session->__unset( 'shipping_carrier_id' );
            WC()->session->__unset( self::PICKUP_SELECTION_SESSION_KEY );
        }

    }

/**
 * Output pickup meta data as HTML attributes
 * Compatible with ALL WooCommerce versions (3.0+)
 * Re-queries carrier info instead of relying on get_meta()
 */
public function output_pickup_meta_as_html($label, $method) {
    
    // Only process shiptimize rates
    if (stripos($method->get_id(), 'shiptimize') === false) {
        return $label;
    }
    
    
    // Get method ID
    $method_id = $method->get_id();
    
    // Get carrier directly (bypasses get_meta() issue)
    $carrier = $this->get_shiptimize_carrier($method_id);
    if (!$carrier) {
        return $label;
    }
    
    
    // Check if carrier supports pickup
    $has_pickup = self::is_carrier_pickup_able($carrier);
    if (!$has_pickup) {
        return $label;
    }
        
    // Get settings to check pickup behavior
    $settings = $this->get_settings_from_shipping_method_id($method_id);
    $pickup_behaviour = 0;
    
    if ($settings && is_array($settings) && isset($settings['pickupbehaviour'])) {
        $pickup_behaviour = intval($settings['pickupbehaviour']);
    }
    
    
    // Don't show if impossible (2)
    if ($pickup_behaviour == 2) {
        return $label;
    }
    
    // Build data attributes
    $data_attrs = ' data-has-pickup="1"';
    $data_attrs .= ' data-carrier-id="' . esc_attr($carrier->Id) . '"';
    
    if ($pickup_behaviour == 1) { // Mandatory
        $data_attrs .= ' data-pickup-mandatory="1"';
    }
    
    // Wrap label with attributes
    $new_label = '<span' . $data_attrs . '>' . $label . '</span>';
    
    return $new_label;
}
    /** The Address param is a flat set of known fields (Country, PostalCode, City, ...);
     *  cap how many entries are even read, so a caller cannot force PHP to walk an
     *  arbitrarily large or deeply nested array before sanitize_text_field() runs. */
    const ADDRESS_INPUT_MAX_FIELDS = 20;
    const ADDRESS_INPUT_MAX_VALUE_LENGTH = 512;
    const ADDRESS_INPUT_MAX_TOTAL_LENGTH = 4096;

    /**
     * Sanitize the Address query param: a flat key => string map only. Caps the field
     * count (self::ADDRESS_INPUT_MAX_FIELDS) and drops any non-scalar value outright —
     * legitimate address fields are never arrays, so this also caps depth to 1.
     *
     * @param mixed $raw The raw, still-slashed $_GET['Address'] value, or null.
     * @return array<string,string>
     */
    private static function sanitize_address_input( $raw ) {
        if ( ! is_array( $raw ) ) {
            return array();
        }

        $clean = array();
        $count = 0;
        $length = 0;
        foreach ( $raw as $key => $value ) {
            if ( $count >= self::ADDRESS_INPUT_MAX_FIELDS ) {
                break;
            }
            if ( ! is_scalar( $value ) || ! is_string( $key ) ) {
                continue;
            }
            // Not sanitize_key(): callers read specific-case keys (Address['Country'],
            // Address['PostalCode'], ...) and sanitize_key() would lower-case them away.
            // The key is never used as anything but an array key, so it needs no HTML/SQL
            // escaping of its own — only a scalar-string type check.
            $value = wp_unslash( (string) $value );
            if ( strlen( $value ) > self::ADDRESS_INPUT_MAX_VALUE_LENGTH ) {
                $value = substr( $value, 0, self::ADDRESS_INPUT_MAX_VALUE_LENGTH );
            }
            $remaining = self::ADDRESS_INPUT_MAX_TOTAL_LENGTH - $length;
            if ( $remaining <= 0 ) {
                break;
            }
            if ( strlen( $value ) > $remaining ) {
                $value = substr( $value, 0, $remaining );
            }
            $clean[ $key ] = sanitize_text_field( $value );
            $length += strlen( $value );
            $count++;
        }

        return $clean;
    }

    public function ajax_get_pickup_locations(){

        // Try strict nonce first; fall back to cart-active gate for users on stale-cached JS.
        $nonce = isset( $_REQUEST['shiptimize_nonce'] ) ? sanitize_key( wp_unslash( $_REQUEST['shiptimize_nonce'] ) ) : '';
        if ( $nonce ) {
            if ( ! wp_verify_nonce( $nonce, 'shiptimize_nonce' ) ) {
                wp_send_json_error( [ 'code' => 403 ], 403 );
                return;
            }
        } elseif ( ! WC()->cart || WC()->cart->is_empty() ) {
            wp_send_json_error( [ 'code' => 403 ], 403 );
            return;
        }

        $address = self::sanitize_address_input( $_GET['Address'] ?? null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- unslashed per-leaf inside sanitize_address_input()
        $shipping_method_id = sanitize_text_field( wp_unslash( $_GET['CarrierId'] ?? '' ) );
            // ✅ CRITICAL FIX: Get country from WooCommerce customer data if empty
    if (empty($address['Country'])) {
        // Try to get from WooCommerce customer object
        if (WC()->customer) {
            $wc_country = WC()->customer->get_shipping_country();
            
            // If shipping country is empty, try billing
            if (empty($wc_country)) {
                $wc_country = WC()->customer->get_billing_country();
            }
            
            if (!empty($wc_country)) {
                $address['Country'] = $wc_country;
            }
        }
    }

        // Guard an empty/invalid CarrierId so we don't call get_pickup_locations() with an empty
        // id (which surfaces as an opaque HTTP 500). Returning 400 makes the failure debuggable.
        if ( empty( $shipping_method_id ) ) {
            wp_send_json_error( array( 'Error' => 'Missing or invalid CarrierId', 'Id' => -1 ), 400 );
        }

        if (is_array($address)) {
            foreach ($address as $key => $value) {
                if (is_string($value)) {
                    $address[$key] = $this->shiptimize_clean_address_for_map( sanitize_text_field( $value ) );
                }
            }
        }

        if( !is_numeric( $shipping_method_id ) ){
            $carrier = $this->get_shiptimize_carrier($shipping_method_id);
            if( !$carrier ){
                echo "{\"Error\":1, \"Info\":\"This carrier is not a shiptimize carrier\"}";
                return;
            }

            $shipping_method_id = $carrier->Id;
        } else {
            $shipping_method_id = absint( $shipping_method_id );
        }

        $pickup_points = WooShiptimize::get_pickup_locations( $address, $shipping_method_id );

        if ($pickup_points) {
            if (is_object($pickup_points)) {
            if (isset($pickup_points->Error) && $pickup_points->Error->Id == 401) {
            WooShiptimize::refresh_token();
            $pickup_points = WooShiptimize::get_pickup_locations($address, $shipping_method_id);
            }
        $pickup_points->carrierId = $shipping_method_id;  // ✅ Property syntax for objects
            } elseif (is_array($pickup_points)) {
        $pickup_points['carrierId'] = $shipping_method_id;  // ✅ Array syntax for arrays
            } else {
        $pickup_points = ['carrierId' => $shipping_method_id];
        }

        echo wp_json_encode($pickup_points);
    }
        else {
    // Detect missing fields
    if (empty($address['City']) || empty($address['PostalCode'])) {
        $userMessage = "Please make sure both your city and postal code are filled out before searching for pickup locations.";
    } 
    // Detect potential API timeout (if it failed silently)
    elseif (!isset($pickup_points) || $pickup_points === false) {
        $userMessage = "We’re having trouble reaching the pickup location service. Please try again in a moment.";
    } 
    else {
        $userMessage = "We couldn't find any pickup locations for your address. Please verify that your city and postal code are correct.";
    }

    // Match the shape used elsewhere for API-returned errors (an object with
    // ->Error->Id, see the 401 check above) instead of a flat string, so the
    // frontend can tell them apart and surface this specific message instead
    // of always falling back to its generic copy.
    echo wp_json_encode((object)[
        "Error" => (object)[
            "Id"      => -1,
            "Message" => $userMessage,
        ],
        ]);
    }

        die('');
    }

/**
 * Initialize default settings for WBS methods that don't have settings yet
 * Call this when a WBS method is detected but has no settings
 */
private function initialize_wbs_settings($instance_id, $carrier_id) {
    $setting_name = 'wbs_'.$instance_id.'_shiptimize';
    
    // Check if settings already exist
    $existing = get_option($setting_name);
    if ($existing !== false) {
        return; // Settings already exist
    }
    
    // Get carrier to check if it supports pickup
    $carriers = json_decode(get_option('shiptimize_carriers'));
    if (!$carriers || !is_array($carriers)) {
        return null;
    }
    foreach ($carriers as $c) {
        if ($c->Id == $carrier_id) {
            $carrier = $c;
            break;
        }
    }
    
    // Create default settings
    $default_settings = array(
        'pickupbehaviour' => '0', // Optional by default
    );
    
    // If carrier doesn't support pickup, set to Impossible
    if ($carrier && !self::is_carrier_pickup_able($carrier)) {
        $default_settings['pickupbehaviour'] = '2'; // Impossible
    }
    
    update_option($setting_name, $default_settings);
}
    /**
     * Save wbs instance settings
     *
     */
   public function ajax_wbs_settings(){
    check_ajax_referer( 'shiptimize_wbs_settings', '_wpnonce' );

    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_send_json_error( [ 'code' => 403 ], 403 );
        return;
    }

    // $_POST['data'] is a list of {name, value} pairs (jQuery serializeArray()) — each
    // field is sanitized individually below via sanitize_key()/sanitize_text_field(),
    // not with array_map('sanitize_text_field', ...) here, which would run the sanitizer
    // on each {name, value} sub-array itself: sanitize_text_field() returns '' for any
    // array input, silently emptying every submitted setting.
    $data = isset( $_POST['data'] ) && is_array( $_POST['data'] ) ? map_deep( wp_unslash( $_POST['data'] ), 'sanitize_text_field' ) : array();
    $instance_id = absint( $_POST['instance_id'] ?? 0 );

    $settings = array();
    foreach((array) $data as $setting){
        if ( ! isset( $setting['name'] ) ) {
            continue;
        }
        $settingname = sanitize_key( $setting['name'] );
        $settings[$settingname] = sanitize_text_field( $setting['value'] ?? '' );
    }

    // ✅ FIX: Ensure pickupbehaviour has a default value if not set
    if (!isset($settings['pickupbehaviour']) || $settings['pickupbehaviour'] === '') {
        $settings['pickupbehaviour'] = '0'; // Default to Optional
    }

    // GLS Denmark only: pickupbehaviour is no longer a merchant choice here — the
    // WBS admin UI (see GLSDkBaseWeightBased::get_admin_options_html(),
    // ReadOnlyPickupBehaviour) no longer even posts a pickupbehaviour field, so it's
    // derived from service_level and saved directly, the same as the classic settings
    // form (ShiptimizeBaseFlatRate::process_admin_options()). Other brands may have
    // carriers where a pickup-capable service level genuinely supports optional
    // pickup, so this stays scoped to GLS Denmark rather than applying to every brand.
    if ( ( defined( 'GLSDK_BRAND' ) && defined( 'SHIPTIMIZE_BRAND' ) && SHIPTIMIZE_BRAND === GLSDK_BRAND ) && isset( $settings['service_level'] ) && $settings['service_level'] !== '' ) {
        $carrier = $this->get_carrier_for_instance( $instance_id );
        if ( $carrier ) {
            $is_pickup_able = self::is_service_level_pickup_able( $carrier, $settings['service_level'] );
            $settings['pickupbehaviour'] = $is_pickup_able
                ? (string) WooShiptimizeOrder::$PICKUP_BEHAVIOUR_MANDATORY
                : (string) WooShiptimizeOrder::$PICKUP_BEHAVIOUR_IMPOSSIBLE;
        }
    }

    $setting_name = 'wbs_'.$instance_id.'_shiptimize';

    update_option($setting_name, $settings);
    wp_send_json_success( $settings );
}

/**
 * Resolve the carrier object for a given shipping-zone-method instance id,
 * from the stored carrier API data — used to validate WBS pickup settings,
 * which are saved through a separate AJAX path that never goes through the
 * per-method classes' own carrier resolution (see ShiptimizeBaseFlatRate::_find_carrier).
 */
private function get_carrier_for_instance( $instance_id ) {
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

    /**
     * Register Filters :  register_shipping_methods
     */
public function filters() {
    
    // Use package_rates hook - fires every time rates are calculated
    add_filter('woocommerce_package_rates', array($this, 'add_pickup_meta_to_rate'), 10, 2);

    add_filter('woocommerce_cart_shipping_method_full_label', array($this, 'output_pickup_meta_as_html'), 10, 2);
    
    add_filter('woocommerce_shipping_methods', array($this, 'add_shipping_methods'));
    add_filter('woocommerce_update_order_review_fragments', array($this, 'shipping_fragments'), 200);
    add_filter('woocommerce_review_order_before_payment', array($this, 'shiptimize_shipping_options'), 200);
    
}

    /**
     * We will call this function every time we refresh the carriers
     * Thus granting all classes are up to date, while not generating them more often than necessary
     * This is done every time the user saves the options page
     */
    /**
 * Clear carrier classes - preserve configurations for existing carriers
 * Only delete files for carriers that no longer exist in the API response
 */
public static function clear_carrier_classes() {
    global $wpdb;

    $wbs_active = class_exists('\Wbs\ShippingMethod');

    // Remove weight-based zone methods from the DB when WBS plugin is inactive.
    $methods = $wpdb->get_results( "select * from {$wpdb->prefix}woocommerce_shipping_zone_methods " ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- WooCommerce core table, db_prefix is an internal constant, not user input

    foreach ( $methods as $method ) {
        if ( stripos( $method->method_id, 'shiptimize' ) === false ) {
            continue;
        }

        if ( stripos( $method->method_id, 'weight' ) !== false && ! $wbs_active ) {
            $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- removing unavailable method entry, caching not applicable
                $wpdb->prefix . 'woocommerce_shipping_zone_methods',
                [ 'instance_id' => (int) $method->instance_id ],
                [ '%d' ]
            );
        }
    }
}

    public function shiptimize_shipping_options () {

    // Avoid adding duplicate content during AJAX calls
    if ( is_ajax() ) {
        return;
    }

    echo "<table class='shiptimize-shipping-options'></table>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static HTML, no user input
}


    /**
     * We use this action to return a fragment
     * that will display the options for the selected shipping method
     */
  public function shipping_fragments( $fragments ){
        global $shiptimize;

        if(get_option('shiptimize_pickupdisable')){
            WooShiptimize::log("pickup points are disabled");
            return $fragments;
        }

        $shiptimize_options = "<table class='shiptimize-shipping-options'>";
        $choosen_methods_woo = WC()->session->get( 'chosen_shipping_methods' );

        WooShiptimize::log("Session " . wp_json_encode(WC()->session));
        WooShiptimize::log("Methods " . wp_json_encode($choosen_methods_woo));

       if( isset($choosen_methods_woo[0]) ) {

    $carrier = $this->get_shiptimize_carrier($choosen_methods_woo[0]);
    $HasPickup = self::is_carrier_pickup_able($carrier);

    if($carrier && $HasPickup) {
        $settings = $this->get_settings_from_shipping_method_id($choosen_methods_woo[0]);
        
        $pickupbehaviour = isset($settings['pickupbehaviour']) ? $settings['pickupbehaviour'] : 0;

        if($pickupbehaviour != ShiptimizeOrder::$PICKUP_BEHAVIOUR_IMPOSSIBLE) {
            // keep your button HTML code here
            } else {
            // ("shiptimize: ❌ Pickup behaviour is IMPOSSIBLE (value = 2)");
            }
            } else {
        // ("shiptimize: ❌ Either no carrier found OR carrier doesn't support pickup");
            }
        } else {
    // ("shiptimize: ❌ No shipping method chosen yet.");
        }

        $fragments['.shiptimize-shipping-options'] = $shiptimize_options.'</table>';

//        echo json_encode($fragments);

        return $fragments;
    }

    public function checkout_fields( $fields ) {

        $fields['order']['shiptimizepickup'] = array(
            'label'     => "", # the label will still show up even if it's a hidden field
            'placeholder'   => '',
            'required'  => false,
            'type' => 'hidden',
            'validate' => array('shiptimizepickup'),
        );

        return $fields;
    }

    /**
     * @return bool does this carrier contain at least one option providing
     */
    public static function is_carrier_pickup_able($carrier) {
        $HasPickup = false;

        WooShiptimize::log("is_carrier_pickup_able " . wp_json_encode($carrier));
        if (isset($carrier->OptionList)) {
            foreach($carrier->OptionList as $option) {
                if ($option->Type == 1 && isset($option->OptionValues)) { // Points in service levels
                    foreach($option->OptionValues as $optionValue) {
                        if(isset($optionValue->IsPickup) && $optionValue->IsPickup) {
                            WooShiptimize::log("HasPickup for $carrier->Name found in $option->Name");
                            $HasPickup = true;
                        }
                    }
                } else if(isset($option->IsPickup) && $option->IsPickup > 0) { // Points in regular options
                    WooShiptimize::log("HasPickup for $carrier->Name found in $option->Name");
                    $HasPickup = true;
                }

            }
        }

        return $HasPickup;
    }

    /**
     * @return bool does the specific configured service level support pickup points
     */
    public static function is_service_level_pickup_able($carrier, $service_level) {
        if (!isset($carrier->OptionList) || $service_level === null || $service_level === '') {
            return false;
        }

        foreach ($carrier->OptionList as $option) {
            if ($option->Type != 1 || !isset($option->OptionValues)) {
                continue;
            }
            foreach ($option->OptionValues as $optionValue) {
                if (isset($optionValue->Id) && (string) $optionValue->Id === (string) $service_level) {
                    return isset($optionValue->IsPickup) && $optionValue->IsPickup;
                }
            }
        }

        return false;
    }
/**
 * Add pickup metadata to shipping rates
 * Runs every time WooCommerce calculates shipping rates
 * 
 * @param array $rates Array of WC_Shipping_Rate objects
 * @param array $package Shipping package data
 * @return array Modified rates with pickup metadata
 */
public function add_pickup_meta_to_rate($rates, $package) {

    foreach ($rates as $rate_id => $rate) {

        if (stripos($rate_id, 'shiptimize') === false) {
            continue;
        }

        $carrier = $this->get_shiptimize_carrier($rate_id);

        if (!$carrier) {
            continue;
        }

        $has_pickup = self::is_carrier_pickup_able($carrier);

        $settings = $this->get_settings_from_shipping_method_id($rate_id);

        if ( ( defined( 'GLSDK_BRAND' ) && defined( 'SHIPTIMIZE_BRAND' ) && SHIPTIMIZE_BRAND === GLSDK_BRAND ) && $has_pickup && $settings && isset($settings['service_level']) && $settings['service_level'] !== '') {
            $has_pickup = self::is_service_level_pickup_able($carrier, $settings['service_level']);
        }

        $pickup_behaviour = 0;

        if ($settings && isset($settings['pickupbehaviour'])) {
            $pickup_behaviour = intval($settings['pickupbehaviour']);
        }

        $show_pickup = $has_pickup && ($pickup_behaviour != 2);
        if (!$has_pickup || $pickup_behaviour == 2) {
            // Only clear the pickup session if this specific rate is the one the
            // customer has chosen. Clearing unconditionally wipes a valid pickup
            // whenever *any* non-pickup rate appears in the package (e.g. an
            // "impossible" flat-rate alongside the selected mandatory-pickup rate).
            $chosen = WC()->session ? ( WC()->session->get( 'chosen_shipping_methods' ) ?: [] ) : [];
            if ( in_array( $rate_id, $chosen, true ) ) {
                WooShiptimize::pickup_debug_log('add_pickup_meta_to_rate: clearing session (rate not pickup-able or disabled)', array(
                    'rate_id'          => $rate_id,
                    'has_pickup'       => $has_pickup,
                    'pickup_behaviour' => $pickup_behaviour,
                    'prior_pickup_id'  => WC()->session->get('shipping_pickup_id'),
                ));
                WC()->session->__unset('shipping_pickup_id');
                WC()->session->__unset('shipping_pickup_label');
                WC()->session->__unset('shiptimize_pickup_extended');
            }
        }

        if ($show_pickup) {
            $rate->add_meta_data('has_pickup', '1');
            $rate->add_meta_data('carrier_id', $carrier->Id);

            if ($pickup_behaviour == 1) {
                $rate->add_meta_data('pickup_mandatory', '1');
            }
        }
    }

    return $rates;
}


 public function get_settings_from_shipping_method_id($shipping_method) {
    if (!$shipping_method) {
        return;
    }

    $matches = array();
    preg_match("/shipping_[A-Za-z][A-Za-z0-9]*_([0-9]+)[a-z0-9\_]*\:?([0-9]*)?/i", $shipping_method, $matches);

    if(empty($matches)) {
        return;
    }

    $shipping_method_id = $matches[1];
    $shipping_instance_id = $matches[2];

    if (stripos($shipping_method, '_weight') !== false) { //wbs
        $settings = get_option("wbs_" . $shipping_instance_id . "_shiptimize");
        
        // ✅ FIX: If WBS settings don't exist, initialize them
        if ($settings === false || $settings === null) {
            $this->initialize_wbs_settings($shipping_instance_id, $shipping_method_id);
            $settings = get_option("wbs_" . $shipping_instance_id . "_shiptimize");
        }
        
        $msg = "wbs_" . $shipping_instance_id . "_shiptimize";
    }
    else if (stripos($shipping_method, '_free')) {
        $settings = get_option('woocommerce_shipping_shiptimize_' . $shipping_method_id . '_free_' . $shipping_instance_id . '_settings');
        $msg = '<br/>woocommerce_shipping_shiptimize_' . $shipping_method_id.'_free_'.$shipping_instance_id.'_settings';
    }
    else { //flat rates
        $settings = get_option('woocommerce_shipping_shiptimize_' . $shipping_method_id . '_' . $shipping_instance_id . '_settings');
        $msg = '<br/>woocommerce_shipping_shiptimize_' . $shipping_method_id.'_'.$shipping_instance_id.'_settings';
    }

    WooShiptimize::log("Selected Shipping Method: $shipping_method Carrier $shipping_method_id , instanceid $shipping_instance_id matches: " . wp_json_encode( $matches) . " $msg ");

    return $settings;
}


    /**
     * Validate the checkout
     */
public function checkout_validation($fields, $errors) {
    global $shiptimize;

    if (!isset($fields['shipping_method'][0])) {
        return;
    }

    $shipping_method_id = $fields['shipping_method'][0];

    // Only validate shiptimize methods
    if (stripos($shipping_method_id, 'shiptimize') === false) {
        return;
    }

    $settings = $this->get_settings_from_shipping_method_id($shipping_method_id);

    if (!$settings) {
        return;
    }

    $pickupbehaviour = isset($settings['pickupbehaviour'])
        ? intval($settings['pickupbehaviour'])
        : 0;

    // Get current carrier
    $current_carrier = $this->get_shiptimize_carrier($shipping_method_id);

    // If carrier changed, clear old pickup session
    $selected_carrier_id = WC()->session->get('shipping_carrier_id');

    if ($current_carrier && $selected_carrier_id != $current_carrier->Id) {
        WC()->session->__unset('shipping_pickup_id');
        WC()->session->__unset('shipping_pickup_label');
        WC()->session->__unset('shiptimize_pickup_extended');
    }

    // Get pickup value from POST or session
    $shiptimizepoint = '';

    if (!empty($fields['shipping_pickup_id'])) {
        $shiptimizepoint = $fields['shipping_pickup_id'];
    } elseif (!empty($fields['shiptimizepickup'])) {
        $shiptimizepoint = $fields['shiptimizepickup'];
    } elseif (WC()->session) {
        $shiptimizepoint = WC()->session->get('shipping_pickup_id');
    }

    /*
     * ------------------------------------------------------
     * CASE 1: IMPOSSIBLE (2)
     * If pickup exists but carrier does not allow it → block
     * ------------------------------------------------------
     */
    if ($pickupbehaviour == 2) {

        if (!empty($shiptimizepoint)) {

            WC()->session->__unset('shipping_pickup_id');
            WC()->session->__unset('shipping_pickup_label');
            WC()->session->__unset('shiptimize_pickup_extended');

            $errors->add(
                'validation',
                $shiptimize->translate('invalidpickuppoint')
            );

            WooShiptimize::log("❌ Blocking checkout — pickup selected for impossible carrier");
        }

        return;
    }

    /*
     * ------------------------------------------------------
     * CASE 2: MANDATORY (1)
     * Must have pickup selected
     * ------------------------------------------------------
     */
    if ($pickupbehaviour == 1) {

        if (empty($shiptimizepoint)) {

            $errors->add(
                'validation',
                $shiptimize->translate('mandatorypointmsg')
            );

            WooShiptimize::log("❌ Blocking checkout — no pickup selected for mandatory carrier");
        }

        return;
    }

    /*
     * ------------------------------------------------------
     * CASE 3: OPTIONAL (0)
     * Always allow
     * ------------------------------------------------------
     */
}

    /**
     * Display field value on the order edit page
     */
    function checkout_pickup_field_display_admin_order_meta($order){
         global $shiptimize;
        ##Reseno
        $wc_order = wc_get_order( $order->get_id() ); // returns WC_Order object.

        $pickuppoint = $wc_order->get_meta( 'shiptimizepickup', true );
        if ($pickuppoint) {
            echo '<p><strong>' . esc_html($shiptimize->translate('Pickup Point')) . ':</strong> ' . esc_html($order->get_meta('shiptimizepickuplabel')) . '</p>';
        }
    }


    function shiptimize_clean_address_for_map($address) {
        $replace = [
            'æ' => 'ae',
            'ø' => 'o',
            'å' => 'a',
            'Æ' => 'Ae',
            'Ø' => 'O',
            'Å' => 'A',
        ];
        return strtr($address, $replace);
    }

    /**
     * Register the shipping methods available for this seller
     * @param array $methods - an array of registerd shipping methods
     */
    public function add_shipping_methods($methods){
        $shiptimize_methods = get_option('shiptimize_carriers');

        if(!$shiptimize_methods) {
            return $methods;
        }

        $carriers = json_decode($shiptimize_methods);

        foreach($carriers as $carrier){
            // WooCommerce accepts either a class name or a configured method object.
            // A class_alias() cannot tell which alias instantiated it when WC probes
            // the class with instance_id=0, so return carrier-configured objects for
            // method discovery. Zone instances are still constructed from the aliases
            // below and resolve their carrier from their stored instance ID.
            $methods['shipping_shiptimize_' . $carrier->Id] = new ShiptimizeBaseFlatRate( 0, $carrier );
            $methods['shipping_shiptimize_' . $carrier->Id . '_free'] = new ShiptimizeBaseFlatRateFree( 0, $carrier );
            if($this->wbs_active){
                $methods['shipping_shiptimize_' . $carrier->Id.'_weight'] = new ShiptimizeBaseWeightBased( 0, $carrier );
            }
        }
        return $methods;
    }

    /**
     * Woocommerce forces us to have one class per shipping method.
     * We'll create the file once.
     * Load the classes
     */
    public function shiptimize_init_shipping() {
        WooShiptimize::log( "shiptimize_init_shipping " . $this->started );
        if ( $this->started++ ) {
            return;
        }

        $this->wbs_active = class_exists( '\Wbs\ShippingMethod');
        $carrier_json = get_option('shiptimize_carriers');
        $carriers = json_decode($carrier_json);

        if ( !$carriers ) {
            return;
        }

        foreach ( $carriers as $carrier ) {
            $this->loadFlatRateCarrier( $carrier );
            $this->loadFreeShippingCarrier( $carrier );

            if($this->wbs_active){
                $this->loadWeightBasedCarrier( $carrier );
            }
        }

    }

    public function loadFreeShippingCarrier( $carrier ) {
        $class_name = $this->get_class_name_for_carrier( $carrier ) . 'Free';
        if ( ! class_exists( $class_name ) ) {
            if ( ! class_exists( 'ShiptimizeBaseFlatRateFree' ) ) {
                require_once __DIR__ . '/class-shiptimize-base-flat-rate-free.php';
            }
            class_alias( 'ShiptimizeBaseFlatRateFree', $class_name );
        }
    }

    public function loadFlatRateCarrier( $carrier ) {
        $class_name = $this->get_class_name_for_carrier( $carrier );
        if ( ! class_exists( $class_name ) ) {
            if ( ! class_exists( 'ShiptimizeBaseFlatRate' ) ) {
                require_once __DIR__ . '/class-shiptimize-base-flat-rate.php';
            }
            class_alias( 'ShiptimizeBaseFlatRate', $class_name );
        }
    }

    public function ajax_clear_pickup_session_data()
    {
        if ( ! check_ajax_referer( 'shiptimize_nonce', 'shiptimize_nonce', false ) ) {
            wp_send_json_error( [ 'code' => 403 ], 403 );
            return;
        }

        // VERSIONED protocol (§4.4): a clear carrying a mutationId is arbitrated against
        // the sidecar first — a stale clear must not delete a newer selection.
        $mutation = $this->read_selection_mutation();
        if ($mutation) {
            $mutation['kind'] = 'clear';
            $this->apply_selection_mutation($mutation);
            return;
        }

        WC()->session->__unset('shipping_pickup_id' );
        WC()->session->__unset('shipping_pickup_label' );
        WC()->session->__unset('shiptimize_pickup_extended');
        WC()->session->__unset('shipping_carrier_id' );
        // Also drop the §5.3 sidecar so a legacy clear cannot leave a stale versioned
        // selection behind for the order gate / read-back endpoint.
        WC()->session->__unset( self::PICKUP_SELECTION_SESSION_KEY );

        echo wp_json_encode(['status' => 'Success', 'code' => 200]);
        wp_die();
    }

    /**
     * Read-back endpoint for the pickup-selection sidecar (map-widget spec §3.5): the
     * widget adapter's loadSavedSelection(contextKey) restores the committed selection
     * after mount/remount. The legacy plugin had no read endpoint — the session scalars
     * were write-only from the browser's perspective.
     *
     * Context binding (§5.1): when the caller supplies `contextKey` and it differs from
     * the stored row's, we return null rather than the row — a selection persisted under
     * a previous address/carrier must not silently restore into the new context.
     *
     * Reply: {"success":true, "data": <PersistedSelectionRef|null>}
     */
    public function ajax_get_pickup_selection()
    {
        if (!function_exists('WC') || !WC()->session) {
            wp_send_json(array('success' => true, 'data' => null));
        }

        $row = WC()->session->get(self::PICKUP_SELECTION_SESSION_KEY);
        if (!is_array($row)) {
            wp_send_json(array('success' => true, 'data' => null));
        }

        $requested_key = isset($_GET['contextKey']) ? substr(sanitize_text_field(wp_unslash($_GET['contextKey'])), 0, 500) : '';
        $stored_key = isset($row['context_key']) ? $row['context_key'] : '';
        if ($requested_key !== '' && $stored_key !== '' && $stored_key !== $requested_key) {
            wp_send_json(array('success' => true, 'data' => null));
        }

        // Re-project the legacy scalars from the row (§5.3 dual-write repair): the shipped
        // checkout_init() wipes them on every checkout page load, which would strand the
        // Block-checkout order path (shiptimize_block_order_submited reads the session).
        $this->write_legacy_pickup_session(
            isset($row['point_id']) ? $row['point_id'] : '',
            isset($row['display_label']) ? $row['display_label'] : '',
            isset($row['extended_info']) ? $row['extended_info'] : '',
            isset($row['carrier_id']) ? (int) $row['carrier_id'] : 0
        );

        wp_send_json(array('success' => true, 'data' => $this->pickup_selection_ref($row)));
    }

    /**
     * Read the §4.4 selection mutation from the JSON request body. Returns null on every
     * legacy request (no body / not JSON / no mutationId) so callers fall through to the
     * historical behavior untouched.
     *
     * @return array|null decoded mutation, or null for the legacy protocol
     */
    private function read_selection_mutation()
    {
        $raw = file_get_contents('php://input');
        if (!$raw) {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)
            || !isset($decoded['mutationId'])
            || !is_string($decoded['mutationId'])
            || $decoded['mutationId'] === '') {
            return null;
        }
        return $decoded;
    }

    /**
     * VERSIONED protocol (§4.4): arbitrate the mutation via ShiptimizePickupSelectionGuard
     * against the session sidecar (stale expectedVersion rejected with the authoritative
     * state, idempotent retries echoed), persist the full selection, and dual-write the
     * legacy session scalars so every shipped order/export path keeps working (§5.3).
     *
     * Reply: {"success":true, "outcome":"apply"|"idempotent"|"stale", "data": <ref|null>}
     *
     * @param array $mutation decoded §4.4 mutation body
     */
    private function apply_selection_mutation($mutation)
    {
        if (!function_exists('WC') || !WC()->session) {
            wp_send_json_error(array('Error' => 'No active session', 'outcome' => 'error'), 400);
        }

        require_once SHIPTIMIZE_PLUGIN_PATH.'/includes/core/class-shiptimize-pickup-selection-guard.php';
        $guard = new ShiptimizePickupSelectionGuard();

        $mutation_id = substr(sanitize_text_field($mutation['mutationId']), 0, 64);
        $expected_version = isset($mutation['expectedVersion']) ? intval($mutation['expectedVersion']) : 0;
        $kind = isset($mutation['kind']) && $mutation['kind'] === 'clear' ? 'clear' : 'save';

        $stored = WC()->session->get(self::PICKUP_SELECTION_SESSION_KEY);
        $stored = is_array($stored) ? $stored : null;

        $decision = $guard->decide($stored, $mutation_id, $expected_version);

        if ($decision['outcome'] !== ShiptimizePickupSelectionGuard::OUTCOME_APPLY) {
            // stale → the authoritative stored state; idempotent → the already-applied state
            wp_send_json(array(
                'success' => true,
                'outcome' => $decision['outcome'],
                'data' => $stored ? $this->pickup_selection_ref($stored) : null,
            ));
        }

        if ($kind === 'clear') {
            WC()->session->__unset(self::PICKUP_SELECTION_SESSION_KEY);
            $this->unset_legacy_pickup_session();
            wp_send_json(array('success' => true, 'outcome' => ShiptimizePickupSelectionGuard::OUTCOME_APPLY, 'data' => null));
        }

        $point_id = isset($mutation['PointId']) && is_scalar($mutation['PointId']) ? sanitize_text_field((string) $mutation['PointId']) : '';
        $label = isset($mutation['Label']) && is_scalar($mutation['Label']) ? sanitize_text_field((string) $mutation['Label']) : '';
        if ($point_id === '' || $label === '') {
            wp_send_json_error(array('Error' => 'PointId and Label are required', 'outcome' => 'error'), 400);
        }

        $carrier_id = isset($mutation['CarrierId']) && is_scalar($mutation['CarrierId']) ? absint($mutation['CarrierId']) : 0;
        $extended = isset($mutation['Extendedinfo']) && is_scalar($mutation['Extendedinfo']) ? sanitize_text_field((string) $mutation['Extendedinfo']) : '';

        $chosen = WC()->session->get('chosen_shipping_methods');
        $method_code = isset($chosen[0]) ? (string) $chosen[0] : '';

        $postcode = '';
        $country = '';
        if (WC()->customer) {
            $postcode = WC()->customer->get_shipping_postcode();
            if (!$postcode) {
                $postcode = WC()->customer->get_billing_postcode();
            }
            $country = WC()->customer->get_shipping_country();
            if (!$country) {
                $country = WC()->customer->get_billing_country();
            }
        }

        // Mirrors the Magento 2 sidecar row (shiptimize_pickup_selection table)
        $row = array(
            'context_key' => substr(isset($mutation['contextKey']) && is_scalar($mutation['contextKey']) ? sanitize_text_field((string) $mutation['contextKey']) : '', 0, 500),
            'selection_version' => (int) $decision['nextVersion'],
            'last_mutation_id' => $mutation_id,
            'point_id' => substr($point_id, 0, 100),
            'carrier_id' => $carrier_id,
            'method_code' => substr($method_code, 0, 120),
            'postcode' => substr(sanitize_text_field($postcode), 0, 20),
            'country' => substr(sanitize_text_field($country), 0, 3),
            'option_field_values' => wp_json_encode($this->sanitize_option_field_values(isset($mutation['OptionFields']) ? $mutation['OptionFields'] : array())),
            'display_label' => substr($label, 0, 255),
            'extended_info' => $extended,
            'point_snapshot' => $this->sanitize_point_snapshot(isset($mutation['pointSnapshot']) ? $mutation['pointSnapshot'] : null),
            'schema_version' => 1,
        );
        WC()->session->set(self::PICKUP_SELECTION_SESSION_KEY, $row);

        WooShiptimize::pickup_debug_log('apply_selection_mutation: browser save request', array(
            'mutation_id'       => $mutation_id,
            'kind'              => $kind,
            'expected_version'  => $expected_version,
            'point_id'          => $row['point_id'],
            'carrier_id'        => $row['carrier_id'],
            'context_key'       => $row['context_key'],
            'method_code'       => $row['method_code'],
            'outcome'           => $decision['outcome'],
            'next_version'      => $row['selection_version'],
        ));

        // Dual-write the legacy projection so the legacy widget and the shipped
        // order-submit/export paths keep working unchanged during the §5.3 window.
        $this->write_legacy_pickup_session($point_id, $label, $extended, $carrier_id);

        wp_send_json(array(
            'success' => true,
            'outcome' => ShiptimizePickupSelectionGuard::OUTCOME_APPLY,
            'data' => $this->pickup_selection_ref($row),
        ));
    }

    /**
     * Sidecar row → the PersistedSelectionRef shape the widget adapter consumes
     * (coerceRef in adapters/woocommerce/adapter.js). CarrierId rides along so the
     * adapter can rebuild the carrierRef.
     *
     * @param array $row
     * @return array
     */
    private function pickup_selection_ref($row)
    {
        $ref = array(
            'schemaVersion' => isset($row['schema_version']) ? (int) $row['schema_version'] : 1,
            'contextKey' => isset($row['context_key']) ? (string) $row['context_key'] : '',
            'selectionVersion' => isset($row['selection_version']) ? (int) $row['selection_version'] : 0,
            'pointId' => isset($row['point_id']) ? (string) $row['point_id'] : '',
            'CarrierId' => isset($row['carrier_id']) ? (int) $row['carrier_id'] : 0,
            'optionFieldValues' => array(),
            'displayLabel' => isset($row['display_label']) ? (string) $row['display_label'] : '',
        );
        $values = json_decode(isset($row['option_field_values']) ? (string) $row['option_field_values'] : '[]', true);
        if (is_array($values)) {
            $ref['optionFieldValues'] = $values;
        }
        $snapshot = json_decode(isset($row['point_snapshot']) ? (string) $row['point_snapshot'] : '', true);
        if (is_array($snapshot) && $snapshot) {
            $ref['pointSnapshot'] = $snapshot;
        }
        return $ref;
    }

    /**
     * Only {id:int, value:string} pairs survive — the adapter sends OptionFields as
     * [{Id,Value}], stored/returned in the contract's lowercase shape.
     *
     * @param mixed $raw
     * @return array
     */
    private function sanitize_option_field_values($raw)
    {
        $out = array();
        foreach (is_array($raw) ? $raw : array() as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $id = isset($entry['Id']) ? $entry['Id'] : (isset($entry['id']) ? $entry['id'] : null);
            if ($id === null) {
                continue;
            }
            $value = isset($entry['Value']) ? $entry['Value'] : (isset($entry['value']) ? $entry['value'] : '');
            $out[] = array('id' => (int) $id, 'value' => mb_substr(sanitize_text_field((string) $value), 0, 255));
        }
        return $out;
    }

    /**
     * Bounded, JSON-validated point snapshot — stored as a JSON string, or ''.
     *
     * @param mixed $raw decoded snapshot object from the mutation body
     * @return string
     */
    private function sanitize_point_snapshot($raw)
    {
        if (!is_array($raw) || !$raw) {
            return '';
        }
        $encoded = wp_json_encode($raw);
        if (!is_string($encoded) || strlen($encoded) > 16384) {
            return '';
        }
        return $encoded;
    }

    /**
     * Dual-write the legacy session scalars (§5.3 fallback window) — the same keys
     * ajax_set_pickup_point() writes, plus the no-underscore `shiptimizepickupextended`
     * spelling that checkout_init()/ajax_clear_pickup_session_data() operate on
     * (session-key drift in the shipped plugin), so both spellings agree whichever
     * code path reads them.
     *
     * @param string $pickup_id
     * @param string $label
     * @param string $extended
     * @param int $carrier_id
     */
    private function write_legacy_pickup_session($pickup_id, $label, $extended, $carrier_id)
    {
        WC()->session->set('shipping_pickup_id', $pickup_id);
        WooShiptimize::pickup_debug_log('write_legacy_pickup_session', array(
            'pickup_id'                => $pickup_id,
            'carrier_id_param'         => $carrier_id,
            'carrier_id_session_write' => (bool) $carrier_id,
            'stale_session_carrier_id' => $carrier_id ? null : WC()->session->get('shipping_carrier_id', ''),
        ));
        if ($carrier_id) {
            WC()->session->set('shipping_carrier_id', $carrier_id);
        }
        WC()->session->set('shipping_method', WC()->session->get('chosen_shipping_methods'));
        WC()->session->set('shipping_pickup_label', $label);
        WC()->session->set('shiptimize_pickup_extended', $extended);
        WC()->session->set('shiptimizepickupextended', $extended);
    }

    /**
     * Unset the legacy session scalars — both extended-info spellings (see
     * write_legacy_pickup_session).
     */
    private function unset_legacy_pickup_session()
    {
        WC()->session->__unset('shipping_pickup_id');
        WC()->session->__unset('shipping_pickup_label');
        WC()->session->__unset('shiptimize_pickup_extended');
        WC()->session->__unset('shiptimizepickupextended');
        WC()->session->__unset('shipping_carrier_id');
    }

    /**
     * Authoritative order-placement validation (map-widget spec §5.1) on the classic
     * checkout (`woocommerce_checkout_process`): a mandatory-pickup method requires a
     * persisted selection BOUND to the order's current carrier/method/destination —
     * presence alone is not validity. Client-side checks (widget or legacy JS) are
     * advisory UX; wc_add_notice(..., 'error') here blocks placement.
     *
     * Legacy window (§5.3 dual-write): when no sidecar row exists but a legacy pickup id
     * is present (POSTed hidden fields or the session scalars), the order passes — the
     * legacy flow never had context binding and must not break. The plain
     * no-selection-while-mandatory case for pickupbehaviour==1 stays with the shipped
     * checkout_validation() gate (woocommerce_after_checkout_validation) so the shopper
     * never sees two notices for one mistake; only service-level-mandatory methods
     * (which checkout_validation ignores) get the no-selection block here.
     *
     * NOTE: the Store-API/Block checkout does not fire this hook — a documented gap; the
     * shipped plugin has no server-side mandatory gate on Block checkout today either.
     */
    public function checkout_process_pickup_selection()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies its own checkout nonce before firing woocommerce_checkout_process
        $posted_method = isset($_POST['shipping_method']) ? wc_clean(wp_unslash($_POST['shipping_method'])) : array();
        $chosen = is_array($posted_method) ? (isset($posted_method[0]) ? $posted_method[0] : '') : (string) $posted_method;
        if (!$chosen && function_exists('WC') && WC()->session) {
            $session_chosen = WC()->session->get('chosen_shipping_methods');
            $chosen = isset($session_chosen[0]) ? $session_chosen[0] : '';
        }
        if (!$chosen || stripos($chosen, 'shiptimize') === false) {
            return;
        }

        $meta = $this->resolve_pickup_meta_for_method($chosen);
        if (!$meta || !$meta['has_pickup'] || !$meta['mandatory']) {
            return; // optional/disabled pickup never blocks placement
        }

        $stored = (function_exists('WC') && WC()->session) ? WC()->session->get(self::PICKUP_SELECTION_SESSION_KEY) : null;
        $stored = is_array($stored) ? $stored : null;

        if ($stored === null) {
            // Legacy-frontend compatibility (§5.3): the POSTed hidden fields or the
            // legacy session scalars carry the selection.
            $legacy_id = '';
            if (!empty($_POST['shipping_pickup_id'])) {
                $legacy_id = sanitize_text_field(wp_unslash($_POST['shipping_pickup_id']));
            } elseif (!empty($_POST['shiptimizepickup'])) {
                $legacy_id = sanitize_text_field(wp_unslash($_POST['shiptimizepickup']));
            } elseif (function_exists('WC') && WC()->session && WC()->session->get('shipping_pickup_id')) {
                $legacy_id = (string) WC()->session->get('shipping_pickup_id');
            }
            if ($legacy_id !== '') {
                return;
            }
            if (!$meta['mandatory_via_service_level']) {
                return; // checkout_validation() blocks this case with the translated message
            }
        }

        $ship_to_different = !empty($_POST['ship_to_different_address']);
        $postcode = $ship_to_different && isset($_POST['shipping_postcode'])
            ? $_POST['shipping_postcode']
            : (isset($_POST['billing_postcode']) ? $_POST['billing_postcode'] : '');
        $country = $ship_to_different && isset($_POST['shipping_country'])
            ? $_POST['shipping_country']
            : (isset($_POST['billing_country']) ? $_POST['billing_country'] : '');
        // phpcs:enable

        require_once SHIPTIMIZE_PLUGIN_PATH.'/includes/core/class-shiptimize-pickup-selection-guard.php';
        $guard = new ShiptimizePickupSelectionGuard();
        $error = $guard->validateForOrder($stored, array(
            'mandatory' => true,
            'carrier_id' => $meta['carrier_id'],
            'method_code' => $chosen,
            'postcode' => sanitize_text_field(wp_unslash($postcode)),
            'country' => sanitize_text_field(wp_unslash($country)),
            // Required MapFields ids arrive with the carrier sync later; empty = skip.
            'required_field_ids' => array(),
        ));

        if ($error !== null) {
            wc_add_notice($error, 'error');
        }
    }

    /**
     * Resolve the pickup meta the order gate needs from this shop's REAL sources: the
     * carrier list (`shiptimize_carriers` option → is_carrier_pickup_able) and the
     * per-instance method settings (get_settings_from_shipping_method_id — flat/free/wbs
     * aware, so instance overrides can never be shadowed by another variant). Mandatory
     * follows the same hierarchy check_if_has_pickup_safe() uses: a non-empty
     * service_level first (is_service_level_pickup_able() against the carrier's own
     * IsPickup data, other service levels hide pickup), then the pickupbehaviour setting
     * (0 optional / 1 mandatory / 2 impossible).
     *
     * @param string $shipping_method the chosen method string, e.g. shipping_shiptimize_74:3
     * @return array|null ['carrier_id'=>int,'has_pickup'=>bool,'mandatory'=>bool,'mandatory_via_service_level'=>bool]
     */
    private function resolve_pickup_meta_for_method($shipping_method)
    {
        $matches = array();
        preg_match("/shipping_shiptimize_([0-9]+)[a-z0-9\_]*\:?([0-9]*)?/", $shipping_method, $matches);
        if (empty($matches)) {
            return null;
        }
        $carrier_id = (int) $matches[1];

        $carrier = $this->get_shiptimize_carrier($shipping_method);
        $has_pickup = $carrier ? self::is_carrier_pickup_able($carrier) : false;
        $mandatory = false;
        $via_service_level = false;

        if ($has_pickup) {
            $settings = $this->get_settings_from_shipping_method_id($shipping_method);

            if ( ( defined( 'GLSDK_BRAND' ) && defined( 'SHIPTIMIZE_BRAND' ) && SHIPTIMIZE_BRAND === GLSDK_BRAND ) && is_array($settings) && isset($settings['service_level']) && $settings['service_level'] !== '') {
                if (self::is_service_level_pickup_able($carrier, $settings['service_level'])) {
                    $mandatory = true;
                    $via_service_level = true;
                } else {
                    // Other service levels hide pickup entirely (check_if_has_pickup_safe)
                    $has_pickup = false;
                }
            } elseif (is_array($settings) && isset($settings['pickupbehaviour'])) {
                // 1 = mandatory, 0 = optional, 2 = impossible (same literals as checkout_validation)
                if (intval($settings['pickupbehaviour']) === 1) {
                    $mandatory = true;
                } elseif (intval($settings['pickupbehaviour']) === 2) {
                    $has_pickup = false;
                }
            }
        }

        return array(
            'carrier_id' => $carrier_id,
            'has_pickup' => $has_pickup,
            'mandatory' => $mandatory,
            'mandatory_via_service_level' => $via_service_level,
        );
    }

    /**
     * Get checkout address data independently of theme
     * Returns shipping and billing address data with country validation
     */
    public function ajax_get_checkout_address()
    {
        // Try strict nonce first; fall back to cart-active gate for users on stale-cached JS.
        $nonce = isset( $_REQUEST['shiptimize_nonce'] ) ? sanitize_key( wp_unslash( $_REQUEST['shiptimize_nonce'] ) ) : '';
        if ( $nonce ) {
            if ( ! wp_verify_nonce( $nonce, 'shiptimize_nonce' ) ) {
                wp_send_json_error( [ 'code' => 403 ], 403 );
                return;
            }
        } elseif ( ! WC()->cart || WC()->cart->is_empty() ) {
            wp_send_json_error( [ 'code' => 403 ], 403 );
            return;
        }

        try {
            // Check if WooCommerce is available
            if (!function_exists('WC') || !WC()->customer) {
                wp_send_json_error(['error' => 'WooCommerce not available', 'code' => 500]);
                return;
            }

            $customer = WC()->customer;

            // Get shipping address data
            $shipping_address = [
                'country' => $customer->get_shipping_country(),
                'state' => $customer->get_shipping_state(),
                'city' => $customer->get_shipping_city(),
                'postcode' => $customer->get_shipping_postcode(),
                'address_1' => $customer->get_shipping_address_1(),
                'address_2' => $customer->get_shipping_address_2(),
                'first_name' => $customer->get_shipping_first_name(),
                'last_name' => $customer->get_shipping_last_name(),
                'company' => $customer->get_shipping_company()
            ];

            // Get billing address data
            $billing_address = [
                'country' => $customer->get_billing_country(),
                'state' => $customer->get_billing_state(),
                'city' => $customer->get_billing_city(),
                'postcode' => $customer->get_billing_postcode(),
                'address_1' => $customer->get_billing_address_1(),
                'address_2' => $customer->get_billing_address_2(),
                'first_name' => $customer->get_billing_first_name(),
                'last_name' => $customer->get_billing_last_name(),
                'company' => $customer->get_billing_company(),
                'email' => $customer->get_billing_email(),
                'phone' => $customer->get_billing_phone()
            ];

            // Apply country validation logic
            $validated_country = '';
            if (!empty($shipping_address['country'])) {
                $validated_country = $shipping_address['country'];
            } elseif (!empty($billing_address['country'])) {
                $validated_country = $billing_address['country'];
            }

            // Get country name if we have a code
            $country_name = '';
            if (!empty($validated_country) && function_exists('WC')) {
                $countries = WC()->countries->get_countries();
                $country_name = isset($countries[$validated_country]) ? $countries[$validated_country] : '';
            }

            $response = [
                'shipping_address' => $shipping_address,
                'billing_address' => $billing_address,
                'validated_country' => [
                    'code' => $validated_country,
                    'name' => $country_name
                ],
                'timestamp' => current_time('timestamp')
            ];

            wp_send_json_success($response);

        } catch (Exception $e) {
            wp_send_json_error(['error' => $e->getMessage(), 'code' => 500]);
        }
    }

    public function loadWeightBasedCarrier( $carrier ) {
        $class_name = $this->get_class_name_for_carrier( $carrier ) . 'Weight';
        if ( ! class_exists( $class_name ) ) {
            if ( ! class_exists( 'ShiptimizeBaseWeightBased' ) ) {
                require_once __DIR__ . '/class-shiptimize-base-weight.php';
            }
            class_alias( 'ShiptimizeBaseWeightBased', $class_name );
        }
    }

    /**
     *  We detect if pickup is available client side so we need to know which shipping methods allow it
     */
    public function script_carriers_with_pickup  ( ) {
        global $shiptimize;


        if(get_option('shiptimize_pickupdisable')){
            return;
        }
        // Prefer the key provided by the platform via /carriers OtherInfo (Type=1).
        // Fall back to the manually entered key in plugin settings.
        $maps_key = self::google_maps_browser_key();
        // Built via output buffering, then handed to wp_add_inline_script() rather than
        // printed inside a raw <script> tag — WordPress.org Guideline 8 prohibits the
        // latter (see the class docblock); this keeps that fix while still allowing the
        // same PHP-interpolated-JS authoring style as the rest of this block.
        ob_start();
        ?>
            var shiptimize_maps_key = '<?php echo esc_js( $maps_key ) ?>';
            var SHIPTIMIZE_PLUGIN_URL = '<?php echo esc_js(SHIPTIMIZE_PLUGIN_URL )?>';
            <?php
            // Google Maps option. Only for the new pickup widget (the legacy script does not read
            // it), only on the cart and the checkout page (classic or Block), not on the
            // order-received / order-pay endpoints, and only when a valid browser key is set and
            // at least one feature is on. JSON with HTML-safe flags, never concatenation.
            $stz_google_maps = ( WooShiptimize::use_new_pickup_widget()
                && function_exists( 'is_checkout' ) && function_exists( 'is_cart' )
                && ( is_checkout() || is_cart() )
                && ! ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) )
                ? self::google_maps_checkout_config() : null;
            $stz_google_maps_json = $stz_google_maps
                ? wp_json_encode( $stz_google_maps, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT )
                : false;
            if ( $stz_google_maps_json ) {
                echo 'var shiptimize_google_maps = ' . $stz_google_maps_json . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with JSON_HEX_TAG|AMP|APOS|QUOT
            }
            ?>
            <?php
            // Metrics (§telemetry). Same-origin: admin-ajax on THIS shop, never a Shiptimize
            // host. Empty url when the merchant has metrics off, which the widget reads as
            // "no sink" and stays inert.
            //
            // Restricted to cart and checkout ON PURPOSE. This hook runs on wp_footer for every
            // front-end page, and publishing a write-endpoint guard on pages that are crawled,
            // archived and full-page cached is how a "temporary" token becomes a permanent one.
            $stz_metrics_on = ( 'yes' === get_option( 'shiptimize_metrics_enabled', 'no' ) )
                && function_exists( 'is_checkout' ) && ( is_checkout() || is_cart() );
            ?>
            var shiptimize_metrics_enabled = <?php echo $stz_metrics_on ? 1 : 0; ?>;
            var shiptimize_ajax_metrics = '<?php echo $stz_metrics_on ? esc_js( admin_url( 'admin-ajax.php?action=shiptimize_metrics' ) ) : ''; ?>';
            var shiptimize_metrics_token = '<?php echo $stz_metrics_on ? esc_js( wp_create_nonce( 'shiptimize_metrics' ) ) : ''; ?>';
            var shiptimize_icon_folder = SHIPTIMIZE_PLUGIN_URL +'/assets/images/markers/';
            var shiptimize_no_points_found = '<?php echo esc_js($shiptimize->__("No pickup points returned by the carrier for this address")) ?>';
            var shiptimize_no_search_criteria = '<?php echo esc_js($shiptimize->__("We couldn't read your address automatically. Type a postcode or city above and press search to find nearby pickup points.")) ?>';
            var shiptimize_displaying = '<?php echo esc_js($shiptimize->__("Displaying")) ?>';

            var shiptimize_distance = '<?php echo esc_js($shiptimize->__("Distance")) ?>';
            var shiptimize_the = '<?php echo esc_js($shiptimize->__("The")) ?>';
            var shiptimize_closest = '<?php echo esc_js($shiptimize->__("Closest")) ?>';
            var shiptimize_meter = '<?php echo esc_js($shiptimize->__("Meter")) ?>';

            var shiptimize_select = '<?php echo esc_js($shiptimize->__("Select")) ?>';
            var shiptimize_selected = '<?php echo esc_js($shiptimize->__("Selected")) ?>';
            var shiptimize_choose_pickup_location = '<?php echo esc_js($shiptimize->__("Choose Pickup Location")) ?>';
            var shiptimize_search = '<?php echo esc_js($shiptimize->__("Search")) ?>';

            var shiptimize_monday = '<?php echo esc_js($shiptimize->__("Monday")) ?>';
            var shiptimize_tuesday = '<?php echo esc_js($shiptimize->__("Tuesday")) ?>';
            var shiptimize_wednesday = '<?php echo esc_js($shiptimize->__("Wednesday")) ?>';
            var shiptimize_thursday = '<?php echo esc_js($shiptimize->__("Thursday")) ?>';
            var shiptimize_friday = '<?php echo esc_js($shiptimize->__("Friday")) ?>';
            var shiptimize_saturday = '<?php echo esc_js($shiptimize->__("Saturday")) ?>';
            var shiptimize_sunday = '<?php echo esc_js($shiptimize->__("Sunday")) ?>';

            var shiptimize_mandatory_point = '<?php echo esc_js($shiptimize->__("mandatorypointmsg")) ?>';
            var shiptimize_map = '<?php echo esc_js($shiptimize->__("Map")) ?>';
            var shiptimize_list = '<?php echo esc_js($shiptimize->__("List")) ?>';
            var shiptimize_no_results = '<?php echo esc_js($shiptimize->__("Could not geolocate your address, please confirm that the address is correct")) ?>';
            var shiptimize_address_required = '<?php echo esc_js($shiptimize->__("Please fill in all required address fields before selecting a pickup location")) ?>';
            var shiptimize_error_points     = '<?php echo esc_js($shiptimize->__("Something went wrong while searching for pickup points. Please verify your address or try again.")) ?>';
            var shiptimize_error_no_points  = '<?php echo esc_js($shiptimize->__("No pickup points found for the provided address.")) ?>';
            var shiptimize_selected_pickup  = '<?php echo esc_js($shiptimize->__("Selected Pickup")) ?>';

            // Strings the rebuilt pickup map added. They go through the same $shiptimize->__()
            // as every label above, so they resolve from the same core/lang dictionaries and
            // need no separate translation route. One object rather than one var per string:
            // the list is long enough that keeping 28 more globals aligned by hand across
            // three plugins is how one of them silently drifts.
            <?php
            // Printed unquoted because it is a JSON object. wp_json_encode returns false on
            // malformed UTF-8 in a dictionary, and `var x = ;` would break this whole script
            // block — so the fallback is an empty object, never an empty string.
            $shiptimize_map_labels = wp_json_encode( array(
                'away' => $shiptimize->__('away'),
                'close' => $shiptimize->__('Close'),
                'closed' => $shiptimize->__('Closed'),
                'closest' => $shiptimize->__('closestbadge'),
                'collapse_list' => $shiptimize->__('Collapse the list'),
                'confirm_pickup' => $shiptimize->__('Confirm selection'),
                'deselect_question' => $shiptimize->__('Unselect this pickup point?'),
                'drag_origin' => $shiptimize->__('Drag to search somewhere else'),
                'street_view' => $shiptimize->__('Street View'),
                'close_street_view' => $shiptimize->__('Close Street View'),
                'route_line' => $shiptimize->__('Walking route'),
                'drop_pin' => $shiptimize->__('Drop a pin'),
                'expand_list' => $shiptimize->__('Show more of the list'),
                'geo_denied' => $shiptimize->__('Location access is blocked. Allow it in your browser, or type a postcode above.'),
                'geo_timeout' => $shiptimize->__('Getting your location took too long. Try again, or type a postcode above.'),
                'geo_unavailable' => $shiptimize->__('We could not get your location. Type a postcode above instead.'),
                'geo_unsupported' => $shiptimize->__('Your browser cannot share your location on this page. Type a postcode above instead.'),
                'hide_hours' => $shiptimize->__('Hide hours'),
                'keep_selection' => $shiptimize->__('Keep it'),
                'loading_points' => $shiptimize->__('Loading pickup points...'),
                'min_walk' => $shiptimize->__('min walk'),
                'modal_title' => $shiptimize->__('Select a pickup point'),
                'my_location' => $shiptimize->__('Your location'),
                'name' => $shiptimize->__('Name'),
                'near' => $shiptimize->__('Displaying'),
                'no_search_criteria' => $shiptimize->__('We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.'),
                'of' => $shiptimize->__('of'),
                'open_weekend' => $shiptimize->__('Open weekend'),
                'pickup_points' => $shiptimize->__('pickup points'),
                'pin_hint' => $shiptimize->__('Tap the map to search that spot'),
                'point_type' => $shiptimize->__('Point type'),
                'point_type_default' => $shiptimize->__('Pickup point'),
                'recent_pickups' => $shiptimize->__('Recently used'),
                'refine' => $shiptimize->__('search or move the map to refine'),
                'remove' => $shiptimize->__('Remove'),
                'searching' => $shiptimize->__('Searching…'),
                'show_hours' => $shiptimize->__('Show hours'),
                'show_list' => $shiptimize->__('Show the full list'),
                'try_again' => $shiptimize->__('Try again'),
                'type' => $shiptimize->__('Type'),
                'unselect' => $shiptimize->__('Unselect'),
                'updating' => $shiptimize->__('Updating…'),
                'use' => $shiptimize->__('Use'),
                'use_my_location' => $shiptimize->__('Use my location'),
                // The Directions link and the look panel (map type, labels, colours, style).
                'directions' => $shiptimize->__('Directions'),
                'map_look' => $shiptimize->__('Map style'),
                'look_type' => $shiptimize->__('Map type'),
                'look_map' => $shiptimize->__('Map'),
                'look_satellite' => $shiptimize->__('Satellite'),
                'look_terrain' => $shiptimize->__('Terrain'),
                'look_labels' => $shiptimize->__('Labels'),
                'look_colours' => $shiptimize->__('Colours'),
                'style_standard' => $shiptimize->__('Standard'),
                'style_clean' => $shiptimize->__('Clean'),
                'style_silver' => $shiptimize->__('Silver'),
                'style_retro' => $shiptimize->__('Retro'),
                'style_night' => $shiptimize->__('Night'),
            ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
            ?>
            var shiptimize_map_labels = <?php echo $shiptimize_map_labels ? $shiptimize_map_labels : '{}' ?>;
        <?php
        $js = ob_get_clean();
        wp_add_inline_script( 'shiptimize_script', $js, 'before' );
    }

    /**
     *
     * @param object $carrier - the carrier object as returned by the api
     * @return a class name for this carrier
     */
    private function get_class_name_for_carrier( $carrier ) {
        $clean_name = preg_replace('/[^a-zA-Z0-9]+/', '_', $carrier->Name);

        return 'ShiptimizeShipping' . $clean_name;
    }

    /**
     * If there is a shiptimize carrier associated with this rate_id return it
     */
    private function get_shiptimize_carrier_from_table_rates( $choosen_method, $order_id = '' ) {
        $results = array();
        preg_match( "/wc_table_rate_plus_([\d]*)/", $choosen_method, $results );

        if ( !empty( $results ) ) {
            $shiptimize_rates = get_option('shiptimize_table_rate_shipping_plus');

            if( ! isset( $shiptimize_rates[ $results[1] ] ) ){
                return;
            }

            $selected_rate = $shiptimize_rates[ $results[1] ];

            if( $order_id ){
                ##Reseno
                $order = wc_get_order( $order_id ); // returns WC_Order object.
                $order->update_meta_data( 'shiptimize_carrier', wp_json_encode($selected_rate) );
                $order->update_meta_data( 'table_rate_plus_rate_id', $results[1] );

                $order->save();

            }

            $carriers  = json_decode ( get_option( 'shiptimize_carriers' ) );
            foreach( $carriers as $carrier ) {
                if($carrier->Id == $selected_rate['carrier_id']){
                    return $carrier;
                }
            }
        }
    }

    /**
     * Determine the carrier for this order which can be:
     *  + An instance of one of our methods
     *  + Determined by association if belongs to a different plugin
     *
     *   @param string $choosen_method - the method id choosen by the user
     *   @param int $orderid - optional - the order for which we are requesting this info
     */
    public function get_shiptimize_carrier($choosen_method, $order_id ='') {
        WooShiptimize::log('choosen_method ' . $choosen_method);

        if(stripos($choosen_method, 'table_rate_plus')) {
            return $this->get_shiptimize_carrier_from_table_rates($choosen_method, $order_id);
        }

        if(! stripos($choosen_method, 'shiptimize') ){
            return;
        }

        $method_parts = explode( ':' , $choosen_method );
        $method_id = $method_parts[0];

        $carriers  = json_decode ( get_option( 'shiptimize_carriers' ) );

        foreach($carriers as $carrier){
            $shiptimize_method_id = $this->get_shipping_method_id($carrier);
            if( $shiptimize_method_id == $method_id || $shiptimize_method_id . '_weight' == $method_id ||  $shiptimize_method_id . '_free' == $method_id ){
                return $carrier;
            }
        }

    }

    /**
     * Get a unique id for woo
     * @param object $carrier - the carrier object as returned by the api
     * @return string - an id for this carrier
     */
    private function get_shipping_method_id( $carrier ) {
        return 'shipping_shiptimize_'.$carrier->Id;
    }

    /**
     * Return a list of shipping methods present in this shop
     * remember to include checks for any plugin integration we support
     */
    static function get_shipping_methods() {
        $zones = WC_Shipping_Zones::get_zones();

        $methods = array();
        foreach ($zones as $zone) {
            $woomethods = $zone['shipping_methods'];
            foreach($woomethods as $id => $woomethod) {
                $title = $woomethod->get_title() ?: $woomethod->method_title;

                // WBS (weight-based) methods store their display name in WBS's own
                // config option rather than in the standard WC instance settings that
                // the generated class reads from. Read it directly so Rulebook always
                // receives the name the shop admin typed, not the class-level default.
                if ($woomethod->instance_id && stripos($woomethod->id, '_weight') !== false) {
                    $wbs_st     = get_option('wbs_' . $woomethod->instance_id . '_shiptimize', array());
                    $wbs_config = get_option('wbs_' . $woomethod->instance_id . '_config', array());
                    $wbs_title  = !empty($wbs_st['title'])     ? $wbs_st['title']
                                : (!empty($wbs_config['title']) ? $wbs_config['title']
                                : (!empty($wbs_config['name'])  ? $wbs_config['name'] : ''));
                    if ($wbs_title) {
                        $title = $wbs_title;
                    }
                }

                array_push($methods, array(
                    'id'    => $woomethod->id . '_' . $woomethod->instance_id,
                    'title' => $zone['zone_name'] . ' > ' . $title,
                ));
            }
        }
        return wp_json_encode($methods);
    }
}
