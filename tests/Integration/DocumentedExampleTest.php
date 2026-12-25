<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Contracts\Globals\GlobalSet as GlobalSetContract;
use Statamic\Facades\Antlers;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\Variables;
use UAMSWeb\Aether\MultisiteIdentities\Tags\GlobalOrigin;

uses(MockeryPHPUnitIntegration::class);

/**
 * The worked example on the wiki's Origin inheritance page (#13): four sites, one of each
 * `subject`, and the output each documented Antlers example renders for them. A change here
 * is a change to that page, and the page's examples are copied from these templates.
 *
 * Sites, with the identity set's origin of each and whether it stores its own footer logo:
 *
 *   default                 UAMS                  root          owns a footer logo
 *   health                  UAMS Health           major_entity  owns a footer logo  origin default
 *   health_neonatal         Neonatal Care         sub_entity    no footer logo      origin health
 *   health_neonatal_events  Neonatal Care Events  non_entity    no footer logo      origin health_neonatal
 *
 * @command  vendor/bin/pest tests/Integration/DocumentedExampleTest.php
 */

/**
 * The example's sites: handle, name, subject, origin handle, and whether it owns a footer logo.
 *
 * @return array<string, array{name: string, subject: string, origin: ?string, logo: bool}>
 */
function documentedExampleSites(): array
{
    return [
        'default' => ['name' => 'UAMS', 'subject' => 'root', 'origin' => null, 'logo' => true],
        'health' => ['name' => 'UAMS Health', 'subject' => 'major_entity', 'origin' => 'default', 'logo' => true],
        'health_neonatal' => ['name' => 'Neonatal Care', 'subject' => 'sub_entity', 'origin' => 'health', 'logo' => false],
        'health_neonatal_events' => ['name' => 'Neonatal Care Events', 'subject' => 'non_entity', 'origin' => 'health_neonatal', 'logo' => false],
    ];
}

/**
 * Configure the example's sites and its identity global set, with `$current` as the current site.
 */
function documentedExampleFixture(string $current): void
{
    $sites = documentedExampleSites();

    // One configured site per row, under its own absolute URL
    Site::setSites(collect($sites)->map(fn (array $site, string $handle): array => [
        'name' => $site['name'],
        'url' => 'https://www.example.test'.($handle === 'default' ? '' : '/'.str_replace('_', '-', $handle)),
        'locale' => 'en_US',
    ])->all());
    Site::setCurrent($current);

    // Each site's localization of the identity set, built root first so each origin exists
    /** @var array<string, Variables> $localizations */
    $localizations = [];
    foreach ($sites as $handle => $site) {
        $origin = $site['origin'] === null ? null : $localizations[$site['origin']];

        // The site's own values: a subject, and a footer logo where it sets one
        $own = ['subject' => $site['subject']];
        if ($site['logo']) {
            $own['global_footer_logo'] = ['horizontal' => ['white' => "logos::{$handle}.svg"]];
        }

        /** @var Variables&MockInterface $vars */
        $vars = Mockery::mock(Variables::class);
        $vars->shouldReceive('locale')->andReturn($handle);
        $vars->shouldReceive('data')->andReturn(collect($own));
        $vars->shouldReceive('origin')->andReturn($origin);
        // A value the site leaves unset is read from its origin, as a localization does
        $vars->shouldReceive('get')->andReturnUsing(
            fn (string $key): mixed => $own[$key] ?? $origin?->get($key)
        );
        $localizations[$handle] = $vars;
    }

    /** @var GlobalSetContract&MockInterface $set */
    $set = Mockery::mock(GlobalSetContract::class);
    $set->shouldReceive('in')->andReturnUsing(fn (string $handle): ?Variables => $localizations[$handle] ?? null);
    $set->shouldReceive('inCurrentSite')->andReturn($localizations[$current]);
    $set->shouldReceive('blueprint')->andReturnNull();
    GlobalSet::shouldReceive('find')->with('uams_multisite_settings')->andReturn($set);
    GlobalSet::shouldReceive('findByHandle')->with('uams_multisite_settings')->andReturn($set);
}

/**
 * Render a template the way a site's own template is rendered.
 */
function documentedExampleRender(string $template): string
{
    return trim((string) Antlers::parse($template, [], true));
}

it('resolves each site\'s footer logo owner as the inheritance page shows', function (string $current, string $owner): void {
    documentedExampleFixture($current);

    expect(documentedExampleRender('{{ footer_logo }}{{ handle }}{{ /footer_logo }}'))->toBe($owner);
})->with([
    'a root site that sets its own logo' => ['default', 'default'],
    'a major entity that sets its own logo' => ['health', 'health'],
    'a sub-entity without one' => ['health_neonatal', 'health'],
    'a non-entity without one' => ['health_neonatal_events', 'health'],
]);

it('renders the footer link and its accessible name from the owner', function (): void {
    documentedExampleFixture('health_neonatal_events');

    $template = '{{ $footer_logo = {footer_logo} }}<a href="{{ $footer_logo:link }}">{{ $footer_logo:text }}</a>';

    expect(documentedExampleRender($template))->toBe('<a href="https://www.example.test/health">UAMS Health</a>');
});

it('reads a site\'s subject with get_global, for the current site or a named one', function (string $template, string $expected): void {
    documentedExampleFixture('health_neonatal_events');

    expect(documentedExampleRender($template))->toBe($expected);
})->with([
    'the current site' => ['{{ get_global handle="uams_multisite_settings" var="subject" }}', 'non_entity'],
    'a named site' => ['{{ get_global handle="uams_multisite_settings" var="subject" site="health" }}', 'major_entity'],
]);

it('names the immediate origin with global_origin', function (): void {
    documentedExampleFixture('health_neonatal_events');

    expect(documentedExampleRender('{{ global_origin handle="uams_multisite_settings" }}'))->toBe('health_neonatal');
});

it('lists the ancestors from the root in with recursive global_origin', function (): void {
    documentedExampleFixture('health_neonatal_events');

    $template = '{{ global_origin handle="uams_multisite_settings" recursive="true" }}{{ title }} ({{ subject }}); {{ /global_origin }}';

    expect(documentedExampleRender($template))->toBe('UAMS (root); UAMS Health (major_entity); Neonatal Care (sub_entity);');
});

it('returns no ancestors for a root site with recursive global_origin', function (): void {
    documentedExampleFixture('default');

    // The tag's value rather than a rendered pair: what an empty pair renders differs between
    // the Statamic releases the constraint allows
    $tag = new GlobalOrigin;
    $tag->setContext([]);
    $tag->setParameters(['handle' => 'uams_multisite_settings', 'recursive' => true]);

    expect($tag->index())->toBe([]);
});
