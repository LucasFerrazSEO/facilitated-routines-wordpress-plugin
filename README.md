**English** · [Português (Brasil)](README.pt-BR.md) · [Español](README.es.md)

# facilitated-routines-wordpress-plugin

[![License: GPL-2.0-or-later](https://img.shields.io/badge/License-GPL--2.0--or--later-blue.svg)](LICENSE)

Source code of [Facilitated Routines](https://wordpress.org/plugins/facilitated-routines/), a free WordPress plugin with technical SEO routines, sitemaps, broken link and image checks, an unused media report, a 404 log and WordPress adjustments.

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [What it does](#what-it-does)
- [What it does not do](#what-it-does-not-do)
- [Repository and releases](#repository-and-releases)
- [Security](#security)
- [Learn more](#learn-more)
- [Related repositories](#related-repositories)
- [Contributing](#contributing)
- [Author](#author)
- [License](#license)

## Requirements

WordPress 6.8 or later and PHP 7.4 or later. Version 2.6.48 was tested on WordPress 7.1 with PHP 8.5. On PHP 7.4 only the syntax and the functions used were checked.

## Installation

Install it from the WordPress panel (Plugins > Add New > "Facilitated Routines") or from the [plugin directory](https://wordpress.org/plugins/facilitated-routines/). On a new installation every option starts turned off.

## What it does

- Lists links that answer with a 404 error, broken images, posts without a featured image and pages without internal or external links.
- Lists images with no reference found in content, custom fields, widgets or settings.
- Renames the featured image file and fills its title, description and caption (optional).
- Generates sitemaps and edits robots.txt, ads.txt and llms.txt.
- Keeps a 404 log and a log of visits whose referrer or user agent mentions an AI service (both optional). New entries have no IP address; each log is kept for 90 days and stops at 5,000 rows.
- Applies WordPress adjustments and .htaccess rules, one checkbox each.

## What it does not do

- It does not delete media, and it has no bulk removal of images or links.
- It does not rename an image when it finds that image used anywhere besides the featured image of the post.
- It does not send visitor data to third parties.

## Repository and releases

The plugin files in this repository are the same as those in the WordPress.org directory, which remains the installation channel. The changelog is in [readme.txt](readme.txt).

## Security

Please do not open a public issue to report a vulnerability. Get in touch through [lucasferraz.com](https://lucasferraz.com).

## Learn more

These pages explain the subject in more depth. They are written in Brazilian Portuguese.

- [O que inclui a manutenção de site e quanto custa](https://lucasferrazseo.com/blog/sites-para-empresas/manutencao-de-site/) (article on the Lucas Ferraz SEO blog): what website maintenance includes and who is responsible for keeping a site working.
- [Plugin de SEO no WordPress basta para aparecer?](https://lucasferrazseo.com/blog/sites-para-empresas/seo-wordpress/) (article on the Lucas Ferraz SEO blog): what an SEO plugin fills in on WordPress and what it does not decide.

## Related repositories

Other open source repositories by the same author:

- [wordpress-functions](https://github.com/LucasFerrazSEO/wordpress-functions): Functions and features to add to a WordPress theme's functions.php.
- [wordpress-security-tips](https://github.com/LucasFerrazSEO/wordpress-security-tips): Code snippets to harden a WordPress site: .htaccess rules, functions.php and Cloudflare WAF rules, no plugin.
- [privacy-policy-disclaimer-without-wordpress-plugin](https://github.com/LucasFerrazSEO/privacy-policy-disclaimer-without-wordpress-plugin): Privacy and cookie notice for WordPress without a plugin.
- [website-seo-geo-checklists](https://github.com/LucasFerrazSEO/website-seo-geo-checklists): 20 verifiable checklists (307 items) for building and running websites, each item linked to primary documentation.

## Contributing

Bug reports and suggestions are welcome through [GitHub Issues](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin/issues).

## Author

[Lucas Ferraz](https://lucasferraz.com) is an SEO, website development and Generative Engine Optimization specialist and the founder of [Lucas Ferraz SEO](https://lucasferrazseo.com). ORCID: [0009-0004-1265-7226](https://orcid.org/0009-0004-1265-7226).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
