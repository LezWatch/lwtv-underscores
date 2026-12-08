# Data Architecture docs

The [Data Architecture](https://docs.lezwatchtv.com/admin/data-architecture/) pages on docs.lezwatchtv.com document every ACF field group, field, options page, term field group and taxonomy. Versions v01 to v25 were written by hand. From v26 the page is generated from the code:

```bash
wp lwtv docs data-architecture --since=<ref> --title=v26 --output=v26.md
```

The command is read-only. It writes Markdown to `--output`, or to stdout if you leave that out. Publishing to docs.lezwatchtv.com is still a manual step.

## Where the content comes from

| Part of the page | Source |
|---|---|
| Field groups, tabs, fields, sub-fields | `plugins/lwtv-plugin/acf-json/*.json` |
| Notes column | Facts from the field settings (taxonomy, appearance, links-to post types, choices, min/max, required, `Stored as Ymd` for date pickers), then the field's ACF **instructions** |
| Taxonomy Reference | The registered taxonomies on the four CPTs. Custom icons are read from where `group_lwtv_term_symbolicons` is shown. The Fields column lists the ACF taxonomy fields that save to that taxonomy. |
| Notes (New / Changed / Removed) | A diff of acf-json at `--since` against the working tree |
| Cross CPT Data | `Data_Architecture::CROSS_CPT`, kept by hand |
| Auto-populated meta | `Docs\Build\Meta_Registry::KEYS`, kept by hand and checked by a test (see below) |

To fix something on the page, fix it at the source. A wrong or missing note usually means the field's ACF instructions need rewriting.

## The changelog

`--since` takes any git ref: a release branch (`release/8.1.4`), `production`, or a commit. The repo doesn't use tags. It needs a git checkout, so run it on a dev site, not on production.

Fields are matched across all groups, so a field that moved to another group or tab is listed as **Changed** ("Moved from … to …", "Tab: … → …"), not as Removed plus New. A whole new or removed group gets one line with its leftover fields.

**Renames are never reported as fact.** A changed meta key means existing data stays under the old key unless someone migrated it. Possible renames go under **Possible renames (confirm before publishing)**:

- *same ACF field key*: ACF keeps a field's key when you rename it in its UI, so this is a strong hint.
- *the only removed and only new field of this type here*: a weak hint, from shape alone.

Before publishing, confirm each candidate (and check the data was migrated), or move it to Removed and New.

A field group file that wasn't valid JSON at the ref is left out of the comparison and named in the Notes. For example, `group_lwtv_chars_general.json` had curly quotes at `d983f7a0`. An invalid file in the working tree stops the command instead, because ACF can't load it either.

## Auto-populated meta

Meta the code writes itself, such as scores, counts and lookup IDs, isn't in acf-json. It's listed in `plugins/lwtv-plugin/php/docs/build/class-meta-registry.php`:

- `KEYS` are documented on the page, in an Auto-populated table under each post type. Keys on other post types (attachments) go under Other Auto-populated Meta. Each entry has its post types, a label, a one-line description and the class or command that writes it.
- `INTERNAL` keys are bookkeeping, such as lookup timestamps, name-match keys, Of the Day and Postiz state, and locks. They are acknowledged but not documented.

`MetaRegistryTest::test_every_written_meta_key_is_accounted_for` scans the plugin for `update_post_meta`, `add_post_meta`, `update_term_meta` and `add_term_meta` calls with a literal key. It fails, and CI with it, on any key that isn't an ACF field (or ACF's `_field` reference row), in `KEYS` or in `INTERNAL`. The failure names the file.

**When you add a meta write:** add the key to `KEYS` or `INTERNAL` in the same change. The test can't see keys written through a class constant (`self::META_CHECKED`) or built at runtime (`'lezshows_char_' . $title`), so add those by hand too. Two other tests stop a registry key from also being an ACF field, or from being in both lists.

## Code

The module follows the build → format → templates split:

- `plugins/lwtv-plugin/php/docs/build/class-acf-schema.php`: pure. Turns acf-json arrays and taxonomy registrations into the doc model.
- `plugins/lwtv-plugin/php/docs/build/class-acf-diff.php`: pure. The changelog and the rename candidates.
- `plugins/lwtv-plugin/php/docs/build/class-meta-registry.php`: pure. The auto-populated meta registry and the literal-key scanner.
- `plugins/lwtv-plugin/php/docs/format/class-markdown.php`: pure. Renders the model in the v25 layout.
- `plugins/lwtv-plugin/php/docs/class-data-architecture.php`: the edges. Reads the files, git (`proc_open` with an argv array, no shell) and the registered taxonomies.
- `plugins/lwtv-plugin/php/wp-cli/cli-docs.php`: the command.

Tests: `vendor/bin/phpunit tests/unit/Docs`. `AcfSchemaTest` also reads the committed acf-json, so restructuring a group in a way that breaks the model fails there.
