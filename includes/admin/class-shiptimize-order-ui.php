<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

use Automattic\WooCommerce\Utilities\OrderUtil;

require_once(SHIPTIMIZE_PLUGIN_PATH.'/includes/class-woo-shiptimize-order.php');
// Only include WooCommerce's bootstrap if it lives in the conventional location; never assume
// the folder exists. include_once dedupes against WooCommerce's own load.
if ( file_exists( WP_PLUGIN_DIR . '/woocommerce/woocommerce.php' ) ) {
    include_once( WP_PLUGIN_DIR . '/woocommerce/woocommerce.php' );
}

/**
 * this class handles the ui actions for order management
 *
 *
 * @package shiptimize.admin
 * @since   1.0.0
 */
class ShiptimizeOrderUI {

    public function __construct() {
        $this->add_filters();
        $this->add_actions();

        //  // Strip CallbackURL from query args after redirects
        // add_filter('removable_query_args', function($args) {
        //     $args[] = 'CallbackURL';
        //     return $args;
        // });

    }

    /**
     * adds columns to the order view
     * adds buttons to export to shiptimize
     * https://codex.wordpress.org/Plugin_API/Filter_Reference/manage_edit-post_type_columns
     * columns available since wp 3.1
     *
     * @return void
     */
    public function add_filters(){

        if (class_exists('Automattic\WooCommerce\Utilities\OrderUtil') && OrderUtil::custom_orders_table_usage_is_enabled()) {
            add_filter( 'manage_woocommerce_page_wc-orders_columns', array($this,'order_columns') );
            add_filter( 'posts_join', array($this, 'query_filter_order_status_join') );
            add_filter( 'posts_where', array($this, 'query_filter_order_status_where') );
            add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $this, 'register_bulk_export' ) );
            add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( $this, 'handle_bulk' ), 10, 3 );
        } else {
            add_filter( 'manage_edit-shop_order_columns', array($this,'order_columns') );
            add_filter( 'posts_join', array($this, 'query_filter_order_status_join') );
            add_filter( 'posts_where', array($this, 'query_filter_order_status_where') );
            add_filter( 'bulk_actions-edit-shop_order', array( $this, 'register_bulk_export' ) );
            add_filter( 'handle_bulk_actions-edit-shop_order', array( $this, 'handle_bulk' ), 10, 3 );
        }

    }

    /**
     * WP actions for the order ui
     * @return void
     */
    public function add_actions(){

        if (class_exists('Automattic\WooCommerce\Utilities\OrderUtil') && OrderUtil::custom_orders_table_usage_is_enabled()) {
            add_action( 'manage_woocommerce_page_wc-orders_custom_column', array($this,'order_column_values_hpos'),25,2);
            add_action( 'restrict_manage_posts' , array($this, 'action_filter_order_status') );
            // add_action( 'admin_head', array( $this, 'custom_js_to_head') );
            add_action( 'admin_init', array($this, 'admin_init'));
            add_action( 'wp_ajax_shiptimize_print_label', array($this, 'ajax_print_label') );
            add_action( 'wp_ajax_shiptimize_label_status', array($this, 'ajax_monitor_label_status') );

            add_action( 'woocommerce_order_actions', array($this, 'add_reset_export_action') );
            add_action( 'woocommerce_order_action_shiptimize_reset_export', array($this, 'process_reset_export') );
        }else{
            add_action( 'manage_shop_order_posts_custom_column', array($this,'order_column_values'));
            add_action( 'restrict_manage_posts' , array($this, 'action_filter_order_status') );
            // add_action( 'admin_head', array( $this, 'custom_js_to_head'));
            add_action( 'admin_init', array($this, 'admin_init'));
            add_action( 'wp_ajax_shiptimize_print_label', array($this, 'ajax_print_label') );
            add_action( 'wp_ajax_shiptimize_label_status', array($this, 'ajax_monitor_label_status') );
            add_action( 'woocommerce_order_actions', array($this, 'add_reset_export_action') );
            add_action( 'woocommerce_order_action_shiptimize_reset_export', array($this, 'process_reset_export') );
        }

               // ✅ Only inject JS on Orders list or single order edit
            add_action( 'current_screen', function($screen) {
            if ($screen && in_array($screen->id, ['woocommerce_page_wc-orders', 'edit-shop_order', 'shop_order'])) {
                add_action( 'admin_head', array($this, 'custom_js_to_head') );
            }
         });

    }

public function ajax_print_label() {
    global $shiptimize, $current_user;
    $orderid = isset($_POST['orderid']) ? absint($_POST['orderid']) : 0;

    // Nonce
    $nonce_valid = false;
    if (isset($_POST['nonce'])) {
        $nonce_val = sanitize_key( wp_unslash( $_POST['nonce'] ) );
        if (wp_verify_nonce($nonce_val, 'label_print_nonce_' . $orderid) ||
            wp_verify_nonce($nonce_val, 'label_print_nonce')) {
            $nonce_valid = true;
        }
    }
    if (!$nonce_valid) {
        wp_send_json_error(['errors' => ['Invalid security token']], 403);
    }

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(['errors' => ['Insufficient permissions']], 403);
    }

    if (!$orderid) {
        wp_send_json_error(['errors' => ['No order ID provided']], 400);
    }

    $wc_order = wc_get_order($orderid);
    if (!$wc_order) {
        wp_send_json_error(['errors' => ["Order #$orderid not found"]], 404);
    }

    try {
        $result = WooShiptimizeOrder::print_label([$orderid]);

        // normalize array/object -> always an object for frontend
        if (is_array($result)) {
            if (!empty($result['errors'])) {
                wp_send_json_error(['errors' => (array) $result['errors']], 200);
            }
            wp_send_json($result);

        }

        // object
        if (is_object($result)) {
            // If API wrapper returns httpCode etc, still send it as success
            wp_send_json($result);

        }

        // fallback
        wp_send_json_error(['errors' => ['Unexpected response type']], 500);

    } catch (\Throwable $e) {
        wp_send_json_error(['errors' => ['Failed to process label: ' . $e->getMessage()]], 500);
    }
}

public function ajax_monitor_label_status() {
    global $shiptimize, $current_user;
    $callbackurl = isset($_POST['callbackUrl']) ? esc_url_raw( wp_unslash( $_POST['callbackUrl'] ) ) : '';

    if (!$callbackurl) {
        wp_send_json_error(['errors' => ['Missing callbackUrl']], 400);
    }
    
    if (
        !isset($_POST['nonce']) ||
        !wp_verify_nonce(sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'label_print_nonce') ||
        !current_user_can('manage_woocommerce')
    ) {
        wp_send_json_error(['errors' => ['Insufficient permissions']], 403);
    }
    
    $response = WooShiptimize::get_api()->monitor_label_status($callbackurl);

    if (!is_object($response) || !isset($response->response) || !is_object($response->response)) {
        wp_send_json_error(['errors' => ['Invalid API response']], 502);
    }

    if (isset($response->response->Finished) && $response->response->Finished == 100) {

        // ✅ Handle LabelPDF server-side instead of sending blob to browser
        if (isset($response->response->LabelPDF) && !empty($response->response->LabelPDF)) {
            $pdf_content = base64_decode($response->response->LabelPDF);
            $filename    = 'shiptimize_label_' . time() . '.pdf';
            $upload      = wp_upload_bits( $filename, null, $pdf_content );

            if ( empty( $upload['error'] ) ) {
                $file_path = $upload['file'];
                $file_url  = $upload['url'];

                // Replace deprecated LabelFile with our own local URL
                $response->response->LabelFile = $file_url;

                // Schedule temp file cleanup after 1 hour
                wp_schedule_single_event(
                    time() + 3600,
                    'shiptimize_delete_temp_label',
                    array($file_path)
                );
            } else {
                WooShiptimize::log( "bulk_print_label: failed to save label PDF — {$upload['error']}", true );
            }
        }

        if (isset($response->response->ClientReferenceCodeList)) {
            foreach ($response->response->ClientReferenceCodeList as $labelresult) {
                $shopItemId = isset($labelresult->ShopItemId) ? $labelresult->ShopItemId : null;
                if (!$shopItemId) { continue; }

                $order   = new WooShiptimizeOrder($shopItemId);
                $status  = ShiptimizeOrder::$LABEL_STATUS_NOT_REQUESTED;
                $msg     = '';
                $labelurl = '';
                $errId   = isset($labelresult->Error->Id)   ? (int)    $labelresult->Error->Id   : 999;
                $errInfo = isset($labelresult->Error->Info) ? (string) $labelresult->Error->Info : 'Unknown error';

                if ($errId === 0) {
                    $status   = ShiptimizeOrder::$LABEL_STATUS_PRINTED;
                    $labelurl = isset($response->response->LabelFile) ? $response->response->LabelFile : '';
                    $msg      = $shiptimize->translate('labelprinted');

                    if (isset($labelresult->TrackingUrl)) {
                        $order->set_tracking_id($labelresult->TrackingId, $labelresult->TrackingUrl);
                    } elseif (isset($labelresult->TrackingId)) {
                        $order->set_tracking_id($labelresult->TrackingId);
                    }
                } else {
                    $status = ShiptimizeOrder::$LABEL_STATUS_ERROR;
                    $msg    = $errInfo;
                }

                $order_meta          = $order->get_order_meta();
                $msg                 = $order_meta->message . $msg;
                $labelresult->message = $msg;
                $order->set_label_meta($shopItemId, $status, $labelurl, $msg);
            }
        }
    }

    // Always strip blob and rawBody before sending to browser
    unset($response->response->LabelPDF);
    unset($response->rawBody);

    wp_send_json($response);
}


    /**
     * if shiptimize_action is set to export-all then export all not already set as successfully exported
     *
     * @return mixed an object describing the success of the export
     */
    public function admin_init() {
        global $shiptimize;

        $shiptimize_export = sanitize_key( wp_unslash( $_GET['shiptimize_action'] ?? '' ) );

        if ( ! $shiptimize_export ) {
            return;
        }

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html( $shiptimize->translate( 'You do not have permission to perform this action.' ) ), 403 );
        }

        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'shiptimize_export_action' ) ) {
            wp_die( esc_html( $shiptimize->translate( 'Security check failed.' ) ), 403 );
        }

        switch ($shiptimize_export) {
            case 'export-all':
                return WooShiptimizeOrder::export_all();
            case 'export-this':
                $summary = WooShiptimizeOrder::export( array( absint( isset( $_GET['post'] ) ? wp_unslash( $_GET['post'] ) : 0 ) ) );
                wp_safe_redirect( WooShiptimizeOrder::get_redirect_from_summary( $summary ) );
                exit;
            default:
                break;
        }
    }



    /**
     * Adds filters to select specific order status
     *
     */
    public function action_filter_order_status() {
        global $shiptimize;

        $type   = isset( $_GET['post_type'] ) ? sanitize_text_field( wp_unslash( $_GET['post_type'] ) ) : 'post'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin list table filter, no nonce needed
        $status = isset( $_GET['shiptimize_status'] ) ? sanitize_text_field( wp_unslash( $_GET['shiptimize_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin list table filter, no nonce needed
        if( $type == 'shop_order' ) {
            ?>
            <span class='shitpimize-status-filter'>
        <select name='shiptimize_status'>
          <option value=''> <?php echo esc_html($shiptimize->translate('All')) ?> </option>
          <?php foreach(WooShiptimizeOrder::$status_text as $id => $status_text) { ?>
              <option value="<?php echo esc_attr($id)?>" <?php echo esc_html($status == $id ? 'selected' :'' )?>> <?php echo esc_html($status_text) ?> </option>
          <?php } ?>
        </select>
      </span>
            <?php
        }
    }

    public function notice_area () {
        echo "<div id=\"shiptimize_notices\"></div>";
    }

    /**
     * filter the orders by status
     *
     * @return string - the join to include shiptimize meta
     */
    public function query_filter_order_status_join( $join ) {
        global $pagenow, $wpdb;

        $type   = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : 'wc_orders'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin list table filter, no nonce needed
        $status = isset( $_GET['shiptimize_status'] ) ? sanitize_text_field( wp_unslash( $_GET['shiptimize_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin list table filter, no nonce needed
        if( $type == 'shop_order' && $status ){
            $join .= " LEFT JOIN {$wpdb->prefix}shiptimize on {$wpdb->prefix}shiptimize.id = {$wpdb->prefix}posts.ID ";
        }

        return $join;
    }

    /**
     * filter the posts if status is set
     */
    public function query_filter_order_status_where( $where ) {
        global $wpdb;

        $type   = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : 'wc_orders'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin list table filter, no nonce needed
        $status = isset( $_GET['shiptimize_status'] ) ? absint( $_GET['shiptimize_status'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin list table filter, no nonce needed
        if( $type == 'wc_orders' && $status ){
            $where .= $status != 1 ? ' AND ' .$wpdb->prefix.'shiptimize.status='.absint( $status ) : ' AND ' .$wpdb->prefix.'shiptimize.status is null' ;
        }

        return $where;
    }

    /**
     * add the column headers
     */
    public function order_columns( $columns ) {
        global $shiptimize;
        ;

        $new_columns = array();
        foreach($columns as $key => $column) {
            $new_columns[$key] = $columns[$key];
            if($key === 'order_date') {
                $new_columns['shiptimize_status'] = SHIPTIMIZE_BRAND . ' ' . $shiptimize->translate('shiptimizecolumntitle');
            }
        }
        return $new_columns;

    }

    /**
     * add the column values
     * https://codex.wordpress.org/Plugin_API/Action_Reference/manage_$post_type_posts_custom_column
     *
     * @param string column
     * @param int post_id
     */
    public function order_column_values_hpos($column_name, $order) {


        switch ($column_name) {
            case 'shiptimize_status':
                $order_meta = WooShiptimizeOrder::get_shipping_meta( $order->get_id() );
                echo wp_kses_post($this->get_status_icon($order_meta ? $order_meta : (object)array('id' => $order->get_id(), 'message' => '', 'status' => '')));
                break;
        }
    }

    public function order_column_values( $column ) {
        global $post;

        switch ($column) {
            case 'shiptimize_status':
                $order_meta = WooShiptimizeOrder::get_shipping_meta( $post->ID );
                echo wp_kses_post($this->get_status_icon($order_meta ? $order_meta : (object)array('id' => $post->ID, 'message' => '', 'status' => '')));
                break;
        }
    }

    /**
     * returns a representation of this status
     * @param mixed $order_meta- order metadata
     *
     * @returnstring containing the html representation of this order's status
     */
  
public function get_status_icon($order_meta){
    global $shiptimize;

    $class = '';
    $msgclass = '';

    // Default user-friendly message
    $message = $shiptimize->translate('Not Exported');

    if( $order_meta ) {
        // Check if the order has been exported by looking for specific indicators
        if (strpos((string)$order_meta->message, 'shiptimize API error') !== false || 
        strpos((string)$order_meta->message, 'Login Name') !== false ||
        strpos((string)$order_meta->message, 'must not be empty') !== false ||
        strpos((string)$order_meta->message, 'Different carrier selected by the api') !== false ||
        strpos((string)$order_meta->message, 'in item:') !== false ||
        strpos((string)$order_meta->message, 'Default to') !== false ||
        strpos((string)$order_meta->message, 'Exported') !== false
        ) {
            $message = $shiptimize->translate('Exported');
        } else {
            // Clean the message for user display - remove technical details
          $clean_message = $this->clean_status_message($order_meta->message);
            if (!empty($clean_message)) {
            // Show the cleaned message if meaningful; otherwise fallback to status word
            $message = $clean_message ?: $shiptimize->translate('Exported');
            } else {
            $message = $shiptimize->translate('Exported');
        }

        }

        if( strlen($message) > 100 ){
            $msgclass .= ' shiptimize-message-large';
        }

        switch ($order_meta->status) {
            case ShiptimizeOrder::$STATUS_EXPORTED_SUCCESSFULLY:
                $class = ' shiptimize-icon-success';
                $message = $shiptimize->translate('Exported');
                break;
            case ShiptimizeOrder::$STATUS_EXPORT_ERRORS:
                $class = ' shiptimize-icon-error';
                if ( ! empty( $order_meta->message ) ) {
                    $raw   = preg_replace( '/<br\s*\/?>/i', '|', $order_meta->message );
                    $lines = array_values( array_filter(
                        array_map( 'trim', explode( '|', wp_strip_all_tags( $raw ) ) ),
                        fn( $l ) => $l !== '' && $l !== 'Error:' && ! preg_match( '/^\d{2}\/\d{2}\s*-\s*$/', $l )
                    ) );
                    $error_detail = implode( '|', $lines );
                } else {
                    $error_detail = '';
                }
                $message = $shiptimize->translate('Export Error') . ( $error_detail ? '|' . $error_detail : '' );
                break;
            case ShiptimizeOrder::$STATUS_TEST_SUCCESSFUL:
                $class = ' shiptimize-icon-test-successful';
                $message = $shiptimize->translate('Test Successful');
                break;
            case ShiptimizeOrder::$LABEL_STATUS_PRINTED:
                $class = ' shiptimize-icon-print-printed';
                $message = $shiptimize->translate('Label Printed');
                break;

            case ShiptimizeOrder::$LABEL_STATUS_ERROR:
                $class = ' shiptimize-icon-print-error';
                $message = $shiptimize->translate('Label Error');
                break;

            case ShiptimizeOrder::$LABEL_STATUS_NOT_REQUESTED:
                $class = ' shiptimize-icon-print-notprinted';
                $message = $shiptimize->translate('Label Not Requested');
                break;

            default: //Not exported or no status
                $class .= ' shiptimize-icon-not-exported';
                $message = $shiptimize->translate('Not Exported');
        }

    } else {
        $class .= ' shiptimize-icon-not-exported';
    }

    $tracking_id = $this->visible_tracking_id( isset( $order_meta->id ) ? $order_meta->id : 0 );
    // Only LABEL_STATUS_ERROR was excluded here originally, so a re-export that fails
    // (STATUS_EXPORT_ERRORS) while the order still carries a tracking_id meta value from
    // an earlier, unrelated successful print would show "Label Printed" instead of the
    // export error — hiding a real problem from the merchant. Both error statuses must
    // block the override, not just the label-specific one.
    $current_status  = isset( $order_meta->status ) ? (int) $order_meta->status : null;
    $has_error_status = in_array( $current_status, array( ShiptimizeOrder::$LABEL_STATUS_ERROR, ShiptimizeOrder::$STATUS_EXPORT_ERRORS ), true );
    if ( $tracking_id !== '' && ! $has_error_status ) {
        $class = ' shiptimize-icon-print-printed';
        $message = $shiptimize->translate('Label Printed') . '|' . $tracking_id;
    }

    // Add pickup point info (this is user-relevant)
    if( isset($order_meta->pickup_label ) &&  $order_meta->pickup_label ){
        $message .= '<br/>' . $shiptimize->translate('Pickup Point') . ' - ' . $order_meta->pickup_label;
    }

    // Also append the option to create a label
        $btnlabellabel = $shiptimize->translate('printlabel');

$labelbtn = '
<span class="shiptimize-status shiptimize-tooltip-wrapper">
  <span class="shiptimize-tooltip-reference">
    <span
      role="button"
      tabindex="0"
      class="button shiptimize-icon shiptimize-btn-label-print"
      title="label"
      data-order-id="' . esc_attr($order_meta->id) . '"
    ></span>
  </span>
  <span class="shiptimize-tooltip-message">
    <span class="shiptimize-tooltip-message__arrow"></span>
    <span class="shiptimize-tooltip__inner">' . esc_html($btnlabellabel) . '</span>
  </span>
</span>';
   

        if (!is_null($message)) {
            $normalized = wp_strip_all_tags( preg_replace( '/<br\s*\/?>/i', '|', $message ) );
            $parts = array_values( array_filter( array_map( 'trim', explode( '|', $normalized ) ) ) );
            $title  = esc_html( array_shift( $parts ) );
            $detail = implode( '<br>', array_map( 'esc_html', $parts ) );

            $inner = '<strong class="shiptimize-tooltip__title">' . $title . '</strong>';
            if ( $detail ) {
                $inner .= '<span class="shiptimize-tooltip__detail">' . $detail . '</span>';
            }

            return '<span class="shiptimize-status shiptimize-tooltip-wrapper">
          <span class="shiptimize-tooltip-reference ' . esc_attr($msgclass) . '">
            <span id="shiptimize-label' . esc_attr($order_meta->id) . '" class="shiptimize-icon ' . esc_attr($class) . '"></span>
          </span>
          <span class="shiptimize-tooltip-message">
            <span class="shiptimize-tooltip-message__arrow"></span>
            <span class="shiptimize-tooltip__inner" id="shiptimize-tooltip' . esc_attr($order_meta->id) . '">' . $inner . '</span>
          </span>
        </span>' . $labelbtn;
        }

}

private function visible_tracking_id( $order_id ) {
    $order = wc_get_order( $order_id );
    if ( ! $order ) {
        return '';
    }
    $id = $order->get_meta( 'shiptimize_trackingid', true );
    if ( ! $id ) {
        $id = $order->get_meta( 'shiptimize_tracking_id', true );
    }
    return is_string( $id ) ? $id : '';
}

private function clean_status_message($raw_message) {
    if (empty($raw_message)) {
        return '';
    }

    $message = (string)$raw_message;

    // Normalize line breaks and HTML breaks to space
    $message = preg_replace('/<br\s*\/?>/i', ' ', $message);
    $message = str_replace(["\r", "\n"], ' ', $message);

    // Patterns to remove technical/debug details
    $patterns_to_remove = [
        '/\b\d{2}\/\d{2} -\b/i',                        // Date like 19/08 -
        '/Denmark address parsed[^<]*/i',               // Denmark address logs
        '/Street=\'[^\']*\'/i',                         // Street parsing
        '/Number=\'[^\']*\'/i',                         // Number parsing
        '/Extension=\'[^\']*\'/i',                      // Extension parsing
        '/shiptimize DEBUG[^<]*/i',                          // Debug logs
        '/API error[^<]*/i',                            // API error details
        '/Login Name[^<]*/i',                           // Login name errors
        '/Password[^<]*/i',                             // Password related errors
        '/must not be empty[^<]*/i',                    // Validation errors
        '/Error:?.*/i'                                  // Generic errors, from Error onwards
    ];

    foreach ($patterns_to_remove as $pattern) {
        $message = preg_replace($pattern, '', $message);
    }

    // Remove multiple spaces and trim
    $message = preg_replace('/\s+/', ' ', $message);
    $message = trim($message);

    // Simplify common success text
    if (stripos($message, 'exported') !== false) {
        return 'Exported';
    }

    // Return empty if nothing meaningful remains
    if (empty($message) || strlen($message) < 3) {
        return '';
    }

    // Limit message length for tooltip display
    return strlen($message) > 50 ? substr($message, 0, 50) . '...' : $message;
}

    /**
     * Adds an action to the bulk action menu
     *
     * @param array $bulk_actions - associative array of bulk actions
     * @return void
     */
    public function register_bulk_export($bulk_actions) {
        global $shiptimize;

        if ( ! defined( 'BPOST_CHECKOUT' ) ) {
            $bulk_actions['shiptimize_export'] = $shiptimize->translate( 'Export to' );
        }
        $bulk_actions['shiptimize_printlabel'] = $shiptimize->translate('printlabel');

        return $bulk_actions;
    }

    public function handle_bulk ($redirect_to, $doaction, $post_ids) {
        if( $doaction == 'shiptimize_export' ){
            return $this->bulk_export( $post_ids );
        }
        else if( $doaction == 'shiptimize_printlabel') {
            return $this->bulk_print_label ( $post_ids );
        }

        return $redirect_to;
    }

   public function bulk_print_label($post_ids) {
    global $shiptimize;
    $paged = absint( $_GET['paged'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination value used in an admin redirect.

    $summary = WooShiptimizeOrder::print_label($post_ids);

    # Too Many labels
    if ( isset( $summary->response->ErrorList ) && count( $summary->response->ErrorList ) > 0 && $summary->response->ErrorList[0]->Id ==  6 ) {
        return admin_url( "edit.php?post_type=shop_order&paged=" . $paged . '&Error=' . rawurlencode( $shiptimize->translate( 'multiorderlabelwarn' ) ) );
    }

    # Other high level errors
    if ( isset($summary->response->ErrorList) && count($summary->response->ErrorList) > 0 && $summary->response->ErrorList[0]->Id > 0 ) {
        return admin_url("edit.php?post_type=shop_order&paged=" . $paged . '&Error=' . rawurlencode( $summary->ErrorList[0]->Info ) );
    }

    if ( $summary->httpCode == 500 ){
        return admin_url("edit.php?post_type=shop_order&paged=" . $paged . '&Error=Fatal API error. Contact support with the order ids you just tried to print');
    }

    $urlString = '';

    if (isset($summary->orderresponse) && !isset($summary->response)) {
        $summary->response = $summary->orderresponse;
    }

    if (isset($summary->response)) {
       if (isset($summary->response->CallbackURL) && !isset($_GET['CallbackURL'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect URL check
    // Only add CallbackURL for the first redirect after printing
    $urlString .= '&CallbackURL=' . urlencode($summary->response->CallbackURL);
    }
        else if (isset($summary->Error) && $summary->Error->Id > 0) {
            $urlString .='&Error=' . $summary->Error->Info;
        }
        elseif (isset($summary->ErrorList))  {
            $errors = '';
            foreach($summary->ErrorList as $error) {
                $errors .= $error->Info . ' ';
            }
            $urlString .= '&Error=' . $errors;
        }
    }

    return admin_url("edit.php?post_type=shop_order&paged=" . $paged . $urlString);
}

    /**
     * Do the bulk export
     */
    public function bulk_export( $post_ids ) {
        $summary = WooShiptimizeOrder::export($post_ids);
        $urlString = '';
        $paged = absint( $_GET['paged'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination value used in an admin redirect.

        foreach((array)$summary as $key => $value) {
            if(!is_array($value)){
                $urlString .= '&shiptimize_' . $key . '=' . $value;
            }
        }

        return admin_url("edit.php?post_type=shop_order&paged=" . $paged . $urlString);
    }


public function custom_js_to_head() {
    global $shiptimize;

    ob_start();

    // Order screen behavior is attached to the enqueued admin bundle.
    ?>
var ajaxurl = '<?php echo esc_url(admin_url('admin-ajax.php')); ?>';
        
        // Global translations for the JavaScript file
        var shiptimize_label_request = '<?php echo esc_js($shiptimize->translate('requestinglabel')); ?>';
        var shiptimize_label_click = '<?php echo esc_js($shiptimize->translate('labelclick')); ?>';
        var shiptimize_label_label = '<?php echo esc_js($shiptimize->translate('label')); ?>';

        jQuery(document).on("click", ".shiptimize-btn-label-print", function (e) {
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();

        const orderId = jQuery(this).data("order-id");
        // console.log("🖨️ Print label clicked for order:", orderId);
        if (typeof st_wc_plugin !== "undefined" && typeof st_wc_plugin.printlabel === "function") {
            st_wc_plugin.printlabel(e, orderId);
            } else {
            console.error("shiptimize.printlabel not defined or not loaded");
         }
        return false;
            });

    
    <?php

    // These sanitized query arguments only render notices and construct links;
    // they do not authorize or perform a state change.
    // phpcs:disable WordPress.Security.NonceVerification.Recommended
    // Handle export message
    if(isset($_GET['shiptimize_nOrders'])){ // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin notice display
        $summary = (object)array(
            'n_success' => absint( $_GET['shiptimize_n_success'] ?? 0 ),
            'n_errors' => absint( $_GET['shiptimize_n_errors'] ?? 0 ),
            'login_url' => esc_url_raw( wp_unslash( $_GET['shiptimize_login_url'] ?? '' ) ),
            'nOrders' => absint( $_GET['shiptimize_nOrders'] ?? 0 ),
            'nInvalid' => absint( $_GET['shiptimize_nInvalid'] ?? 0 ),
            'message' => sanitize_text_field( wp_unslash( $_GET['shiptimize_message'] ?? '' ) )
        );
        $export_message = WooShiptimizeOrder::get_export_summary($summary);
    }

// Handle CallbackURL from bulk print label action
$callback_url = isset( $_GET['CallbackURL'] ) ? esc_url_raw( wp_unslash( $_GET['CallbackURL'] ) ) : '';
if ($callback_url) {
    $callback_url = esc_url_raw( urldecode($callback_url) );
    ?>
    (function() {
        // Clean CallbackURL from URL
        var cleanUrl = window.location.href.replace(/[?&]CallbackURL=[^&]*/g, '');
        if (cleanUrl.indexOf('?') === -1 && cleanUrl.indexOf('&') !== -1) {
            cleanUrl = cleanUrl.replace('&', '?');
        }
        window.history.replaceState({}, document.title, cleanUrl);
        
        // ✅ Wait for shiptimize to load, then start monitoring
        function waitForshiptimize(attempts) {
            attempts = attempts || 0;
            
            if (typeof shiptimize !== 'undefined' && typeof shiptimize.monitorLabelStatus === 'function') {
                var callbackUrl = '<?php echo esc_js($callback_url); ?>';
                
                // ✅ Show progress message in openLoader (NOT the clickable link yet)
                shiptimize.openLoader(shiptimize_label_request);
                
                // Start monitoring - this will update the progress and show clickable link if needed
                shiptimize.monitorLabelStatus(callbackUrl);
            } else {
                if (attempts < 50) {
                    setTimeout(function() {
                        waitForshiptimize(attempts + 1);
                    }, 100);
                }
            }
        }
        
        jQuery(document).ready(function() {
            waitForshiptimize();
        });
    })();

    <?php
}

    // Handle Error messages
    $error_message = sanitize_text_field( wp_unslash( $_GET['Error'] ?? '' ) );
    if ($error_message) {
        ?>
        jQuery(document).ready(function() {
            jQuery(".wp-header-end").before('<div class="notice notice-error is-dismissible"><p><?php echo esc_js($error_message); ?></p></div>');
        });
        
        <?php
    }

    // Handle Success messages
    $success_message = sanitize_text_field( wp_unslash( $_GET['Success'] ?? '' ) );
    if ($success_message) {
        ?>
        jQuery(document).ready(function() {
            jQuery(".wp-header-end").before('<div class="notice notice-success is-dismissible"><p><?php echo esc_js($success_message); ?></p></div>');
        });
        
        <?php
    }

    // Determine if this is a single order page
    $is_single_order = false;
    $single_order_id = null;

    if (isset($_GET['post']) && isset($_GET['action']) && $_GET['action'] === 'edit') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin page GET params for display only
        $screen = get_current_screen();
        if ($screen && $screen->id === 'shop_order') {
            $is_single_order = true;
            $single_order_id = absint($_GET['post']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin page GET param for display only
        }
    }

    if (!$is_single_order && isset($_GET['page']) && $_GET['page'] === 'wc-orders' && isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['id'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin page GET params for display only
        $is_single_order = true;
        $single_order_id = absint($_GET['id']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin page GET param for display only
    }
    // phpcs:enable WordPress.Security.NonceVerification.Recommended

    // Add export and print label buttons
    $export_url = $is_single_order
        ? add_query_arg( [
            'post_type'         => 'shop_order',
            'shiptimize_action' => 'export-this',
            'post'              => $single_order_id,
            '_wpnonce'          => wp_create_nonce( 'shiptimize_export_action' ),
          ], admin_url( 'edit.php' ) )
        : add_query_arg( [
            'post_type'         => 'shop_order',
            'shiptimize_action' => 'export-all',
            '_wpnonce'          => wp_create_nonce( 'shiptimize_export_action' ),
          ], admin_url( 'edit.php' ) );
    
    $export_link_text = $is_single_order 
        ? $shiptimize->translate('Export Preset Orders to') 
        : $shiptimize->translate("Export Preset Orders");

    ?>
    jQuery(document).ready(function($) {
        // Add export button
        var eHeader = $("body.post-type-shop_order .wrap h1, body.woocommerce_page_wc-orders .wrap h1").first();
        if (eHeader.length === 0) {
            eHeader = $(".wrap h1").first();
        }
        
        if (eHeader.length > 0) {
            <?php if ( ! defined( 'BPOST_CHECKOUT' ) ): ?>
            eHeader.append('<a href="<?php echo esc_js($export_url); ?>" class="page-title-action shiptimize-export-btn shiptimize"><?php echo esc_js($export_link_text); ?></a>');
            <?php endif; ?>

            // Add print label button for single order pages
            <?php if ($is_single_order && $single_order_id): ?>
            eHeader.append('<a href="#!" onclick="return st_wc_plugin.printlabel(event, <?php echo esc_js($single_order_id); ?>);" class="page-title-action shiptimize-btn-print-label"><?php echo esc_js($shiptimize->translate('printlabel')); ?></a>');
            <?php endif; ?>
        }

        // Handle export message
        <?php if (isset($export_message) && !empty($export_message)): ?>
        var exportMessage = <?php echo wp_json_encode($export_message); ?>;
        $(".wp-header-end").before(exportMessage);
        <?php if (isset($summary->login_url)): ?>
        if (typeof shiptimize !== 'undefined' && typeof shiptimize.exportSuccess === 'function') {
            shiptimize.exportSuccess('<?php echo esc_js($summary->login_url); ?>');
        }
        <?php endif; ?>
        <?php endif; ?>
        
        // Clean up CallbackURL from pagination links
        $('a').each(function() {
            var href = $(this).attr('href');
            if (href && href.includes('CallbackURL')) {
                $(this).attr('href', href.replace(/(&|\?)CallbackURL=[^&]*/g, ''));
            }
        });
    });
    
    <?php
    wp_add_inline_script( 'shiptimize_admin_script', ob_get_clean(), 'after' );
}

/**
     * Add "Reset Export Status" action to order actions dropdown
     * Shows for exported orders OR orders with labels printed
     */
    public function add_reset_export_action($actions) {
        global $wpdb, $shiptimize;
        
        // Get the order - works for both HPOS and legacy
        $screen = get_current_screen();
        $order = null;
        
        if ($screen && $screen->id === 'woocommerce_page_wc-orders') {
            // HPOS mode
            if (isset($_GET['id'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin order meta box, read-only
                $order = wc_get_order(absint($_GET['id'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            }
        } else {
            // Legacy mode
            global $theorder, $post;
            $order = $theorder ? $theorder : ($post ? wc_get_order($post->ID) : null);
        }
        
        if (!$order) {
            return $actions;
        }
        
        $order_id = $order->get_id();
        
        // Check if order was exported
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table, db_prefix is an internal constant, not user input
        $status = $wpdb->get_var( $wpdb->prepare(
            "SELECT status FROM {$wpdb->prefix}shiptimize WHERE id = %d",
            $order_id
        ));
        // phpcs:enable
        
        // Show reset for successfully exported orders OR orders with labels printed
        $show_reset = in_array($status, array(
            ShiptimizeOrder::$STATUS_EXPORTED_SUCCESSFULLY,
            ShiptimizeOrder::$LABEL_STATUS_PRINTED
        ));
        
        if ($show_reset) {
            $actions['shiptimize_reset_export'] = $shiptimize->translate('Reset Shiptimize Export Status');
        }
        
        return $actions;
    }

    /**
     * Process the reset export status action
     * Resets order status to allow re-export
     */
    public function process_reset_export($order) {
        global $wpdb, $shiptimize;
        
        $order_id = $order->get_id();
        
        // Reset status to not exported
        $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table, caching not applicable
            $wpdb->prefix . 'shiptimize',
            array('status' => ShiptimizeOrder::$STATUS_NOT_EXPORTED),
            array('id' => $order_id),
            array('%d'),
            array('%d')
        );
        
        // Add order note
        $order->add_order_note($shiptimize->translate('Shiptimize export status reset - order can be re-exported'));
    }
}

new ShiptimizeOrderUI();
