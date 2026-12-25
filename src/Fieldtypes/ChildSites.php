<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Fieldtypes;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Statamic\Facades\Site;
use Statamic\Fieldtypes\Sites;
use Statamic\Sites\Site as SiteObject;
use UAMSWeb\Aether\MultisiteIdentities\Support\ChildSitesResolver;

/**
 * A `sites` relationship fieldtype restricted to the immediate children of the
 * site being edited (UAMS-Web/uams-statamic-archive#219, moved here in #7, scoped
 * to the edited site in #26).
 *
 * Statamic's `sites` fieldtype lists every site the user can view. This narrows
 * the picker to the direct children of the site whose content is being edited,
 * which the Control Panel's relationship selector sends as the `site` parameter
 * of its index request (via {@see ChildSitesResolver}), so an editor placing a
 * child-site link can only choose a real child of that site, with no cross-tree
 * leakage. When the request names no configured site the picker offers nothing:
 * it never falls back to the site selector, whose site can belong to another
 * tree. All other behavior (augmentation, indexing) is inherited. Statamic
 * derives the handle `child_sites` from the class name, so blueprints that name
 * it keep working.
 */
class ChildSites extends Sites
{
    /**
     * Restrict the selectable options to the edited site's direct children.
     *
     * @param  Request  $request
     * @return Collection<int, mixed>
     */
    #[\Override]
    public function getIndexItems($request)
    {
        $items = parent::getIndexItems($request);

        // The parent always returns a Collection, so the fallback is unreachable and InstanceOfToTrue is equivalent
        // @pest-mutate-ignore: InstanceOfToTrue
        return $this->filterToChildSites($items instanceof Collection ? $items : collect(), $this->editedSiteHandle($request));
    }

    /**
     * Filter a set of site option items down to the direct children of the
     * given site. Extracted from `getIndexItems()` so it can be tested without
     * the Control Panel's authenticated relationship-index request.
     *
     * @param  Collection<int, mixed>  $items  Site options as `['id' => handle, 'title' => name]`
     * @param  string|null  $siteHandle  The edited site's handle; null when it cannot be determined
     * @return Collection<int, mixed>
     */
    public function filterToChildSites(Collection $items, ?string $siteHandle): Collection
    {
        // An undetermined site offers nothing rather than another tree's children
        if ($siteHandle === null) {
            return collect();
        }

        $childHandles = app(ChildSitesResolver::class)->forSite($siteHandle);

        return $items
            ->filter(function ($item) use ($childHandles): bool {
                $id = is_array($item) ? ($item['id'] ?? null) : null;

                return is_string($id) && $childHandles->contains($id);
            })
            ->values();
    }

    /**
     * The handle of the site being edited, from the index request's `site`
     * parameter, or null when it names no configured site.
     */
    private function editedSiteHandle(Request $request): ?string
    {
        $handle = $request->input('site');

        if (! is_string($handle) || $handle === '') {
            return null;
        }

        return Site::get($handle) instanceof SiteObject ? $handle : null;
    }
}
