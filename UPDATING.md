# Updating XLRstats to a new release

For putting a **new release of this version** over an installed site (Linux or Windows). Moving from the old CakePHP 2
version is a different job: see **UPGRADING.md**. A first installation is in **INSTALL.md**.

The version you have is in the file `VERSION` in the site folder (the page footer shows it too). The release notes of each
release tell you if anything besides the files has to be done (for example a database change); normally there is
nothing else.

## What an update does and does not do

| Is replaced by the new release | Is **kept** (never overwritten, never deleted) |
| --- | --- |
| `src/`, `plugins/`, `templates/`, `vendor/` (CakePHP), `lib/`, `resources/` | `config/app_local.php` (database login, salt, your settings) |
| `webroot/` (css, js, images of the site, `index.php`) | `config/install.lock` |
| `bin/`, `tests/`, the documentation, `VERSION` | `config/image_sources.json`, `config/location.json` (Dashboard → Game pictures, Map & location data) |
| `config/app.php`, `config/routes.php`, `config/games/<game>.php` (the shipped game profiles) | `config/games/local/` (your own map and weapon names) |
| | `webroot/img/games/` (all weapon and map pictures: only pictures that do not exist yet are added) |
| | `webroot/img/branding/` (the logos you uploaded in Dashboard → Options → Website Options) |
| | `logs/` and `tmp/` (this includes the downloaded IP location database in `tmp/geoip/`) |

The database is not touched. Two rules follow from this table:

* Put your own settings only in `config/app_local.php`. A change made inside `src/`, `templates/`, `config/app.php` or
  `config/games/<game>.php` is lost with the next update (the backup that the update makes still has it).
* Your own map names and weapon names go into `config/games/local/<game>.php` (see `config/games/local/README.txt`),
  never into the shipped profile.

## Updating from the Dashboard (since 3.1.20)

**Dashboard → Updates** (super administrators) shows the installed version and the newest release published on
GitHub (github.com/Aciddrop75/Xlrstats-3/releases), with its release notes. **Check now** asks GitHub again,
**Update to X.Y.Z now** downloads the release's `xlrstats-X.Y.Z.zip` and installs it, and when you already have the
newest release, **Repair** writes all its files again (for files that went missing or were changed by hand). While a
newer release exists, a notice at the top of every Dashboard page says so.

The update keeps and replaces exactly what the table above says, the same as the scripts below. Before it touches a
file it checks the download (size, and GitHub's SHA-256 checksum), checks that this PHP can run the new release and
that every file that changes can be written; if not, nothing is changed. It then saves the installed version as a zip
(in `../xlrstats-backups` next to the site when the web server may write there, else in `tmp/backups`; set
`'Xlr' => ['update' => ['backupDir' => '/some/folder']]` in `config/app_local.php` to choose; the newest 3 are
kept). If writing fails half way, the files written so far are put back. The database is not touched; still back it
up first when the release notes mention database changes.

* **The web server must be allowed to change the site's files.** On Linux the files usually belong to root or to your
  own user, so the page says it cannot update; then use `bin/upgrade.sh` below, or give the web server user the files
  (`sudo chown -R www-data:www-data /var/www/xlrstats`). On Windows with XAMPP this normally just works.
* It needs PHP's `zip` extension and a connection to api.github.com and github.com from the server.
* A site that is a git checkout (it has a `.git` folder) is updated with `git pull` instead.
* **Command line:** `bin/cake update --check` only looks, `bin/cake update` installs, `bin/cake update --repair`
  installs the newest release again, and `bin/cake update --file xlrstats-X.Y.Z.zip` installs a zip you downloaded
  (for servers that cannot reach GitHub). Run it as the user that owns the files (`sudo -u www-data bin/cake update`).
  If PHP's OPcache has `opcache.validate_timestamps=0`, restart PHP-FPM or the web server after a command line update.
* **Automatic updates:** Dashboard → Options → Website Options → *auto_update* = Yes makes the scheduled job
  (`bin/cake cron`) install new releases by itself (it looks at most every 6 hours). Off by default. *update_check* = No
  stops the site from asking GitHub at all.
* Moving **to 3.1.20** is done the old way (the script below), because older versions do not have the Updates page.
  From 3.1.20 on you can use the Dashboard.

## Before you start

1. **Back up the database(s)**, once, right before the update. Linux: `bin/xlr-db-backup.sh backup` (see INSTALL.md
   section 9) or `mysqldump -u USER -p xlrstats > xlrstats.sql`. Windows with XAMPP:
   `C:\xampp\mysql\bin\mysqldump.exe -u root xlrstats > xlrstats.sql`, or *Export* in phpMyAdmin.
2. Download the release (`xlrstats-X.Y.Z.zip`) to the machine that runs the site. Do not unpack it: the script does that.
3. The command line PHP must be able to run the new release. The script checks this first and stops before it changes
   anything if it cannot.

## Linux

The update script needs `rsync` and, for `.zip` files, `unzip`: `sudo apt install rsync unzip`.

```
cd /var/www/xlrstats                                  # your site folder
bin/upgrade.sh --dry-run ~/xlrstats-3.2.0.zip         # 1. look first: lists what would change, touches nothing
sudo bin/upgrade.sh ~/xlrstats-3.2.0.zip              # 2. do it (asks to confirm)
sudo chown -R www-data:www-data config tmp logs webroot/img   # 3. the web server user owns what it writes
```

(Replace `/var/www/xlrstats` and the file name. The script prints the `chown` line at the end with your folder in it.)

What the script does, in order: unpacks the package into a temporary folder; checks PHP against it; saves the
installed version as `../xlrstats-backups/xlrstats-<old version>-<date>.tar.gz` (another place:
`XLR_UPGRADE_BACKUP_DIR=/some/folder`); copies the new files over the old ones and removes files that no longer exist
in the release; keeps the files of the table above; empties the cache.

Options: `--yes` (no questions), `--no-backup`. Several sites on one machine: run it in each site folder.

## Windows

Open **PowerShell** (not as administrator unless the site folder needs it) and run the script from the site folder.
The first line of the example is the harmless preview:

```
cd C:\xampp\htdocs\xlrstats
powershell -ExecutionPolicy Bypass -File bin\upgrade.ps1 C:\Users\me\Downloads\xlrstats-3.2.0.zip -Php C:\xampp\php\php.exe -DryRun
powershell -ExecutionPolicy Bypass -File bin\upgrade.ps1 C:\Users\me\Downloads\xlrstats-3.2.0.zip -Php C:\xampp\php\php.exe
```

`-Php` is needed when `php.exe` is not in your PATH (with XAMPP it usually is not). The backup (a plain copy of the
site folder without cache and logs) goes to `xlrstats-backups\xlrstats-<old version>-<date>` next to the site
folder (`-BackupDir D:\backups` for another place). There is no need to stop Apache.

The Windows script was written for PowerShell 5.1 (the one built into Windows 10 / 11) and uses only `robocopy` and
`Expand-Archive`, both part of Windows. It could not be run on a Windows machine while this package was built, so run
it with `-DryRun` first, and keep the backup it makes.

## By hand (any system, also when you only have FTP)

1. Unpack the release on your PC.
2. Make a copy of the whole site folder as a backup.
3. Delete these folders in the site and upload the new ones from the release: `src`, `plugins`, `templates`, `vendor`,
   `lib`, `resources`, `bin`, `tests`, and in `webroot` everything except the folders `img/games` and `img/branding`; in `config` replace
   all files **except** `app_local.php`, `install.lock`, `image_sources.json`, `location.json` and the folder `games/local`
   (`config/games/*.php` and `config/schema/` are replaced).
4. Upload the new `VERSION`, `composer.json`, `.htaccess` and the documents.
5. In `webroot/img/games/`, add only the files that do not exist yet; never overwrite a picture.
6. Empty the folder `tmp/cache` (keep the folder itself and any `.htaccess` in it).

## After the update

1. Open the site and the dashboard and press **Ctrl+F5** (the browser may hold old CSS and JavaScript).
2. IP location data: from 3.1.5 on, `bin/upgrade.sh` and `bin\upgrade.ps1` download the current database (free DB-IP,
   no key) at the end by themselves (`--no-geoip` / `-NoGeoip` skips it). The upgrade **to** 3.1.5 is still done by your
   old script, which does not know this step: the site then starts the download itself in the background at the first
   page view that needs it (at most once in six hours), and the cron job does it too. After a manual upload, press *Download again now* in
   Dashboard → Map & location data, or run `bin/cake geoip update`; see `INSTALL.md` 5A.
2b. **Upgrading from 3.1.1 to 3.1.4:** the map showed an "API KEY REQUIRED" watermark (CARTO changed its rules). This release
   uses OpenStreetMap tiles that need no key; nothing to do. If you set `Xlr.map.style` in `config/app_local.php`, `dark`
   and `light` now mean OpenStreetMap, and `carto-dark` / `carto-light` need a free CARTO key (see `INSTALL.md` 5B).
3. Check that the pages work: on Linux `bash tests/smoke.sh https://your-site/xlrstats` requests the main pages and
   reports every error. If a page shows an error, the reason is at the end of `logs/error.log`.
4. Check the picture extraction when you use it: `php bin/cake.php images status`.
5. If the release notes mention new options or settings, they are in Dashboard → Options.

## Going back

Everything the update replaced is in the backup it made. Linux:

```
tar -xzf ../xlrstats-backups/xlrstats-3.1.0-YYYYMMDD-HHMMSS.tar.gz -C /var/www/xlrstats
```

Windows: `robocopy "C:\xampp\htdocs\xlrstats-backups\xlrstats-3.1.0-YYYYMMDD-HHMMSS" "C:\xampp\htdocs\xlrstats" /E`
(use the real backup folder name). Then empty `tmp/cache`. Because the database is not changed by an update, no
database restore is needed unless the release notes said the release changed it.

## If you updated by hand before and edited `config/games/iourt43.php`

Releases before 3.1.0 had no `config/games/local/`. If you added map or weapon lines to `config/games/iourt43.php`,
copy just those lines into `config/games/local/iourt43.php` (layout in `config/games/local/README.txt`) **before** you
run the first update that has the script, then update. Otherwise the new shipped profile replaces your edits (they are
still in the backup).

## Newer CakePHP (optional, PHP 8.2 or newer)

The release contains **CakePHP 5.2.18**. CakePHP 5.2 runs on PHP 8.1 to 8.5 and, according to the CakePHP project, still
gets security fixes until version 5.5 is released (there is no date for that yet). The line that is actively maintained
is 5.4; it needs PHP 8.2 or newer. There is no need to change anything on a site that works. If you want the newest
CakePHP 5.x anyway, and run PHP 8.2 or newer, with [Composer](https://getcomposer.org/) installed, in the site folder:

```
composer update --no-dev --optimize-autoloader
bash tests/smoke.sh https://your-site/xlrstats      # then look at the site and logs/error.log
```

`composer.json` allows any `5.x` from 5.2 on (`^5.2`); Composer picks the newest one your PHP can run (on PHP 8.1 it
stays on 5.2.x). The pages were checked against CakePHP 5.4.4 on PHP 8.3 with the smoke test, but with a hand-made copy
of the dependencies, not with a real `composer update`. A later `bin/upgrade.sh` puts the shipped `vendor/` back
(CakePHP 5.2.18), so repeat the command after each update, or keep using the shipped version.

## For whoever publishes releases

1. Raise the number in `VERSION` and `'version'` in `config/app.php`, and write release notes (mention database changes
   first, if there are any).
2. `bin/make-release.sh /some/folder` builds `xlrstats-<version>.zip` and `.tar.gz` without anything that belongs to one
   installation (`app_local.php`, `install.lock`, logs, caches, your `config/games/local/*.php`).
3. Try it: install the previous release in a test folder, run `bin/upgrade.sh --dry-run` and then the real update with
   the new package, then `tests/smoke.sh`.
