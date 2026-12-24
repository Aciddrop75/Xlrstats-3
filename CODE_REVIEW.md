# Code review and clean-up report

Scope: the whole `app/` tree of *xlrstats-web-v3-master* (CakePHP 2.4.3, PHP 5.3 era), ported to CakePHP 5 (5.2.16 shipped, the newest 5.x checked) / PHP 8.1+.
This report lists what the review found, what was changed, what is still open, and how the result was checked.

## 1. Defects found in the original and fixed

### Security

| # | Finding in the original | Now |
| --- | --- | --- |
| 1 | **"My soldiers" could be forged:** the user id, and the id of a soldier to delete, came from the request. Any logged-in user could add or remove soldiers of other users. | The user is always the logged-in user. Deleting checks that the soldier belongs to him. Only POST is accepted. |
| 2 | **Options could be edited generically:** the dashboard's inline editor took the field name from the request and wrote it to the record. | Only the `value` and `locked` columns can be edited, only by POST and only via ajax. |
| 3 | **Deleting through GET links** (users, servers, soldiers, server groups): any link or image on another site could trigger it. | Delete actions accept POST only, and the buttons are forms with a security token. |
| 4 | **No CSRF protection anywhere.** | The CakePHP CSRF middleware protects every POST. Dashboard ajax calls send the token in a header. |
| 5 | **SQL injection in the DataTables search/sort:** the search text and column index from the request were put into SQL. | `DataTableService`: search text is bound as a parameter (with `LIKE` wildcards escaped), sort columns come from a whitelist. |
| 6 | **Ranking with a MySQL user variable (`SET @place = 0` and `@place := @place + 1`)** inside queries built from request data. | The position is calculated by `LeagueService` without session variables. |
| 7 | **Public `config` page cleared the cache and dumped the configuration on a plain GET.** | The side effects are gone. |
| 8 | **The licence check phoned home** to a remote service. | Removed, together with the licence promo in the installer and the layouts. |
| 9 | **XSS:** profile fields were echoed unescaped in the social-button element; news feed content was output raw. | Output is escaped. Feed HTML is reduced to a short list of harmless tags, `javascript:` links and event handlers are removed, and only `http(s)` links are used (with `rel="noopener noreferrer"`). |
| 10 | **Passwords were stored as `sha1(salt . password)`.** | bcrypt through the Authentication plugin. Old hashes are accepted once (see `UPGRADING.md`) and replaced at the first login. |
| 11 | **Remote XML (server status, feeds) was fetched on every page view**, with no timeout handling. | Fetched through one `RemoteXml` helper with a timeout and a short cache (5 minutes for the feeds). A failing feed shows a notice instead of an error. |

### Correctness

* The *M.I.A.* (missing in action) list was rebuilt. It now lists players who were last seen more than `max_days` ago,
  with the same hiding rules as the leagues (banned players, minimum kills and connections).
* Weekly and monthly history accept both the B3 plugin's date column and a number plus year column.
* The server players list pointed to a flag image that never existed in the package (`flags/unknown.gif`); it now uses
  the neutral flag.
* **Weapon and map pages with real data (found on a live install):** the pages returned HTTP 500 with data that the
  test database did not contain. (1) The achievements query bound a list of weapons to one value; it now uses `IN (...)`,
  and a weapon group the player never used counts as 0. (2) The pie-chart helper no longer fails when a list is empty
  (for example no team kills or suicides on the whole server, or a player with no kills), and the templates no longer
  call `end()` on a list that was never filled.
* **Installer behind a sub folder:** the CSRF cookie that the installer discards after writing the new security salt
  was cleared on the wrong path, so the next form could be refused (HTTP 403) once. The dashboard favicon link also had
  the folder name twice.
* Opponent comparison, news feed and similar pages no longer fail with a PHP error when data is missing
  (an unknown pair of players, an unreachable feed, a table without the `assists` columns).
* The registration, installer and *add user* forms now save the group, slug and active flag
  (a bug of the port that was caught during testing: `Entity::set()` with an array applies the mass-assignment guard).

### Maintainability

* `requestAction()` (a hidden extra request for every block on a page) is gone. The data comes from services in
  `src/Service`, handed to the templates through `App\View\Helper\DataHelper`.
* The ACL tables were replaced by a readable permissions file, `config/xlrstats/permissions.php`.
* Models, controllers and helpers use `declare(strict_types=1)`, type declarations and PSR-4 autoloading.
* Dead code was removed: unused layouts (`js`, `xml`, `rss`, `flash`), views without a controller action
  (`opponents_json`, `UserSoldiers/edit`, `UserSoldiers/view`), the unused `insert_license` element and
  `Pages/config` side effects.
* Themes are now plugins (`plugins/DefaultDark`, `Theme10Tr`, `Minimal`).
* Settings written by the installer live in `config/app_local.php`, so `config/app.php` can stay under version control.
* Folders that are not meant for the web carry a deny-all `.htaccess`.
* `bin/cake cron` replaces the old way of running periodic jobs.

### Found in the server logs after going live

* The home page linked "Current map" / "Favorite map" / "Favorite weapon" to a detail page even when the map or
  weapon had no statistics yet, so the link ended in a 404 ("Invalid map"). Without a record the name is now plain text.
* The server switcher in the menu kept the id of a detail page (`/1/map_stats/view/7` became `/2/map_stats/view/7`).
  Ids differ per server database, so this opened the wrong record or a 404, and the 404 page repeated the problem.
  The switcher now goes to the list of the same section (maps, weapons, players, penalties) or to the home page.

### Release 3.1.20

Requested: "the same feature as the Echelon/B3 rebuild: the site checks for a new update and updates itself".

* **New: Dashboard → Updates.** Shows the installed version and the newest GitHub release of Aciddrop75/Xlrstats-3
  with its notes; *Check now*, *Update to X now*, and *Repair* (install the newest release again). A notice on every
  Dashboard page tells super administrators when a newer release exists (it reads the last check and never waits
  for GitHub). Only super administrators can open the page. Echelon follows the newest commit of its branch; this
  follows published releases, because those are what you test and attach the zip to.
* **How it installs** (`src/Service/UpdateService.php`): reads `releases/latest` from the GitHub API (cached 6 hours),
  downloads `xlrstats-X.Y.Z.zip`, checks its size and GitHub's SHA-256 digest, unpacks it into `tmp/updates`, refuses
  zips that are not XLRstats or have paths that leave the folder, checks the PHP version and extensions from the new
  `composer.json`, and checks that every file that changes is writable, all before it touches anything. Then it saves
  the installed version as a zip (outside the web folder when it can; newest 3 kept), writes each file through a
  temporary file and a rename, removes program files the new release no longer has (and the folders that become
  empty), writes `VERSION` last, and empties the cache and OPcache. What is kept is the same list as `bin/upgrade.sh`.
  If a write fails, every file written or removed so far is put back.
* **Command line:** `bin/cake update [--check] [--repair] [--file ZIP]`. **Cron:** `bin/cake cron` looks for a new
  release and installs it when the new option *auto_update* is Yes (default No). New option *update_check* (default
  Yes) switches the looking off. Both are site-wide (not per server).
* **Tested** (PHP 8.3, the site running as www-data, a real GitHub release): from the Dashboard, a test site at 3.1.18
  was updated to the real v3.1.19 release; afterwards it was identical to the release zip except for the kept files
  (config/app_local.php, install.lock, a logo, an own map picture), a stray old file was removed, and the backup zip
  was written. With `--file`: a normal update (changed, added and removed files), a file the web server may not write
  (refused, nothing changed), a write that fails half way (everything put back, no temporary files left), a zip that
  is not XLRstats, a zip with `../` paths (refused), and the limit of 3 backups. The smoke test and the PHP 8.1
  compatibility check pass.
* **Not tested:** Windows (rename over an existing file is supported by PHP there, but was not run), IIS, and a
  server whose PHP has no cURL (the stream fallback is the same code the GeoIP download uses).

### Release 3.1.19

Requested: on a phone the Leagues and Servers menus did not work.

* **Leagues and Servers menus on phones and tablets: fixed.** On a touch screen Bootstrap 2.3 lays an invisible,
  full-screen `.dropdown-backdrop` over the page when a menu opens, so that a tap outside closes it. In the collapsed
  (☰) menu that layer covered the open menu itself, so a tap on a league or a server only closed the menu again.
  `xlrstats.theme.css` now keeps the backdrop in the page flow (`position: static`): taps reach the menu entries, and
  a tap on the menu heading still closes it. This also covers the theme picker, the login menu and the History tab of
  the player page on touch screens. Tested in headless Chrome with touch emulation at 390px: a league and the second
  server open from the phone menu, and desktop menus work as before.
* **Servers menu before the cookie notice is accepted.** cookieCuttr replaces the Servers menu with its "accept
  cookies" notice until the visitor accepts. That notice floated out of the phone menu, so the menu looked empty. It is
  now shown inside the menu as normal text with its Accept button.

### Release 3.1.18

Requested: work on the open GitHub issues and look for security problems again.

* **Issue #3, "Allow visitors to register" only reloads the page: fixed.** The Dashboard made its Yes/No and text fields
  editable from a list of element ids in `dashboard.js`. Options added later (*Allow visitors to register* and the three
  map options) were never added to that list, so clicking them did nothing. Every link with `data-url` and `data-pk` is
  now made editable from its own `data-type`, so new options work without touching the script. The same change fixes
  the Server Groups page, where the name and description fields of every group shared one id and only the first group
  could be edited. Tested in headless Chrome: all 86 option fields are editable, *Allow visitors to register* switched
  to No and back, and `/register` followed it.
* **Issue #2, obsolete footer links: done.** The footer of all three layouts now comes from one element,
  `templates/element/footer_links.php`. The links to xlrstats.com, bigbrotherbot.net, Echelon, the B3 news feed and
  PhpStorm and the empty *Community* entries are gone. New options in *Dashboard > Options > Website Options*
  (created on existing installs automatically): `community_name`, `community_url`, `forum_url`, `discord_url`,
  `custom_link_name` and `custom_link_url`. A link with an empty address is not shown. The credit line keeps the names
  of the original authors and the licence, as the licence asks, without the external Creative Commons picture.
  The *HOME* menu link used the old default `http://www.xlrstats.com/`; that value, or an unusable one, now opens the
  home page of the statistics, and new installs start with `/`.
* **Security: options typed in the Dashboard went into pages unescaped.** The home link, the ban dispute link and the
  organisation and country of the Terms of Service page were printed as they were stored. A server administrator
  (who can override options for their servers) could have put a script there that runs when a super administrator
  opens the page. Links are now used only when they are `http(s)` addresses or paths on the site
  (`XlrFunctions::safeUrl()`), texts are escaped, and the Dashboard refuses other addresses and table names with
  characters other than letters, digits and underscores when they are saved.
* **Security: locked options could still be overridden.** A server override saved before an option was locked kept
  working. Overrides of locked options are now ignored. *Allow visitors to register* can no longer be overridden per
  server (registration creates accounts for the whole site).
* **Security: the B3 database password was sent to the browser** on the server edit form (in the value of the
  password field). The field is now empty; leaving it empty keeps the stored password, and it must be typed again
  when the database host or user changes, so the stored password is never sent to another host.
* **Security: password reset tokens are stored as a SHA-256 hash** (64 characters, the token itself is only in the
  e-mail), and a reset link stops working when the password is changed while logged in. A reset link that was sent
  before the update no longer works; request a new one. Tested: e-mail sent to a local SMTP server, the stored value
  is the hash, the hash itself is refused as a token, the new password works, the token is cleared.
* **Smaller fixes:** the About page used a PHP short tag (`<? echo`) that is printed as text when `short_open_tag` is
  off; profile account names (Steam, Facebook, Twitter) are URL-encoded in the contact links; the player page no
  longer writes warnings to the log when the B3 tables have no `assists` columns.
* **Checked:** the smoke test (no failures), `php -l` on every changed file, `bin/check-php-compat.php`, the server
  edit form, the footer in the default and DefaultDark layouts, and a stored script in the home link, dispute link,
  ToS name and server overrides (none ran).
* **Refreshed layout, phone and tablet layout, Light/Dark/System theme (default theme only).** New
  `webroot/css/xlrstats.theme.css` (one set of colour variables for a light and a dark theme, cleaner cards, rounded
  corners), `webroot/css/xlrstats.responsive.css` (Bootstrap 2 responsive grid, built from
  `webroot/css/less/xlrstats.responsive.less`), `webroot/js/xlrstats.theme.js` and `templates/element/theme_switcher.php`
  (a Light / Dark / System picker in the header; the choice is kept in the browser, System follows the device), and
  `webroot/img/logo-dark.png` (light-lettered copy of the stock logo for the dark theme; an uploaded logo is used as it is).
  On a phone the menu collapses, the server info boxes go two by two, tables scroll inside their card, and the cookie
  notice is a bar at the bottom of the screen. Charts have a transparent background. The DefaultDark, 10Tr and Minimal
  themes and the Dashboard are unchanged.
* **Updating from 3.1.17:** nothing besides the files. The new footer link options are added to the database on the
  first page view, the reset token column (`varchar(128)`) already fits the 64-character hash, and no file was removed.
  Reset links sent before the update stop working (see above).
* **Not done:** the old front-end libraries (jQuery 1.8, Bootstrap 2) are still in place.

### Release 3.1.17

Requested: look at the open issue on GitHub, review the code for security problems, and let map and weapon pictures be `.tga` files too.

* **Issue #1, "Add option to allow registration or not": done.** New option *Allow visitors to register an account themselves* (Dashboard > Options > Website Options, Yes by default, added to existing installs automatically). With *No* the Register page is closed everywhere: `/register` and `/users/add` redirect to the home page with the message "Registration is closed.", and the Register links in the menu and on the login page are hidden. Administrators can still add users in the Dashboard. Tested open and closed, including direct POSTs from a script with a valid CSRF token (no user was created while closed).
* **Security review: stored cross-site scripting fixed.** I planted a script payload in names that come from the game servers (player names, aliases, penalty reasons, map and weapon names, server name, slogan, map in `current_svars`) and probed every page. A number of pages put these values into the HTML without escaping: the map, weapon, player-map, player-weapon, penalty and alias lists (their JSON data is inserted into the page as HTML by DataTables), the map, weapon, achievement and penalty detail pages, the server info page, the server header, the opponents list, the wall of shame, and the chart titles (inline JavaScript). All of those are now escaped (`h()`, and a new `XlrFunctionsHelper::js()` for values inside a script). After the fixes the payload ran on none of the 74 public pages, 14 dashboard pages, about 11 data endpoints and 34 extra addresses that I requested. Server and map names are now escaped through `serverLabel()` in the menus and dashboard lists too.
* **Security headers.** Every page now carries `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN` and `Referrer-Policy: strict-origin-when-cross-origin` (`src/Middleware/SecurityHeadersMiddleware.php`). `Strict-Transport-Security` is available but off (`Xlr.hsts`), because it cannot be undone easily. Switch the headers off with `Xlr.securityHeaders => false`. Files that Apache serves itself (pictures, scripts) do not pass through PHP and do not get them.
* **Session cookie.** SameSite=Lax and strict session mode are set; the cookie is Secure on HTTPS (CakePHP detects HTTPS; `Xlr.secureCookies` forces it).
* **Rate limit for password guessing and form spam** (`src/Middleware/ThrottleMiddleware.php`): 10 failed logins in 10 minutes, 5 password-reset requests in 15 minutes, 10 registrations in an hour, per visitor address, then "429 Too Many Requests" with a `Retry-After` header. Successful logins are not counted. Tested: the 11th wrong password is refused, twelve correct logins in a row all work. Limits can be changed or switched off in `config/app_local.php` (`Xlr.throttle`). Behind a reverse proxy set `Xlr.trustProxy => true` (off by default, the header can be forged when there is no proxy), otherwise every visitor shares the address of the proxy.
* **Password reset no longer reveals which e-mail addresses have an account.** It gives the same answer for known and unknown addresses.
* **Picture handling limits.** A picture that is small to download can be huge once decoded (a PNG that declares 40000 x 40000 pixels, a TGA that declares 65535 x 65535, a `.pk3` entry that unpacks to hundreds of MB). The size is now read from the header before anything is decoded, and `.pk3` entries are read with a size limit (16 MB). Picture names must start with a letter, digit or underscore.
* **New: TGA pictures for maps and weapons.** Copy `ut4_turnpike.tga` into `webroot/img/games/<game>/maps/` or `42.tga` into `.../weapons/` and it is turned into the `.png` the browser can show (browsers cannot display TGA): on first use on a page, with the new button *Convert TGA files now* on the Game pictures page, with `bin/cake images convert [--game g] [--force]`, and by the scheduled `cron` job. Upper-case names such as `UT4_Abbey.TGA` are accepted. The `.tga` is left in place; a newer `.tga` replaces an older `.png`; a bad file is reported and not tried again until it changes. The TGA reader is new and streams the file: true colour 15/16/24/32 bit, colour mapped, grey scale, raw and run-length, all four origins. New test `php tests/tga-selftest.php` (60 checks, includes broken and oversized files).
* **Checked and found fine:** every state-changing action requires POST; all database values go through bound parameters (only table names from options are inserted, and they are checked against `^[A-Za-z0-9_]+$` where used); the legacy SHA1 password check uses `hash_equals`; reset tokens are random and expire after 12 hours; `.git`, `composer.json`, `config/`, `logs/`, `vendor/`, `src/`, `bin/` and the other application folders answer 403/404 from the web.
* **Not done / not covered:** no lock on a single account (it would let a stranger lock the administrator out); the picture-folder and FastDL address fields in the dashboard make the server fetch addresses chosen by an administrator (administrators only, so left as is); the XSS probing covered the values listed above, not every possible source; not tested on PHP 8.1, on Windows, with a real mail server, or with a non-super administrator.

### Release 3.1.16

Final review before the first push to GitHub. Checked: `php -l` on all application files, the PHP 8.1 to 8.4 compatibility scan, shell and Python syntax, the 65-request smoke test, and a crawl of 60 public and dashboard pages with a headless browser (no PHP warnings, no JavaScript errors, no missing local files; only third-party widgets such as ShareThis, PayPal and Gravatar could not load because the test machine has no internet). The application log did not grow during the crawl.

* **Fixed: a clone of the repository had no `tmp/sessions`, `tmp/cache` or `tmp/tests` folder.** Git does not keep empty folders. The zip packages and `bin/upgrade.*` create them, so only a plain `git clone` was affected, where the installer would report that `tmp/sessions` is not writable. The repository now carries a `.gitkeep` in `logs/`, `tmp/cache/`, `tmp/sessions/` and `tmp/tests/` (the `.gitignore` already lets them through), and `bin/make-release.sh` adds them to the packages.
* Checked that the release tree stages cleanly: about 3,580 files, no nested `.git` folders under `vendor/`, and none of `config/app_local.php`, `config/install.lock`, `config/location.json` or `webroot/img/branding/`.
* Not a code change: the working folder used while developing still has `.git` folders inside some `vendor/` packages (checked out by Composer from source). Publish from the release package, not from that folder.

### Release 3.1.15

* **E-mail settings checked** (request: "validate the e-mail server setting work on the site"). I cannot reach your
  mail server (mail.theforgeservers.com) from here, so the check ran against a local test SMTP server (aiosmtpd) that
  behaves like Postfix: STARTTLS on one port, SSL on another, login required, a self-signed certificate. Through the
  real web pages (registration, with the e-mail sent by the site), headless Chrome: **works** with port 587 + `tls`
  and login when the certificate is trusted (`ssl_cafile`), with `ssl://` host on 465, and with the certificate checks
  switched off; **fails as it should** with a self-signed certificate that is not trusted, a host that is not the
  certificate's name (an IP address), a wrong password, `tls` missing on a server that requires STARTTLS, and a closed
  port; each failure is written to `logs/error.log`. Complete flows with the message the site sent: verification
  e-mail (login refused before, accepted after clicking the link), password reset e-mail (link, new password, the
  old one no longer works). The test messages had the sender, recipient, subject and a link with the site address.
  **Not tested:** your real server, real delivery to an inbox, SPF/DKIM/DMARC, a server on port 25 without login, and
  OAuth mail services (Gmail/Microsoft need an app password or OAuth; not tried).
* **Defect found and fixed: two contradicting messages.** When sending failed the visitor saw both "You should receive an
  e-mail shortly" and "the e-mail could not be sent" (registration and password reset). Now only one is shown: the
  success message when the mail server accepted the e-mail, otherwise the warning, which now also says to contact the
  administrator (`AppUsersController::sendMail()` returns whether it worked).
* **New `bin/cake mail` and `bin/cake mail test <address>`** (`src/Command/MailCommand.php`): shows the transport, host,
  port, STARTTLS, user name and whether a password is set (never the password) and the sender; warns when no SMTP
  server is set (this machine's `sendmail` is used, which is usually missing), when a login is set without encryption,
  when certificate checks are off, and when the sender is still the example `noreply@xlrstats.com`; the test sends a real
  e-mail and turns the error into a hint (connection refused or timed out, certificate not trusted or name mismatch,
  STARTTLS needed, login refused, sender or receiver refused, no sendmail). All eight situations above were run
  with it and gave the expected exit code and hint. A bug in my first version (it read the sender from `Configure`,
  where the bootstrap has already removed it) was found by that run and fixed.
* `INSTALL.md` section 6 now has the settings for your own Postfix/Dovecot server (587 STARTTLS, 465 SSL, certificate
  name, self-signed certificates, port 25 blocks) and the reminder that reverse DNS, SPF, DKIM and DMARC decide
  whether the e-mails reach an inbox.

### Release 3.1.14

* **White borders around the uploaded Dashboard logo (reported with a screenshot).** 3.1.13 put an uploaded Dashboard
  logo on a light rounded plate with padding and shrank it to 30 px high, so a logo that already has its own dark
  background looked framed in white. Now the logo fills the whole logo box of the top bar (193x40 px) with no plate,
  padding or border (`.navbar .logo.logo-custom` in `dashboard.css` and `navbar.less`; the link gets the class
  `logo-custom` when an own Dashboard logo exists; `object-fit: contain`, so a different proportion leaves bare bar, not
  white, at the sides). Upload about 772x160 px for sharp screens (the stored maximum is now 772x160). The preview in the
  Branding section shows the logo the same way. **Consequence:** a logo with a transparent background and dark lettering
  is hard to read on the dark bar; give it a background of its own or use light colours. The standard 149x23 logo is
  unchanged. The main logo (public pages) is unchanged.
* **Checked** in headless Chrome on Apache: a 308x62 PNG and a 3000x1000 JPG both fill the box exactly (193x40 at the
  left edge of the bar, bar height 41); the screenshot shows no light border; *Use the standard logo* restores the 149x23
  logo and removes the class. Not seen: other browsers, a narrow phone screen.

### Release 3.1.14 (packaging, same number)

* **Packages no longer contain `.git` folders.** The `vendor/` folder of the earlier packages held 812 files of the
  CakePHP libraries' own `.git` folders (Composer had installed them from source), which made the package larger and
  turned `git add vendor` into "embedded git repository" warnings (the files of those libraries would not have been
  committed). `bin/make-release.sh` now leaves every `.git` folder out. New `.gitignore` (installation files, logs and
  caches stay out of a repository; `logs/.htaccess` stays in) and `.gitattributes` (`*.sh` and `bin/cake` keep Unix line
  endings, so a clone made on Windows still runs on Linux) for people who keep the site in GitHub. The 3.1.14 files were
  rebuilt with this; the code is the same as the first 3.1.14 build.

### Release 3.1.13

* **Back to the original logos.** `webroot/img/logo.png` and `webroot/dashboard-assets/img/admin-logo.png` and all logo
  CSS are byte-identical to 3.1.11 again (compared with the 3.1.11 package). The two `*-original.png` copies of 3.1.12
  are gone, and the 3.1.12 size and plate rules now apply only to an uploaded logo (class `brand-custom`).
* **Branding in Dashboard > Options > Website Options.** A new *Branding* section below the options table lets a
  super admin upload a **main logo** (public pages in all themes, installer, Dashboard login/password/registration pages)
  and a **Dashboard logo** (top bar), and press *Use the standard logo* to go back. Nothing has to be edited in a file.
  * `src/Service/BrandingService.php`: takes the type from the content (PNG, JPG, GIF, WebP; SVG is refused), refuses
    more than 2 MB, less than 16 px or more than 12 million pixels (checked before decoding), scales down to at most
    1600x400 (main) or 680x120 (Dashboard; 772x160 since 3.1.14) and **saves a new PNG with GD** to `webroot/img/branding/{logo,admin-logo}.png`
    through a temp file and a rename. The upload itself is never stored, so a script or other data appended to a picture
    does not survive. The file name is fixed (nothing comes from the request), the kind must be `logo` or `admin`.
  * `plugins/Dashboard/src/Controller/Admin/BrandingController.php` (`save`, `reset`; POST only, CSRF-protected like all
    Dashboard forms; not in the list of controllers a non-super admin may open, so super admins only, like Options).
  * `src/View/Helper/BrandingHelper.php` (loaded in `AppView`): `logo()`, `adminLogo()` and, for the two dark themes that
    draw the logo as a CSS background, `backgroundStyle()`. A custom logo gets a `?v=<file time>` so browsers fetch a
    changed picture. The Dashboard login pages link a custom logo to the site home instead of xlrstats.com.
  * Display: the main logo is scaled to fit 308x62 (upload about 1232x248 for sharp screens); the Dashboard logo
    was fitted into 160x30 on a light plate (replaced in 3.1.14, see below). The form shows each logo as it will look and offers a reset.
  * **Upgrades keep the logos**: `webroot/img/branding/` is excluded in `bin/upgrade.sh`, `bin/upgrade.ps1` and
    `bin/make-release.sh`; `INSTALL.md` 5C, `UPDATING.md` and `README.md` describe it (manual updates: leave the folder).
* **Dark themes in a sub folder.** The DefaultDark and 10Tr themes named the logo in their CSS as `../../../img/logo.png`,
  which points above the application folder when the site is installed in a sub folder such as `/xlrstatsv3/`, so the
  logo was a 404 there (this was already so in 3.1.11 and earlier). The logo address now comes from the layout
  (`BrandingHelper::backgroundStyle()`), which knows the base address.
* **Checked** (headless Chrome on Apache, site in the sub folder `/xlrstatsv3/`, 24 checks): defaults are 308x62 (public,
  login) and 149x23 (Dashboard); the main logo upload (1232x248 PNG) is stored unchanged in size and shown at 308x62;
  a 3000x1000 JPG is stored as a 1200x400 PNG; a GIF is accepted; a PNG with `<?php ... ?>` appended is stored without it;
  SVG, a text file named `.png`, a 5000x4000 picture, an 8x8 picture and a 3 MB file are refused with a message and
  nothing is stored; the Dashboard logo upload shows at 161x32 in the bar; the login page shows the custom logo and links
  home; a POST without the CSRF token is refused (403), an anonymous POST is refused (403), a GET is refused (404);
  *Use the standard logo* restores the standard files; the Options page re-opens the Website tab after saving. The
  DefaultDark and 10Tr themes show the custom and the standard logo (308x62, `background-size: contain`); Minimal shows
  an `<img>` (its own layout, its logo box is 328 px wide: not changed). **Not tested:** PHP 8.1, Windows,
  `bin/upgrade.ps1`, a non-super admin account (the controller is not in the non-super list, but no such user was
  tried), and a server where `upload_max_filesize` is below 2 MB (the page then says the picture is too large). A WebP
  upload was checked on the service level only (this sandbox's GD supports WebP; a PHP without it refuses the picture
  with the "damaged" message).

### Release 3.1.12

* **The Forge Guild + XLRstats logo.** `webroot/img/logo.png` (the main logo: public pages in all three themes, the
  installer, and the Dashboard login, password and registration pages) is the supplied 1232x248 picture, shown at the
  old size of 308x62 so it is sharp on high-resolution screens (`.logo img` in `xlrstats.generic.css`; the two dark
  themes use it as a background with `background-size`). `webroot/dashboard-assets/img/admin-logo.png` (the top bar
  of the Dashboard) is the supplied 308x62 picture, shown 30 px high. The dark top bar made the dark letters of the logo
  hard to read, so the admin logo sits on a light rounded plate (`.navbar .logo img`). The Dashboard login box shows
  the main logo scaled to the 300 px box (`.login-logo img`). The earlier pictures are kept as
  `webroot/img/logo-xlrstats-original.png` and `webroot/dashboard-assets/img/admin-logo-original.png` to switch back by
  copying them over `logo.png` / `admin-logo.png`. The pictures are part of the package, so an upgrade keeps them; a
  site that wants its own logo replaces those two files (keep the proportions 308:62 for the main logo).
* **Checked** in headless Chrome on Apache: the public page, the login page and the Dashboard top bar show the new
  pictures at the expected sizes (308x62, 300x60, 161x32 with plate). The two dark themes were only checked by compositing
  the logo on black (the dark parts of the logo stay readable there); not opened in a browser.

### Release 3.1.11

* **The team on the Online Players page showed "-1" (reported with a screenshot).** The page shows the number B3 stores
  for the team of a player when the game profile has no name for it, and the Urban Terror profiles (4.1, 4.2, 4.3) had
  no team names at all. B3's numbers are -1 unknown, 0 free, 1 spectator, 2 red, 3 blue (`b3/__init__.py`), and B3's
  Urban Terror 4.3 parser only maps `red`, `blue` and `spectator`: every other value, in particular the team `free`
  of free-for-all style games, becomes -1 (`getTeam` in `parsers/iourt43.py`), as does a player whose team B3 has not
  received yet. So a table headed "-1" is B3 saying "team unknown", not a defect of the site. The three profiles now name
  the teams: -1 *Players*, 0 *Free for all*, 1 *Spectators* (no position badges, as before), 2 *Red team*, 3 *Blue team*;
  the names can be changed in `config/games/local/<game>.php`. I did not check what your B3 stores for each game type
  on your server, so which of your tables ends up as "Players" depends on that.
* **Tested** on Apache with a made-up player list (two with -1, one red, one blue, one spectator): the four tables are
  titled Players, Spectators, Red team and Blue team and only the spectators have no position badge. The table order
  follows the number (-1, 0, 1, 2, 3), so spectators come before the red team; not changed.

### Release 3.1.10

* **The player count did not match the players (reported: "the player count is not being read correctly").** The
  figure in the PLAYERS box was never counted: it was the `OnlinePlayers` value that the B3 status plugin writes into
  the status XML (or the `current_svars` table), while the names, the tables and the map come from the client list
  (`<Clients>` or `current_clients`). The two can differ: the plugin updates the two parts at different moments, an
  older plugin does not send the value at all (the box then showed "- / -" while players were listed, which I saw on
  my own test server), and the plugin's number may include or leave out clients the list treats differently. Now the
  count is the number of players in the list, so the box, the pop-up, the tables and the pins always agree; the
  plugin's own figure is kept as `OnlinePlayersReported` and is only used when the plugin sends no list. An empty list
  with no claim of players shows 0. The "full" (red) badge only compares numbers now (the maximum is `-` when the plugin
  does not send `sv_maxclients`, which cannot be worked out otherwise).
* **Tested** on Apache: the table source (6 listed, box showed "- / -" before, "6 / -" now) and a status XML that says
  `OnlinePlayers="2"` with four `<Client>` entries (box showed 2 before, "4 / 16" now). Not tested against a live B3
  status plugin: I do not know how your plugin version counts, so if the number is still wrong, send one status XML (the
  file behind the status address in Dashboard → Servers, with the `<Game ...>` line and the clients) and the number you
  expected.

### Release 3.1.9

* The example game folder in the documentation and in `bin/grant-web-access.sh` is now `/home/urt/GameServer/q3ut4`
  (singular, as on the live server). Text only; no code changed.

### Release 3.1.8

* **"Folder not found (or not readable for the web server user)" on Game pictures (reported with the folder
  `/home/urt/GameServer/q3ut4`).** A home folder is closed to other users, so the web server user could not reach the
  game files and the extraction could not start; the old message could not tell a wrong spelling from a closed folder.
  New `bin/grant-web-access.sh FOLDER [WEB_USER] [--chmod]` (run as root): finds the web server user, gives it the right
  to enter each parent folder and to read the game folder (POSIX ACL with `setfacl`: only that user, no list rights on
  the parents, nothing writable; folders created later inherit the read right), re-checks as that user, and warns when
  a systemd `ProtectHome` setting hides `/home`. `--chmod` is the fallback without `acl` and opens the folders for
  everybody. The page now says which of the two it is, with the folder where the way is closed and the exact command
  to run, or the last existing folder when the name is wrong (`GameImageService::accessProblem`). A site cannot do this
  itself: changing permissions on another user's home needs an administrator, which is why it is a script.
* **Tested** (Ubuntu, real users): `/home/urt` 750, `GameServer` 700, folder 750 reproduced the block for `www-data`;
  after the script `www-data` can open the folder and read the `.pk3`, but cannot list `/home/urt` or
  `GameServer`, cannot write, and an unrelated user is still blocked; the script runs again without change, the
  `--chmod` variant works, a wrong folder or running without root is refused; the page messages for a closed folder, a
  wrong name and a good folder; `images run --dry-run` as `www-data` then finds the map picture. Not tested: SELinux
  systems, php-fpm with `ProtectHome`, Windows (not needed there).

### Release 3.1.7

* **What the map shows.** Map & location data has a plain choice: *only the players who are on the server right now*
  (pins only; the map and the server pin stay visible when nobody is online) or *online players plus where recent
  players came from* (the 3.1.6 circles). It writes the global options `show_players_on_map` (set to Yes) and
  `show_recent_on_map`; a server with its own value in Server Options keeps it, so a per-server override can still differ
  from the page.
* **Click a player, see the pin.** In the Online Players tables every player with a known place gets a pin symbol next
  to the flag. Clicking it scrolls to the map, centres on the player's marker (zoom at least 6) and opens its pop-up.
  The symbol and the marker are tied by the player's position in the list the controller builds (`$playerPositions`,
  same order as the tables), so players of the same town or without a known place cannot be mixed up. Nothing is shown
  for players whose place is unknown, or when the live pins or the map are switched off.
* **Tested** on Apache and headless Chrome: both pin links centre their own marker and open the right name (checked
  after the animation, also a jump between two far-apart players), no script errors, the dashboard radio saves and the
  public page then draws the pins with no circles. Not tested: real tiles, touch devices, Windows, PHP 8.1.

### Release 3.1.6

* **The map without players online.** The map was already drawn when nobody was online, but then it held only the server
  pin (and nothing, if the server's status could not be read). New `PlayerLocationService`: the IP addresses B3 stored for
  the players seen in the last 7, 30, 90 or 365 days (or all; default 30) are located with the GeoIP database, grouped by
  town (about 11 km) and drawn as orange circles sized by the number of players, with the town and the count in the pop-up.
  No names or addresses leave the server. The result is cached for an hour, the query is capped at 50,000 addresses and
  400 places, private and reserved addresses and B3's "World" client are skipped. Switch: option `show_recent_on_map`
  (Options → Website Options, per server in Server Options; created by itself on existing installations, part of the
  installer SQL as row 37); period on the Map & location page. It is on by default, like the live pins, so check that
  you are comfortable showing approximate places of your players publicly; the option turns it off.
* **Choice of map style.** Leaflet has no styles of its own, so `MapStyles` lists tile servers: no key needed
  (OpenStreetMap dark and standard, OpenTopoMap, CyclOSM, Esri World Street Map and World Imagery); free key needed (CARTO
  Dark Matter and Positron, Stadia Maps Alidade Smooth and Smooth Dark); and your own `https://.../{z}/{x}/{y}.png`
  server with a credit line (HTML is stripped, https only). The Dashboard page lists them with a link to each provider's
  terms and a live Leaflet preview that follows the selection and the typed key. A style whose key or address is missing
  falls back to the dark OpenStreetMap map, as does an unknown name; the old names `osm` and `light` still work. The
  Esri services are listed under "no key" because they work from a web page without one, but Esri's terms apply and I
  did not check what they allow for a given site; the Stadia address pattern comes from my knowledge of their service and
  was not fetched. None of the tile servers could be reached from the test environment, so the look of the real tiles was
  not seen (the preview and the map only showed the right request addresses). OpenStreetMap's tile policy asks for a valid
  Referer and an attribution on the map (both present: no `Referrer-Policy` is sent, the credit line is always shown).
* **MaxMind switch.** The IP location block of the Dashboard page is now two plain switches: *download and update the
  database* and *use MaxMind GeoLite2 instead of DB-IP*; ticking MaxMind shows the account ID and license key boxes with
  the sign-up steps, and saving without both is refused. The license key is never shown again (the box says "saved").
* **Tested** on Apache and in headless Chrome: the public page draws the circles and pins and the credit line without
  script errors; every style saves and reaches the page; missing key falls back; bad style, bad key and bad custom
  address are refused; the custom credit line is escaped; the MaxMind switch with and without credentials, DB-IP, and
  downloads off; the Dashboard page in a browser (box shows and hides, preview loads the chosen tile server and the typed
  key). Not tested: real tile servers, Windows, PHP 8.1.

### Release 3.1.5

* **The map showed "API KEY REQUIRED" (reported with a screenshot).** The map itself (Leaflet) never needs a key, but
  the default background came from CARTO's raster tile servers, and CARTO now stamps that watermark on every tile that is
  requested without a CARTO API key (their basemap pages say a free key is needed outside their own platform; their
  terms allow a watermark without one). 3.1.1 to 3.1.4 all used those tiles, so every install was affected, not only one
  server. It was not visible in my earlier tests because the test environment has no internet, so no tile was ever
  loaded. Fix: the default is now the standard OpenStreetMap tiles, darkened in the browser (CSS filter on the tile
  layer only, so the pins keep their colours), which need no key. The CARTO styles remain available as `carto-dark` /
  `carto-light` and use a key when one is entered; without a key they fall back to the dark OpenStreetMap map. Not
  checked: how the real tiles look (no internet here), and OpenStreetMap's tile servers are for moderate traffic only
  (their usage policy); for a busy site use a provider with your own key (`style` `custom`).
* **Dashboard → Map & location data** (`LocationController`, `LocationSettings`; settings in `config/location.json`,
  mode 0600, kept by the upgrade scripts and left out of release packages): map background and optional CARTO key; the IP
  location provider, the MaxMind account ID and license key with the short sign-up steps; the status of the database
  (provider, build date, size, last attempt and its error); *Save and download now* and *Download again now*. The download
  runs as a separate process (`GeoIpUpdater::startBackground`), because it is 100 MB and must not run inside a web
  request, and the page refreshes by itself while it runs; where a server does not allow starting a process, it runs inside
  the request instead. `bin/cake geoip setup` does the same on the command line.
* **No keys to hunt for during install and upgrade.** A key cannot be created by a program (MaxMind and CARTO want a
  person to sign up), so the default needs none: the web installer starts the DB-IP download when it finishes, and
  `bin/upgrade.sh` / `bin/upgrade.ps1` run `geoip update` at the end (as the owner of `tmp/` when run as root; `--no-geoip`
  skips it). A key is only for people who prefer MaxMind or CARTO, and the page explains how to get one.
  The upgrade to 3.1.5 itself is run by the older script, which has no such step, so there is a safety net:
  `GeoIpUpdater::startIfMissing()` starts the same background download from the first web request that needs the
  database when none exists (not when downloads are off or your own file is configured; at most once in six hours).
  Checked on Apache: the first page view started it, later views did not repeat it. A real run of `bin/upgrade.sh` from
  the new release (as root, `tmp/` owned by the web server user) downloaded the file as that user and kept
  `config/location.json`.
* **Tested** (real Apache 2.4, sub-folder, PHP 8.3 mod_php): the map page without and with a CARTO key and after removing
  it; invalid input refused; the page as super admin; a background download started from the page against a local https
  test server (it also works from mod_php, where `PHP_BINARY` is the Apache program, not `php`); MaxMind with missing
  fields, a non-numeric ID, a wrong key (HTTP 401 reported) and the right key; `geoip setup` with options and interactively;
  the settings file is not readable by others. Not tested: the installer's final step on a fresh install (the same
  function is used), `upgrade.ps1`, Windows, and real downloads from DB-IP, MaxMind and CARTO.

### Release 3.1.4

* **The map did not load on a real Apache server (found in the live error log).** The log held 34 lines
  `AH01630: client denied by server configuration: .../xlrstatsv3/vendor/leaflet`. I had put the self-hosted Leaflet
  files in `webroot/vendor/leaflet/`, so the page asked for `/vendor/leaflet/leaflet.js`. Apache checks the deny-all
  `.htaccess` of the real top-level folder `vendor/` (and `config`, `src`, `tmp`, `logs`, `plugins`, `bin`, `templates`,
  `tests`, `resources`, `lib`) **before** the root `.htaccess` rewrites the address to `webroot/`, so every file under
  such a first path segment answers 403 and the map stayed empty. The built-in PHP server of my earlier tests has no such
  rule, which is why 3.1.1 to 3.1.3 passed my checks and failed on your server. Fix: the files now live in
  `webroot/leaflet/` and the template points there. Nothing else in `webroot/` shares a name with an application folder.
* **Guards so it cannot return.** `bin/make-release.sh` refuses to build when a `webroot/` entry has the same name as a
  top-level application folder, and `tests/smoke.sh` now requests `/leaflet/leaflet.js`, `/leaflet/leaflet.css` and a
  marker image (they must answer 200).
* **Tested on a real Apache 2.4 this time** (sub-folder install, same layout as yours): the old path reproduced the
  403 with the same log line, the new path answers 200, the three server pages reference `/leaflet/...`, the log held no
  denial, and the smoke test passed 65 of 65 requests through Apache. Still not seen: the real map tiles (no internet in
  the test environment) and the map inside a browser on your server.
* Quick fix without upgrading: on the server, `mv webroot/vendor/leaflet webroot/leaflet` and change the three
  `/vendor/leaflet/` paths in `templates/ServerPlayers/index.php` to `/leaflet/`; or just install 3.1.4.

### Release 3.1.3

* **Map switches in the dashboard.** *Show the map* and *Show a pin on the map for every player that is online* are two
  Yes/No options (Dashboard → Options → Website Options; Server Options overrides them per server unless locked), so
  nobody has to edit a file. Both default to Yes, as before. The rows are created automatically the first time an
  existing installation runs the new release (`OptionsTable::DEFAULTS`; no SQL, a read-only database user just gets
  the defaults) and are part of the installer's SQL for new installations. `Xlr.map.enabled` / `players` in the config
  were removed; only the look (`style`, `tileUrl`, `zoom`) stays there. Checked: the rows appear on their own,
  both switches in the global options and a per-server override change the public page, and the dashboard's own
  inline-edit requests (with the CSRF token of the page) save the values. The pins show the place found from the IP
  address of each online player (approximate); turn them off if you do not want that on a public page.

### Release 3.1.2

* **Current IP location data.** The shipped GeoIP files are in a legacy format that nobody updates, so many players were
  placed in the wrong country or city. New: `MmdbReader` (a small pure-PHP reader for MaxMind DB `.mmdb` files, read
  in blocks, no extension or Composer package), `GeoIpUpdater` (downloads DB-IP City Lite by default, or MaxMind
  GeoLite2 with an account ID and license key), `bin/cake geoip [status|update|lookup]`, and a step in `bin/cake cron`.
  The download goes to a temporary file, is unpacked, must open as a city database and find well known addresses,
  and only then replaces the old file; any failure keeps the old data. A lock prevents two runs at once, the provider is
  asked at most every 12 hours, and a file is downloaded about once a month (GeoLite2: once a week). `GeoIpService`
  uses the new file when it exists and falls back to the old files when it does not exist or cannot be read. The
  credit the two licences ask for is shown in the footer (`templates/element/geoip_credit.php`). Country codes without
  a flag image show the neutral flag.
* **Checked:** the reader against 66 lookups in test files made by an independent writer and answered by MaxMind's own
  Python reader (IPv4 and IPv6 trees; 24, 28 and 32 bit records; `tests/geoip-selftest.php` repeats 50 of them).
  The updater against a local https server: month fallback (current month not out yet), MaxMind login with a right and
  a wrong key (HTTP 401 is reported), a file that is not an archive, a file that is too small, a corrupt installed
  file (falls back to the old data, with a log line), the cron step, the footer credit and the map pins. Not
  checked: a download from the real DB-IP and MaxMind servers (no internet in the test environment; the DB-IP file name
  pattern `dbip-city-lite-YYYY-MM.mmdb.gz` is taken from the example on their download page, and the MaxMind address from
  their documented permalink form), Windows.

### Release 3.1.1

* **Server map:** the Google Maps map (which needs an API key and a billing account, otherwise it shows the
  "For development purposes only" watermark) was replaced by **Leaflet 1.9.4** with OpenStreetMap data, shipped in
  `webroot/vendor/leaflet/` (3.1.1 to 3.1.3; that folder was blocked by Apache, moved to `webroot/leaflet/` in 3.1.4, see above). No key, nothing to pay, nothing to expire. The Google script and two jQuery plugins were
  removed from all three layouts, so no page loads anything from Google Maps any more (fonts still come from Google
  Fonts). The map shows the server pin and, optionally, a pin per online player (GeoIP; unknown locations are not
  drawn). Settings are in `Xlr.map` (style, zoom). Tiles came from CARTO / OpenStreetMap servers (CARTO needs a key since 2026, see 3.1.5), so check
  their usage terms if the site gets heavy traffic or is commercial (`style => 'custom'` accepts any tile server).
  Names shown in pop-ups are escaped.
* **"World" player:** B3's built-in client for environment kills (guid and pbid `WORLD`) is excluded from the leagues and
  from the player search (`Xlr.hideWorld`, on by default). The fix was verified with a fake World client with the
  top skill of the test server: visible with the option off, hidden with it on. Not changed: the player is still
  in the B3 database and in raw counters such as the "total competing players" number.

### Final review pass (release 3.1.0)

* **CakePHP 5.3 / 5.4 compatibility.** `NumberHelper::format()` now accepts `null` like its parent class does in 5.3 and
  later; before, every page that formatted an empty number was a fatal error on 5.3+. `composer.json` allows `^5.2`, so
  `composer update` can move to the newest 5.x on PHP 8.2+, while PHP 8.1 stays on 5.2.
* **PHP compatibility scanner** `bin/check-php-compat.php`: looks for functions, classes and syntax newer than PHP 8.1,
  implicit nullable parameters (deprecated in 8.4) and removed casts (8.5). Result: 249 PHP files, nothing found.
* **Smoke test** `tests/smoke.sh` requests the public pages and JSON endpoints of a running site and fails on any HTTP
  error (62 requests, passes on CakePHP 5.2.16 and 5.4.4, PHP 8.3).
* **Cleaned up:** a leftover CakePHP 2 template (`Maintenance/clearcache.php`), the hard-coded `secure` flag of the CSRF
  cookie (now `Xlr.secureCookies` in `config/app_local.php`, so HTTPS sites need no edit of `src/Application.php`),
  the B3 connection settings (one `ServerContext::b3ConnectionConfig()`), map names for maps without a profile entry
  (`ut4_dressing_room` shows as *Dressing Room*).
* **Pictures from the game files:** `GameImageService` (with `bin/cake images`, the Dashboard page *Game pictures* and a
  step in `bin/cake cron`) reads levelshots and weapon icons out of the `.pk3` files, decodes TGA itself, and can fetch
  maps from a FastDL server. Pictures made by hand are never replaced. Checked with `tests/images-selftest.php` (27
  checks on made-up archives) and by posting the dashboard forms; the TGA decoder was compared with Pillow on 6 variants.
* **Windows:** `bin/cake.bat`, `bin/xlr-cron.bat`, `bin/upgrade.ps1`, `webroot/web.config`, and a step-by-step guide in
  `INSTALL.md`. The code that touches the file system uses `DIRECTORY_SEPARATOR` and `scandir()` instead of Unix-only calls.
* **Updates:** `bin/upgrade.sh` / `bin/upgrade.ps1` with a backup, `VERSION`, `bin/make-release.sh`, `UPDATING.md`, and
  `config/games/local/<game>.php` for your own names (kept by upgrades). The Linux script was run against a made-up
  installation (configuration, pictures, custom names, logs and sessions all survived; removed files were removed).

## 2. Still open (known limitations)

1. **Database passwords of the B3 databases are stored in plain text** in the `servers` table. The application needs
   them to connect, so they cannot be hashed. Give the B3 database user as few rights as possible
   (`SELECT` is enough for reading statistics) and protect the web front database.
2. **The e-mail verification token is stored as it is sent** (expiring after one day). Since 3.1.18 the password
   reset token is stored as a hash; the verification token only confirms an e-mail address and was left as it is.
3. **Old front-end libraries** are kept on purpose to preserve the look and feel: jQuery 1.8.2, Bootstrap 2,
   DataTables 1.9, x-editable. They are old and unmaintained, and jQuery 1.8 has known XSS issues in rarely used APIs.
   Replacing them means redoing the layout.
4. **Third-party scripts** (AddToAny share buttons on the player page, map tiles from OpenStreetMap, and optionally Google Analytics and
   Disqus) are loaded from external servers. That has privacy consequences (cookie notice, GDPR); the cookie notice
   from the original is still there.
5. **IP location is approximate.** Since 3.1.2 the site downloads a current database (DB-IP or GeoLite2, see
   `INSTALL.md` 5A), but players behind VPNs, mobile networks or hosting companies still show the provider's place.
   Until the first download (cron or `bin/cake geoip update`) the very old files in `webroot/` are used.
6. **E-mail needs a transport** to be configured, otherwise registration cannot send its verification message
   (seen on a live server: `/usr/sbin/sendmail: not found`; the fix and the SQL to activate an account by hand are in
   `INSTALL.md` section 6). Since 3.1.15 `bin/cake mail test <address>` checks the settings and explains failures.
7. **No unit test suite** is included, only the smoke test and the picture, TGA and GeoIP self tests described above.
8. **`!xlrinit` (B3 XLRstats plugin) wipes a server's statistics** and cannot be undone from this site, which only reads
   the tables. Use the hourly backup script `bin/xlr-db-backup.sh` (it also restores) and restrict the command; see `INSTALL.md` section 9.
9. **Remote game pictures in the older profiles.** Only the new Urban Terror 4.3 profile uses local pictures. The other
   game profiles (including Urban Terror 4.1 and 4.2) still load weapon and map pictures from
   `www.xlrstats.com`, which browsers block on an https site and which may no longer exist. The image helper already
   supports local folders, so such a profile can be switched by copying its pictures to `webroot/img/games/<game>/` and
   changing its `image_path`.
10. **Urban Terror's own artwork is not included** (Frozen Sand's licence). The 4.3 profile ships with generated
   placeholder pictures; the site extracts the real ones from your own game files (Dashboard → Game pictures,
   `bin/cake images`, see `WEAPON_IMAGES.md`). It reads `levelshots/<map>.jpg|tga` from the `.pk3` files, as in other Quake 3
   based games, and finds weapon icons by key words in their path; **this was tested on made-up archives only**, so the
   weapon icons may need a correction with `images set weapons <id> <picture>` after the first run. The older Python
   tools remain for the 3D weapon renders.
11. **CakePHP 5.2 is the shipped line** because it is the newest one that runs on PHP 8.1. According to the CakePHP
   project it still gets security fixes until 5.5 is released, but it is no longer the actively maintained line (5.4).
   On PHP 8.2+ move to the newest 5.x with `composer update` (see `UPDATING.md`).
12. **PHP 8.1 and Windows were not run.** Only PHP 8.3 was available on the test machine; for 8.1 (and 8.4/8.5) only
   the code scan exists. The Windows scripts and the Windows installation guide were written without a Windows machine.

## 3. How it was checked

All checks ran on PHP 8.3.6 with MariaDB, against three test game servers (Call of Duty 4, Urban Terror 4.2 and Urban Terror 4.3) with
generated B3 data.

* Every PHP file and template passes `php -l`. The code was searched for syntax and functions newer than PHP 8.1;
  none was found, and the Composer platform check of `vendor/` requires 8.1 as the minimum.
* **Public pages and JSON endpoints** of both servers were requested (home, leagues, player page and its tabs,
  maps, weapons, penalties, aliases, opponents and comparison, weekly and monthly history, server info and players,
  news feed, help, terms, about, config) and checked for HTTP errors and PHP errors in the output and in the log.
* **Urban Terror 4.3.4:** a third test server on the new `iourt43` profile (weapon ids 42 to 46, 4.3 maps and one custom
  map) was requested: weapons, maps, player weapons, player maps, the detail windows and achievements all returned 200,
  every image address resolved to a local file (no remote address left), a custom map fell back to `default.png`, and the
  log showed no new errors. The icon extractor `bin/urt43-icons.py` and the 3D renderer `bin/urt43-render.py` were tested on made-up `.pk3` files only; the real icon paths
  inside Urban Terror's own `.pk3` files could not be checked here, which is why they search by name and have `--list`
  and `--set`. The renderer was checked on a made-up MD3 model (shader, skin and direct texture lookup, flip options).
* **Unusual data:** the statistics pages were requested again with numeric weapon ids (as Urban Terror stores them),
  with totals that are zero for a whole column, with a player who has no activity at all, and with the MySQL 8 default
  `sql_mode` (`ONLY_FULL_GROUP_BY`).
* **Accounts:** register, log in, wrong password, unverified account, log out, change password, reset password
  (request, link, new password), edit profile, old SHA1 password upgrade.
* **Dashboard** as super admin: servers, server groups, users, options, server options, maintenance, add and edit pages,
  the JSON lists, inline option editing (accepted with a token, refused without one, refused for other columns).
* **Security spot checks:** POST without a token is refused; a search for an SQL injection string returns normally;
  a user cannot delete another user's soldier.
* **Installer:** the installer steps were run in a fresh copy against an empty database, then the new site was opened,
  logged in to, and the dashboard and player pages were requested. `bin/cake cron` was run.

* **Updating:** `bin/upgrade.sh` was run against a made-up installation of an older version (see above); `bin/make-release.sh` builds the package.

Not covered: live game server status files and the news feed (no internet access in the test environment), real
e-mail delivery, the real map tiles (no internet here, so the map background was grey in the test) and Google Analytics, PHP 8.1 itself (only 8.3 was available), Windows, games other than the three above,
and a pixel-by-pixel comparison of the layouts with the original in several browsers. The CSS, images, fonts, flags
and the template markup were carried over unchanged, but it is worth looking at your own theme once after installing.
