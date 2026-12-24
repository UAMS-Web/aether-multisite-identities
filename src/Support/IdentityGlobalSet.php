<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Support;

use InvalidArgumentException;

/**
 * The identity global set the add-on reads, as the host configures it (#25).
 *
 * Every class that reads the set takes its handle from here, so the setting is
 * read and checked in one place.
 */
final class IdentityGlobalSet
{
    /**
     * The handle of the identity global set, from `global_set_handle`.
     *
     * @throws InvalidArgumentException When `global_set_handle` is not a non-empty string.
     */
    public static function handle(): string
    {
        $handle = config('aether-multisite-identities.global_set_handle');

        // Refuse a handle that names no set, saying which setting to fix
        if (! \is_string($handle) || $handle === '') {
            throw new InvalidArgumentException('aether-multisite-identities.global_set_handle must name a global set; it is '.get_debug_type($handle).'.');
        }

        return $handle;
    }
}
