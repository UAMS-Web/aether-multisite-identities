One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [A change to the add-on's identity blueprint does not show in the Control Panel](#a-change-to-the-add-ons-identity-blueprint-does-not-show-in-the-control-panel)
- [The department hub audit says the global set does not exist](#the-department-hub-audit-says-the-global-set-does-not-exist)
- [A site's footer shows its parent's logo](#a-sites-footer-shows-its-parents-logo)
- [`logo_raster_fallback` returns the SVG's own URL](#logo_raster_fallback-returns-the-svgs-own-url)
- [Fixed](#fixed)

## A change to the add-on's identity blueprint does not show in the Control Panel

The identity global set's fields in the Control Panel do not match the add-on's `resources/blueprints/globals/uams_multisite_settings.yaml` after an update.

**Cause:** the host keeps its own copy, `resources/blueprints/globals/<handle>.yaml`, which Statamic reads before the add-on's. Saving the set's blueprint in the Control Panel's blueprint editor writes one.

**Fix:** delete the host's copy to use the add-on's blueprint again, or carry the change into the copy by hand. See [Identity global set](Identity-global-set.md#where-the-blueprint-comes-from).

## The department hub audit says the global set does not exist

`php artisan multisite:audit-department-hubs` exits `1` and prints:

```text
The global set "uams_multisite_settings" that aether-multisite-identities.global_set_handle names does not exist.
```

**Cause:** no global set has the handle `global_set_handle` names, `uams_multisite_settings` unless the host's `config/aether-multisite-identities.php` says otherwise.

**Fix:** set `global_set_handle` to the handle of the host's identity global set. See [Configuration (README)](https://github.com/UAMS-Web/aether-multisite-identities#configuration).

## A site's footer shows its parent's logo

A site's footer renders another site's logo, and the footer link goes to that site.

**Cause:** the site does not set its own footer logo, so it renders the closest ancestor's, and `footer_logo` names that ancestor so the link matches the image. A logo group that was cleared, so that it is present but empty, counts as not set. A `non_entity` site cannot set one.

**Fix:** set the site's own footer logo in its localization of the identity global set, if its `subject` shows the field. See [Origin inheritance](Origin-inheritance.md#the-footer-logo).

## `logo_raster_fallback` returns the SVG's own URL

The `<img>` fallback of a brand logo points at the `.svg` file rather than a PNG under `logo_raster_cache_directory`.

**Cause:** the rasterization failed, and the tag returned the asset's own URL rather than nothing. The usual reason is a PHP without the Imagick extension; an SVG whose contents cannot be read does the same.

**Fix:** install and enable the Imagick extension for the PHP that serves the site, then reload the page; the PNG is written on the first request that rasterizes it. See [Reference](Reference.md#brand-logo-raster-fallback).

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.
