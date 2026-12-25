<?php

declare(strict_types=1);

use Intervention\Image\Exceptions\MissingDependencyException;
use Intervention\Image\Interfaces\ImageManagerInterface;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use UAMSWeb\Aether\MultisiteIdentities\Support\Imaging\SvgRasterizer;

uses(MockeryPHPUnitIntegration::class);

covers(SvgRasterizer::class);

/**
 * The capability behind the brand logo raster fallback: SVG markup is rasterized to a PNG of the
 * requested height. Ported from the host's tests/Unit/Support/Imaging/SvgRasterizerTest.php (#10).
 * The rasterizing cases need the Imagick extension, the only driver that decodes SVG, and skip
 * without it; the case for a PHP without Imagick skips where it is loaded.
 *
 * @command  vendor/bin/pest tests/Unit/SvgRasterizerTest.php
 */
function rasterizerSampleSvg(): string
{
    return '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="50" viewBox="0 0 200 50">'
        .'<rect width="200" height="50" fill="#1f4e79"/>'
        .'<text x="10" y="32" fill="#fff" font-size="24">UAMS</text></svg>';
}

it('rasterizes svg markup to a png at the requested height', function (): void {
    $png = SvgRasterizer::imagick()->toPng(rasterizerSampleSvg(), 50);

    // The PNG signature proves a real PNG was produced, not the SVG passed through
    expect(bin2hex(substr($png, 0, 8)))->toBe('89504e470d0a1a0a');

    $image = new Imagick;
    $image->readImageBlob($png);

    // A 200x50 SVG scaled to height 50 keeps its 4:1 aspect ratio
    expect($image->getImageHeight())->toBe(50)
        ->and($image->getImageWidth())->toBe(200)
        ->and($image->getImageFormat())->toBe('PNG');
})->skip(! extension_loaded('imagick'), 'Imagick is required to rasterize SVG.');

it('scales to a different height while preserving aspect ratio', function (): void {
    $png = SvgRasterizer::imagick()->toPng(rasterizerSampleSvg(), 25);

    $image = new Imagick;
    $image->readImageBlob($png);

    expect($image->getImageHeight())->toBe(25)
        ->and($image->getImageWidth())->toBe(100);
})->skip(! extension_loaded('imagick'), 'Imagick is required to rasterize SVG.');

it('clamps a non-positive height to one pixel', function (): void {
    $png = SvgRasterizer::imagick()->toPng(rasterizerSampleSvg(), 0);

    $image = new Imagick;
    $image->readImageBlob($png);

    expect($image->getImageHeight())->toBe(1);
})->skip(! extension_loaded('imagick'), 'Imagick is required to rasterize SVG.');

it('builds no driver until it rasterizes, so a host without Imagick can still resolve it', function (): void {
    // The Imagick driver refuses to construct without the extension, so it must not be built here
    $manager = (new ReflectionProperty(SvgRasterizer::class, 'imageManager'))->getValue(SvgRasterizer::imagick());

    expect($manager)->toBeNull();
});

it('reuses the image manager it was given', function (): void {
    // A manager whose decode fails proves the given one is used, not an Imagick one built in its place
    /** @var ImageManagerInterface&MockInterface $manager */
    $manager = Mockery::mock(ImageManagerInterface::class);
    $manager->shouldReceive('decodeBinary')->once()->with('<svg/>')->andThrow(new RuntimeException('decode failed'));

    expect(fn (): string => (new SvgRasterizer($manager))->toPng('<svg/>', 50))
        ->toThrow(RuntimeException::class, 'decode failed');
});

it('refuses to rasterize where the Imagick extension is not loaded', function (): void {
    expect(fn (): string => SvgRasterizer::imagick()->toPng(rasterizerSampleSvg(), 50))
        ->toThrow(MissingDependencyException::class);
})->skip(extension_loaded('imagick'), 'Imagick is loaded here.');
