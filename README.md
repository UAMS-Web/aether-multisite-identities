# Aether Multisite Identities

Per-site identity for a UAMS multisite Statamic install. Each site carries its own identity globals, and a child site inherits from its origin site. The add-on also ships the multisite tree helpers and the logo tags that read those globals.

The add-on is being moved here from the UAMS Statamic site; until that work lands, this repository holds only the scaffold.

## Requirements

PHP 8.4 or later and Statamic 6.43.2 or later.

## Installation

From your Statamic project, install the release with Composer:

```bash
composer require uams-web/aether-multisite-identities
```

For local development, [connect the checkout to a Statamic host](docs/DEVELOPMENT.md) and require its development version from that host:

```bash
composer require uams-web/aether-multisite-identities:@dev
```

## Configuration

Publish the configuration file to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-multisite-identities-config
```

| Key | Default | Effect |
| --- | --- | --- |
| `global_set_handle` | `uams_multisite_settings` | The global set that holds each site's identity. |
| `logo_container` | `logos` | The asset container the site logos are stored in. |
| `header_logo_field` | `global_header_logo` | The field on the identity global set that holds the header logo. |
| `footer_logo_field` | `global_footer_logo` | The field on the identity global set that holds the footer logo. |
| `logo_raster_cache_directory` | `img/brand-raster` | The directory under the web root that the brand logo raster fallback caches its PNGs in, and the URL path they are served from. |
| `logo_raster_height` | `50` | The height in pixels of a rasterized brand logo when the tag names none. |

A key the host leaves out keeps its default.

## Identity blueprint

The add-on ships the blueprint of the identity global set, `resources/blueprints/globals/uams_multisite_settings.yaml`, and serves it for the set that `global_set_handle` names. A host that keeps its own `resources/blueprints/globals/<handle>.yaml` overrides it: Statamic reads the host's file first and falls back to the add-on's only when there is none. Saving the set's blueprint in the Control Panel's blueprint editor writes such a copy, which then hides every later change to the add-on's blueprint. Delete the host's copy to use the add-on's again.

The blueprint imports two fieldsets the host still provides, `uamsweb_common_social` and the `gtm_id` field of `uamsweb_common_identifiers`, until a shared add-on serves them ([UAMS-Web/aether-shared#154](https://github.com/UAMS-Web/aether-shared/issues/154)). Its `department_hub` and `post_settings` tabs stay in this blueprint until the add-ons that own those features take them over.

## Site tree

`UAMSWeb\Aether\MultisiteIdentities\Support\SiteTreeCache::snapshot()` returns a `SiteTreeSnapshot` of every configured site: its parent, which is its localization origin in the global set `global_set_handle` names (a site with none is a root), and its `subject`, inherited from the origin when the site stores none. The snapshot answers `descendants()`, `isTier()`, `nearestTier()` and `covered()` for search.

The tree is cached forever under the key `multisite.search-site-tree`, the key the host application used before the move, with a fingerprint of the set's own file and each site's variables file, so an edited file rebuilds it on the next request. A global set save or delete, a variables save or delete, and a Stache clear or warm forget it. `SiteTreeCache` is bound `scoped`, so one request that resolves it from the container reads the cache once.

## Child sites

`UAMSWeb\Aether\MultisiteIdentities\Support\ChildSitesResolver::forSite('<handle>')` returns the handles of a site's direct children, in site order: the sites whose localization of the global set `global_set_handle` names has that site as its origin. The `child_sites` fieldtype is Statamic's `sites` fieldtype limited to the direct children of the site selected in the Control Panel's site selector. It saves what Statamic's `sites` fieldtype saves: the selected handle for a field with `max_items: 1`, as `aether-pages`' `child_site_link` blueprint sets, and the list of handles otherwise. A blueprint field of type `child_sites` loads it without further setup.

## Department hub audit

`php artisan multisite:audit-department-hubs` reports the Departmental News Hub sites whose `schema_subject` is empty. A site is a hub when its own localization of the global set `global_set_handle` names stores a `department_organization`. The command exits `1` and lists each hub site that has no `schema_subject`, so it can gate a pre-launch check. It also exits `1`, naming the set, when the global set `global_set_handle` names does not exist. It exits `0` when every hub site has one, and when no site is a hub, which it says.

## Schema logo URLs

`{{ get_schema_logo_urls }}` returns a JSON array of logo URLs, such as `["https://example.test/assets/logos/footer.svg"]`, for a schema object's `logo` property. It reads the site's `subject` from the global set `global_set_handle` names: a `root` site lists its header and footer logos (`header_logo_field`, `footer_logo_field`), a `major_entity` or `sub_entity` site its footer logo, and any other site nothing. Each path in a logo group, at any depth, is looked up in the `logo_container` container and resolved to the asset's absolute URL, or its relative URL when there is none; a path with no asset, an empty URL and a repeated URL are dropped, keeping the first. `site="<handle>"` reads that site instead of the current one. With nothing to list, or no global set, it returns `[]`. `UAMS-Web/aether-schema` owns the JSON-LD the URLs go into.

## Footer logo owner

`{{ footer_logo }}` returns `handle`, `link` and `text` for the site that owns the footer logo the current site renders. The `footer_logo_field` field on the identity global set is localizable, so a site without its own logo inherits the closest ancestor's; the tag names that same site, so the footer link and its accessible name match the image. The owner is the current site if it sets its own logo, else the closest ancestor in the origin chain that does, else the top-most ancestor. A value present but empty does not count as setting a logo, and an owner handle that no longer names a configured site falls back to the current site.

## Brand logo raster fallback

`{{ logo_raster_fallback :asset="logo" height="50" }}` returns a raster URL for the `<img>` fallback of a brand logo `<picture>`. An SVG asset is rasterized once, through the Imagick extension, to a PNG of the requested height, which is cached under `logo_raster_cache_directory` in the host's web root and returned as `/<directory>/<hash>.png`; later calls reuse the file. An asset that is already raster, an SVG whose contents cannot be read, and any rasterization failure (Imagick not installed included) return the asset's own URL. No asset renders an empty string. Without a numeric `height` the PNG is `logo_raster_height` pixels tall. Statamic's `{{ glide }}` tag cannot do this, because Glide rejects SVG.

## License

MIT. See [`LICENSE`](LICENSE).

## Development

Run `composer install`, then `npm ci`. Run `composer ci` and `npm run test:scripts` to check the package. The [submission checklist](docs/SUBMISSION.md) covers release and publication.
