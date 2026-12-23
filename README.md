# XLRstats web v3 (League Edition) for CakePHP 5 / PHP 8.1+ (Linux and Windows)

A port of the XLRstats v3 beta web front for [BigBrotherBot (B3)](https://www.bigbrotherbot.net/) from
CakePHP 2.4.3 / PHP 5.3 to **CakePHP 5** (5.2.18 is shipped; the newest 5.x works too) and **PHP 8.1 or newer**
(tested on 8.3). Runs on Linux and on Windows. Current version: see the file `VERSION`.

The look and feel are unchanged: the same themes (`Default`, `DefaultDark`, `Theme10Tr`, `Minimal`),
the same CSS, images, flags, icons, game definitions, leagues, ranks and options.

> The original source was published as an unmaintained beta, and its authors warned against production use.
> This port fixes the defects found while reviewing it (see `CODE_REVIEW.md`), but it is still community
> software. Read that file before you put it on the public internet.

## Requirements

* PHP 8.1 or newer (8.3 recommended; 8.1 is end of life since the end of 2025) with the extensions `intl`,
  `mbstring`, `pdo_mysql`, `json`, `simplexml` and `dom` (`allow_url_fopen` enabled, to read game server status files
  and the news feed). Optional, for the automatic picture extraction: `gd`, `zip` (and `curl` for FastDL).
* A web server that can rewrite requests to `webroot/index.php`: Apache 2.4 with `mod_rewrite`, nginx or IIS
  (see `INSTALL.md`)
* A MySQL or MariaDB database for the web front's own data (users, servers, options)
* B3 with the XLRstats plugin, writing to its own database that this application reads

## Documents

| File | What is in it |
| --- | --- |
| **INSTALL.md** | Step by step installation on **Linux** (Ubuntu / Debian) and **Windows** (XAMPP), cron job / scheduled task, e-mail, settings, backups |
| **UPDATING.md** | Putting a **new release** over an installed site (`bin/upgrade.sh` for Linux, `bin\upgrade.ps1` for Windows), going back |
| **UPGRADING.md** | Moving from the old CakePHP 2 version |
| **WEAPON_IMAGES.md** | Urban Terror 4.3 weapon icons and map pictures, taken from your own game files |
| **CODE_REVIEW.md** | Defects found in the original, what was fixed, what is still open |

## Installation

The package ships with its `vendor/` folder, so no Composer run is needed. Upload it, make `config/`, `tmp/` and
`logs/` writable and open the site in a browser. The installer does the rest. See **INSTALL.md**.

Moving from the CakePHP 2 version? See **UPGRADING.md**. Updating to a newer release of this version? See **UPDATING.md**.

## What changed compared to the original

| Area | Original | This version |
| --- | --- | --- |
| Framework | CakePHP 2.4.3 | CakePHP 5.2 (the newest 5.x works too) |
| PHP | 5.3+ | 8.1+ (tested on 8.3) |
| Authentication | Auth component, SHA1 + salt | Authentication plugin, bcrypt (old hashes upgrade at first login) |
| Authorization | ACL tables (`acos`, `aros`, `aros_acos`) | `config/xlrstats/permissions.php` |
| Cross-controller data | `requestAction()` | `App\View\Helper\DataHelper` over services in `src/Service` |
| Forms | no CSRF protection | CSRF middleware on every POST |
| Configuration | `app/Config/*.php` | `config/app.php`, `config/app_local.php` (written by the installer) |
| Licence check | contacted a remote licence service | removed |

Urban Terror 4.3 / 4.3.4 has its own game profile with local weapon and map pictures. See **WEAPON_IMAGES.md**.

Additions that you may want to use:

* `bin/cake cron`: housekeeping command for a cron job or the Windows Task Scheduler (see `INSTALL.md`).
* **Game pictures** (Dashboard, or `bin/cake images`): takes the weapon icons and map pictures out of your own game files
  and, optionally, from the map files on your FastDL server; new maps are picked up automatically (see `WEAPON_IMAGES.md`).
* `bin/upgrade.sh` / `bin\upgrade.ps1`: one command to install a new release and keep your settings, pictures and names.
* `config/games/local/<game>.php`: your own map and weapon names, which upgrades never touch.
* The map on the *Online players* page uses Leaflet and OpenStreetMap data: no API key, no Google account, no billing.
  (CARTO tiles, used by 3.1.1 to 3.1.4, now need a key and show an "API KEY REQUIRED" watermark without one; the default
  is OpenStreetMap, darkened in the browser. A free CARTO key is optional.) Switch the map, and the pins of the players that are
  online, on or off in Dashboard → Options → Website Options (per server in Server Options).
* Branding: upload your own logo (public pages, installer and login pages) and your own Dashboard logo in
  Dashboard → Options → Website Options → Branding; **Use the standard logo** goes back to the XLRstats logo (INSTALL.md 5C).
* The map is no longer empty when nobody is online: orange circles show where the players of the last days came from
  (places and numbers only, no names; period and on/off switch in the Dashboard). The map background can be chosen from a list
  (OpenStreetMap dark/standard, OpenTopoMap, CyclOSM, Esri, CARTO and Stadia Maps with a free key, or your own tile server),
  with a live preview.
* **Dashboard → Map & location data:** map background, optional CARTO / MaxMind keys, status and download buttons for the
  IP location database, all without editing a file. The installer and the upgrade scripts start the free DB-IP download by
  themselves (flags, countries, map pins; `bin/cake geoip`, see `INSTALL.md` 5A).
* B3's built-in "World" client no longer shows up in leagues or in the player search (`Xlr.hideWorld`).

## How it was tested

On Linux with PHP 8.3, with CakePHP 5.2.16 and (as a compatibility check) 5.4.4: `tests/smoke.sh` requests the pages of a
running site, `tests/images-selftest.php` checks the picture extraction, `bin/check-php-compat.php` scans the code for
things PHP 8.2 to 8.5 would reject. PHP 8.1 could not be installed on the test machine: the code is checked for it by
that scan only. The Windows files (`bin/upgrade.ps1`, `bin/cake.bat`, `bin/xlr-cron.bat`, `webroot/web.config`) were not run
on Windows; read the notes in `INSTALL.md` and `UPDATING.md`, and use `-DryRun` first.

## Licence

The original XLRstats code, graphics and texts are published under the **Creative Commons BY-NC-SA 3.0** licence
by Mark Weirath and Özgür Uysal (<http://www.xlrstats.com>). The licence header of every converted file is
kept, and this port is released under the same licence: attribution, non-commercial use, share alike.

The licence is in `LICENSE`; `NOTICE.md` credits the original authors and lists the third-party components with their own licences.

CakePHP and the Authentication plugin (in `vendor/`) are MIT licensed. The old GeoIP data files in `webroot/` and the
PHP include files in `lib/geoip/` are from MaxMind (their original licence terms apply). The downloaded location
database is DB-IP "IP to City Lite" (CC BY 4.0, credit shown in the footer) or MaxMind GeoLite2 (GeoLite2 EULA).
