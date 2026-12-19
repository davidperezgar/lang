# Roadmap

Lang aims to reach **WordCamp Europe 2027 (Málaga, May 27–29)** as a feature plugin in beta on the wp.org directory, with a make/core post published and a merge proposal ready for a first core merge: the multilingual infrastructure (model, API, REST, query filtering), without UI.

Dates are estimates. Running F3 with F4, and F5 with F6, in parallel needs at least two contributors. Each phase is a GitHub milestone, and each task an issue.

| Phase | When | Checkpoint |
| --- | --- | --- |
| [F1 · Model and API (v0.2)](https://github.com/davidperezgar/lang/milestone/1) | December 2026 to January 2027 | make/core post |
| [F2 · URLs, routing and SEO (v0.3)](https://github.com/davidperezgar/lang/milestone/2) | February to mid-March 2027 | Beta on wp.org |
| [F3 · Rest of the content (v0.4)](https://github.com/davidperezgar/lang/milestone/3) | Mid-March to April 2027 |  |
| [F4 · Strings (v0.5)](https://github.com/davidperezgar/lang/milestone/4) | Mid-March to April 2027, in parallel with F3 |  |
| [F5 · Editor workflow (v0.6)](https://github.com/davidperezgar/lang/milestone/5) | April to mid-May 2027 |  |
| [F6 · Migration (v0.7)](https://github.com/davidperezgar/lang/milestone/6) | April to mid-May 2027, in parallel with F5 | Merge proposal the week before WCEU |
| [WordCamp Europe 2027](https://github.com/davidperezgar/lang/milestone/7) | Málaga, May 27–29, 2027 | Talk, demo and Contributor Day |
| [After WCEU](https://github.com/davidperezgar/lang/milestone/8) | Second half of 2027 |  |

## Why WCEU and not earlier

Phase 4 of the Gutenberg roadmap (multilingual) has no date or team yet, and real-time collaboration was pulled from WordPress 7.0. A working feature plugin, a benchmark and a migration path are the strongest way to open the discussion. See [architecture.md](architecture.md) for the data model.

## Storage of the post language

#2 and #3 stay open for discussion, but development goes ahead with a `post_locale` column in `wp_posts`. The [benchmark (#44)](https://github.com/davidperezgar/lang/pull/44) is the reason: at 500,000 posts without a persistent object cache, a language listing takes 344 ms with `tax_query` and 35 ms with an indexed `post_locale` column. All code still reads and writes the language through one storage layer, so the taxonomy stays available if the discussion or plugin review goes the other way.

- **Interface** `Lang_Language_Storage`: get and set a post's language, the query clauses for one language, priming a list of posts, counts per language and status, and a batch backfill.
- **Implementations** `Lang_Language_Storage_Taxonomy` (the v0.1 code, moved) and `Lang_Language_Storage_Column`. A filterable `LANG_STORAGE` constant picks one. The default is the column; the taxonomy is the fallback.
- **Translation groups** stay in the `wp_translation_group` taxonomy on both paths. Group lookups are fast either way, so only the language varies.
- **Unchanged:** the `lang_*` API, REST fields and abilities. CI runs the PHPUnit suite once per implementation.
- **Every post stores a language**, the default one too, on both paths. That removes the slow `NOT EXISTS` case.

Everything else in this roadmap only calls the API, so it does not depend on the storage. What each implementation needs:

| | Column (default) | Taxonomy (fallback) |
| --- | --- | --- |
| Storage | `post_locale` column in `wp_posts`, index on `(post_type, post_status, post_locale, post_date, ID)` | `wp_language` term on every post |
| Install and uninstall | Add the column with `dbDelta()` on activation, per site on multisite. Drop it on uninstall | Nothing new |
| Backfill | Fill `post_locale` in batches (WP-CLI and cron) | Assign the default-language term to posts without one |
| Queries | `posts_where` clause on the indexed column | `tax_query`, with a custom `update_count_callback` so saves do not recount terms |
| Editor and RTC | RTC does not sync custom REST fields: mirror the value in registered post meta until core adds the field | As today: the term is on the post record and RTC syncs it |
| Main risk | Plugin review and hosts may push back on altering a core table | Slow listings on large sites without a persistent object cache |

**Fallback deadline:** if #2 ends with the taxonomy, or the column is not accepted for the wp.org directory, switch the default to the taxonomy before the beta (mid-March 2027). After that, beta sites would need a storage migration.

## F1 · Model and API (v0.2)

A data model that can be defended on make/core without relying on RTC. December 2026 to January 2027.

- [ ] #2 Decide: post language as taxonomy or post_locale column (building the column meanwhile)
- [ ] #45 Storage layer for the post language: taxonomy and column
- [ ] Store a language on every post, with a backfill command
- [ ] #3 Decide: default content language separate from WPLANG
- [ ] #4 Rewrite the case for taxonomies in architecture.md without relying on RTC
- [ ] #5 Filter queries by language
- [ ] #6 Prime language and group terms in loops
- [ ] #7 Benchmark with 100,000 posts and 5 languages
- [ ] #8 WP-CLI commands
- [ ] #9 Build step for the editor script
- [ ] #10 Write the make/core post: Exploring multilingual content in core

## F2 · URLs, routing and SEO (v0.3)

A multilingual site that is indexed correctly without an SEO plugin. February to mid-March 2027.

- [ ] #11 Decide: default URL strategy
- [ ] #12 Configurable URL strategy: directory, domain or none
- [ ] #13 Rewrite rules, home_url() filter and language detection from the URL
- [ ] #14 Complete hreflang with x-default and canonical per language
- [ ] #15 Core sitemaps and feeds per language
- [ ] #16 Language switcher block
- [ ] #17 Optional Accept-Language redirect, off by default
- [ ] #18 Publish the beta in the wp.org plugin directory

## F3 · Rest of the content (v0.4)

Translate everything users write on the site, not only posts. Mid-March to April 2027.

- [ ] #19 Translate navigation, templates, template parts and synced patterns
- [ ] #20 Term language and translations
- [ ] #21 Decide: shared or duplicated media
- [ ] #22 Translatable attachment metadata

## F4 · Strings (v0.5)

Translate loose texts such as the site title without a system parallel to gettext. Mid-March to April 2027, in parallel with F3.

- [ ] #23 Translatable settings via register_setting()
- [ ] #24 Enable translatable blogname and blogdescription

## F5 · Editor workflow (v0.6)

Comfortable translating in the editor. April to mid-May 2027.

- [ ] #25 Integrate the AI plugin's Content Translation
- [ ] #26 Language column, filter and bulk actions in post lists
- [ ] #27 Site Editor support

## F6 · Migration (v0.7)

Moving from an existing multilingual plugin is one command. April to mid-May 2027, in parallel with F5.

- [ ] #28 Migrator for the taxonomy model: one post per language, linked by terms
- [ ] #29 Migrator for the custom-table model: one post per language, linked in a translations table
- [ ] #30 Importer for the multisite model: one site per language
- [ ] #31 Migration test bed with real anonymized site exports

## WordCamp Europe 2027

Present the feature plugin and the merge proposal. Málaga, May 27–29, 2027.

- [ ] #32 Code freeze two weeks before WCEU
- [ ] #33 Merge proposal: Multilingual infrastructure
- [ ] #34 Talk or demo at WCEU 2027
- [ ] #35 Contributor Day table: testing and migrations

## After WCEU

Work deferred to keep the WCEU date. Second half of 2027.

- [ ] #36 Stable per-block identifier to map source and translated blocks
- [ ] #37 Mark translations outdated per block and side-by-side view
- [ ] #38 Check compatibility with the RTC engine core chooses
- [ ] #39 Importer for the output model: one post, translated on output
- [ ] #40 Second merge: editor UI and URLs via the Gutenberg plugin

## Other open decisions

These are not blocking yet and have no issue:

| Decision | Recommendation | Alternative |
| --- | --- | --- |
| Scope of the first merge | Infrastructure only (model, API, REST, queries), no UI | Everything at once: more impact, much more to review |
| API prefix | `lang_*` in the plugin, `wp_*` only at merge | `wp_*` now: less work later, risk of colliding with core |
| Project home | This repository until there is a core co-lead, then the WordPress GitHub organization | Move now: more visibility, less control over pace |
