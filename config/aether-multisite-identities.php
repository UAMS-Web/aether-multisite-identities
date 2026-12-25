<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Aether Multisite Identities configuration
|--------------------------------------------------------------------------
|
| Statamic merges this file into the application's config under the add-on's
| handle, so `config('aether-multisite-identities.global_set_handle')` reads
| it. The host publishes it to its own `config/` directory with:
|
|     php artisan vendor:publish --tag=aether-multisite-identities-config
|
| A key the host leaves out keeps the default below.
|
*/

return [

    // The handle of the global set that holds each site's identity. Any global
    // set handle; the add-on reads every identity value from this one set.
    'global_set_handle' => 'uams_multisite_settings',

    // The handle of the asset container the site logos are stored in. Any asset
    // container handle.
    'logo_container' => 'logos',

    // The handle of the field on the identity global set that holds the header
    // logo. Any field handle in that set's blueprint.
    'header_logo_field' => 'global_header_logo',

    // The handle of the field on the identity global set that holds the footer
    // logo. Any field handle in that set's blueprint.
    'footer_logo_field' => 'global_footer_logo',

    // The directory, under the host's web root, that the brand logo raster
    // fallback writes its cached PNGs to, and the URL path they are served
    // from. Any relative directory the web server serves.
    'logo_raster_cache_directory' => 'img/brand-raster',

    // The height in pixels of a rasterized brand logo when the
    // {{ logo_raster_fallback }} tag names none. Any positive integer.
    'logo_raster_height' => 50,

];
