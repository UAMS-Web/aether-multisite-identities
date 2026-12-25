<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Tags;

use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteObject;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\MultisiteIdentities\Support\Footer\FooterLogoResolver;

/**
 * `{{ footer_logo }}`: resolves the global footer logo's owner site.
 *
 * Returns the site whose footer logo is rendered (the closest site, current
 * first, up the multisite origin chain that sets its own footer logo), so the
 * footer link and accessible name align with the inherited logo image instead
 * of always pointing at the top-most ancestor.
 *
 * Ported from the host application's `App\Tags\FooterLogo` (#9), handle unchanged.
 */
class FooterLogo extends Tags
{
    /**
     * Resolve the footer logo owner's handle, URL, and display name.
     *
     * @return array{handle: string, link: string, text: string}
     */
    public function index(): array
    {
        /** @var SiteObject $currentSite */
        $currentSite = Site::current();

        $currentHandle = $this->stringValue($currentSite->handle());
        $ownerHandle = app(FooterLogoResolver::class)->resolveOwnerHandle($currentHandle);

        // Resolve the owner site; fall back to the current site if the handle no
        // longer maps to a configured site
        $ownerSite = Site::get($ownerHandle);
        if (! $ownerSite instanceof SiteObject) {
            $ownerSite = $currentSite;
            $ownerHandle = $currentHandle;
        }

        return [
            'handle' => $ownerHandle,
            'link' => $this->stringValue($ownerSite->absoluteUrl()),
            'text' => $this->stringValue($ownerSite->name()),
        ];
    }

    /**
     * Narrow an untyped Site accessor value to a string.
     */
    private function stringValue(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
