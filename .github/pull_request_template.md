<!-- A vulnerability? Please stop here and read SECURITY.md. -->

## What changes

<!-- The problem and how this change solves it. Link the issue, if there is one. -->

## How it was tested

<!-- WordPress and PHP versions, steps, and the test that failed before the change. -->

## Checklist

- [ ] `composer check` passes.
- [ ] The code runs on PHP 7.4, the lowest version of the plugin.
- [ ] Every action checks the nonce, the capability and the permission on the object.
- [ ] Input is sanitized and output is escaped. SQL uses `$wpdb->prepare()`.
- [ ] No request leaves the site and no visitor data is stored without an administrator asking for it.
- [ ] Nothing is deleted or replaced without confirmation and a way back.
- [ ] Texts use the `facilitated-routines` text domain, in English.
- [ ] `readme.txt` has the change, if the user can notice it.
