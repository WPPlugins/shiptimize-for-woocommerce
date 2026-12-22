<?php
// No direct access over HTTP. The unit test requires this file from the command
// line, where WordPress is not loaded, so the command line is let through.
if ( ! defined( 'ABSPATH' ) && PHP_SAPI !== 'cli' ) { exit; }

/**
 * Shows the carrier logo next to a shipping method in the cart and in the checkout.
 *
 * Why CSS and not HTML:
 *  - The Store API cleans the rate name with prepare_html_response()
 *    (WooCommerce src/StoreApi/Schemas/V1/CartShippingRateSchema.php:308).
 *  - The block checkout draws the name with decodeEntities(), so HTML becomes text.
 *  - React draws the checkout again after each change of the address, and it removes
 *    elements that JavaScript adds. CSS does not have this problem.
 */
class ShiptimizeMethodLogo
{
    /** The key of the instance setting. */
    const OPTION_KEY = 'show_logo';

    public static function settings_field($translate)
    {
        return array(
            'title' => $translate('Show carrier logo'),
            'type' => 'checkbox',
            'label' => $translate('Show the carrier logo beside this shipping method'),
            'default' => 'no',
        );
    }

    /**
     * A WooCommerce rate identifier: a method identifier, a colon, an instance number.
     * A carrier name comes from a remote API, so a value that does not match this
     * pattern must never reach the stylesheet.
     *
     * The end anchor is \z and not $, because $ also matches in front of one final
     * newline, so "flat_rate:12\n" would pass and carry the newline into the
     * stylesheet.
     */
    const RATE_ID_PATTERN = '/^[A-Za-z0-9_-]+:\d+\z/';

    /**
     * The characters that may stand for themselves inside the url() of the rule.
     * None of them can close the url() token or open a new rule. Every other
     * character is percent-encoded, and the digits and the '%' of an escape are
     * themselves in this set, so the finished address holds these characters only.
     *
     * '%' stays as it is, so an address that is already percent-encoded is not
     * encoded a second time.
     */
    const URL_SAFE_PATTERN = '#[^A-Za-z0-9_\-./:%?=&~+]#';

    /**
     * Build the stylesheet for a list of rate identifiers.
     *
     * This method is pure. It does not call WordPress. Therefore the unit test runs
     * with no WordPress and with no database.
     *
     * @param array  $rate_ids A list of strings, for example 'shipping_Shiptimize_68:12'.
     * @param string $logo_url The address of the logo file.
     * @return string The stylesheet, or an empty string.
     */
    public static function build_css(array $rate_ids, $logo_url)
    {
        $selectors = array();

        foreach ($rate_ids as $rate_id) {
            if (!is_string($rate_id) || !preg_match(self::RATE_ID_PATTERN, $rate_id)) {
                continue;
            }

            // A Weight Based Shipping rate's real value carries a third segment that
            // plugin appends on its own at checkout time (e.g.
            // "shipping_CTT_30_weight:311:aefa92ba_ctt_wbs" — the suffix is unpredictable,
            // generated per rule), so an exact match alone never matches it; confirmed live.
            // The prefix selector requires a trailing colon, so "...:311" cannot also
            // match an unrelated "...:3110".
            $prefix = $rate_id . ':';

            // the classic cart and the classic checkout: <li><input><label>
            $selectors[] = '#shipping_method input[value="' . $rate_id . '"] + label::before';
            $selectors[] = '#shipping_method input[value^="' . $prefix . '"] + label::before';

            // the block cart and the block checkout:
            // <label class="…__option"><input class="…__input"><div class="…__option-layout">
            $selectors[] = '.wc-block-components-radio-control__input[value="' . $rate_id . '"]'
                . ' + .wc-block-components-radio-control__option-layout'
                . ' .wc-block-components-radio-control__label::before';
            $selectors[] = '.wc-block-components-radio-control__input[value^="' . $prefix . '"]'
                . ' + .wc-block-components-radio-control__option-layout'
                . ' .wc-block-components-radio-control__label::before';
        }

        if (empty($selectors)) {
            return '';
        }

        $safe_url = self::safe_url($logo_url);

        return implode(",\n", $selectors) . " {\n"
            . "  content:\"\";\n"
            . "  display:inline-block;\n"
            . "  flex:none;\n"
            . "  width:43px;\n"
            . "  height:24px;\n"
            . "  margin-right:.5em;\n"
            . "  vertical-align:middle;\n"
            . "  background:url(" . $safe_url . ") no-repeat left center/contain;\n"
            . "}";
    }

    /**
     * Make an address safe to write inside the url() of the rule.
     *
     * A quotation mark, a bracket, a space, or a semicolon in the address could
     * close the url() and add a new rule. The older version of this method deleted
     * such characters, which also broke every honest address: a plugin folder with
     * a space, or with a letter that is not ASCII, lost that character and the
     * browser then asked for a file that does not exist, so no logo appeared.
     *
     * This version encodes instead of deleting. Each unsafe byte becomes '%' and
     * two hexadecimal digits — the form a URL already uses, and a form made only of
     * characters from the safe set. The address therefore still holds nothing that
     * can end the url() token or start a new rule, and it still points at the file.
     *
     * @param string $logo_url The address of the logo file.
     * @return string The address, with every unsafe byte percent-encoded.
     */
    public static function safe_url($logo_url)
    {
        $logo_url = (string) $logo_url;

        $encoded = preg_replace_callback(
            self::URL_SAFE_PATTERN,
            function ($match) {
                // The pattern carries no /u modifier, so a match is one byte. A
                // letter outside ASCII is several bytes, and each one is encoded
                // on its own, which is what a URL wants.
                return sprintf('%%%02X', ord($match[0]));
            },
            $logo_url
        );

        if (!is_string($encoded)) {
            // preg_replace_callback() failed. Safety comes first: fall back to
            // deleting, which cannot leave an unsafe character behind.
            return (string) preg_replace(self::URL_SAFE_PATTERN, '', $logo_url);
        }

        return $encoded;
    }

    /**
     * Attach this class to WordPress.
     */
    public function register()
    {
        add_action('wp_enqueue_scripts', array($this, 'enqueue'), 20);
    }

    /**
     * Find each shipping method that has the logo setting on.
     *
     * The class reads the zones, and it does not read the rates of the cart. The
     * block checkout asks for its rates in a second request, so the rates of the
     * cart are not ready when this page is drawn.
     *
     * WC_Shipping_Zones::get_zones() already builds every method of every zone and
     * hands them over under the key 'shipping_methods', so this method reads that
     * list. The older version threw the list away and asked each zone for its
     * methods once more, which built every shipping method of the shop a second
     * time on each drawing of the cart and of the checkout.
     *
     * Two details of get_zones() matter here:
     *  - it leaves out the zone 0, "Rest of the World", so that zone is read alone;
     *  - it asks for the methods with $enabled_only = false, so the list also holds
     *    the methods the shop keeps switched off. Each object carries its own
     *    'enabled' flag, and the loop below reads it, so the answer stays the same
     *    as the answer of get_shipping_methods(true).
     *
     * @return array A list of rate identifiers.
     */
    public function collect_rate_ids()
    {
        if (!class_exists('WC_Shipping_Zones')) {
            return array();
        }

        $method_lists = array();

        // 0 is the zone "Rest of the World". get_zones() does not name it.
        $rest_of_the_world = WC_Shipping_Zones::get_zone(0);
        if ($rest_of_the_world) {
            // true = the enabled methods only
            $method_lists[] = $rest_of_the_world->get_shipping_methods(true);
        }

        foreach (WC_Shipping_Zones::get_zones() as $zone_data) {
            if (isset($zone_data['shipping_methods']) && is_array($zone_data['shipping_methods'])) {
                $method_lists[] = $zone_data['shipping_methods'];
            }
        }

        $rate_ids = array();
        foreach ($method_lists as $methods) {
            foreach ($methods as $method) {
                if (!is_object($method) || !method_exists($method, 'get_instance_option')) {
                    continue;
                }
                // A page may load several branded plugins. Each draws only its own rates.
                if (!isset($method->id) || stripos($method->id, 'shipping_shiptimize_') !== 0) {
                    continue;
                }
                // The list from get_zones() also holds the switched-off methods.
                if (isset($method->enabled) && $method->enabled !== 'yes') {
                    continue;
                }
                if (strpos($method->id, 'shipping_shiptimize_') === 0 && substr($method->id, -7) === '_weight') {
                    $options = get_option('wbs_' . $method->instance_id . '_shiptimize', array());
                    $show_logo = is_array($options) && isset($options[self::OPTION_KEY]) ? $options[self::OPTION_KEY] : 'no';
                } else {
                    // Other plugins' methods do not declare our instance setting.
                    if (!isset($method->instance_form_fields[self::OPTION_KEY])) {
                        continue;
                    }
                    $show_logo = $method->get_instance_option(self::OPTION_KEY);
                }
                if ($show_logo !== 'yes') {
                    continue;
                }
                $rate_ids[] = $method->id . ':' . $method->instance_id;
            }
        }

        return array_values(array_unique($rate_ids));
    }

    /**
     * Write the stylesheet into the page.
     */
    public function enqueue()
    {
        if (!function_exists('is_cart') || (!is_cart() && !is_checkout())) {
            return;
        }

        $logo = defined('SHIPTIMIZE_CHECKOUT_LOGO') ? SHIPTIMIZE_CHECKOUT_LOGO : SHIPTIMIZE_LOGO;
        $css = self::build_css($this->collect_rate_ids(), $logo);
        if ($css === '') {
            return;
        }

        // A style with no file. WordPress then prints the inline style only.
        wp_register_style('shiptimize_method_logo', false, array(), SHIPTIMIZE_VERSION);
        wp_enqueue_style('shiptimize_method_logo');
        wp_add_inline_style('shiptimize_method_logo', $css);
    }
}
