# Architecture

This plugin explores how multilingual content could work in WordPress core. It aims for the smallest model that core could ship and that plugins and AI tools can build on.

The model is open for discussion. This document describes the one the plugin implements now, why, and what it costs.

## Goals

- **Content first.** Translate posts, pages and custom post types. 
- **One post, one ID.** Every language of a post shares its ID. What does not change between languages is stored once.
- **Existing APIs for the content.** Translations live in registered post meta and in blocks. The only new table is an index that can be rebuilt from them.
- **No manual migration.** Existing posts are in the site language, with nothing to convert.
- **Ready for automation.** Every action is available from PHP, the REST API and the Abilities API, so AI agents and MCP clients can use it.

## Data model

| Concept | Storage |
|---|---|
| Default language | The `lang_default_language` option. It starts as the site language, and is separate from it afterwards: `WPLANG` is the language of the dashboard and the theme. |
| Other content languages | The `lang_languages` option: a list of WordPress locales (`es_ES`, `ca`, `de_DE_formal`). |
| Source language of a post | The `_lang_language` post meta. Posts without it are in the language that the site had when the plugin was installed (`lang_fallback_language` option). |
| Title, excerpt and slug | The core fields hold the source language. Each translation is a post meta: `_lang_es_ES_post_title`, `_lang_es_ES_post_excerpt`, `_lang_es_ES_post_name`. |
| Content | `post_content`. Blocks are shared, with their markup in the source language. The translations of their text are in their block bindings. A block can also exist only in some languages, or have [other blocks in each one](#other-blocks-in-each-language). |
| Status of a translation | The one of the post, unless `_lang_es_ES_post_status` is `draft`. |
| Other post meta | Shared by every language, unless it is registered as `translatable`. Then `_lang_es_ES_{key}`. |
| Languages of each post | The `post_locales` table: an index with one row per post and language. |

Everything else belongs to the post and is shared: type, status, date, author, parent, order, template, terms, featured image, comments and password.

```mermaid
erDiagram
  wp_posts {
    bigint ID PK
    string post_title "source language"
    string post_name "source language"
    text post_content "blocks, with their translations"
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

A translation exists when its title, excerpt or slug is not empty, or when the content has something in that language.

### Translated blocks

The translations of a text are in the block that has it, with [Block Bindings](https://developer.wordpress.org/block-editor/reference-guides/block-api/block-bindings/):

```html
<!-- wp:paragraph {"metadata":{"bindings":{"content":{
	"source":"lang/translations","args":{"values":{"es_ES":"Hola"}}
}}}} -->
<p>Hello</p>
<!-- /wp:paragraph -->
```

The markup is in the source language, so without the plugin, or without a translation, the block shows the source. The design of the block, its position and its image are stored once.

These attributes can be translated: the text of paragraphs, headings and list items, the text and the link of buttons, and every attribute of an image. The `lang_translatable_block_attributes` filter adds others, if core supports their bindings.

Two more keys in `metadata` say how a block behaves:

- `"languages": ["es_ES"]`: the block only exists in these languages. If the source is not one of them, its markup is in the first one.
- `"translatable": false`: the text is the same in every language, such as a name or a code. Only the editor uses it.

An attribute has one binding at most. A block bound to post meta, or with pattern overrides, is not translated this way.

### Other blocks in each language

When a language needs other blocks, or the block does not support bindings (a table), `lang/variants` holds one `lang/variant` per language:

```html
<!-- wp:lang/variants -->
<!-- wp:lang/variant {"locale":"en_US"} -->
<!-- wp:table -->…<!-- /wp:table -->
<!-- /wp:lang/variant -->
<!-- wp:lang/variant {"locale":"es_ES"} -->
<!-- wp:table -->…<!-- /wp:table -->
<!-- /wp:lang/variant -->
<!-- /wp:lang/variants -->
```

The front end renders the variant of the current language, or the source one when there is none.

`lang_merge_content()` builds all this markup from a whole translated content, so an agent or a translation service never sees it: it reads the content in one language and sends it back translated. Texts go to the bindings, other blocks to variants, and what is equal stays shared. The translation needs the same blocks in the same order as the source.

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

On the front end `get_post_meta( $id, 'subtitle', true )` returns the value in the current language, or the source value without a translation. The code that reads the meta does not change. `update_post_meta()` saves it in the same language, so code that reads a value, changes it and saves it does not touch the source.

### Content without blocks

The classic editor and some page builders do not store blocks, so there is nothing to share between languages. The whole content is then translated, in `_lang_es_ES_post_content`. The classic editor has a box with the fields and the content of each language.

If the content is converted to blocks later, its translations stay in the meta until some block is translated.

A page builder that keeps its layout in post meta can register that meta as `translatable`.

### Providers

The functions, the REST API and the abilities do not read these places themselves. They ask the provider of the post:

| Provider | Handles | Content |
|---|---|---|
| `blocks` | Everything else | In the blocks |
| `meta` | Content without blocks | In post meta |

A plugin with another storage, such as its own table, extends the `Lang_Provider` class and registers it with `lang_register_provider()`. It says which posts it handles, returns and saves their fields and content by post and language, and declares what it does not support (`source_language` or `status`). It calls `lang_index_post()` after a change, and then listings, slugs, URLs and `hreflang` work with no more code.

A provider works with one post ID for every language. A model with one post per language would also need its own queries and links.

### Drafts

A translation has the status of the post. When it is not ready, it can be a draft while the post is published:

- Visitors see the post as if it had no translation in that language: it is not in the listings, the `hreflang` links or the public REST API, and its translated slug does not work.
- Who can edit the post sees it with the preview link, which `lang_get_translation_preview_link()` returns.
- The index has `draft` as the status of that language, so `WP_Query` finds the translations to finish with `'lang' => 'es_ES', 'post_status' => 'draft'`.

`$post->post_status` does not change, so the rest of WordPress does not need to know. A translation cannot be public before the post is, and it has no date of its own: publishing one language on a schedule is not supported.

The draft text of the blocks is in `post_content`, as the rest of the translations. Core does not show it to who cannot edit the post, but a search in the content can find the post by it.

### Origin and review

A translation can say who wrote it, `human`, `ai` or `service`, and whether a person has reviewed it. By default a person did, and nothing is stored.

The text of a machine is not reviewed until a person says so, in the editor or with `lang_set_translation_origin()`. A new one is also a draft, unless a status is given or the `lang_machine_translation_is_draft` filter returns false. The two are separate: a translation can be public and not reviewed. The admin lists have a view with the ones left.

`lang/save-translation` is for agents, so its default origin is `ai`. Only who can edit the post sees these values.

### Machine translation

Lang does not translate. A plugin gives it a translator with the `lang_translator` filter: a name and a function that receives texts, with inline HTML, and returns them translated. With the AI plugin and its Content Translation, there is one already.

The editor then has "Translate the rest", which fills in the title, the excerpt and the texts of the blocks that have no translation in a language. What a person wrote is never replaced. The result is a draft that is not reviewed, and it is saved with the post. A table or other blocks in `lang/variants` are not translated this way.

### The index table

Post meta is fast to read for one post, but slow to filter or sort by. In the [benchmark](https://github.com/davidperezgar/lang-benchmark/pull/3), with 500,000 post versions in five languages and no persistent object cache:

| | Without the index | With the index |
|---|---|---|
| Listing in one language, with the total | 900 ms | 120 ms |
| Finding a translated slug | 1,004 ms | 2.5 ms |

The table repeats the columns that listings filter and sort by. It is written when a post or its translations are saved, and it holds no original data: `wp lang index --rebuild` builds it again. Posts that existed before the plugin are indexed in the background by cron, or with `wp lang index`. Until then, queries for the fallback language include the posts that are not indexed.

The index is not trusted for what is public: a listing also checks the status of the post. If the table is missing, for example after restoring only the core tables, it is created and filled again.

### Why one post

- **Nothing to keep in sync.** An image, a price, a category or a new block is changed once.
- **IDs keep working.** Options, menus, blocks and plugins that store a post ID point to every language.
- **Comments, stock, statistics and permissions** belong to the content, not to one language of it.
- **Partial translations** are possible: what is not translated shows the source.
- **The source and its translations are edited together**, in the same revisions.

### What it costs

- **The date is shared**, and so is the status, except that a translation can be a draft. See [Drafts](#drafts).
- **`post_content` holds every language.** Code that reads it without rendering it (search, some SEO plugins, exports) sees all of them. `lang_get_post_content()` returns one language.
- **Search** needs a subquery on the post meta for the translated titles, and it finds the texts of the blocks in any language.
- **Without the plugin**, the texts are in the source language, but the variants of a block are shown one after the other, and so are the blocks that only exist in some languages.
- **Merging and splitting** text in the editor needs care, because core works with the markup and not with the translations. The editor script handles it.
- **A new table.** Whether core should have one, and in what form, is open.
- **Real parallel work** by several translators needs collaborative editing: there is a single post to edit.

A listing in one language is also slower than with one post per language and an indexed column in `wp_posts` (35 ms in the same benchmark).

### Real-time collaboration

Real-time collaboration is not in core. It is developed as the [Real-Time Collaboration](https://github.com/WordPress/real-time-collaboration) plugin. This plugin does not need it.

It syncs the core fields of a post, its blocks, and each registered meta key on its own. Every part of a translation is one of these, so all the languages of a post sync in one session, and two people can edit two languages at once. The index table is written on the server when the post is saved.

## Languages on the front end

- **Current language.** The one in the URL. Without it, the default language. It is known as soon as plugins are loaded. `lang_switch_language()` and `lang_restore_language()` change it for a piece of code, anywhere, and fire `lang_language_switched`.
- **Permalinks.** Each language has its own slug: `/hello/` and `/es/hola/`. A page uses the translated slugs of its parents. Slugs are unique per language, not across languages.
- **Redirects.** `/hola/` goes to `/es/hola/`, `/es/hello/` to the translated slug, and a post without a translation to its source. They are temporary (302), because a translation can be added later.
- **Requests.** A translated slug is changed to the source slug before the main query runs, so the rest of WordPress finds the post as usual.
- **Post object.** `$post` always has the source language, so code that edits and saves it is safe. The translation is applied when a field is displayed (`the_title`, `get_the_excerpt`, permalinks, meta and blocks).
- **Listings** show only the posts that exist in the current language. A single post without a translation shows the source, with the source URL as canonical.
- **Admin, REST, cron and WP-CLI** work with the source language.

### Search engines

- **Search** also looks in the translated titles and excerpts, in the language of the page. The texts of the blocks are found in any language, as they are in the content. A list in one language ordered by title uses the titles in that language.
- **`hreflang`** links on posts, the home page and archives, with `x-default` for the default language. A post only lists the languages that it has. The canonical URL of a translation is its own.
- **Sitemaps**: one per language (`/es/wp-sitemap.xml`), with the other languages of each entry as `xhtml:link`. `robots.txt` lists all of them.
- **Feeds** are per language: `/es/feed/`.

Other plugins read or change the links with `lang_get_alternate_urls()` and the `lang_alternate_urls` filter.

### Language in URLs

Settings → Permalinks → Languages has three strategies:

| Strategy | Example | Notes |
|---|---|---|
| Directory, the default | `/es/hola/` | Needs pretty permalinks. |
| Domain | `example.es/hola/` | Every domain points at the same site. Languages without a domain use the site address, where the dashboard and the drafts stay. |
| Parameter | `/hola/?lang=es-ES` | Used when the others are not possible. Always understood, for previews and old links. |

The default language has no prefix, so activating the plugin changes no URL. An option adds one. The prefix is the language code, or the whole tag when two languages share it: `pt-br` and `pt-pt`.

There are no new rewrite rules. `home_url()` includes the prefix of the request, WordPress removes the home path before it matches the rules, and so every rule works under every prefix. A page with the same slug as a language cannot be opened: the `lang_language_slug` filter changes the prefix.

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
| `lang_get_url_for_language( $url, $locale )` | Any URL of the site in another language. |
| `lang_get_post_permalink( $post, $locale )` | URL in one language. |
| `lang_get_post_in_language( $post, $locale )` | What a visitor gets: `[ id, url, state, language ]`. The state is `source`, `translated` or `fallback`. |
| `lang_register_provider( $provider )` / `lang_get_provider( $post )` | [Providers](#providers). |
| `lang_create_translation( $post, $locale, $data )` | Create a translation. Missing fields start as a copy of the source. |
| `lang_update_translation( $post, $locale, $data )` | Update any of `title`, `excerpt`, `slug`, `content`, `status`, `origin` and `reviewed`. |
| `lang_get_translation_origin( $post, $locale )` / `lang_is_translation_reviewed( $post, $locale )` | [Origin and review](#origin-and-review). |
| `lang_get_translation_status( $post, $locale )` / `lang_set_translation_status( $post, $locale, $status )` | Whether a translation is a draft. |
| `lang_get_visible_post_languages( $post )` | The languages that the visitor can see. |
| `lang_delete_translation( $post, $locale )` | Delete the meta and what the blocks have in that language. |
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

- `lang_translation_data` filters a new translation before it is saved. A service that translates whole posts can translate the copy here.
- `lang_translator` gives the site a [translator](#machine-translation).
- `lang_translation_created` and `lang_translation_deleted` fire after changes.
- `lang_languages`, `lang_default_language`, `lang_current_language`, `lang_translatable_post_types`, `lang_translatable_meta_keys`, `lang_translatable_block_attributes`, `lang_variants_parent_blocks`, `lang_filter_main_query`, `lang_switch_locale`, `lang_url_strategy`, `lang_url_prefix_default`, `lang_language_slug` and `lang_language_domains` change the defaults.

### WP-CLI

| Command | Does |
|---|---|
| `wp lang language list\|add\|remove\|set-default` | Languages of the content |
| `wp lang translation list\|get\|create\|update\|delete` | Translations of a post, with the content from a file or STDIN |
| `wp lang translation set-source` | Original language of posts, or of a page and everything below it with `--recursive` |
| `wp lang index` | The index table |

## User interface

- **Settings → General → Content languages**: the default language, and the others. Language packs are installed when needed.
- **Editor → top bar**: a button with the language being edited. Its menu shows what is missing in each language, and has the original language of the post and, for a translation, whether it is a draft, its preview and the option to remove it.
- **Editor → content**: the title and the blocks in that language. A text without a translation shows the original in gray, and writing over it translates it. In "All languages", the translations are below each text.
- **Editor → fields**: on hover, the title, the excerpt, the slug and the translatable post meta have a translate button that opens the field in every language.
- **Classic editor**: a box with the title, the excerpt, the slug and the content in each language.
- **Editor → block toolbar**: whether a block is shared, has one version per language, or only exists in some.
- **Language Switcher block**, also inside the Navigation block. A language without the post links to its home page, or is hidden. Themes can use `lang_get_switcher_links()`.
- **Browser language redirect**, off by default. Only for visitors who arrive at the home page from outside, with `Vary: Accept-Language` and no cookie.
- **Terms**: one term for every language, as posts are the same in all of them. The name, slug and description of each language are term meta (`_lang_{locale}_name`...). `get_term` returns the name and the description in the language being viewed, but always the source slug, as queries use it; links and requests have the translated one. Slugs are unique in their language. The REST API of the terms has `language` and `translations`.
- **Media**: one attachment for every language. The alt text, caption and title of each language are post meta. An image in the content whose alt text is still the one of the attachment gets the translated one. For a different image in each language, translate the image of the block.
- **Settings** registered with `'translatable' => true`, and the title and the tagline of the site. The option has the value in the default language, and `_lang_{locale}_{option}` the one in each other language. `get_option()` returns the one being viewed. `lang_render_setting_translations()` prints the fields in a settings screen, and `/lang/v1/settings` has them in the REST API. Settings with the ID of a page or an image need nothing, as IDs are the same in every language.
- **Admin lists**: a view and a count per language, a filter with what is not in a language, a column that opens each language in the editor, and bulk actions that change the original language of posts, or of a page and everything below it. A new page is in the language of its parent, stored like any other, so moving it changes nothing. In queries, `lang_missing` returns what is not in a language.
- **Templates, template parts, synced patterns and navigation**: their blocks are translated like the ones of a post, in the Site Editor. They have no translated fields, URL or status. They are in the fallback language, as they store none. The links of a menu to a post or a term get the URL, and the title when the label is still the one of the source, on their own. The labels of dynamic blocks, such as Search or Read More, are translatable attributes. Classic menus have a label per language in Appearance → Menus.
- **Front end**: the page locale, `<html lang>` and `hreflang` links match the language of the content.

## Not in this version

- **A date per language**, to schedule each translation. The index table already has the column.
- **Search and sorting by translated titles.**
- **Widgets** of classic themes.
- **Marking a translation as outdated** when the source changes, per block.
- **Import** of sites with one post per language.
- **Build step** for the editor scripts. They use the `wp.*` globals for now.

## Open questions for core

- One post for every language, or one post per language?
- Should the index be a table, or should core get a general way to index post meta?
- Should `translatable` be an argument of `register_meta()`, and of block attributes?
- Should the translations of a block be bindings, as here, or have their own place in the block?
- Should a language that needs other blocks use a container block, as here, or be part of the block grammar?
- Core only supports the bindings of a few blocks. Should any text of a block be able to have one?
