<?php
/**
 * Versioned-mutation guard + contextual order validation for the pickup-selection
 * sidecar (map-widget spec §4.4 / §5.1).
 *
 * The widget sends every save/clear with a `mutationId` (idempotency key) and an
 * `expectedVersion` (the last selectionVersion it saw). The backend — this class — is
 * the arbiter: a stale expectedVersion is rejected and the authoritative state returned,
 * which closes the races client-side serialization cannot (an aborted HTTP request that
 * still commits, an old save resurrecting a cleared point, an old clear deleting a new
 * point, two widget instances racing).
 *
 * Direct port of the Magento 2 reference implementation
 * (Shiptimize\Shipping\Model\Core\PickupSelectionGuard) — keep the LOGIC of the two in
 * lockstep. Kept pure PHP (no WordPress/WooCommerce deps) so it is unit-testable:
 * see tests/test-shiptimize-pickup-selection-guard.php.
 */
class ShiptimizePickupSelectionGuard
{
    const OUTCOME_APPLY = 'apply';
    const OUTCOME_IDEMPOTENT = 'idempotent';
    const OUTCOME_STALE = 'stale';

    const ERROR_NO_SELECTION = 'Please select a pickup point before continuing.';
    const ERROR_CONTEXT_MISMATCH = 'Your pickup point no longer matches the order. Please choose it again.';
    const ERROR_MISSING_FIELDS = 'The selected pickup point is missing required information.';

    /**
     * Decide what a mutation may do against the stored row.
     *
     * @param array|null $stored stored sidecar row; keys used:
     *                           selection_version (int), last_mutation_id (string)
     * @param string $mutationId
     * @param int $expectedVersion
     * @return array ['outcome' => string, 'nextVersion' => int]
     */
    public function decide($stored, $mutationId, $expectedVersion)
    {
        $expectedVersion = (int) $expectedVersion;

        if ($stored === null) {
            // Nothing persisted yet: only a fresh client (expectedVersion 0) may write.
            return $expectedVersion === 0
                ? array('outcome' => self::OUTCOME_APPLY, 'nextVersion' => 1)
                : array('outcome' => self::OUTCOME_STALE, 'nextVersion' => 0);
        }

        $storedVersion = isset($stored['selection_version']) ? (int) $stored['selection_version'] : 0;

        // Idempotent retry: the same mutation arriving twice (timeout + retry) must not
        // advance the version or duplicate effects.
        $lastMutationId = isset($stored['last_mutation_id']) ? $stored['last_mutation_id'] : '';
        if ($mutationId !== '' && $lastMutationId === $mutationId) {
            return array('outcome' => self::OUTCOME_IDEMPOTENT, 'nextVersion' => $storedVersion);
        }

        if ($expectedVersion === $storedVersion) {
            return array('outcome' => self::OUTCOME_APPLY, 'nextVersion' => $storedVersion + 1);
        }

        return array('outcome' => self::OUTCOME_STALE, 'nextVersion' => $storedVersion);
    }

    /**
     * Contextual order-placement validation (§5.1): presence is NOT validity. The stored
     * selection must be bound to the order's CURRENT carrier/method/destination, and any
     * required map fields must carry values.
     *
     * @param array|null $stored sidecar row; keys used: point_id, carrier_id,
     *                           method_code, postcode, country, option_field_values (json)
     * @param array $expected keys: mandatory (bool), carrier_id (int),
     *                        method_code (string), postcode (string), country (string),
     *                        required_field_ids (int[])
     * @return string|null error string, or null when valid
     */
    public function validateForOrder($stored, $expected)
    {
        $mandatory = !empty($expected['mandatory']);

        if ($stored === null || empty($stored['point_id'])) {
            return $mandatory ? self::ERROR_NO_SELECTION : null;
        }

        // A selection persisted under a previous carrier or shipping method does not
        // satisfy the current one.
        $storedCarrierId = isset($stored['carrier_id']) ? (int) $stored['carrier_id'] : 0;
        $expectedCarrierId = isset($expected['carrier_id']) ? (int) $expected['carrier_id'] : 0;
        if ($storedCarrierId !== $expectedCarrierId) {
            return $mandatory ? self::ERROR_CONTEXT_MISMATCH : null;
        }
        $storedMethod = isset($stored['method_code']) ? $stored['method_code'] : '';
        if (!empty($expected['method_code'])
            && $storedMethod !== ''
            && $storedMethod !== $expected['method_code']) {
            return $mandatory ? self::ERROR_CONTEXT_MISMATCH : null;
        }

        // Destination binding: postcode + country, whitespace/case-insensitive.
        foreach (array('postcode', 'country') as $field) {
            $have = $this->normalize((string) (isset($stored[$field]) ? $stored[$field] : ''));
            $want = $this->normalize((string) (isset($expected[$field]) ? $expected[$field] : ''));
            if ($have !== '' && $want !== '' && $have !== $want) {
                return $mandatory ? self::ERROR_CONTEXT_MISMATCH : null;
            }
        }

        // Required map fields (§3.4): each required id needs a non-empty value.
        $required = isset($expected['required_field_ids']) ? $expected['required_field_ids'] : array();
        if ($required) {
            $values = array();
            $decoded = json_decode((string) (isset($stored['option_field_values']) ? $stored['option_field_values'] : '[]'), true);
            foreach (is_array($decoded) ? $decoded : array() as $entry) {
                if (isset($entry['id'])) {
                    $values[(int) $entry['id']] = trim((string) (isset($entry['value']) ? $entry['value'] : ''));
                }
            }
            foreach ($required as $id) {
                if (!isset($values[(int) $id]) || $values[(int) $id] === '') {
                    return self::ERROR_MISSING_FIELDS;
                }
            }
        }

        return null;
    }

    /**
     * @param string $v
     * @return string
     */
    private function normalize($v)
    {
        $collapsed = preg_replace('/\s+/', '', (string) $v);
        return strtoupper($collapsed === null ? '' : $collapsed);
    }
}
