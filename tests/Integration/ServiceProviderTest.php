<?php

declare(strict_types=1);

use Illuminate\Filesystem\FilesystemAdapter;
use Statamic\Facades\Addon;
use UAMSWeb\Aether\MultisiteIdentities\ServiceProvider;
use UAMSWeb\Aether\MultisiteIdentities\Support\Imaging\BrandLogoRasterizer;
use UAMSWeb\Aether\MultisiteIdentities\Support\Imaging\SvgRasterizer;

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */
it('is discovered by Statamic as an add-on', function (): void {
    // Expect the add-on among those Statamic booted
    expect(Addon::all()->map->package()->all())->toContain('uams-web/aether-multisite-identities');
});

it('publishes its config file under the tag the README names', function (): void {
    // Read the paths published under the config tag
    $paths = ServiceProvider::pathsToPublish(null, 'aether-multisite-identities-config');

    // Expect the package config to publish to the app's config directory
    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/aether-multisite-identities.php')])
        ->and(array_values($paths))->toBe([config_path('aether-multisite-identities.php')]);
});

it('reads each config default when the host overrides nothing', function (string $key, string $default): void {
    // Expect the merged config to carry the package default
    expect(config('aether-multisite-identities.'.$key))->toBe($default);
})->with([
    'the identity global set' => ['global_set_handle', 'uams_multisite_settings'],
    'the logo asset container' => ['logo_container', 'logos'],
    'the header logo field' => ['header_logo_field', 'global_header_logo'],
    'the footer logo field' => ['footer_logo_field', 'global_footer_logo'],
]);

it('reads the logo raster defaults when the host overrides nothing', function (): void {
    expect(config('aether-multisite-identities.logo_raster_cache_directory'))->toBe('img/brand-raster')
        ->and(config('aether-multisite-identities.logo_raster_height'))->toBe(50);
});

it('keeps one brand logo rasterizer, caching under the web root at the configured directory and height', function (): void {
    config()->set('aether-multisite-identities.logo_raster_cache_directory', '/static/logos/');
    config()->set('aether-multisite-identities.logo_raster_height', 72);

    // Resolving it builds no Imagick driver, so this holds on a PHP without the extension too
    $rasterizer = app(BrandLogoRasterizer::class);

    $read = fn (string $property): mixed => new ReflectionProperty(BrandLogoRasterizer::class, $property)->getValue($rasterizer);

    /** @var FilesystemAdapter $disk */
    $disk = $read('disk');

    expect(app(BrandLogoRasterizer::class))->toBe($rasterizer)
        ->and($disk->getConfig())->toMatchArray([
            'driver' => 'local',
            'root' => public_path(),
            'url' => '/',
            'visibility' => 'public',
        ])
        ->and($read('cacheDirectory'))->toBe('static/logos')
        ->and($read('defaultHeight'))->toBe(72)
        ->and($read('rasterizer'))->toBeInstanceOf(SvgRasterizer::class);
});
