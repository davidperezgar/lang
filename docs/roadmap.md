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

## Storage of the translations

#2 stays open for discussion. Development goes ahead with one post for every language, after a [benchmark of several models](https://github.com/davidperezgar/lang-benchmark/pull/3).

- **One post ID.** The core fields hold the source language. Whatever does not change between languages is stored once.
- **Meta per language** for the title, the excerpt, the slug and any meta registered as `translatable`. Other meta is shared.
- **Block bindings** for the translations of the text of a block, and variants inside the content for the languages that need other blocks.
- **Index table** `post_locales`, with one row per post and language, for listings and translated slugs. It can be rebuilt from the posts.
- **Main cost:** the date is shared by every language, and `post_content` holds all of them.

The tasks below that depend on the storage are being reviewed against this model. See [architecture.md](architecture.md).

## F1 · Model and API (v0.2)

A data model that can be defended on make/core without relying on RTC. December 2026 to January 2027.

- [ ] #2 Decide: storage of languages and translations (building one post with meta, block bindings and an index meanwhile)
- [x] Status per language: a translation can be a draft
- [x] #75 Providers: other storages for the translations, and content without blocks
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

- [x] #11 Decide: default URL strategy
- [x] #12 Configurable URL strategy: directory, domain or none
- [x] #13 Rewrite rules, home_url() filter and language detection from the URL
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
