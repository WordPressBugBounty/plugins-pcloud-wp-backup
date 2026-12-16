=== pCloud WP Backup ===
Contributors: ploudapp, the_root
Tags: backup, pCloud
Requires at least: 5.0
Tested up to: 7.1.1
Requires PHP: 8.0
Stable tag: 2.0.13
License: GPLv3 or later

The pCloud WP Backup plugin will help you backup everything on your blog with one click and store it in the cloud in the most secure way.

== Description ==
# pCloud WP Backup

The pCloud WP Backup plugin was created to help you backup everything on your blog with just one click and store it in the cloud in the most secure way possible.

Just create an account select a backup schedule, and we will take care of the rest.

* The backup is done directly in the cloud, so you will have access to all your files on:
Our Blog admin interface.
* All your other devices (laptops, smartphones, tablets etc.) or via https://www.pcloud.com 

## Why you should always have a backup of your website and all its assets

Backups are the ultimate insurance for your website. They ensure that if something were to happen, and you lost all data on it including backup files (which should be regularly updated), then at least one copy of everything would still exist so an emergency situation can easily be resolved with little downtime or disruption.

Just set and forget with pCloud WP Backup. The plugin will backup all your important files automatically, so you can focus on what really matters!

## Restoring backups
The plugin can not only create backups but if something goes wrong with your website it can restore a previous version in just one click

## Security
To guarantee your file's safety, pCloud WP Backup uses TLS/SSL encryption, applied when information is transferred from your website to the pCloud servers. At pCloud data security is our top priority, and we do our best to apply first class safety measures. With pCloud, your files are stored on at least three server locations in a highly secure data storage area. Optionally, you can subscribe for pCloud Crypto and have your most important files encrypted and password protected. We provide the so called client-side encryption, which, unlike server-side encryption, means that no one, except you will, have the keys for file decryption.


== Installation ==
Once installed, you will see a new menu \"pCloud Backup\", open the menu and use the \"Authenticate with pCloud\" link to authenticate with your pCloud account.
After successful authentication, you will be able to enjoy the full functionality of the plugin.

= Minimum Requirements =

* PHP 8.0 or higher
* [pCloud account](https://my.pcloud.com/#page=register&ref=1235)


== Frequently Asked Questions ==
= I am having issues with the plugin, it does not work as expected, what to do ? =

Click \"Backup Now\" and on the upper / right corner of the page you will see small \"debug\" button, click on it and the black info window will show much more debugging / useful info related to the backup process. You can send the content of that black window to: support@pcloud.com and ask for support from the pCloud team. 

= Why the manual ( Backup Now ) works, but the automatic / scheduled does not ? = 

If the manual backup mode works it means that the plugin is functioning correctly, on the other hand - to work correctly in automatic ( scheduled ) mode the website needs to have enough visitors, so they can kick-up the backup process or at least someone needs to visit the admin page of the blog.

= My hosting provider stops long-running requests. Will the backup still complete? =

Since version 2.0.13 the archives are created, and unpacked during a restore, in short steps. If the server stops one of them, the plugin continues from the last saved position. Only the export and import of the database still run in one go, which can matter for very large databases. The settings page tells you what the plugin has noticed about your server before and during a backup. After starting a manual backup, please keep the page open until it finishes.

= How much free disk space do I need? =

The archives are created on your server before they are uploaded, so a backup needs free space for a compressed copy of your website. A restore needs more, because the backup is downloaded and unpacked next to your website before any file is replaced. If there is not enough space for unpacking, the restore stops before anything is changed.


== Screenshots ==
1. Here is a screenshot of the plugin in action

== Changelog ==

= 2.0.13 =
* Fix: backups of larger sites no longer fail while the archives are being created on servers that stop long-running requests. The archives are now created in short steps that continue where the last one stopped, even in the middle of a large file.
* Improved: archives are also split by size (about 500 MB of files each), and a progress bar is shown while files are being compressed.
* Fix: when a backup stops while the archives are being created, the reason is now shown on the settings page; before, the message was written but hidden.
* Fix: a scheduled backup that was stopped by the server no longer starts over again every few minutes.
* Fix: the backup button can be used again after a backup ends or fails, without reloading the page.
* New: the settings page now tells you what to expect from your server before and during a backup: request time limits, slow compression, the time left and low disk space.
* Improved: restoring works in short steps too. The backup is unpacked next to your website first, and your files are only replaced once everything has been unpacked. This needs some free disk space.
* Fix: a damaged or incomplete backup is now refused before anything on your website is changed, and a restore that was only partly successful is no longer reported as completed.
* Fix: a backup whose archive went missing, changed or could not be saved on pCloud is now reported as failed instead of completed.
* Fix: a second backup or restore can no longer be started while another one is running.

= 2.0.12 =
* New: optional retention. Tick "Delete old backups from pCloud automatically" at the bottom of the settings page and choose how many of this site's backups to keep; older ones are removed after each successful backup. Off by default; nothing changes unless you turn it on.
* New: email notifications when a backup fails and/or completes, sent to the site admin address or one you choose. Off by default.
* New: restoring now shows a clear warning and lets you choose files only, database only, or both. A database-only restore downloads just the database archive.
* New: the backup list shows the size of each backup.
* Fix: the Download button now gives direct download links for the selected backup's archives (with their sizes) instead of opening the pCloud web app, which lost the selection on login and sent EU accounts to the US site.
* Fix: a restore request that found no archives no longer starts an empty restore.
* Fix: a scheduled backup that fails while preparing the archives is now reported and does not immediately start over on the next scheduler run.
* Fix: an upload that keeps timing out on one pCloud upload session no longer retries that session for days; the plugin now checks what pCloud already received, resumes after it, or restarts the archive on a fresh session.
* Fix: a restore no longer skips a backup file silently when pCloud fails to answer a download-link request; the request is retried and, if it still fails, the restore is refused with a clear message instead of restoring an incomplete set. The log now also says when the database was not restored because no database archive was downloaded.

= 2.0.11 =
* Fix: automatic backups never ran when the "start between" hours crossed midnight (for example from 22:00 to 06:00). Such windows now work as expected.
* Fix: the settings page always said "There are no scheduled backups". It now shows when the next automatic backup is due.
* Improved: the plugin's messages are now fully translated in all 12 languages, including the backup exclusion settings.
* Removed an unused internal schedule.

= 2.0.10 =
* Fix: a backup whose archive was still being written could be mistaken for a stopped one and reset after 20 minutes on slow servers.
* Improved: the debug log now reports progress while each archive is written to disk, so an interrupted backup shows exactly how far it got.
* Improved: when the server stops a backup on a LiteSpeed or PHP-FPM server, the message now tells you which setting to ask your hosting provider to change.

= 2.0.9 =
* New: exclude files and folders from the backup. Browse your site and pick them from the settings page, or add patterns such as *.log.
* New: exclude database tables from the backup.
* Fix: an upload interrupted part-way could get stuck retrying the same point indefinitely. The plugin now resumes from where pCloud actually is, or restarts the file on a fresh upload session.
* Fix: two overlapping progress requests could upload the same piece of an archive twice. Progress updates are now serialised.
* Fix: the settings page did not load on sites where another plugin's script defined the same global name ("Identifier '__' has already been declared").
* Fix: browsers could keep using the plugin's previous script and stylesheet after an update.

= 2.0.8 =
* Security: improved protection of the plugin's temporary working directory. Updating is recommended.
* Fix: pCloud requests no longer wait longer than many servers allow a request to run, so a slow response is now reported and retried instead of ending the process without a message.
* Fix: the plugin's extended network timeout now applies only to its own pCloud requests, instead of every request made by WordPress, your theme and other plugins.

= 2.0.7 =
* Fix: backups on larger sites no longer stop silently while archives are being created. The plugin again splits the backup into several archives instead of building one very large one, which could exceed the server's memory or time limits with no error shown.
* Fix: a backup interrupted by the server is now detected and reported, instead of leaving the progress screen running indefinitely.
* Improved: the progress log now reports compression progress as it happens, plus server limits and disk space, so a failing backup can be diagnosed from the log alone.

= 2.0.6 =
* Security: hardened the pCloud account-connection flow against Cross-Site Request Forgery (CSRF). Fixes CVE-2026-57757. Updating is recommended.
* Fix: database restore now connects correctly on hosts whose `DB_HOST` includes a port or socket (e.g. `localhost:3306`).

= 2.0.5 =
* Fix: the database backup now connects correctly on hosts whose `DB_HOST` includes a port or socket (for example `localhost:3306`). Previously such hosts failed with "Unknown MySQL server host" and the backup silently continued without the database.
* Fix: when the database dump cannot run, the backup no longer ships a file-only archive that looks complete — the failure is now clearly reported on the plugin page and in the log.

= 2.0.4 =
* Security: fixed a missing authorization check on the plugin's AJAX handler. Backup and account actions now require administrator capability and a valid nonce, closing a flaw where a logged-in lower-privileged user could trigger a backup or disconnect the pCloud account (CVE-2026-14503).
* Security: the temporary directories that briefly hold backup/restore archives are now hardened against direct web access (index.php, .htaccess, and web.config guard files), so archives cannot be listed or downloaded over HTTP.

= 2.0.3 =
* Maintenance release; no functional changes.

= 2.0.2 =
* Security: removed an unsafe TLS verification bypass on upload; the plugin no longer exposes the OAuth access token to page JavaScript or to the debug error log.
* Reliability: fixed a chunk byte-accounting bug that could leave uploads or downloads short or duplicated when a network hiccup split a chunk.
* Reliability: the database restore now streams the SQL file and parses statements with quote-aware splitting, which fixes restoring content containing semicolon+newline sequences and stops the large-site OOM during restore.
* Performance: archive extraction on restore is now a single-pass operation. Large archives restore dramatically faster.
* Performance: operational options (logs, operation state, async queue, notifications) are no longer autoloaded on every WordPress request.
* Fix: deactivating the plugin no longer wipes your OAuth token and schedule. Only full uninstall removes configuration.
* Fix: the "Next scheduled backup" display now shows the correct time.
* Fix: a transient lock prevents concurrent admin-page polls from racing and doubling up chunk uploads.
* Fix: failed chunk uploads and downloads now surface clear errors instead of hanging forever.
* Fix: database dump no longer falls back to writing `backup.sql` into the web-accessible WordPress root on hosts without a usable tmp dir; it now fails closed.
* Fix: transients are always cleared after a database restore, not only when user sessions were preserved.
* Added: unobtrusive rating prompt after two successful backups — a centered modal on the plugin page with two-touch flow (dismissible, only asked once).
* Fix: automatic backups now show progress in the admin UI — previously the progress bar was deliberately hidden for scheduled backups, making them appear frozen.
* Fix: when the admin page is open during an automatic backup, chunks upload at the same speed as manual backups instead of only advancing once per 2-minute cron tick.
* Fix: in-progress automatic backups are no longer silently aborted when the cron's schedule gate rejects (e.g. hour window closing mid-upload).
* Fix: added a version-gated upgrade routine so cron events and new options are correctly registered on plugin update (WordPress does not fire the activation hook on updates).
* Fix: the plugin now self-heals if its scheduled cron event has been cleared between version bumps (deactivate/reactivate of another plugin, cron-management tools, etc.) — the next admin pageview re-registers it instead of silently never running again.
* Tested against WordPress 6.9 (including 6.9.4).

= 2.0.1 =
* Hotfix for cURL http headers issue.

= 2.0.0 =
* Dropped support for PHP lower than 8.0.
* WordPress higher version support.
* Fixes related to failures in ZIP process and better error handling.
* Files larger than 3.6 Gb will not be backed up.
* Plugin with handle much better situation where we have low memory limit on the server.
* Added an option to choose whether to include a database snapshot in the backup archive or not.
* Added an option to choose in what time interval the plugin will try to make a backup.


= 1.5.0 =
* WordPress higher version support.
* Fixes related to the upload process.

= 1.4.0 =
* WordPress higher version support.
* Fix for multiple unsuccesful upload attempts in single upload mode.

= 1.3.0 =
* Additional improvements.

= 1.2.0 =
* API calls related to archive files listing and account info are now moved to backend, due to security concerns of few users.
* Some timings and limits are increased.

= 1.1.1 =
* Added few missing variables to INSTALL / UNINSTALL process.

= 1.1.0 =
* We have implemented new archiving solution, because of several reported issues related to the zipping process.

= 1.0.4 =
* Increased number of failures for blogs with higher number of assets.
* The plugin will retry more than once in case of bad response from the pCloud server.

= 1.0.3 =
* Added an option to choose whether to include a database snapshot in the backup archive or not.
* Much more debugging is added in order to determine the Zipping process issues.

= 1.0.2 =
* First public release, tested and confirmed to be stable enough. 

= 1.0.0 =
* Initial version of the plugin.


== Upgrade Notice ==

= 2.0.13 =
Backups and restores of larger sites now continue where they stopped when the server ends a long request, and incomplete backups or restores are no longer reported as completed. Update recommended.

= 2.0.6 =
Security release (CSRF, CVE-2026-57757) plus a database-restore connection fix. Update recommended.

Plugin is more stable now and expected to work faster for bigger archives.

3raydlnawdqicu8ixwjrjgpr0fqgpae4