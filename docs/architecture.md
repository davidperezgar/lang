# Architecture

This plugin explores how multilingual content could work in WordPress core. It aims for the smallest model that core could ship and that plugins and AI tools can build on.

## Goals

- **Content first.** Translate posts, pages and custom post types. Strings, menus, terms and URLs come later.
- **No schema change.** Use existing tables and APIs, so the model can ship in a plugin today and move into core later.
- **No migration.** Existing content keeps working. A post without a language is in the site language.
- **Fits collaborative editing.** The model does not depend on real-time collaboration (RTC), but works with it: each translation is edited in its own collaboration room.
- **Ready for automation.** Every action is available from PHP, the REST API and the Abilities API, so AI agents and MCP clients can use it.

## Data model

| Concept | Storage |
|---|---|
| Default language | The site language (`WPLANG`, Settings → General). |
| Other content languages | The `lang_languages` option: a list of WordPress locales (`es_ES`, `ca`, `de_DE_formal`). |
| Language of a post | A term in the private `wp_language` taxonomy. The term name is the locale. No term means the default language. |
| Translations | A term in the private `wp_translation_group` taxonomy. Posts that share the term are translations of each other. |

No new tables or columns: languages and groups are rows in the existing term tables.

```mermaid
erDiagram
  wp_options {
    string WPLANG "default language, e.g. en_US"
    array lang_languages "other languages, e.g. es_ES, ca"
  }
  wp_posts {
    bigint ID PK
    string post_type "post, page, CPT"
    string post_status "own status per language"
  }
  wp_term_relationships {
    bigint object_id FK "post ID"
    bigint term_taxonomy_id FK
  }
  wp_term_taxonomy {
    bigint term_taxonomy_id PK
    string taxonomy "wp_language or wp_translation_group"
  }
  wp_terms {
    bigint term_id PK
    string name "es_ES, or translation-uuid"
    string slug "es_es, or translation-uuid"
  }
  wp_posts ||--o{ wp_term_relationships : "0-1 language, 0-1 group"
  wp_term_taxonomy ||--o{ wp_term_relationships : "assigned to"
  wp_terms ||--|| wp_term_taxonomy : "is"
  wp_options ||--o{ wp_terms : "locales listed as"
```

Example: "Hello" in English and its Spanish translation "Hola". Each post has its own language term, and both share one group term.

```mermaid
flowchart TB
  hello["Post 23 · Hello<br/>published · /hello/"]
  hola["Post 24 · Hola<br/>published · /hola/"]
  group(["translation-3f2c…<br/>wp_translation_group"])
  en(["en_US<br/>wp_language"])
  es(["es_ES<br/>wp_language"])
  hello --> group
  hola --> group
  hello --> en
  hola --> es
```

Rules:

- A group holds at most one post per language.
- All posts in a group have the same post type.
- A group left with fewer than two posts is deleted.
- Trashed posts and auto-drafts are not listed as translations. Deleted posts leave their group.

### Why one post per language

Each translation is a normal post with its own ID, status, author, slug, revisions and permalink. This fits what WordPress already does:

- **Publishing.** Each language can be a draft, scheduled or published on its own.
- **Permissions.** `edit_post` on each post decides who can translate.
- **`post_content` stays one language.** Everything that reads it (themes, feeds, search, SEO plugins, the REST API, caches) keeps working on single posts without knowing about languages.
- **Revisions and workflows** are per language, so reviewing a translation does not touch the source.
- **Collaboration.** Collaborative editing works on one post at a time, so one post per language means one session per language and translators work in parallel without touching the source. See [Real-time collaboration](#real-time-collaboration).

### Why taxonomies

- **Queries.** They use the existing term tables. "All posts in `es_ES`" or "the translations of post 12" are indexed joins, which `postmeta` lookups by value are not. `WP_Query` already filters by them (`tax_query`), with the term and query caches core already has.
- **Symmetry.** A group term links any number of posts. No post is the master copy, and no ID lists need to stay in sync.
- **Existing APIs.** Assigning, reading, exporting (WXR) and importing terms work today, and the REST API exposes them on the post record.
- **No schema change.** A `post_locale` column would be faster to read but needs a core schema change and a migration; see [Open questions for core](#open-questions-for-core).
- They are not public and have no admin UI, but they are in REST (`show_in_rest`). That puts them on the post record the editor loads, which also makes them sync in collaborative editing (see below).

### Real-time collaboration

Real-time collaboration is not in core. It is developed as the [Real-Time Collaboration](https://github.com/WordPress/real-time-collaboration) plugin, which needs WordPress 7.1 and the Presence API plugin. Its design runs through the server: the editor sends edits to WordPress, which merges them (the intent-log engine) and keeps each post's session (a room, `postType/post:<id>`) in its own tables. The database stays the source of truth.

This plugin does not need RTC, and nothing above depends on it. It is written so that it keeps working when RTC is on. For a post, RTC syncs the core fields (title, excerpt, status, slug…), each registered meta key on its own, and the REST base of every taxonomy of the post type. Custom `register_rest_field()` fields are not synced.

So both relationships live in taxonomies that are on the post record:

- **Language** (`wp_language`). Changing it in one tab is an ordinary `editPost()` that every collaborator sees at once, and it is saved with the post.
- **Translation group** (`wp_translation_group`). Read-only from the editor. Posts join and leave groups only through the API (`lang_set_post_translations()`, `lang_create_translation()`), so a stale value synced from another tab can never break a group.

Writes are checked in `rest_pre_insert_{post_type}`, before core assigns the terms: one language per post, a site language, and no second post in the same language in a group (`409`). The group is dropped from the request. Terms cannot be created through REST: the taxonomies use a controller that refuses it.

Server-side term changes do not reach open rooms. RTC lets a writer outside the editor merge a change into an open room by saving with `base_seq`, but only for the post content. When a translation is created, the source post's group term is already set in the database, but the open editors still hold the old record. The editor that created it writes the new group and a `_lang_translations_rev` meta value into its own record, both synced, and every collaborator refetches the list of translations when that value changes. Edits made outside the editor (WP-CLI, an agent through the abilities) show up on the next load.

A plugin-owned table would need its own sync channel; taxonomies need none. If core later prefers a column or a table, the PHP and REST API stay the same.

The `wp_` prefix follows what Gutenberg did with `wp_template` and `wp_global_styles`: the names are the ones core would use. Registration is skipped if a taxonomy with that name already exists.

## API

PHP:

| Function | Purpose |
|---|---|
| `lang_get_languages()` / `lang_get_default_language()` | Site languages, the default first. |
| `lang_get_post_language( $post )` / `lang_set_post_language( $post, $locale )` | Language of a post. |
| `lang_get_post_translations( $post )` | `[ locale => post_id ]`, including the post. |
| `lang_get_post_translation( $post, $locale )` | One translation, or `null`. |
| `lang_set_post_translations( [ locale => post_id ] )` | Link posts. Removed posts are unlinked. |
| `lang_unlink_post_translation( $post )` | Unlink a post. It keeps its language. |
| `lang_create_translation( $post, $locale )` | Create a linked draft that starts as a copy of the source. |

Like `wp_insert_post()`, these functions do not check capabilities. The REST API and the abilities do.

REST:

- `wp_language` and `wp_translation_group` term IDs on every translatable post type (`/wp/v2/posts/<id>`, `/wp/v2/pages/<id>`…). The editor reads and writes these, so RTC syncs them. `wp_language` is writable, `wp_translation_group` is read-only.
- `language` (locale) and `translations` (`{ locale: post_id }`) fields, for clients that prefer locales to term IDs. Both can be updated.
- `POST /lang/v1/translations` with `{ post, locale }` creates a draft (`201`, or `409` if that language exists).

Abilities (WordPress 6.9+): `lang/get-languages`, `lang/get-translations`, `lang/create-translation`.

Hooks:

- `lang_translation_postarr` filters the new draft before it is saved. A translation service or the AI plugin's `ai/content-translation` ability can translate the copy here.
- `lang_translation_created` and `lang_translations_updated` fire after changes.
- `lang_languages`, `lang_default_language`, `lang_translatable_post_types`, `lang_switch_locale_on_singular` change the defaults.

## User interface

- **Settings → General → Content languages**: add or remove languages. Language packs are installed when needed.
- **Editor → post summary** (next to Status, Slug, Template…): a Language row opens a popover to change the language of the post. Below it, one row per other site language shows the translation and its status, or an "Add translation" button that creates a draft from the saved source and opens it.
- **Front end**: on a singular post, the locale switches to the post's language, `<html lang>` matches it, and `hreflang` links point to the published translations.

## Not in this first version

Each is a follow-up, kept out to keep this change reviewable:

1. **URLs and routing**: language prefixes (`/es/`), domains, or none. Today each translation has its own slug.
2. **Filtering queries by language**: archives, feeds and search still list every language.
3. **Terms, menus, patterns, template parts and media**.
4. **Strings in options and theme settings** (site title, tagline, global styles).
5. **Tracking changes in the source**: marking a translation as outdated when the source changes, ideally per block. A stable block identifier in the `metadata` attribute would let a translation know which source block each block comes from (`clientId` is not stored in `post_content`). The RTC plugin already gives every block a `metadata.syncId`; it is worth checking whether that identifier could serve here.
6. **Language switcher block**.
7. **Build step** for the editor script. It uses the `wp.*` globals for now.

## Open questions for core

- Should the post language become a column of `wp_posts` (as `post_locale`), or stay a taxonomy?
- Should `WPLANG` stay the default content language, or should content languages be separate from the admin language?
- Should RTC sync `register_rest_field()` fields, or should relationships always be taxonomies or core fields? This plugin relies on the taxonomy rule.
- Should RTC's way for writers outside the editor (`base_seq`) cover terms and meta too, not only content? Today a term change made on the server is only seen on the next load.
- Which REST namespace: `wp/v2` fields only, or a `wp/v2/translations` route?
