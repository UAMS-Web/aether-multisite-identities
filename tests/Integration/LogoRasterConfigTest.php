<?php

declare(strict_types=1);

use UAMSWeb\Aether\MultisiteIdentities\Support\Imaging\LogoRasterConfig;

covers(LogoRasterConfig::class);

/**
 * The one reader of `logo_raster_cache_directory` and `logo_raster_height` (#10).
 *
 * @command  vendor/bin/pest tests/Integration/LogoRasterConfigTest.php
 */
it('reads the cache directory the config names, defaulting to the host\'s img/brand-raster', function (): void {
    expect(LogoRasterConfig::cacheDirectory())->toBe('img/brand-raster');

    config()->set('aether-multisite-identities.logo_raster_cache_directory', 'static/logos');
    expect(LogoRasterConfig::cacheDirectory())->toBe('static/logos');
});

it('drops leading and trailing slashes from the cache directory', function (): void {
    config()->set('aether-multisite-identities.logo_raster_cache_directory', '/static/logos/');

    expect(LogoRasterConfig::cacheDirectory())->toBe('static/logos');
});

it('refuses a cache directory that names none, naming the setting and the type it holds', function (mixed $directory, string $type): void {
    config()->set('aether-multisite-identities.logo_raster_cache_directory', $directory);

    expect(fn (): string => LogoRasterConfig::cacheDirectory())
        ->toThrow(InvalidArgumentException::class, "aether-multisite-identities.logo_raster_cache_directory must name a directory under the web root; it is {$type}.");
})->with([
    'unset' => [null, 'null'],
    'empty' => ['', 'string'],
    'only slashes' => ['//', 'string'],
    'a number' => [5, 'int'],
]);

it('reads the default height the config names, defaulting to 50', function (): void {
    expect(LogoRasterConfig::height())->toBe(50);

    config()->set('aether-multisite-identities.logo_raster_height', 1);
    expect(LogoRasterConfig::height())->toBe(1);
});

it('refuses a height that is not a positive integer, naming the setting and the type it holds', function (mixed $height, string $type): void {
    config()->set('aether-multisite-identities.logo_raster_height', $height);

    expect(fn (): int => LogoRasterConfig::height())
        ->toThrow(InvalidArgumentException::class, "aether-multisite-identities.logo_raster_height must be a positive integer; it is {$type}.");
})->with([
    'unset' => [null, 'null'],
    'zero' => [0, 'int'],
    'negative' => [-5, 'int'],
    'a numeric string' => ['50', 'string'],
    'a float' => [50.0, 'float'],
]);
