# Lang

Feature plugin exploring multilingual content for WordPress core.

The goal is to find a data model and APIs small enough to be merged into core: site languages, a language per post, and posts linked as translations of each other. Read [docs/architecture.md](docs/architecture.md) for the model and the reasons behind it, and [docs/roadmap.md](docs/roadmap.md) for the plan to WordCamp Europe 2027. [docs/benchmark.md](docs/benchmark.md) measures the model at 100,000 and 500,000 posts.

Status: early exploration. Not for production sites.

## What it does

- **Settings → General → Content languages**: the site language is the default; add more languages.
- **Editor → post summary**: a Language row to change the language of the post, and one row per other language with its translation or an "Add translation" button.
- **Front end**: singular posts render in their language, with `<html lang>`, `hreflang` and `x-default` links on singular pages, the home page and archives. Home, archives, feeds and search list the current language.
- **Site content**: synced patterns, navigation menus, templates and template parts render in the language of the page.
- **Media**: one attachment with alt text, caption and title per language, or a copy per language when the image changes.
- **Terms**: categories, tags and other public taxonomies have a language and translations.
- **Language switcher**: a block (also inside Navigation) and `lang_get_switcher_links()` for classic themes.
- **Browser language**: optional redirect from the home page to the visitor's language, off by default.
- **Sitemaps**: one core sitemap per language, with `xhtml:link` alternates for translations.
- **URLs**: additional languages live under a prefix (`/es/hola-mundo/`); the default language keeps its URLs. Configurable in Settings → Permalinks: directory, a domain per language, or no language in the URL (`?lang=es_ES`), and an optional prefix for the default language.
- **APIs**: PHP functions, REST fields and route, and abilities for AI agents and MCP clients.
- **WP-CLI**: `wp lang language list|add|remove`, `wp lang translation list|create|link|unlink` and `wp lang backfill`. Run `wp help lang` for details.

## Requirements

WordPress 6.9 or later, PHP 7.4 or later.

## Development

```bash
npm ci
npm run build    # or `npm start` to rebuild on changes
composer install
bash bin/install-wp-tests.sh wordpress_test root root 127.0.0.1 latest
composer test
composer lint
npm run lint:js
```

The plugin adds a `post_locale` column to the posts table on activation and drops it on uninstall. Run `wp lang backfill` to store a language on posts saved before activation; cron does it in the background too.
