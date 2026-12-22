<?php
// No direct access over HTTP. The unit test requires this file from the command
// line, where WordPress is not loaded, so the command line is let through.
if ( ! defined( 'ABSPATH' ) && PHP_SAPI !== 'cli' ) { exit; }

/**
 * An address that the plugin sends to an address validation service.
 *
 * This class holds data only. It does not call WordPress, and it does not call the
 * network. Therefore the unit test runs with no WordPress and with no database.
 */
class ShiptimizeAddress
{
    /** @var string */
    private $street_line;
    /** @var string */
    private $extra_line;
    /** @var string */
    private $postcode;
    /** @var string */
    private $city;
    /** @var string */
    private $country;
    /** @var string */
    private $language;

    /**
     * @param string $street_line The street and the house number, for example 'Rue de la Loi 16'.
     * @param string $extra_line  The second address line, for example 'bte 5'.
     * @param string $postcode    The postal code.
     * @param string $city        The name of the town.
     * @param string $country     The country code with 2 letters.
     * @param string $language    'de', 'en', 'fr', or 'nl'.
     */
    public function __construct($street_line, $extra_line, $postcode, $city, $country, $language = 'nl')
    {
        $this->street_line = trim((string) $street_line);
        $this->extra_line  = trim((string) $extra_line);
        $this->postcode    = trim((string) $postcode);
        $this->city        = trim((string) $city);
        $this->country     = strtoupper(trim((string) $country));
        $this->language    = strtolower(trim((string) $language));

        if (!in_array($this->language, array('de', 'en', 'fr', 'nl'), true)) {
            $this->language = 'nl';
        }
    }

    public function get_street_line()
    {
        return $this->street_line;
    }

    public function get_extra_line()
    {
        return $this->extra_line;
    }

    public function get_postcode()
    {
        return $this->postcode;
    }

    public function get_city()
    {
        return $this->city;
    }

    public function get_country()
    {
        return $this->country;
    }

    public function get_language()
    {
        return $this->language;
    }

    /**
     * Is there enough data for a call to the service?
     *
     * @return bool
     */
    public function is_complete()
    {
        return $this->street_line !== ''
            && $this->postcode !== ''
            && $this->city !== ''
            && $this->country !== '';
    }

    /**
     * A key for the cache. Two addresses that differ only in case or in space give
     * the same key.
     *
     * The language is part of the key, because bpost's answer depends on it. The
     * request carries the language as 'AddressLanguage', and bpost writes the
     * street and the municipality back in that language: the same house in a
     * multilingual municipality comes back as 'Rue des hirondelles' for fr and as
     * 'Zwaluwenlaan' for nl. Leaving the language out of the key served whichever
     * language asked first to everybody after them, so a French-speaking shopper
     * could be shown a Dutch correction, and the other way round.
     *
     * The constructor has already folded the language to one of 'de', 'en', 'fr'
     * and 'nl', and anything else to 'nl'. So an unknown language and 'nl' do share
     * one key, which is right: they send bpost the same request.
     *
     * Two addresses that differ in any other way must never give the same key.
     * Two traps make that easy to lose:
     *  - a plain 'a|b' join lets a '|' inside a part move the boundary, so
     *    ('Rue de la Loi|16', '') and ('Rue de la Loi', '16|') would agree;
     *  - preg_replace() with the /u modifier returns null when the subject is not
     *    valid UTF-8, and null read as a string is '', so two unrelated addresses
     *    with a broken byte would agree.
     * The code below closes both: every part carries its byte length, and a null
     * from preg_replace() falls back to the original part. The language goes
     * through the very same length-prefixed join, so adding it cannot open a new
     * way for one part to reach into the next.
     *
     * @return string
     */
    public function cache_key()
    {
        $parts = array(
            $this->street_line,
            $this->extra_line,
            $this->postcode,
            $this->city,
            $this->country,
            $this->language,
        );

        $normal = array();
        foreach ($parts as $part) {
            $collapsed = preg_replace('/\s+/u', ' ', $part);

            if ($collapsed === null) {
                // The part is not valid UTF-8. Keep every byte of it: an empty
                // string here would give unrelated addresses one shared key.
                // mb_strtolower() would replace each bad byte with a substitute
                // character, which loses the same information, so use the
                // byte-wise strtolower() instead.
                $normal[] = trim(strtolower($part));
                continue;
            }

            if (function_exists('mb_strtolower')) {
                $collapsed = mb_strtolower($collapsed, 'UTF-8');
            } else {
                $collapsed = strtolower($collapsed);
            }

            $normal[] = trim($collapsed);
        }

        // Length-prefix every part, so no content can move a boundary. The result
        // reads back one way only: digits, ':', exactly that many bytes, '|'.
        $joined = '';
        foreach ($normal as $value) {
            $joined .= strlen($value) . ':' . $value . '|';
        }

        return md5($joined);
    }
}
