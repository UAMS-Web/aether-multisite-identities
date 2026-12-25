<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Auth\File\User as FileUser;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Site;
use Statamic\Facades\User;
use Statamic\Fields\Field;
use UAMSWeb\Aether\MultisiteIdentities\Fieldtypes\ChildSites;
use UAMSWeb\Aether\MultisiteIdentities\Support\ChildSitesResolver;

use function Pest\Laravel\actingAs;

uses(MockeryPHPUnitIntegration::class);

/**
 * Wrap raw site-option rows as the loosely-typed option collection the fieldtype's
 * `filterToChildSites()` accepts (an invariant `Collection<int, mixed>`).
 *
 * @param  array<int, mixed>  $items
 * @return Collection<int, mixed>
 */
function childSiteOptionItems(array $items): Collection
{
    return collect($items);
}

/**
 * Configure three sites, named so that name order differs from handle order.
 */
function childSitesConfigureSites(): void
{
    Site::setSites([
        'default' => ['name' => 'UAMS', 'url' => '/', 'locale' => 'en_US'],
        'health' => ['name' => 'Health', 'url' => '/health/', 'locale' => 'en_US'],
        'health_coronavirus' => ['name' => 'Coronavirus', 'url' => '/health/coronavirus/', 'locale' => 'en_US'],
    ]);
}

/**
 * Run the fieldtype's index request as a super user, who can view every site,
 * with the given query, as the Control Panel's relationship selector sends it.
 *
 * @param  array<array-key, mixed>  $query
 * @return Collection<int, mixed>
 */
function childSitesIndexItems(array $query): Collection
{
    $user = User::make();
    expect($user)->toBeInstanceOf(FileUser::class);

    /** @var FileUser $user */
    $user->email('child-sites-index@example.com');
    $user->makeSuper();
    actingAs($user);

    /** @var Collection<int, mixed> $items */
    $items = (new ChildSites)->getIndexItems(new Request($query));

    return $items;
}

/**
 * Coverage for the `child_sites` fieldtype (UAMS-Web/uams-statamic-archive#219): it narrows the site picker to
 * the edited site's direct children, the site the index request names (#26). The children come from
 * ChildSitesResolver (tested separately); this checks the filter that restricts
 * the option list, mostly without the CP's authenticated relationship-index request.
 * Ported with the class from the host's tests/Feature/Fieldtypes/ChildSitesFieldtypeTest.php (#7).
 *
 * @command  vendor/bin/pest tests/Integration/ChildSitesFieldtypeTest.php
 */
it('keeps only the option items whose handle is a direct child site', function (): void {
    $resolver = Mockery::mock(ChildSitesResolver::class);
    $resolver->shouldReceive('forSite')->andReturn(collect(['health_ar_impact', 'health_coronavirus']));
    app()->instance(ChildSitesResolver::class, $resolver);

    $filtered = (new ChildSites)->filterToChildSites(childSiteOptionItems([
        ['id' => 'health_ar_impact', 'title' => 'AR-IMPACT'],
        ['id' => 'default', 'title' => 'UAMS'],
        ['id' => 'health_coronavirus', 'title' => 'Coronavirus'],
    ]), 'health');

    expect($filtered->pluck('id')->all())->toBe(['health_ar_impact', 'health_coronavirus']);
});

it('drops malformed option items', function (): void {
    $resolver = Mockery::mock(ChildSitesResolver::class);
    $resolver->shouldReceive('forSite')->andReturn(collect(['health']));
    app()->instance(ChildSitesResolver::class, $resolver);

    $filtered = (new ChildSites)->filterToChildSites(childSiteOptionItems([
        ['id' => 'health', 'title' => 'Health'],
        'not-an-array',
        ['title' => 'no id key'],
        ['id' => 123, 'title' => 'non-string id'],
    ]), 'health');

    expect($filtered->pluck('id')->all())->toBe(['health']);
});

it('returns nothing when the editing site has no children', function (): void {
    $resolver = Mockery::mock(ChildSitesResolver::class);
    $resolver->shouldReceive('forSite')->andReturn(collect());
    app()->instance(ChildSitesResolver::class, $resolver);

    $filtered = (new ChildSites)->filterToChildSites(childSiteOptionItems([
        ['id' => 'health', 'title' => 'Health'],
    ]), 'health');

    expect($filtered->all())->toBe([]);
});

it('serves the child_sites handle from the add-on, for a blueprint that names it', function (): void {
    // A blueprint with a field of the handle the host's blueprints use
    /** @var Statamic\Fields\Blueprint $blueprint */
    $blueprint = Blueprint::make('child_site_link');
    $blueprint->setContents(['fields' => [
        ['handle' => 'child_site', 'field' => ['type' => 'child_sites', 'max_items' => 1]],
    ]]);
    /** @var Field|null $field */
    $field = $blueprint->field('child_site');

    // Expect the field to load as this add-on's fieldtype
    expect($field)->toBeInstanceOf(Field::class)
        ->and($field?->type())->toBe('child_sites')
        ->and($field?->fieldtype())->toBeInstanceOf(ChildSites::class);
});

it('saves the selected site handles unchanged', function (array $config, array $selected, mixed $saved): void {
    // Process a selection as the Control Panel submits it, through a field of the type
    $fieldtype = new Field('child_site', ['type' => 'child_sites', ...$config])->fieldtype();
    expect($fieldtype)->toBeInstanceOf(ChildSites::class);

    /** @var ChildSites $fieldtype */
    $processed = $fieldtype->process($selected);

    // Expect the handles as selected
    expect($processed)->toBe($saved);
})->with([
    'one item, as aether-pages configures it' => [['max_items' => 1, 'mode' => 'select'], ['health'], 'health'],
    'several items' => [[], ['health', 'health_coronavirus'], ['health', 'health_coronavirus']],
]);

it("asks the resolver for the children of the request's site, not the selected Control Panel site", function (): void {
    // The Control Panel selector shows `default` while the `health` localization is edited
    childSitesConfigureSites();
    Site::setSelected('default');

    $resolver = Mockery::mock(ChildSitesResolver::class);
    $resolver->shouldReceive('forSite')->once()->with('health')->andReturn(collect(['health_coronavirus']));
    app()->instance(ChildSitesResolver::class, $resolver);

    $items = childSitesIndexItems(['site' => 'health']);

    // Expect the edited site's child, and not `default`'s child `health`
    expect($items->pluck('id')->all())->toBe(['health_coronavirus']);
});

it("narrows the index items to the edited site's children", function (): void {
    childSitesConfigureSites();

    $resolver = Mockery::mock(ChildSitesResolver::class);
    $resolver->shouldReceive('forSite')->once()->with('default')->andReturn(collect(['health', 'health_coronavirus']));
    app()->instance(ChildSitesResolver::class, $resolver);

    $items = childSitesIndexItems(['site' => 'default']);

    // The parent sorts by site name, and the filter keeps that order rather than the resolver's
    expect($items->pluck('id')->all())->toBe(['health_coronavirus', 'health']);
});

it('offers nothing when the request names no configured site', function (array $query): void {
    // The selected Control Panel site has children, and the picker still must not fall back to it
    childSitesConfigureSites();
    Site::setSelected('default');

    $resolver = Mockery::mock(ChildSitesResolver::class);
    $resolver->shouldNotReceive('forSite');

    app()->instance(ChildSitesResolver::class, $resolver);

    expect(childSitesIndexItems($query)->all())->toBe([]);
})->with([
    'no site parameter' => [[]],
    'an empty site' => [['site' => '']],
    'a site that is not configured' => [['site' => 'health_neonatal']],
    'a site that is not a string' => [['site' => ['health']]],
]);

it('offers nothing when the edited site cannot be determined', function (): void {
    $resolver = Mockery::mock(ChildSitesResolver::class);
    $resolver->shouldNotReceive('forSite');

    app()->instance(ChildSitesResolver::class, $resolver);

    expect((new ChildSites)->filterToChildSites(childSiteOptionItems([['id' => 'health']]), null)->all())->toBe([]);
});
