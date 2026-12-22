=== Facilitated Routines - Safe Site Maintenance ===
Contributors: lucasferrazseo
Tags: seo audit, noindex, broken links, unused images, llms.txt
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.9.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See what keeps pages out of search, find broken links and unused images, log 404 errors and AI bots. Bulk changes are simulated first, with undo.

== Description ==

**Facilitated Routines is a free WordPress plugin for site maintenance and technical SEO.** It reads your finished pages and shows what keeps them out of search engines, finds broken links and broken images, lists unused images in the media library, renames featured images in bulk, logs 404 errors and AI bots, audits content and edits robots.txt, ads.txt and llms.txt.

What sets it apart is the way it changes things. Every routine that changes content, media or the database follows the same four steps:

1. **Simulate.** The plugin lists what it would do. Nothing changes.
2. **Check.** Each item shows the value before, the value after and the reason. What is uncertain never starts selected.
3. **Confirm.** You type the number of selected items. A list older than 30 minutes has to be made again.
4. **Undo.** The history keeps who did it, when and the previous value, for 30 days (from 7 to 365, as you choose).

The few actions that cannot be undone say so before you confirm. On a new installation every option starts turned off. There is no account, no license key, no paid version and no usage tracking.

= SEO check of the pages, next to any SEO plugin =

* Opens pages of your site as a visitor would and checks the finished HTML, whatever plugin or theme wrote it.
* Shows what keeps a page out of the results: noindex in the page or in the header, rules of robots.txt, the option that discourages search engines, nosnippet and max-snippet:0.
* Shows signals that contradict each other: noindex that robots.txt hides, two canonicals, a canonical to another site or to an address that redirects or does not exist, index and noindex in the same page.
* Lists what deserves a look: missing, repeated or long titles and descriptions, image for sharing, headings, images without width and height, little text in the HTML and pages without language.
* Each finding has its proof, the official source and where to correct it. There is no score. A page that could not be read is listed as not checked, never as approved.
* You choose a sample, what changed or the whole site, now or on a schedule. At most 30 pages per minute, and the reading stops by itself if the site gets slow.

= Broken link and broken image checker =

* Links and images of the content are checked in a queue, each address once and with a limit by domain.
* An address is only listed as broken after failing on two different days. Answers that are not conclusive go to a separate list.
* Removing a broken link keeps its text. Removing a broken image asks its address again first.
* Broken featured images are listed and removed from their posts.
* A bar shows how many addresses are in each situation.

= Find unused images in the media library =

* An index of content, fields, options, tables of other plugins and theme files shows the images with no reference found.
* The images you choose go to a quarantine and come back identical. The plugin never deletes an attachment.
* The search was tested with WooCommerce, Elementor and Advanced Custom Fields.
* WebP files and sizes that the library does not know are listed first, with nothing selected.

= Bulk rename images, alternative text and GPS data =

* Featured images take the slug of the post, with the old and the new names listed first. The content follows and the old addresses redirect (301).
* Images without alternative text are listed, and the text is saved in the media library, with undo.
* Empty title, description and caption are filled from the published post (optional).
* GPS location is erased from JPEG, WebP and PNG images without compressing them again, with a copy that can be restored.

= 404 error log =

* Addresses that visitors ask for and do not exist, with the total by day (optional).
* The last 14 days in a chart, with the same numbers in a table.
* No IP address, browser, referring page or query string is kept.

= AI bot log and visits from AI sites =

* Two separate reports (optional): AI agents that open your pages and people sent by AI sites.
* The plugin knows 26 agents by exact name, among them GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, Claude-SearchBot, PerplexityBot, Applebot, Amazonbot, CCBot and meta-externalagent. An agent is checked against the addresses published by its operator, when there is a list.
* Visits are recognized from ChatGPT, Gemini, Claude, Copilot, Perplexity and other AI sites.

= robots.txt, ads.txt and llms.txt editor =

* Edit the three files in the panel, with versions, comparison line by line and restoration.
* The llms.txt editor suggests a draft made from your published content.

= Content audit for technical SEO =

* Posts without featured image, without internal links or without external links, and posts that no other post links to.
* Images without alternative text, and link titles missing or equal to the text.
* Export of the lists in CSV.

= Database cleanup and checks around updates =

* Old revisions, posts and comments in the trash and expired transients, listed before anything is deleted.
* Status, redirect, title, noindex and canonical of up to 60 pages, compared before and after an update, when you ask.
* Option to deny PHP files in the uploads folder (Apache and LiteSpeed, with the lines for Nginx).

= Panel, history and automation =

* Overview with what waits for your decision, the most urgent first, and a first screen to choose where to start.
* History of changes with the user, the date and the previous value, undo by item or by batch, the days left, and a filter for what can still be undone.
* Quarantine screen, with a small picture of each image and the restoration of each file.
* Queue that goes on from where it stopped, and schedule by routine (off, every day or every week).
* Import and export of the settings in JSON. The import is also simulated first.
* Weekly summary by e-mail, off until each administrator turns it on, with an unsubscribe link.
* Network panel for the super administrators of a multisite.
* Interface in English, Spanish, German, Japanese, French, Portuguese (Brazil and Portugal), Russian and Italian, usable by keyboard and without JavaScript.
* Tests and information in Site Health, and detection of other SEO, cache and CDN tools, without requests.
* Part of the export and erasure of personal data of WordPress.
* Migration from 2.6 in steps, with a report and a way back.

= WordPress adjustments, one checkbox each =

* Hide the WordPress version, and remove ver= from CSS and JS addresses on the public pages.
* Remove the emoji scripts, the global styles, the shortlink, the RSD link, the X-Pingback header and other links of the header.
* Disable XML-RPC, embeds, and Heartbeat and Dashicons on the public pages.
* Block RSS and Atom feeds (410).
* Hide login errors, and hide the admin bar on the public pages, except for the roles you choose.
* Block the multisite signup page.
* Disable the sitemap cache of Rank Math, on sites that use it.
* Remove the readme.html file of WordPress, and block PHP files in the uploads folder.
* Add noreferrer, noopener, external or nofollow to external links, and open them in a new tab. This is done when the page is shown: the saved content does not change.

= Sitemap =

* Only for sites that already used the sitemaps of this plugin: posts, pages, terms, authors, images and news, with real dates, and without what has a password or is marked as noindex. They leave in version 4.0. New installations use the sitemap of WordPress.

= For developers =

* REST API (facilitated-routines/v1) for settings, plans, history, quarantine, queue, content audit, checks of the pages, links, traffic, files and updates.
* WP-CLI (wp faciro): status, settings, plan, history, quarantine, jobs, audit, checks, links, traffic, files, updates and migration. Commands only simulate unless you pass --apply.
* Read-only abilities for assistants, through the Abilities API of WordPress.
* Hooks to add checks, operations, tasks, places where images may be in use, AI agents and lines of the summary, and to change the limits of the checks and logs.
* Three capabilities (faciro_view, faciro_run and faciro_manage), besides the permission on each object.

= Who it is for =

* Editors and agencies that look after sites with many posts and images.
* Site owners who want to see each change before it happens.
* Multisite networks, WooCommerce stores and blogs that need a record of who changed what.

= What it does not do =

* It does not write titles, meta descriptions or schema, and it does not promise positions in search engines or in AI answers. It works next to your SEO plugin and checks what comes out of it.
* It does not block AI bots by itself. The robots.txt editor is where you write your rules.
* It does not put the site in maintenance mode.
* It does not optimize or compress images.

The code, the documentation for developers and the migration guide are on [GitHub](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin). The author is [Lucas Ferraz](https://lucasferraz.com), an SEO and Generative Engine Optimization specialist.

= Credits =

The titles of the screens use Bricolage Grotesque, by The Bricolage Grotesque Project Authors, under the SIL Open Font License 1.1. The file comes from [Google Fonts](https://github.com/google/fonts/tree/main/ofl/bricolagegrotesque) and is in the package, with its license and origin in assets/fonts: it is loaded from your site, only on the screens of the plugin.

== Installation ==

1. In the panel, open Plugins > Add New and search for "Facilitated Routines", or upload the folder to /wp-content/plugins/.
1. Activate the plugin.
1. Open Facilitated Routines in the menu. The Overview shows what can be run, and Settings has the options.

Before updating from a 2.6 version, make a backup, as before any update.

== Frequently Asked Questions ==

= Why is my page not showing up on Google? =
Open Facilitated Routines > Checks and read the pages. The list starts with what blocks a page: noindex, a rule of robots.txt, or the option of Settings > Reading that discourages search engines. Each line shows the text found and where to correct it. A page without blocks may still not be indexed: that decision belongs to the search engine, and Search Console says what Google did with each address.

= Do I need to replace my SEO plugin to use the checks? =
No. The checks read the finished page and write nothing in it. They were made to run next to an SEO plugin, or without one.

= How do I find unused images in WordPress? =
Open Facilitated Routines > Media and start the simulation of unused media. The plugin looks for each image in content, fields, options, tables of other plugins and theme files, and lists those with no reference found. You check the list, confirm the number of items, and the chosen images go to a quarantine. Nothing is deleted.

= How do I check for broken links in WordPress? =
Open Facilitated Routines > Content > Links and images and start the check, or schedule it. Addresses are checked in a queue, from your own server. A link is only listed as broken after failing on two different days, which keeps a temporary failure out of the list.

= How do I rename many images without breaking the site? =
Open Facilitated Routines > Media > Rename featured images and simulate. The plugin shows the old and the new name of each featured image. After you confirm, the content is updated, the old addresses redirect (301) and the batch can be undone.

= How do I know which AI bots visit my WordPress site? =
Turn on the AI log in Settings and open Facilitated Routines > Traffic > AI agents. The report shows the pages opened by agents such as GPTBot, ClaudeBot and PerplexityBot, and says whether the request came from an address published by the operator. Another report shows people sent by AI sites. Pages served by a full page cache may not reach the plugin.

= How do I edit llms.txt in WordPress? =
Open Facilitated Routines > Files. There is an editor for llms.txt, with a suggested draft made from your published content, previous versions and restoration. robots.txt and ads.txt have the same editor.

= Is Facilitated Routines free? =
Yes. It is free software under the GPL, with no paid version, account or license key.

= Where do I start? =
Open Facilitated Routines. A new installation shows a first screen with what the routines can look for. Choose one and simulate it: a simulation only reads and lists. After that, the Overview shows what waits for your decision.

= In which languages is the plugin available? =
English, Spanish (Spain), German, Japanese, French, Portuguese (Brazil and Portugal), Russian and Italian. The translations come in the package and follow the language of each user. Other variants of these languages, such as formal German, Canadian French or Mexican Spanish, show the interface in English.

= Can I undo what a routine did? =
Yes, for 30 days, or for the time you choose from 7 to 365 days. The button is on the screen of the routine and in the History, which has a filter for what can still be undone. Comments and expired transients deleted by the database cleanup, and deleted log records, have no undo. The screen says so before.

= Does the plugin delete images? =
No. Unused images go to a quarantine, with their record in the library, and stay there until you restore them. Only the copies made when the location is erased expire. Deleting the plugin puts the files back.

= How sure is the list of unused images? =
The plugin looks for each image in content, fields, options, tables of other plugins and theme files. It cannot see other sites, e-mails or addresses written by the code of a plugin, so check the list. When there is content it cannot read, or the site uses remote storage, it only lists.

= What changes when I update from 2.6? =
Your settings stay as they are and you can go back. The 404 and AI logs are added up by day. Rules of .htaccess are kept only in the uploads folder. If a step of the migration fails, the plugin enters a read-only mode until it ends. Adjustments turned on by default by old versions are kept, and a notice lets you keep or turn off each one.

= Do long routines stop in the middle? =
They run in a queue and go on from where they were, in the open screen or in WP-Cron.

= Can I turn off what I do not use? =
Yes. Adjustments, image options and logs have checkboxes, and the routines run only when you start them or schedule them.

= Does the plugin change my .htaccess? =
Only the one of the uploads folder, between markers, and only when you save the option. A file that the plugin did not write is never changed.

= Does it work with another SEO plugin? =
Yes. The plugin does not write titles, descriptions or schema. It detects other SEO and cache plugins without making requests, and leaves sitemap_index.xml to them.

= Does it work with multisite? =
Yes, by site or on the network. Files of the root are changed only by a super administrator.

= Does the plugin make external requests? =
Only for what an administrator starts or schedules. The check of links and images requests the addresses found in the content, with the name of the plugin and the address of your site; addresses of internal networks are refused. The comparison before and after an update, and the check of the pages, open pages of your own site only. The weekly summary is sent by the e-mail of your WordPress. There is no account, no license key and no usage tracking.

= What data does the plugin keep? =
**404 log:** the path and how many times it was requested per day, without IP address, browser, referring page or query string. Parts of the path that look like an e-mail, a phone or document number, an IP address, a key, a search or the name of an author are replaced by [hidden].

**AI log:** the page, the name of the agent or of the AI site, the result of the check and the total per day. The address of the visitor is compared in memory and discarded.

**Retention of both:** 90 days. Each kind and name keeps up to 5,000 addresses, 500 per day and 60 new ones per minute; above that the count goes to a single line, so the totals stay right.

**History:** the user who made each change, the date and the value before it, for the days you choose. It is part of the export and erasure of personal data of WordPress. Deleted revisions and posts stay in it for the same time; comments are never copied.

**Check of the pages:** the address of each page read, what was found in it and, when a finding is ignored, the user and the date. It is part of the export and erasure of personal data of WordPress.

**Weekly summary:** for each administrator that turns it on, the choice, its date, the date of the last message and the key of the unsubscribe link.

**Logs of previous versions:** their tables, with what those versions kept about visitors, are deleted 30 days after the notice in the panel, or at once by the button.

Nothing is sent to third parties.

= How do I uninstall it completely? =
Deactivate and delete the plugin. Deactivating removes the .htaccess rules it wrote. Deleting puts the files in quarantine back in their places and removes options, scheduled tasks, history, log tables and the map of old image addresses, so the old addresses of renamed images stop redirecting. A file whose place was taken by another one stays in the quarantine folder. robots.txt, ads.txt, llms.txt and the WebP files created by versions up to 2.6.48 stay on the server.

== Screenshots ==

1. Unused media: what would be done, item by item. What is uncertain is not selected.
2. History: who changed what, when, the days left and the undo.
3. AI agents that open the pages, and whether the address is in the list of the operator.
4. Links and images found in the content, by situation.
5. Addresses not found (404) by day, without data of visitors.
6. robots.txt, ads.txt and llms.txt: what would change, line by line, before anything is written.
7. Checks: what keeps pages out of the search results, read from the finished pages, with the proof and the official source.

== Changelog ==

= 2.9.0 =
New screen, Checks: reads the finished pages of the site and shows what keeps them out of search engines, with the proof and the official source.
* Checks of noindex, robots.txt, canonical, nosnippet, titles, descriptions, image for sharing, headings, language and size of images, in three levels and without a score.
* A sample, what changed or the whole site, now or on a schedule, with a limit per minute and a stop when the site gets slow.
* Findings that are on purpose can be ignored. They come back if the page changes in that point.
* The same checks in the REST API (/checks) and in WP-CLI (wp faciro checks), and the hooks faciro_checks and faciro_checks_per_minute.
* Two new tables, created on the first visit to the panel and removed when the plugin is deleted.

= 2.8.0 =
New look on every screen and eight translations of the interface. Your settings, the history and the quarantine stay as they are.

New

* Screens with the four steps of a routine, the days left to undo and a mark on what has no undo.
* Overview with what waits for your decision, the most urgent first.
* First screen of a new installation, to choose where to start.
* Filter of the history for what can still be undone, also in the REST API.
* Small pictures of the images in the quarantine, only for users who may see the file.
* Requests not found in the last 14 days, in a chart and in a table, and a bar with the situation of the links.
* robots.txt, ads.txt and llms.txt compared line by line, with what leaves and what enters marked by color, sign and text.
* Interface in German, French, Italian, Japanese and Russian, besides English, Spanish and Portuguese (Brazil and Portugal).

Changed

* The titles use Bricolage Grotesque, a font that comes in the package and is loaded from your site, only on the screens of the plugin.
* The quarantine says which files have no deadline, and the option of days says what it applies to.
* The button to undo a batch is no longer shown after the time to undo is over.

= 2.7.0 =
Requires WordPress 6.9. Includes security hardening.

New

* Simulation, confirmation by number and undo in the routines that change content, media, files of the site or the database. History with who, when and the previous value.
* New screens for the history, the quarantine, the queue and schedule, import and export and the migration, with keyboard and screen reader support, in English, Portuguese and Spanish. The previous addresses of the screens go on working.
* Content audit with CSV export, and alternative text edited in the media library.
* Links and images checked in a queue, with a limit by domain and confirmation on two different days.
* Unused media with an index of content, fields, options, tables of other plugins and theme files, and a quarantine with identical restoration.
* Featured images renamed with the content following, redirects (301) and undo by batch.
* Versions and comparison of robots.txt, ads.txt and llms.txt.
* Comparison of pages before and after an update.
* Database cleanup with simulation.
* Settings exported and imported as JSON.
* Weekly summary by e-mail, network panel, Site Health tests, exporter and eraser of personal data.
* REST API facilitated-routines/v1, WP-CLI (wp faciro), read-only abilities, hooks and three capabilities.

Changed

* 404 and AI logs are kept by day, without data about the visitor. The AI report separates agents from people and recognizes exact names only.
* Sitemaps only for sites that already used them, with fewer queries, real lastmod, valid XML and nothing that has a password or is marked as noindex. New installations use the sitemap of WordPress.
* Alternative text comes only from the media library, an empty alt is respected, and titles are no longer added to images or links.
* Links to the same site with or without www, and relative links, count as internal. Feeds are not changed.
* Attributes of external links leave every other byte of the page as it was.
* Blocking feeds answers 410. Sites that had the old option on keep their feeds until an administrator answers the question on the screen.
* .htaccess rules only in uploads, between markers, and removed on deactivation. The rules for wp-content and wp-includes are no longer offered.
* Heartbeat stays in the editor, ver= stays in the dashboard, login errors of other plugins stay, and roles can keep the admin bar.
* Remove metadata erases only the GPS location. WebP generation and two options without effect were removed.
* Public pages load only the features that are on, with no extra query on the home page.
* Deactivating on the network clears the scheduled events of every site, and deleting a site also deletes its tables.

Migration

* From 2.6 in steps, with a report and a read-only mode if a step fails. Old settings stay as they are.

= 2.6.48 =
* Security and data loss fixes. All users should update.
* Unused media is now only listed. Bulk removal of images and links was disabled.
* Featured image renaming and field filling respect edit permissions and skip images used elsewhere.
* 404 log without IP address, country lookup or external requests; logs are kept for 90 days.
* New installations start with every option off. Existing settings are preserved.
* Fewer database queries per page and compatibility with PHP 7.4 syntax and PHP 8.5.
* Removed the unused Account tab and corrected this readme.

== Upgrade Notice ==

= 2.9.0 =
New screen that reads your pages and shows what keeps them out of search engines, with the proof. Nothing runs until you start it. Your settings and the history are kept.

= 2.8.0 =
New look on every screen, a list of what waits for your decision, a filter for what can still be undone and eight translations of the interface. Your settings and the history are kept. Make a backup before updating.

= 2.7.0 =
Simulation, confirmation and undo, new screens and security hardening. Requires WordPress 6.9. Your settings are kept. What old versions logged about visitors is deleted 30 days after a notice in the panel. Make a backup before updating.

= 2.6.48 =
Security and data loss fixes. Your current settings are preserved. Please update.
