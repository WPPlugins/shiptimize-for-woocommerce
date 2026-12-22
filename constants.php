<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'SHIPTIMIZE_APP_KEY' , 'E64CA863-492D-3B2C-9A32-A0EC7D347F6B' );
define( 'SHIPTIMIZE_DEV_APP_KEY' , 'E64CA863-492D-3B2C-9A32-A0EC7D347F6B' );
define( 'SHIPTIMIZE_API_URL', 'https://api.shiptimize.me/v3' );
// The development API. The plugin uses this address only when wp-config.php holds
// define('SHIPTIMIZE_DEV', true). A release must never define SHIPTIMIZE_DEV.
define( 'SHIPTIMIZE_API_URL_DEV', 'https://apidev.pakketmail.nl/v3' );
define( 'SHIPTIMIZE_BRAND', 'Shiptimize' );
define( 'SHIPTIMIZE_VERSION', '5.0.2' );
define( 'SHIPTIMIZE_CREATE_ACCOUNT', 'https://www.shiptimize.pt/quote/' );