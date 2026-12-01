# Security policy

## Reporting a vulnerability

Please do not open a public issue, pull request or forum topic about a vulnerability. Write in private through the [contact page of the author](https://lucasferraz.com/contato/), in English, Portuguese or Spanish.

Include what you can of the following:

- the version of the plugin, of WordPress and of PHP;
- who can exploit it (a visitor, a subscriber, an editor, an administrator) and what they gain;
- the steps to reproduce it on a clean installation;
- the options that must be turned on.

Test only on sites that belong to you. Do not send personal data, passwords or database copies.

## What happens next

1. You get an answer within 3 business days.
2. The report is reproduced, and you are told whether it was confirmed.
3. The fix goes out in a new version on WordPress.org, and the changelog says that it contains a security fix.
4. If you want it, the changelog credits you by name or nickname.

Please keep the details private until the fix is published and sites have had time to update. There is no reward program.

## Supported versions

| Version | Security fixes |
|---|---|
| The latest version on [WordPress.org](https://wordpress.org/plugins/facilitated-routines/) | Yes |
| The previous line, such as 2.6 after the first 2.7 | For six months after the new line comes out |
| Older versions | No. Please update |

## Scope

This policy covers the code of this repository. Problems in WordPress itself go to the [WordPress security team](https://wordpress.org/about/security/); problems in another plugin or theme go to its author.

The limits that the plugin sets for itself are in [docs/never.md](docs/never.md): a way around one of them, such as storing data of a visitor or requesting an internal address, is a vulnerability.

An administrator can already change every setting of a site and, in most installations, its files. A report that only works for an administrator is welcome as a common bug, unless it crosses a limit that WordPress sets for that administrator, such as those of a multisite network.
