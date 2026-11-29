=== Facilitated Routines ===
Contributors: lucasferrazseo
Tags: seo, sitemap, image, broken links, 404
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.6.48
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Technical SEO routines, sitemaps, broken link and image checks, unused media report, 404 log and WordPress adjustments.

== Description ==

Facilitated Routines brings together routines for sites that publish a lot of content. On a new installation every option starts turned off: check only what you need.

* Adds missing alt and title to images and rel and target to external links in the rendered content.
* Lists external links that answer with a 404 error and lets you remove the link, one by one, keeping its text.
* Lists broken images and lets you remove them post by post.
* Lists images with no reference found in content, custom fields, widgets or settings. Nothing is deleted, and images that may be in use are left out.
* Lists posts without featured image, with the edit link.
* Lists pages without internal or external links.
* Optionally renames the featured image file to the post slug and fills its title, description and caption. Only images that the user saving the post can edit and that are not used anywhere else are changed; a file shown in the post content is not renamed.
* Optionally creates WebP files next to JPG and PNG images. The plugin does not replace the images shown on the pages.
* Sitemaps for posts, pages, public custom post types, taxonomies, authors and recent posts.
* Editors for robots.txt, ads.txt and llms.txt.
* 404 log and log of visits whose referrer or user agent mentions an AI service.
* WordPress adjustments with checkboxes: hide version, disable heartbeat, embeds, shortlink, dashicons on front, XML-RPC, global styles, emojis and more.
* Security tab to write .htaccess in uploads, wp-content and wp-includes and remove the default readme.

== Installation ==

1. Upload the plugin folder to /wp-content/plugins/ or install through the panel.
1. Activate in Plugins.
1. Open Facilitated Routines in the admin menu to configure.

== Frequently Asked Questions ==

= Do routines have progress bar? =
Yes. Long operations use paginated AJAX with counters to avoid timeout.

= Can I disable specific features? =
Yes. The WordPress adjustments, image options, sitemaps and logs have checkboxes. The reports run only when you click them.

= Does the plugin alter existing .htaccess rules? =
No. We only write files marked with the plugin signature and do not overwrite third-party rules.

= What data do the logs store? =
The 404 log and the AI visits log store URL, referrer, user agent and date. They do not store IP addresses, do not look up the visitor's country and send nothing to third parties. Rows are deleted after 90 days and each log keeps at most 5,000 rows. IP addresses and countries recorded in the 404 log by versions up to 2.6.47 are no longer shown and are deleted with their rows.

= Does the plugin make external requests? =
Only when an administrator runs the broken link or broken image checks, which request the addresses found in the content.

= How do I completely uninstall? =
Deactivate and delete the plugin. Options, scheduled task and log tables are removed. Files you chose to create stay on the server: robots.txt, ads.txt, llms.txt, .htaccess files and WebP images. Turn the .htaccess options off before deactivating to remove those files.

== Changelog ==

= 2.6.48 =
* Security and data loss fixes. All users should update.
* Unused media is now only listed. Bulk removal of images and links was disabled.
* Featured image renaming and field filling respect edit permissions and skip images used elsewhere.
* 404 log without IP address, country lookup or external requests; logs are kept for 90 days.
* New installations start with every option off. Existing settings are preserved.
* Fewer database queries per page and compatibility with PHP 7.4 syntax and PHP 8.5.
* Removed the unused Account tab and corrected this readme.

== Upgrade Notice ==

= 2.6.48 =
Security and data loss fixes. Your current settings are preserved. Please update.
