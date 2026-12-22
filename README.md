**English** · [Português (Brasil)](README.pt-BR.md) · [Español](README.es.md)

# Facilitated Routines: WordPress plugin for broken links, unused images, 404 and AI bot logs

[![License: GPL-2.0-or-later](https://img.shields.io/badge/License-GPL--2.0--or--later-blue.svg)](LICENSE) [![CI](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin/actions/workflows/ci.yml)

[Facilitated Routines](https://wordpress.org/plugins/facilitated-routines/) is a free and open source WordPress plugin for site maintenance and technical SEO. It reads the finished pages of the site and shows what keeps them out of search engines, finds broken links and broken images, lists unused images in the media library, renames featured images in bulk, logs 404 errors and AI bots, audits content and edits robots.txt, ads.txt and llms.txt. Every routine that changes content, media or the database shows the list first, waits for your confirmation and keeps a history to undo it. This repository has its source code.

Created and maintained by Lucas Ferraz, SEO and Generative Engine Optimization specialist in Brazil, under the GPL-2.0-or-later license. To cite it, use **Cite this repository** on GitHub (`CITATION.cff`).

## At a glance

| | |
|---|---|
| What it is | Free and open source WordPress plugin for site maintenance and technical SEO |
| Who it is for | WordPress administrators and developers |
| Problem it solves | Maintenance routines that change content, media or the database without a list to check first or a way to undo |
| What it includes | SEO check of the finished pages, broken link and broken image checker, unused images with quarantine, bulk featured image rename, 404 and AI bot logs, content audit, robots.txt, ads.txt and llms.txt editors |
| Version | 2.9.0 |
| Requires | WordPress 6.9 and PHP 7.4 or later |
| Runs on | Inside WordPress, with no requests to other sites unless you start or schedule the link and image check, nothing sent to third parties |
| License and price | GPL-2.0-or-later, free, no paid version |
| Languages | English, Spanish, German, Japanese, French, Portuguese (Brazil and Portugal), Russian and Italian |
| Related surfaces | ChatGPT, Gemini, Claude, Copilot and Perplexity (report of people sent by AI sites) |
| Limitations | It does not write titles, meta descriptions or schema, and pages served by a full page cache may not reach the AI log |
| Interfaces | Panel, REST API, WP-CLI, hooks and read-only abilities |
| Install from | [WordPress.org](https://wordpress.org/plugins/facilitated-routines/) |
| Author | Lucas Ferraz |
| How to cite | Cite this repository (`CITATION.cff`) |

![Simulation of unused media: each image with the value before, the value after and the reason, and a field to confirm the number of items](.wordpress-org/screenshot-1.png)

## Contents

- [At a glance](#at-a-glance)
- [Requirements](#requirements)
- [Installation](#installation)
- [How a routine works](#how-a-routine-works)
- [Features](#features)
- [What it does not do](#what-it-does-not-do)
- [Privacy](#privacy)
- [Questions and answers](#questions-and-answers)
- [Documentation](#documentation)
- [Repository and releases](#repository-and-releases)
- [Security](#security)
- [Learn more](#learn-more)
- [Related repositories](#related-repositories)
- [Contributing](#contributing)
- [Author](#author)
- [License](#license)

## Requirements

WordPress 6.9 or later and PHP 7.4 or later. The tests of version 2.9.0 ran on WordPress 7.1 and 7.2, with PHP 8.5 and MariaDB 11.8, on a single site and on a multisite network, and next to Yoast SEO, Rank Math, All in One SEO, SEOPress and The SEO Framework. Version 2.8.0 also ran on WordPress 6.9, with PHP 7.4 and 8.6, MariaDB 10.6 and MySQL 8.4.

## Installation

Install it from the WordPress panel (Plugins > Add New > "Facilitated Routines") or from the [plugin directory](https://wordpress.org/plugins/facilitated-routines/). On a new installation every option starts turned off. If you come from 2.6, read [the migration guide](docs/migration.md).

## How a routine works

Every routine that changes content, media or the database has the same four steps:

1. **Simulate.** The list of what would be done. Nothing changes.
2. **Check.** The value before, the value after and the reason of each item. What is uncertain never starts selected.
3. **Confirm.** You type the number of selected items. A list older than 30 minutes has to be made again.
4. **Undo.** The history keeps who, when and the previous value for 30 days (from 7 to 365).

![History of changes, with the user, the date, the days left and the button to undo each one](.wordpress-org/screenshot-2.png)

## Features

### SEO check of the pages

- Opens pages of the site as a visitor would and checks the finished HTML, whatever plugin or theme wrote it.
- Three levels: what blocks the page (noindex, robots.txt, nosnippet), what contradicts itself (two canonicals, noindex that robots.txt hides) and what deserves a look (titles, descriptions, image for sharing, headings, language).
- Each finding has its proof, the official source and where to correct it. There is no score, and a page that could not be read is never shown as approved.
- A sample, what changed or the whole site, now or on a schedule, with at most 30 pages per minute.

### Broken link and broken image checker
- Links and images of the content checked in a queue, each address once and with a limit by domain.
- An address is only listed as broken after failing on two different days. Answers that are not conclusive go to a separate list.
- Removing a broken link keeps its text. Removing a broken image asks its address again first.
- Broken featured images listed and removed from their posts.
- A bar with how many addresses are in each situation.

### Unused images and media library

- Unused images, by an index of content, fields, options, tables of other plugins and theme files. Tested with WooCommerce, Elementor and Advanced Custom Fields.
- Quarantine: the images you choose leave the uploads folder and come back identical. The plugin never deletes an attachment.
- WebP files and sizes that the library does not know, listed with nothing selected.

### Image names, text and GPS location

- Featured images renamed in bulk, or once on new uploads, to the slug of the post. The content follows and the old addresses redirect (301).
- Alternative text saved in the media library.
- Empty title, description and caption filled from the published post.
- GPS location erased from JPEG, WebP and PNG images without compressing them again, with a copy that can be restored.

### Content audit

- Posts without featured image, without internal links or without external links.
- Orphan posts, that no other post links to.
- Images without alternative text, and link titles missing or equal to the text.
- CSV export, protected against formulas.

### 404 log and AI bot log

- 404 errors by day, without data about the visitor, with the last 14 days in a chart and in a table.
- AI agents that open pages: 26 known by exact name, among them GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, Claude-SearchBot, PerplexityBot, Applebot, Amazonbot, CCBot and meta-externalagent. They are checked against the addresses published by their operators, when there is a list.
- People sent by ChatGPT, Gemini, Claude, Copilot, Perplexity and other AI sites, in a separate report.

### Files of the site

- Editors of robots.txt, ads.txt and llms.txt, with versions, comparison line by line and restoration. The llms.txt editor suggests a draft made from your published content.
- Option to deny PHP files in the uploads folder (Apache and LiteSpeed, with the lines for Nginx) and to remove the readme.html of WordPress.

### Database and updates

- Cleanup of old revisions, posts and comments in the trash and expired transients.
- Status, redirect, title, noindex and canonical of up to 60 pages, compared before and after an update.

### WordPress adjustments

- Hide the WordPress version, and remove ver= from CSS and JS addresses.
- Remove the emoji scripts, the global styles, the shortlink, the RSD link, the X-Pingback header and other links of the header.
- Disable XML-RPC, embeds, and Heartbeat and Dashicons on the public pages.
- Block RSS and Atom feeds (410), and the signup page of a multisite.
- Hide login errors, and the admin bar on the public pages, except for the roles you choose.
- Disable the sitemap cache of Rank Math.
- Add noreferrer, noopener, external, nofollow or a new tab to external links when the page is shown.

### Panel and automation

- Overview with what waits for your decision, and a first screen to choose where to start.
- History with undo by item or by batch, the days left and a filter for what can still be undone.
- Quarantine with a small picture of each image, queue, schedule, and import and export of the settings in JSON.
- Weekly summary by e-mail, off until each administrator turns it on.
- Network panel for multisite.
- Tests in Site Health, and detection of other SEO, cache and CDN tools, without requests.
- Export and erasure of personal data of WordPress.
- Migration from 2.6 in steps, with a report and a way back.
- Sitemaps (posts, pages, terms, authors, images and news), only on sites that already used those of this plugin. They leave in version 4.0.

### For developers

- [REST API](docs/rest-api.md) for settings, plans, history, quarantine, queue, audit, checks of the pages, links, traffic, files and updates.
- [WP-CLI](docs/wp-cli.md), which only simulates unless you pass `--apply`.
- Read-only abilities for assistants, through the Abilities API of WordPress.
- [Hooks](docs/hooks.md) for operations, tasks, places where images may be in use, AI agents, summary and limits.
- Three capabilities: `faciro_view`, `faciro_run` and `faciro_manage`.

The interface is in English, Spanish, German, Japanese, French, Portuguese (Brazil and Portugal), Russian and Italian, can be used by keyboard and works without JavaScript.

## What it does not do

- It does not delete attachments and does not apply a list that nobody confirmed.
- It does not write titles, descriptions or schema, and does not promise positions in search engines.
- It does not change files that it did not write unless you confirm.
- It does not make requests to other sites unless you start or schedule the check of links and images.
- It has no account, license key or usage tracking.

The complete list is in [What the plugin never does](docs/never.md), which also says the little that has no undo.

## Privacy

- The logs have no IP address, browser, referring page or query string of visitors. Parts of a path that look like personal data are replaced by `[hidden]`. Retention of 90 days.
- The history keeps the user who made each change and is part of the export and erasure of personal data of WordPress.
- What old versions logged about visitors is deleted 30 days after a notice in the panel.
- Nothing is sent to third parties.

## Questions and answers

### How do I find unused images in WordPress?

Open Facilitated Routines > Media and start the simulation of unused media. You check the list, confirm the number of items, and the chosen images go to a quarantine. Nothing is deleted.

### How do I check for broken links in WordPress?

Open Facilitated Routines > Content > Links and images and start or schedule the check. A link is only listed as broken after failing on two different days.

### How do I know which AI bots visit my WordPress site?

Turn on the AI log in Settings and open Facilitated Routines > Traffic > AI agents. Pages served by a full page cache may not reach the plugin.

### How do I edit llms.txt in WordPress?

Open Facilitated Routines > Files. The editor has a suggested draft, previous versions and restoration.

### In which languages is the plugin available?

English, Spanish (Spain), German, Japanese, French, Portuguese (Brazil and Portugal), Russian and Italian. Other variants of these languages show the interface in English.

### Does it replace an SEO plugin?

No. It does not write titles, meta descriptions or schema. It works next to your SEO plugin.

## Documentation

- [Updating from 2.6 and going back](docs/migration.md)
- [What the plugin never does](docs/never.md)
- [Hooks](docs/hooks.md)
- [REST API](docs/rest-api.md)
- [WP-CLI](docs/wp-cli.md)

## Repository and releases

The plugin files in this repository are the same as those in the WordPress.org directory, which remains the installation channel. The changelog is in [readme.txt](readme.txt).

Every change sent to the repository goes through automatic checks: PHP syntax from 7.4 to 8.5, tests, coding standards, static analysis, matching version numbers and [Plugin Check](https://wordpress.org/plugins/plugin-check/) on the package. The package is built from the committed files, without the development files.

## Security

Please do not open a public issue to report a vulnerability. Write in private through the [contact page](https://lucasferraz.com/contato/). Response times and supported versions are in [SECURITY.md](SECURITY.md).

## Learn more

This page explains the subject in more depth. It is written in Brazilian Portuguese.

- [O que inclui a manutenção de site e quanto custa](https://lucasferrazseo.com/blog/sites-para-empresas/manutencao-de-site/) (article on the Lucas Ferraz SEO blog): what website maintenance includes and who is responsible for keeping a site working.

## Related repositories

Other open source repositories by the same author:

- [wordpress-functions](https://github.com/LucasFerrazSEO/wordpress-functions): Functions and features to add to a WordPress theme's functions.php.
- [wordpress-security-tips](https://github.com/LucasFerrazSEO/wordpress-security-tips): Code snippets to harden a WordPress site: .htaccess rules, functions.php and Cloudflare WAF rules, no plugin.
- [privacy-policy-disclaimer-without-wordpress-plugin](https://github.com/LucasFerrazSEO/privacy-policy-disclaimer-without-wordpress-plugin): Privacy and cookie notice for WordPress without a plugin.
- [website-seo-geo-checklists](https://github.com/LucasFerrazSEO/website-seo-geo-checklists): 20 verifiable checklists (307 items) for building and running websites, each item linked to primary documentation.

## Contributing

Bug reports and suggestions are welcome through [GitHub Issues](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin/issues). To send code, read [CONTRIBUTING.md](CONTRIBUTING.md). Questions about using the plugin go to the [support forum](https://wordpress.org/support/plugin/facilitated-routines/).

## Author

[Lucas Ferraz](https://lucasferraz.com) is an SEO, website development and Generative Engine Optimization specialist and the founder of [Lucas Ferraz SEO](https://lucasferrazseo.com). ORCID: [0009-0004-1265-7226](https://orcid.org/0009-0004-1265-7226).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
