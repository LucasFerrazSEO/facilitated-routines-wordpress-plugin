# WP-CLI

Every command needs `--user` and has the permissions of that user. A command that changes the site only shows what it would do; `--apply` does it.

| Command | What it does |
|---|---|
| `wp faciro status` | State of the plugin |
| `wp faciro settings list` | Every setting |
| `wp faciro settings get <name>` | One setting |
| `wp faciro settings set <name> <json>` | Changes a setting |
| `wp faciro settings export` | Settings as JSON |
| `wp faciro settings import <file>` | Imports. `-` reads the standard input |
| `wp faciro plan <operation> [<json>]` | Makes a plan. To apply: `--apply --count=<number>`, with the number of items selected |
| `wp faciro history list` | Latest changes |
| `wp faciro history undo <entry>` | Undoes one change |
| `wp faciro history undo-batch <batch>` | Undoes a batch |
| `wp faciro quarantine list` | Files in quarantine |
| `wp faciro quarantine restore <file>` | Puts a file back, by its number |
| `wp faciro jobs list` | Queue |
| `wp faciro jobs schedule` | Routines and how often they run |
| `wp faciro jobs start <routine>` | Starts a routine, such as `links_index` or `links_check` |
| `wp faciro jobs run [<task>]` | Runs a task, or the open ones |
| `wp faciro audit [<issue>]` | Content audit: `no_featured`, `no_internal`, `no_external`, `orphan`, `no_alt`, `no_title` or `same_title`. Options `--type` and `--any` |
| `wp faciro links [<status>]` | Links and images checked: `all`, `broken`, `waiting`, `doubt`, `ok` or `unchecked`. Option `--page` |
| `wp faciro traffic [<kind>] [<name>]` | Daily totals, or (with `faciro_manage`) the addresses of a kind: `404`, `bot_verified`, `bot_unlisted`, `bot_hidden`, `bot_nolist`, `human` or `ai_old`. Option `--days` |
| `wp faciro files list` | robots.txt, ads.txt and llms.txt |
| `wp faciro files versions <file>` | Versions of `robots`, `ads` or `llms` |
| `wp faciro files show <file> <version>` | One version |
| `wp faciro files restore <file> <version>` | Restores a version |
| `wp faciro checks run` | Reads the pages (`--scope=sample`, `changed` or `all`) |
| `wp faciro checks page <url>` | Reads one page now and shows what was found, without keeping it |
| `wp faciro checks list` | Findings kept (`--level`, `--state`, `--format`) |
| `wp faciro checks ignore <id>`, `reopen <id>` | Ignores a finding, or takes it back |
| `wp faciro updates before` | Saves the state of the pages |
| `wp faciro updates after` | Compares |
| `wp faciro updates show` | Last comparison |
| `wp faciro migration status` | State of the [migration](migration.md) |
| `wp faciro migration run` | Runs it |
| `wp faciro migration back`, `forward` | Changes the source of the settings |
| `wp faciro migration delete-old` | Deletes the old logs |
| `wp faciro migration keep <key>`, `off <key>` | Answers about one adjustment |

The operations of `plan` and their arguments are in [REST API](rest-api.md#operations). `updates after` and `updates show` end with an error when there are differences, for use in scripts.

## Examples

```bash
# What would go to the quarantine
wp faciro plan media_clean --user=admin

# Do it, when the list above selected 12 items
wp faciro plan media_clean --apply --count=12 --user=admin

# Keep the 10 newest revisions of each content
wp faciro plan database '{"parts":["revision"],"keep":10}' --user=admin

# Before and after updating the plugins
wp faciro updates before --apply --user=admin
wp plugin update --all
wp faciro updates after --apply --user=admin
```
