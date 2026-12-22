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

## Removing Lang

Deleting the plugin keeps your data. WordPress's delete screen says it "will also delete its data", because Lang has an uninstall routine, but that routine keeps what matters:

- Each post's language is copied to the `_lang_locale` meta key before the `post_locale` column is dropped.
- The site languages and the links between translations stay.
- Installing Lang again brings every language back as soon as it is activated.
- A WordPress export (Tools → Export) includes each post's language, so importing on a site with Lang keeps it.

To remove everything on uninstall, add this to `wp-config.php` before deleting the plugin:

```php
define( 'LANG_DELETE_DATA_ON_UNINSTALL', true );
```

## Development

```bash
composer install
bash bin/install-wp-tests.sh wordpress_test root root 127.0.0.1 latest
composer test
composer lint
```

The plugin adds a `post_locale` column to the posts table on activation and drops it on uninstall. Run `wp lang backfill` to store a language on posts saved before activation; cron does it in the background too.
