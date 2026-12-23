# Architecture

This plugin explores how multilingual content could work in WordPress core. It aims for the smallest model that core could ship and that plugins and AI tools can build on.

The model is open for discussion. This document describes the one the plugin implements now, why, and what it costs.

## Goals

- **Content first.** Translate posts, pages and custom post types. Strings, menus, terms and language prefixes in URLs come later.
- **One post, one ID.** Every language of a post shares its ID. What does not change between languages is stored once.
- **Existing APIs for the content.** Translations live in registered post meta and in blocks. The only new table is an index that can be rebuilt from them.
- **No manual migration.** Existing posts are in the site language, with nothing to convert.
- **Ready for automation.** Every action is available from PHP, the REST API and the Abilities API, so AI agents and MCP clients can use it.

## Data model

| Concept | Storage |
|---|---|
| Default language | The site language (`WPLANG`, Settings → General). |
| Other content languages | The `lang_languages` option: a list of WordPress locales (`es_ES`, `ca`, `de_DE_formal`). |
| Source language of a post | The `_lang_language` post meta. Posts without it are in the language that the site had when the plugin was installed (`lang_fallback_language` option). |
| Title, excerpt and slug | The core fields hold the source language. Each translation is a post meta: `_lang_es_ES_post_title`, `_lang_es_ES_post_excerpt`, `_lang_es_ES_post_name`. |
| Content | `post_content`. Blocks are shared, except the ones inside `lang/variants`, with one variant per language. |
| Other post meta | Shared by every language, unless it is registered as `translatable`. Then `_lang_es_ES_{key}`. |
| Languages of each post | The `post_locales` table: an index with one row per post and language. |

Everything else belongs to the post and is shared: type, status, date, author, parent, order, template, terms, featured image, comments and password.

```mermaid
erDiagram
  wp_posts {
    bigint ID PK
    string post_title "source language"
    string post_name "source language"
    text post_content "shared blocks and variants"
    string post_status "shared"
  }
  wp_postmeta {
    bigint post_id FK
    string meta_key "_lang_es_ES_post_title"
    text meta_value "Hola"
  }
  wp_post_locales {
    bigint post_id PK
    string locale PK "en_US, es_ES"
    string post_type "copy"
    string post_status "copy"
    datetime post_date "copy"
    string slug "slug in this language"
  }
  wp_posts ||--o{ wp_postmeta : "translated fields"
  wp_posts ||--o{ wp_post_locales : "indexed as"
```

A translation exists when its title, excerpt or slug is not empty.

### Translated blocks

```html
<!-- wp:image {"id":7} -->…<!-- /wp:image -->

<!-- wp:lang/variants -->
<!-- wp:lang/variant {"locale":"en_US"} -->
<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->
<!-- /wp:lang/variant -->
<!-- wp:lang/variant {"locale":"es_ES"} -->
<!-- wp:paragraph --><p>Hola</p><!-- /wp:paragraph -->
<!-- /wp:lang/variant -->
<!-- /wp:lang/variants -->
```

The image is stored once. The front end renders the variant of the current language, and the source one when a block has no variant in it.

`lang_merge_content()` builds this markup from a whole translated content, so an agent or a translation service never sees the variants: it reads the content in one language and sends it back translated. Blocks that are equal stay shared. The translation needs the same blocks in the same order as the source.

### Shared and translatable meta

A price, a date or a product code is the same in every language, so by default post meta is shared and there is nothing to keep in sync. A plugin opts in for each key:

```php
register_post_meta( 'book', 'subtitle', array(
	'type'         => 'string',
	'single'       => true,
	'show_in_rest' => true,
	'translatable' => true,
) );
```

On the front end `get_post_meta( $id, 'subtitle', true )` returns the value in the current language, or the source value without a translation. The code that reads the meta does not change.

### The index table

Post meta is fast to read for one post, but slow to filter or sort by. In the [benchmark](https://github.com/davidperezgar/lang-benchmark/pull/3), with 500,000 post versions in five languages and no persistent object cache:

| | Without the index | With the index |
|---|---|---|
| Listing in one language, with the total | 900 ms | 120 ms |
| Finding a translated slug | 1,004 ms | 2.5 ms |

The table repeats the columns that listings filter and sort by. It is written when a post or its translations are saved, and it holds no original data: `wp lang index --rebuild` builds it again. Posts that existed before the plugin are indexed in the background by cron, or with `wp lang index`. Until then, queries for the fallback language include the posts that are not indexed.

### Why one post

- **Nothing to keep in sync.** An image, a price, a category or a new block is changed once.
- **IDs keep working.** Options, menus, blocks and plugins that store a post ID point to every language.
- **Comments, stock, statistics and permissions** belong to the content, not to one language of it.
- **Partial translations** are possible: what is not translated shows the source.
- **The source and its translations are edited together**, in the same revisions.

### What it costs

- **Status and date are shared.** A translation cannot be a draft while the source is published. It is public when it is saved. A status per language is the main follow-up; see [Not in this version](#not-in-this-version).
- **`post_content` holds every language.** Code that reads it without rendering it (search, some SEO plugins, exports) sees all of them. `lang_get_post_content()` returns one language.
- **Search** finds text in the content in any language, but not translated titles.
- **Without the plugin**, the variants of a block are shown one after the other.
- **A new table.** Whether core should have one, and in what form, is open.
- **Real parallel work** by several translators needs collaborative editing: there is a single post to edit.

A listing in one language is also slower than with one post per language and an indexed column in `wp_posts` (35 ms in the same benchmark).

### Real-time collaboration

Real-time collaboration is not in core. It is developed as the [Real-Time Collaboration](https://github.com/WordPress/real-time-collaboration) plugin. This plugin does not need it.

It syncs the core fields of a post, its blocks, and each registered meta key on its own. Every part of a translation is one of these, so all the languages of a post sync in one session, and two people can edit two languages at once. The index table is written on the server when the post is saved.

## Languages on the front end

- **Current language.** The `lang` parameter of the URL, as a language tag: `?lang=es-ES`. Without it, the default language. `lang_switch_language()` and `lang_restore_language()` change it for a piece of code, anywhere.
- **Permalinks.** Each language has its own slug: `/hello/` and `/hola/?lang=es-ES`. A page uses the translated slugs of its parents. Slugs are unique per language, not across languages.
- **Requests.** A translated slug is changed to the source slug before the main query runs, so the rest of WordPress finds the post as usual.
- **Post object.** `$post` always has the source language, so code that edits and saves it is safe. The translation is applied when a field is displayed (`the_title`, `get_the_excerpt`, permalinks, meta and blocks).
- **Listings** show only the posts that exist in the current language. A single post without a translation shows the source, with the source URL as canonical.
- **Admin, REST, cron and WP-CLI** work with the source language.

## API

PHP:

| Function | Purpose |
|---|---|
| `lang_get_languages()` / `lang_get_default_language()` | Site languages, the default first. |
| `lang_get_current_language()` | Language of the request. |
| `lang_switch_language( $locale )` / `lang_restore_language()` | Show content in another language for a while. |
| `lang_get_post_language( $post )` / `lang_set_post_language( $post, $locale )` | Source language of a post. |
| `lang_get_post_translations( $post )` | `[ locale => [ title, excerpt, slug ] ]`, including the source. |
| `lang_get_post_translation( $post, $locale )` | One of them, or `null`. |
| `lang_get_post_content( $post, $locale )` | Block markup in one language. |
| `lang_get_post_permalink( $post, $locale )` | URL in one language. |
| `lang_create_translation( $post, $locale, $data )` | Create a translation. Missing fields start as a copy of the source. |
| `lang_update_translation( $post, $locale, $data )` | Update any of `title`, `excerpt`, `slug` and `content`. |
| `lang_delete_translation( $post, $locale )` | Delete the meta and the block variants. |
| `lang_count_posts( $post_type )` | `[ locale => [ status => count ] ]`. |

Like `wp_insert_post()`, these functions do not check capabilities. The REST API and the abilities do: translating a post needs `edit_post`.

Queries: `new WP_Query( array( 'lang' => 'es_ES' ) )`, with one locale, a list, or `all`.

REST:

- The translated fields in `meta` on every translatable post type (`/wp/v2/posts/<id>`, `/wp/v2/pages/<id>`…). The editor uses these.
- `language` (source language, can be updated) and `translations` (read-only, the fields and the link in each language).
- `language` parameter on the collections: `/wp/v2/posts?language=es_ES`.
- `/lang/v1/posts/<id>/translations/<locale>`: `GET`, `POST`, `PATCH` and `DELETE`, with the whole content in that language.

Abilities (WordPress 6.9+): `lang/get-languages`, `lang/get-translations`, `lang/get-translation`, `lang/save-translation`.

Hooks:

- `lang_translation_data` filters a new translation before it is saved. A translation service or the AI plugin's `ai/content-translation` ability can translate the copy here.
- `lang_translation_created` and `lang_translation_deleted` fire after changes.
- `lang_languages`, `lang_default_language`, `lang_current_language`, `lang_translatable_post_types`, `lang_translatable_meta_keys`, `lang_variants_parent_blocks`, `lang_filter_main_query` and `lang_switch_locale` change the defaults.

## User interface

- **Settings → General → Content languages**: add or remove languages. Language packs are installed when needed.
- **Editor → post summary**: a Language row with the source language, and one row per other language to add or edit its translation: title, slug and excerpt.
- **Editor → blocks**: while a translation is being edited, the canvas shows the variants in that language, and every shared block has a "Translate into…" button in its toolbar.
- **Front end**: the page locale, `<html lang>` and `hreflang` links match the language of the content.

## Not in this version

1. **Status and date per language**, to publish each language on its own. The index table already has both columns. It needs permissions, scheduling, and an answer for the code that reads `$post->post_status`.
2. **URLs**: language prefixes (`/es/`) or domains, and redirects from the slug of another language.
3. **Search and sorting by translated titles.**
4. **The title in the editor canvas** in the language being edited.
5. **Terms, menus, templates and media.**
6. **Strings in options and theme settings** (site title, tagline).
7. **Marking a translation as outdated** when the source changes, per block.
8. **Import** of sites with one post per language.
9. **Build step** for the editor script. It uses the `wp.*` globals for now.

## Open questions for core

- One post for every language, or one post per language?
- Should the index be a table, or should core get a general way to index post meta?
- Should `translatable` be an argument of `register_meta()`, and of block attributes?
- Should block variants be a container block, as here, or part of the block grammar?
- Should `WPLANG` stay the default content language, or should content languages be separate from the admin language?
