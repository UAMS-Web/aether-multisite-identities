<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Support\Footer;

use Illuminate\Support\Collection;
use Statamic\Facades\GlobalSet;
use Statamic\Globals\Variables;
use UAMSWeb\Aether\MultisiteIdentities\Support\IdentityGlobalSet;
use UAMSWeb\Aether\MultisiteIdentities\Support\LogoSettings;

/**
 * Resolves which site owns the global footer logo for the current site.
 *
 * The footer logo field is localizable on the identity global set, so Statamic
 * inherits a child site's footer logo asset from the closest ancestor (in the
 * multisite origin chain) that sets its own: the rendered `<img>` already belongs
 * to that ancestor. This resolver finds the same site so the footer link and
 * accessible name can point at it too.
 *
 * Priority: the current site if it sets its own logo; else the closest ancestor
 * that does; else the top-most ancestor, so nothing breaks for sites without a
 * per-site logo.
 *
 * Ported from the host application's `App\Support\Footer\FooterLogoResolver` (#9).
 * The global set and the footer logo field, constants there, come from the
 * add-on's config here.
 */
class FooterLogoResolver
{
    /**
     * Resolve the handle of the site whose footer logo, link, and accessible
     * name the global footer should use.
     *
     * @param  string  $currentSiteHandle  The handle of the current site
     * @return string The resolved owner site's handle
     */
    public function resolveOwnerHandle(string $currentSiteHandle): string
    {
        $set = GlobalSet::find(IdentityGlobalSet::handle());

        // Without the global set there is nothing to walk, so keep the current site
        if ($set === null) {
            return $currentSiteHandle;
        }

        $field = LogoSettings::footerLogoField();
        $variables = $set->in($currentSiteHandle);
        $topmostHandle = $currentSiteHandle;

        // Walk the origin chain current-site-first; the first site that sets its
        // own logo owns the (inherited) rendered image, so return it
        while ($variables instanceof Variables) {
            if ($this->setsOwnLogo($variables, $field)) {
                return $this->handleOf($variables);
            }

            // Remember the farthest site seen as the final fallback
            $topmostHandle = $this->handleOf($variables);

            // Walk to the parent localization; the walk ends at the root, where origin is null
            $variables = $variables->origin();
        }

        // No site in the chain sets its own logo, so point at the top-most ancestor
        return $topmostHandle;
    }

    /**
     * Read a localization's site handle (locale) as a string.
     */
    private function handleOf(Variables $variables): string
    {
        $locale = $variables->locale();

        return \is_string($locale) ? $locale : '';
    }

    /**
     * Determine whether a site sets its own (non-inherited) footer logo.
     *
     * Reads the localization's own data only: `data()` excludes values inherited
     * from the origin, so inheritance does not make every descendant look like an owner.
     *
     * @param  string  $field  The footer logo field's handle
     */
    private function setsOwnLogo(Variables $variables, string $field): bool
    {
        $data = $variables->data();

        if (! $data instanceof Collection || ! $data->has($field)) {
            return false;
        }

        // A present-but-empty value (a cleared asset group) is not ownership
        return ! empty($data->get($field));
    }
}
