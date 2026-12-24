<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Support;

use InvalidArgumentException;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\Variables;
use Statamic\Sites\Site as SiteObject;

/**
 * Finds the Departmental News Hub sites and those whose `schema_subject` is empty
 * (UAMS-Web/uams-statamic-archive#1556, moved here in #12).
 *
 * A site is a hub when its own localization of the identity global set (the set
 * `global_set_handle` names) stores a `department_organization`. A hub keys its
 * schema entity node on its own `schema_subject`, so a hub that stores none would
 * render a subject-less node. Both fields are read with `get()`, the values the
 * site stores itself, as `uams-web/aether-people`'s `DepartmentHubResolver`
 * reads them.
 */
final class DepartmentHubAudit
{
    /**
     * The handles of every hub site, in site order.
     *
     * @return list<string>
     */
    public function hubSites(): array
    {
        return array_keys($this->hubs());
    }

    /**
     * The handles of the hub sites whose `schema_subject` is empty, in site order.
     *
     * @return list<string>
     */
    public function hubSitesMissingSchemaSubject(): array
    {
        return array_keys(array_filter($this->hubs(), fn (bool $complete): bool => ! $complete));
    }

    /**
     * Each hub site's handle, with whether it stores a `schema_subject`.
     *
     * @return array<string, bool>
     */
    private function hubs(): array
    {
        $hubs = [];
        $set = GlobalSet::find($this->globalSetHandle());
        $sites = Site::all();

        if ($set === null || ! is_iterable($sites)) {
            return $hubs;
        }

        foreach ($sites as $site) {
            if (! $site instanceof SiteObject) {
                continue;
            }

            $handle = $site->handle();

            if (! \is_string($handle) || $handle === '') {
                continue;
            }

            $variables = $set->in($handle);

            // Only a site that names an organization is a hub
            if (! $variables instanceof Variables || $this->singleEntryId($variables->get('department_organization')) === null) {
                continue;
            }

            $hubs[$handle] = $this->singleEntryId($variables->get('schema_subject')) !== null;
        }

        return $hubs;
    }

    /**
     * Unwrap a stored entries-field value to its single entry id, or null when it is empty.
     *
     * A `max_items: 1` entries field stores a one-element list; a bare scalar is tolerated.
     *
     * @param  mixed  $value  The stored value.
     */
    private function singleEntryId(mixed $value): ?string
    {
        $first = \is_array($value) ? reset($value) : $value;

        return \is_scalar($first) && $first !== false && $first !== '' ? (string) $first : null;
    }

    /**
     * The handle of the identity global set, from the add-on's config.
     */
    private function globalSetHandle(): string
    {
        $handle = config('aether-multisite-identities.global_set_handle');

        // Refuse a handle that names no set, saying which setting to fix
        if (! \is_string($handle) || $handle === '') {
            throw new InvalidArgumentException('aether-multisite-identities.global_set_handle must name a global set; it is '.get_debug_type($handle).'.');
        }

        return $handle;
    }
}
