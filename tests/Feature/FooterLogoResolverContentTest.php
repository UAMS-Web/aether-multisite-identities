<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Tests\Feature;

use Statamic\Facades\GlobalSet;
use Tests\Support\ContentSubmodule;
use Tests\TestCase;
use UAMSWeb\Aether\MultisiteIdentities\Support\Footer\FooterLogoResolver;

/**
 * Host-bound: footer logo owner resolution against the host's real multisite
 * hierarchy in its `content/` submodule, ported from the host's
 * FooterLogoResolverContentTest (#9). It skips itself without the submodule.
 *
 * This class extends the HOST application's `Tests\TestCase` and uses its
 * `Tests\Support\ContentSubmodule`, neither of which exists in this package, so it
 * cannot run in the standalone gate. It runs from the root of the host described in
 * `docs/DEVELOPMENT.md`, with the add-on installed through a path repository.
 *
 * @command  php artisan test vendor/uams-web/aether-multisite-identities/tests/Feature/FooterLogoResolverContentTest.php
 */
final class FooterLogoResolverContentTest extends TestCase
{
    /** A root site that owns its logo resolves to itself. */
    public function test_a_root_site_that_owns_its_logo_resolves_to_itself(): void
    {
        $this->requireIdentityGlobals();

        $this->assertSame('default', new FooterLogoResolver()->resolveOwnerHandle('default'));
    }

    /** A major-entity site that owns its logo resolves to itself. */
    public function test_a_major_entity_site_that_owns_its_logo_resolves_to_itself(): void
    {
        $this->requireIdentityGlobals();

        $this->assertSame('health', new FooterLogoResolver()->resolveOwnerHandle('health'));
    }

    /** A descendant without its own logo resolves to the closest ancestor that has one. */
    public function test_a_descendant_without_a_logo_resolves_to_the_closest_owning_ancestor(): void
    {
        $this->requireIdentityGlobals();

        // medicine_otolaryngology (sub_entity, no own logo) -> origin medicine (owns one)
        $this->assertSame('medicine', new FooterLogoResolver()->resolveOwnerHandle('medicine_otolaryngology'));
    }

    /**
     * Skip unless the identity global set is present (the content submodule).
     */
    private function requireIdentityGlobals(): void
    {
        if (GlobalSet::find('uams_multisite_settings') === null) {
            ContentSubmodule::reportMissing('uams_multisite_settings global');
        }
    }
}
