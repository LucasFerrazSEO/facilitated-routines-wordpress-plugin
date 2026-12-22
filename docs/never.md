# What the plugin never does

Limits of version 2.9.0. A change in any of them is announced in the changelog.

## Content and media

- It never deletes an attachment. Unused images go to a quarantine, with their record in the library, and stay there until someone restores them. Only the copies made when the location of a picture is erased expire.
- It never applies a list that nobody confirmed. Options that you turn on for new uploads (name, empty fields and location) work by themselves and write in the history.
- It never selects for you what it is not sure about.
- It never writes over an edit made after the list: an item that changed is skipped.
- It never makes up alternative text, titles or descriptions. They come from what you typed.

## Files

- It never changes robots.txt, ads.txt or llms.txt written by something else unless you confirm, and it keeps a copy first.
- It never writes in the .htaccess of the root, of wp-content or of wp-includes.
- It never leaves the uploads folder to move a media file.

## Visitors

- It never stores the IP address, the browser, the referring page or the query string of a visitor.
- It never sets a cookie, and never loads a script or a style of its own on the public pages.
- It never sends data about a visitor to anyone.

## Requests

- It never makes a request to another site unless an administrator starts or schedules the check of links and images.
- The check of the pages never opens an address outside the site, not even the canonical or the image that a page points to.
- It never requests an address of an internal network.
- It has no account, license key, usage tracking, remote code or updates from outside WordPress.org.

## Permissions

- It never lets someone do what WordPress would not: besides its own capability, it asks the permission on the object.
- Its abilities only read.

## What has no undo

Comments and expired transients deleted by the database cleanup, and log records deleted on their screens. The screen says so before. The undo of the rest lasts for the days chosen in the settings (30, from 7 to 365).
