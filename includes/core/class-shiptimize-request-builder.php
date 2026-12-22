<?php
// Exit when the file is opened directly over HTTP. The unit tests require this file
// from the command line, where WordPress, and therefore ABSPATH, is absent.
if ( ! defined( 'ABSPATH' ) && PHP_SAPI !== 'cli' ) { exit; }

require_once __DIR__ . '/class-shiptimize-address.php';

/**
 * Builds the JSON body for the bpost service validateAddresses.
 *
 * The builder uses the unstructured fields. WooCommerce keeps the street and the
 * house number in 1 field, and bpost keeps them in 2 fields. bpost splits the line
 * for us, so the plugin needs no parser.
 */
class ShiptimizeRequestBuilder
{
    /**
     * @param ShiptimizeAddress $address
     * @param string            $caller_name The name of the caller, for the logs of bpost.
     * @return array
     */
    public static function build($address, $caller_name)
    {
        $one = array(
            '@id' => '1',
            'PostalAddress' => array(
                'DeliveryPointLocation' => array(
                    'UnstructuredDeliveryPointLocation' => $address->get_street_line(),
                ),
                'PostalCodeMunicipality' => array(
                    'UnstructuredPostalCodeMunicipality' => trim(
                        $address->get_postcode() . ' ' . $address->get_city()
                    ),
                ),
            ),
            'AddressLanguage'          => $address->get_language(),
            'DeliveringCountryISOCode' => 'BE',
        );

        if ($address->get_extra_line() !== '') {
            $one['PostalAddress']['OtherDeliveryInformation'] = array(
                'UnstructuredOtherDeliveryInformation' => $address->get_extra_line(),
            );
        }

        return array(
            'ValidateAddressesRequest' => array(
                'AddressToValidateList' => array(
                    'AddressToValidate' => array($one),
                ),
                'ValidateAddressOptions' => array(
                    'IncludeFormatting'                 => 'true',
                    'IncludeSuggestions'                => 'true',
                    'IncludeSubmittedAddress'           => 'false',
                    'IncludeListOfBoxes'                => 'false',
                    'IncludeNumberOfBoxes'              => 'false',
                    'IncludeDefaultGeoLocation'         => 'false',
                    'IncludeDefaultGeoLocationForBoxes' => 'false',
                ),
                'CallerIdentification' => array(
                    'CallerName' => (string) $caller_name,
                ),
            ),
        );
    }
}
