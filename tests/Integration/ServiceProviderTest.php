<?php

declare(strict_types=1);

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Statamic\Facades\Addon;
use Statamic\Facades\Antlers;
use UAMSWeb\Aether\MultisiteIdentities\ServiceProvider;
use UAMSWeb\Aether\MultisiteIdentities\Support\Imaging\BrandLogoRasterizer;
use UAMSWeb\Aether\MultisiteIdentities\Support\Imaging\SvgRasterizer;

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */

// Each tag the add-on serves, as content calls it, with its handle
dataset('content tags', [
    'footer_logo' => ['{{ footer_logo }}{{ handle }}{{ /footer_logo }}', 'footer_logo'],
    'get_global' => ['{{ get_global }}', 'get_global'],
    'get_schema_logo_urls' => ['{{ get_schema_logo_urls }}', 'get_schema_logo_urls'],
    'global_origin' => ['{{ global_origin }}', 'global_origin'],
    'logo_raster_fallback' => ['{{ logo_raster_fallback }}', 'logo_raster_fallback'],
]);

/**
 * The access violations logged while Antlers parses a template as stored content.
 *
 * @param  string  $template  The template to parse.
 * @return list<string> Each violation's message.
 */
function contentAccessViolations(string $template): array
{
    /** @var Collection<int, string> $violations */
    $violations = new Collection;
    Log::listen(function (MessageLogged $event) use ($violations): void {
        // Keep Statamic's refusals only
        if (str_starts_with($event->message, 'Runtime Access Violation: ')) {
            $violations->push($event->message);
        }
    });

    // Parse untrusted, as Statamic parses content
    Antlers::parse($template, [], false);

    return array_values($violations->all());
}

/**
 * The allowed content tags after the provider adds its own to the given list.
 *
 * @param  array<array-key, mixed>|string|null  $configured  What the host lists.
 * @return array<array-key, mixed> The list the provider leaves in the configuration.
 */
function allowedContentTagsAfterBoot(array|string|null $configured): array
{
    // Set the host's list, then add the add-on's tags as booting does
    config()->set('statamic.antlers.allowedContentTags', $configured);
    new ServiceProvider(app())->allowContentTags();

    return Arr::wrap(config('statamic.antlers.allowedContentTags'));
}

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

it('runs each of its tags in content once it has booted, with no access violation (#48)', function (string $template): void {
    // Expect no refusal with the list the booted provider left
    expect(contentAccessViolations($template))->toBe([]);
})->with('content tags');

it('has each of its tags refused in content when the list omits it (#48)', function (string $template, string $tag): void {
    // Leave Statamic's defaults alone in the list
    config()->set('statamic.antlers.allowedContentTags', ['@default']);

    // Expect the refusal logged, so an empty result above means the tag was allowed
    expect(contentAccessViolations($template)[0] ?? null)->toStartWith("Runtime Access Violation: {$tag}:");
})->with('content tags');

it('still has a tag nothing lists refused in content (#48)', function (): void {
    // Expect one of Statamic's own tags, outside its defaults, to be refused with the add-on booted
    expect(contentAccessViolations('{{ collection from="pages" }}{{ title }}{{ /collection }}')[0] ?? null)
        ->toStartWith('Runtime Access Violation: collection:');
});

it('adds its content tags after the ones the host lists, as a plain list (#48)', function (): void {
    // Expect the host's entry first, then every one of the add-on's
    expect(allowedContentTagsAfterBoot(['named' => 'collection']))->toBe([
        'collection',
        'footer_logo',
        'footer_logo:*',
        'get_global',
        'get_global:*',
        'get_schema_logo_urls',
        'get_schema_logo_urls:*',
        'global_origin',
        'global_origin:*',
        'logo_raster_fallback',
        'logo_raster_fallback:*',
    ]);
});

it('keeps the default content tags when the host lists none, or one as a string (#48)', function (?string $configured): void {
    // Expect the defaults kept, with the add-on's tags after them
    $tags = allowedContentTagsAfterBoot($configured);
    expect($tags[0] ?? null)->toBe('@default')
        ->and($tags)->toContain('get_global', 'get_global:*');
})->with([
    'unset' => [null],
    'one entry as a string' => ['@default'],
]);

it('does not list a content tag twice when the host already lists it (#48)', function (): void {
    // Expect one entry for the tag the host lists, and the add-on's others still added
    $tags = allowedContentTagsAfterBoot(['@default', 'get_global', 'get_global:*']);
    expect($tags)->toHaveCount(11)
        ->and(array_keys($tags, 'get_global', true))->toBe([1])
        ->and(array_keys($tags, 'get_global:*', true))->toBe([2]);
});

it('does not mistake a listed value that merely equals a tag for the tag (#48)', function (): void {
    // `true` equals every non-empty string under a loose comparison
    expect(allowedContentTagsAfterBoot([true]))->toContain('get_global');
});
