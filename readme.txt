=== WPOptimizing ===
Contributors: artprojectgroup
Tags: performance, cleanup, database, cache, optimization
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.5.3
License: GNU General Public License v3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Speeds up WordPress with a page cache, an object cache and front-end tweaks, and cleans up leftovers knowing which plugin or theme owns each one.

== Description ==

**WPOptimizing** measures where the time goes, speeds the site up (page cache, object cache, query deduplication, autoload, CSS and JavaScript, images, delivery) and cleans up what is left over, knowing *who* owns each database record and file before you delete anything. Its page cache is off until you turn it on, and it only serves copies to anonymous visitors: logged-in users, carts, checkout, forms that set a cookie, searches and the admin always get a freshly built page, and every change to the content purges the pages it appears on.

Most cleanup plugins delete blindly. WPOptimizing attributes every option, post/user/term meta, custom post type, taxonomy, shortcode, widget, cron job, Action Scheduler action and file to its owning plugin or theme using a multi-level confidence system, so you always know what you are deleting and why.

= Attribution & analysis =

* **Attribution-aware orphan detection** of the database and filesystem, with a confidence level for every item instead of guesswork.
* **Static code scanner** that reads each plugin and theme's source and resolves constants, variables and concatenations, attributing keys even before the data exists.
* **Real-time runtime map**: a lightweight must-use plugin records which extension registers each item as it runs, with effectively zero cost when nothing has changed.
* **Optional shared dataset** (opt-in, reciprocal, off by default): only names, sizes and frequencies are exchanged — never values or content. See External services below.
* **Manual attribution**: tell WPOptimizing who really owns an item when the automatic attribution is wrong or missing; your rule outranks every automatic source.
* **Analysis results** in one screen with a filter by state — To identify, Orphans, Inactive, Empty and In use — every list complete, searchable and paginated.
* **Kill switch**: `define( 'WPOPT_DISABLE', true );` in `wp-config.php` stands down everything that loads before the plugin (the drop-ins and the must-use runtime) without FTP, database changes or deactivation.

= Cleanup =

* **Delete what the analysis attributes** — orphan options, meta, tables, files, cron events and empty records — and **uninstall leftover extensions**, one at a time, always backup-first and restorable from the Backups tab.
* **General cleanup**: post revisions, auto-drafts, trashed posts, spam/pending/trashed comments, pingbacks/trackbacks, expired (or all) transients, oEmbed caches, unused tags, orphaned and duplicate metadata, Action Scheduler logs and table optimization.
* **Quick profiles** (Recommended, Safe, Blog, WooCommerce, Membership, Agency) apply cleanup, performance and front-end settings in one click — from Settings or the welcome wizard.
* **Dry-run preview**, detailed logs and a printable report.
* **Backup-first**: orphan, autoload, empty-row, cron and media deletions, the general cleanup, uninstalls and the .htaccess and wp-config.php edits are backed up first and restorable from Backups; if the backup cannot be written, nothing is changed. Custom post types and taxonomies are never auto-deleted.

= Performance =

* **Page cache** (opt-in, single sites): serves a static copy of each page to anonymous visitors through `advanced-cache.php`, so most visits never start WordPress. Fixed safety exclusions that cannot be removed (logged-in users, sessions, carts and checkout, the admin, REST, AJAX, feeds, searches, any page that sets a cookie or says it must not be stored), plus your own exclusions by URL, cookie, browser, query parameter and page type. Pages are purged when the content they show changes, rebuilt after 1 to 12 hours (inside the life of WordPress' security tokens), stored compressed with gzip, served stale for a moment while one request rebuilds them, kept apart per currency and language, and optionally per device. A "Purge this page" toolbar button, WP-Cron kept running on cached sites, and it refuses to run next to another page cache or a hosting cache it cannot purge. Not available on multisite networks.
* **Persistent object cache** drop-in (Redis, Memcached, APCu or built-in SQLite) with hit-rate analytics; honours the WP_REDIS_* constants and never serves stale data after an outage.
* **Query deduplication** drop-in that collapses identical reads within a request and attributes duplicate queries to the responsible plugin or theme.
* **Database and Redis diagnosis** that lists only what needs fixing, each with the setting that fixes it.
* **Autoload management**: see the weight of every autoloaded option and who owns it, disable the heavy ones, run Smart Deactivation/Activation, all reversible.
* **Tables**: engine, size and recoverable overhead, OPTIMIZE, MyISAM → InnoDB conversion, automatic nightly check, repair and optimization, and a warning when a table is damaged.
* **Cron**: flags and removes orphaned scheduled events left by uninstalled plugins.
* **CSS and JavaScript minification** (opt-in), with test mode and exclusions.
* **Front-end performance** (opt-in): Speculative Loading, LCP image priority and lazy-loading with exclusions, parts of the page drawn as they come near (`content-visibility`), resource hints and a Server-Timing diagnostic.
* **Video and map facades** (opt-in): YouTube and Vimeo show the thumbnail and load the player only on click; Google Maps, if you choose it, waits behind a "Show map" button.
* **Heartbeat control** by area (admin, editor, front end) and cached dashboard comment counts.
* **Host and plugin cache coexistence**: detects WP Rocket, LiteSpeed, SiteGround Speed Optimizer, W3 Total Cache, WP Super Cache, Kinsta, Varnish and many more, and purges them after a cleanup and whenever content changes (WP Engine, Kinsta, SiteGround, Cloudways, Pressable, Nginx Helper, RunCloud, GridPane, Pantheon), plus a one-click "Clear all caches". What an old cache plugin left behind (.htaccess rules, its advanced-cache.php, a second WP_CACHE line) is cleaned up with a backup.
* **Works with Kheroa**: the page cache stores and serves the pages it publishes without changing their HTML, and purges only the address that changes.
* **Import from another plugin**: brings over the settings of WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround Speed Optimizer, Perfmatters, FlyingPress, Breeze, WP-Optimize, Powered Cache, xSpeed, Hummingbird, Autoptimize, Cache Enabler, Comet Cache, Swift Performance, SpeedyCache, Jetpack Boost, Super Page Cache, Redis Object Cache, WP Redis, SQLite Object Cache, Cachify, Fast Velocity Minify, Heartbeat Control, Disable Emojis and Lazy Load for Videos, with a preview and one-click undo; credentials are never copied and nothing is switched on that was not on there.
* **Cloudflare purge** with your own API token: everything when the caches are flushed, only the affected pages when content changes.
* **Browser cache and compression** through a managed .htaccess block.
* **History**: baseline-vs-now metrics with inline sparklines, and PageSpeed Insights / Chrome UX Report scores on demand.
* **PageSpeed measurement**: every kind of page on mobile and desktop, in performance, accessibility, best practices and SEO, on demand or automatically; says what fails, who fixes it and links to the setting, with accessibility recommendations and the steps to get a free Google key.

= Media =

* Orphaned files and thumbnails and potentially unused attachments — deletable, always backup-first — and a count of the exact-content duplicate images.
* **Images**: scale down oversized uploads (WordPress' own handling, which keeps the full-size original), and serve the WebP/AVIF copies an image already has on the front-end with a fallback to the original.

= Tools & scale =

* **MainWP**: with the MainWP Child connected, the site shows its WPOptimizing status in the MainWP Dashboard, which can analyse it and flush its caches.
* **Multisite**: each site analyses and cleans its own data, and a plugin or theme that any site of the network uses cannot be uninstalled. An in-plugin **Documentation** tab and a toolbar menu (analyze / clean / flush).
* **Contextual help** on every screen, in the native Help tab of WordPress: one panel per tab and settings section, each linking to its section of the documentation, in Spanish or English.
* **Built for huge databases**: the analysis runs asynchronously in stages, switches the heaviest counts to fast approximate queries on very large installs and caps per-query time.

= 7-level confidence system =

* **Manual** — You said so yourself. Outranks every automatic source.
* **Sure** — Captured live on your site, by a plugin whose own namespace the item belongs to.
* **Likely** — Snapshot comparison between active/inactive states.
* **Possible** — Read from the extension's own code, or confirmed by several sites in the shared dataset.
* **Doubtful** — One claim only, outside the claimant's namespace. Review before deleting.
* **Estimated** — Prefix pattern match only. Review before deleting.
* **Undetermined** — No attribution possible. Never delete without manual review.

WPOptimizing Pro, sold separately at [wpoptimizing.com](https://wpoptimizing.com), adds serving cached pages without PHP, preload, Brotli, HTML minification, hit diagnostics, pages at Cloudflare's edge and logged-in users to the page cache, plus Smart Assets, delayed JavaScript, critical CSS, image optimization, the media library audit, scheduled cleanup, deletion in bulk and tools for agencies; this plugin works fully on its own.

= Requirements =

* WordPress 6.6 or higher
* PHP 7.4 or higher
* MySQL 5.7 / MariaDB 10.3 or higher
* Write access to wp-content/wpoptimizing/ and wp-content/mu-plugins/

= Languages =

English, plus complete Spanish (es_ES), German (de_DE), French (fr_FR), Italian (it_IT), Portuguese - Portugal (pt_PT), Russian (ru_RU), Arabic (ar) and Chinese Simplified (zh_CN) translations.

= Credits =

* [Plus Jakarta Sans](https://github.com/tokotype/PlusJakartaSans) by Tokotype — SIL Open Font License 1.1 (assets/fonts/PlusJakartaSans-OFL.txt).
* [Genericons](https://github.com/Automattic/Genericons) by Automattic — GPL-2.0-or-later.
* [matthiasmullie/minify](https://github.com/matthiasmullie/minify) and [matthiasmullie/path-converter](https://github.com/matthiasmullie/path-converter) by Matthias Mullie — MIT.
* [SelectWoo](https://github.com/woocommerce/selectWoo) by WooCommerce, based on Select2 — MIT.

= Documentation =

* Documentation in English: [artprojectgroup.com/documentation/wpoptimizing](https://artprojectgroup.com/documentation/wpoptimizing)
* Documentation in Spanish: [artprojectgroup.es/documentacion/wpoptimizing](https://artprojectgroup.es/documentacion/wpoptimizing)

== External services ==

WPOptimizing works without any of these. Each one is contacted only when the feature that needs it is used, always over HTTPS.

1. **WPOptimizing attribution gateway** (https://wpoptimizing.com) — only after you opt in to data sharing ("Help improve attribution accuracy" in the welcome wizard or in Settings › Shared dataset). It is off by default and, while it is off, the gateway is never contacted.
 - What is sent: your site's domain (to register the install and obtain a per-install token), and the names of options, meta keys, database tables and files, their sizes and how often they are seen, the slug of the plugin or theme that owns each one, and the handles and relative paths of the CSS/JS assets your pages load. Never option values, post or user content, or the contents of any record or file.
 - When: on a daily schedule and after an analysis (upload of that metadata and download of the shared attribution dataset), when you add a manual attribution rule (the rule you created is sent), when you use the attribution assistant (the names of the items you ask about are sent), and once more when the plugin is deactivated (a final upload of the same metadata).
 - Terms: https://wpoptimizing.com/legal-notice — Privacy: https://wpoptimizing.com/privacy-policy

2. **Google PageSpeed Insights API** (https://www.googleapis.com/pagespeedonline/) — when you run a PageSpeed test, test your API key, or switch on automatic measurement (then every day or every week, as you choose).
 - What is sent: the public URL of each page measured, the device, the categories, the language and, if you entered one, your Google API key.
 - Terms: https://policies.google.com/terms — Privacy: https://policies.google.com/privacy

3. **Chrome UX Report API** (https://chromeuxreport.googleapis.com) — only when you request the field-data history and have entered a Google API key.
 - What is sent: your site's public origin (home URL) and your Google API key.
 - Terms: https://policies.google.com/terms — Privacy: https://policies.google.com/privacy

4. **Cloudflare API** (https://api.cloudflare.com) — only when you enter a Cloudflare zone ID and your own API token in Cache › Cloudflare.
 - What is sent: your zone ID, the API token (as an authorization header) and the URLs to purge, and a request to purge everything when caches are flushed.
 - Terms: https://www.cloudflare.com/website-terms/ — Privacy: https://www.cloudflare.com/privacypolicy/

5. **WordPress.org Plugin and Theme Directory API** (https://api.wordpress.org) — the same public API WordPress uses to show and update plugins and themes.
 - What is sent: plugin and theme slugs. During an analysis, the slugs of extensions that are no longer installed but left data behind, to show their name instead of a bare slug; when you assign an owner by hand in the attribution picker, the text you type, to find matching plugins. Nothing about your site's content.
 - Terms: https://wordpress.org/about/ — Privacy: https://wordpress.org/about/privacy/

== Installation ==

1. Upload wpoptimizing.zip from Plugins › Add New › Upload Plugin, or copy the wpoptimizing folder to /wp-content/plugins/.
2. Activate the plugin through the Plugins screen.
3. Open WPOptimizing in the admin menu; the welcome wizard helps you pick a profile and the options you want.
4. Click Analyze now to run your first scan.
5. Review the results, starting with the Orphans list.

== Frequently Asked Questions ==

= Is it safe to delete low-confidence (Estimated / Undetermined) items? =

Not automatically. Estimated means the attribution is based on prefix matching, and Undetermined means no attribution was found. Only Manual, Sure, Likely and Possible items are offered for automatic cleanup; review the rest before deleting. Attributed deletions and the general cleanup create a backup first, restorable from the Backups tab.

= Does it cache my pages? Will it conflict with my host or cache plugin? =

Only if you turn its page cache on, in Cache › Page cache; it is off by default. It then keeps a copy of each page for anonymous visitors only: logged-in users, WooCommerce and EDD sessions, carts, checkout and account pages, the admin, searches and any page that sets a cookie or asks not to be stored are never cached, so a form or a cart is never served from someone else's copy. Pages are rebuilt within the life of WordPress' security tokens and purged when their content changes.

It will not run next to another page cache: if WP Rocket, LiteSpeed Cache, W3 Total Cache or your hosting already caches pages, WPOptimizing does not switch its own on and purges theirs after a cleanup instead. The object cache and the rest work alongside any of them.

= Will it slow down a very large site? =

The analysis runs in the background in stages, so it never blocks a visitor's request or times out. On very large databases it uses fast approximate queries, caps the time per query and samples its instrumentation, so the live site is protected.

= Is it compatible with WooCommerce and HPOS? =

Yes. WPOptimizing declares compatibility with High-Performance Order Storage and the cart/checkout blocks, never reads or writes order data directly, and only ever deletes post types and taxonomies that are no longer registered.

= Does it support WordPress Multisite? =

Yes. Each subsite scans, reviews and cleans its own data in isolation. The page cache is not available on multisite networks.

= Where are my backups stored? =

Locally, in wp-content/wpoptimizing/backups/.

= Does it send my data anywhere? =

Not unless you opt in to the shared dataset, and even then only names, sizes and frequencies, never values or content. See External services for every service the plugin can contact and when.

== Screenshots ==

1. Home: health score, what needs attention and the analysis results by state
2. Analysis results filtered by state, with each record attributed to its plugin or theme
3. Media: orphaned files, unused attachments and the image analysis
4. Speed › Page & browser: minification and loading & delivery options

== Changelog ==

= 0.5.3 =
* Page cache: switched on or off from WP-CLI, it now takes effect on the website right away.
* Page cache: «rest_route», the WordPress REST API, has no effect on the lists of query parameters, so its requests are never answered with a page.

= 0.5.2 =
* Images: the default maximum dimensions are now 1920 × 0 (1920 px wide, no height limit); the settings already saved do not change.
* Scheduled tasks: a long request no longer drops the tasks that others scheduled meanwhile, and the analysis depends less on the site having visits.

= 0.5.1 =
* Object cache: after a request cut short halfway, the data of one entry can no longer be returned as if it were another's.
* Autoload measurement: a request cut short halfway no longer leaves «Commands out of sync» in the error log nor saves another option's data.

= 0.5.0 =
* Kheroa: the page cache stores and serves the pages Kheroa publishes without changing their HTML; the ones WordPress draws are optimized as always.
* Kheroa: switching the page cache on replaces its advanced-cache.php without asking, and when Kheroa publishes a page only that address is purged.
* PageSpeed: on the pages Kheroa publishes, theme, page builder and HTML fixes are no longer recommended.
* For developers: filter `wpoptimizing_skip_optimization` and action `wpoptimizing_page_cache_switched`.

= 0.4.0 =
* Database: every night the damaged MyISAM and Aria tables are repaired and the tables with space to recover are optimized, on their own.
* Database: a warning in the admin and an email when a table is damaged, also when it has already been repaired.
* Database: a damaged InnoDB table is detected from the errors it gives and is no longer read or optimized, because that can stop the database server.
* Database: with APG Backup Suite 0.2.0 or later, damaged InnoDB tables are repaired from the warning itself.
* Database: "Check and repair" no longer checks InnoDB tables, for the same reason.
* Database: tables that lost their AUTO_INCREMENT are fixed on their own when it is safe.

= 0.3.6 =
* No changes in this version of the plugin: only the number, to match the full version.

= 0.3.5 =
* Object cache and query deduplication: they no longer switch themselves off when a visit arrives halfway through a plugin update.

= 0.3.4 =
* Browser cache: on Nginx the button to switch it on no longer appears, because it does nothing there; rules already in .htaccess can still be removed.

= 0.3.3 =
* Server detection: OpenLiteSpeed and LiteSpeed are recognised even when the server signs with another name, so the Nginx lines no longer appear there.
* Browser cache: on OpenLiteSpeed it checks whether the server applies the rules; if not, it says so and does not leave them in .htaccess.
* Help and documentation: corrected texts on the quick profiles, the general cleanup, the core tweaks and OpenLiteSpeed.

= 0.3.2 =
* Security: on OpenLiteSpeed the plugin's private folders could be read from outside by whoever knew a file's name; now they are closed there too.
* Database diagnosis: the InnoDB memory it proposes never exceeds what the server has, and it is only marked as important when MySQL really reads a lot from the disk.
* Database diagnosis: when most of the data is logs, it says which tables they are and how much they take.
* Browser cache in .htaccess: .txt and .md files are sent as UTF-8, so accents in llms.txt show correctly.

= 0.3.1 =
* Deleting another copy of the plugin, such as a renamed folder, no longer ends in a critical error nor removes the caches of the active one.

= 0.3.0 =
* Browser cache in .htaccess: llms.txt and llms-full.txt carry their lifetime when they are files on disk, and sites that already had the rules get the new ones by themselves.
* Cloudflare: updating a plugin or changing a menu no longer empties images, fonts, CSS and JS from Cloudflare when it does not keep the pages.
* The filters no longer show through the progress window on sites with themes such as JNews.
* The help of every screen, the native Help tab and the Documentation tab explain the section you are looking at, and no longer the one of another section.

= 0.2.4 =
* Networks: uninstalling a plugin or theme with its data also deletes what it left on every other site, each one with its own backup.
* Networks: a plugin or theme that another site uses can no longer be uninstalled, and the list says where it is in use.
* Networks: files, user data and network options of an extension that any site uses are shown as in use.
* Networks: the network options (sitemeta) are analyzed, deleted, backed up and restored like the rest of the data.
* Networks: "Delete with its data" is also on the network's Plugins screen.
* Uninstalling with data also removes the post and user meta that the plugin's own code writes.
* The nightly tasks start at a different minute on each site, so the sites of one server do not all start at once.

= 0.2.3 =
* wp-config.php: deactivating another plugin no longer leaves a second WP_CACHE line that made PHP warn on every visit.

= 0.2.2 =
* Uninstalling plugins and themes: the page no longer reloads when a background task ends just as you confirm, which left them installed without a word.
* Uninstalling plugins and themes: the notice now says which ones were uninstalled, which are still installed and why.
* Import from another plugin: seven more, Heartbeat Control, Fast Velocity Minify, Cachify, WP Redis, SQLite Object Cache, Disable Emojis and Lazy Load for Videos; each one is deactivated after bringing its settings over.
* Import from another plugin: when a plugin and its paid add-on are both active, both are deactivated.

= 0.2.1 =
* .htaccess: the browser cache can be switched on when the WordPress address and the site address have different domains.
* Page cache: pages where Facebook for WooCommerce sets its visitor cookie are now stored.
* Speed › Cache: WP_CACHE no longer shows as not defined right after enabling the page cache.
* MainWP: a file left behind by another cache plugin is no longer reported as an active page cache.

= 0.2.0 =
* Welcome wizard: a new installation is left more complete, now also with the browser cache in .htaccess and, when the first analysis ends, only the essential options in autoload.
* Cleanup: new «Recommended» profile, the one the wizard proposes on sites that are not shops or memberships; the WooCommerce one also removes duplicate metadata, unused post tags and old plugin logs.
* .htaccess and wp-config.php: when a security plugin left them read-only, they are unlocked just for the change and left as they were.
* Speed › Cache: the button that replaces another plugin's file no longer disappears on sites that hide the notices of the admin.
* Page cache: the file that an old LiteSpeed Cache left behind is recognised and can be replaced.
* Query Monitor: the wizard takes the place of its db.php, which is put back when you disable it, as the link it was.
* Cloudflare: its section only appears on sites served through Cloudflare or already connected to it.
* MainWP: its section only appears with MainWP Child active.
* Fixed a fatal error on the public pages of sites with Jetpack.

= 0.1.15 =
* A list of scripts and styles damaged by a full disk no longer stops the site from contributing to the knowledge base, and the list no longer grows with every analysis.
* Knowledge base: a synchronization cut short by the server is no longer left half done when its second attempt comes too early.

= 0.1.14 =
* Lists: a deletion asked for while another one is still working now waits its turn and starts by itself, instead of being refused.
* Lists: deleting a few records no longer waits for the server to be less busy.
* Lists: when the server's answer gets lost, the screen checks whether the task did start before saying it could not.
* Knowledge base: when the server cuts the sync short, it resumes by itself a few minutes later with what was missing.

= 0.1.13 =
* Background tasks: with a persistent object cache, a task could end as finished without having processed anything.
* Knowledge base: after a full disk, the layers that could not be saved are requested again within minutes, not an hour later.

= 0.1.12 =
* Welcome wizard: it now also sets up the page cache, the CSS and JavaScript minification, and images and videos that load as they come near.
* Page cache: the currency cookie of WooCommerce Multilingual for bookings and appointments no longer keeps every page out of the cache.
* Analysis: with the disk or the hosting quota full it stops, says so and keeps the previous results, instead of replacing them with an empty list.
* Knowledge base: the notice counts the layers that were already up to date and says when one could not be saved for lack of space.
* Autoload: «Disable all non-essential» also covers old copies of the settings of themes and plugins and options nothing reads, and says how much weight it took out and how much is left.
* Attribution: a plugin that is not installed is only named as owner when the key carries its name or the site keeps more of its records; the keys of WooCommerce, Yoast SEO, WPML or MainWP Child are no longer given to others.
* Lists: extensions that are not installed show their name and not their slug right after the analysis.
* Uninstalling with its data: it also deletes the records of what was still active at the last analysis, and the Plugins screen has a direct link, «Delete with its data».
* Object cache: turning it on always starts it empty; what a visit saved meanwhile, or a store left from another time, brought back old options.

= 0.1.11 =
* MainWP: an analysis that was cut short no longer stops a new one from being started from the Dashboard.

= 0.1.10 =
* Welcome wizard: import from several plugins at once, for example WP Rocket, Perfmatters and Redis Object Cache; their settings are combined and a single «Undo» puts yours back as they were.
* Welcome wizard: the plugins it imports from no longer go on loading when it also switches the object cache on, and its notice is always shown.
* Media: a stored setting with objects that point at each other (WPML notices, for example) no longer uses up the memory and interrupts the analysis.
* Analysis: starting it again after an interrupted one no longer reloads the page over and over, and if it is interrupted the message stays on screen.

= 0.1.9 =
* No changes in this version of the plugin: only the number, to match the full version.

= 0.1.8 =
* Background tasks: with WooCommerce, long processes go on right away instead of advancing one step every 5 to 10 minutes.

= 0.1.7 =
* Cloudflare: changing the security keys in `wp-config.php` no longer leaves the saved token unreadable, and a notice asks for it again if it cannot be read; until now the purge failed without a warning.
* File cleanup: the `apg-claves` folder, with the encryption key every APG plugin shares, is never offered for deletion.

= 0.1.6 =
* No changes in this version of the plugin: only the number, to match the full version.

= 0.1.5 =
* Images: the “Re-scan now” button is at the top, with the date of the last analysis, also in “Heaviest images”.
* Large images: the summary and the heaviest images list say how many are already in WebP or AVIF and need no work.

= 0.1.4 =
* Analysis results: tables show their real size on servers with MySQL 8; they showed 0 B.

= 0.1.3 =
* No changes in this version of the plugin: only the number, to match the full version.

= 0.1.2 =
* No changes in this version of the plugin: only the number, to match the full version.

= 0.1.1 =
* No changes in this version of the plugin: only the number, to match the full version.

= 0.1.0 =
* Initial release.

== Upgrade Notice ==

= 0.1.0 =
Initial release.
