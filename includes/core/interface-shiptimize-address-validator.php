<?php
// Exit when the file is opened directly over HTTP. The unit tests require this file
// from the command line, where WordPress, and therefore ABSPATH, is absent.
if ( ! defined( 'ABSPATH' ) && PHP_SAPI !== 'cli' ) { exit; }

/**
 * A service that says if an address is correct.
 *
 * The checkout code uses this interface only. It does not use a class of bpost.
 * Therefore a second service needs 1 new class, and no other change.
 */
interface ShiptimizeAddressValidatorInterface
{
    /**
     * @param ShiptimizeAddress $address
     * @return ShiptimizeValidationResult
     */
    public function validate($address);
}
