<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Assets\Asset;
use Statamic\Contracts\Assets\Asset as AssetContract;
use Statamic\Contracts\Globals\GlobalSet as GlobalSetContract;
use Statamic\Contracts\Globals\Variables as GlobalVariablesContract;
use Statamic\Facades\Antlers;
use Statamic\Facades\Asset as AssetFacade;
use Statamic\Facades\GlobalSet;
use UAMSWeb\Aether\MultisiteIdentities\Tags\GetSchemaLogoUrls;

uses(MockeryPHPUnitIntegration::class);

covers(GetSchemaLogoUrls::class);

/**
 * The `{{ get_schema_logo_urls }}` tag: the JSON logo URL list a schema object's `logo` reads.
 * Ported from the host's tests/Feature/Tags/GetSchemaLogoUrlsTagTest.php (#11), with cases for
 * the configured set, container and logo fields and for resolving the tag by its handle. Three
 * equivalent mutants are annotated in the class: index()'s and pathToUrl()'s checks for an empty
 * URL, which back each other up, and the early return for a subject that is not a string, which
 * matches no branch below it.
 *
 * @command  vendor/bin/pest tests/Integration/GetSchemaLogoUrlsTagTest.php
 */

/**
 * Bind the identity global so its current-site variables read from `$values`.
 *
 * @param  array<string, mixed>  $values
 * @param  list<string>  $fields  The variable keys the tag may read
 */
function schemaLogoGlobal(array $values, string $setHandle = 'uams_multisite_settings', array $fields = ['subject', 'global_header_logo', 'global_footer_logo']): void
{
    /** @var GlobalVariablesContract&MockInterface $vars */
    $vars = Mockery::mock(GlobalVariablesContract::class);
    foreach ($fields as $key) {
        $vars->shouldReceive('get')->with($key)->andReturn($values[$key] ?? null);
    }

    /** @var GlobalSetContract&MockInterface $set */
    $set = Mockery::mock(GlobalSetContract::class);
    $set->shouldReceive('inCurrentSite')->andReturn($vars);
    GlobalSet::shouldReceive('findByHandle')->with($setHandle)->andReturn($set);
}

/**
 * Bind Asset::find() so each `<container>::<path>` id resolves to the given asset.
 *
 * @param  array<string, mixed>  $assets  path => asset (or null)
 */
function schemaLogoAssets(array $assets, string $container = 'logos'): void
{
    AssetFacade::shouldReceive('find')->andReturnUsing(
        fn (string $id): mixed => str_starts_with($id, $container.'::') ? ($assets[substr($id, \strlen($container.'::'))] ?? null) : null
    );
}

/**
 * A concrete Asset double with the given absolute and relative URLs.
 */
function schemaLogoAsset(mixed $absoluteUrl, string $url = '/relative.svg'): Asset
{
    /** @var Asset&MockInterface $asset */
    $asset = Mockery::mock(Asset::class);
    $asset->shouldReceive('absoluteUrl')->andReturn($absoluteUrl);
    $asset->shouldReceive('url')->andReturn($url);

    return $asset;
}

/**
 * Run the tag with the given parameters.
 *
 * @param  array<mixed>  $parameters
 */
function schemaLogoUrls(array $parameters = []): string
{
    $tag = new GetSchemaLogoUrls;
    $tag->setContext([]);
    $tag->setParameters($parameters);

    return $tag->index();
}

it('returns an empty json array when the global is missing', function (): void {
    GlobalSet::shouldReceive('findByHandle')->once()->with('uams_multisite_settings')->andReturn(null);

    expect(schemaLogoUrls())->toBe('[]');
});

it('returns empty json when the subject is not a string', function (): void {
    /** @var GlobalVariablesContract&MockInterface $vars */
    $vars = Mockery::mock(GlobalVariablesContract::class);
    $vars->shouldReceive('get')->with('subject')->andReturn(null);

    /** @var GlobalSetContract&MockInterface $set */
    $set = Mockery::mock(GlobalSetContract::class);
    $set->shouldReceive('inCurrentSite')->once()->andReturn($vars);
    GlobalSet::shouldReceive('findByHandle')->once()->andReturn($set);

    expect(schemaLogoUrls())->toBe('[]');
});

it('reads the named site, and the current site for an empty or non-string one', function (): void {
    /** @var GlobalVariablesContract&MockInterface $vars */
    $vars = Mockery::mock(GlobalVariablesContract::class);
    $vars->shouldReceive('get')->andReturnNull();

    /** @var GlobalSetContract&MockInterface $set */
    $set = Mockery::mock(GlobalSetContract::class);
    $set->shouldReceive('in')->once()->with('health')->andReturn($vars);
    $set->shouldReceive('inCurrentSite')->twice()->andReturn($vars);
    GlobalSet::shouldReceive('findByHandle')->andReturn($set);

    expect(schemaLogoUrls(['site' => 'health']))->toBe('[]')
        ->and(schemaLogoUrls(['site' => '']))->toBe('[]')
        ->and(schemaLogoUrls(['site' => 5]))->toBe('[]');
});

it('reads the logos of the named site, not the current one', function (): void {
    /** @var GlobalVariablesContract&MockInterface $vars */
    $vars = Mockery::mock(GlobalVariablesContract::class);
    $vars->shouldReceive('get')->with('subject')->andReturn('sub_entity');
    $vars->shouldReceive('get')->with('global_footer_logo')->andReturn(['color' => 'health.svg']);

    /** @var GlobalSetContract&MockInterface $set */
    $set = Mockery::mock(GlobalSetContract::class);
    $set->shouldReceive('in')->with('health')->andReturn($vars);
    $set->shouldNotReceive('inCurrentSite');
    GlobalSet::shouldReceive('findByHandle')->andReturn($set);
    schemaLogoAssets(['health.svg' => schemaLogoAsset('https://cdn.test/health.svg')]);

    expect(schemaLogoUrls(['site' => 'health']))->toBe('["https://cdn.test/health.svg"]');
});

it('returns an empty json array when the site has no variables', function (): void {
    /** @var GlobalSetContract&MockInterface $set */
    $set = Mockery::mock(GlobalSetContract::class);
    $set->shouldReceive('in')->with('nowhere')->andReturnNull();
    GlobalSet::shouldReceive('findByHandle')->andReturn($set);

    expect(schemaLogoUrls(['site' => 'nowhere']))->toBe('[]');
});

it('collects header and footer logos for the root subject, flattening nested groups', function (): void {
    schemaLogoGlobal([
        'subject' => 'root',
        'global_header_logo' => ['horizontal' => ['color' => 'header.svg', 'white' => ''], 'stacked' => 5],
        'global_footer_logo' => ['horizontal' => ['color' => 'footer.svg']],
    ]);
    schemaLogoAssets([
        'header.svg' => schemaLogoAsset('https://cdn.test/header.svg'),
        'footer.svg' => schemaLogoAsset('https://cdn.test/footer.svg'),
    ]);

    expect(schemaLogoUrls())->toBe('["https://cdn.test/header.svg","https://cdn.test/footer.svg"]');
});

it('skips a root logo group that is not an array', function (string $missing, string $kept): void {
    schemaLogoGlobal([
        'subject' => 'root',
        'global_'.$missing.'_logo' => 'not-a-group',
        'global_'.$kept.'_logo' => ['color' => $kept.'.svg'],
    ]);
    schemaLogoAssets([$kept.'.svg' => schemaLogoAsset('https://cdn.test/'.$kept.'.svg')]);

    expect(schemaLogoUrls())->toBe('["https://cdn.test/'.$kept.'.svg"]');
})->with([
    'header missing' => ['header', 'footer'],
    'footer missing' => ['footer', 'header'],
]);

it('collects only the footer logo for an entity subject', function (string $subject): void {
    schemaLogoGlobal([
        'subject' => $subject,
        'global_header_logo' => ['color' => 'header.svg'],
        'global_footer_logo' => ['color' => 'footer.svg'],
    ]);
    schemaLogoAssets([
        'header.svg' => schemaLogoAsset('https://cdn.test/header.svg'),
        'footer.svg' => schemaLogoAsset('https://cdn.test/footer.svg'),
    ]);

    expect(schemaLogoUrls())->toBe('["https://cdn.test/footer.svg"]');
})->with(['major_entity', 'sub_entity']);

it('collects nothing for an entity subject whose footer logo is not a group', function (): void {
    schemaLogoGlobal(['subject' => 'sub_entity', 'global_footer_logo' => 'footer.svg']);
    AssetFacade::shouldReceive('find')->never();

    expect(schemaLogoUrls())->toBe('[]');
});

it('collects nothing for any other subject', function (): void {
    schemaLogoGlobal([
        'subject' => 'department',
        'global_header_logo' => ['color' => 'header.svg'],
        'global_footer_logo' => ['color' => 'footer.svg'],
    ]);
    AssetFacade::shouldReceive('find')->never();

    expect(schemaLogoUrls())->toBe('[]');
});

it('looks each path up in the logos container and drops paths with no asset', function (): void {
    schemaLogoGlobal(['subject' => 'root', 'global_header_logo' => ['a' => 'gone.svg', 'b' => 'here.svg']]);
    AssetFacade::shouldReceive('find')->with('logos::gone.svg')->once()->andReturnNull();
    AssetFacade::shouldReceive('find')->with('logos::here.svg')->once()->andReturn(schemaLogoAsset('https://cdn.test/here.svg'));

    expect(schemaLogoUrls())->toBe('["https://cdn.test/here.svg"]');
});

it('never looks up an empty path, at any depth of a logo group', function (): void {
    schemaLogoGlobal([
        'subject' => 'root',
        'global_header_logo' => ['a' => '', 'nested' => ['b' => '', 'c' => 'here.svg']],
    ]);
    AssetFacade::shouldReceive('find')->with('logos::')->never();
    AssetFacade::shouldReceive('find')->with('logos::here.svg')->once()->andReturn(schemaLogoAsset('https://cdn.test/here.svg'));

    expect(schemaLogoUrls())->toBe('["https://cdn.test/here.svg"]');
});

it('falls back to the relative url when there is no absolute one', function (mixed $asset): void {
    schemaLogoGlobal(['subject' => 'root', 'global_header_logo' => ['a' => 'logo.svg']]);
    schemaLogoAssets(['logo.svg' => $asset]);

    expect(schemaLogoUrls())->toBe('["/relative.svg"]');
})->with([
    'empty absolute url' => [fn (): Asset => schemaLogoAsset('')],
    'non-string absolute url' => [fn (): Asset => schemaLogoAsset(null)],
    'asset contract, not the concrete class' => [function (): AssetContract {
        /** @var AssetContract&MockInterface $asset */
        $asset = Mockery::mock(AssetContract::class);
        $asset->shouldReceive('url')->andReturn('/relative.svg');

        return $asset;
    }],
]);

it('drops an asset whose urls are both empty', function (): void {
    schemaLogoGlobal(['subject' => 'root', 'global_header_logo' => ['a' => 'blank.svg', 'b' => 'ok.svg']]);
    schemaLogoAssets([
        'blank.svg' => schemaLogoAsset('', ''),
        'ok.svg' => schemaLogoAsset('https://cdn.test/ok.svg'),
    ]);

    expect(schemaLogoUrls())->toBe('["https://cdn.test/ok.svg"]');
});

it('removes duplicate urls and keeps the output a json list', function (): void {
    // The duplicate sits between two distinct URLs, so dropping it leaves a gap in
    // the keys that would encode as a JSON object without the reindex.
    schemaLogoGlobal([
        'subject' => 'root',
        'global_header_logo' => ['a' => 'one.svg', 'b' => 'one-again.svg'],
        'global_footer_logo' => ['a' => 'two.svg'],
    ]);
    schemaLogoAssets([
        'one.svg' => schemaLogoAsset('https://cdn.test/one.svg'),
        'one-again.svg' => schemaLogoAsset('https://cdn.test/one.svg'),
        'two.svg' => schemaLogoAsset('https://cdn.test/two.svg'),
    ]);

    expect(schemaLogoUrls())->toBe('["https://cdn.test/one.svg","https://cdn.test/two.svg"]');
});

it('keeps non-ASCII characters unescaped in the json', function (): void {
    schemaLogoGlobal(['subject' => 'root', 'global_header_logo' => ['a' => 'logo.svg']]);
    schemaLogoAssets(['logo.svg' => schemaLogoAsset('https://cdn.test/é.svg')]);

    expect(schemaLogoUrls())->toBe('["https://cdn.test/é.svg"]');
});

it('returns an empty json array when the urls cannot be encoded', function (): void {
    schemaLogoGlobal(['subject' => 'root', 'global_header_logo' => ['a' => 'logo.svg']]);
    schemaLogoAssets(['logo.svg' => schemaLogoAsset("https://cdn.test/\xB1.svg")]);

    expect(schemaLogoUrls())->toBe('[]');
});

it('reads the set, container and logo fields the config names', function (): void {
    config()->set('aether-multisite-identities.global_set_handle', 'site_identity');
    config()->set('aether-multisite-identities.logo_container', 'brand');
    config()->set('aether-multisite-identities.header_logo_field', 'masthead');
    config()->set('aether-multisite-identities.footer_logo_field', 'colophon');

    schemaLogoGlobal(
        ['subject' => 'root', 'masthead' => ['a' => 'top.svg'], 'colophon' => ['a' => 'bottom.svg']],
        'site_identity',
        ['subject', 'masthead', 'colophon'],
    );
    schemaLogoAssets([
        'top.svg' => schemaLogoAsset('https://cdn.test/top.svg'),
        'bottom.svg' => schemaLogoAsset('https://cdn.test/bottom.svg'),
    ], 'brand');

    expect(schemaLogoUrls())->toBe('["https://cdn.test/top.svg","https://cdn.test/bottom.svg"]');
});

it('resolves the tag by its get_schema_logo_urls handle', function (): void {
    schemaLogoGlobal(['subject' => 'sub_entity', 'global_footer_logo' => ['a' => 'footer.svg']]);
    schemaLogoAssets(['footer.svg' => schemaLogoAsset('https://cdn.test/footer.svg')]);

    expect(trim((string) Antlers::parse('{{ get_schema_logo_urls }}', [], true)))->toBe('["https://cdn.test/footer.svg"]');
});
