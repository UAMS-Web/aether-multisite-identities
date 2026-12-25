<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Contracts\Globals\GlobalSet as GlobalSetContract;
use Statamic\Facades\GlobalSet;
use Statamic\Globals\Variables;
use UAMSWeb\Aether\MultisiteIdentities\Support\Footer\FooterLogoResolver;

uses(MockeryPHPUnitIntegration::class);

covers(FooterLogoResolver::class);

/**
 * Footer logo owner resolution over a mocked origin chain, ported from the host's
 * FooterLogoResolverTest and FooterLogoResolverMutationTest (#9), with a case for the
 * configured set and field. The real multisite hierarchy is exercised host-side by
 * tests/Feature/FooterLogoResolverContentTest.php.
 *
 * @command  vendor/bin/pest tests/Integration/FooterLogoResolverTest.php
 */

/**
 * Build a mocked identity-set localization.
 *
 * @param  string  $handle  The site handle (locale)
 * @param  bool  $ownsLogo  Whether the site sets its own footer logo
 * @param  Variables|null  $origin  The parent localization, or null at the root
 * @param  string  $field  The footer logo field's handle
 */
function fakeFooterVars(string $handle, bool $ownsLogo, ?Variables $origin, string $field = 'global_footer_logo'): Variables
{
    /** @var Variables&MockInterface $vars */
    $vars = Mockery::mock(Variables::class);
    $vars->shouldReceive('locale')->andReturn($handle);
    $vars->shouldReceive('data')->andReturn(collect(
        $ownsLogo ? [$field => ['horizontal' => ['white' => 'logos::brand.svg']]] : []
    ));
    $vars->shouldReceive('origin')->andReturn($origin);

    return $vars;
}

/**
 * Swap `GlobalSet::find()` for a set returning the given current-site localization.
 */
function fakeFooterGlobalSet(?Variables $currentSiteVars, string $setHandle = 'uams_multisite_settings'): void
{
    /** @var GlobalSetContract&MockInterface $set */
    $set = Mockery::mock(GlobalSetContract::class);
    $set->shouldReceive('in')->andReturn($currentSiteVars);
    GlobalSet::shouldReceive('find')->with($setHandle)->andReturn($set);
}

it('returns the current site when it sets its own logo', function (): void {
    fakeFooterGlobalSet(fakeFooterVars('health', true, fakeFooterVars('default', true, null)));

    expect(new FooterLogoResolver()->resolveOwnerHandle('health'))->toBe('health');
});

it('returns the closest ancestor that sets its own logo', function (): void {
    // child (no) -> parent (no) -> grandparent (yes)
    $grandparent = fakeFooterVars('medicine', true, null);
    $parent = fakeFooterVars('medicine_subsite', false, $grandparent);
    $child = fakeFooterVars('medicine_otolaryngology', false, $parent);
    fakeFooterGlobalSet($child);

    expect(new FooterLogoResolver()->resolveOwnerHandle('medicine_otolaryngology'))->toBe('medicine');
});

it('prefers the nearer ancestor when several own logos', function (): void {
    // child (no) -> parent (yes) -> grandparent (yes): the nearer parent wins
    $grandparent = fakeFooterVars('default', true, null);
    $parent = fakeFooterVars('health', true, $grandparent);
    $child = fakeFooterVars('health_neonatal', false, $parent);
    fakeFooterGlobalSet($child);

    expect(new FooterLogoResolver()->resolveOwnerHandle('health_neonatal'))->toBe('health');
});

it('falls back to the top-most ancestor when no site owns a logo', function (): void {
    $grandparent = fakeFooterVars('default', false, null);
    $parent = fakeFooterVars('health', false, $grandparent);
    $child = fakeFooterVars('health_neonatal', false, $parent);
    fakeFooterGlobalSet($child);

    expect(new FooterLogoResolver()->resolveOwnerHandle('health_neonatal'))->toBe('default');
});

it('treats a present-but-empty logo value as not owned', function (): void {
    /** @var Variables&MockInterface $vars */
    $vars = Mockery::mock(Variables::class);
    $vars->shouldReceive('locale')->andReturn('health');
    // The key exists but holds an empty array (a cleared asset group)
    $vars->shouldReceive('data')->andReturn(collect(['global_footer_logo' => []]));
    $vars->shouldReceive('origin')->andReturn(fakeFooterVars('default', true, null));
    fakeFooterGlobalSet($vars);

    expect(new FooterLogoResolver()->resolveOwnerHandle('health'))->toBe('default');
});

it('returns the current site when the global set is missing', function (): void {
    GlobalSet::shouldReceive('find')->with('uams_multisite_settings')->andReturnNull();

    expect(new FooterLogoResolver()->resolveOwnerHandle('orphan_site'))->toBe('orphan_site');
});

it('returns the current site when it has no localization', function (): void {
    fakeFooterGlobalSet(null);

    expect(new FooterLogoResolver()->resolveOwnerHandle('no_localization'))->toBe('no_localization');
});

it('treats non-collection own-data as not owned', function (): void {
    // A contract violation from data() reads as "no own logo" rather than erroring,
    // so resolution continues up the chain
    /** @var Variables&MockInterface $current */
    $current = Mockery::mock(Variables::class);
    $current->shouldReceive('locale')->andReturn('health_neonatal');
    $current->shouldReceive('data')->andReturn(['global_footer_logo' => 'x']);
    $current->shouldReceive('origin')->andReturn(fakeFooterVars('health', true, null));
    fakeFooterGlobalSet($current);

    expect(new FooterLogoResolver()->resolveOwnerHandle('health_neonatal'))->toBe('health');
});

it('yields an empty handle for a logo owner with a non-string locale', function (): void {
    /** @var Variables&MockInterface $owner */
    $owner = Mockery::mock(Variables::class);
    $owner->shouldReceive('locale')->andReturn(null);
    $owner->shouldReceive('data')->andReturn(collect(['global_footer_logo' => ['horizontal' => ['white' => 'logos::x.svg']]]));
    $owner->shouldReceive('origin')->andReturn(null);
    fakeFooterGlobalSet($owner);

    expect(new FooterLogoResolver()->resolveOwnerHandle('whatever'))->toBe('');
});

it('reads the set and footer logo field the config names', function (): void {
    config()->set('aether-multisite-identities.global_set_handle', 'site_identity');
    config()->set('aether-multisite-identities.footer_logo_field', 'colophon');

    // The parent owns a logo under the default field name only, so it must not count
    $grandparent = fakeFooterVars('default', true, null, 'colophon');
    $parent = fakeFooterVars('health', true, $grandparent);
    $child = fakeFooterVars('health_neonatal', false, $parent, 'colophon');
    fakeFooterGlobalSet($child, 'site_identity');

    expect(new FooterLogoResolver()->resolveOwnerHandle('health_neonatal'))->toBe('default');
});
