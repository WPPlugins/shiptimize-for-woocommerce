<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
include_once (SHIPTIMIZE_PLUGIN_PATH.'/includes/admin/class-shiptimize-options-ui.php');

class ShiptimizeOptionsUIDefault extends shiptimizeOptionsUI {

    public function getTextInput($label, $name, $value)
    {
        return  '<div class="shiptimize-input-title">' . $label . '</div>'
            . '<input type="text" class="shiptimize-input" name="' . $name . '" value="' . $value  . '"/>';
    }

    /**
     * A yes/no switch.
     *
     * The hidden field carries 'no'. The browser sends it when the box is off, so the
     * shop owner can turn the option off again. When the box is on, the browser sends
     * 'yes' after it, and 'yes' wins.
     *
     * @param string $label
     * @param string $name    The name of the option.
     * @param bool   $checked
     * @return string
     */
    public function getCheckboxInput($label, $name, $checked)
    {
        return  '<div class="shiptimize-input-title">' . $label . '</div>'
            . '<input type="hidden" name="' . esc_attr($name) . '" value="no"/>'
            . '<input type="checkbox" class="shiptimize-checkbox" name="' . esc_attr($name) . '" value="yes"'
            . ($checked ? ' checked="checked"' : '') . '/>';
    }

public function print_shiptimize_options()
{
    print '<div id="shiptimize-settings">';
    $this->print_banner();
    $this->print_tabs();
    if ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'POST' ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- REQUEST_METHOD is a fixed set of values, sanitization not needed
        WooShiptimize::log( '=== shiptimize SETTINGS PAGE POST SUBMIT RECEIVED ===' );
    }

    // The form, the page field and the nonce live in ShiptimizeOptionsUI::print_options(),
    // so every brand overlay of this file gets them too.
    $this->print_settings_tab();
    $this->print_help_tab();
    print '</div>';
}

    public function __construct() {
    parent::__construct();
    // Show admin notices
    add_action('admin_notices', array($this, 'show_settings_notices'));

    // The field of the address validation key shows an obfuscated value, so the mask
    // must never be written over the real key. Both save paths (register_setting in the
    // parent class and update_option in save_admin_settings) go through sanitize_option(),
    // so the check is added as a late filter on that hook.
    add_filter('sanitize_option_shiptimize_address_api_key', array($this, 'sanitize_address_api_key'), 20);
}

public function show_settings_notices() {
    static $rendered = false;
    if ( $rendered ) {
        return;
    }
    $rendered = true;

    settings_errors('shiptimize_messages');
}

    /**
     * Keep the stored key when the field still holds the obfuscated value.
     * Same rule as sanitize_public_key() and sanitize_private_key() in the parent class.
     *
     * @param mixed $value The value that arrives from the settings form.
     * @return string
     */
    public function sanitize_address_api_key($value) {
        if (is_string($value) && strpos($value, '*') !== false) {
            return (string) get_option('shiptimize_address_api_key', '');
        }

        return sanitize_text_field((string) $value);
    }

    /**
     * The value that goes in the field of the address validation key. Never the key itself.
     *
     * @param string $key The stored key.
     * @return string
     */
    protected function obfuscate_address_api_key($key) {
        $key = (string) $key;

        // An empty field means the validator is off, so an empty key stays empty.
        if ($key === '') {
            return '';
        }

        $masked = $this->obfuscate($key);

        // obfuscate() gives an empty string for 8 characters or less. Such a key still
        // needs a mask, otherwise the field would look empty and saving would erase it.
        return $masked === '' ? '***' : $masked;
    }
    public function print_banner() {
        global $shiptimize;
    echo '<div id="shiptimize-banner">';
    echo '<div class="shiptimize-banner--inner">';
    echo '<img src="' . esc_url(SHIPTIMIZE_PLUGIN_URL . '/assets/images/logo.svg') . '"/>';
    echo '<span>' . esc_html($shiptimize->translate('new_account')) . ' <a href="' . esc_url(SHIPTIMIZE_CREATE_ACCOUNT) . '" target="_blank">' . esc_html($shiptimize->translate("Click Here")) . '</a></span>';
    echo '</div>';
    echo '</div>';
}

    public function print_tabs()
{
    global $shiptimize;
    echo '<div class="shiptimize-tabs">';
    echo '<span class="shiptimize-tabs--tab nav-tab nav-tab-active" onclick="shiptimize.platform.selectTab(0)">';
    echo esc_html($shiptimize->translate('settings'));
    echo '</span>';
    echo '<span class="shiptimize-tabs--tab nav-tab" onclick="shiptimize.platform.selectTab(1)">';
    echo esc_html($shiptimize->translate('help'));
    echo '</span>';
    echo '</div>';
}


    public function print_settings_tab()
    {
        print '<div class="shiptimize-tab tab active">';
        $this->print_credentials();
        // print_address_validation(), print_google_maps_settings() and
        // print_metrics_settings() intentionally not called here: not part of what
        // this release shipped for. All three methods stay defined and the parent's
        // print_options() fallback is likewise suppressed, so none of these sections
        // appear anywhere in the settings page.
        $this->print_export_options();

        $this->print_hide_not_free();
        $this->print_export_virtual();
        $this->print_flexible_checkout_fields();
        submit_button();
        print '</div>';
    }

    public function print_accordion($title, $content, $open)
    {
    print '<div class="shiptimize-accordion ' . esc_attr($open ? 'open' : '') . '">';
    print '<div class="shiptimize-accordion--title" onclick="shiptimize.platform.accordion(this)">' . esc_html($title) . '<span class="shiptimize-accordion--icon-close"></span></div>';
    print '<div class="shiptimize-accordion--inner">' . $content . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $content is escaped by the caller before passing in
    print '</div>';
    }

    public function print_credentials()
    {
        global $shiptimize;

        $content = $this->getTextInput($shiptimize->translate('Public Key'),'shiptimize_public_key',$this->obfuscate($this->public_key));
        $content.= $this->getTextInput($shiptimize->translate('Private Key'),'shiptimize_private_key',$this->obfuscate($this->private_key));

        if (strlen($this->token)) {
            $content .= '<div class="shiptimize-input-title">Token</div>';
            $content .= '<div class="shiptimize-flex-space-between">' . $this->token . '<span><label class="shiptimize-label">' . $shiptimize->translate('expires at') . ':</label> ' . $this->token_expires . '</span></div>';
            $content .= '<p><small>' . $shiptimize->translate('A new token will be automatically requested when this one expires') . '</small></p>';
        }


        $this->print_accordion($shiptimize->translate('Credentials'), $content, true);
    }

    /**
     * The key of the bpost address validation service.
     * When the field is empty the validator stays off.
     * The field shows the obfuscated key only, like the credential fields above.
     */
    public function print_address_validation()
    {
        global $shiptimize;

        $content = $this->getCheckboxInput(
            esc_html( $shiptimize->translate( 'Enable address validation at checkout' ) ),
            ShiptimizeValidationRoute::ENABLED_OPTION,
            'yes' === $this->address_validation_enabled
        );

        $content .= '<p><small>'
            . esc_html( $shiptimize->translate( 'When this box is empty, the plugin adds no endpoint and the checkout makes no call. The feature also needs the key below.' ) )
            . '</small></p>';

        $content .= $this->getTextInput(
            esc_html( $shiptimize->translate( 'bpost address validation API key' ) ),
            'shiptimize_address_api_key',
            esc_attr( $this->obfuscate_address_api_key( $this->address_api_key ) )
        );

        $content .= '<p><small>'
            . esc_html( $shiptimize->translate( 'Ask bpost for a key at addressvalidation@bpost.be. The validator works for Belgian addresses only. When the field is empty, the validator is off.' ) )
            . '</small></p>';

        $this->print_accordion( $shiptimize->translate( 'Address validation' ), $content, true );
    }

    public function print_export_options()
{
    global $shiptimize;

    $statuses = wc_get_order_statuses();
    $current_autoexport = get_option('shiptimize_autoexport', '');

    $content = '<div class="shiptimize-input-title">' . $shiptimize->translate('Export Preset Orders') . '</div>';
    $content .= '<p>' . $shiptimize->translate('When you click "Export Preset Orders" in the orders view, export all orders not exported successfully, with status') . ' </p>';

    foreach ( $statuses as $status_key => $status_label) {
        $checked = get_option('shiptimize_export_statuses-'.$status_key) ? 'checked' : '';
        $content .=  '<p><input name="shiptimize_export_statuses-' . $status_key . '" ' . $checked . ' type="checkbox" value="export"/>' . $status_label . '</p>';
    }

    $content .= '<div class="shiptimize-input-title" style="margin-top: 20px;">' . $shiptimize->translate('automaticexport') . '</div>';
    $content .= '<p>' . $shiptimize->translate('automaticexportdescription') . '</p>';

    // Determine if currently active
    $is_active = !empty($current_autoexport) && $current_autoexport !== '0';
    
    // Simple dropdown without custom styling
    $content .= '<div style="margin: 15px 0;">';
    
    $content .= '<select name="shiptimize_autoexport" id="shiptimize_autoexport" style="min-width: 280px;">';
    
    $content .= '<option value="">' . $shiptimize->translate('Disabled (no automatic export)') . '</option>';

    foreach ( $statuses as $status_key => $status_label) {
        $selected = ($current_autoexport === $status_key) ? 'selected' : '';
        $content .= '<option value="' . esc_attr($status_key) . '" ' . $selected . '>' . esc_html($status_label) . '</option>';
    }

    $content .= '</select>';
    
    // Status indicator (keep this)
    if ($is_active && isset($statuses[$current_autoexport])) {
        $content .= '<span style="margin-left: 10px; color: #46b450; font-weight: bold;">✓</span>';
        $content .= '<small style="color: #46b450; margin-left: 5px;">' . $shiptimize->translate('Active') . '</small>';
    }
    
    $content .= '</div>';

    // Simplified JavaScript - only for active indicator
    wp_add_inline_script( 'shiptimize_admin_script', '
    jQuery(document).ready(function($) {
        var $dropdown = $("#shiptimize_autoexport");
        
        function updateIndicator() {
            var value = $dropdown.val();
            var isActive = value !== "" && value !== "-";
            
            // Remove old indicator
            $dropdown.parent().find("span, small").remove();
            
            // Add new indicator if active
            if (isActive) {
                $dropdown.after(
                    \'<span style="margin-left: 10px; color: #46b450; font-weight: bold;">✓</span>\' +
                    \'<small style="color: #46b450; margin-left: 5px;">' . esc_js($shiptimize->translate('Active')) . '</small>\'
                );
            }
        }
        
        $dropdown.on("change", updateIndicator);
        updateIndicator();
    });
    ', 'after' );

    $this->print_accordion($shiptimize->translate('exportsectiontitle'), $content, false);
}


    public function print_export_virtual() {
        global $shiptimize;

        $content = '<p><input type="checkbox" name="shiptimize_export_virtual_products" value="1"' .  ( get_option('shiptimize_export_virtual_products') ? 'checked': '' ) . '/>' . $shiptimize->translate('exportvirtualproducts') . '<br/><input type="checkbox" name="shiptimize_export_virtual_orders" value="1" ' . ( get_option('shiptimize_export_virtual_orders') ? 'checked': '' ) . '/>' . $shiptimize->translate('exportvirtualorders') . '</p>';

        $this->print_accordion($shiptimize->translate('exportvirtualtitle'), $content,false);

    }

    public function print_help_tab()
    {
        print '<div class="shiptimize-tab tab">';
        $this->print_help_export();
        $this->print_help_status();
        $this->print_help_labels();
        $this->print_help_labels_bulk();
        $this->print_help_wpapi();
        print '</div>';
    }

    public function print_help_export()
    {
        global $shiptimize;

        $content = $shiptimize->translate('exportdescription');

        $this->print_accordion($shiptimize->translate('helpexporttitle'), $content, true);
    }

    public function print_help_status()
    {
        global $shiptimize;

        $content = '<p>' . $shiptimize->translate('statusdescription') . '</p>';
        $content .= '<span class="shiptimize-status-list"><label class="shiptimize-label">' . $shiptimize->translate('order') . '</label><ul>';
        $content .= '<li><span class="shiptimize-icon shiptimize-icon-not-exported"></span>' . $shiptimize->translate('notexporteddescription') . '</li>';
        $content .= '<li><span class="shiptimize-icon shiptimize-icon-success"></span>' . $shiptimize->translate('successdescription') . '</li>';
        $content .= '<li><span class="shiptimize-icon shiptimize-icon-error"></span>' . $shiptimize->translate('exporterrordescription') . '</li>';
        $content .= '</ul></span>';

        $content .= '<span class="shiptimize-status-list"><label class="shiptimize-label">' . $shiptimize->translate('label') . '</label><ul>';
        $content .= '<li><span class="shiptimize-icon shiptimize-icon-print-printed"></span>' . $shiptimize->translate('printsuccesseddescription') . '</li>';
        $content .= '<li><span class="shiptimize-icon shiptimize-icon-print-error"></span>' . $shiptimize->translate('printerrordescription') . '</li>';
        $content .='</ul></span>';

        $this->print_accordion($shiptimize->translate('helpstatustitle'), $content, true);
    }


    public function print_help_labels()
    {
        global $shiptimize;

        $content = '<ul>';
        $content .= '<li>' .  $shiptimize->translate('labeltermsintro') . '</li>';
        $content .= '<li>' .  $shiptimize->translate('labelbuttondescription') . '</li>';
        $content .= '<li><img src="' . SHIPTIMIZE_PLUGIN_URL .'/assets/images/print-label.png"/></li>';
        $content .= '<li>' . $shiptimize->translate('labelterms') . '</li>';
        $content .= '</ul>';

        $this->print_accordion($shiptimize->translate('helplabelstitle'), $content, true);
    }

    public function print_help_labels_bulk()
    {
        global $shiptimize;

        $content  = '<div class="shiptimize-settings__section">';
        $content .= $shiptimize->translate('labelbulkprint');
        $content .= '</div>';

        $this->print_accordion($shiptimize->translate('labelbulkprintitle'), $content, true);
    }



    public function print_hide_not_free() {
        global $shiptimize;

        $content  = '<div class="shiptimize-settings__section">';
        $content .= '<input type="checkbox" name="shiptimize_hide_not_free" value="1" ' . ( $this->hidenotfree ? 'checked': '') . '/> ' .  $shiptimize->translate('hidenotfree');
        $content .= '</div>';

        $this->print_accordion($shiptimize->translate('hidenotfreeheadtitle'), $content, $this->hidenotfree);
    }

    public function print_help_wpapi ()
    {
        global $shiptimize;

        $content  = '<div class="shiptimize-settings__section">';

        $activateapihtml = '<p>' . $shiptimize->translate('usewpapi') . ':';
        $activateapihtml .= '<select name="shiptimize_usewpapi">'
            . '<option Value="0" ' . ($this->usewpapi ? '' : 'selected') . '>' . $shiptimize->translate('no') .  '</option>'
            . '<option value="1" ' . ($this->usewpapi ? 'selected' : '') . '>' . $shiptimize->translate('yes') .  '</option>';
        $activateapihtml .= '</select></p>';

        if($this->is_api_active ) {
            $content .= sprintf($shiptimize->translate('useapihelp'), $activateapihtml);
        }
        else {
            $content .= sprintf($shiptimize->translate('useapihelpinactive'), $activateapihtml);
        }

        $content .= '</div>';

        $this->print_accordion($shiptimize->translate('useapititle'), $content,false);
    }

    public function print_flexible_checkout_field( $field, $value ) {
        $addressFields = ['CompanyName','Name','Streetname1','Streetname2','HouseNumber','NumberExtension','PostalCode','City','State','Country','Phone','Email'];
        $content = "<tr><td><label>" . esc_html( $field['label'] ) . '</label></td>
  	<td><select name="' . esc_attr( 'shiptimize_co_fields_' . $field['name'] ) . '">
        <option value="">-</option>';
        foreach ( $addressFields as $field ) {
            $content .= '<option ' . ( $field == $value  ?  "selected " : '') .' value="' . $field . '">' .
                $field .  '</option>';
        }
        $content .= '</select></td></tr>';
        return $content;
    }

    public function print_flexible_checkout_fields() {
        $custom_co_settings = get_option('inspire_checkout_fields_settings');
        $oursettings = get_option('shiptimize_custom_checkout_fields');
        $content = '';

        if( isset( $custom_co_settings['billing'] ) ) {
            $content .= "<h4># Billing</h4><table>";
            foreach ( $custom_co_settings['billing'] as $field )
            {
                if ( isset( $field['custom_field'] ) ) {
                    $value = isset($oursettings[$field['name']])  ? $oursettings[$field['name']] : '';
                    $content .= $this->print_flexible_checkout_field( $field, $value );
                }
            }
            $content .= "</table>";
        }

        if( isset( $custom_co_settings['shipping'] ) ) {
            $content .= "<h4># Shipping</h4><table>";
            foreach ( $custom_co_settings['shipping'] as $field )
            {
                if ( isset( $field['custom_field'] ) ) {
                    $value = isset($oursettings[$field['name']])  ? $oursettings[$field['name']] : '';
                    $content .= $this->print_flexible_checkout_field( $field, $value );
                }
            }

            $content .= "</table>";
        }

        if ($content) {
            $this->print_accordion('Flexible checkout Fields', $content,false);
        }
    }
}

$shiptimize_options_ui = new ShiptimizeOptionsUIDefault();