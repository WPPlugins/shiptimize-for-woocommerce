<?php
// Exit when the file is opened directly over HTTP. The unit tests require this file
// from the command line, where WordPress, and therefore ABSPATH, is absent.
if ( ! defined( 'ABSPATH' ) && PHP_SAPI !== 'cli' ) { exit; }

require_once __DIR__ . '/class-shiptimize-address.php';

/**
 * The answer of an address validation service.
 *
 * This class holds data only. It does not call WordPress, and it does not call the
 * network.
 */
class ShiptimizeValidationResult
{
    const STATUS_OK          = 'ok';
    const STATUS_WARNING     = 'warning';
    const STATUS_ERROR       = 'error';
    const STATUS_UNAVAILABLE = 'unavailable';

    /** @var string */
    private $status;
    /** @var ShiptimizeAddress|null */
    private $corrected;
    /** @var ShiptimizeAddress[] */
    private $suggestions;
    /** @var array */
    private $messages;
    /** @var string */
    private $transaction_id;

    /**
     * @param string                 $status         One of the STATUS_ constants.
     * @param ShiptimizeAddress|null $corrected      The address of bpost, or null.
     * @param ShiptimizeAddress[]    $suggestions    Other possible addresses.
     * @param array                  $messages       The messages of the service.
     * @param string                 $transaction_id The identifier of the answer.
     */
    public function __construct($status, $corrected, array $suggestions, array $messages, $transaction_id)
    {
        $allowed = array(self::STATUS_OK, self::STATUS_WARNING, self::STATUS_ERROR, self::STATUS_UNAVAILABLE);
        $this->status = in_array($status, $allowed, true) ? $status : self::STATUS_UNAVAILABLE;

        $this->corrected      = ($corrected instanceof ShiptimizeAddress) ? $corrected : null;
        $this->suggestions    = array();
        $this->messages       = $messages;
        $this->transaction_id = (string) $transaction_id;

        foreach ($suggestions as $suggestion) {
            if ($suggestion instanceof ShiptimizeAddress) {
                $this->suggestions[] = $suggestion;
            }
        }
    }

    /**
     * The service did not answer, or the plugin did not call it.
     *
     * @return self
     */
    public static function unavailable()
    {
        return new self(self::STATUS_UNAVAILABLE, null, array(), array(), '');
    }

    public function get_status()
    {
        return $this->status;
    }

    public function get_corrected()
    {
        return $this->corrected;
    }

    public function get_suggestions()
    {
        return $this->suggestions;
    }

    public function get_messages()
    {
        return $this->messages;
    }

    public function get_transaction_id()
    {
        return $this->transaction_id;
    }

    /**
     * Is there something to show to the customer?
     *
     * @return bool
     */
    public function has_suggestion()
    {
        return $this->corrected !== null || count($this->suggestions) > 0;
    }

    /**
     * Plain data for the JSON answer of the REST route.
     *
     * @return array
     */
    public function to_array()
    {
        return array(
            'status'         => $this->status,
            'corrected'      => $this->corrected ? self::address_to_array($this->corrected) : null,
            'suggestions'    => array_map(array(__CLASS__, 'address_to_array'), $this->suggestions),
            'messages'       => $this->messages,
            'transaction_id' => $this->transaction_id,
        );
    }

    /**
     * @param ShiptimizeAddress $address
     * @return array
     */
    public static function address_to_array($address)
    {
        return array(
            'street_line' => $address->get_street_line(),
            'extra_line'  => $address->get_extra_line(),
            'postcode'    => $address->get_postcode(),
            'city'        => $address->get_city(),
            'country'     => $address->get_country(),
        );
    }
}
