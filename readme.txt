=== Lang ===
Contributors: davidperez
Tags: multilingual, translation, languages, i18n, hreflang
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Feature plugin exploring multilingual content for WordPress core: site languages, a language per post, and posts linked as translations.

== Description ==

Lang explores what multilingual content in WordPress core could look like. It gives every post a language and links posts that translate each other, with as little new code as possible, so the model can be discussed and tested before anything is proposed for core.

**Status: early exploration. Not for production sites.**

What it does:

* **Settings → General → Content languages:** the site language is the default. Add more languages.
* **Editor:** a Language row in the post summary to change the language of a post, and one row per other language with its translation or an "Add translation" button.
* **Front end:** each post page shows in its language, with the right `lang` attribute and `hreflang` links to its translations.
* **For developers:** PHP functions, REST fields and a REST route, and abilities for AI agents and MCP clients.

Lang doesn't translate text by itself. It stores which language each post is in and which posts belong together. Translation services, AI tools and other plugins can build on that.

The code, the roadmap and the discussion are on [GitHub](https://github.com/davidperezgar/lang).

== Installation ==

1. Install and activate Lang.
2. Go to Settings → General and add your content languages.
3. Open a post. In the post summary, set its language and add translations.

== Frequently Asked Questions ==

= Can I use Lang on a live site? =

Not yet. Lang is an early exploration of a model for WordPress core. Things will change between versions. Try it on a test site, or in WordPress Playground.

= Does Lang translate my content? =

No. Lang keeps track of languages and translations. A new translation starts as a copy of the original, which you, a translator or a translation tool then translate.

= What does Lang change in my database? =

It adds a `post_locale` column to the posts table, to store each post's language. That keeps lists in one language fast, even on large sites. Posts saved before Lang was activated get the default language in the background, or right away with `wp lang backfill`.

= What happens when I delete Lang? =

Your data is kept. WordPress says a plugin with an uninstall routine "will also delete its data", but Lang's uninstall routine keeps what matters:

* Each post's language is saved in a hidden custom field before the column is removed.
* Your languages and the links between translations stay.
* If you install Lang again, every language comes back as soon as you activate it.

= How do I remove all of Lang's data? =

Add this line to `wp-config.php` before you delete the plugin:

`define( 'LANG_DELETE_DATA_ON_UNINSTALL', true );`

= Can I move a site that uses Lang? =

Yes. A normal WordPress export (Tools → Export) includes each post's language and its translation links. Import the file on a site with Lang active.

= Can I use Lang together with another multilingual plugin? =

Please don't. Two plugins that both decide the language of a page will get in each other's way. Test Lang on a site without another multilingual plugin.

= Where can I give feedback? =

Open an issue or a pull request on [GitHub](https://github.com/davidperezgar/lang).

== Changelog ==

= 0.1.0 =
* First version: site languages, a language per post, translations linked as groups, editor panel, hreflang, REST API and abilities.
