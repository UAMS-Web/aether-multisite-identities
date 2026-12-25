<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Support\Imaging;

use Illuminate\Contracts\Filesystem\Filesystem;
use Statamic\Contracts\Assets\Asset;
use Throwable;

/**
 * Resolves the `<img>` raster fallback URL for a brand logo asset.
 *
 * The header brand `<picture>` serves SVG to capable browsers through `<source>`
 * elements; the `<img>` fallback needs a raster. Rather than require editors to
 * upload a second raster version of every logo, an SVG logo is rasterized once
 * to a cached PNG and that cached URL is returned. Assets that are already
 * raster, that have unreadable contents, and any rasterization failure degrade
 * to the asset's own URL.
 *
 * Ported from the host application's `App\Support\Imaging\BrandLogoRasterizer` (#10). The cache
 * directory and the default height, constants there, come from the add-on's config here.
 */
class BrandLogoRasterizer
{
    /**
     * @param  SvgRasterizer  $rasterizer  Turns SVG markup into PNG bytes
     * @param  Filesystem  $disk  The cache disk, rooted at the web root
     * @param  string  $cacheDirectory  Web-root-relative directory of the cached PNGs, with no leading or trailing slash
     * @param  int  $defaultHeight  The PNG height in pixels when the caller names none
     */
    public function __construct(
        private readonly SvgRasterizer $rasterizer,
        private readonly Filesystem $disk,
        private readonly string $cacheDirectory = 'img/brand-raster',
        private readonly int $defaultHeight = 50,
    ) {}

    /**
     * Resolve the raster fallback URL for a brand logo asset.
     *
     * @param  Asset|null  $asset  The logo asset (a `max_files: 1` field augments to a single Asset)
     * @param  int|null  $height  Target PNG height in pixels, or null for the default height
     * @return string|null The fallback image URL, or null when no asset is set
     */
    public function fallbackUrl(?Asset $asset, ?int $height = null): ?string
    {
        // No asset, no fallback
        if (! $asset instanceof Asset) {
            return null;
        }

        $contents = $asset->contents();

        // Only an SVG with readable string contents can be rasterized. Anything
        // else (an already-raster asset, or unreadable contents) falls through
        // to the asset's own URL, the correct `<img>` fallback in that case.
        if (strtolower($asset->extension()) === 'svg' && \is_string($contents)) {
            try {
                return $this->rasterUrl($contents, $height ?? $this->defaultHeight);
            } catch (Throwable) {
                // Rasterization unavailable (no SVG-capable driver, malformed
                // source): fall through to the SVG URL, a safe fallback since
                // virtually all browsers render SVG in an `<img>`.
            }
        }

        return $asset->url();
    }

    /**
     * Return the cached PNG URL for the SVG markup, generating it on a cache miss.
     *
     * @param  string  $contents  Raw SVG markup
     * @param  int  $height  Target PNG height in pixels
     */
    private function rasterUrl(string $contents, int $height): string
    {
        // Content-address the cache: an edited logo yields new markup and a new
        // hash (so it regenerates), and each requested height stays distinct.
        $path = $this->cacheDirectory.'/'.md5($contents.'|'.$height).'.png';

        // Generate once and persist; later requests reuse the cached PNG
        if (! $this->disk->exists($path)) {
            $this->disk->put($path, $this->rasterizer->toPng($contents, $height));
        }

        // The cache disk is rooted at the web root, so the URL is the path itself
        return '/'.$path;
    }
}
