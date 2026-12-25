<?php

declare(strict_types=1);

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Contracts\Assets\Asset;
use UAMSWeb\Aether\MultisiteIdentities\Support\Imaging\BrandLogoRasterizer;
use UAMSWeb\Aether\MultisiteIdentities\Support\Imaging\SvgRasterizer;

uses(MockeryPHPUnitIntegration::class);

covers(BrandLogoRasterizer::class);

/**
 * The branch and cache logic of the brand logo raster fallback, with a stubbed rasterizer, so
 * these run without the Imagick extension. Ported from the host's
 * tests/Feature/Support/Imaging/BrandLogoRasterizerTest.php (#10), with cases for the configured
 * cache directory and default height and for unreadable contents. The rasterization itself is
 * SvgRasterizerTest's. Each case caches on a local disk in a directory of its own under the system temp directory, so parallel workers share nothing; `Storage::fake()` would point every worker at one shared directory.
 *
 * @command  vendor/bin/pest tests/Integration/BrandLogoRasterizerTest.php
 */

afterEach(function (): void {
    // Remove every cache directory this test made
    foreach (logoRasterRoots() as $root) {
        File::deleteDirectory($root);
    }

    logoRasterRoots(reset: true);
});

/**
 * The cache directories made so far in this test, cleared when `$reset` is true.
 *
 * @return list<string>
 */
function logoRasterRoots(?string $add = null, bool $reset = false): array
{
    /** @var list<string> $roots */
    static $roots = [];

    if ($reset) {
        $roots = [];
    }

    if ($add !== null) {
        $roots[] = $add;
    }

    return $roots;
}

/**
 * A local cache disk in a directory of its own under the system temp directory.
 */
function logoRasterDisk(): FilesystemAdapter
{
    $root = sys_get_temp_dir().'/logo-raster-'.uniqid('', true);
    logoRasterRoots($root);

    /** @var FilesystemAdapter $disk */
    $disk = Storage::build(['driver' => 'local', 'root' => $root]);

    return $disk;
}

/**
 * A logo asset double.
 *
 * @param  string  $extension  The asset's file extension
 * @param  string  $url  The asset's own URL
 * @param  mixed  $contents  What reading the asset returns
 */
function rasterizerFakeAsset(string $extension, string $url, mixed $contents = ''): Asset
{
    /** @var Asset&MockInterface $asset */
    $asset = Mockery::mock(Asset::class);
    $asset->shouldReceive('extension')->andReturn($extension);
    $asset->shouldReceive('url')->andReturn($url);
    $asset->shouldReceive('contents')->andReturn($contents);

    return $asset;
}

/**
 * A rasterizer double that must never be asked for a PNG.
 */
function rasterizerNeverCalled(): SvgRasterizer
{
    /** @var SvgRasterizer&MockInterface $rasterizer */
    $rasterizer = Mockery::mock(SvgRasterizer::class);
    $rasterizer->shouldNotReceive('toPng');

    return $rasterizer;
}

/**
 * A rasterizer double that returns PNG bytes once.
 */
function rasterizerReturningOnce(): SvgRasterizer
{
    /** @var SvgRasterizer&MockInterface $rasterizer */
    $rasterizer = Mockery::mock(SvgRasterizer::class);
    $rasterizer->shouldReceive('toPng')->once()->andReturn('PNG-BYTES');

    return $rasterizer;
}

it('returns null when no asset is set', function (): void {
    $service = new BrandLogoRasterizer(rasterizerNeverCalled(), logoRasterDisk());

    expect($service->fallbackUrl(null))->toBeNull();
});

it('returns the asset url unchanged for an already-raster logo', function (): void {
    $service = new BrandLogoRasterizer(rasterizerNeverCalled(), logoRasterDisk());
    $asset = rasterizerFakeAsset('png', '/assets/logos/logo.png');

    expect($service->fallbackUrl($asset, 50))->toBe('/assets/logos/logo.png');
});

it('returns the asset url when an svg cannot be read', function (mixed $contents): void {
    $service = new BrandLogoRasterizer(rasterizerNeverCalled(), logoRasterDisk());
    $asset = rasterizerFakeAsset('svg', '/assets/logos/logo.svg', $contents);

    expect($service->fallbackUrl($asset, 50))->toBe('/assets/logos/logo.svg');
})->with([
    'null' => [null],
    'false' => [false],
]);

it('rasterizes an svg logo to a cached png and returns its url', function (): void {
    $disk = logoRasterDisk();

    $service = new BrandLogoRasterizer(rasterizerReturningOnce(), $disk);
    $asset = rasterizerFakeAsset('svg', '/assets/logos/logo.svg', '<svg/>');

    $url = $service->fallbackUrl($asset, 50);

    expect($url)->toContain('img/brand-raster/')->toEndWith('.png');

    // The generated PNG is persisted on the cache disk
    $relative = 'img/brand-raster/'.basename((string) parse_url((string) $url, PHP_URL_PATH));
    $disk->assertExists($relative);
    expect($disk->get($relative))->toBe('PNG-BYTES');
});

it('generates the raster once and reuses the cache on later calls', function (): void {
    // The rasterizer's `once()` is the assertion: a cache hit must not re-rasterize
    $service = new BrandLogoRasterizer(rasterizerReturningOnce(), logoRasterDisk());
    $asset = rasterizerFakeAsset('svg', '/assets/logos/logo.svg', '<svg/>');

    $first = $service->fallbackUrl($asset, 50);
    $second = $service->fallbackUrl($asset, 50);

    expect($second)->toBe($first);
});

it('falls back to the svg url when rasterization fails', function (): void {
    /** @var SvgRasterizer&MockInterface $rasterizer */
    $rasterizer = Mockery::mock(SvgRasterizer::class);
    $rasterizer->shouldReceive('toPng')->andThrow(new RuntimeException('no driver'));

    $service = new BrandLogoRasterizer($rasterizer, logoRasterDisk());
    $asset = rasterizerFakeAsset('svg', '/assets/logos/logo.svg', '<svg/>');

    // Graceful degradation: the SVG URL is a safe <img> fallback
    expect($service->fallbackUrl($asset, 50))->toBe('/assets/logos/logo.svg');
});

it('treats the extension case-insensitively', function (): void {
    $service = new BrandLogoRasterizer(rasterizerReturningOnce(), logoRasterDisk());
    $asset = rasterizerFakeAsset('SVG', '/assets/logos/logo.SVG', '<svg/>');

    expect($service->fallbackUrl($asset, 50))->toContain('img/brand-raster/');
});

it('names the cached png by the markup and the default height, under a web-root path', function (): void {
    $disk = logoRasterDisk();
    /** @var SvgRasterizer&MockInterface $rasterizer */
    $rasterizer = Mockery::mock(SvgRasterizer::class);
    $rasterizer->shouldReceive('toPng')->once()->with('<svg/>', 50)->andReturn('PNG-BYTES');

    $service = new BrandLogoRasterizer($rasterizer, $disk);
    $asset = rasterizerFakeAsset('svg', '/assets/logos/logo.svg', '<svg/>');

    // The cache key is the markup and the height joined by a pipe, and 50 is the default height
    $relative = 'img/brand-raster/'.md5('<svg/>|50').'.png';

    expect($service->fallbackUrl($asset))->toBe('/'.$relative);
    $disk->assertExists($relative);
});

it('caches under the directory and at the default height it was given', function (): void {
    $disk = logoRasterDisk();
    /** @var SvgRasterizer&MockInterface $rasterizer */
    $rasterizer = Mockery::mock(SvgRasterizer::class);
    $rasterizer->shouldReceive('toPng')->once()->with('<svg/>', 80)->andReturn('PNG-BYTES');

    $service = new BrandLogoRasterizer($rasterizer, $disk, 'static/logos', 80);
    $asset = rasterizerFakeAsset('svg', '/assets/logos/logo.svg', '<svg/>');

    $relative = 'static/logos/'.md5('<svg/>|80').'.png';

    expect($service->fallbackUrl($asset))->toBe('/'.$relative);
    $disk->assertExists($relative);
});

it('rasterizes at a requested height instead of the default', function (): void {
    /** @var SvgRasterizer&MockInterface $rasterizer */
    $rasterizer = Mockery::mock(SvgRasterizer::class);
    $rasterizer->shouldReceive('toPng')->once()->with('<svg/>', 120)->andReturn('PNG-BYTES');

    $service = new BrandLogoRasterizer($rasterizer, logoRasterDisk(), 'img/brand-raster', 80);
    $asset = rasterizerFakeAsset('svg', '/assets/logos/logo.svg', '<svg/>');

    expect($service->fallbackUrl($asset, 120))->toBe('/img/brand-raster/'.md5('<svg/>|120').'.png');
});
