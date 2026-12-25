How a site's identity comes from its parent site, and what the add-on's tags render for each kind of site. It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-multisite-identities#installation)) in a multisite install with the identity global set described in [Identity global set](Identity-global-set.md).

## The origin is the parent

Each site has its own localization of the identity global set, and each localization except the top one names another site's localization as its **origin**. The origin is the site's parent: the add-on reads the whole site tree from those origins, and a site whose localization has no origin is a root.

A localization inherits from its origin: a field the site does not set reads the origin's value, and the origin's in turn reads its own origin's, up to the root. Setting a value in a site's localization overrides what it would inherit. So a site states only what makes it different from its parent.

## A worked example

Four sites, one of each `subject`, each the origin of the next:

| Site | Name | `subject` | Origin | Sets its own `global_footer_logo` |
| --- | --- | --- | --- | --- |
| `default` | UAMS | `root` | none | yes |
| `health` | UAMS Health | `major_entity` | `default` | yes |
| `health_neonatal` | Neonatal Care | `sub_entity` | `health` | no |
| `health_neonatal_events` | Neonatal Care Events | `non_entity` | `health_neonatal` | no, and cannot: the field is hidden for a `non_entity` |

Every example on this page is rendered for these sites by `tests/Integration/DocumentedExampleTest.php`, which fails when an output shown here changes.

### The footer logo

A site renders the footer logo of the site that **owns** it: the current site if it sets its own `global_footer_logo`, else the closest ancestor in the origin chain that does, else the top-most ancestor. A value that is present but empty, such as a cleared logo group, does not count as setting one.

The `footer_logo` tag names that owner, so a footer's link and its accessible name can match the image:

```antlers
{{ footer_logo }}{{ handle }}{{ /footer_logo }}
```

| Current site | Renders | Why |
| --- | --- | --- |
| `default` | `default` | it sets its own logo |
| `health` | `health` | it sets its own logo, so the root's is not used |
| `health_neonatal` | `health` | it sets none, and `health` is the closest ancestor that does |
| `health_neonatal_events` | `health` | it sets none, `health_neonatal` sets none, and `health` does |

The footer's link and its text, read the way a footer partial reads them, on `health_neonatal_events`:

```antlers
{{ $footer_logo = {footer_logo} }}<a href="{{ $footer_logo:link }}">{{ $footer_logo:text }}</a>
```

```html
<a href="https://www.example.test/health">UAMS Health</a>
```

`link` is the owner's absolute URL and `text` its name. If the owner's handle no longer names a configured site, the tag falls back to the current site.

### Reading a value for one site

`get_global` reads one field of a site's localization, inherited values included. Without `site` it reads the current site's; on `health_neonatal_events`:

```antlers
{{ get_global handle="uams_multisite_settings" var="subject" }}
{{ get_global handle="uams_multisite_settings" var="subject" site="health" }}
```

The first renders `non_entity` and the second `major_entity`.

### Walking up the chain

`global_origin` names the current site's origin. On `health_neonatal_events`:

```antlers
{{ global_origin handle="uams_multisite_settings" }}
```

renders `health_neonatal`. With `recursive="true"` it lists the ancestors instead, from the outermost in, stopping at the first `root`, which suits breadcrumbs:

```antlers
{{ global_origin handle="uams_multisite_settings" recursive="true" }}{{ title }} ({{ subject }}); {{ /global_origin }}
```

On `health_neonatal_events` that renders `UAMS (root); UAMS Health (major_entity); Neonatal Care (sub_entity);`. On `default`, a `root`, the tag returns an empty list: a root has no ancestors.

## Go further

- [Reference](Reference.md): every tag, the command, the fieldtype and the PHP classes, with their parameters.
- [Identity global set](Identity-global-set.md): which fields each `subject` shows.
