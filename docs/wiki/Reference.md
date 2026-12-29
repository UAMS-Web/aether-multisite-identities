Every tag, command, fieldtype and PHP entry point the add-on registers. The configuration keys are listed under [Configuration (README)](https://github.com/UAMS-Web/aether-multisite-identities#configuration); the fields the tags read are on [Identity global set](Identity-global-set.md). Each Antlers example below is copied from a passing test, named beside it.

- Tags: [`footer_logo`](#footer-logo-owner), [`get_global`](#get_global), [`global_origin`](#global_origin), [`get_schema_logo_urls`](#schema-logo-urls), [`logo_raster_fallback`](#brand-logo-raster-fallback)
- Command: [`multisite:audit-department-hubs`](#department-hub-audit)
- Fieldtype: [`child_sites`](#child-sites)
- PHP: [`SiteTreeCache`](#site-tree), [`ChildSitesResolver`](#child-sites)

The tags also run in Antlers stored in content, such as a schema template: the add-on adds them to `statamic.antlers.allowedContentTags` when it boots and keeps the entries the host lists. That includes `get_global`, which reads any global set by its handle, so anyone who can write Antlers in content can read any global set with it. To block a tag in content, list its name followed by `:*`, such as `get_global:*`, in `statamic.antlers.guardedContentTags`.

## Footer logo owner

`{{ footer_logo }}` returns `handle`, `link` and `text` for the site that owns the footer logo the current site renders: the current site if it sets its own `footer_logo_field`, else the closest ancestor in the origin chain that does, else the top-most ancestor. A value present but empty does not count as setting a logo. An owner handle that no longer names a configured site falls back to the current site. It takes no parameters.

| Variable | Value |
| --- | --- |
| `handle` | the owner site's handle |
| `link` | the owner site's absolute URL |
| `text` | the owner site's name |

```antlers
{{ $footer_logo = {footer_logo} }}{{ $footer_logo:handle }}|{{ $footer_logo:link }}|{{ $footer_logo:text }}
```

From `tests/Integration/FooterLogoTagTest.php`. [Origin inheritance](Origin-inheritance.md#the-footer-logo) works it through for each kind of site.

## get_global

`{{ get_global }}` reads the identity global set, or any global set, for the current site or a named one.

| Parameter | Value | Default | Effect |
| --- | --- | --- | --- |
| `handle` | a global set handle | none, required | The set to read. Without it the tag returns nothing. |
| `var` | a field handle | none | The field to return. Without it the tag returns the whole localization, for use as a tag pair. |
| `site` | a site handle | the current site | The site whose localization is read. |

A field whose blueprint config sets `antlers: true` is parsed as Antlers before it is returned; any other field is returned as stored. A set that does not exist returns nothing with `var`, and an empty array without it.

```antlers
{{ get_global handle="uams_multisite_settings" var="copyright_notice" }}
{{ get_global handle="uams_multisite_settings" var="subject" site="health" }}
```

From `tests/Integration/GetGlobalTagTest.php` and `tests/Integration/DocumentedExampleTest.php`.

## global_origin

`{{ global_origin }}` names a site's origin in a global set, or lists its ancestors.

| Parameter | Value | Default | Effect |
| --- | --- | --- | --- |
| `handle` | a global set handle | none, required | The set whose origins are read. Without it the tag returns `''`, or `[]` with `recursive`. |
| `in` | a site handle | the current site | The site to start from. |
| `recursive` | `true` or `false` | `false` | `false` returns the immediate origin's handle; `true` returns the ancestors instead. |

With `recursive="true"` the tag returns one item per ancestor, from the outermost in, ending at the first whose `subject` is `root`; a site that is itself a `root` returns `[]`. Each item has `title` (the site's name), `url` (its absolute URL) and `subject`.

During a form-email render by `uams-web/aether-form-settings`, the default site is the one the form was submitted from rather than the site rendering the email. That package is suggested, not required: without it the default is always the current site.

```antlers
{{ global_origin handle="uams_multisite_settings" }}
{{ global_origin handle="uams_multisite_settings" recursive="true" }}{{ title }} ({{ subject }}); {{ /global_origin }}
```

From `tests/Integration/GlobalOriginTagTest.php` and `tests/Integration/DocumentedExampleTest.php`.

## Schema logo URLs

`{{ get_schema_logo_urls }}` returns a JSON array of logo URLs, such as `["https://cdn.test/footer.svg"]`, for a schema object's `logo` property. It reads the site's `subject` from the global set `global_set_handle` names: a `root` site lists its header and footer logos (`header_logo_field`, `footer_logo_field`), a `major_entity` or `sub_entity` site its footer logo, and any other site nothing. Each path in a logo group, at any depth, is looked up in the `logo_container` container and resolved to the asset's absolute URL, or its relative URL when there is none; a path with no asset, an empty URL and a repeated URL are dropped, keeping the first. With nothing to list, or no global set, it returns `[]`.

| Parameter | Value | Default | Effect |
| --- | --- | --- | --- |
| `site` | a site handle | the current site | The site whose logos are listed. |

```antlers
{{ get_schema_logo_urls }}
```

From `tests/Integration/GetSchemaLogoUrlsTagTest.php`. `UAMS-Web/aether-schema` owns the JSON-LD the URLs go into.

## Brand logo raster fallback

`{{ logo_raster_fallback }}` returns a raster URL for the `<img>` fallback of a brand logo `<picture>`. An SVG asset is rasterized once, through the Imagick extension, to a PNG of the requested height, which is cached under `logo_raster_cache_directory` in the host's web root and returned as `/<directory>/<hash>.png`; later calls reuse the file. An asset that is already raster, an SVG whose contents cannot be read, and any rasterization failure (Imagick not installed included) return the asset's own URL. Statamic's `{{ glide }}` tag cannot do this, because Glide rejects SVG.

| Parameter | Value | Default | Effect |
| --- | --- | --- | --- |
| `asset` | an asset, or a field value or list holding one | none | The logo. A list gives its first asset. Without an asset the tag renders an empty string. |
| `height` | a number of pixels | `logo_raster_height` | The PNG's height. A value that is not numeric uses the default. |

```antlers
{{ logo_raster_fallback :asset="logo" height="50" }}
```

From `tests/Integration/LogoRasterFallbackTagTest.php`.

## Department hub audit

`php artisan multisite:audit-department-hubs` reports the Departmental News Hub sites whose `schema_subject` is empty. A site is a hub when its own localization of the global set `global_set_handle` names stores a `department_organization`. It takes no arguments or options.

| Exit status | When |
| --- | --- |
| `0` | Every hub site has a `schema_subject`, or no site is a hub, which it says. |
| `1` | It lists each hub site that has no `schema_subject`, so it can gate a pre-launch check. |
| `1` | The global set `global_set_handle` names does not exist, which it names. |

## Child sites

The `child_sites` fieldtype is Statamic's `sites` fieldtype limited to the direct children of the site being edited: the localization open in the editor, which the Control Panel's relationship selector sends as `site`. The site selector at the top of the Control Panel does not change the choice; editing the `health` localization offers `health`'s children whichever site the selector shows. When the request names no configured site the picker offers nothing, rather than another site's children. It saves what Statamic's `sites` fieldtype saves: the selected handle for a field with `max_items: 1`, as `aether-pages`' `child_site_link` blueprint sets, and the list of handles otherwise. A blueprint field of type `child_sites` loads it without further setup.

From PHP, `app(\UAMSWeb\Aether\MultisiteIdentities\Support\ChildSitesResolver::class)->forSite('<handle>')` returns the handles of a site's direct children, in site order: the sites whose localization of the global set `global_set_handle` names has that site as its origin.

## Site tree

`app(\UAMSWeb\Aether\MultisiteIdentities\Support\SiteTreeCache::class)->snapshot()` returns a `SiteTreeSnapshot` of every configured site: its parent, which is its localization origin in the global set `global_set_handle` names (a site with none is a root), and its `subject`, inherited from the origin when the site stores none. The snapshot answers `descendants()`, `isTier()`, `nearestTier()` and `covered()`.

The tree is cached forever under the key `multisite.search-site-tree`, the key the host application used before the move, with a fingerprint of the set's own file and each site's variables file, so an edited file rebuilds it on the next request. A global set save or delete, a variables save or delete, and a Stache clear or warm forget it. `SiteTreeCache` is bound `scoped`, so one request that resolves it from the container reads the cache once.
