# Installing XLRstats web v3 (CakePHP 5) on Linux and Windows

This guide installs the site from the release package. To put a **new release** over an installed site, see
**UPDATING.md**. Coming from the old CakePHP 2 version? See **UPGRADING.md**.

## 1. Before you start

**What you need**

* **PHP 8.1 or newer**, with the extensions `intl`, `mbstring`, `pdo_mysql`, `json`, `simplexml` and `dom`
  (the installer tests this). **PHP 8.3 is recommended**: it is what the package was tested on. PHP 8.1 works, but the
  PHP project no longer fixes security problems in it (end of life 31 Dec 2025); PHP 8.2 follows at the end of 2026.
  PHP 8.4 and 8.5 are supported by CakePHP 5.2; this package was run on 8.3 only (a code scan found nothing that
  8.4 or 8.5 would reject).
* For the automatic picture extraction (optional): the PHP extensions `gd` and `zip`, and `curl` for FastDL.
* For the automatic update of the IP location data (flags, countries, map): the PHP extension `zlib` (on by default) and
  `curl` (needed for MaxMind, recommended for DB-IP). Without them the old data files that ship with the site are used.
* A web server that can send requests to `webroot/index.php`: Apache 2.4 with `mod_rewrite` (the package has its
  `.htaccess` files), nginx, or IIS (`webroot/web.config`).
* An empty MySQL/MariaDB database plus a user with full rights on it. This holds the web front's own data (users,
  servers, options).
* The database of your B3 XLRstats plugin: host, name, user and password. You enter these when you add a game server
  (for every server you add, the web front reads this database; it never writes to it).

**CakePHP version.** The package contains CakePHP **5.2.18** in `vendor/`, so no Composer run is needed. CakePHP 5.2
runs on PHP 8.1 and newer. The newer lines (5.3, 5.4) need PHP 8.2 or newer; on such a PHP you may run `composer update`
to move to the newest 5.x (see UPDATING.md, "Newer CakePHP"). Leave `vendor/` as it is if you use PHP 8.1.

## 2. Put the files on the server

### 2A. Linux (Ubuntu / Debian)

The commands are for Ubuntu 24.04 (its PHP is 8.3) and work the same on Debian and on Ubuntu 22.04. On a fresh machine:

1. **Install the software.**

   ```
   sudo apt update
   sudo apt install apache2 mariadb-server unzip rsync \
        php php-cli libapache2-mod-php php-intl php-mbstring php-mysql php-xml php-gd php-zip php-curl
   sudo a2enmod rewrite
   php -v
   ```

   `php -v` must show 8.1 or newer. Ubuntu 22.04 offers only PHP 8.1; for 8.3 add the widely used third-party
   repository first (`sudo add-apt-repository ppa:ondrej/php`, `sudo apt update`) and install `php8.3 php8.3-cli
   libapache2-mod-php8.3 php8.3-intl ...` (the same list with the `php8.3-` prefix). Then `sudo a2dismod php8.1; sudo
   a2enmod php8.3` and `sudo systemctl restart apache2`.
2. **Create the database** (change the password):

   ```
   sudo mysql
   ```

   ```sql
   CREATE DATABASE xlrstats CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'xlrstats'@'localhost' IDENTIFIED BY 'CHANGE_ME';
   GRANT ALL PRIVILEGES ON xlrstats.* TO 'xlrstats'@'localhost';
   FLUSH PRIVILEGES;
   EXIT;
   ```

   The B3 database stays as it is. The web front only reads it, so a separate user that has only `SELECT` on it is
   enough: create it like the user above (`CREATE USER 'xlrstats_b3'@'localhost' IDENTIFIED BY '...';`) and run
   `GRANT SELECT ON your_b3_database.* TO 'xlrstats_b3'@'localhost';`. Use that user when you add the game server.
3. **Unpack the package** (here into `/var/www/xlrstats`; use your own paths):

   ```
   cd /var/www
   sudo unzip ~/xlrstats-3.1.19.zip
   sudo mv xlrstats-3.1.19 xlrstats
   sudo chown -R www-data:www-data /var/www/xlrstats
   ```

   The web server user (`www-data` on Ubuntu/Debian) must be able to write `config/`, `tmp/` (with `tmp/cache` and
   `tmp/sessions`) and `logs/`; the `chown` above does that.
4. **Apache: a site for it** (recommended: the document root is the `webroot` folder, so that nothing but `webroot` can
   be reached from the web). Create `/etc/apache2/sites-available/xlrstats.conf`:

   ```apache
   <VirtualHost *:80>
       ServerName stats.example.com
       DocumentRoot /var/www/xlrstats/webroot
       <Directory /var/www/xlrstats/webroot>
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```

   ```
   sudo a2ensite xlrstats
   sudo systemctl reload apache2
   ```

   **Or in a sub folder of an existing site** (for example `https://example.com/xlrstats`): unpack into
   `/var/www/html/xlrstats` and allow `.htaccess` files there. The default Apache setup ignores them; in
   `/etc/apache2/apache2.conf` change the block `<Directory /var/www/>` to `AllowOverride All`, then
   `sudo systemctl restart apache2`. The `.htaccess` in the package folder forwards every request to `webroot/`.
5. **HTTPS** (recommended): `sudo apt install certbot python3-certbot-apache && sudo certbot --apache`. When the whole
   site runs on HTTPS add `'Xlr' => ['secureCookies' => true]` to `config/app_local.php` (section 7).
6. Continue with **section 3 (the installer)**, then **section 5 (cron job)**.

### 2B. Windows (XAMPP: Apache + MariaDB + PHP in one installer)

This is the easiest way on Windows 10 / 11 / Server. The steps use XAMPP in `C:\xampp`.

1. **Install XAMPP.** Download it from <https://www.apachefriends.org/download.html> and choose a version with **PHP 8.3**
   (at the time of writing that page offers XAMPP with PHP 8.3, 8.4 and 8.5; take 8.3). Install it into `C:\xampp`
   (not into *Program Files*), keep Apache, MySQL, PHP and phpMyAdmin ticked.
2. **Start the services:** open the *XAMPP Control Panel* and click *Start* for **Apache** and **MySQL**. If Apache
   does not start, another program uses port 80 (IIS, Skype, ...): stop it or change the port in the control panel
   (*Config* → *Service and Port Settings*).
3. **Switch on the PHP extensions.** Open `C:\xampp\php\php.ini` in Notepad (run Notepad as administrator). Make sure
   these lines exist **without a semicolon in front**; remove the `;` where there is one:

   ```
   extension=intl
   extension=mbstring
   extension=pdo_mysql
   extension=gd
   extension=zip
   extension=curl
   ```

   Save, then in the control panel *Stop* and *Start* Apache. Check from a Command Prompt:

   ```
   C:\xampp\php\php.exe -v
   C:\xampp\php\php.exe -m | findstr /i "intl mbstring pdo_mysql gd zip curl SimpleXML dom"
   ```

   Each name must be listed (and the version must be 8.1 or newer).
4. **Create the database.** Open <http://localhost/phpmyadmin> → *New* → name `xlrstats`, collation
   `utf8mb4_unicode_ci` → *Create*. Then *User accounts* → *Add user account*: user name `xlrstats`, host `localhost`,
   a password, and tick *Grant all privileges on database "xlrstats"* → *Go*.
5. **Copy the files.** Unzip `xlrstats-3.1.19.zip` (right click → *Extract All*) and copy the **contents** of the
   folder `xlrstats-3.1.19` into `C:\xampp\htdocs\xlrstats` so that `C:\xampp\htdocs\xlrstats\bin\cake.php` exists. Open
   <http://localhost/xlrstats/> in the browser: the installer opens.
   * *The page has no styling, or other addresses give "404 Not found":* Apache does not apply the `.htaccess` files.
     In `C:\xampp\apache\conf\httpd.conf` the line `LoadModule rewrite_module modules/mod_rewrite.so` must not
     start with `#`, and the block `<Directory "C:/xampp/htdocs">` must say `AllowOverride All`. Restart Apache.
   * *The server test complains that `config`, `tmp` or `logs` is not writable:* right click the folder →
     *Properties* → *Security* → give the user that runs Apache (when you started it from the control panel: your own
     account) *Modify* rights, or run the control panel as administrator.
6. Continue with **section 3 (the installer)**, then **section 5 (scheduled task)**. In the installer use `localhost`
   as the database host, `xlrstats` as the user and the password from step 4.

Other Windows set-ups work too: another Apache/PHP bundle (WampServer, Laragon), or **IIS** (install the *URL Rewrite*
module and PHP, point the site at the `webroot` folder; `webroot\web.config` is included; this was not tested).
Whatever you use, the rule is the same: PHP 8.1+ with the extensions above, the site's document root is the `webroot`
folder (or the `.htaccess` in the package folder forwards to it).

## 3. Run the installer

Open the site in a browser. Until installation has finished, every address leads to the installer:

1. Server test: PHP version, extensions and folder permissions.
2. Database: host, port, database name, user, password, and optionally the sender address for e-mails. The tables are
   created and `config/app_local.php` is written with the connection data and a new, random `Security.salt`.
   Use `localhost` as the host if your database user may only connect through the local socket.
3. Super admin: the first account (it can log in with its e-mail address).
4. First game server: game, name and the database details of its B3 XLRstats plugin.
5. Finish: writes `config/install.lock`, after which the installer can no longer be opened.

Log in at `/login` and open `/dashboard` to add servers, server groups and users, and to change the options.
Check that everything works: `php tests/images-selftest.php` (picture extraction) and, with the site running,
`bash tests/smoke.sh http://localhost` (Linux, requests the main pages).

### Installer problems

* *Error 500 right after uploading, and the log says "Your Composer dependencies require the following PHP extensions:
  intl"*: install the extension (`sudo apt install php-intl`, then restart Apache or PHP-FPM).
* *The installer page opens but has no styling, and every other address (for example `/install/server_test`) gives a
  404 from Apache*: the rewrite rules are not active. On Ubuntu/Debian run `sudo a2enmod rewrite`, and allow the
  `.htaccess` files in the virtual host (the default site ignores them):
  ```
  <Directory /var/www/html>
      AllowOverride All
  </Directory>
  ```
  Then `sudo systemctl restart apache2`. This also applies when you install in a sub folder such as `/xlrstats`.
* *"file_put_contents(.../logs/error.log): Permission denied"*: the web server user cannot write to the application
  folders. On Ubuntu: `sudo chown -R www-data:www-data config tmp logs` (run it inside the application folder).

* *"Could not connect to the database"*: check the host (`localhost` versus `127.0.0.1` matters on some systems).
* *"A previous installation already exists in this database"*: empty the database, or choose another one.
* The installer is interrupted before the account is created: open `/install` again, it resumes in the same database.
* To run the installer again: delete `config/install.lock` and `config/app_local.php` and empty the database.

### Page shows "An error occurred" (HTTP 500) for one statistics page
The web server log only says `500`; the reason is written to `logs/error.log` inside the application folder
(it has to be writable by the web server user, see above). Open the failing page once and read the end of that file:
`sudo tail -n 40 logs/error.log`. A message such as `Base table or view not found: ... xlr_weaponstats` means the
BigBrotherBot database of that server does not contain that XLRstats table (check the server's database name in the
dashboard, and in *Server options* the `table_*` names). `Unknown column` means the table comes from an older XLRstats
plugin version and needs the missing column added.

## 4. Web server configuration

### Apache 2.4

`mod_rewrite` must be enabled and the virtual host must allow overrides (`AllowOverride All`) for the document root.
`webroot/.htaccess` is included. Section 2A / 2B show the exact lines.

### nginx

```nginx
server {
    listen 80;
    server_name stats.example.com;
    root /var/www/xlrstats/webroot;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$args;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.1-fpm.sock;   # adjust to your PHP-FPM socket
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
    }

    # Never serve dot files
    location ~ /\.(?!well-known) { deny all; }
}
```

### IIS

`webroot/web.config` rewrites every request that is not a file to `index.php` (the *URL Rewrite* module is needed).
Not tested by the author.

## 5. Cron job / scheduled task (recommended)

It removes registrations that were never verified, empties the cached league awards and, when you ticked *automatic*
in Dashboard → Game pictures, adds new map and weapon pictures, and keeps the IP location data current (section 5A).
Run it every 30 minutes.

**Linux.** Run it as the web server user, so that the files it writes (pictures, cache) belong to the right owner:

```
sudo crontab -u www-data -e
```

```
*/30 * * * * cd /var/www/xlrstats && /usr/bin/php bin/cake.php cron >> logs/cron.log 2>&1
```

For the pictures the web server user must be able to **read the game files**. If they live in a home folder such as
`/home/urt/GameServer/q3ut4` (a home folder is closed to other users), Dashboard → Game pictures says *"Folder not found
(or not readable for the web server user)"* or *"The web server user ... is not allowed to open ..."*. Fix it once with
the script that comes with the site, as an administrator:

```
sudo bash /var/www/xlrstats/bin/grant-web-access.sh /home/urt/GameServer/q3ut4
```

It finds the web server user by itself (or give it as a second word, e.g. `www-data`), lets that user, and only that
user, *enter* each folder on the way (it cannot list them) and *read* the game folder, checks the result as that user,
and can be run again at any time; nothing becomes writable and other users are not affected. It needs the `acl`
package (`sudo apt install acl`); `--chmod` at the end uses plain permissions instead (then everybody on the machine
can read that folder). If it prints a note about `ProtectHome`, the web server's systemd unit hides `/home`: follow the
note, or copy the `.pk3` files to a folder outside `/home`. The other ways: only use the FastDL address (no access to
the game folder is needed), or run the picture extraction as the game's own user from cron
(`sudo -u urt php bin/cake.php images run --dir /home/urt/GameServer/q3ut4`; the pictures are written under `webroot/`,
which that user then needs write access to, so the script is the simpler way).

**Windows.** Task Scheduler runs `bin\xlr-cron.bat` (give it the path of `php.exe` as its argument). In an
administrator Command Prompt (adjust the two paths):

```
schtasks /Create /TN "XLRstats cron" /SC MINUTE /MO 30 /RU SYSTEM /TR "C:\xampp\htdocs\xlrstats\bin\xlr-cron.bat C:\xampp\php\php.exe"
```

`/RU SYSTEM` makes it run without anybody being logged in. (A path with spaces needs its own quotes inside the `/TR`
text: `\"C:\path with spaces\xlr-cron.bat\" \"C:\path\php.exe\"`.) Run it once by hand to test:
`schtasks /Run /TN "XLRstats cron"`, and look at `logs\cron.log`. The same job can be created in the Task Scheduler
window: *Create Basic Task* → repeat every 30 minutes → action *Start a program* → the `.bat` file with the `php.exe`
path as argument.

### 5A. Correct player locations (flags, countries and the map)

**You do not have to do anything, and you never need a key.** The finished installer, `bin/upgrade.sh` and
`bin/upgrade.ps1` start the download of a current location database by themselves (the default source is
**DB-IP "IP to City Lite"**: free, no account, no key, a new file every month; about 100 MB, usually a minute or two),
and the cron job of section 5 keeps it up to date. The files that ship in `webroot/` (`GeoIP.dat`,
`GeoLiteCity.dat`) are very old and are only used until the download has finished.

Everything can be changed in the browser: **Dashboard → Map & location data** shows what is installed and when it was
downloaded, whether the last attempt worked (and why not, if it did not), and has the buttons *Save and download now* /
*Download again now*. The command line does the same: `bin/cake geoip` (status), `bin/cake geoip update`,
`bin/cake geoip lookup 8.8.8.8` (Windows: `bin\cake.bat ...`).

* The new file is checked before it replaces the old one; if a download fails or is broken, the site keeps what it had.
* A line **"IP Geolocation by DB-IP"** is shown in the page footer while this data is in use. The DB-IP licence
  (Creative Commons BY 4.0) requires that credit, so do not remove it.
* The web server user must be able to write to `tmp/` and to the `config/` folder (the Dashboard page saves its
  settings in `config/location.json`, which upgrades keep).
* IP data is approximate: players behind a VPN, a mobile network or a hosting company often show the place of that
  provider, whatever database you use.

**MaxMind GeoLite2 instead (optional, needs a free account and a license key).** A key cannot be created by a
program: MaxMind wants a person to sign up and accept their licence. It takes two minutes:

1. Sign up at <https://www.maxmind.com/en/geolite2/signup> and confirm your e-mail address.
2. Log in, open **Manage license keys**, press **Generate new license key** (answer *No* to the question about
   *geoipupdate*) and copy the key. It is shown only once. Your **account ID** is the number at the top of the portal.
3. Enter both in **Dashboard → Map & location data** and press *Save and download now*, or run
   `bin/cake geoip setup` and answer the two questions (`--account-id` and `--license-key` skip them).

A wrong key is reported as "HTTP 401 (check accountId and licenseKey)". GeoLite2 is refreshed twice a week; the site
downloads it at most once a week. Its licence also asks for the credit line, which the site shows.

Advanced settings in `config/app_local.php` under `Xlr.geoip` (what you save in the Dashboard wins over them):
`provider` (`dbip`, `maxmind` or `off`), `auto` (`false` = cron never downloads), `accountId` / `licenseKey`,
`file` (path of your own `.mmdb` file instead of the downloaded one), `dbipUrl` / `maxmindUrl` (your own https mirror).

### 5B. The map: background, players and keys

Everything is in **Dashboard → Map & location data** (and the on/off switches in **Options → Website Options**, per
server in Server Options). No file has to be edited.

* **Background.** Leaflet, the map library, has no looks of its own; the background comes from a *tile server*. The page
  lists ready-made choices with a live preview: *Dark* (the default) and *Standard* from OpenStreetMap, *Topographic*
  (OpenTopoMap), *Bright streets* (CyclOSM), *Streets* and *Satellite* (Esri) need no key. *Dark Matter* / *Positron*
  (CARTO) and *Alidade Smooth* (Stadia Maps) need a free key, which you paste on the same page; *My own tile server*
  takes any `https://.../{z}/{x}/{y}.png` address and a credit line. Every provider has usage terms (linked in the list)
  and the credit line is always shown on the map. A style whose key or address is missing shows the dark OpenStreetMap map.
* **Why not CARTO by default.** Releases 3.1.1 to 3.1.4 used CARTO tiles; CARTO now wants a free API key and draws an
  **"API KEY REQUIRED"** watermark over the map without one. Since 3.1.5 the default needs no key.
* **What the map shows.** On the Map & location page, *What the map shows* has two choices: **only the players who
  are on the server right now** (a pin for each; the map and the server pin stay visible when nobody is online), or
  **online players plus where recent players came from** (the orange circles below). On the Online Players page every
  online player whose place is known has a small pin symbol next to the flag: click it and the map scrolls into view,
  centres on that player and opens the pin's pop-up. Players whose place cannot be found have no symbol.
* **The map is not empty when nobody is online** (second choice). Besides the server pin and the pins of the players who are online,
  the map shows orange circles for **where the players of the last 7, 30, 90 or 365 days (or all) came from**, found
  from the IP addresses B3 stored, grouped by town, with the number of players. Only places and numbers are shown,
  never names or addresses. Switch the circles off with the first choice above (or *Options → Website Options → "Also show where the players of
  the last days came from"*); choose the period on the Map & location page. The server pin needs the game server's status
  to be reachable; the circles do not.
* OpenStreetMap, OpenTopoMap and CyclOSM run on donations and are meant for moderate traffic: for a very busy site use a
  provider with your own account (a key style or *My own tile server*).

### 5C. Your own logo (branding)

Nobody has to edit a file or replace `logo.png`: open **Dashboard → Options → Website Options** and scroll to **Branding**.

* **Main logo**: shown on the public pages, the installer and the login pages (up to 308 × 62 pixels on screen; upload one
  that is four times as large, about 1232 × 248, so it stays sharp on high resolution screens).
* **Dashboard logo**: the small logo in the bar at the top of the Dashboard (fills its 193 × 40 pixel box in the bar, with no frame; upload about 772 × 160 for sharp screens; give it a background of its own or use light colours, because the bar is dark).
* Choose a PNG, JPG, GIF or WebP picture of at most 2 MB (a PNG with a transparent background looks best; SVG is not accepted),
  press **Upload**. The picture is checked, scaled down when it is very large and saved as a PNG in `webroot/img/branding/`.
  **Use the standard logo** removes yours and brings the XLRstats logo back.
* Upgrades keep `webroot/img/branding/` (`bin/upgrade.sh`, `bin\upgrade.ps1`); with a manual update leave that folder alone.
* If the page says the folder is not writable: `sudo chown -R www-data:www-data webroot/img` (inside the application folder).

## 6. E-mail

Registration and password reset send e-mail. Configure a transport in `config/app_local.php`, for example:

```php
'EmailTransport' => [
    'default' => [
        'className' => 'Smtp',
        'host' => 'smtp.example.com',
        'port' => 587,
        'tls' => true,
        'username' => 'user',
        'password' => 'secret',
    ],
],
'Email' => [
    'default' => ['from' => ['noreply@example.com' => 'XLRstats']],
],
```

Without a working transport, the site still works: registrations and reset requests are stored, the failed send is
logged (`logs/error.log`) and the visitor is told (one message) that the e-mail could not be sent.

### Check that it works: `bin/cake mail`

```bash
sudo -u www-data bin/cake mail                       # shows the settings in use (never the password) and warns about common mistakes
sudo -u www-data bin/cake mail test you@example.com  # sends a test e-mail and explains what is wrong when it fails
```

(on Windows: `bin\cake mail test you@example.com`). Run it as the web server user so it reads the same files as the site.
The error text is translated into what to check: wrong host or port, no STARTTLS, wrong login, a certificate that is not
trusted or whose name does not match, a sender address the server refuses. "The mail server accepted the e-mail" only
means the server took it; whether it reaches the inbox depends on the points under *Deliverability* below.

### Settings for your own mail server (Postfix/Dovecot)

Use the **name in the certificate** as host (for example `mail.your-domain`), never an IP address, and an address of your
own domain as sender:

```php
// port 587, STARTTLS (what Postfix "submission" offers)
'EmailTransport' => ['default' => [
    'className' => 'Smtp', 'host' => 'mail.your-domain', 'port' => 587, 'tls' => true,
    'username' => 'noreply@your-domain', 'password' => 'the-mailbox-password',
]],
'Email' => ['default' => ['from' => ['noreply@your-domain' => 'Your site']]],

// port 465, SSL from the first byte ("smtps"): no 'tls', and "ssl://" in front of the host
//     'host' => 'ssl://mail.your-domain', 'port' => 465,
```

* **Self-signed certificate** (a new server before Let's Encrypt): the site refuses it, as it should. Best: get a real
  certificate (`certbot`). Otherwise trust that one file: `'ssl_cafile' => '/path/to/the/certificate.pem'` (the name in
  `host` must still match). Last resort for a test: `'ssl_verify_peer' => false, 'ssl_verify_peer_name' => false,
  'ssl_allow_self_signed' => true` (nothing is then checked; `bin/cake mail` warns about it).
* **Login:** the user name is usually the full address of a mailbox that exists on the mail server.
* **Port 25** to other servers is blocked by many hosting providers; use 587 or 465 with a login.
* **Deliverability** (not something the site can fix): the sending domain needs a **reverse DNS** record for the server's
  address, an **SPF** record, **DKIM** signing and a **DMARC** record. Without them Gmail, Outlook and others put the
  e-mails in spam or refuse them, although the test says "accepted".

**Log lines `sh: 1: /usr/sbin/sendmail: not found` and `Could not send e-mail`** mean that the server has no mail
program and no SMTP transport is set. Either install one (`sudo apt install postfix`, choose "Internet Site") or add
the SMTP transport above. Until then, new accounts cannot verify their address and so cannot log in. To activate one
by hand (change the user name):

```sql
UPDATE users SET active = 1, email_verified = 1, email_token = NULL, email_token_expires = NULL
WHERE username = 'the_user';
```

## 7. Optional settings (`config/app_local.php`)

| Key | Purpose |
| --- | --- |
| `Xlr.map` | Map on the *Online players* page. Set it in the Dashboard under *Map & location data*; the file settings only apply to what the Dashboard has not saved: `style` (`dark`, `light`, `topo`, `cyclosm`, `esri-street`, `esri-imagery`, `carto-dark`, `carto-light`, `stadia-dark`, `stadia-light`, `custom`), `cartoKey`, `stadiaKey`, `tileUrl`, `zoom`. |
| `Xlr.geoip` | IP location data: `provider` (`dbip` default, `maxmind`, `off`), `auto`, `accountId`, `licenseKey`, `file`. See section 5A. |
| `Xlr.hideWorld` | `true` (default) hides B3's built-in "World" client from leagues and search. Set `false` to show it again. |
| `Xlr.legacyPasswordSalt` | Only for upgrades: the old `Security.salt`, so that old passwords still work. |
| `Xlr.secureCookies` | `true` once the whole site runs on HTTPS (the CSRF cookie is then only sent over HTTPS). |
| `Users.allowRegistration` | Set to `false` to close public registration. |
| `debug` | Keep `false` on a live site. Never publish stack traces. |

Example:

```php
return [
    'debug' => false,
    'Xlr' => ['secureCookies' => true, 'map' => ['style' => 'osm', 'zoom' => 4]],
    'Session' => ['ini' => ['session.cookie_secure' => true]],
    // ... the database and Security.salt written by the installer
];
```

Everything you set in `config/app_local.php` survives upgrades; do not edit the other files in `config/` or `src/`
(an upgrade replaces them). Behind a reverse proxy that terminates HTTPS, make sure `HTTPS`/`X-Forwarded-Proto` reach PHP.

## 8. Updating the application later

See **UPDATING.md**: one command (`bin/upgrade.sh` on Linux, `bin\upgrade.ps1` on Windows) puts a new release over the
installed one and keeps your configuration, pictures and names.

## 9. Running it next to a live game server (read this)

### Never run `!xlrinit` on a live server

The XLRstats plugin of **B3** (on the game server, not this web site) has a command, `!xlrinit`, that (as seen on a live
server) **empties the statistics of that server in the B3 database**. This web site only reads those tables, so after it was run every page
is simply empty: no players, no maps, no weapons, and links to maps or weapons that no longer exist. This site cannot
bring the data back; only a database backup can.

* **Make backups: `bin/xlr-db-backup.sh`** dumps every database every hour and can restore them. Set it up once, as
  the user that owns `/home/urt` (here `urt`), on the machine that runs MySQL:

  ```
  mkdir -p /home/urt/DB/Backup
  cp bin/xlr-db-backup.sh /home/urt/DB/ && chmod 700 /home/urt/DB/xlr-db-backup.sh
  ```

  A MySQL user for it (run once as the MySQL root user; change the password):

  ```sql
  CREATE USER 'backup'@'localhost' IDENTIFIED BY 'CHANGE_ME';
  GRANT SELECT, LOCK TABLES, SHOW VIEW, EVENT, TRIGGER, PROCESS ON *.* TO 'backup'@'localhost';
  ```

  The login file `/home/urt/DB/.my-backup.cnf` (then `chmod 600 /home/urt/DB/.my-backup.cnf`):

  ```
  [client]
  user=backup
  password=CHANGE_ME
  host=localhost
  ```

  A restore needs more rights than a backup (it drops and creates the database). Put a user with those rights, for
  example the MySQL root user or the owner of the B3 databases, in `/home/urt/DB/.my-restore.cnf` (`chmod 600`) and
  create `/home/urt/DB/xlr-db-backup.conf` with the line `RESTORE_CNF=/home/urt/DB/.my-restore.cnf`.

  Try it, then add the cron line (`crontab -e`) for **one backup every hour**:

  ```
  /home/urt/DB/xlr-db-backup.sh backup
  0 * * * * /home/urt/DB/xlr-db-backup.sh backup
  ```

  (the first line is the test run, the second goes into the crontab). Files go to `/home/urt/DB/Backup/` as
  `DATABASE__YYYY-MM-DD_HHMM.sql.gz`, and `backup.log` there tells what happened. Every hourly backup is kept for 72
  hours; after that only the midnight backup of each day is kept, for 30 days (`KEEP_HOURLY_HOURS` and
  `KEEP_DAILY_DAYS` in the script). It backs up all databases of the server; to limit that, set
  `DATABASES="b3 xlrstats"` in the conf file. When a backup is more than half smaller than the one before, the log
  gets a WARNING line: that is what a wipe looks like.

  **Restoring** (stop B3 first, so that it does not write while the database is replaced):

  ```
  /home/urt/DB/xlr-db-backup.sh list                       # what exists
  /home/urt/DB/xlr-db-backup.sh restore latest NAME        # newest backup of database NAME
  /home/urt/DB/xlr-db-backup.sh restore NAME__2026-11-21_1300.sql.gz     # one particular file
  ```

  **Important after a wipe:** the hourly backup that ran *after* the wipe is an empty one and is the "latest". Pick the
  file from the hour **before** the wipe with `list`, and give its name to `restore`. The script warns when the file
  you chose is much smaller than your biggest backup. Before every restore it saves the current state to
  `/home/urt/DB/Backup/pre-restore/`, so a wrong choice can be undone the same way. Then start B3 again.
  Copy the `Backup` folder to another machine now and then; a backup on the same disk does not help when the disk fails.
* **Lock the command.** In the config file of the B3 XLRstats plugin (`plugin_xlrstats.ini`, section `[commands]`)
  give the init command the highest admin level, so that only the owner can use it. Check the entry name in your
  own file; it may be named differently in your B3 version.
* **After an accidental wipe:** restore the backup from before it (see above). If there is none, the statistics
  start again from zero as players connect. The pages of this site work with empty tables.

### Urban Terror 4.3: pictures and names for weapons and maps

The package has labelled placeholders, no game artwork (it belongs to Frozen Sand). XLRstats can take the real weapon
icons and map pictures **out of your own copy of the game, by itself**. The long version with all options is in
`WEAPON_IMAGES.md`; this is the short one.

1. **Server profile:** Dashboard → Servers → edit the server → game **Urban Terror 4.3**. B3 must run the `iourt43`
   parser, so the weapon numbers match (`config/games/iourt43.php`).
2. **Dashboard → Game pictures** (super admin). Fill in where the game files are, then click *Extract now*:
   * **Game folder:** the `q3ut4` folder of an Urban Terror 4.3 installation on the machine that runs this site (the one
     with `zpak000.pk3`, ...). On Linux for example `/home/urt/UrbanTerror43/q3ut4` (the web server user must be allowed
     to read it: `sudo bash bin/grant-web-access.sh <folder>`, see section 5), on Windows `C:\Games\UrbanTerror43\q3ut4`.
   * **FastDL address** (optional): the web address where your game server offers its map files, for example
     `https://example.com/q3ut4`. Maps your servers played that are not in the game folder are fetched from there as
     `<address>/<mapname>.pk3`; only the small picture is kept and the download is deleted again.
   * **Automatically:** tick the box and the hourly/half-hourly cron job (section 5) adds the pictures of new maps and
     new game files by itself.

   The same from the command line (Linux `php bin/cake.php images ...`, Windows `bin\cake images ...`):

   ```
   bin/cake images save --dir /home/urt/UrbanTerror43/q3ut4 --fastdl https://example.com/q3ut4 --auto yes
   bin/cake images run          # extract now
   bin/cake images status       # what still has no real picture
   bin/cake images set maps ut4_mymap /path/to/picture.jpg    # one picture by hand (set weapons 15 ... for a weapon)
   ```

   Pictures you placed by hand are never overwritten (add `--force` to do that on purpose); the grey generated
   placeholders are replaced.
3. **Names of new maps** are made from the map name by itself (`ut4_dressing_room` shows as *Dressing Room*). To choose
   your own names, or to name a weapon id the page shows only as a number, create `config/games/local/iourt43.php`.
   That file is yours: upgrades never touch it.

   ```php
   <?php
   return array(
       'maps' => array(
           'ut4_mymap' => array('My Map', 'description', 'ut4_mymap.png'),
       ),
       'weapons' => array(
           '49' => array('New Weapon', 'description', '49.png'),
       ),
   );
   ```

   Save a picture for a new weapon with `bin/cake images set weapons 49 picture.png`.
4. Reload the page with Ctrl+F5. If a name change does not show, run `php bin/cake cache clear_all`.

The older Python tools in `bin/urt43-*.py` still work (for example for the textured 3D weapon pictures of
`urt43-render.py`); see `WEAPON_IMAGES.md`.

Which maps does your server use? `SELECT name FROM xlr_mapstats;` in the B3 database.
