# Lang

Feature plugin exploring multilingual content for WordPress core.

The goal is to find a data model and APIs small enough to be merged into core: site languages, and one post that holds its translations in post meta and in block bindings. Read [docs/architecture.md](docs/architecture.md) for the model and the reasons behind it, and [docs/roadmap.md](docs/roadmap.md) for the plan to WordCamp Europe 2027.

Status: early exploration. Not for production sites.

## What it does

- **Settings → General → Content languages**: the default language of the content, which can be other than the one of the dashboard, and the rest.
- **Editor**: a language selector in the top bar. The title and the blocks are shown in that language, with the original in gray where there is no translation yet: write over it to translate it. Each field has a button, visible on hover, to translate it into every language at once.
- **Blocks**: shared by every language, with one version per language, or only in some of them.
- **Front end**: each language has its own slug (`/hello/`, `/hola/?lang=es-ES`), with `<html lang>` and `hreflang` links. Listings show the current language.
- **APIs**: PHP functions, a `lang` query var, REST fields and routes, and abilities for AI agents and MCP clients.

## Requirements

WordPress 6.9 or later, PHP 7.4 or later.

## Development

```bash
composer install
bash bin/install-wp-tests.sh wordpress_test root root 127.0.0.1 latest
composer test
composer lint
```

The plugin creates a `post_locales` table on activation, an index of the languages of each post, and drops it on uninstall. Posts saved before activation are indexed by cron in the background, or at once with `wp lang index`.
