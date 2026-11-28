#!/usr/bin/env python3
"""
Take the map pictures ("levelshots") out of YOUR OWN Urban Terror 4.3.4 installation for the XLRstats map lists.

Urban Terror's artwork belongs to Frozen Sand and may not be redistributed without their permission, so no map pictures
are shipped in this package: you run this tool on a copy of the game you have installed, for use on your own stats site.
See WEAPON_IMAGES.md.

Every map in the game has a loading picture, stored as "levelshots/<mapname>.jpg" (or .tga) inside the map's .pk3 file
(plain zip archives in the "q3ut4" folder; custom maps you downloaded are there too, or in ~/.q3a/q3ut4 or
"%APPDATA%\\...\\q3ut4"). This tool collects them as 240x150 PNG pictures named after the map:

    webroot/img/games/iourt43/maps/ut4_turnpike.png

The site shows such a picture for ANY map name that has a file like this, also maps that are not in the game profile.
Maps without a picture show the neutral default.png.

  py bin\\urt43-maps.py --game "C:\\path\\to\\q3ut4" --list              what pictures exist
  py bin\\urt43-maps.py --game "C:\\path\\to\\q3ut4" --extract --dry-run  what would be written
  py bin\\urt43-maps.py --game "C:\\path\\to\\q3ut4" --extract            write them
  py bin\\urt43-maps.py --set ut4_mymap=C:\\pictures\\mymap.jpg            one map from any picture

--game can be given several times (for example the game folder and your download folder). Pictures you placed by
hand are kept unless you add --force; the generated placeholders are replaced.

Every run of --list or --extract also writes a text file, urt43-maps-for-profile.txt (in the application folder), with
ready-made lines for the maps that are not yet in config/games/iourt43.php. Open the file, copy the lines and paste them
into the 'maps' list of that profile (above the 'unknown' line). The pictures already work without this; the lines give
the maps a proper name (edit the generated names as you like). Use --all-in-text to list every map, --text FILE to
write somewhere else.

Which maps does your server use? Run this in your B3 database:   SELECT name FROM xlr_mapstats;

Needs: python3 and Pillow (pip install pillow).
"""
import argparse, glob, io, os, re, sys, zipfile

try:
    from PIL import Image
except ImportError:
    sys.exit("Pillow is missing: pip install pillow")

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DEST = os.path.join(ROOT, "webroot", "img", "games", "iourt43", "maps")
SIZE = (240, 150)
SAFE = re.compile(r"[a-z0-9_.\-]+")      # map names that are safe as file names and in PHP
SHOT = re.compile(r"^levelshots/([^/]+)\.(jpg|jpeg|tga|png)$", re.I)


def shots(folders):
    """map name (lower case) -> (archive or None, entry or file); later archives win, like in the game"""
    found = {}
    for g in folders:
        for p in sorted(glob.glob(os.path.join(g, "*.pk3")), key=lambda x: os.path.basename(x).lower()):
            try:
                with zipfile.ZipFile(p) as z:
                    for n in z.namelist():
                        m = SHOT.match(n.replace("\\", "/"))
                        if m and SAFE.fullmatch(m.group(1).lower()) and not m.group(1).lower().endswith(("_cc", "_small")):
                            found[m.group(1).lower()] = (p, n)
            except zipfile.BadZipFile:
                print("skipping unreadable archive", p, file=sys.stderr)
        for f in glob.glob(os.path.join(g, "levelshots", "*")):
            m = SHOT.match("levelshots/" + os.path.basename(f))
            if m and SAFE.fullmatch(m.group(1).lower()) and not m.group(1).lower().endswith(("_cc", "_small")):
                found[m.group(1).lower()] = (None, f)
    return found


def read(src):
    a, n = src
    if a is None:
        return open(n, "rb").read()
    with zipfile.ZipFile(a) as z:
        return z.read(n)


def to_plate(raw):
    im = Image.open(io.BytesIO(raw)).convert("RGB")
    w, h = im.size
    want = SIZE[0] / SIZE[1]
    if w / h > want:                      # too wide: cut the sides
        nw = int(h * want)
        im = im.crop(((w - nw) // 2, 0, (w - nw) // 2 + nw, h))
    else:                                 # too high: cut top and bottom
        nh = int(w / want)
        im = im.crop((0, (h - nh) // 2, w, (h - nh) // 2 + nh))
    return im.resize(SIZE, Image.LANCZOS)


def pretty(name):
    """ut4_dressing_room -> Dressing Room"""
    n = re.sub(r"^ut4[0-9]?_", "", name.lower())
    return " ".join(w.capitalize() for w in n.split("_") if w) or name


def profile_maps():
    """map names that config/games/iourt43.php already knows"""
    try:
        text = open(os.path.join(ROOT, "config", "games", "iourt43.php"), encoding="utf-8").read()
    except OSError:
        return set()
    sect = text[text.find("'maps'"):text.find("'weapons'")]
    return {m.lower() for m in re.findall(r"'([^']+)'\s*=>\s*array\(", sect)}


def write_text(names, path, all_in_text, dry):
    known = set() if all_in_text else profile_maps()
    todo = sorted(n for n in names if n not in known)
    lines = ["\t\t'%s' => array('%s', 'description', '%s.png')," % (n, pretty(n).replace("'", "\\'"), n) for n in todo]
    head = [
        "Lines for the 'maps' list of config/games/iourt43.php",
        "Copy the lines below into that list (for example above the 'unknown' line). Change the names (the first text)",
        "as you like. %d map(s) %s." % (len(todo), "in total" if all_in_text else "not yet in the profile"),
        "",
    ]
    out = "\n".join(head + (lines if lines else ["(nothing to add: every map is already in the profile)"])) + "\n"
    if dry:
        print("\n" + out)
    else:
        open(path, "w", encoding="utf-8").write(out)
        print("\nProfile lines for %d map(s) written to %s" % (len(todo), path))


def replaceable(path):
    if not os.path.exists(path):
        return True
    try:
        im = Image.open(path)
        # generated placeholders carry a marker; older ones (from earlier packages) are recognised by being tiny
        # (a real 240x150 picture is tens of kilobytes)
        return im.info.get("urt43") == "placeholder" or (im.size == SIZE and os.path.getsize(path) < 6000)
    except Exception:
        return False


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--game", action="append", default=[], help="folder with .pk3 files (repeatable)")
    ap.add_argument("--list", action="store_true", help="list the map pictures found")
    ap.add_argument("--extract", action="store_true", help="write a picture for every map found")
    ap.add_argument("--dry-run", action="store_true", help="with --extract: only show what would be written")
    ap.add_argument("--only", help="comma separated map names, e.g. ut4_turnpike,ut4_casa")
    ap.add_argument("--force", action="store_true", help="also replace pictures you placed by hand")
    ap.add_argument("--text", default=os.path.join(ROOT, "urt43-maps-for-profile.txt"), help="where to write the profile lines")
    ap.add_argument("--all-in-text", action="store_true", help="put every map in the text file, also those already in the profile")
    ap.add_argument("--set", action="append", default=[], metavar="MAP=PICTURE", help="use any picture file for one map")
    a = ap.parse_args()
    if not (a.list or a.extract or a.set):
        ap.print_help()
        return
    os.makedirs(DEST, exist_ok=True)
    names = set()

    for item in a.set:
        name, _, src = item.partition("=")
        name = name.strip().lower()
        if not re.fullmatch(r"[a-z0-9_.\-]+", name) or not os.path.isfile(src):
            sys.exit("--set wants MAPNAME=PICTUREFILE (the file must exist)")
        to_plate(open(src, "rb").read()).save(os.path.join(DEST, name + ".png"), optimize=True)
        print("%s <- %s" % (name, src))
        names.add(name)

    if a.list or a.extract:
        if not a.game:
            sys.exit("--game is needed (the q3ut4 folder with the .pk3 files)")
        found = shots(a.game)
        if not found:
            sys.exit("No levelshots found. Check that --game points at the folder with the .pk3 files.")
        if a.only:
            keep = {x.strip().lower() for x in a.only.split(",")}
            found = {k: v for k, v in found.items() if k in keep}
        if a.list:
            for k in sorted(found):
                print("%-28s %s" % (k, os.path.basename(found[k][0] or "") + " :: " + os.path.basename(found[k][1])))
            print("\n%d map pictures found." % len(found))
        if a.extract:
            done = kept = 0
            for k in sorted(found):
                target = os.path.join(DEST, k + ".png")
                if not a.force and not replaceable(target):
                    kept += 1
                    continue
                if not a.dry_run:
                    try:
                        to_plate(read(found[k])).save(target, optimize=True)
                    except Exception as e:
                        print("%s: cannot convert (%s)" % (k, e))
                        continue
                done += 1
                print("%s %s" % ("would write" if a.dry_run else "wrote", k))
            print("\n%d %s, %d of your own kept. Folder: %s" % (done, "to write" if a.dry_run else "written", kept, DEST))
        names |= set(found)
    if names:
        write_text(names, a.text, a.all_in_text, a.dry_run)


if __name__ == "__main__":
    main()
