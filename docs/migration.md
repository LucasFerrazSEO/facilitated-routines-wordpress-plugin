# Updating from 2.6 to 2.7

Version 2.8.0 asks for WordPress 6.9 and PHP 7.4. Make a backup of the files and of the database before updating.

## What happens

The migration runs in small steps when an administrator opens the panel, in the daily task or through WP-CLI, never in the request of a visitor. Each step can run again and adds nothing twice.

| Step | What it does |
|---|---|
| Tables | Creates the tables of 2.7 |
| Settings | Copies the settings to `faciro_settings`. The old options stay until version 3.2 |
| 404 log | Adds up the old records by address and day |
| AI log | Adds up the old records by platform and day, apart from the new ones |
| Translations | Deletes copies of translation files made by old versions, only when they are identical to the originals |

When a step fails, the plugin enters a **read-only mode**: the reports and the logs go on, but nothing runs or is saved until the migration ends. The notice has a button to try again. A translation file that cannot be deleted does not cause it.

## What you may be asked

- **Adjustments.** Versions up to 2.6.47 turned some of them on without asking. They stay as they are, and Settings > Migration lets you keep or turn off each one.
- **Feeds.** Sites with the old option to block feeds keep their feeds until an administrator answers on the screen.

## What changes

- The rules of .htaccess for wp-content and wp-includes are no longer offered.
- Titles are no longer added to links and images. Alternative text comes only from the media library, on sites that already used that option.
- WebP files are no longer generated. The ones that exist stay on the server.
- The sitemaps of the plugin stay on the sites that used them, with the same addresses. They leave in version 4.0.

## Old logs

The tables of the old logs, with what those versions kept about visitors, are deleted 30 days after the notice in the panel, or at once by its button. The daily totals follow the retention of 90 days.

## Following it

```bash
wp faciro migration status --user=admin
wp faciro migration run --apply --user=admin
```

## Going back to 2.6

1. Before going back, restore the images in quarantine: 2.6 does not show them.
2. Redirects of renamed images only work while 2.7 is active. Undo the renaming in the History if you need the old names.
3. Install the 2.6.48 package. 2.7 keeps the old options up to date, so the settings are the same.

When 2.7 is installed again, it takes in what 2.6 recorded and changed meanwhile. To make the old options the source of the settings without changing the version, use `wp faciro migration back --apply`; `forward` goes back to the new ones.
