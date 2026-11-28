#!/usr/bin/env python3
"""
Generate ORIGINAL placeholder images for the Urban Terror 4.3 profile (config/games/iourt43.php).

Every weapon and map in the profile gets a simple labelled plate, so the stats pages never show broken images
before you have added the real weapon icons (see WEAPON_IMAGES.md). Existing files are NOT overwritten unless you
pass --force, so your own icons are safe.

    python3 bin/urt43-placeholders.py            # from the application root
    python3 bin/urt43-placeholders.py --force    # redo everything

Needs: python3, Pillow (pip install pillow) and php (to read the profile).
"""
import argparse, json, os, subprocess, sys

try:
    from PIL import Image, ImageDraw, ImageFont
    from PIL.PngImagePlugin import PngInfo
except ImportError:
    sys.exit("Pillow is missing: pip install pillow")

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, "webroot", "img", "games", "iourt43")
FONTS = ["/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
         "/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf",
         "/Library/Fonts/Arial Bold.ttf", "C:\\Windows\\Fonts\\arialbd.ttf"]

# colour per weapon family (id -> colour); anything else is grey
GROUPS = {
    "#3b6ea5": (14, 15, 39, 40, 42, 45),            # pistols
    "#a5603b": (16, 43),                            # shotguns
    "#3ba56b": (17, 18, 41, 44),                    # SMGs
    "#6b8e23": (19, 20, 30, 38, 36),                # rifles / LMG
    "#7a3ba5": (21, 28, 46),                        # snipers
    "#b8382e": (22, 25, 37),                        # explosives
    "#8a8a3b": (12, 13, 24),                        # melee
}
COLORS = {i: c for c, ids in GROUPS.items() for i in ids}


def font(size):
    for f in FONTS:
        if os.path.exists(f):
            return ImageFont.truetype(f, size)
    return ImageFont.load_default()


def fit(draw, text, max_w, start):
    for size in range(start, 7, -1):
        f = font(size)
        if draw.textlength(text, font=f) <= max_w:
            return f
    return font(8)


def plate(path, w, h, colour, title, sub=None):
    img = Image.new("RGBA", (w, h), (0, 0, 0, 0))
    d = ImageDraw.Draw(img)
    d.rounded_rectangle((0, 0, w - 1, h - 1), radius=6, fill="#1d1f23", outline=colour, width=2)
    d.rectangle((0, 0, w - 1, 5), fill=colour)
    f = fit(d, title, w - 12, 18 if w < 120 else 26)
    d.text((w / 2, h / 2 + (2 if sub else 4)), title, font=f, fill="#f2f2f2", anchor="mm")
    if sub:
        d.text((w / 2, h - 9), sub, font=font(10), fill="#9aa0a6", anchor="mm")
    os.makedirs(os.path.dirname(path), exist_ok=True)
    meta = PngInfo()
    meta.add_text("urt43", "placeholder")   # lets the extraction tools tell placeholders from your own pictures
    img.save(path, "PNG", optimize=True, pnginfo=meta)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--force", action="store_true", help="overwrite existing images")
    a = ap.parse_args()
    cfg = json.loads(subprocess.check_output(
        ["php", "-r", 'echo json_encode(include "%s/config/games/iourt43.php");' % ROOT]))
    made = kept = 0
    for section, w, h in (("weapons", 96, 48), ("maps", 240, 150)):
        base = os.path.join(OUT, section)
        entries = {"__default__": ["No image", "", "default.png"]}
        entries.update({k: v for k, v in cfg[section].items() if k != "image_path" and len(v) > 2 and v[2]})
        short = {"Team_Switch_Penalty": "Team switch", "mod_falling": "Falling"}
        done = set()
        for key, v in entries.items():
            path = os.path.join(base, os.path.basename(v[2]))
            if path in done:            # several keys can share default.png
                continue
            done.add(path)
            if os.path.exists(path) and not a.force:
                kept += 1
                continue
            colour = COLORS.get(int(key), "#5f6368") if section == "weapons" and key.isdigit() else "#5f6368"
            if section == "weapons":
                plate(path, w, h, colour, short.get(key, v[0]), "id %s" % key if key.isdigit() else None)
            else:
                plate(path, w, h, "#3b6ea5", v[0], key if key != "__default__" else None)
            made += 1
    print("created %d, kept %d existing, folder: %s" % (made, kept, OUT))


if __name__ == "__main__":
    main()
