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

## Try it in WordPress Playground

[Open a test site](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/davidperezgar/lang/main/tests/playground/blueprint.json) with Lang, three languages, a translated page, a draft translation and a post in German. Nothing to install.

Every pull request gets an **Open in WordPress Playground** button in its description, with that pull request's build of Lang and the same test content. It's added by the official [`WordPress/action-wp-playground-pr-preview`](https://github.com/WordPress/action-wp-playground-pr-preview) action, set up as in [Plugin Check](https://github.com/WordPress/plugin-check): `.github/workflows/pr-playground-preview.yml` builds the plugin zip with read-only permissions, and `.github/workflows/pr-playground-preview-publish.yml` publishes it and adds the button, without running the pull request's code.

To try a branch by hand, copy [tests/playground/blueprint.json](tests/playground/blueprint.json) and change `ref` to the branch. The CLI works too:

```bash
npx @wp-playground/cli server --blueprint=tests/playground/blueprint.json
```

## Development

```bash
composer install
bash bin/install-wp-tests.sh wordpress_test root root 127.0.0.1 latest
composer test
composer lint
```

The plugin adds a `post_locale` column to the posts table on activation and drops it on uninstall. Run `wp lang backfill` to store a language on posts saved before activation; cron does it in the background too.
