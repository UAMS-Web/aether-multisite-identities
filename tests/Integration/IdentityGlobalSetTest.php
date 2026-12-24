<?php

declare(strict_types=1);

use UAMSWeb\Aether\MultisiteIdentities\Support\IdentityGlobalSet;

covers(IdentityGlobalSet::class);

/**
 * The one reader of `global_set_handle` (#25). Each class that reads the set keeps its own case
 * showing the refusal reaches its entry point.
 *
 * @command  vendor/bin/pest tests/Integration/IdentityGlobalSetTest.php
 */
it('reads the handle the config names, defaulting to uams_multisite_settings', function (): void {
    // Expect the shipped default, then a configured handle
    expect(IdentityGlobalSet::handle())->toBe('uams_multisite_settings');

    config()->set('aether-multisite-identities.global_set_handle', 'site_identity');
    expect(IdentityGlobalSet::handle())->toBe('site_identity');
});

it('refuses a handle that names no set, naming the setting and the type it holds', function (mixed $handle, string $type): void {
    // Point the config at a value that names no set
    config()->set('aether-multisite-identities.global_set_handle', $handle);

    // Expect the whole message
    expect(fn (): string => IdentityGlobalSet::handle())
        ->toThrow(InvalidArgumentException::class, "aether-multisite-identities.global_set_handle must name a global set; it is {$type}.");
})->with([
    'unset' => [null, 'null'],
    'empty' => ['', 'string'],
    'a number' => [5, 'int'],
    'a list' => [['uams_multisite_settings'], 'array'],
]);
