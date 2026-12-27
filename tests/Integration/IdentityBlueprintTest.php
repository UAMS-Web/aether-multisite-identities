<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Blueprint as BlueprintObject;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Validator;
use Statamic\Fieldtypes\Replicator;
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
 * It also covers the "Show in Mobile Menu" toggle of the header text links (#50).
 *
 * The blueprint's social media and Google Tag Manager fields come from the
 * add-on's own fieldsets (UAMS-Web/aether-shared#154), so the blueprint resolves
 * on a site that has no fieldset of its own.
 *
 * @command  vendor/bin/pest tests/Integration/IdentityBlueprintTest.php
 */

/**
 * The identity blueprint as Statamic resolves it for the global set.
 *
 * @return BlueprintObject The resolved blueprint.
 */
function identityBlueprint(): BlueprintObject
{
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

/**
 * The fields of one row type of a link list in the identity blueprint.
 *
 * @param  string  $list  The replicator's handle.
 * @param  string  $row  The handle of the row's set.
 * @return Fields The row's fields, holding no values.
 */
function identityLinkRow(string $list, string $row): Fields
{
    // Read the replicator that holds the rows
    /** @var ?Field $field */
    $field = identityBlueprint()->field($list);
    $replicator = $field?->fieldtype();
    expect($replicator)->toBeInstanceOf(Replicator::class);

    /** @var Replicator $replicator */
    /** @var Fields $fields */
    $fields = $replicator->fields($row);

    return $fields;
}

/**
 * The mobile menu toggle of a header text link row, holding the given stored values.
 *
 * @param  array<string, mixed>  $stored  The row's stored values.
 * @return Fields The toggle alone, filled from the stored values.
 */
function identityMobileMenuToggle(array $stored): Fields
{
    /** @var Fields $toggle */
    $toggle = identityLinkRow('global_header_resource_navigation', 'new_text_link')->only('show_in_mobile_menu')->addValues($stored);

    return $toggle;
}

/**
 * The values a set of fields holds, by handle.
 *
 * @param  mixed  $fields  The fields, as Statamic's untyped methods return them.
 * @return array<string, mixed> Each field's value.
 */
function identityFieldValues(mixed $fields): array
{
    /** @var Fields $fields */
    /** @var Collection<string, mixed> $values */
    $values = $fields->values();

    return $values->all();
}

it('serves the add-on blueprint for the identity global set when the host has none of its own', function (): void {
    // Resolve the set's blueprint
    $blueprint = identityBlueprint();

    // Expect the add-on's file, under the set's handle
    expect($blueprint->namespace())->toBe('globals')
        ->and($blueprint->handle())->toBe('uams_multisite_settings')
        ->and(array_keys($blueprint->tabs()->all()))->toContain('template', 'department_hub', 'post_settings', 'search_engine_visibility');
});

it('resolves its social media and tag manager fields on a site that has no fieldset of its own', function (): void {
    // Expect the site to have neither fieldset the blueprint could fall back on
    expect(Fieldset::find('uamsweb_common_social'))->toBeNull()
        ->and(Fieldset::find('uamsweb_common_identifiers'))->toBeNull();

    // Read the ten social fields and the subfields of each
    $social = [];
    foreach (['facebook', 'x', 'instagram', 'youtube', 'linkedin', 'pinterest', 'bluesky', 'vimeo', 'mastodon', 'github'] as $network) {
        $config = identityField('social_'.$network);
        $fields = is_array($config['fields'] ?? null) ? $config['fields'] : [];
        $social[$network] = [$config['type'] ?? null, array_column(array_filter($fields, is_array(...)), 'handle')];
    }

    // Expect every one to be the group a site stores its handle, address, icon and name in
    expect(array_unique($social, SORT_REGULAR))->toBe(['facebook' => ['group', ['handle', 'prefix', 'icon', 'name']]]);

    // Expect the container ID field to check its value as one, and to stay hidden while the tag manager is off
    $container = identityField('uamsweb_google_tag_manager_id');
    expect($container['type'] ?? null)->toBe('identifier')
        ->and($container['preset'] ?? null)->toBe('google_tag_manager_container_id')
        ->and($container['if'] ?? null)->toBe(['uamsweb_google_tag_manager_disable' => 'equals false']);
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

it('gives each header text link a default-off mobile menu toggle (#50)', function (): void {
    // Read the row's fields
    /** @var Collection<string, Field> $fields */
    $fields = identityLinkRow('global_header_resource_navigation', 'new_text_link')->all();

    /** @var array<string, mixed> $config */
    $config = $fields->get('show_in_mobile_menu')?->config() ?? [];

    // Expect the toggle after the link, off until an editor turns it on
    expect($fields->keys()->all())->toBe(['link_group', 'show_in_mobile_menu'])
        ->and($config['type'] ?? null)->toBe('true_false')
        ->and($config['display'] ?? null)->toBe('Show in Mobile Menu')
        ->and($config['default'] ?? null)->toBeFalse();
});

it('loads and saves a header text link stored without the mobile menu toggle as off (#50)', function (): void {
    // Load a row stored before the toggle existed, as the Control Panel does
    $loaded = identityFieldValues(identityMobileMenuToggle([])->preProcess());

    // Expect the toggle to load as off
    expect($loaded)->toBe(['show_in_mobile_menu' => false]);

    // Expect the save to pass validation, which throws when a rule fails, and to store off
    expect(identityMobileMenuToggle($loaded)->validate())->toBe(['show_in_mobile_menu' => false])
        ->and(identityFieldValues(identityMobileMenuToggle($loaded)->process()))->toBe(['show_in_mobile_menu' => false]);

    // Expect a save that still omits the key to pass too
    expect(identityMobileMenuToggle([])->validate())->toBe([]);
});

it('stores a mobile menu toggle that is turned on (#50)', function (): void {
    // Save a row's toggle as on
    $stored = identityFieldValues(identityMobileMenuToggle(['show_in_mobile_menu' => true])->process());

    // Expect it stored, and loaded again, as on
    expect($stored)->toBe(['show_in_mobile_menu' => true])
        ->and(identityFieldValues(identityMobileMenuToggle($stored)->preProcess()))->toBe(['show_in_mobile_menu' => true]);
});

it('adds no mobile menu toggle to the icon and footer links (#50)', function (string $list, string $row): void {
    // Expect the link alone in the row
    expect(identityLinkRow($list, $row)->all()->keys()->all())->toBe(['link_group']);
})->with([
    'header icon links' => ['global_header_resource_navigation_icon', 'new_icon_link'],
    'core footer links' => ['global_footer_resource_navigation', 'text_link'],
    'supplementary footer links' => ['global_footer_supplementary_resource_navigation', 'text_link'],
]);
