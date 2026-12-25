# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently relitigating a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `.claude/skills/decision-log/scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-10-14: Started from the add-on template (repository setup)

**Decision.** This repository started from `UAMS-Web/statamic-addon-template`. It starts with the template's copy of the synced files, which gets no updates until the repository is added to the sync in `UAMS-Web/uams-claude-skills`. It has no `LICENSE`, and `composer.json` has no `license` field.

**Why.** The template is itself a sync target (`UAMS-Web/uams-claude-skills#466`), so "Use this template" copies what its last sync left, and the first sync of the new repository brings those copies up to date. The license waits on the general decision from UAMS legal in `UAMS-Web/uams-statamic#261`.

**Rejected.** Copying a license from an existing add-on: legal has not decided which license applies.

**Companion.** `UAMS-Web/uams-statamic#261`.

## 2026-12-05: A template repository skips the wiki currency check (UAMS-Web/statamic-addon-template#134)

**Decision.** `publish-wiki.yml` runs `check-wiki-current.mjs` before publishing, except where `github.event.repository.is_template` is true.

**Why.** The template's `docs/wiki/` pages are skeletons that hold placeholder text on purpose, so the check would fail every publish there. A generated repository is not a template, so its copy of the workflow runs the check with no edit. If the field were ever absent from the event, the check would run, which fails the publish and leaves the wiki as it was.

**Rejected.** A condition on the repository name: a rename of the template's name through a generated repository's files could carry the skip into it. Filling in the skeletons so that they pass: the placeholder text is what an add-on replaces. Removing the step from the template's copy: the add-ons would not inherit it.

**Companion.** `UAMS-Web/statamic-addon-template#134`.

## 2026-12-14: The `statamic/cms` floor is `^6.43.2` (UAMS-Web/statamic-addon-template#197)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2`, as every repository of the organization does.

**Why.** `uams-web/patches-statamic-cms` pins an exact 6.43 release and the version in use is 6.43 or later. Under `^6.35`, only the `Compatibility (lowest statamic/cms)` job installed the older releases, resolving to the oldest one the constraint allowed; every other job and `composer.lock` ran 6.43.

**Rejected.** Keeping `^6.35`: it promised compatibility with 6.35 through 6.42, which only the lowest-version job installed and no site of the organization runs, while the patched and deployed releases are 6.43 or later.

**Companion.** `UAMS-Web/statamic-addon-template#197`.

## 2026-12-14: Pest also runs on Windows (UAMS-Web/statamic-addon-template#201)

**Decision.** The chain's `pest` job runs on `windows-latest` as well as `ubuntu-latest` (`windows-jobs: pest`). No job runs on macOS, and every other job stays on Linux. Add-ons already generated from the template keep their own workflow.

**Why.** Two failures of parallel Pest workers happen only on Windows (`UAMS-Web/aether-logo-list#89`, `UAMS-Web/aether-multisite-forms#126`), and Ubuntu cannot reproduce either.

**Rejected.** Linux only, which leaves both guards untested where they matter. Windows and macOS legs: no failure that only macOS shows is on record.

**Companion.** `UAMS-Web/statamic-addon-template#201`.

## 2026-12-23: Started `multisite-identities` from the add-on template (#1)

**Decision.** This repository started from `UAMS-Web/statamic-addon-template` at `1c96701`, with the namespace `UAMSWeb\Aether\MultisiteIdentities`, the package `uams-web/aether-multisite-identities` and the configuration handle `aether-multisite-identities`. The entries before this one came with the template and record decisions made there; they hold here because this repository carries the same files.

**Why.** The add-on lifecycle starts every add-on from the template, and every add-on in the Aether ecosystem sits under `UAMSWeb\Aether\`. The ticket names the namespace with no family level.

**Rejected.** Deleting the template's entries: they explain files this repository still carries, such as the wiki currency skip in `publish-wiki.yml`.

**Companion.** #1.

## 2026-12-25: The `child_sites` picker follows the edited site (#26)

**Decision.** The `child_sites` fieldtype offers the direct children of the site being edited, the `site` parameter the Control Panel's relationship selector sends with its index request, and offers nothing when that parameter names no configured site. It no longer reads `Site::selected()`.

**Why.** A Control Panel run on `statamic/cms` 6.45 showed the selector sending the edited localization (`site=health` while the site selector showed `default`), and the old picker then offered `default`'s child. `footer_logo` and `get_global` also anchor on the site being rendered and walk the origin chain, and an empty list is visible where a wrong one is not.

**Rejected.** Falling back to `Site::selected()` when the parameter is missing, which brings the cross-tree choice back whenever it is. Keeping the selector's site, which offers another tree's children whenever the selector and the edited localization differ.

**Companion.** #26.
