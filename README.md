# Lang

Feature plugin exploring multilingual content for WordPress core.

The goal is to find a data model and APIs small enough to be merged into core: site languages, a language per post, and posts linked as translations of each other. Read [docs/architecture.md](docs/architecture.md) for the model and the reasons behind it, and [docs/roadmap.md](docs/roadmap.md) for the plan to WordCamp Europe 2027.

Status: early exploration. Not for production sites.

## What it does

- **Settings → General → Content languages**: the site language is the default; add more languages.
- **Editor → post summary**: a Language row to change the language of the post, and one row per other language with its translation or an "Add translation" button.
- **Front end**: singular posts render in their language, with `<html lang>` and `hreflang` links.
- **APIs**: PHP functions, REST fields and route, and abilities for AI agents and MCP clients.

## Requirements

WordPress 6.9 or later, PHP 7.4 or later.

## Development

```bash
composer install
bash bin/install-wp-tests.sh wordpress_test root root 127.0.0.1 latest
composer test
composer lint
```

The plugin adds a `post_locale` column to the posts table on activation and drops it on uninstall. Run `wp lang backfill` to store a language on posts saved before activation; cron does it in the background too.

Removing the plugin keeps the data. Before the column is dropped, each post's language is copied to the `_lang_locale` meta key, and the site languages and translation groups stay. Installing the plugin again reads the languages back. A WordPress export (Tools > Export) includes the same meta key, so an import on a site with Lang keeps each post's language. To remove the kept data on uninstall, define `LANG_DELETE_DATA_ON_UNINSTALL` as `true` in `wp-config.php`.
