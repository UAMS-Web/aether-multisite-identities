<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\MultisiteIdentities\ServiceProvider;

/**
 * The identity globals blueprint moved from `UAMS-Web/uams-statamic`
 * (`resources/blueprints/globals/uams_multisite_settings.yaml` at `baef24e`)
 * with every tab, field handle, `localizable` flag and default unchanged, so the
 * global values each site already stores keep working (#5). The expected values
 * below are that host file's, read at the time of the move.
 *
 * @command  vendor/bin/pest tests/Unit/IdentityBlueprintFileTest.php
 */

/**
 * The fields of each tab, in order, as the blueprint file lists them.
 *
 * @return array<string, list<array<string, mixed>>> Each tab's field entries by tab handle.
 */
function identityBlueprintTabs(): array
{
    /** @var array{tabs: array<string, array{sections: list<array{fields?: list<array<string, mixed>>}>}>} $blueprint */
    $blueprint = Yaml::parseFile(ServiceProvider::identityBlueprintPath());

    $tabs = [];
    foreach ($blueprint['tabs'] as $tab => $contents) {
        // Collect the field entries of every section of the tab
        $tabs[$tab] = array_merge(...array_map(fn (array $section): array => $section['fields'] ?? [], $contents['sections']));
    }

    return $tabs;
}

/**
 * The configuration of a field entry: its inline field, or the overrides of a
 * field it references.
 *
 * @param  array<string, mixed>  $entry  A field entry of the blueprint.
 * @return array<string, mixed> The entry's own configuration.
 */
function identityFieldConfig(array $entry): array
{
    /** @var array<string, mixed> $config */
    $config = is_array($entry['field']) ? $entry['field'] : ($entry['config'] ?? []);

    return $config;
}

it('lists the same field handles in each tab as the host blueprint did', function (): void {
    // Read the handles of each tab
    $handles = array_map(fn (array $fields): array => array_column($fields, 'handle'), identityBlueprintTabs());

    // Expect the host's tabs, in order, each with the host's handles in order
    expect($handles)->toBe([
        'template' => ['subject'],
        'schema' => ['schema_subject', 'schema_website'],
        'department_hub' => ['department_organization', 'department_hub_page'],
        'global_header' => ['global_header_logo', 'global_header_site_name', 'global_header_resource_navigation', 'global_header_resource_navigation_icon'],
        'global_footer' => ['global_footer_logo', 'global_footer_background_image', 'tax_id', 'display_tax_id', 'footer_action_link', 'global_footer_resource_navigation', 'global_footer_supplementary_resource_navigation'],
        'primary_navigation' => ['manual_primary_navigation'],
        'organization_information' => ['founder', 'founding_date', 'founding_location'],
        'contact_information' => ['street_address', 'mailing_address', 'physical_address', 'direct_contact', 'media_contact'],
        'content' => ['copyright_holder', 'copyright_holder_schema_object', 'copyright_year', 'copyright_notice', 'country_of_origin', 'accountable_person', 'producer', 'publisher', 'source_organization'],
        'post_settings' => ['boilerplate'],
        'social_media' => ['social_facebook', 'social_x', 'social_instagram', 'social_youtube', 'social_linkedin', 'social_pinterest', 'social_bluesky', 'social_vimeo', 'social_mastodon', 'social_github'],
        'google_tag_manager' => ['uamsweb_google_tag_manager_disable', 'uamsweb_google_tag_manager_id'],
        'search_engine_visibility' => ['discourage_indexing'],
    ]);
});

it('keeps the localizable flag and default of every field', function (): void {
    // Read each field's localizable flag and default
    $flags = [];
    foreach (identityBlueprintTabs() as $fields) {
        foreach ($fields as $entry) {
            $config = identityFieldConfig($entry);
            /** @var string $handle */
            $handle = $entry['handle'];
            $flags[$handle] = [$config['localizable'] ?? null, $config['default'] ?? null];
        }
    }

    // Expect the host's values, field by field
    expect($flags)->toBe([
        'subject' => [true, 'sub_entity'],
        'schema_subject' => [true, null],
        'schema_website' => [true, null],
        'department_organization' => [true, null],
        'department_hub_page' => [true, null],
        'global_header_logo' => [true, null],
        'global_header_site_name' => [true, true],
        'global_header_resource_navigation' => [true, null],
        'global_header_resource_navigation_icon' => [true, null],
        'global_footer_logo' => [true, null],
        'global_footer_background_image' => [true, null],
        'tax_id' => [true, '71-6046242'],
        'display_tax_id' => [true, false],
        'footer_action_link' => [true, null],
        'global_footer_resource_navigation' => [true, null],
        'global_footer_supplementary_resource_navigation' => [true, null],
        'manual_primary_navigation' => [false, null],
        'founder' => [true, null],
        'founding_date' => [true, null],
        'founding_location' => [true, null],
        'street_address' => [true, null],
        'mailing_address' => [true, null],
        'physical_address' => [true, null],
        'direct_contact' => [true, null],
        'media_contact' => [false, null],
        'copyright_holder' => [true, null],
        'copyright_holder_schema_object' => [true, null],
        'copyright_year' => [true, null],
        'copyright_notice' => [true, null],
        'country_of_origin' => [true, null],
        'accountable_person' => [false, null],
        'producer' => [false, null],
        'publisher' => [false, null],
        'source_organization' => [false, null],
        'boilerplate' => [true, null],
        'social_facebook' => [true, null],
        'social_x' => [true, null],
        'social_instagram' => [true, null],
        'social_youtube' => [true, null],
        'social_linkedin' => [true, null],
        'social_pinterest' => [true, null],
        'social_bluesky' => [true, null],
        'social_vimeo' => [true, null],
        'social_mastodon' => [true, null],
        'social_github' => [true, null],
        'uamsweb_google_tag_manager_disable' => [true, false],
        'uamsweb_google_tag_manager_id' => [true, null],
        'discourage_indexing' => [true, false],
    ]);
});

it('keeps the four subject options, defaulting to a sub-entity', function (): void {
    // Read the subject radio
    $subject = identityFieldConfig(identityBlueprintTabs()['template'][0]);

    /** @var list<array{key: string}> $options */
    $options = $subject['options'];

    // Expect the host's option keys and default
    expect(array_column($options, 'key'))->toBe(['root', 'major_entity', 'sub_entity', 'non_entity'])
        ->and($subject['default'])->toBe('sub_entity');
});
