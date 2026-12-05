# Architecture

This plugin explores how multilingual content could work in WordPress core. It aims for the smallest model that core could ship and that plugins and AI tools can build on.

## Goals

- **Content first.** Translate posts, pages and custom post types. Strings, menus, terms and URLs come later.
- **No schema change.** Use existing tables and APIs, so the model can ship in a plugin today and move into core later.
- **No migration.** Existing content keeps working. A post without a language is in the site language.
- **Works with real-time collaboration (RTC).** Each translation is edited in its own collaboration room.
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

- **RTC.** Gutenberg syncs one Yjs document per entity (`postType/post:<id>`). One post per language means one room per language. Translators work in parallel without touching the source document, and nothing has to change in the sync model. Keeping several languages inside one document would mix them in one CRDT, make every edit reach every translator, and break `post_content` for everything that reads it.
- **Publishing.** Each language can be a draft, scheduled or published on its own.
- **Permissions.** `edit_post` on each post decides who can translate.
- **Themes, SEO and caches** keep working on single posts.

### Why taxonomies

- They use the existing term tables. Queries like "all posts in `es_ES`" or "the translations of post 12" are indexed joins, which `postmeta` lookups by value are not.
- A group term links any number of posts symmetrically. No post is the master copy, and no ID lists need to stay in sync.
- They are private (`public => false`, no UI, not in REST). The plugin's API is the only way to change them.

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

- `language` and `translations` fields on every translatable post type (`/wp/v2/posts/<id>`, `/wp/v2/pages/<id>`…). Both can be updated. The editor saves them with the post.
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
5. **Tracking changes in the source**: marking a translation as outdated when the source changes, ideally per block. A stable block identifier in the `metadata` attribute would let a translation know which source block each block comes from (`clientId` is not stored in `post_content`).
6. **Language switcher block**.
7. **Build step** for the editor script. It uses the `wp.*` globals for now.

## Open questions for core

- Should the post language become a column of `wp_posts` (as `post_locale`), or stay a taxonomy?
- Should `WPLANG` stay the default content language, or should content languages be separate from the admin language?
- How should the core RTC data model mark a language, if at all? A `language` property on the synced record would let collaborators see which language a room is in.
- Which REST namespace: `wp/v2` fields only, or a `wp/v2/translations` route?
