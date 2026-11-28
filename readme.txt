=== GlobeSign Speed Optimization ===
Contributors: globesign
Tags: cache, performance, speed, minify, lazy load
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.5.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Page cache, minification, JS defer & delay, lazy loading and database cleanup, built to never break your site.

== Description ==

**GlobeSign Speed Optimization** gives you the core features of premium caching plugins with one design rule: *it must never break your site.*

Safe optimizations are switched on the moment you activate it. Everything that can change how your theme's scripts run is off until you try it in **Test mode**, where only you see the optimized version.

= Speed features =

* **Page cache** via advanced-cache.php, with an automatic compatibility mode when that isn't possible
* **Smart purging** when posts, comments, menus, widgets or the theme change
* **Background preloading** so visitors never hit an empty cache
* **Browser caching and GZIP** (.htaccess on Apache and LiteSpeed)
* **Minify HTML and CSS**. Your original files are never modified, and the plugin never writes JavaScript files.
* **Asset Manager**: scan any page and stop plugin CSS/JS from loading where it isn't used (for example, a form plugin's files everywhere except the contact page)
* **Combine CSS** (opt-in): merges stylesheets that already load back to back, keeping the exact cascade order
* **Defer JavaScript**, keeping execution order (inline scripts included)
* **Delay JavaScript until interaction** for analytics, pixels and chat widgets
* **Native lazy loading** for images and iframes, skipping above-the-fold images to protect LCP
* **Preload your LCP image** (separately for mobile and desktop) so the biggest image starts downloading immediately
* **font-display: swap** for Google Fonts and your theme's own text and icon fonts
* **Preconnect, DNS prefetch and font preloading**
* **Add missing image dimensions** to reduce layout shift (CLS)
* **Remove bloat**: emoji script, embeds, Dashicons, jQuery Migrate, XML-RPC, Heartbeat control and revision limits
* **Database cleanup**: revisions, auto-drafts, spam, trash, expired transients and table optimization, manual or scheduled
* **Hosting cache aware**: detects SiteGround, Kinsta, Cloudflare, LiteSpeed and Varnish page caches, purges them where the host allows it, and tells you how otherwise
* WooCommerce and Easy Digital Downloads aware: carts, checkouts and accounts are never cached

= How it stays safe =

* **Conservative defaults**: only universally safe features are on out of the box.
* **Test mode**: preview CSS/JS/HTML optimizations as an admin with `?gsso_test=1` while visitors keep seeing the normal site.
* **Isolated steps**: if any optimization fails or produces broken HTML, it is skipped and logged, and the page is still served.
* Pages are only cached when they are complete, return HTTP 200 and contain no PHP errors.
* .htaccess and wp-config.php changes are limited to clearly marked lines, health-checked with a loopback request, and reverted automatically if the site stops responding. No copies of these files are ever written anywhere.
* It never overwrites another plugin's advanced-cache.php. It detects competing optimization plugins and pauses the features that overlap.
* Logged-in users, page-builder editors, AMP pages, carts and checkouts are never optimized or cached.
* Per-page "don't cache" and "don't optimize" switches in the editor.
* Emergency switch: `define( 'GSSO_DISABLE', true );` in wp-config.php.
* Deactivation removes every change it made to your server files.

= A fast, friendly settings page =

Settings save instantly without reloading the page, every option has plain-English help and a Safe / Test first / Advanced label, and you can search all settings from one box. Quick actions clear or preload the cache in the background.

= Website maintenance by GlobeSign =

GlobeSign Speed Optimization is built by [GlobeSign](https://www.globesign.com/), a web design and development agency. If you'd rather have experts look after your site, the plugin's sidebar and **GlobeSign Speed → Care Plans** page show our optional website maintenance packages. The plugin is fully functional without them: nothing is locked, limited or time-restricted.

== Installation ==

1. In your dashboard go to **Plugins → Add New**, search for "GlobeSign Speed Optimization", then install and activate it. Or upload the zip via **Plugins → Add New → Upload Plugin**.
2. Deactivate any other caching or optimization plugin.
3. Open **GlobeSign Speed → Settings**. The safe features are already active.
4. Turn on **Test mode** (Safety & Tools), enable CSS/JS options one at a time, and preview with `?gsso_test=1`.
5. Turn off Test mode when everything looks right.

== Privacy ==

GlobeSign Speed Optimization does not collect any data by default.

After activation, an administrator is asked once whether to share basic usage information with GlobeSign. Only if they click **Allow**, the plugin sends the following to https://globesign.com when sharing is turned on, when the plugin is activated or deactivated, and about once a week:

* the site address (home URL) and a random site ID created by the plugin
* the WordPress, PHP and plugin versions
* the site language, and whether it is a multisite

No visitor data, page content, settings, email addresses or user information are ever sent. Sharing can be turned off at any time under **Safety & Tools → Usage sharing**, and nothing is sent after that. The data is used only to see which versions and environments to support. GlobeSign's privacy policy: https://www.globesign.com/privacy-policy/

== Frequently Asked Questions ==

= How do I check the cache works? =

Open your site in a private window and check the response headers in your browser's developer tools (Network tab). `X-GSSO-Cache: HIT` means the page came from the cache.

= My site uses Nginx. Does it work? =

Yes. Page caching, minification and all front-end optimizations work. Browser caching and GZIP must be configured on the server, and most hosts already do this.

= Something looks broken. What do I do? =

Turn off the last option you enabled and save; the cache clears automatically. You can also switch off optimization for a single page from its editor sidebar, or click **Reset to safe defaults** under Safety & Tools. If you can't reach wp-admin, add `define( 'GSSO_DISABLE', true );` to wp-config.php.

= Why doesn't it combine JavaScript? =

Combining scripts changes when and in what scope they run, which is a common cause of broken menus, sliders and forms, and on HTTP/2 servers it rarely makes pages faster. Defer and Delay JavaScript give the real gains safely. Use the Asset Manager to remove scripts a page doesn't need.

= Can I use it with another cache plugin? =

We recommend using one optimization plugin. If another one is active, GlobeSign Speed Optimization detects it and pauses the overlapping features automatically to avoid conflicts.

= Does it work with WooCommerce? =

Yes. Cart, checkout and account pages, and visitors with items in their cart, are never served from cache.

= Can I hide the GlobeSign Care Plans? =

Yes. Each admin can collapse the plans panel, and it stays collapsed for them. To hide it for everyone, add `define( 'GSSO_WHITE_LABEL', true );` to wp-config.php.

== External services ==

GlobeSign Speed Optimization does **not** connect to any external service and does not send any data to GlobeSign or to any third party.

* **Requests to your own site only.** Cache preloading, the hosting-cache check, the Asset Manager page scan and the .htaccess / wp-config.php health checks send ordinary HTTP requests to your own website's URLs. Nothing leaves your own domain.
* **Third-party domain names in the settings are text patterns, not connections.** The default "Scripts to delay" list contains domain names such as googletagmanager.com, connect.facebook.net, hotjar.com, clarity.ms or recaptcha/api.js. The plugin only uses them to recognise script tags your site *already* includes (added by your theme or other plugins) and to load those scripts after the visitor interacts with the page. The plugin itself never loads, calls or contacts these services. Likewise, fonts.googleapis.com links already on your page only get `display=swap` added.
* **Links to globesign.com.** The Care Plans sidebar, the Care Plans page and the "Get help" buttons are ordinary links to [globesign.com](https://www.globesign.com/). Nothing is loaded from globesign.com, and you only visit it if you click a link. (The only data ever sent to GlobeSign is the opt-in usage sharing described under Privacy.) The links carry campaign tags (utm_source, utm_medium, utm_campaign, utm_content) so GlobeSign knows the visit came from the plugin; no information about your site or its users is included. See GlobeSign's [privacy policy](https://www.globesign.com/privacy-policy/).

== Screenshots ==

1. Dashboard: cache status, quick actions and the recommended rollout steps.
2. CSS & JavaScript: every option labelled Safe, Test first or Advanced, with plain-English help.
3. Find any setting instantly from the search box.
4. Database cleanup with counts that load in the background.
5. Optional GlobeSign website maintenance packages.
6. Real result on an Elementor site: mobile PageSpeed 41 to 91 with GlobeSign Speed Optimization plus two Elementor fixes (popup on scroll, no hero entrance animation).

== Changelog ==

= 1.5.8 =
* New: after two weeks of use, a one-time, dismissible message on the plugin's own settings screen asks whether you'd like to leave a review on WordPress.org. "Maybe later" asks once more after 30 days; "Leave a review" or "Don't ask again" stop it for good. It never appears elsewhere in wp-admin.
* New: a short "rate it" link in the footer of the plugin's settings screens.

= 1.5.7 =
* Fix: WPBakery rows set to "Stretch row" stayed boxed on pages whose theme template doesn't load WPBakery's front-end script (for example StarKid's Home Page template). Full-width content inside them, such as a Slider Revolution slider, was cut off at the sides. The script is now loaded on those pages. Pages where WPBakery already loads it are unchanged.

= 1.5.6 =
* Fix: in 1.5.4 and 1.5.5, "Minify CSS" and "Combine CSS" stopped working (pages kept their original stylesheets). They work again; minified files are rebuilt automatically after updating.

= 1.5.5 =
* Code quality: clean Plugin Check results. Cache preloading no longer sets suppress_filters explicitly (the default is unchanged), and the remaining notices are documented.

= 1.5.4 =
* Change: the plugin no longer creates minified copies of JavaScript files. Scripts always load from their original location; Defer and Delay JavaScript work as before. Minified copies made by earlier versions are removed on update, and the page cache is cleared so no page still points at them. Minified CSS is unchanged.

= 1.5.3 =
* Fix: on StylemixThemes themes (Consulting and others), "Spacing" blocks were 0px tall until the page finished loading and then opened up, pushing everything down (a large layout shift on the Consulting hero). Their sizing now runs immediately, so the page doesn't jump. Resizing still adjusts them as before.

= 1.5.2 =
* Fix: Minify JavaScript could break a file containing an "if" (or "for"/"while") with an empty body, such as  if ( ... ) ;  which made the browser reject the whole file. On the Consulting theme this stopped text from fading in. Minified files now keep that semicolon.
* Fix: in "Listed" Delay JavaScript mode, scripts that depend on a delayed script are now delayed with it. Before, Contact Form 7's reCAPTCHA code could run before the delayed Google reCAPTCHA and fail with "grecaptcha is not defined", so forms didn't get their reCAPTCHA token.

= 1.5.1 =
* Fix: saving, publishing or trashing a template or code that appears on every page now clears the page cache. This covers Elementor Custom Code, Theme Builder templates (header, footer, popups), Site Settings and custom fonts, block theme templates and template parts, synced patterns, and Divi, Bricks, Oxygen and Beaver Themer templates. Previously cached pages could keep the old version until the cache was cleared by hand.
* Change: delayed scripts now also load 10 seconds after the page has finished loading, even without interaction, so analytics counts visitors who never scroll or tap. Existing sites still on the old default (0) are moved to 10 once; set it back to 0 under JavaScript if you prefer.
* Change: the delay timer now starts after the page has loaded, so delayed scripts never compete with loading.
* Improved: the JavaScript tab explains why delayed tags don't show up in tag checkers and how to load a tag immediately.

= 1.5.0 =
* New: optional usage sharing. Administrators are asked once whether to share the site address, WordPress, PHP and plugin versions with GlobeSign; nothing is sent unless they click Allow, and it can be turned off any time under Safety & Tools. See the Privacy section.

= 1.4.2 =
* Improved: preloading is gentler on shared hosting. It rests between pages for as long as each page took to build, and if the server answers with an error (502, 503, 508 and similar) it pauses for 10 minutes and logs why, instead of continuing.

= 1.4.1 =
* Fixed: on some sites no pages were cached or optimized, because another plugin closed WordPress's page buffer early. The plugin now opens its own page buffer before other plugins load and closes it itself at the end of the request, so other plugins' buffers can't interfere.
* Fixed: cache preloading could stall for hours, because WP-Cron rarely runs once pages are cached. Each run now works for up to 20 seconds instead of 5 pages a minute, and the dashboard keeps preloading moving (with a live count) while it is open.
* Fixed: preloading now passes through Nginx or Varnish caches in front of WordPress, so pages are really rebuilt.
* New: detects Nginx server caches (X-Proxy-Cache) on cPanel and similar hosts.

= 1.4.0 =
* New: Asset Manager. Scan any page to see every stylesheet and script it loads, then unload files on specific pages, or load them only on the pages that need them. Paths support * wildcards. Files another loaded file depends on are always kept, and core files like jQuery can't be unloaded. Rules follow Test mode.
* New: Combine CSS (off by default, Test first). Stylesheets in the head that already load one after another, with the same media, are merged into one minified file. Inline styles, excluded files and files using @import stay where they are, so the cascade order never changes. If the combined file fails validation, the original files are used.

= 1.3.2 =
* Plugin icon now uses the GlobeSign logo ring.

= 1.3.1 =
* HTML optimization and page caching now use the WordPress 6.9+ template enhancement output buffer (the plugin no longer opens its own output buffer). Requires WordPress 6.9 or newer.

= 1.3.0 =
* Renamed to GlobeSign Speed Optimization (slug: globesign-speed-optimization).
* Page-cache settings for the drop-in are now stored as a plain JSON file in wp-content/cache/gsso/config/. No PHP files or copies of wp-config.php/.htaccess are written; older backup folders are removed automatically on upgrade.
* Removed the optional remote package feed; the plugin makes no external requests.
* Status notices now appear only on the plugin's own pages and the Plugins screen.

= 1.2.0 =
* New: hosting page cache detection (SiteGround Dynamic Cache, Kinsta, Cloudflare, LiteSpeed, Varnish). It is purged automatically where the host provides a purge function; otherwise you get a clear reminder of how to flush it.
* New: "Let GlobeSign Speed manage page caching" stops a host cache from serving stale copies by telling it not to store pages.
* New: preload key (LCP) images, with optional mobile-only or desktop-only loading.
* New: font-display: swap for self-hosted theme and icon fonts in inline styles and minified stylesheets.
* Improved: Google reCAPTCHA is now delayed until interaction by default (saves about 1.5 MB and 2 s of processing on mobile). Sites still using the default lists are upgraded automatically.
* Improved: large theme stylesheets (up to 3 MB) are now minified.

= 1.1.0 =
* New: dedicated admin menu. The old Settings → GlobeSign Speed link redirects automatically.
* New: settings save instantly without a page reload, and fall back to a normal save if anything goes wrong.
* New: quick actions (clear cache, preload, clear minified CSS/JS) run in the background and update the dashboard counts.
* New: "Find a setting" search across every tab. Press / to focus it; Ctrl/Cmd+S saves.
* New: unsaved-changes indicator.
* New: optional GlobeSign Care Plans sidebar and page, which each admin can collapse. Hide it entirely with GSSO_WHITE_LABEL.
* Improved: faster settings page. Database counts load only when the Database tab is opened, and cache statistics are cached briefly.
* Improved: uses WordPress file helpers (wp_delete_file, wp_is_writable) wherever WordPress is loaded.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.5.8 =
Adds an optional, one-time review request on the plugin's settings screen. No other changes.

= 1.5.7 =
Fixes boxed, cut-off full-width WPBakery rows and sliders on themes whose page templates skip WPBakery's script.

= 1.5.6 =
Restores Minify CSS and Combine CSS, which stopped working in 1.5.4 and 1.5.5. Recommended for everyone.

= 1.5.5 =
Code-quality update with clean Plugin Check results. No change in behaviour.

= 1.5.4 =
JavaScript files are no longer copied or minified; earlier copies are removed and the page cache is rebuilt. Defer and Delay JavaScript are unchanged.

= 1.5.3 =
Stops the page jumping on StylemixThemes themes (Consulting and others) caused by spacing blocks opening after load.

= 1.5.2 =
Fixes a JavaScript minification bug that could hide animated text on some themes, and reCAPTCHA errors on Contact Form 7 when delaying scripts.

= 1.5.1 =
Clears the cache when Elementor Custom Code, theme templates or site settings change; delayed analytics now load 10 seconds after page load.

= 1.5.0 =
Adds optional, opt-in usage sharing (off unless you allow it).

= 1.4.2 =
Gentler cache preloading on shared hosting.

= 1.4.1 =
Fixes pages not being cached or optimized on sites where another plugin interferes with output buffering, and makes preloading much faster.

= 1.4.0 =
New Asset Manager to unload unused plugin CSS/JS per page, and opt-in Combine CSS.

= 1.3.2 =
New GlobeSign icon. No functional changes.

= 1.3.1 =
Uses the WordPress core output buffer for optimization and caching. Requires WordPress 6.9+.

= 1.3.0 =
New name (GlobeSign Speed Optimization), safer storage of cache settings, and no external requests.

= 1.2.0 =
Fixes stale pages on hosts with their own page cache (e.g. SiteGround), adds LCP image preload and theme font-display, and delays reCAPTCHA.

= 1.1.0 =
New name and "GlobeSign Speed" menu, instant saving and settings search. All your settings are kept.

== Third-party libraries ==

Includes [matthiasmullie/minify](https://github.com/matthiasmullie/minify) and [matthiasmullie/path-converter](https://github.com/matthiasmullie/path-converter), both MIT licensed (GPL compatible).
