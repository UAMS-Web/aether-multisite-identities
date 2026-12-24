<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Blueprint as BlueprintObject;
use Statamic\Fields\Field;
use Statamic\Fields\Validator;
use UAMSWeb\Aether\MultisiteIdentities\ServiceProvider;

/**
 * The identity globals blueprint resolves for the configured global set, gives
 * way to a host's own copy, and keeps the editor-facing fields the host's
 * `tests/Feature/Blueprints/UamsMultisiteSettingsBlueprintTest.php` locked:
 *   - `UAMS-Web/uams-statamic-archive#51`: `global_header_site_name` controls whether the site name shows
 *     in the header sub-brand.
 *   - `UAMS-Web/uams-statamic-archive#187`: `discourage_indexing` emits a site-wide robots noindex/nofollow
 *     when enabled.
 *   - `UAMS-Web/uams-statamic-archive#1351`: the footer information fields (`tax_id`, `display_tax_id`,
 *     `footer_action_link`), all gated by the footer-address `subject` condition.
 *
 * The blueprint imports two fieldsets the host still owns, `uamsweb_common_social`
 * and `uamsweb_common_identifiers`; the tests read stubs of them from
 * `tests/Fixtures/host-fieldsets`.
 *
 * @command  vendor/bin/pest tests/Integration/IdentityBlueprintTest.php
 */

/**
 * The identity blueprint as Statamic resolves it for the global set, with the
 * host-owned fieldsets it imports served from their stubs.
 *
 * @return BlueprintObject The resolved blueprint.
 */
function identityBlueprint(): BlueprintObject
{
    // Serve the host-owned fieldsets from their stubs
    Fieldset::setDirectory(__DIR__.'/../Fixtures/host-fieldsets');

    /** @var ?BlueprintObject $blueprint */
    $blueprint = Blueprint::find('globals.uams_multisite_settings');
    expect($blueprint)->not->toBeNull();

    /** @var BlueprintObject $blueprint */
    return $blueprint;
}

/**
 * The configuration of one field of the identity blueprint.
 *
 * @param  string  $handle  The field's handle.
 * @return array<string, mixed> The field's resolved configuration, or an empty array.
 */
function identityField(string $handle): array
{
    /** @var Collection<string, Field> $fields */
    $fields = identityBlueprint()->fields()->all();

    /** @var array<string, mixed> $config */
    $config = $fields->get($handle)?->config() ?? [];

    return $config;
}

it('serves the add-on blueprint for the identity global set when the host has none of its own', function (): void {
    // Resolve the set's blueprint
    $blueprint = identityBlueprint();

    // Expect the add-on's file, under the set's handle
    expect($blueprint->namespace())->toBe('globals')
        ->and($blueprint->handle())->toBe('uams_multisite_settings')
        ->and(array_keys($blueprint->tabs()->all()))->toContain('template', 'department_hub', 'post_settings', 'search_engine_visibility');
});

it('serves the blueprint under the handle the config names', function (): void {
    // Point the config at another global set, and register the blueprint again
    config()->set('aether-multisite-identities.global_set_handle', 'site_identity');
    new ServiceProvider(app())->registerIdentityBlueprint();

    // Expect that set to resolve the add-on's blueprint
    expect(Blueprint::find('globals.site_identity')?->tabs()->keys()->first())->toBe('template');
});

it('refuses a global set handle that names no set, naming the setting', function (mixed $handle, string $type): void {
    // Point the config at a value that names no set
    config()->set('aether-multisite-identities.global_set_handle', $handle);

    // Register the blueprint, keeping the message of the error it throws
    $message = null;
    try {
        new ServiceProvider(app())->registerIdentityBlueprint();
    } catch (InvalidArgumentException $invalidArgumentException) {
        $message = $invalidArgumentException->getMessage();
    }

    // Expect the whole message: the setting's name and the type it holds
    expect($message)->toBe("aether-multisite-identities.global_set_handle must name a global set; it is {$type}.");
})->with([
    'unset' => [null, 'null'],
    'empty' => ['', 'string'],
]);

it('gives way to a blueprint the host keeps in its own blueprints directory', function (): void {
    // Write a host copy into a directory of this test's own
    $directory = sys_get_temp_dir().'/aether-multisite-identities-'.uniqid();
    mkdir($directory.'/globals', 0777, true);
    file_put_contents($directory.'/globals/uams_multisite_settings.yaml', "title: Host copy\ntabs:\n  host:\n    sections:\n      -\n        fields:\n          -\n            handle: host_field\n            field:\n              type: text\n");
    Blueprint::setDirectory($directory);

    try {
        // Expect the host's copy to resolve, not the add-on's
        expect(Blueprint::find('globals.uams_multisite_settings')?->title())->toBe('Host copy');
    } finally {
        // Remove the host copy
        unlink($directory.'/globals/uams_multisite_settings.yaml');
        rmdir($directory.'/globals');
        rmdir($directory);
    }
});

it('exposes a default-on, localizable header site-name toggle (#51)', function (): void {
    // Read the field
    $config = identityField('global_header_site_name');

    // Default on so existing sites keep showing the site name
    expect($config['type'] ?? null)->toBe('true_false')
        ->and($config['default'] ?? null)->toBeTrue()
        ->and($config['localizable'] ?? null)->toBeTrue();
});

it('exposes a default-off, localizable discourage-indexing toggle (#187)', function (): void {
    // Read the field
    $config = identityField('discourage_indexing');

    // Default off so public production sites emit no robots meta
    expect($config['type'] ?? null)->toBe('true_false')
        ->and($config['default'] ?? null)->toBeFalse()
        ->and($config['localizable'] ?? null)->toBeTrue();
});

it('exposes a localizable tax ID defaulting to the university EIN (#1351)', function (): void {
    // Read the field
    $config = identityField('tax_id');

    // Localizable so a site whose footer names a different legal entity can override it
    expect($config['type'] ?? null)->toBe('text')
        ->and($config['localizable'] ?? null)->toBeTrue()
        ->and($config['default'] ?? null)->toBe('71-6046242');
});

it('exposes a default-off, localizable tax-ID display toggle (#1351)', function (): void {
    // Read the field
    $config = identityField('display_tax_id');

    // Default off: each site opts into displaying the inherited value
    expect($config['type'] ?? null)->toBe('true_false')
        ->and($config['default'] ?? null)->toBeFalse()
        ->and($config['localizable'] ?? null)->toBeTrue();
});

it('exposes a footer action link reusing the shared text link group (#1351)', function (): void {
    // Read the field and the handles of its subfields
    $config = identityField('footer_action_link');
    $fields = is_array($config['fields'] ?? null) ? $config['fields'] : [];
    $handles = array_column(array_filter($fields, is_array(...)), 'handle');

    // Expect the shared group's text, URL and new-window subfields
    expect($config['type'] ?? null)->toBe('group')
        ->and($handles)->toContain('text', 'url', 'new_window');
});

it('keeps the global savable when the optional footer action link is left empty (#1351)', function (): void {
    // Read the validation rules the Control Panel save applies to the whole blueprint.
    // Statamic does not strip rules for fields an `if:` hides, so one required
    // subfield here would stop the global from saving on every site.
    $validator = identityBlueprint()->fields()->validator();
    /** @var array<array-key, mixed> $rules */
    $rules = $validator instanceof Validator ? $validator->rules() : [];

    // Collect the rules of the footer action link and its subfields
    $checked = 0;
    foreach ($rules as $handle => $fieldRules) {
        if (is_string($handle) && str_starts_with($handle, 'footer_action_link')) {
            $checked++;
            expect(is_array($fieldRules) ? $fieldRules : [])->not->toContain('required');
        }
    }

    // Expect at least one rule checked, so a renamed handle cannot pass by checking nothing
    expect($checked)->toBeGreaterThan(0);
});

it('gates every footer information field behind the footer-address subject condition (#1351)', function (string $handle): void {
    // Expect the same `if:` as the footer address customization
    expect(identityField($handle)['if'] ?? null)->toBe(['subject' => 'contains_any root,major_entity,sub_entity']);
})->with(['tax_id', 'display_tax_id', 'footer_action_link']);

it('exposes a single-value department_organization field scoped to department-unit roles', function (): void {
    // Read the field
    $config = identityField('department_organization');

    // Expect one organization entry, scoped to department units, set per site
    expect($config['type'] ?? null)->toBe('entries')
        ->and($config['collections'] ?? null)->toBe(['organizations'])
        ->and($config['max_items'] ?? null)->toBe(1)
        ->and($config['query_scopes'] ?? [])->toContain('entries_by_organization_role_department_unit')
        ->and($config['localizable'] ?? null)->toBeTrue();
});
