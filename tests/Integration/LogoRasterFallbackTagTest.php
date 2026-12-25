<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Contracts\Assets\Asset;
use Statamic\Facades\Antlers;
use Statamic\Fields\Value;
use Statamic\Tags\Parameters;
use UAMSWeb\Aether\MultisiteIdentities\Support\Imaging\BrandLogoRasterizer;
use UAMSWeb\Aether\MultisiteIdentities\Tags\LogoRasterFallback;

uses(MockeryPHPUnitIntegration::class);

covers(LogoRasterFallback::class);

/**
 * The `{{ logo_raster_fallback }}` tag: it resolves by its handle, reduces the `:asset` param to
 * a single Asset, reads `height`, and delegates to `BrandLogoRasterizer`. Ported from the host's
 * tests/Unit/Tags/LogoRasterFallbackTest.php and tests/Feature/Tags/LogoRasterFallbackTest.php
 * (#10). Here a missing or non-numeric `height` passes null, so the rasterizer's configured
 * default applies, where the host's tag passed a fixed 50.
 *
 * @command  vendor/bin/pest tests/Integration/LogoRasterFallbackTagTest.php
 */

/**
 * Bind a rasterizer double that expects exactly one call with this asset and height.
 */
function logoRasterExpect(?Asset $asset, ?int $height, ?string $url = '/raster.png'): void
{
    /** @var BrandLogoRasterizer&MockInterface $service */
    $service = Mockery::mock(BrandLogoRasterizer::class);
    $service->shouldReceive('fallbackUrl')->once()->with($asset, $height)->andReturn($url);
    app()->instance(BrandLogoRasterizer::class, $service);
}

/**
 * Run the tag directly with the given parameters.
 *
 * @param  array<string, mixed>  $parameters
 */
function logoRasterRun(array $parameters): string
{
    $tag = new LogoRasterFallback;
    $tag->setContext([]);
    $tag->setParameters($parameters);

    return $tag->index();
}

/**
 * An asset double the tag passes through untouched.
 */
function logoRasterAsset(): Asset
{
    /** @var Asset&MockInterface $asset */
    $asset = Mockery::mock(Asset::class);

    return $asset;
}

it('resolves the tag by its logo_raster_fallback handle', function (): void {
    $asset = logoRasterAsset();
    logoRasterExpect($asset, 50, '/img/brand-raster/abc123.png');

    $out = (string) Antlers::parse('{{ logo_raster_fallback :asset="logo" height="50" }}', ['logo' => $asset], true);

    expect(trim($out))->toBe('/img/brand-raster/abc123.png');
});

it('renders empty when the asset param is missing', function (): void {
    // No asset, so the rasterizer returns null and the tag emits an empty string
    logoRasterExpect(null, 50, null);

    $out = (string) Antlers::parse('{{ logo_raster_fallback height="50" }}', [], true);

    expect(trim($out))->toBe('');
});

it('unwraps an asset passed inside a Value', function (): void {
    // Parameters::make(), the route setParameters() takes, already unwraps a Value, so
    // the tag's own unwrap is reached only by params built without it, as here
    $asset = logoRasterAsset();
    logoRasterExpect($asset, null);

    $tag = new LogoRasterFallback;
    $tag->setContext([]);
    $tag->params = new Parameters(['asset' => new Value($asset)]);

    expect($tag->index())->toBe('/raster.png');
});

it('takes the first asset from a collection, skipping anything that is not one', function (): void {
    $first = logoRasterAsset();
    $second = logoRasterAsset();
    logoRasterExpect($first, 64);

    expect(logoRasterRun(['asset' => collect(['not an asset', $first, $second]), 'height' => 64]))->toBe('/raster.png');
});

it('takes the first asset from a wrapped list', function (): void {
    $first = logoRasterAsset();
    logoRasterExpect($first, null);

    expect(logoRasterRun(['asset' => new Value(['not-an-asset', $first, logoRasterAsset()])]))->toBe('/raster.png');
});

it('passes no asset for a list that holds none, or for a value that is not one', function (mixed $value): void {
    logoRasterExpect(null, null);

    expect(logoRasterRun(['asset' => $value]))->toBe('/raster.png');
})->with([
    'empty list' => [[]],
    'collection without an asset' => [fn (): Collection => collect(['a', 'b'])],
    'non-asset items' => [['foo', 123, null]],
    'string' => ['logo.png'],
]);

it('uses a numeric height and passes none otherwise, so the configured default applies', function (mixed $height, ?int $expected): void {
    $asset = logoRasterAsset();
    logoRasterExpect($asset, $expected);

    expect(logoRasterRun(['asset' => $asset, 'height' => $height]))->toBe('/raster.png');
})->with([
    'numeric string' => ['80', 80],
    'integer' => [120, 120],
    'not numeric' => ['tall', null],
]);

it('passes no height when none is given', function (): void {
    $asset = logoRasterAsset();
    logoRasterExpect($asset, null);

    expect(logoRasterRun(['asset' => $asset]))->toBe('/raster.png');
});

it('renders an empty string when the rasterizer returns nothing', function (): void {
    logoRasterExpect(null, null, null);

    expect(logoRasterRun([]))->toBe('');
});
