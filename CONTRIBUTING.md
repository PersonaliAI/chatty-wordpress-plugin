# Contributing to the Chatty WordPress Plugin

Thanks for considering a contribution — patches, bug reports, and
compatibility fixes against real themes/plugins are all welcome.

## Development setup

There's no build step — this is a plain WordPress plugin. To work on it
against a real WordPress install:

```bash
git clone https://github.com/PersonaliAI/chatty-wordpress-plugin.git
cd chatty-wordpress-plugin
ln -s "$(pwd)/chatty-by-personaliai" /path/to/wordpress/wp-content/plugins/chatty-by-personaliai
```

Then activate **Chatty by PersonaliAI** from the WordPress admin's Plugins page
and set a Bot ID under **Settings → Chatty Widget**.

Requires PHP 7.2+ and WordPress 5.8+ (matches the plugin header's own
`Requires PHP` / `Requires at least`).

## Project structure

```text
chatty-by-personaliai/
  chatty-by-personaliai.php                 Plugin bootstrap, constants, and WordPress/WooCommerce hooks
  includes/
    class-chatty-widget-plugin.php          Main plugin class: settings, sanitization, page targeting,
                                            shortcodes, identity JWT hook, and script attribute injection
  readme.txt                                WordPress.org plugin-directory-format readme
  uninstall.php                             Deletes plugin settings across single-site and multisite installs
tests/
  bootstrap.php                             PHPUnit + Brain\Monkey bootstrap
  TestCase.php                              Base test case
  SanitizeSettingsTest.php                  Settings validation tests
  UrlMatchesPatternsTest.php                URL pattern matching tests
  AddScriptAttributesTest.php               Script tag attribute & defer fallback tests
  PageTargetingAndShortcodeTest.php         Page targeting, shortcode, and identity JWT hook tests
```

Everything lives in one option, `chatty_widget_settings`, read through
`get_settings()` and written through `sanitize_settings()` — if you add a
new setting, both of those plus `uninstall.php`'s cleanup (nothing extra
needed there since it deletes the whole option across single-site and multisite)
are the places to touch.

## WordPress Coding Standards & Tests

This repo follows [WPCS](https://github.com/WordPress/WordPress-Coding-Standards) —
tabs for indentation, spaces inside parentheses (`if ( $x )`, not `if($x)`),
Yoda conditions, and everything user-supplied sanitized on the way in and
escaped on the way out (`esc_attr()`, `esc_html()`, `esc_url()`, etc.).

CI runs PHP syntax linting across all `.php` files, `phpcs` against
`WordPress-Extra`, and `phpunit` on every push and release:

```bash
composer install
find chatty-by-personaliai -name '*.php' -print0 | xargs -0 -n1 php -l
vendor/bin/phpcs --standard=WordPress-Extra --extensions=php chatty-by-personaliai/
vendor/bin/phpunit
```

## Pull requests

- Keep PRs scoped to one change.
- Explain *why*, not just *what* — especially for anything touching
  sanitization, page targeting, or the settings schema.
- CI must pass before merge.

## Reporting bugs

Open an issue with: the plugin version, WordPress version, theme name, and
a minimal repro (which settings you configured and what happened vs. what
you expected).
