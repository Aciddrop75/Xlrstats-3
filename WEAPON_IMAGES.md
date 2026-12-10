# Urban Terror 4.3.4: game profile and weapon images

This package has a ready-made profile for **Urban Terror 4.3 / 4.3.4**. It is called `iourt43` and shows up as
**Urban Terror 4.3** in the installer and in Dashboard → Servers.

## Quick start (the whole process on one screen)

**The site can do it by itself.** It takes the weapon icons and the map pictures out of the game files (`.pk3`, the
`q3ut4` folder of your own Urban Terror 4.3 installation) and out of the map files on your FastDL server.

| Step | Where | What |
| --- | --- | --- |
| 1 | Dashboard | Server → game **Urban Terror 4.3** (B3 must use the `iourt43` parser). |
| 2 | Dashboard → **Game pictures** | Enter the game folder (`/home/urt/UrbanTerror43/q3ut4` or `C:\Games\UrbanTerror43\q3ut4`) and/or the FastDL address (`https://example.com/q3ut4`), tick *automatically* if you like, **Save**. |
| 3 | Same page | **Extract now**. Weapons and maps get real pictures; the table shows what is still missing. |
| 4 | (nothing) | New maps: with *automatically* ticked the cron job (INSTALL.md section 5) adds their pictures; names are made from the map name (`ut4_dressing_room` = *Dressing Room*). |
| 5 | Browser | Reload with Ctrl+F5. Still old? `php bin/cake.php cache clear_all` |

The same on the command line (Windows: `bin\cake` instead of `php bin/cake.php`):

```
php bin/cake.php images save --dir /home/urt/UrbanTerror43/q3ut4 --fastdl https://example.com/q3ut4 --auto yes
php bin/cake.php images run                 # extract now (add --dry-run to only look, --force to replace your own pictures)
php bin/cake.php images status              # which weapons and maps have a real picture
php bin/cake.php images list --dir ...      # which pictures the game files contain
php bin/cake.php images set maps ut4_mymap picture.jpg      # one picture by hand (set weapons 15 picture.png for a weapon)
```

How it works: a map picture is the `levelshots/<map>.jpg` (or `.tga`) in the map's `.pk3`, scaled to 240x150; a weapon
icon is found by key words (the `'extract'` section of `config/games/iourt43.php`, for example `deagle` for weapon 15):
every picture in the game files whose path contains one of them is ranked (a path with `icon`, `hud` or `gfx` counts
more, `skin`, `shader`, `flash` or `muzzle` less), and the best one becomes 96x48 with a transparent background. A
wrong choice is fixed with `images set weapons <id> <picture>` or the upload form on the Dashboard page. Pictures you
placed by hand, and everything that came from the game, are kept; only missing pictures and the grey generated
placeholders are replaced. What it needs: the PHP extensions `gd` and `zip`, and read access to the game folder. If the folder is in a home
folder (`/home/urt/...`) the page says the web server user may not open it; run once, as an administrator,
`sudo bash bin/grant-web-access.sh /home/urt/GameServer/q3ut4` (it gives only the web server user access and checks the
result; INSTALL.md section 5).

The old Python tools (`bin/urt43-icons.py`, `bin/urt43-maps.py`, `bin/urt43-render.py`: textured 3D weapon pictures)
still work, on a PC that has the game; the table below is their process.

| Step | Where | What |
| --- | --- | --- |
| 1 | PC with the game | `py bin\urt43-icons.py --game "C:\...\q3ut4" --extract --force` (flat weapon icons) |
| 2 | PC with the game | `py bin\urt43-maps.py --game "C:\...\q3ut4" --extract --force` (map pictures + `urt43-maps-for-profile.txt`) |
| 3 | PC, optional | `py bin\urt43-render.py --game "C:\...\q3ut4" --render` (textured 3D weapon pictures instead of icons) |
| 4 | PC to server | Upload `webroot/img/games/iourt43/weapons/*.png` and `maps/*.png` (scp or FTP); owner `www-data` |
| 5 | Server | Own names for maps or weapons: put them in `config/games/local/iourt43.php` (not in the shipped profile, upgrades would replace that) |

Pictures work by file name alone (`<id>.png` for weapons, `<mapname>.png` for maps). A `.tga` with the same name
(`ut4_turnpike.tga`, `42.tga`) works too: browsers cannot show TGA, so it is converted to a `.png` the first time the
page needs it, by the **Convert TGA files now** button on the dashboard's Game pictures page, by
`bin/cake images convert [--game iourt43] [--force]` and by the scheduled `cron` job. The `.tga` stays where it is. An entry in the profile only gives
them a proper name. Details and options follow below. The same short version is in `INSTALL.md`, section 9, together
with the warning about `!xlrinit` and the backup advice.

> **Warning:** do not run `!xlrinit` in the game on a live server: it wipes the server's statistics in the B3
> database. Make database backups with `bin/xlr-db-backup.sh` (see `INSTALL.md`, section 9).

## What changed for 4.3

| Part | What it does |
| --- | --- |
| `config/games/iourt43.php` | Weapon, map, body-part and achievement names for 4.3. |
| `config/xlrstats/games.php` | Registers the game so it can be picked for a server. |
| `webroot/img/games/iourt43/weapons/` | One picture per weapon, named after its id: `15.png`, `43.png`, ... |
| `webroot/img/games/iourt43/maps/` | One picture per map: `ut4_turnpike.png`, ... |
| `webroot/img/ico/icon_iourt43*.{gif,png}` | The game icon used in menus and on the server page (the original Urban Terror icon of the 4.2 profile). |
| `bin/urt43-placeholders.py` | Makes the labelled placeholder pictures. |
| `bin/urt43-icons.py` | Takes the flat weapon icons out of **your own** Urban Terror install. |
| `bin/urt43-maps.py` | Takes the map loading pictures (levelshots) out of **your own** install. |
| `bin/urt43-render.py` | Renders textured 3D weapon pictures from the models of **your own** install. |

Why a separate profile: from weapon id 42 up the numbers differ from 4.2. In 4.3 they are 42 FR-F1, 43 Benelli M4,
44 P90, 45 Magnum, 46 TOD-50, 47 Flag, 48 Goomba Stomp. With the 4.2 profile these kills would show as "Flag" and
"Curb Stomped". Ids 0 to 41 are the same in both versions.

Pictures are now read from **your own server** (`webroot/img/games/...`). The older profiles load them from
`www.xlrstats.com`, which is blocked by browsers on an https site and may not exist any more. If a picture file is
missing, the page shows `default.png` of that folder, never a broken image.

## Switching a server to 4.3

1. Make sure B3 runs the **iourt43** parser (`parser: iourt43` in `b3.ini`) with the XLRstats plugin. The weapon ids in
   this profile are what that parser writes into `xlr_weaponstats`.
2. Log in as super admin → **Dashboard → Servers** → edit the server → set the game to **Urban Terror 4.3** → save.
3. Open the weapons page of that server. You should see names such as "FR-F1" and "Benelli M4", and a labelled
   plate for every weapon.

A new install picks the game in the installer the same way.

## Walkthrough: getting the real weapon images

Urban Terror's artwork belongs to Frozen Sand. Their readme does not allow re-using the game's media without their
permission (<http://www.frozensand.com>, <http://www.urbanterror.info>). So the package ships **without** their pictures
and with plain placeholders instead. You can put the real icons on your own stats site from **your own copy of the
game**; check the licence or ask Frozen Sand if you are unsure about public use.

You can choose between four ways. Way A pulls the flat icons, D renders the textured 3D models (the weapons look like in the game), B is manual and C is for your own artwork.

### Before you start

* A copy of Urban Terror 4.3.4 on any computer (Windows, Mac or Linux). Windows/Mac: the `q3ut4` folder inside the
  game folder. Linux: the same folder, e.g. `~/UrbanTerror43/q3ut4`.
* Python 3 and Pillow on the machine where you run the tool: `pip install pillow`.
* A copy of this site's files on that machine (you only need `bin/` and `webroot/`, `config/games/iourt43.php`). Run the
  tool there and upload the result, or run it on the web server after copying the `q3ut4` folder to it.

### Way A: automatic extraction of the flat icons

The game stores its files in `.pk3` archives (`zpak000.pk3`, `zpak001.pk3`, ...). A `.pk3` is a normal zip file.
File names inside differ between releases, so the tool searches by weapon name and **you check the result**.

1. From the application folder, first make the placeholders (once):

   ```
   python3 bin/urt43-placeholders.py
   ```

2. Show what is inside your game:

   ```
   python3 bin/urt43-icons.py --game "/path/to/UrbanTerror43/q3ut4" --list
   ```

   You get lines like `zpak000.pk3 :: some/folder/deagle.tga`. The pictures you want have the weapon name in the file
   name (deagle, ump45, spas, ...) and normally sit in a folder with "icon", "hud" or "weapon" in its name.

3. Do a dry run to see which picture would be used for which weapon id:

   ```
   python3 bin/urt43-icons.py --game "/path/to/UrbanTerror43/q3ut4" --extract --dry-run
   ```

4. If the list looks right, run it for real:

   ```
   python3 bin/urt43-icons.py --game "/path/to/UrbanTerror43/q3ut4" --extract
   ```

   Each icon is cut to its visible part, scaled to fit 96×48 pixels and saved as `webroot/img/games/iourt43/weapons/<id>.png`.
   Black backgrounds become transparent. Icons you placed yourself earlier are kept (add `--force` to replace them).

5. Fix single weapons by hand. Use the exact path from step 2, or any picture on your computer:

   ```
   python3 bin/urt43-icons.py --game "/path/to/UrbanTerror43/q3ut4" --set 15="some/folder/deagle.tga"
   python3 bin/urt43-icons.py --set 43=/home/me/benelli.png
   ```

6. Upload `webroot/img/games/iourt43/weapons/` to the server if you did this on another machine, then reload the
   weapons page (hold Shift while reloading to skip the browser cache).

If the tool says "No picture found" for some ids, those weapons simply have no icon file under that name in your game
version. Use `--list --all`, look for a likely picture, and use `--set`. Weapons you do not set keep their placeholder.

### Way B: by hand

1. Copy `zpak000.pk3` (and the other `zpak*.pk3`) to a working folder, rename the copy to `.zip` and open it with any
   archive program. Or use `unzip` on Linux.
2. Search the contents for the weapon names (deagle, ump45, ...) and look at the `.tga` / `.jpg` pictures. A viewer
   such as GIMP, IrfanView or XnView opens `.tga` files.
3. Save the picture you want as **PNG**, about 96×48 pixels (any size works, but keep one shape for all weapons), and
   name it after the weapon id.
4. Upload it to `webroot/img/games/iourt43/weapons/`.

### Way C: your own artwork or a community icon pack

Any picture named `<id>.png` in the weapons folder is used. Same for maps: `ut4_mapname.png` in the maps folder. This is
the safest choice if you want to publish the site.

### Way D: textured 3D renders (weapons that look like they do in the game)

The icons of way A are flat 2D pictures. `bin/urt43-render.py` instead reads the weapon **3D models** (`.md3`) and their
textures out of the same `.pk3` files, draws each one from the side with light and shading, and saves it with a
transparent background as `weapons/<id>.png` (128×64 by default). Every weapon gets the same angle, light and framing.
It needs Python, Pillow and numpy (`pip install pillow numpy`; on Windows `py -m pip install pillow numpy`).

1. See which models the game has (the weapon's name is in the file name):

   ```
   python3 bin/urt43-render.py --game "/path/to/q3ut4" --list
   ```

2. Dry run: which model and which texture would be used for each weapon id, with the next best candidates:

   ```
   python3 bin/urt43-render.py --game "/path/to/q3ut4" --render --dry-run
   ```

3. Render everything and write a contact sheet to check them at a glance:

   ```
   python3 bin/urt43-render.py --game "/path/to/q3ut4" --render --sheet preview.png
   ```

4. Fix single weapons. Choose the model by its exact path from step 1, and change the view if needed:

   ```
   python3 bin/urt43-render.py --game "/path/to/q3ut4" --set 15=models/weapons2/xxx/deagle.md3 --yaw 30
   python3 bin/urt43-render.py --game "/path/to/q3ut4" --set 15=models/weapons2/xxx/deagle.md3 --tex 15=models/weapons2/xxx/deagle.tga
   python3 bin/urt43-render.py --game "/path/to/q3ut4" --render --only 43 --flip
   ```

View options: `--yaw` (turn the weapon, default 20), `--pitch` (muzzle up or down, default 6), `--roll`, `--flip` (mirror,
when the muzzle points to the wrong side), `--flipv` (texture upside down), `--size 192x96`, `--only 15,43` (only these ids).

Notes:

* A render **replaces** the existing picture of the weapons it renders. Use `--only` to leave the others alone.
* The tool finds a model's texture from the name stored in the model, then from the game's `.shader` scripts, then
  from a `.skin` file, then from a picture with a similar name in the model's folder. A surface without a texture is
  drawn grey. Give the right one with `--tex` if that happens.
* Some weapon folders contain extra models (muzzle flash, magazine, hands). The tool prefers the main one and ignores
  names such as `flash`, `hand` or `mag`; the dry run shows the other candidates so you can pick with `--set`.
* It was tested on made-up models only (the real model paths of 4.3.4 could not be checked here), so look at the contact
  sheet before you upload.

### Weapon id table (file name = id + `.png`)

| id | Weapon | id | Weapon | id | Weapon |
| --- | --- | --- | --- | --- | --- |
| 12 | Knife | 21 | PSG1 | 40 | Colt 1911 |
| 13 | Thrown Knife | 22 | HK 69 | 41 | Mac 11 |
| 14 | Beretta 92G | 25 | HE Grenade | 42 | FR-F1 |
| 15 | Desert Eagle | 28 | SR8 | 43 | Benelli M4 |
| 16 | Spas 12 | 30 | AK 103 | 44 | P90 |
| 17 | UMP 45 | 36 | Negev | 45 | Magnum |
| 18 | MP5K | 37 | HK 69 hit | 46 | TOD-50 |
| 19 | LR300 | 38 | M4A1 | 47 | Flag |
| 20 | G36 | 39 | Glock 18 | 48 | Goomba Stomp |

The other ids (1 Drowning, 5 Telefragged, 7 Suicide, 23 Bleeding, 24 Kicked, 31 Exploded, 32 Slapped, ...) are not
weapons, and they keep the labelled placeholder. You can give them pictures the same way.

### Map pictures

Every Urban Terror map has a loading picture (a "levelshot") inside its `.pk3` file. `bin/urt43-maps.py` collects them
as 240×150 pictures named after the map, for example `webroot/img/games/iourt43/maps/ut4_turnpike.png`:

```
py bin\urt43-maps.py --game "C:\path\to\q3ut4" --list
py bin\urt43-maps.py --game "C:\path\to\q3ut4" --extract --dry-run
py bin\urt43-maps.py --game "C:\path\to\q3ut4" --extract
```

* The site shows the picture for **any** map name that has such a file, also for maps that are not in
  `config/games/iourt43.php` (custom maps). Only maps without a picture show the grey `default.png`.
* `--game` can be given more than once, for example the game folder and the folder where your client stored the
  maps you downloaded from servers.
* One map from any picture: `py bin\urt43-maps.py --set ut4_mymap=C:\pictures\mymap.jpg`
* Pictures you placed by hand are kept unless you add `--force`. The generated placeholders are replaced.
* To see which maps your server uses, run `SELECT name FROM xlr_mapstats;` in the B3 database.
* **Names for new maps:** each run of `--list` or `--extract` also writes `urt43-maps-for-profile.txt` in the application
  folder, with ready-made lines for the maps that are not yet in `config/games/iourt43.php`, like this:

```php
'ut4_mymap' => array('Mymap', 'description', 'ut4_mymap.png'),
```

  Open the file, change the names (the first text), and paste the lines into the `'maps'` list of
  `config/games/local/iourt43.php` (a file that returns `array('maps' => array( ...lines... ))`, see
  `config/games/local/README.txt`; upgrades never touch it). Without a line a map named `ut4_dressing_room` is shown as
  *Dressing Room* anyway. The pictures already work without this step; the lines only give the maps a name of your choice. `--all-in-text` lists every map, `--text FILE` writes the lines somewhere else.

### If something does not look right

* **Still the grey plate after copying the icon:** the file name must be exactly the id (`15.png`, lower case) and the
  folder must be readable by the web server. Reload with Shift held.
* **Names are "Flag" for FR-F1 or similar:** the server is still on the *Urban Terror 4.2* profile. Change it in the
  dashboard as described above.
* **Weapon shows only a number:** B3 reported an id that is not in `config/games/iourt43.php`. Add it there.
* **`php` not found when running the placeholder tool:** it reads the profile with PHP; install the PHP CLI or run it
  on the web server.
