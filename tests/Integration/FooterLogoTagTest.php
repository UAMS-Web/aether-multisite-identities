<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Facades\Antlers;
use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteObject;
use UAMSWeb\Aether\MultisiteIdentities\Support\Footer\FooterLogoResolver;
use UAMSWeb\Aether\MultisiteIdentities\Tags\FooterLogo;

uses(MockeryPHPUnitIntegration::class);

covers(FooterLogo::class);

/**
 * The `{{ footer_logo }}` tag: the footer logo owner's handle, link and name. Ported from
 * the host's FooterLogoTest and FooterLogoMutationTest (#9); the resolution itself is
 * FooterLogoResolverTest's.
 *
 * @command  vendor/bin/pest tests/Integration/FooterLogoTagTest.php
 */

/**
 * Bind a resolver that maps the given current handle to the given owner handle.
 */
function footerLogoResolverReturning(string $current, string $owner): void
{
    /** @var FooterLogoResolver&MockInterface $resolver */
    $resolver = Mockery::mock(FooterLogoResolver::class);
    $resolver->shouldReceive('resolveOwnerHandle')->once()->with($current)->andReturn($owner);
    app()->instance(FooterLogoResolver::class, $resolver);
}

/**
 * A site double whose accessors return the given values.
 *
 * @param  array<string, mixed>  $accessors  method => return value
 */
function footerLogoSite(array $accessors): SiteObject
{
    /** @var SiteObject&MockInterface $site */
    $site = Mockery::mock(SiteObject::class);
    foreach ($accessors as $method => $value) {
        $site->shouldReceive($method)->once()->andReturn($value);
    }

    return $site;
}

it('exposes the resolved owner site handle, link, and text', function (): void {
    Site::shouldReceive('current')->once()->andReturn(footerLogoSite(['handle' => 'child']));
    Site::shouldReceive('get')->once()->with('owner')->andReturn(footerLogoSite(['absoluteUrl' => 'https://example.test/', 'name' => 'Owner Site']));
    footerLogoResolverReturning('child', 'owner');

    expect(new FooterLogo()->index())->toBe([
        'handle' => 'owner',
        'link' => 'https://example.test/',
        'text' => 'Owner Site',
    ]);
});

it('falls back to the current site when the owner handle is missing', function (): void {
    Site::shouldReceive('current')->once()->andReturn(footerLogoSite(['handle' => 'child', 'absoluteUrl' => 'https://child.test/', 'name' => 'Child']));
    Site::shouldReceive('get')->once()->with('gone')->andReturn(null);
    footerLogoResolverReturning('child', 'gone');

    expect(new FooterLogo()->index())->toBe([
        'handle' => 'child',
        'link' => 'https://child.test/',
        'text' => 'Child',
    ]);
});

it('stringifies scalar site accessors and blanks non-scalars', function (): void {
    Site::shouldReceive('current')->once()->andReturn(footerLogoSite(['handle' => 42]));
    Site::shouldReceive('get')->once()->with('')->andReturn(footerLogoSite(['absoluteUrl' => ['not', 'a', 'string'], 'name' => null]));
    footerLogoResolverReturning('42', '');

    expect(new FooterLogo()->index())->toBe([
        'handle' => '',
        'link' => '',
        'text' => '',
    ]);
});

it('renders the owner link and text the way the footer contact partial reads them', function (): void {
    /** @var SiteObject $current */
    $current = Site::current();
    /** @var string $handle */
    $handle = $current->handle();
    /** @var string $link */
    $link = $current->absoluteUrl();
    /** @var string $name */
    $name = $current->name();
    footerLogoResolverReturning($handle, $handle);

    // The partial's own assignments: the tag's result, then its link and text
    $template = '{{ $footer_logo = {footer_logo} }}{{ $footer_logo:handle }}|{{ $footer_logo:link }}|{{ $footer_logo:text }}';

    expect((string) Antlers::parse($template, [], true))
        ->toBe($handle.'|'.$link.'|'.$name);
});

it('falls back to the current site when the resolved handle is not a configured site', function (): void {
    /** @var SiteObject $current */
    $current = Site::current();
    /** @var string $handle */
    $handle = $current->handle();
    footerLogoResolverReturning($handle, 'definitely_not_a_site_xyz');

    expect((string) Antlers::parse('{{ footer_logo }}{{ handle }}{{ /footer_logo }}', [], true))->toBe($handle);
});
