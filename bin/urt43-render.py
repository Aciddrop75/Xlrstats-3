#!/usr/bin/env python3
"""
Render textured ("skinned") weapon pictures from YOUR OWN Urban Terror 4.3.4 installation.

Urban Terror's models and textures belong to Frozen Sand and may not be redistributed without their permission, so
nothing of the game is shipped in this package: you run this tool on a copy of the game you have installed, for use on
your own stats site. See WEAPON_IMAGES.md.

What it does: it reads the weapon models (.md3) and their textures from the game's .pk3 files (plain zip archives in
the "q3ut4" folder), draws each model from the side with its texture and light shading, and saves a picture with a
transparent background as webroot/img/games/iourt43/weapons/<id>.png. Every weapon gets the same angle, light and
framing, so the set looks consistent. It uses only Python, Pillow and numpy (no 3D card needed).

Use it in this order:

  1. py bin\\urt43-render.py --game "C:\\path\\to\\q3ut4" --list
        prints the weapon models (.md3) found in the game
  2. py bin\\urt43-render.py --game "C:\\path\\to\\q3ut4" --render --dry-run
        shows which model and texture would be used for each weapon id (with the next best candidates)
  3. py bin\\urt43-render.py --game "C:\\path\\to\\q3ut4" --render --sheet preview.png
        renders all weapons; preview.png is a contact sheet to check them at a glance
  4. Fix single weapons. Pick the model by the exact path from step 1, and adjust the view if needed:
        py bin\\urt43-render.py --game ... --set 15=models/weapons2/some/deagle.md3 --yaw 30
        py bin\\urt43-render.py --game ... --set 15=models/weapons2/some/deagle.md3 --tex 15=models/weapons2/some/deagle.tga

View options (apply to everything rendered in that run): --yaw (turn the weapon, default 20), --pitch (tilt the
muzzle up/down, default 6), --roll, --flip (mirror, if the muzzle points the wrong way), --flipv (texture upside
down), --size WxH (default 128x64), --only 15,43 (render only these ids).

Renders REPLACE existing pictures of the weapons they render (use --only to limit that).
"""
import argparse, glob, io, math, os, re, struct, sys, zipfile

try:
    import numpy as np
    from PIL import Image
except ImportError:
    sys.exit("numpy and Pillow are needed: pip install numpy pillow")

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DEST = os.path.join(ROOT, "webroot", "img", "games", "iourt43", "weapons")
EXTS = (".tga", ".jpg", ".jpeg", ".png")

# weapon id -> words that normally appear in the model path of that weapon
KEYWORDS = {
    12: ["knife"], 13: ["knife"], 14: ["beretta", "92"], 15: ["deagle", "eagle", "desert"],
    16: ["spas"], 17: ["ump"], 18: ["mp5"], 19: ["lr300", "lr-300", "lr_300"], 20: ["g36"],
    21: ["psg"], 22: ["hk69", "hk_69", "launcher"], 25: ["hegren", "he_gren", "grenade"],
    28: ["sr8", "sr-8"], 30: ["ak103", "ak-103", "ak_103"], 36: ["negev"], 38: ["m4"],
    39: ["glock"], 40: ["colt", "1911"], 41: ["mac11", "mac-11", "mac_11"], 42: ["frf1", "fr-f1", "fr_f1"],
    43: ["benelli"], 44: ["p90"], 45: ["magnum"], 46: ["tod50", "tod-50", "tod_50", "tod"],
}
BAD = ("flash", "muzzle", "shell", "bullet", "casing", "clip", "mag_", "hand", "arm", "pickup_", "icon", "player",
       "head", "body", "legs", "upper", "lower", "ammo", "brass", "scope_lens")
GOOD = ("weapon",)


# ----------------------------------------------------------------------------------------------- game files
class Files:
    """All files of the game: pk3 archives in alphabetical order (later ones win, as in the game) and loose files."""

    def __init__(self, game):
        self.game = game
        self.index = {}  # lower-case path -> (archive or None, real name)
        pk3 = sorted(glob.glob(os.path.join(game, "*.pk3")), key=lambda p: os.path.basename(p).lower())
        for p in pk3:
            try:
                with zipfile.ZipFile(p) as z:
                    for n in z.namelist():
                        if not n.endswith("/"):
                            self.index[n.replace("\\", "/").lower()] = (p, n)
            except zipfile.BadZipFile:
                print("skipping unreadable archive", p, file=sys.stderr)
        for sub in ("models", "textures", "scripts", "gfx"):
            base = os.path.join(game, sub)
            for dp, _, fs in os.walk(base):
                for f in fs:
                    full = os.path.join(dp, f)
                    rel = os.path.relpath(full, game).replace("\\", "/")
                    self.index[rel.lower()] = (None, full)
        if not self.index:
            sys.exit("No game files found in %s - point --game at the 'q3ut4' folder of your install." % game)
        self._shaders = None

    def read(self, path):
        a, n = self.index[path.replace("\\", "/").lower()]
        if a is None:
            return open(n, "rb").read()
        with zipfile.ZipFile(a) as z:
            return z.read(n)

    def has(self, path):
        return path.replace("\\", "/").lower() in self.index

    def find_image(self, name):
        """name with or without extension (the game tries .tga, .jpg ... whatever the extension says)"""
        name = name.replace("\\", "/").lower().lstrip("/")
        stem = os.path.splitext(name)[0] if name.endswith(EXTS) else name
        for e in EXTS:
            if stem + e in self.index:
                return stem + e
        return None

    def models(self):
        return sorted(k for k in self.index if k.endswith(".md3"))

    def shaders(self):
        """shader name -> path of its first texture map (read lazily from scripts/*.shader)"""
        if self._shaders is not None:
            return self._shaders
        out = {}
        for k in sorted(self.index):
            if not (k.startswith("scripts/") and k.endswith(".shader")):
                continue
            try:
                text = self.read(k).decode("latin-1")
            except Exception:
                continue
            text = re.sub(r"/\*.*?\*/", " ", text, flags=re.S)
            text = re.sub(r"//[^\n]*", " ", text)
            for m in re.finditer(r"(?m)^\s*([^\s{}]+)\s*\{(.*?)^\s*\}\s*$", text, flags=re.S):
                name, body = m.group(1).lower(), m.group(2)
                mm = re.search(r"(?mi)^\s*(?:map|clampmap)\s+(\S+)", body) or \
                     re.search(r"(?mi)^\s*animmap\s+\S+\s+(\S+)", body)
                if mm and not mm.group(1).startswith("$"):
                    out.setdefault(name, mm.group(1))
        self._shaders = out
        return out


# ----------------------------------------------------------------------------------------------- MD3 model
def cstr(b):
    return b.split(b"\0")[0].decode("latin-1")


def read_md3(raw):
    """-> list of surfaces: dict(name, shader, tris (n,3), st (v,2), pos (v,3), nrm (v,3)) of the first frame"""
    if raw[:4] != b"IDP3":
        raise ValueError("not an MD3 model")
    _, ver, _, _, nframes, _, nsurf, _, _, _, ofs_surf, _ = struct.unpack_from("<4si64s9i", raw, 0)
    surfaces, ofs = [], ofs_surf
    for _ in range(nsurf):
        (_, name, _, nfr, nsh, nv, nt, o_tri, o_sh, o_st, o_xyz, o_end) = struct.unpack_from("<4s64s10i", raw, ofs)
        tris = np.frombuffer(raw, "<i4", nt * 3, ofs + o_tri).reshape(-1, 3).astype(np.int64)
        st = np.frombuffer(raw, "<f4", nv * 2, ofs + o_st).reshape(-1, 2).astype(np.float64)
        xyz = np.frombuffer(raw, "<i2", nv * 4, ofs + o_xyz).reshape(-1, 4)
        pos = xyz[:, :3].astype(np.float64) / 64.0
        n = xyz[:, 3].astype(np.uint16)
        lat = ((n >> 8) & 255) * (2 * math.pi / 255)
        lng = (n & 255) * (2 * math.pi / 255)
        nrm = np.stack([np.cos(lat) * np.sin(lng), np.sin(lat) * np.sin(lng), np.cos(lng)], axis=1)
        shader = cstr(raw[ofs + o_sh: ofs + o_sh + 64]) if nsh > 0 else ""
        surfaces.append(dict(name=cstr(name), shader=shader, tris=tris, st=st, pos=pos, nrm=nrm))
        ofs += o_end
    return surfaces


# ----------------------------------------------------------------------------------------------- textures
def load_image(files, path):
    try:
        im = Image.open(io.BytesIO(files.read(path))).convert("RGB")
        return np.asarray(im, dtype=np.float64) / 255.0
    except Exception as e:
        print("  cannot read texture %s (%s)" % (path, e), file=sys.stderr)
        return None


def skin_map(files, model_path):
    """surface name -> texture, from .skin files next to the model (surfacename,texturepath)"""
    out, folder = {}, model_path.rsplit("/", 1)[0] + "/"
    for k in sorted(files.index):
        if k.startswith(folder) and k.endswith(".skin") and "/" not in k[len(folder):]:
            for line in files.read(k).decode("latin-1").splitlines():
                if "," in line:
                    s, t = line.split(",", 1)
                    if t.strip() and not t.strip().startswith("*"):
                        out.setdefault(s.strip().lower(), t.strip())
    return out


def find_texture(files, model_path, surf, override=None):
    """-> (texture path or None, how it was found)"""
    if override:
        p = files.find_image(override) if not os.path.isfile(override) else override
        return (p, "given") if p else (None, "given texture not found")
    folder = model_path.rsplit("/", 1)[0] + "/"
    cands = []
    sh = surf["shader"].replace("\\", "/")
    if sh:
        cands.append(("shader name", sh))
        mapped = files.shaders().get(os.path.splitext(sh)[0].lower()) or files.shaders().get(sh.lower())
        if mapped:
            cands.append(("shader script", mapped))
    sk = skin_map(files, model_path).get(surf["name"].lower())
    if sk:
        cands.append(("skin file", sk))
    for why, c in cands:
        p = files.find_image(c)
        if p:
            return p, why
    # last try: a picture in the model's folder named like the surface or the model
    base = os.path.splitext(os.path.basename(model_path))[0]
    for key in (surf["name"].lower(), base):
        for k in sorted(files.index):
            if k.startswith(folder) and k.endswith(EXTS) and key and key in os.path.basename(k):
                return k, "same folder"
    return None, "no texture found (grey)"


# ----------------------------------------------------------------------------------------------- renderer
def rot(yaw, pitch, roll):
    y, p, r = map(math.radians, (yaw, pitch, roll))
    rz = np.array([[math.cos(y), -math.sin(y), 0], [math.sin(y), math.cos(y), 0], [0, 0, 1]])
    ry = np.array([[math.cos(p), 0, math.sin(p)], [0, 1, 0], [-math.sin(p), 0, math.cos(p)]])
    rx = np.array([[1, 0, 0], [0, math.cos(r), -math.sin(r)], [0, math.sin(r), math.cos(r)]])
    return rx @ ry @ rz


def render(parts, size, yaw=20.0, pitch=6.0, roll=0.0, flip=False, flipv=False, ss=4):
    """parts: list of (surface, texture array or None). Camera looks along +y, x is right, z is up."""
    W, H = size[0] * ss, size[1] * ss
    R = rot(yaw, pitch, roll)
    allv = np.concatenate([s["pos"] for s, _ in parts]) @ R.T
    if flip:
        allv[:, 0] = -allv[:, 0]
    mn, mx = allv.min(axis=0), allv.max(axis=0)
    margin = 2 * ss
    scale = min((W - 2 * margin) / max(mx[0] - mn[0], 1e-6), (H - 2 * margin) / max(mx[2] - mn[2], 1e-6))
    cx, cz = (mn[0] + mx[0]) / 2, (mn[2] + mx[2]) / 2
    light = np.array([-0.4, -0.7, 0.6])            # from upper left, towards the camera (camera is at -y)
    light /= np.linalg.norm(light)
    zbuf = np.full((H, W), np.inf)
    rgb = np.zeros((H, W, 3))
    cov = np.zeros((H, W), dtype=bool)
    for surf, tex in parts:
        v = surf["pos"] @ R.T
        n = surf["nrm"] @ R.T
        if flip:
            v[:, 0] = -v[:, 0]
            n[:, 0] = -n[:, 0]
        sx = (v[:, 0] - cx) * scale + W / 2
        sy = H / 2 - (v[:, 2] - cz) * scale
        d = v[:, 1]
        uv = surf["st"].copy()
        if flipv:
            uv[:, 1] = 1 - uv[:, 1]
        for a, b, c in surf["tris"]:
            x0, x1, x2 = sx[a], sx[b], sx[c]
            y0, y1, y2 = sy[a], sy[b], sy[c]
            den = (y1 - y2) * (x0 - x2) + (x2 - x1) * (y0 - y2)
            if abs(den) < 1e-9:
                continue
            xa, xb = max(int(math.floor(min(x0, x1, x2))), 0), min(int(math.ceil(max(x0, x1, x2))), W - 1)
            ya, yb = max(int(math.floor(min(y0, y1, y2))), 0), min(int(math.ceil(max(y0, y1, y2))), H - 1)
            if xa > xb or ya > yb:
                continue
            X, Y = np.meshgrid(np.arange(xa, xb + 1) + 0.5, np.arange(ya, yb + 1) + 0.5)
            w0 = ((y1 - y2) * (X - x2) + (x2 - x1) * (Y - y2)) / den
            w1 = ((y2 - y0) * (X - x2) + (x0 - x2) * (Y - y2)) / den
            w2 = 1 - w0 - w1
            m = (w0 >= -1e-6) & (w1 >= -1e-6) & (w2 >= -1e-6)
            if not m.any():
                continue
            z = w0 * d[a] + w1 * d[b] + w2 * d[c]
            zb = zbuf[ya:yb + 1, xa:xb + 1]
            m &= z < zb
            if not m.any():
                continue
            zb[m] = z[m]
            ww = np.stack([w0[m], w1[m], w2[m]], axis=1)
            nn = ww @ np.stack([n[a], n[b], n[c]])
            nn /= np.maximum(np.linalg.norm(nn, axis=1, keepdims=True), 1e-9)
            nn[nn[:, 1] > 0] *= -1                       # two sided: make the normal face the camera
            shade = 0.42 + 0.58 * np.clip(nn @ light, 0, 1)
            if tex is not None:
                t = ww @ np.stack([uv[a], uv[b], uv[c]])
                h, w, _ = tex.shape
                col = tex[(np.mod(t[:, 1], 1.0) * h).astype(int) % h, (np.mod(t[:, 0], 1.0) * w).astype(int) % w]
            else:
                col = np.full((len(ww), 3), 0.62)
            sub = rgb[ya:yb + 1, xa:xb + 1]
            sub[m] = np.clip(col * shade[:, None], 0, 1)
            cov[ya:yb + 1, xa:xb + 1][m] = True
    # box filter down to the final size, colours weighted by coverage so edges do not darken
    c = cov.reshape(size[1], ss, size[0], ss).mean(axis=(1, 3))
    s = (rgb * cov[..., None]).reshape(size[1], ss, size[0], ss, 3).sum(axis=(1, 3))
    cnt = np.maximum(cov.reshape(size[1], ss, size[0], ss).sum(axis=(1, 3)), 1)
    out = np.dstack([s / cnt[..., None], c])
    return Image.fromarray((np.clip(out, 0, 1) * 255 + 0.5).astype(np.uint8), "RGBA")


# ----------------------------------------------------------------------------------------------- choosing models
def model_score(path, words):
    low = path.lower()
    base = os.path.basename(low)
    if not any(w in low for w in words):
        return -1
    s = 1 + 3 * any(w in base for w in words) + 2 * sum(g in low for g in GOOD)
    s -= 3 * sum(b in base for b in BAD)
    return s


def candidates(files, wid):
    ranked = sorted(((model_score(m, KEYWORDS[wid]), -len(m), m) for m in files.models()), reverse=True)
    return [(s, m) for s, _, m in ranked if s > 0]


def prepare(files, model_path, tex_override=None):
    surfaces = read_md3(files.read(model_path))
    parts, info = [], []
    for sf in surfaces:
        if sf["name"].lower().startswith(("tag_",)) or len(sf["tris"]) == 0:
            continue
        tp, why = find_texture(files, model_path, sf, tex_override)
        tex = None
        if tp:
            tex = load_image(files, tp) if files.has(tp) else np.asarray(Image.open(tp).convert("RGB"), dtype=np.float64) / 255
        parts.append((sf, tex))
        info.append("%s: %s (%s)" % (sf["name"], tp or "-", why))
    return parts, info


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--game", help="your Urban Terror 'q3ut4' folder (contains the .pk3 files)")
    ap.add_argument("--list", action="store_true", help="list the weapon models (.md3) of the game")
    ap.add_argument("--all", action="store_true", help="with --list: list every .md3 model")
    ap.add_argument("--render", action="store_true", help="render a picture for every weapon id")
    ap.add_argument("--dry-run", action="store_true", help="with --render: only show the choices")
    ap.add_argument("--set", action="append", default=[], metavar="ID=MODEL", help="model for one weapon id (path inside the game, or a file)")
    ap.add_argument("--tex", action="append", default=[], metavar="ID=TEXTURE", help="texture for one weapon id (all its surfaces)")
    ap.add_argument("--only", help="comma separated weapon ids to render, e.g. 15,43")
    ap.add_argument("--size", default="128x64", help="picture size, default 128x64")
    ap.add_argument("--yaw", type=float, default=20.0)
    ap.add_argument("--pitch", type=float, default=6.0)
    ap.add_argument("--roll", type=float, default=0.0)
    ap.add_argument("--flip", action="store_true", help="mirror left/right (muzzle to the other side)")
    ap.add_argument("--flipv", action="store_true", help="turn the texture upside down")
    ap.add_argument("--sheet", metavar="FILE.png", help="also write a contact sheet of everything rendered")
    a = ap.parse_args()
    if not (a.list or a.render or a.set):
        ap.print_help()
        return
    if not a.game:
        sys.exit("--game is needed")
    m = re.fullmatch(r"(\d+)[xX](\d+)", a.size)
    if not m:
        sys.exit("--size wants WIDTHxHEIGHT, e.g. 128x64")
    size = (int(m.group(1)), int(m.group(2)))
    files = Files(a.game)
    os.makedirs(DEST, exist_ok=True)

    if a.list:
        words = [w for ws in KEYWORDS.values() for w in ws]
        n = 0
        for mdl in files.models():
            if a.all or "weapon" in mdl or any(w in mdl for w in words):
                print(mdl); n += 1
        print("\n%d models listed. The weapon's own model has its name in the file name (deagle, ump45, ...)." % n)

    chosen = {}
    for item in a.set:
        wid, _, p = item.partition("=")
        if not wid.strip().isdigit() or not p:
            sys.exit("--set wants ID=MODEL, e.g. --set 15=models/weapons2/de/de.md3")
        chosen[int(wid)] = p
    texov = {}
    for item in a.tex:
        wid, _, p = item.partition("=")
        if not wid.strip().isdigit() or not p:
            sys.exit("--tex wants ID=TEXTURE")
        texov[int(wid)] = p

    if a.render:
        for wid in KEYWORDS:
            if wid not in chosen:
                c = candidates(files, wid)
                if c:
                    chosen[wid] = c[0][1]
                    if a.dry_run and len(c) > 1:
                        print("%2d  other candidates: %s" % (wid, ", ".join(x[1] for x in c[1:4])))
                else:
                    print("%2d  no model found -> use --list and --set %d=PATH" % (wid, wid))
    if a.only:
        keep = {int(x) for x in a.only.split(",") if x.strip().isdigit()}
        chosen = {k: v for k, v in chosen.items() if k in keep}

    made = []
    for wid, mp in sorted(chosen.items()):
        try:
            if os.path.isfile(mp):
                files.index[mp.replace("\\", "/").lower()] = (None, mp)
                mp = mp.replace("\\", "/").lower()
            elif not files.has(mp):
                print("%2d  model '%s' not found in the game files" % (wid, mp)); continue
            else:
                mp = mp.replace("\\", "/").lower()
            parts, info = prepare(files, mp, texov.get(wid))
            print("%2d  %s" % (wid, mp))
            for i in info:
                print("      " + i)
            if a.dry_run or not parts:
                continue
            img = render(parts, size, a.yaw, a.pitch, a.roll, a.flip, a.flipv)
            img.save(os.path.join(DEST, "%d.png" % wid), optimize=True)
            made.append((wid, img))
        except Exception as e:
            print("%2d  failed: %s" % (wid, e))
    if made:
        print("\nwrote %d pictures to %s" % (len(made), DEST))
        if a.sheet:
            cols = 4
            rows = (len(made) + cols - 1) // cols
            sheet = Image.new("RGBA", (cols * (size[0] + 10) + 10, rows * (size[1] + 24) + 10), (60, 62, 66, 255))
            from PIL import ImageDraw
            d = ImageDraw.Draw(sheet)
            for i, (wid, img) in enumerate(made):
                x, y = 10 + (i % cols) * (size[0] + 10), 10 + (i // cols) * (size[1] + 24)
                sheet.alpha_composite(img, (x, y))
                d.text((x, y + size[1] + 4), "id %d" % wid, fill=(220, 220, 220, 255))
            sheet.save(a.sheet)
            print("contact sheet:", a.sheet)
        print("Check them; if one is wrong use --set / --tex / --yaw / --flip for that weapon (see --help).")


if __name__ == "__main__":
    main()
