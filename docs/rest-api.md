# REST API

Namespace: `facilitated-routines/v1`. Requests need an authenticated user: the cookie and the nonce of the panel, or an application password. Each route has a schema, returned by `OPTIONS`.

## Capabilities

| Capability | Allows |
|---|---|
| `faciro_view` | Reading reports, history, queue and settings |
| `faciro_run` | Making and applying plans, undoing, running tasks |
| `faciro_manage` | Settings, files of the root, logs, schedule, migration |

Whoever has `manage_options` has the three, and another role or user may receive one. The permission on the object (`edit_post`, `delete_post`) is always asked too; settings and the database cleanup ask for `manage_options`.

In the [read-only mode](migration.md) of the migration, `faciro_run` and `faciro_manage` are denied to everyone.

## Routes

| Route | Method and capability | What it does |
|---|---|---|
| `/settings` | GET `view`, POST `manage` | Reads. POST makes a plan for `values` |
| `/settings/export` | GET `manage` | Settings as JSON |
| `/settings/import` | POST `manage` | Makes a plan from `file` |
| `/schedule` | GET `view`, POST `manage` | Routines. POST: `task` and `every` (`off`, `daily` or `weekly`) |
| `/conflicts` | GET `view` | Other plugins that do the same work |
| `/plans` | POST `run` | Makes a plan: `operation` and `args` |
| `/plans/{id}` | GET `run`, DELETE `run` | Reads the items, or discards |
| `/plans/{id}/confirm` | POST `run` | `count`, `hash` and, optionally, `selected` |
| `/plans/{id}/run` | POST `run` | Goes on with the plan |
| `/history` | GET `view` | Filters `operation`, `status`, `batch` and `undoable` (only what can still be undone) |
| `/history/{id}` | GET `view` | One entry |
| `/history/{id}/undo` | POST `run` | Undoes one entry |
| `/history/batch/{batch}/undo` | POST `run` | Undoes a batch |
| `/quarantine` | GET `view` | Files in quarantine |
| `/quarantine/{id}/restore` | POST `run` | Puts a file back |
| `/jobs` | GET `view`, POST `run` | Queue. POST starts the routine `task` |
| `/jobs/{id}` | GET `view`, DELETE `run` | One task, or stops it |
| `/jobs/{id}/run` | POST `run` | Goes on with a task |
| `/content` | GET `view` | Content audit: `issue`, `type`, `status` |
| `/content/counts` | GET `view` | Totals of the audit |
| `/content/images` | GET `view` | Images without alternative text |
| `/content/{id}` | GET `view` | Links of a post |
| `/links` | GET `view` | Links and images checked |
| `/links/summary` | GET `view` | Totals |
| `/traffic` | GET `view` | Daily totals |
| `/traffic/paths` | GET `manage` | Addresses of a `kind` and `name` |
| `/traffic/404` | DELETE `manage` | Deletes records of the 404 log |
| `/files` | GET `manage` | robots.txt, ads.txt and llms.txt |
| `/files/{file}` | GET `manage` | Content and versions |
| `/files/{file}/versions/{version}` | GET `manage` | One version |
| `/checks` | GET `view`, POST `run` | Findings of the pages. GET: `state` (`open`, `ignored` or `resolved`), `level` (`blocks`, `conflict` or `review`) and `code`. POST: `scope` (`sample`, `changed` or `all`), answers with the task |
| `/checks/summary` | GET `view` | Numbers by level and by code, and the pages that could not be read |
| `/checks/{id}` | POST `run` | `state`: `ignored` or `open` |
| `/updates` | GET `view`, POST `run` | Comparison. POST: `moment` (`before` or `after`) and up to 40 `urls` |
| `/digest` | GET, POST and DELETE `manage` | Weekly summary of the current user |
| `/migration` | GET `view` | State of the migration |
| `/migration/choices` | POST `manage` | `key` and `answer` (`keep` or `off`) |

Lists take `page` and `per_page` (up to 100).

## A plan, from start to end

1. `POST /plans` with the operation. While the status is not `ready`, call `POST /plans/{id}/run`: each call works for a few seconds.
2. `GET /plans/{id}` returns the items, each with the value before, the value after, the certainty and the reason, and the `hash` of the list.
3. `POST /plans/{id}/confirm` with the number of selected items in `count` and the `hash`. Without `selected`, the items that are not uncertain. A plan older than 30 minutes is refused, and so is a wrong number.
4. `POST /plans/{id}/run` until it ends. An item that changed since the list was made is skipped.
5. `POST /history/batch/{batch}/undo` undoes it.

A plan belongs to the user who made it.

## Operations

| Operation | Arguments | What it does |
|---|---|---|
| `broken_links` | none, or `{"url": "..."}` | Removes links confirmed as broken, keeping the text |
| `broken_images` | none, or `{"url": "..."}` | Removes images confirmed as broken |
| `featured` | none | Removes featured images confirmed as broken |
| `alt` | `{"values": {"12": "text"}}` | Alternative text, by attachment |
| `media_clean` | none | Unused images to the quarantine |
| `media_rename` | none, or `{"posts": [1, 2]}` | Names of featured images |
| `orphan_files` | none | Files that the library does not know, to the quarantine |
| `image_location` | none | Erases the GPS location |
| `database` | `parts` (`revision`, `trash`, `comment`, `transient`), `keep`, `revision_days`, `trash_days` | Database cleanup |
| `root_file` | `file` and `do`: `save` with `text`, `restore` with `version`, or `remove` | robots.txt, ads.txt and llms.txt |
| `settings` | `{"values": {"name": value}}` | Settings |

`content` and `image_fields` appear in the history and can only be undone.

## Abilities

Eight abilities of the WordPress Abilities API, all of them only reading: `facilitated-routines/get-status`, `get-settings`, `list-history`, `list-tasks`, `get-ai-visits`, `get-not-found`, `get-update-check` and `get-database-totals`. They ask for the same permissions of the panel.
