=== Chatty by PersonaliAI ===
Contributors: tharindudama
Tags: chatbot, ai chatbot, live chat, customer support, chat widget
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.2
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add the Chatty AI chatbot to your WordPress site in seconds — trained on your website content, zero code required.

== Description ==

Chatty is an AI customer support and lead generation chat widget that answers visitor questions using your own website content, captures qualified leads, and automates support — 24/7 without coding.

This plugin seamlessly embeds your Chatty AI chatbot onto your WordPress site. Simply paste your Bot ID from your [Chatty dashboard](https://chatty.personaliai.com/dashboard) and save, or embed your bot anywhere using `[chatty_widget]` / `[personaliai_chat]` shortcodes.

= Key Features =

* **Zero Code Required** — Configure everything from Settings → Chatty Widget.
* **Shortcodes & Inline Embeds** — Use `[chatty_widget]` or `[personaliai_chat]` to embed inline support panels (`inline="true"`) or override the bot, accent color, and launcher position per page.
* **Self-Hosted & Enterprise Ready** — Optional Chatty Host URL setting lets you point the plugin at a self-hosted HTTPS Chatty deployment (or localhost for development).
* **Secure Logged-In User Identification** — Integrates via the `chatty_identity_jwt` filter hook so sites can mint short-lived HS256 JWTs server-side and call `window.Chatty.identify()` without exposing secrets to the browser.
* **Trained on Your Content** — Answers questions based on your website pages, uploaded docs, and custom knowledge base.
* **Native Shadow DOM Widget** — Featherweight, non-blocking deferred script with crisp rendering and zero iframe styling conflicts.
* **Works with Any Theme** — Compatible with classic themes, full-site editing (FSE) block themes, and page builders like Elementor, Divi, and Beaver Builder.
* **WooCommerce HPOS Compatible** — Declares High-Performance Order Storage (`custom_order_tables`) compatibility and works seamlessly across product and store pages.
* **Page-Level Targeting** — Display the floating widget across your whole site, include specific page IDs/URL patterns only, exclude selected pages, or disable global floating mode to use shortcodes exclusively.
* **Multisite Clean Uninstall** — Removing the plugin cleans up settings across every site in a WordPress multisite network.
* **Admin Visibility Toggle** — Option to hide the widget for logged-in administrators while working on the site.
* **Custom Appearance** — Customize accent color, launcher position (bottom-right / bottom-left), mobile fullscreen behavior, proactive greeting bubbles, and chime sounds.

= Requirements & Third-Party Service =

This plugin requires an active [Chatty](https://chatty.personaliai.com) account (or a self-hosted Chatty instance) and a bot created in your dashboard.

When using the hosted Chatty Cloud service:

* **Service Name**: Chatty AI Platform (provided by PersonaliAI)
* **Service Website**: [https://chatty.personaliai.com](https://chatty.personaliai.com)
* **Widget Delivery**: Enqueues `widget.js` from your configured Chatty Host URL (default: `https://chatty.personaliai.com/widget.js`).
* **Data Transmission**: When website visitors interact with the chat widget, their messages and session identifiers are transmitted securely over HTTPS to your Chatty backend (`https://api.chatty.personaliai.com` for Chatty Cloud) to generate real-time AI responses using your configured bot and knowledge base.
* **Terms of Service**: [https://chatty.personaliai.com/terms](https://chatty.personaliai.com/terms)
* **Privacy Policy**: [https://chatty.personaliai.com/privacy](https://chatty.personaliai.com/privacy)

== Installation ==

1. In your WordPress admin, go to **Plugins → Add New** and search for `Chatty by PersonaliAI` (or upload the `chatty-by-personaliai.zip` file).
2. Click **Install Now**, then click **Activate**.
3. Go to **Settings → Chatty Widget** in your WordPress admin menu.
4. Paste your **Bot ID** (available under the "Embed & Integrate" tab in your [Chatty Dashboard](https://chatty.personaliai.com/dashboard)).
5. Click **Save Changes** — your AI chatbot is now live on your site!

== Frequently Asked Questions ==

= Where do I find my Bot ID? =

Log in to your [Chatty Dashboard](https://chatty.personaliai.com/dashboard), select your bot, and open the **Embed & Integrate** tab. Your Bot ID is shown right at the top.

= Can I embed the chatbot inline on a specific page? =

Yes. Add `[chatty_widget inline="true" height="650px"]` or `[personaliai_chat inline="true" height="650px" width="100%"]` inside any Gutenberg Shortcode block, Elementor widget, or classic editor page. You can also pass `bot_id`, `position` (`bottom-left` / `bottom-right`), and `color` attributes.

= How do I identify logged-in WordPress users safely? =

Hook into the `chatty_identity_jwt` filter in your theme or site plugin to return a short-lived HS256 JWT minted server-side from your Chatty inbox identity signing secret. The plugin automatically attaches a `window.Chatty.identify()` call after `chatty:ready` without ever exposing your signing secret in client code.

= Does this slow down my website? =

No. The widget script loads asynchronously in the footer with the `defer` attribute (native script strategy on WordPress 6.3+ and an automatic `defer` fallback on WordPress 5.8–6.2). It does not block page rendering.

= Does this work with WooCommerce and HPOS? =

Yes. The plugin declares compatibility with WooCommerce High-Performance Order Storage (HPOS) and works across store, product, cart, and account pages.

= Can I hide the widget on specific pages? =

Yes. In **Settings → Chatty Widget**, set **Display Mode** to **Exclude** and enter Page IDs or URL patterns (e.g. `15, /checkout/*, /my-account/*`). Query strings such as `?utm_source=` and trailing slashes are normalized automatically.

= Can I use a self-hosted Chatty instance? =

Yes. Set the **Chatty Host URL** field in **Settings → Chatty Widget** to your HTTPS Chatty host (HTTP is permitted only for `localhost` / `127.0.0.1`).

== Screenshots ==

1. Chatty settings screen in WordPress admin for Bot ID, host URL, floating toggle, and display options.
2. The live AI chat widget active on a WordPress website.
3. Proactive greeting bubble capturing visitor attention.

== Changelog ==

= 1.3.0 =
* Added `[chatty_widget]` and `[personaliai_chat]` shortcodes supporting inline iframe embeds (`inline="true"`, `height`, `width`) and per-page floating overrides (`bot_id`, `position`, `color`).
* Added `chatty_identity_jwt` filter hook for safe server-minted `window.Chatty.identify()` integration for logged-in WordPress users.
* Added optional **Chatty Host URL** (`api_host`) setting for self-hosted deployments (HTTPS enforced except localhost) and **Floating Widget** (`enable_floating`) toggle.
* Declared WooCommerce High-Performance Order Storage (HPOS) compatibility via `before_woocommerce_init`.
* Exposed singleton `Chatty_Widget_Plugin::instance()` initialized on `plugins_loaded` with `defined()` / `class_exists()` guards so themes and plugins can cleanly unhook actions.
* Hardened page targeting: fixed PHP 7.2–7.4 loose comparison bug on `get_queried_object_id() === 0`, properly escaped `#` in URL pattern regexes, stripped query strings and normalized trailing slashes, and derived site host from `home_url()` instead of raw `$_SERVER['HTTP_HOST']`.
* Hardened script attribute injection using `WP_HTML_Tag_Processor` (WP 6.2+) with a single-replacement regex fallback and a `defer` fallback for WordPress < 6.3.
* Hardened settings sanitization with non-array guards, strict Bot ID format validation, newline-safe hex color validation, and multisite cleanup on uninstall.

= 1.2.0 =
* Renamed the plugin to "Chatty by PersonaliAI" (slug: chatty-by-personaliai) for WordPress.org directory approval — distinguishes it from other "Chatty"-named services.

= 1.1.0 =
* Added page targeting: include or exclude specific pages and URL patterns.
* Added option to hide widget for logged-in administrators.
* Enhanced input validation and admin feedback notices.
* Added service disclosures for WordPress.org directory compliance.

= 1.0.0 =
* Initial release.
