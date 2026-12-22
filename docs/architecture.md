# Architecture

This plugin explores how multilingual content could work in WordPress core. It aims for the smallest model that core could ship and that plugins and AI tools can build on.

## Goals

- **Content first.** Translate posts, pages and custom post types. Strings, menus, terms and URLs come later.
- **One small schema change.** A `post_locale` column in `wp_posts` holds the language; everything else uses existing tables and APIs, so the model can ship in a plugin today and move into core later.
- **No manual migration.** Existing content keeps working: a post without a stored language is in the site language until the backfill stores it.
- **Fits collaborative editing.** The model does not depend on real-time collaboration (RTC), but works with it: each translation is edited in its own collaboration room.
- **Ready for automation.** Every action is available from PHP, the REST API and the Abilities API, so AI agents and MCP clients can use it.

## Data model

| Concept | Storage |
|---|---|
| Default language | The site language (`WPLANG`, Settings → General). |
| Other content languages | The `lang_languages` option: a list of WordPress locales (`es_ES`, `ca`, `de_DE_formal`). |
| Language of a post | The `post_locale` column of `wp_posts`: the locale, stored on every translatable post, the default language too. |
| Translations | A term in the private `wp_translation_group` taxonomy. Posts that share the term are translations of each other. |

One new column and no new tables: groups are rows in the existing term tables.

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
    string post_locale "language, e.g. es_ES"
  }
  wp_term_relationships {
    bigint object_id FK "post ID"
    bigint term_taxonomy_id FK
  }
  wp_term_taxonomy {
    bigint term_taxonomy_id PK
    string taxonomy "wp_translation_group"
  }
  wp_terms {
    bigint term_id PK
    string name "translation-uuid"
    string slug "translation-uuid"
  }
  wp_posts ||--o{ wp_term_relationships : "0-1 group"
  wp_term_taxonomy ||--o{ wp_term_relationships : "assigned to"
  wp_terms ||--|| wp_term_taxonomy : "is"
  wp_options ||--o{ wp_posts : "post_locale is one of"
```

Example: "Hello" in English and its Spanish translation "Hola". Each post stores its own language, and both share one group term.

```mermaid
flowchart TB
  hello["Post 23 · Hello<br/>en_US · published · /hello/"]
  hola["Post 24 · Hola<br/>es_ES · published · /hola/"]
  group(["translation-3f2c…<br/>wp_translation_group"])
  hello --> group
  hola --> group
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

### Why a column for the language

- **Queries.** "All posts in `es_ES`" is a `WHERE post_locale = %s` on an index of `(post_type, post_status, post_locale, post_date, ID)`, with no join. In the [benchmark](benchmark.md), at 500,000 posts in 5 languages without a persistent object cache, a listing in one language takes 27 ms with the column, 115 ms with a taxonomy and 112 ms for all posts on a monolingual site.
- **No extra reads.** `get_post()` already loads the whole row, so every post object knows its language. Lists need no term cache priming.
- **Every post stores a language.** Without that, "posts in the default language" would mean "posts without a language", a slow `NOT EXISTS` query.
- **Cost.** It alters a core table, which plugin review and some hosts may question. The column is added with `dbDelta()`, per site, and dropped on uninstall. Whether core should add it is open: see [Open questions for core](#open-questions-for-core).

### Why a taxonomy for translation groups

- **Symmetry.** A group term links any number of posts. No post is the master copy, and no ID lists need to stay in sync.
- **Queries.** "The translations of post 12" is an indexed term lookup, fast on any site.
- **Existing APIs.** Assigning, reading, exporting (WXR) and importing terms work today, and the REST API exposes them on the post record, which makes them sync in collaborative editing (see below).

### Real-time collaboration

Real-time collaboration is not in core. It is developed as the [Real-Time Collaboration](https://github.com/WordPress/real-time-collaboration) plugin, which needs WordPress 7.1 and the Presence API plugin. Its design runs through the server: the editor sends edits to WordPress, which merges them (the intent-log engine) and keeps each post's session (a room, `postType/post:<id>`) in its own tables. The database stays the source of truth.

This plugin does not need RTC, and nothing above depends on it. It is written so that it keeps working when RTC is on. For a post, RTC syncs the core fields (title, excerpt, status, slug…), each registered meta key on its own, and the REST base of every taxonomy of the post type. Custom `register_rest_field()` fields are not synced.

So both values are on the post record in a form RTC syncs:

- **Language** (`_lang_language` meta). Changing it in one tab is an ordinary `editPost()` that every collaborator sees at once, and it is saved with the post. The meta key is registered but never stored in the meta table: reads and writes go to the `post_locale` column.
- **Translation group** (`wp_translation_group`). Read-only from the editor. Posts join and leave groups only through the API (`lang_set_post_translations()`, `lang_create_translation()`), so a stale value synced from another tab can never break a group.

Writes are checked in `rest_pre_insert_{post_type}`, before the post is saved: a site language, and no second post in the same language in a group (`409`). The group is dropped from the request. Group terms cannot be created through REST: the taxonomy uses a controller that refuses it.

Server-side term changes do not reach open rooms. RTC lets a writer outside the editor merge a change into an open room by saving with `base_seq`, but only for the post content. When a translation is created, the source post's group term is already set in the database, but the open editors still hold the old record. The editor that created it writes the new group and a `_lang_translations_rev` meta value into its own record, both synced, and every collaborator refetches the list of translations when that value changes. Edits made outside the editor (WP-CLI, an agent through the abilities) show up on the next load.

A plugin-owned table would need its own sync channel; registered meta and taxonomies need none. If core adds `post_locale` as a core field, the editor can use it directly and the meta key goes away. The PHP and REST API stay the same.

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
| `lang_prime_post_translations( $posts )` | Load the translations of many posts with a fixed number of queries. Queries that return several posts do it on their own. |
| `lang_get_language_where( $locales )` | SQL condition for `posts_where` that keeps posts in those languages. |
| `lang_count_posts( $post_type )` | `[ locale => [ status => count ] ]`. |
| `lang_backfill_post_languages( $limit )` | Store a language on a batch of posts that have none. Also `wp lang backfill`. |

Like `wp_insert_post()`, these functions do not check capabilities. The REST API and the abilities do.

REST:

- `meta._lang_language` and `wp_translation_group` term IDs on every translatable post type (`/wp/v2/posts/<id>`, `/wp/v2/pages/<id>`…). The editor reads and writes these, so RTC syncs them. The language is writable, the group is read-only.
- `language` (locale) and `translations` (`{ locale: post_id }`) fields, for clients that prefer locales to term IDs. Both can be updated.
- `POST /lang/v1/translations` with `{ post, locale }` creates a draft (`201`, or `409` if that language exists).

Queries:

- `lang` query var on `WP_Query`: a locale, a list (array or comma-separated), or `all`. The condition is `post_locale IN (…)` on the indexed column. Post types without languages stay in mixed queries. `get_posts()` applies it only with `'suppress_filters' => false`.
- The front-end main query (home, archives, feeds, search) lists only the current language: `lang_get_current_language()`, from the language prefix of the URL, or from `?lang=` when URLs have no language. Singular views are not filtered. Sticky posts of other languages are dropped. `lang_filter_main_query` turns it off.
- Query Loop blocks that do not inherit the main query list the current language too.
- `language` parameter on the REST collections of translatable post types (`/wp/v2/posts?language=es_ES,ca`). Without it, REST lists every language.

URLs (Settings → Permalinks → Languages):

- **Directory** (default): content in an additional language lives under its prefix, `/es/hola-mundo/`, `/es/category/noticias/`, `/es/`. The default language keeps its URLs, so activating the plugin changes no URL. An option gives the default language a prefix too (`/en/`); old URLs keep working.
- **None**: URLs have no language and the current language comes from `?lang=es_ES`. It is also the fallback when the permalink structure is Plain or under `index.php`, because a prefix needs the server to send every path to WordPress.
- The prefix is the language code (`es`), or the lowercase tag (`pt-br`) when two site languages share the code. `lang_language_slug` changes it.
- Routing needs no rewrite rules. On a request with a prefix, `home_url()` includes the prefix, and `WP::parse_request()` strips the home path before matching, so every existing rule works under every prefix. REST URLs keep no prefix.
- Permalinks of translatable posts get the prefix of the post's language, on any page. A singular view requested under another language's prefix redirects (301) to the permalink.
- The locale of the request comes from the prefix, before WordPress loads its translations.
- **Domain**: each additional language gets its own domain (`example.es`), pointed at the same install. The default language, languages without a domain, the admin and drafts stay on the site address, where the login cookies are. REST URLs stay on the domain of the page. Without any domain it falls back to none.

Abilities (WordPress 6.9+): `lang/get-languages`, `lang/get-translations`, `lang/create-translation`.

Hooks:

- `lang_translation_postarr` filters the new draft before it is saved. A translation service or the AI plugin's `ai/content-translation` ability can translate the copy here.
- `lang_translation_created` and `lang_translations_updated` fire after changes.
- `lang_languages`, `lang_default_language`, `lang_translatable_post_types`, `lang_switch_locale_on_singular`, `lang_url_strategy`, `lang_url_prefix_default`, `lang_language_slug` and `lang_language_domains` change the defaults.

## User interface

- **Settings → General → Content languages**: add or remove languages. Language packs are installed when needed.
- **Settings → Permalinks → Languages**: where URLs show the language (directory, domain or none), and whether the default language has a prefix.
- **Editor → post summary** (next to Status, Slug, Template…): a Language row opens a popover to change the language of the post. Below it, one row per other site language shows the translation and its status, or an "Add translation" button that creates a draft from the saved source and opens it.
- **Front end**: on a singular post, the locale switches to the post's language and `<html lang>` matches it on every page. `hreflang` links (plus `x-default`, the default language's URL) point to the published translations on singular views, and to the same page in every language on the home page and archives. Search, 404, previews and feeds get none. Core's canonical URL already carries the language prefix or domain, because it comes from the filtered permalink. Filter: `lang_alternate_urls`.
- **Terms**: every translation is its own term, like posts. Terms cannot have taxonomies, so the language is the term meta `_lang_language` (missing means the default language, so existing terms need no backfill) and the group is `_lang_group`, an opaque ID shared by the translations. Terms are few and their meta is cached with them, so no column is added to the term tables. Translatable taxonomies: the public REST taxonomies of the translatable post types (filter `lang_translatable_taxonomies`). API: `lang_get_term_language()`, `lang_set_term_language()`, `lang_get_term_translations()`, `lang_set_term_translations()`, `lang_unlink_term_translation()`, `lang_create_term_translation()` (slug gets the language suffix, `news-es`, since slugs are unique per taxonomy). On the front end, term lists (widgets, blocks, tag clouds, sitemaps) show the current language through `get_terms_args`; lookups by slug, name or ID and the terms of a post are not filtered, and `get_terms( array( 'lang' => '' ) )` lists every language. Term links carry the term's language; a term archive lists posts in that language, renders in its locale, redirects to its prefix and links its translations in `hreflang`, the switcher and the sitemap. A new post translation gets the translations of the source's terms. Admin: Language field and Translations row on the term forms ("Add translation" prefills the Add form), and a Language column.
- **Site content**: synced patterns (`wp_block`), navigation menus (`wp_navigation`), templates (`wp_template`) and template parts (`wp_template_part`) are posts, so they are translatable post types and are translated like posts. On the front end the version in the language of the page is rendered: `render_block_data` points `core/block` and `core/navigation` to the translation's `ref` and `core/template-part` to the translation's slug, and `get_block_templates` swaps the content of a template for its translation's and keeps translations out of the template hierarchy. Translations of templates and template parts get the source slug plus the language (`header-es`). Only versions saved in the database can be translated, so a theme file has to be customized first. Choosing the language of these in the Site Editor is F5.
- **Admin lists**: the lists of posts and terms of translatable types get a row of language views after the status views, "All languages | English (12) | Français (4)". A view sets `?lang=`, which the post query already applies (`lang_posts_where()`), keeps the selected status, and the status links keep the selected language. Post counts come from `lang_count_posts()` (one grouped query on the `type_status_locale_date` index, cached in the `counts` group); term counts are cached until a term changes. With more than 5 languages (filter `lang_admin_language_views_limit`) the row becomes a dropdown next to the other post filters, or in the views row of the term list. The REST API has the same filter as the `language` parameter.
- **Media** (decision #21: shared, with an optional copy): one attachment serves every language. The alt text, caption and title of the default language are core's fields; the other languages are in the `_lang_texts` meta (locale => alt, caption, title; REST-exposed), falling back to core's fields. On the front end, `wp_get_attachment_image()`, `wp_get_attachment_caption()` and attachment titles use the language of the page. Images in block content keep their alt text in the post content, which is translated with the post; a new translation gets the alt texts of its language. When the image itself has to change per language, `lang_duplicate_attachment()` ("Use a different image" in the media fields) creates an attachment for that language pointing to the same file; a new translation uses it as featured image, and deleting one copy keeps the files the other uses. Uninstall removes `_lang_texts`; copies stay as plain attachments.
- **Sitemaps and feeds**: with the directory or domain strategy, each language has its own core sitemap (`/es/wp-sitemap.xml`, or the sitemap of the language's domain) and feed (`/es/feed/`), listing only that language; the feed's `<language>` follows it. With `none` there is one sitemap with every language. Post entries list their published translations as `xhtml:link` alternates plus `x-default`, term entries list their translated terms, and the home entry lists the home page in every language. Core's sitemap renderer only accepts `loc`, `lastmod`, `changefreq` and `priority`, so Lang swaps in a subclass (`Lang_Sitemaps_Renderer`) that adds the alternates to core's output; a core merge would add this field to `WP_Sitemaps_Renderer` instead. With the directory strategy, robots.txt lists the sitemap of every language.
- **Language switcher**: `lang_get_switcher_links()` returns, for the page being viewed, one link per language (locale, tag, native name, URL, current). On a single post each language links to its published translation, or to the language's home page (or is left out with `hide_untranslated`); other pages link to the same URL in every language; a 404 links to the homes. Filter: `lang_switcher_links`. The dynamic block `lang/language-switcher` renders it as a list (names or codes, current language optional), and can be added inside the Navigation block (JS `allowedBlocks` filter plus `block_core_navigation_listable_blocks`). Its `block.json` lives in `blocks/` so the block is registered on the server even without the JS build.
- **Browser language redirect** (off by default, Settings → Permalinks, option `lang_browser_redirect`, filter of the same name): a visitor who arrives at the home page without a language in the URL, from another site or a typed address, gets a 302 to the home page of the first site language matching `Accept-Language` (exact tag, then primary language). Navigation inside the site (same-site `Referer`) is never redirected, so a language chosen in the switcher sticks without a cookie, and search engines, which send no `Accept-Language`, are never redirected. The home page sends `Vary: Accept-Language`, and the redirect also sends `Cache-Control: private, no-store`, because some caches ignore `Vary` on HTML; full-page caches must vary on the header or skip the home page. No cookie is set, so a visitor who chose another language and later comes back to the bare home page is redirected again. Filter: `lang_browser_redirect_url`.

## Not in this first version

Each is a follow-up, kept out to keep this change reviewable:

1. **Translated slugs** shared between translations. Each translation has its own slug.
2. **Terms, menus, patterns, template parts and media**.
3. **Strings in options and theme settings** (site title, tagline, global styles).
4. **Tracking changes in the source**: marking a translation as outdated when the source changes, ideally per block. A stable block identifier in the `metadata` attribute would let a translation know which source block each block comes from (`clientId` is not stored in `post_content`). The RTC plugin already gives every block a `metadata.syncId`; it is worth checking whether that identifier could serve here.
5. **Language switcher block**.

## Open questions for core

- Should core add `post_locale` to `wp_posts`, or should the language be a taxonomy? This plugin uses the column; see [Why a column for the language](#why-a-column-for-the-language).
- Should `WPLANG` stay the default content language, or should content languages be separate from the admin language?
- Should RTC sync `register_rest_field()` fields, or should relationships always be taxonomies, meta or core fields? This plugin relies on registered meta and taxonomies.
- Should RTC's way for writers outside the editor (`base_seq`) cover terms and meta too, not only content? Today a term change made on the server is only seen on the next load.
- Which REST namespace: `wp/v2` fields only, or a `wp/v2/translations` route?
