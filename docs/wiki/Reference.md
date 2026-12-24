The add-on's settings, read from `config/aether-multisite-identities.php`. Publish that file to the host with `php artisan vendor:publish --tag=aether-multisite-identities-config`; a key the host leaves out keeps its default.

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `global_set_handle` | a global set handle | `uams_multisite_settings` | The global set that holds each site's identity. |
| `logo_container` | an asset container handle | `logos` | The asset container the site logos are stored in. |
| `footer_logo_field` | a field handle | `global_footer_logo` | The field on the identity global set that holds the footer logo. |

## Identity blueprint

The add-on serves `resources/blueprints/globals/uams_multisite_settings.yaml` as the blueprint of the global set that `global_set_handle` names. A host's own `resources/blueprints/globals/<handle>.yaml` takes precedence, and saving the set's blueprint in the Control Panel's blueprint editor writes one; delete it to use the add-on's again. The blueprint still imports the host's `uamsweb_common_social` fieldset and its `uamsweb_common_identifiers.gtm_id` field, and keeps the `department_hub` and `post_settings` tabs until their owning add-ons take them over.

## Example

```php
// config/aether-multisite-identities.php
return [
    'global_set_handle' => 'uams_multisite_settings',
    'logo_container' => 'logos',
    'footer_logo_field' => 'global_footer_logo',
];
```
