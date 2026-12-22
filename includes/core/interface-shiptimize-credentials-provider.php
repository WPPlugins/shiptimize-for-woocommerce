<?php
// Exit when the file is opened directly over HTTP. The unit tests require this file
// from the command line, where WordPress, and therefore ABSPATH, is absent.
if ( ! defined( 'ABSPATH' ) && PHP_SAPI !== 'cli' ) { exit; }

/**
 * Gives the API key of the address validation service.
 *
 * bpost and Shiptimize did not decide who holds the key. This interface keeps the
 * question open. A second answer needs 1 new class, and no other change.
 */
interface ShiptimizeCredentialsProviderInterface
{
    /**
     * @return string The key, or an empty string when there is no key.
     */
    public function get_api_key();
}
