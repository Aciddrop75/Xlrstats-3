# Upgrading from XLRstats web v3 beta (CakePHP 2)

The database of the web front keeps the same structure. Your users, servers, server groups, options and soldiers can be
reused. You do **not** run the installer (it refuses to touch a database that already contains data); you write two
small files instead.

## 1. Back up

* Dump the web front database: `mysqldump xlr_app > xlr_app-backup.sql`
* Keep a copy of the old `app/Config/core.php` (you need its `Security.salt`) and `app/Config/database.php`.
* The B3 databases are only read; nothing in them changes.

## 2. Upload the new version to a new folder

Do not unpack it over the old application. Install it next to it, make `config/`, `tmp/` and `logs/` writable, and set
up the web server as described in `INSTALL.md`.

## 3. Create `config/app_local.php`

```php
<?php
return [
    'debug' => false,
    'Security' => [
        // A NEW random value: php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
        'salt' => 'put-a-new-64-character-random-string-here',
    ],
    'Datasources' => [
        'default' => [
            'host' => 'localhost',
            'port' => 3306,
            'username' => 'xlr_user',      // as in the old app/Config/database.php
            'password' => 'secret',
            'database' => 'xlr_app',
        ],
    ],
    'Xlr' => [
        // The Security.salt of the OLD installation (app/Config/core.php), so old passwords keep working.
        'legacyPasswordSalt' => 'the-old-security-salt',
    ],
];
```

Then create the lock file so the installer is switched off: `touch config/install.lock`.

## 4. Clean up the database

```sql
-- The ACL tables of CakePHP 2 are no longer used (permissions live in config/xlrstats/permissions.php)
DROP TABLE IF EXISTS aros_acos, aros, acos;

-- The licence check was removed
DELETE FROM options WHERE `group` = 'website' AND name = 'license';
```

If you added custom entries to the ACL tables (other groups that may open parts of the dashboard), copy that rule into
`config/xlrstats/permissions.php`. The file shows the format. The shipped rules (Super Admin: everything,
Admin: servers, server options, users, dashboard) are already in it.

## 5. What happens to passwords

* The new version stores bcrypt hashes. The old version stored `sha1(Security.salt . password)`.
* With `Xlr.legacyPasswordSalt` set, an old password is accepted once and replaced by a bcrypt hash at that login.
* After all active users have logged in once, remove `legacyPasswordSalt` from the configuration.
* Users who do not remember a password can use *Reset password* on the login page.
* Login is by e-mail address, as before.

## 6. Check

1. Open the site: the pages for your servers should appear, with the same theme (the `theme` option is unchanged).
2. Log in as a super admin and open `/dashboard`.
3. Set up the cron job (see `INSTALL.md`) and, if you want to change the server map (style, zoom, on/off), `Xlr.map` (see `INSTALL.md` section 7).

## Things that behave differently

| Old | New |
| --- | --- |
| Links such as `/1/player_stats/view/12` | Unchanged. |
| `/dashboard/...` and `/users/...` | Unchanged. The legacy `/users/users/...` addresses still work. |
| Deleting through a link (GET) | Deleting needs a POST button with a security token. |
| Everything in `app/webroot` | Moved to `webroot/` (same files). Dashboard assets are under `/dashboard-assets/`. |
| Custom theme in `app/View/Themed/<Name>` | Becomes a plugin in `plugins/<Name>`, with templates in `templates/` and assets in `webroot/`. See `plugins/DefaultDark` as an example, and register it in `config/plugins.php` and `Xlr.themes`. |
| Custom code and view edits | Must be ported to CakePHP 5 (`.ctp` becomes `.php`, `$this->request->data` becomes `$this->request->getData()`). |
| Servers on Urban Terror 4.3 / 4.3.4 | The 4.2 profile gives wrong names from weapon id 42 up. Choose the new game **Urban Terror 4.3** in Dashboard → Servers; see `WEAPON_IMAGES.md`. |
