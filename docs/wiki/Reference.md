The add-on's settings, read from `config/aether-multisite-identities.php`. Publish that file to the host with `php artisan vendor:publish --tag=aether-multisite-identities-config`; a key the host leaves out keeps its default.

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `global_set_handle` | a global set handle | `uams_multisite_settings` | The global set that holds each site's identity. |
| `logo_container` | an asset container handle | `logos` | The asset container the site logos are stored in. |
| `footer_logo_field` | a field handle | `global_footer_logo` | The field on the identity global set that holds the footer logo. |

## Example

```php
// config/aether-multisite-identities.php
return [
    'global_set_handle' => 'uams_multisite_settings',
    'logo_container' => 'logos',
    'footer_logo_field' => 'global_footer_logo',
];
```
