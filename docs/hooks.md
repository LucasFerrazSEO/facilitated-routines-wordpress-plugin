# Hooks

Actions and filters of version 2.9.0 that may be used by other plugins and by themes. A hook that is not here is internal and may change.

| Hook | Type | Receives | Rule |
|---|---|---|---|
| `faciro_before_apply_plan` | action | plan id, operation, confirmed items, user id | Runs once, before the first item. An exception stops the plan with nothing changed |
| `faciro_after_undo` | action | history entry id, operation, user id | Runs after each entry is undone. An exception does not change the answer |
| `faciro_operations` | filter | list of `FacilitatedRoutines\Operations\Operation` | Adds operations. The ones of the plugin cannot be replaced |
| `faciro_job_handlers` | filter | type => callable( job, deadline ) | Adds types of task. The callable returns state, total, done, errors and, at the end, status `done`. A step that changes nothing fails |
| `faciro_scheduled_tasks` | filter | id => label, type, args | Adds routines. They start turned off |
| `faciro_checks` | filter | code => label, level (`blocks`, `conflict` or `review`), callback and, if wanted, help and source | Adds checks of the pages. The callback receives the page (`url`, `kind`, `object_id`, `status` and `facts`) and returns the text of the proof, or an empty string. Codes are lowercase, from 3 to 40 characters. The checks of the plugin cannot be replaced, and a callback that fails is skipped |
| `faciro_checks_per_minute` | filter | number (30) | Pages of the site opened in each minute by the check, from 4 to 600. Anything that is not a number is ignored |
| `faciro_link_check_args` | filter | arguments, method, URL | Only timeout (never longer), user-agent and headers (never Host) are accepted |
| `faciro_link_host_limit` | filter | number (200) | Addresses of one domain checked in 24 hours, from 1 to 5000. The site itself has no limit. Anything that is not a number is ignored |
| `faciro_media_usage_sources` | filter | id => label, callback( cursor, limit ), builders | More places where an image may be in use. The callback returns items (texts, addresses or ids), cursor and done. `builders` lists the folders of the page builders it covers. A source that fails leaves the media only listed |
| `faciro_digest_lines` | filter | lines of plain text, days | Adds or removes lines of the weekly summary. HTML and line breaks are removed; at most 30 lines of 300 characters. An empty list sends nothing |
| `faciro_bot_signatures` | filter | signatures | Adds or removes agents and sites of the AI report |
| `faciro_journal_max_bytes` | filter | bytes | Size limit of the history table (512 MB). Above it, changes that need undo are refused |
| `faciro_log_retention_days` | filter | days | Retention of the logs |
| `faciro_log_max_rows` | filter | number | Addresses kept one by one, of each kind and name |
| `faciro_sitemap_exclude` | filter | excluded, kind, id, name | Takes an item out of the sitemap of the plugin |

## Examples

Keep a plan from running on weekdays:

```php
add_action(
	'faciro_before_apply_plan',
	function ( $plan_id, $operation ) {
		if ( 'media_rename' === $operation && (int) wp_date( 'N' ) < 6 ) {
			throw new RuntimeException( 'Renaming only on weekends.' );
		}
	},
	10,
	2
);
```

Keep a page out of the sitemap of the plugin:

```php
add_filter(
	'faciro_sitemap_exclude',
	function ( $excluded, $kind, $id ) {
		return 'post' === $kind && 42 === (int) $id ? true : $excluded;
	},
	10,
	3
);
```

Give a role permission to see the reports (once, for example when your plugin is activated):

```php
get_role( 'editor' )->add_cap( 'faciro_view' );
```
