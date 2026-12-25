<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Support;

use InvalidArgumentException;

/**
 * Where the site logos live, as the host configures it (#11): the asset container
 * they are stored in and the identity global set's header and footer logo fields.
 *
 * Every class that reads a logo takes these handles from here, so each setting is
 * read and checked in one place.
 */
final class LogoSettings
{
    /**
     * The handle of the asset container the logos are stored in, from `logo_container`.
     *
     * @throws InvalidArgumentException When `logo_container` is not a non-empty string.
     */
    public static function container(): string
    {
        return self::handle('logo_container', 'an asset container');
    }

    /**
     * The handle of the identity set's header logo field, from `header_logo_field`.
     *
     * @throws InvalidArgumentException When `header_logo_field` is not a non-empty string.
     */
    public static function headerLogoField(): string
    {
        return self::handle('header_logo_field', 'a field');
    }

    /**
     * The handle of the identity set's footer logo field, from `footer_logo_field`.
     *
     * @throws InvalidArgumentException When `footer_logo_field` is not a non-empty string.
     */
    public static function footerLogoField(): string
    {
        return self::handle('footer_logo_field', 'a field');
    }

    /**
     * Read one handle setting, refusing a value that names nothing.
     *
     * @param  string  $key  The setting's key under `aether-multisite-identities`
     * @param  string  $names  What the handle names, for the message
     *
     * @throws InvalidArgumentException When the setting is not a non-empty string.
     */
    private static function handle(string $key, string $names): string
    {
        $handle = config('aether-multisite-identities.'.$key);

        // Refuse a handle that names nothing, saying which setting to fix
        if (! \is_string($handle) || $handle === '') {
            throw new InvalidArgumentException("aether-multisite-identities.{$key} must name {$names}; it is ".get_debug_type($handle).'.');
        }

        return $handle;
    }
}
