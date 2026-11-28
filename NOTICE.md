# Notice

## This project

XLRstats web v3 "League Edition", ported to CakePHP 5 / PHP 8.1+.
Licensed under **CC BY-NC-SA 3.0** (see `LICENSE`).

## Original work

The original XLRstats web v3 source, its graphics and texts are
(CC) BY-NC-SA 2005-2013 by **Mark Weirath** and **Özgür Uysal**
(<http://www.xlrstats.com>). The licence header of each converted file is kept
as the licence requires. This port changes the code (see `CODE_REVIEW.md` for
what was changed and why) and is released under the same licence.

## Third-party components (their own licences apply)

| Component | Where | Licence |
| --- | --- | --- |
| CakePHP, Authentication, Chronos and other Composer packages | `vendor/` | MIT (see each package's `LICENSE`) |
| Leaflet 1.9.4 | `webroot/leaflet/` | BSD 2-Clause (`webroot/leaflet/LICENSE.txt`) |
| Map data in the map tiles | loaded from the tile provider chosen in the Dashboard | © OpenStreetMap contributors (ODbL) and the provider's own terms; the attribution is shown on the map |
| GeoIP legacy data and PHP include files | `webroot/`, `lib/geoip/` | MaxMind (their original terms) |
| IP location database, downloaded at run time | `config`/`tmp` (not in this repository) | DB-IP "IP to City Lite" (CC BY 4.0, credit shown in the footer) or MaxMind GeoLite2 (GeoLite2 EULA) |
| jQuery, Bootstrap 2, DataTables, jQuery UI, x-editable, Modernizr and other front-end libraries | `webroot/`, `plugins/*/webroot/` | their respective licences (MIT, BSD or dual MIT/GPL; see the headers in each file) |
| jquery.cookiecuttr.js (cookie notice) | `webroot/js/` | GNU GPL v3 or later, (C) 2012 Chris Wharton; it is a separate, unmodified-by-us file that came with the original and keeps its own licence |

## Not included

Urban Terror's artwork (weapon icons, map pictures) belongs to Frozen Sand and
is **not** part of this repository. The site can extract pictures from your own
game files (`WEAPON_IMAGES.md`); do not commit them to a public repository.
