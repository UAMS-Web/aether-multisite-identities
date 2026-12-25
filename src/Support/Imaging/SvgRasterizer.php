<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Support\Imaging;

use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Exceptions\MissingDependencyException;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageManagerInterface;

/**
 * Rasterizes SVG markup into PNG bytes through Intervention's Imagick pipeline.
 *
 * Statamic's `{{ glide }}` tag cannot do this: its pre-flight
 * `Statamic\Imaging\ImageValidator` rejects SVG because Intervention's driver
 * reports `supports('svg') === false`, although the underlying Imagick build
 * decodes and rasterizes SVG correctly. The brand logo raster fallback
 * therefore generates the PNG here rather than through Glide.
 *
 * Ported from the host application's `App\Support\Imaging\SvgRasterizer` (#10).
 */
class SvgRasterizer
{
    /**
     * @param  ImageManagerInterface|null  $imageManager  The image manager whose driver decodes the SVG,
     *                                                     or null to build the Imagick one on first use
     */
    public function __construct(private ?ImageManagerInterface $imageManager = null) {}

    /**
     * Build a rasterizer backed by the Imagick driver, the only driver that
     * rasterizes SVG (GD cannot).
     *
     * The driver is built on the first rasterization, not here: Intervention's
     * driver refuses to construct without the Imagick extension, and a host
     * without it must still resolve the rasterizer and fall back to the logo's
     * own URL rather than fail.
     */
    public static function imagick(): self
    {
        return new self;
    }

    /**
     * Rasterize SVG markup to PNG bytes, scaled to the given height with the
     * aspect ratio preserved.
     *
     * @param  string  $svgContents  Raw SVG markup
     * @param  int  $height  Target height in pixels; below 1 is raised to 1
     * @return string PNG bytes
     *
     * @throws MissingDependencyException When the Imagick extension is not loaded.
     */
    public function toPng(string $svgContents, int $height): string
    {
        // Build the Imagick manager on first use; this throws without the Imagick extension
        $this->imageManager ??= ImageManager::usingDriver(new ImagickDriver);

        return (string) $this->imageManager
            ->decodeBinary($svgContents)
            ->scale(height: max(1, $height))
            ->encode(new PngEncoder);
    }
}
