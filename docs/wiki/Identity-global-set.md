The identity global set holds what makes each site of a multisite install itself: what kind of site it is, its logos, its contact details and the defaults its content inherits. Every site has its own localization of the one set, and a site's localization inherits from its origin, as [Origin inheritance](Origin-inheritance.md) describes. The set is the one `global_set_handle` names, `uams_multisite_settings` by default ([Configuration (README)](https://github.com/UAMS-Web/aether-multisite-identities#configuration)).

## Where the blueprint comes from

The add-on serves `resources/blueprints/globals/uams_multisite_settings.yaml` as the blueprint of the set `global_set_handle` names. A host that keeps its own `resources/blueprints/globals/<handle>.yaml` overrides it: Statamic reads the host's file first and falls back to the add-on's only when there is none. Saving the set's blueprint in the Control Panel's blueprint editor writes such a copy, which then hides every later change to the add-on's blueprint. Delete the host's copy to use the add-on's again.

The blueprint imports fields from `uams-web/aether-shared` (`aether-shared::` fieldsets, which Composer installs with the add-on) and, since v0.3.0, from the add-on's own `uamsweb_common_social` and `uamsweb_common_identifiers` fieldsets (`aether-multisite-identities::`). A host needs no fieldset for the set. Through v0.2.0 the host had to provide those two, and the set's form failed to open where it did not. The add-on's copies have the handles, defaults and labels of the UAMS site's fieldsets, so stored values stay valid there. A host whose own copy of either differs keeps its version in this set by copying the file to `resources/fieldsets/vendor/aether-multisite-identities/`, which Statamic reads in place of the add-on's.

## Which fields a site sees

The `subject` field decides which other fields a site's localization shows,. It is required and defaults to `sub_entity`. Its four values, with the meaning the field's own instructions give each:

| Value | Label | Meaning |
| --- | --- | --- |
| `root` | Root-Level Brand | The primary site of a distinct domain or top-level brand, such as uams.edu. It ends the ancestor chain for breadcrumbs. |
| `major_entity` | Major Entity | A core entity site within a root-level brand, such as a college or institute. |
| `sub_entity` | Sub-Entity | A smaller entity site under a major entity or a root-level brand, such as a department or a regional campus. |
| `non_entity` | Non-Entity | A conceptual or functional site, such as news or research, under any higher level. |

In the tables below, *Shown for* is the subjects a field appears for (*all* means it has no condition), and *Localizable* says whether each site keeps its own value. A field that is not localizable cannot be changed in a site's localization, which shows its origin's value.

## Tabs

### Template Settings (`template`)

| Field | Type | Shown for | Localizable |
| --- | --- | --- | --- |
| `subject` | radio | all | yes |

### Schema (`schema`)

| Field | Type | Shown for | Localizable |
| --- | --- | --- | --- |
| `schema_subject` | entries | all | yes |
| `schema_website` | entries | all | yes |

The [department hub audit](Reference.md#department-hub-audit) reads `schema_subject`.

### Departmental News Hub (`department_hub`)

| Field | Type | Shown for | Localizable |
| --- | --- | --- | --- |
| `department_organization` | entries | all | yes |
| `department_hub_page` | entries | all | yes |

A site whose own localization stores a `department_organization` is a Departmental News Hub. This tab stays in the blueprint until the add-on that owns hubs takes it over.

### Global Header (`global_header`)

| Field | Type | Shown for | Localizable |
| --- | --- | --- | --- |
| `global_header_logo` | logo group | `root` | yes |
| `global_header_site_name` | true/false | all | yes |
| `global_header_resource_navigation` | replicator | `root` | yes |
| `global_header_resource_navigation_icon` | replicator | `root` | yes |

`header_logo_field` names the header logo field, `global_header_logo` by default.

Each text link row of `global_header_resource_navigation` has a **Show in Mobile Menu** toggle (`show_in_mobile_menu`), off by default. The header hides the text links on narrow screens, and turning the toggle on lists that link below the main menu there. It is meant for the few links a phone visitor needs, such as MyChart. A row saved before the toggle existed reads as off. The add-on stores the choice, and the host application renders the links. The icon links and the footer links have no such toggle.

### Global Footer (`global_footer`)

| Field | Type | Shown for | Localizable |
| --- | --- | --- | --- |
| `global_footer_logo` | logo group | `root`, `major_entity`, `sub_entity` | yes |
| `global_footer_background_image` | assets | `root`, `major_entity`, `sub_entity` | yes |
| `tax_id` | text | `root`, `major_entity`, `sub_entity` | yes |
| `display_tax_id` | true/false | `root`, `major_entity`, `sub_entity` | yes |
| `footer_action_link` | link group (`aether-shared`) | `root`, `major_entity`, `sub_entity` | yes |
| `global_footer_resource_navigation` | replicator | `root` | yes |
| `global_footer_supplementary_resource_navigation` | replicator | `root`, `major_entity`, `sub_entity` | yes |

`footer_logo_field` names the footer logo field, `global_footer_logo` by default. A `non_entity` site cannot set one, so it always renders an ancestor's; see [Origin inheritance](Origin-inheritance.md#the-footer-logo).

### Primary Navigation (`primary_navigation`)

| Field | Type | Shown for | Localizable |
| --- | --- | --- | --- |
| `manual_primary_navigation` | toggle | all | no |

### Organization Information (`organization_information`)

| Field | Type | Shown for | Localizable |
| --- | --- | --- | --- |
| `founder` | entries | `root` | yes |
| `founding_date` | date | `root` | yes |
| `founding_location` | address | `root` | yes |

### Contact Information (`contact_information`)

| Field | Type | Shown for | Localizable |
| --- | --- | --- | --- |
| `street_address` | address | all | yes |
| `mailing_address` | address | all | yes |
| `physical_address` | replicator | `root`, `major_entity`, `sub_entity` | yes |
| `direct_contact` | replicator | `root`, `major_entity`, `sub_entity` | yes |
| `media_contact` | search index terms | `root` | no |

### Content Details (`content`)

| Field | Type | Shown for | Localizable |
| --- | --- | --- | --- |
| `copyright_holder` | text | `root` | yes |
| `copyright_holder_schema_object` | entries | `root` | yes |
| `copyright_year` | text | `root` | yes |
| `copyright_notice` | text | `root` | yes |
| `country_of_origin` | entries | all | yes |
| `accountable_person` | entries | all | no |
| `producer` | entries | all | no |
| `publisher` | entries | all | no |
| `source_organization` | entries | all | no |

### Posts Settings (`post_settings`)

| Field | Type | Shown for | Localizable |
| --- | --- | --- | --- |
| `boilerplate` | search index terms | all | yes |

This tab stays in the blueprint until the add-on that owns posts takes it over.

### Social Media (`social_media`)

| Field | Type | Shown for | Localizable |
| --- | --- | --- | --- |
| `social_facebook`, `social_x`, `social_instagram`, `social_youtube`, `social_linkedin`, `social_pinterest`, `social_bluesky`, `social_vimeo`, `social_mastodon`, `social_github` | from `aether-multisite-identities::uamsweb_common_social` | `root`, `major_entity`, `sub_entity` | yes |

### Google Tag Manager (`google_tag_manager`)

| Field | Type | Shown for | Localizable |
| --- | --- | --- | --- |
| `uamsweb_google_tag_manager_disable` | true/false | all | yes |
| `uamsweb_google_tag_manager_id` | from `aether-multisite-identities::uamsweb_common_identifiers.gtm_id` | while the field above is off | yes |

### Search Engine Visibility (`search_engine_visibility`)

| Field | Type | Shown for | Localizable |
| --- | --- | --- | --- |
| `discourage_indexing` | true/false | all | yes |

`UAMS-Web/aether-seo` reads `discourage_indexing` for the current site and, while it is on, gives every page of that site `noindex, nofollow`.
