<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Support;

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
     * Each hub site's handle, in site order, with whether it stores a `schema_subject`.
     *
     * @return array<string, bool>|null Null when the global set `global_set_handle` names does not exist.
     */
    public function hubs(): ?array
    {
        $set = GlobalSet::find(IdentityGlobalSet::handle());

        if ($set === null) {
            return null;
        }

        $hubs = [];
        $sites = Site::all();

        if (! is_iterable($sites)) {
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
}
