<?php
// Exit when the file is opened directly over HTTP. The unit tests require this file
// from the command line, where WordPress, and therefore ABSPATH, is absent.
if ( ! defined( 'ABSPATH' ) && PHP_SAPI !== 'cli' ) { exit; }

require_once __DIR__ . '/class-shiptimize-address.php';
require_once __DIR__ . '/class-shiptimize-validation-result.php';

/**
 * Reads the JSON answer of the bpost address validation service.
 *
 * This class is pure. It does not call WordPress, and it does not call the network.
 * Therefore the unit test reads a file from the folder tests/fixtures/.
 */
class ShiptimizeResponseReader
{
    /**
     * @param array $json The answer of bpost, after json_decode(..., true).
     * @return ShiptimizeValidationResult
     */
    public static function read($json)
    {
        if (!is_array($json)) {
            return ShiptimizeValidationResult::unavailable();
        }

        $results = self::dig($json, array(
            'ValidateAddressesResponse', 'ValidatedAddressResultList', 'ValidatedAddressResult',
        ));

        if (!is_array($results) || empty($results)) {
            return ShiptimizeValidationResult::unavailable();
        }

        // The plugin sends 1 address, so it reads the first result only.
        $result = isset($results[0]) ? $results[0] : $results;
        if (!is_array($result)) {
            return ShiptimizeValidationResult::unavailable();
        }

        $transaction_id = isset($result['TransactionID']) ? (string) $result['TransactionID'] : '';

        $addresses = self::dig($result, array('ValidatedAddressList', 'ValidatedAddress'));
        if (is_array($addresses) && isset($addresses['PostalAddress'])) {
            $addresses = array($addresses); // bpost sends 1 object when there is 1 address
        }
        if (!is_array($addresses)) {
            $addresses = array();
        }

        $errors   = isset($result['Error']) ? $result['Error'] : array();
        if (is_array($errors) && isset($errors['ErrorSeverity'])) {
            $errors = array($errors); // 1 error arrives as 1 object
        }
        if (!is_array($errors)) {
            $errors = array();
        }

        $messages = array();
        $severe   = false;
        foreach ($errors as $error) {
            if (!is_array($error)) {
                continue;
            }
            $severity = isset($error['ErrorSeverity']) ? (string) $error['ErrorSeverity'] : '';
            $messages[] = array(
                'component' => isset($error['ComponentRef']) ? (string) $error['ComponentRef'] : '',
                'code'      => isset($error['ErrorCode']) ? (string) $error['ErrorCode'] : '',
                'severity'  => $severity,
            );
            if ($severity === 'error') {
                $severe = true;
            }
        }

        $parsed = array();
        foreach ($addresses as $address) {
            $one = self::read_address($address);
            if ($one !== null) {
                $parsed[] = $one;
            }
        }

        // More than 1 address means that bpost could not choose. The customer chooses.
        if (count($parsed) > 1) {
            return new ShiptimizeValidationResult(
                ShiptimizeValidationResult::STATUS_ERROR, null, $parsed, $messages, $transaction_id
            );
        }

        if ($severe || empty($parsed)) {
            return new ShiptimizeValidationResult(
                ShiptimizeValidationResult::STATUS_ERROR, null, $parsed, $messages, $transaction_id
            );
        }

        if (!empty($messages)) {
            return new ShiptimizeValidationResult(
                ShiptimizeValidationResult::STATUS_WARNING, $parsed[0], array(), $messages, $transaction_id
            );
        }

        return new ShiptimizeValidationResult(
            ShiptimizeValidationResult::STATUS_OK, $parsed[0], array(), array(), $transaction_id
        );
    }

    /**
     * Build 1 address from 1 ValidatedAddress object.
     *
     * @param mixed $address
     * @return ShiptimizeAddress|null
     */
    private static function read_address($address)
    {
        if (!is_array($address)) {
            return null;
        }

        $point = self::dig($address, array('PostalAddress', 'StructuredDeliveryPointLocation'));
        $town  = self::dig($address, array('PostalAddress', 'StructuredPostalCodeMunicipality'));

        if (!is_array($point) && !is_array($town)) {
            return null;
        }

        $street = self::text($point, 'StreetName');
        $number = self::text($point, 'StreetNumber');
        $box    = self::text($point, 'BoxNumber');

        $street_line = trim($street . ' ' . $number);
        $extra_line  = ($box === '') ? '' : 'bte ' . $box;

        $language = self::text($address, 'AddressLanguage');

        return new ShiptimizeAddress(
            $street_line,
            $extra_line,
            self::text($town, 'PostalCode'),
            self::text($town, 'MunicipalityName'),
            'BE',
            $language === '' ? 'nl' : $language
        );
    }

    /**
     * Follow a path of keys in an array.
     *
     * @param mixed $data
     * @param array $path
     * @return mixed|null
     */
    private static function dig($data, array $path)
    {
        foreach ($path as $key) {
            if (!is_array($data) || !isset($data[$key])) {
                return null;
            }
            $data = $data[$key];
        }
        return $data;
    }

    /**
     * Read 1 value as text. bpost sometimes sends {"@locale": "...", "*body": "..."}.
     *
     * @param mixed  $data
     * @param string $key
     * @return string
     */
    private static function text($data, $key)
    {
        if (!is_array($data) || !isset($data[$key])) {
            return '';
        }
        $value = $data[$key];
        if (is_array($value)) {
            $value = isset($value['*body']) ? $value['*body'] : '';
        }
        return trim((string) $value);
    }
}
