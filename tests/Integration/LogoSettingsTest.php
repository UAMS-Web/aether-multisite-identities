<?php

declare(strict_types=1);

use UAMSWeb\Aether\MultisiteIdentities\Support\LogoSettings;

covers(LogoSettings::class);

/**
 * The one reader of `logo_container`, `header_logo_field` and `footer_logo_field` (#11).
 *
 * @command  vendor/bin/pest tests/Integration/LogoSettingsTest.php
 */
it("reads each handle the config names, defaulting to the host's", function (Closure $read, string $key, string $default): void {
    expect($read())->toBe($default);

    config()->set('aether-multisite-identities.'.$key, 'configured_handle');
    expect($read())->toBe('configured_handle');
})->with([
    'the logo container' => [fn (): Closure => LogoSettings::container(...), 'logo_container', 'logos'],
    'the header logo field' => [fn (): Closure => LogoSettings::headerLogoField(...), 'header_logo_field', 'global_header_logo'],
    'the footer logo field' => [fn (): Closure => LogoSettings::footerLogoField(...), 'footer_logo_field', 'global_footer_logo'],
]);

it('refuses a handle that names nothing, naming the setting, what it names and the type it holds', function (Closure $read, string $key, string $names, mixed $value, string $type): void {
    config()->set('aether-multisite-identities.'.$key, $value);

    expect($read)->toThrow(InvalidArgumentException::class, "aether-multisite-identities.{$key} must name {$names}; it is {$type}.");
})->with([
    'unset container' => [fn (): Closure => LogoSettings::container(...), 'logo_container', 'an asset container', null, 'null'],
    'empty header field' => [fn (): Closure => LogoSettings::headerLogoField(...), 'header_logo_field', 'a field', '', 'string'],
    'numeric footer field' => [fn (): Closure => LogoSettings::footerLogoField(...), 'footer_logo_field', 'a field', 5, 'int'],
]);
