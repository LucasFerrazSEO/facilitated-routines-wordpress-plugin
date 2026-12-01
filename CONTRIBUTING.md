# Contributing

Bug reports, suggestions and pull requests are welcome in English, Portuguese or Spanish. The code, its comments and the texts of the plugin are in English.

- A vulnerability: read [SECURITY.md](SECURITY.md) and do not open an issue.
- A question about using the plugin: [support forum on WordPress.org](https://wordpress.org/support/plugin/facilitated-routines/).
- A bug or a suggestion: [open an issue](https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin/issues/new/choose).
- A translation: [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/facilitated-routines/).

Please open an issue before starting a large change, so that nobody works on something that will not be merged.

## Preparing the environment

You need Git, Composer 2 and PHP 8.3 for the tools. The plugin itself has no dependencies and no build step: put the folder in `wp-content/plugins/facilitated-routines` of a test site and activate it. Never test on a site in production.

```bash
git clone https://github.com/LucasFerrazSEO/facilitated-routines-wordpress-plugin.git facilitated-routines
cd facilitated-routines
composer install
composer check
```

`composer check` compares the version numbers and runs the tests, PHPCS and PHPStan. `composer test` runs only the tests of `tests/`, which need neither WordPress nor a database. The `vendor` folder is never part of the package.

For the scripts, CI checks the syntax and refuses ways of writing HTML or running text as code. `eslint.config.mjs` has the rules for whoever uses ESLint; it is not a dependency of the project.

## Rules of the code

- It runs on PHP 7.4. CI checks the syntax from 7.4 to 8.5.
- New code goes in `src/`, under the `FacilitatedRoutines\` namespace, and follows the WordPress coding standard. Files are named after their classes.
- Every action checks the nonce, the capability and the permission on the object it changes.
- Input is sanitized on arrival, output is escaped on the way out, and SQL goes through `$wpdb->prepare()`.
- Nothing is deleted or replaced without a confirmation and a way back. The limits are in [docs/never.md](docs/never.md).
- What changes content, media, files or the database is an operation (`src/Operations/`): it goes through a plan and the history, in the panel, in the REST API and in WP-CLI alike.
- Nothing is sent outside the site unless an administrator asks for it, and no visitor IP address is stored.
- A new option starts turned off, and the panel works without JavaScript and by keyboard.
- A bug fix comes with a test or with the steps that fail before it and pass after it.

## Pull requests

1. Create a branch from `main` and keep to one subject.
2. Add a line to the changelog in `readme.txt` if the user can notice the change. The version number changes only when a version is prepared.
3. Run `composer check`.
4. Fill in the pull request template. Every check has to pass before the review.

By sending a contribution you agree to license it under GPL-2.0-or-later, the license of the plugin.

## Building the package

```bash
bash .github/scripts/build-zip.sh HEAD dist
```

The zip has only what goes to WordPress.org. The files that stay out are listed in `.gitattributes`.

## Publishing a version

Only the maintainer publishes. The tag must be annotated and signed, with a signature that GitHub can verify, and point to a commit of `main`:

```bash
git tag -s v1.2.3 -m "Version 1.2.3"
git tag -v v1.2.3
```

The publication workflow is started by hand from that tag, first as a rehearsal (`dry-run`), and refuses a lightweight or unsigned tag.
