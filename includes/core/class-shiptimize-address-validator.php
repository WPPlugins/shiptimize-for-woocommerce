<?php
// Exit when the file is opened directly over HTTP. The unit tests require this file
// from the command line, where WordPress, and therefore ABSPATH, is absent.
if ( ! defined( 'ABSPATH' ) && PHP_SAPI !== 'cli' ) { exit; }

require_once __DIR__ . '/interface-shiptimize-address-validator.php';
require_once __DIR__ . '/class-shiptimize-address.php';
require_once __DIR__ . '/class-shiptimize-validation-result.php';
require_once __DIR__ . '/class-shiptimize-request-builder.php';
require_once __DIR__ . '/class-shiptimize-response-reader.php';

/**
 * Calls the bpost service validateAddresses.
 */
class ShiptimizeAddressValidator implements ShiptimizeAddressValidatorInterface
{
    const ENDPOINT = 'https://api.mailops.bpost.cloud/roa-info/externalMailingAddressProofingRest/validateAddresses';
    const TIMEOUT  = 5;

    /** @var ShiptimizeCredentialsProviderInterface */
    private $credentials;

    public function __construct($credentials)
    {
        $this->credentials = $credentials;
    }

    /**
     * @param ShiptimizeAddress $address
     * @return ShiptimizeValidationResult
     */
    public function validate($address)
    {
        // bpost validates Belgian addresses only. This test stops every call for
        // another country, and it protects the quota of the shop.
        if ($address->get_country() !== 'BE') {
            return ShiptimizeValidationResult::unavailable();
        }

        if (!$address->is_complete()) {
            return ShiptimizeValidationResult::unavailable();
        }

        $key = $this->credentials->get_api_key();
        if ($key === '') {
            return ShiptimizeValidationResult::unavailable();
        }

        $body = ShiptimizeRequestBuilder::build($address, 'Shiptimize WooCommerce plugin');

        $response = wp_remote_post(self::ENDPOINT, array(
            'timeout'   => self::TIMEOUT,
            'sslverify' => true,
            'headers'   => array(
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
                'x-api-key'    => $key,
            ),
            'body'      => wp_json_encode($body),
        ));

        if (is_wp_error($response)) {
            WooShiptimize::log('address validation failed: ' . $response->get_error_message());
            return ShiptimizeValidationResult::unavailable();
        }

        $code = wp_remote_retrieve_response_code($response);
        if ((int) $code !== 200) {
            WooShiptimize::log('address validation gave HTTP ' . $code);
            return ShiptimizeValidationResult::unavailable();
        }

        $json = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($json)) {
            WooShiptimize::log('address validation gave a body that is not JSON');
            return ShiptimizeValidationResult::unavailable();
        }

        return ShiptimizeResponseReader::read($json);
    }
}
