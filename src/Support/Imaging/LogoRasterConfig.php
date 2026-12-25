<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Support\Imaging;

use InvalidArgumentException;

/**
 * The brand logo raster fallback's settings, as the host configures them (#10).
 *
 * The provider reads both settings here when it builds the rasterizer, so each is
 * read and checked in one place.
 */
final class LogoRasterConfig
{
    /**
     * The web-root-relative directory of the cached PNGs, from `logo_raster_cache_directory`,
     * with any leading or trailing slash removed.
     *
     * @throws InvalidArgumentException When the setting does not name a directory.
     */
    public static function cacheDirectory(): string
    {
        $directory = config('aether-multisite-identities.logo_raster_cache_directory');

        // Refuse a value that names no directory, saying which setting to fix
        if (! \is_string($directory) || trim($directory, '/') === '') {
            throw new InvalidArgumentException('aether-multisite-identities.logo_raster_cache_directory must name a directory under the web root; it is '.get_debug_type($directory).'.');
        }

        return trim($directory, '/');
    }

    /**
     * The default PNG height in pixels, from `logo_raster_height`.
     *
     * @throws InvalidArgumentException When the setting is not a positive integer.
     */
    public static function height(): int
    {
        $height = config('aether-multisite-identities.logo_raster_height');

        // Refuse a value that is not a height, saying which setting to fix
        if (! \is_int($height) || $height < 1) {
            throw new InvalidArgumentException('aether-multisite-identities.logo_raster_height must be a positive integer; it is '.get_debug_type($height).'.');
        }

        return $height;
    }
}
