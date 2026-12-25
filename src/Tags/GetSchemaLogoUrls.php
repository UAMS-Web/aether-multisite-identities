<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\MultisiteIdentities\Tags;

use Statamic\Assets\Asset;
use Statamic\Facades\Asset as AssetFacade;
use Statamic\Facades\GlobalSet;
use Statamic\Globals\Variables;
use Statamic\Tags\Parameters;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\MultisiteIdentities\Support\IdentityGlobalSet;
use UAMSWeb\Aether\MultisiteIdentities\Support\LogoSettings;

/**
 * Returns a JSON array of logo URLs for a site's subject (root,
 * major_entity, sub_entity) for use in schema_object logo property.
 *
 * Avoids Antlers modifier restrictions when parsed from stored content by
 * doing flatten, filter, dedupe, and URL resolution in PHP.
 *
 * Usage:
 *   {{ get_schema_logo_urls }}
 *   {{ get_schema_logo_urls site="default" }}
 *
 * Output: JSON string e.g. ["http://.../logo1.svg", "http://.../logo2.svg"]
 *
 * Ported from the host application's `App\Tags\GetSchemaLogoUrls` (#11), handle and `site`
 * parameter unchanged. The global set, the logo container and the header and footer logo
 * fields, constants there, come from the add-on's config here.
 */
class GetSchemaLogoUrls extends Tags
{
    /**
     * Return JSON array of logo URLs for the given or current site subject.
     *
     * Parameters:
     *   - site (optional): a site handle; when omitted, empty or not a string, the current site.
     *
     * @return string JSON array of URL strings
     */
    public function index(): string
    {
        // Read the identity global set; without it there is nothing to list
        $set = GlobalSet::findByHandle(IdentityGlobalSet::handle());
        if ($set === null) {
            return $this->jsonEncode([]);
        }

        /** @var Parameters $params */
        $params = $this->params;
        $siteHandle = $params->get('site');

        // Read the named site's variables, or the current site's
        /** @var Variables|null $vars */
        $vars = \is_string($siteHandle) && $siteHandle !== ''
            ? $set->in($siteHandle)
            : $set->inCurrentSite();
        if ($vars === null) {
            return $this->jsonEncode([]);
        }

        $subject = $vars->get('subject');
        // Equivalent without the return: a non-string subject matches no branch below,
        // so no source is collected and the result is the same empty array.
        // @pest-mutate-ignore: RemoveEarlyReturn
        if (! \is_string($subject)) {
            return $this->jsonEncode([]);
        }

        // A root brand lists its header and footer logos; an entity only its footer logo
        $sources = [];
        if ($subject === 'root') {
            $header = $vars->get(LogoSettings::headerLogoField());
            $footer = $vars->get(LogoSettings::footerLogoField());
            if (\is_array($header)) {
                $sources[] = $header;
            }

            if (\is_array($footer)) {
                $sources[] = $footer;
            }
        } elseif ($subject === 'major_entity' || $subject === 'sub_entity') {
            $footer = $vars->get(LogoSettings::footerLogoField());
            if (\is_array($footer)) {
                $sources[] = $footer;
            }
        }

        // Flatten each logo group to its asset paths
        $paths = [];
        foreach ($sources as $group) {
            $paths = array_merge($paths, $this->flattenLogoPaths($group));
        }

        // Resolve each path to a URL, dropping a path with no asset
        $urls = [];
        foreach ($paths as $path) {
            $url = $this->pathToUrl($path);
            // Equivalent: pathToUrl() returns null rather than ''. The two checks back
            // each other up.
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            if ($url !== null && $url !== '') {
                $urls[] = $url;
            }
        }

        // Drop duplicates, keeping the first, and reindex so the JSON stays a list
        $urls = array_values(array_unique($urls));

        return $this->jsonEncode($urls);
    }

    /**
     * Flatten nested logo group (orientation => color => path) to list of non-empty paths.
     *
     * @param  array<array-key, mixed>  $group
     * @return array<int, non-empty-string>
     */
    private function flattenLogoPaths(array $group): array
    {
        $out = [];
        foreach ($group as $value) {
            if (\is_string($value) && $value !== '') {
                $out[] = $value;
            } elseif (\is_array($value)) {
                $out = array_merge($out, $this->flattenLogoPaths($value));
            }
        }

        return $out;
    }

    /**
     * Resolve asset path (relative to container) to full URL.
     *
     * @return string|null Full URL or null if asset not found
     */
    private function pathToUrl(string $path): ?string
    {
        // Find the asset by its container-prefixed ID
        $asset = AssetFacade::find(LogoSettings::container().'::'.$path);

        // Signal that the asset was not found
        if ($asset === null) {
            return null;
        }

        // Prefer the absolute URL when there is one
        $url = $asset instanceof Asset ? $asset->absoluteUrl() : null;

        // Otherwise use the relative URL
        if (! \is_string($url) || $url === '') {
            $url = $asset->url();
        }

        // Equivalent: index() drops an empty URL as well; the two checks back each other up.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return $url !== '' ? $url : null;
    }

    /**
     * Encode the URLs as a JSON list, or `[]` when they cannot be encoded.
     *
     * @param  array<int, string>  $urls
     */
    private function jsonEncode(array $urls): string
    {
        $json = json_encode($urls, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $json !== false ? $json : '[]';
    }
}
