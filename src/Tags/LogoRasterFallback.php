<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Tags;

use Statamic\Contracts\Assets\Asset;
use Statamic\Fields\Value;
use Statamic\Tags\Parameters;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\MultisiteIdentities\Support\Imaging\BrandLogoRasterizer;

/**
 * `{{ logo_raster_fallback :asset="..." height="50" }}`
 *
 * Returns a raster `<img>` fallback URL for a brand logo asset: an SVG is
 * rasterized to a cached PNG, an already-raster asset returns its own URL, and a
 * missing asset returns an empty string. Delegates the resolution and caching to
 * `BrandLogoRasterizer`.
 *
 * Ported from the host application's `App\Tags\LogoRasterFallback` (#10), handle and parameters
 * unchanged. Without a numeric `height` the height is `logo_raster_height` (50 unless configured)
 * rather than a fixed 50.
 */
class LogoRasterFallback extends Tags
{
    /**
     * Resolve the fallback URL for the asset passed through `:asset`.
     */
    public function index(): string
    {
        // Narrow the untyped Tags::$params to its concrete type
        /** @var Parameters $params */
        $params = $this->params;

        $asset = $this->resolveAsset($params->get('asset'));

        // Only a numeric height overrides the configured default
        $heightParam = $params->get('height');
        $height = is_numeric($heightParam) ? (int) $heightParam : null;

        return (string) app(BrandLogoRasterizer::class)->fallbackUrl($asset, $height);
    }

    /**
     * Normalize the `:asset` param to a single Asset.
     *
     * A `max_files: 1` assets field augments to a single Asset, but the value
     * may arrive wrapped in a `Value` or as an asset collection, so unwrap those
     * defensively.
     */
    private function resolveAsset(mixed $value): ?Asset
    {
        // Unwrap a Value to what it holds
        if ($value instanceof Value) {
            $value = $value->value();
        }

        // A single asset is the answer
        if ($value instanceof Asset) {
            return $value;
        }

        // Otherwise take the first asset of a collection, skipping anything that is not one
        if (is_iterable($value)) {
            foreach ($value as $item) {
                if ($item instanceof Asset) {
                    return $item;
                }
            }
        }

        return null;
    }
}
