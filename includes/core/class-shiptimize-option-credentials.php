<?php
// Exit when the file is opened directly over HTTP. The unit tests require this file
// from the command line, where WordPress, and therefore ABSPATH, is absent.
if ( ! defined( 'ABSPATH' ) && PHP_SAPI !== 'cli' ) { exit; }

require_once __DIR__ . '/interface-shiptimize-credentials-provider.php';

/**
 * Reads the API key from the settings of the shop. Each shop asks bpost for its own
 * key. If Shiptimize later holds 1 key for every shop, write a second class, and
 * change the line that builds this class.
 */
class ShiptimizeOptionCredentials implements ShiptimizeCredentialsProviderInterface
{
    const OPTION_NAME = 'shiptimize_address_api_key';

    public function get_api_key()
    {
        $key = get_option(self::OPTION_NAME, '');
        return is_string($key) ? trim($key) : '';
    }
}
