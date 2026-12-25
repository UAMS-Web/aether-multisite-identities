# Aether Multisite Identities

Per-site identity for a UAMS multisite Statamic install. Each site carries its own identity globals, and a child site inherits from its origin site. The add-on also ships the multisite tree helpers and the logo tags that read those globals.

The documentation is in the wiki, published from [`docs/wiki/`](docs/wiki/Home.md): how a site inherits its identity from its origin ([Origin inheritance](docs/wiki/Origin-inheritance.md)), what the identity global set holds ([Identity global set](docs/wiki/Identity-global-set.md)), and the [reference](docs/wiki/Reference.md) for every tag and command.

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

## What it provides

| Kind | Name | What it does |
| --- | --- | --- |
| Tag | [`{{ footer_logo }}`](docs/wiki/Reference.md#footer-logo-owner) | The site that owns the footer logo the current site renders: `handle`, `link` and `text`. |
| Tag | [`{{ get_global handle="<set>" var="<field>" site="<site>" }}`](docs/wiki/Reference.md#get_global) | A global set's field, or the whole localization, for the current site or a named one. |
| Tag | [`{{ global_origin handle="<set>" in="<site>" recursive="true" }}`](docs/wiki/Reference.md#global_origin) | A site's origin handle, or its ancestors up to the root-level brand. |
| Tag | [`{{ get_schema_logo_urls site="<site>" }}`](docs/wiki/Reference.md#schema-logo-urls) | A JSON array of a site's logo URLs for a schema object's `logo`. |
| Tag | [`{{ logo_raster_fallback :asset="<field>" height="<px>" }}`](docs/wiki/Reference.md#brand-logo-raster-fallback) | A cached PNG of an SVG logo for the `<img>` fallback of a `<picture>`. |
| Command | [`php artisan multisite:audit-department-hubs`](docs/wiki/Reference.md#department-hub-audit) | Lists the Departmental News Hub sites with no `schema_subject`, exiting `1` when there are any. |
| Fieldtype | [`child_sites`](docs/wiki/Reference.md#child-sites) | Statamic's `sites` fieldtype limited to the selected site's direct children. |
| Blueprint | [`uams_multisite_settings`](docs/wiki/Identity-global-set.md) | The identity global set's blueprint, served for the set `global_set_handle` names. |

The PHP entry points, `SiteTreeCache` and `ChildSitesResolver`, are on the [reference](docs/wiki/Reference.md#site-tree) page.

## Related add-ons

Each neighbor owns its own concern, and this add-on does not duplicate it:

- [`UAMS-Web/aether-seo`](https://github.com/UAMS-Web/aether-seo) owns the head tags, canonical URLs, meta robots, `robots.txt` and sitemaps. It reads `discourage_indexing` from this add-on's global set: while it is on for a site, it gives every page of that site `noindex, nofollow`.
- [`UAMS-Web/aether-schema`](https://github.com/UAMS-Web/aether-schema) owns structured data, the JSON-LD a page carries. This add-on supplies the logo URLs for a schema object's `logo` through `{{ get_schema_logo_urls }}`, and the set's `schema_subject` and `schema_website` fields hold the schema objects a site names.
- [`UAMS-Web/aether-search`](https://github.com/UAMS-Web/aether-search) owns the search page and its scopes. Its `SiteTree` contract decides which sites "This site" covers and which tier a site is offered; its default treats every site as flat. `SiteTreeSnapshot`'s `covered()` and `nearestTier()` answer the same questions from this add-on's site tree, for a host that binds the contract to them. This add-on binds nothing of `aether-search`'s.
- [`UAMS-Web/aether-multisite-forms`](https://github.com/UAMS-Web/aether-multisite-forms) owns per-site forms: site assignment, per-site overrides and site-separated submissions. This add-on has no form features. During a form-email render by `uams-web/aether-form-settings`, when that package is installed, `{{ global_origin }}` defaults to the site the form was submitted from.

## License

MIT. See [`LICENSE`](LICENSE).

## Development

Run `composer install`, then `npm ci`. Run `composer ci` and `npm run test:scripts` to check the package. The [submission checklist](docs/SUBMISSION.md) covers release and publication.
