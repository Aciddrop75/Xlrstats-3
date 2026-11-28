#!/usr/bin/env python3
"""
Pull weapon icons out of YOUR OWN Urban Terror 4.3.4 installation into the XLRstats image folder.

Urban Terror's artwork belongs to Frozen Sand and may not be redistributed without their permission, so this
tool is NOT shipped with any UrT images: you run it on a copy of the game you have installed, for use on your
own stats site. See WEAPON_IMAGES.md.

The game keeps its files in .pk3 archives (plain zip files) inside the "q3ut4" folder, e.g. zpak000.pk3 ...
zpak0xx.pk3. File names inside differ between releases, so the tool does not guess blindly. Use it in this order:

  1. python3 bin/urt43-icons.py --game /path/to/UrbanTerror43/q3ut4 --list
        prints every picture inside the pk3 files whose path looks like a weapon / icon (add --all for everything)
  2. python3 bin/urt43-icons.py --game /path/to/UrbanTerror43/q3ut4 --extract --dry-run
        shows which picture it would use for each weapon id
  3. python3 bin/urt43-icons.py --game /path/to/UrbanTerror43/q3ut4 --extract
        writes webroot/img/games/iourt43/weapons/<id>.png (96x48, transparent background kept)
  4. Fix single weapons by hand with the exact path from step 1 (or any picture file on disk):
        python3 bin/urt43-icons.py --game ... --set 15="gfx/some/path/deagle.tga"
        python3 bin/urt43-icons.py --set 15=/home/me/my-deagle.png

--extract never overwrites an icon that you already placed by hand unless you add --force
(placeholders made by urt43-placeholders.py are replaced, because they are tiny generated files).

Needs: python3 and Pillow (pip install pillow).
"""
import argparse, glob, io, json, os, re, subprocess, sys, zipfile

try:
    from PIL import Image
except ImportError:
    sys.exit("Pillow is missing: pip install pillow")

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DEST = os.path.join(ROOT, "webroot", "img", "games", "iourt43", "weapons")
PIC = (".tga", ".jpg", ".jpeg", ".png")
SIZE = (96, 48)

# weapon id -> words that normally appear in the file name of that weapon's picture
KEYWORDS = {
    12: ["knife"], 13: ["knife", "throw"], 14: ["beretta", "92"], 15: ["deagle", "eagle", "desert"],
    16: ["spas"], 17: ["ump"], 18: ["mp5"], 19: ["lr300", "lr-300", "lr_300"], 20: ["g36"],
    21: ["psg"], 22: ["hk69", "hk_69", "launcher"], 25: ["he_gren", "hegren", "grenade", "he-"],
    28: ["sr8", "sr-8"], 30: ["ak103", "ak-103", "ak_103"], 36: ["negev"], 38: ["m4"],
    39: ["glock"], 40: ["colt", "1911"], 41: ["mac11", "mac-11", "mac_11"], 42: ["frf1", "fr-f1", "fr_f1"],
    43: ["benelli"], 44: ["p90"], 45: ["magnum"], 46: ["tod50", "tod-50", "tod_50", "tod"],
}
GOOD = ("icon", "hud", "gfx", "inv", "select", "weapon")      # paths with these words rank higher
BAD = ("skin", "bump", "normal", "spec", "_n.", "_s.", "shader", "map", "flash", "mark", "shell", "decal",
       "bullet", "muzzle", "sound", "viewmodel")               # paths with these words rank lower


def pk3_files(game):
    files = sorted(glob.glob(os.path.join(game, "*.pk3")))
    if not files:
        sys.exit("No .pk3 files found in %s - point --game at the 'q3ut4' folder of your install." % game)
    return files


def pictures(game):
    """yield (pk3 path, entry name) for every picture in the game folder"""
    for p in pk3_files(game):
        try:
            with zipfile.ZipFile(p) as z:
                for n in z.namelist():
                    if n.lower().endswith(PIC):
                        yield p, n
        except zipfile.BadZipFile:
            print("skipping unreadable archive", p, file=sys.stderr)


def score(name, words):
    low = name.lower()
    base = os.path.basename(low)
    if not any(w in low for w in words):
        return -1
    s = 1 + 3 * any(w in base for w in words)
    s += 2 * sum(g in low for g in GOOD)
    s -= 3 * sum(b in low for b in BAD)
    return s


def to_plate(raw):
    im = Image.open(io.BytesIO(raw)).convert("RGBA")
    # black background (typical for TGA/JPG icons) -> transparent
    if im.getchannel("A").getextrema()[0] == 255:
        px = im.load()
        for y in range(im.height):
            for x in range(im.width):
                r, g, b, _ = px[x, y]
                if r + g + b < 24:
                    px[x, y] = (0, 0, 0, 0)
    bbox = im.getbbox()
    if bbox:
        im = im.crop(bbox)
    im.thumbnail(SIZE, Image.LANCZOS)
    out = Image.new("RGBA", SIZE, (0, 0, 0, 0))
    out.paste(im, ((SIZE[0] - im.width) // 2, (SIZE[1] - im.height) // 2), im)
    return out


def is_placeholder(path):
    if not os.path.exists(path):
        return True
    try:
        im = Image.open(path)
        if im.info.get("urt43") == "placeholder":
            return True
        return im.size == SIZE and os.path.getsize(path) < 3000 and im.getpixel((SIZE[0] // 2, 2))[3] == 255
    except Exception:
        return False


def read_entry(game, entry):
    for p in pk3_files(game):
        with zipfile.ZipFile(p) as z:
            if entry in z.namelist():
                return z.read(entry)
    sys.exit("'%s' was not found in any pk3 file in %s" % (entry, game))


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--game", help="your Urban Terror 'q3ut4' folder (contains the .pk3 files)")
    ap.add_argument("--list", action="store_true", help="list candidate pictures inside the pk3 files")
    ap.add_argument("--all", action="store_true", help="with --list: show every picture, not just likely ones")
    ap.add_argument("--extract", action="store_true", help="pick and write an icon for every weapon id")
    ap.add_argument("--dry-run", action="store_true", help="with --extract: only show what would be done")
    ap.add_argument("--force", action="store_true", help="overwrite icons you placed by hand too")
    ap.add_argument("--set", action="append", default=[], metavar="ID=PATH",
                    help="use one picture for one weapon id: a path inside the pk3 files (needs --game) or a file on disk")
    a = ap.parse_args()
    os.makedirs(DEST, exist_ok=True)

    if a.list:
        if not a.game:
            sys.exit("--list needs --game")
        words = [w for ws in KEYWORDS.values() for w in ws]
        n = 0
        for p, e in pictures(a.game):
            low = e.lower()
            if a.all or any(w in low for w in words) or any(g in low for g in ("icon", "weapon")):
                print("%s :: %s" % (os.path.basename(p), e)); n += 1
        print("\n%d pictures listed. Names with the weapon's name (deagle, ump, ...) and 'icon' are the ones you want." % n)

    for item in a.set:
        wid, _, src = item.partition("=")
        if not wid.strip().isdigit() or not src:
            sys.exit("--set wants ID=PATH, e.g. --set 15=icons/deagle.tga")
        if os.path.isfile(src):
            raw = open(src, "rb").read()
        elif a.game:
            raw = read_entry(a.game, src)
        else:
            sys.exit("'%s' is not a file; for a path inside the pk3 files add --game" % src)
        to_plate(raw).save(os.path.join(DEST, wid.strip() + ".png"), optimize=True)
        print("weapon %s <- %s" % (wid, src))

    if a.extract:
        if not a.game:
            sys.exit("--extract needs --game")
        entries = list(pictures(a.game))
        got, missing = [], []
        for wid, words in KEYWORDS.items():
            ranked = sorted(((score(e, words), p, e) for p, e in entries), reverse=True)
            ranked = [r for r in ranked if r[0] > 0]
            target = os.path.join(DEST, "%d.png" % wid)
            if not a.force and not is_placeholder(target):
                print("%2d  keeping your existing icon" % wid); continue
            if not ranked:
                missing.append(wid); continue
            s, p, e = ranked[0]
            print("%2d  %-28s <- %s :: %s" % (wid, "", os.path.basename(p), e))
            if not a.dry_run:
                with zipfile.ZipFile(p) as z:
                    to_plate(z.read(e)).save(target, optimize=True)
            got.append(wid)
        print("\n%s %d icons%s." % ("would write" if a.dry_run else "wrote", len(got), ""))
        if missing:
            print("No picture found for weapon ids: %s -> use --list and --set ID=PATH for these." % ", ".join(map(str, missing)))
        print("Check the result in webroot/img/games/iourt43/weapons/ and correct wrong ones with --set.")

    if not (a.list or a.extract or a.set):
        ap.print_help()


if __name__ == "__main__":
    main()
