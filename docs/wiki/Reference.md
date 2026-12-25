The add-on's settings, read from `config/aether-multisite-identities.php`. Publish that file to the host with `php artisan vendor:publish --tag=aether-multisite-identities-config`; a key the host leaves out keeps its default.

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `global_set_handle` | a global set handle | `uams_multisite_settings` | The global set that holds each site's identity. |
| `logo_container` | an asset container handle | `logos` | The asset container the site logos are stored in. |
| `header_logo_field` | a field handle | `global_header_logo` | The field on the identity global set that holds the header logo. |
| `footer_logo_field` | a field handle | `global_footer_logo` | The field on the identity global set that holds the footer logo. |
| `logo_raster_cache_directory` | a directory under the web root | `img/brand-raster` | Where the brand logo raster fallback caches its PNGs, and the URL path they are served from. |
| `logo_raster_height` | a positive integer | `50` | The height in pixels of a rasterized brand logo when the tag names none. |

## Identity blueprint

The add-on serves `resources/blueprints/globals/uams_multisite_settings.yaml` as the blueprint of the global set that `global_set_handle` names. A host's own `resources/blueprints/globals/<handle>.yaml` takes precedence, and saving the set's blueprint in the Control Panel's blueprint editor writes one; delete it to use the add-on's again. The blueprint still imports the host's `uamsweb_common_social` fieldset and its `uamsweb_common_identifiers.gtm_id` field, and keeps the `department_hub` and `post_settings` tabs until their owning add-ons take them over.

## Example

```php
// config/aether-multisite-identities.php
return [
    'global_set_handle' => 'uams_multisite_settings',
    'logo_container' => 'logos',
    'header_logo_field' => 'global_header_logo',
    'footer_logo_field' => 'global_footer_logo',
    'logo_raster_cache_directory' => 'img/brand-raster',
    'logo_raster_height' => 50,
];
```

## Site tree

`UAMSWeb\Aether\MultisiteIdentities\Support\SiteTreeCache::snapshot()` returns a `SiteTreeSnapshot` of every configured site: its parent, which is its localization origin in the global set `global_set_handle` names (a site with none is a root), and its `subject`, inherited from the origin when the site stores none. The snapshot answers `descendants()`, `isTier()`, `nearestTier()` and `covered()` for search.

The tree is cached forever under the key `multisite.search-site-tree`, the key the host application used before the move, with a fingerprint of the set's own file and each site's variables file, so an edited file rebuilds it on the next request. A global set save or delete, a variables save or delete, and a Stache clear or warm forget it. `SiteTreeCache` is bound `scoped`, so one request that resolves it from the container reads the cache once.

## Child sites

`UAMSWeb\Aether\MultisiteIdentities\Support\ChildSitesResolver::forSite('<handle>')` returns the handles of a site's direct children, in site order: the sites whose localization of the global set `global_set_handle` names has that site as its origin. The `child_sites` fieldtype is Statamic's `sites` fieldtype limited to the direct children of the site selected in the Control Panel's site selector. It saves what Statamic's `sites` fieldtype saves: the selected handle for a field with `max_items: 1`, as `aether-pages`' `child_site_link` blueprint sets, and the list of handles otherwise. A blueprint field of type `child_sites` loads it without further setup.

## Department hub audit

`php artisan multisite:audit-department-hubs` reports the Departmental News Hub sites whose `schema_subject` is empty. A site is a hub when its own localization of the global set `global_set_handle` names stores a `department_organization`. The command exits `1` and lists each hub site that has no `schema_subject`, so it can gate a pre-launch check. It also exits `1`, naming the set, when the global set `global_set_handle` names does not exist. It exits `0` when every hub site has one, and when no site is a hub, which it says.

## Schema logo URLs

`{{ get_schema_logo_urls }}` and `{{ get_schema_logo_urls site="<handle>" }}` return the site's logo URLs as a JSON array for a schema object's `logo`: the header and footer logos for a `root` site, the footer logo for a `major_entity` or `sub_entity` site, and `[]` for any other site or when nothing resolves. Paths are looked up in `logo_container`; missing assets, empty URLs and repeats are dropped, keeping the first.

## Footer logo owner

`{{ footer_logo }}` returns `handle`, `link` and `text` for the site whose footer logo the current site renders: the current site if it sets its own `footer_logo_field`, else the closest ancestor in the origin chain that does, else the top-most ancestor.

## Brand logo raster fallback

`{{ logo_raster_fallback :asset="logo" height="50" }}` returns a raster URL for the `<img>` fallback of a brand logo. An SVG asset is rasterized once through the Imagick extension and cached under `logo_raster_cache_directory`; later calls reuse the PNG. A raster asset, unreadable SVG contents and any rasterization failure, a missing Imagick extension included, return the asset's own URL, and no asset renders an empty string. Without a numeric `height` the PNG is `logo_raster_height` pixels tall.
