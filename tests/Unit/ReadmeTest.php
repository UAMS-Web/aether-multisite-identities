<?php

declare(strict_types=1);

use Illuminate\Console\Attributes\Signature;
use Statamic\Tags\Tags;

/**
 * The README's stated requirements and license must follow `composer.json`,
 * which is what a Packagist or Marketplace visitor and Composer itself read.
 *
 * The add-on's README replaces the template's, and this test is what tells the
 * author what that README has to state.
 *
 * @command  vendor/bin/pest tests/Unit/ReadmeTest.php
 */

/**
 * The parsed `composer.json`.
 *
 * @return array{name: string, license?: string, require: array<string, string>} The manifest's name, license and requirements.
 */
function readmeComposerManifest(): array
{
    /** @var array{name: string, license?: string, require: array<string, string>} */
    return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The README's text.
 *
 * @return string The full contents of `README.md`.
 */
function readmeText(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/README.md');
}

it('states the PHP floor that composer.json requires', function (): void {
    // Strip the constraint operators from the required PHP version
    $floor = ltrim(readmeComposerManifest()['require']['php'], '^>=~ ');

    // Expect the README to state that floor
    expect(readmeText())->toContain('PHP '.$floor.' or later');
});

it('states the statamic/cms floor that composer.json requires', function (): void {
    // Strip the constraint operators from the required Statamic version
    $floor = ltrim(readmeComposerManifest()['require']['statamic/cms'], '^>=~ ');

    // Expect the README to state that floor
    expect(readmeText())->toContain('Statamic '.$floor.' or later');
});

it('names the license that composer.json declares, once it declares one', function (): void {
    // Read the declared license, which the template leaves out until UAMS legal decides (uams-statamic#261)
    $license = readmeComposerManifest()['license'] ?? null;

    // Expect the README to name the license and point at the file, or no license to be declared
    expect($license === null || str_contains(readmeText(), $license.'. See [`LICENSE`](LICENSE)'))->toBeTrue();
});

it('requires the package by the name composer.json gives it', function (): void {
    expect(readmeText())->toContain('composer require '.readmeComposerManifest()['name']);
});

it('carries none of the three checks as a job of its own in ci.yml', function (): void {
    // Read the template's own workflow
    $workflow = (string) file_get_contents(dirname(__DIR__, 2).'/.github/workflows/ci.yml');

    // Expect no job under the delivered names, and no step running the delivered scripts
    expect($workflow)->not->toContain('Synced files (')
        ->and($workflow)->not->toContain('Mutation instrument (')
        ->and($workflow)->not->toContain('Registered patches (')
        ->and($workflow)->not->toContain('check-registered-patches.mjs')
        ->and($workflow)->not->toContain('check-synced-files.mjs')
        ->and($workflow)->not->toContain('check-mutation-instrument.php');
});

it('leaves the mutation pass on in the ci.yml call now that src/ has code a mutator changes', function (): void {
    // Read the workflow, so a change to the call there fails here
    $workflow = (string) file_get_contents(dirname(__DIR__, 2).'/.github/workflows/ci.yml');

    // Expect no input that switches the mutation pass off, and the paths it mutates
    expect($workflow)->not->toContain('mutate: false')
        ->and($workflow)->toContain('mutate-paths: src');
});

it('links the files it points readers to, and they exist', function (): void {
    // Check each file the README points readers to
    foreach (['docs/DEVELOPMENT.md', 'docs/SUBMISSION.md'] as $path) {
        // Expect a link to the file, and the file on disk
        expect(readmeText())->toContain('('.$path.')')
            ->and(dirname(__DIR__, 2).'/'.$path)->toBeFile();
    }
});

it('documents the tag the config file publishes under', function (): void {
    // Expect the README to give the vendor:publish command with the provider's config tag
    expect(readmeText())->toContain('php artisan vendor:publish --tag=aether-multisite-identities-config');
});

it('names every tag handle the add-on registers', function (): void {
    // Each class under src/Tags is a tag Statamic registers by its handle
    $files = glob(dirname(__DIR__, 2).'/src/Tags/*.php') ?: [];
    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        /** @var class-string<Tags> $class */
        $class = 'UAMSWeb\\Aether\\MultisiteIdentities\\Tags\\'.basename($file, '.php');

        /** @var string $handle */
        $handle = $class::handle();

        expect(readmeText())->toContain('{{ '.$handle);
    }
});

it('names every command signature the add-on registers', function (): void {
    // Each class under src/Commands is a command Statamic registers by its signature attribute
    $files = glob(dirname(__DIR__, 2).'/src/Commands/*.php') ?: [];
    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        /** @var class-string $class */
        $class = 'UAMSWeb\\Aether\\MultisiteIdentities\\Commands\\'.basename($file, '.php');
        $attributes = new ReflectionClass($class)->getAttributes(Signature::class);
        expect($attributes)->toHaveCount(1);

        expect(readmeText())->toContain('php artisan '.$attributes[0]->newInstance()->signature);
    }
});

it('links only wiki pages that exist, from the README and between the pages', function (): void {
    $root = dirname(__DIR__, 2);
    $sources = ['README.md' => readmeText()];
    foreach (glob($root.'/docs/wiki/*.md') ?: [] as $page) {
        $sources['docs/wiki/'.basename($page)] = (string) file_get_contents($page);
    }

    // The README links pages as docs/wiki/<Page>.md and the pages link each other as <Page>.md
    $checked = 0;
    foreach ($sources as $source => $text) {
        preg_match_all('#\]\(((?:docs/wiki/)?[A-Za-z0-9_-]+\.md)(?:\#[^)]*)?\)#', $text, $matches);
        foreach ($matches[1] as $link) {
            $path = $source === 'README.md' ? $link : 'docs/wiki/'.$link;
            expect($root.'/'.$path)->toBeFile("{$source} links {$link}, which does not exist");
            $checked++;
        }
    }

    expect($checked)->toBeGreaterThan(10);
});
