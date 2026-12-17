"""
Munsifi brand geometry and type, shared by build.py.

The emblem (viewBox 0 0 120 120): a balance beam with a finial, two pans, an "M" whose pillars
are court columns and whose V is the pointer of the scale, standing on two court steps.
Text is converted to outlines with HarfBuzz so every SVG is self-contained (no font needed).
"""

from __future__ import annotations

from pathlib import Path

import uharfbuzz as hb
from fontTools.pens.svgPathPen import SVGPathPen

ROOT = Path(__file__).resolve().parent.parent
FONTS = ROOT / "fonts"

# Brand palettes: the presets in app/Services/Branding/BrandPalette.php (Admin, Settings, Branding).
_STEPS = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950]
PALETTES = {
    "green-gold": {"primary": ["#f4f7f5", "#e3ebe6", "#c8d6cd", "#9db3a5", "#6c8977", "#4a6a56", "#345442", "#264333", "#193426", "#0f2c1e", "#081a11"], "ivory": "#ffffff", "paper": "#f6f7f4"},
    "navy-gold": {"primary": ["#f2f5fa", "#e1e8f2", "#c3d0e3", "#97abc9", "#6580a9", "#45628d", "#344c72", "#283c5c", "#1b2b45", "#0f1e36", "#091325"], "ivory": "#faf8f3", "paper": "#f4f1e9"},
}
GOLD = {50: "#fbf7ec", 100: "#f4eacb", 200: "#e9d596", 300: "#dcbb5f", 400: "#cfa33b", 500: "#b8892b", 600: "#966a22", 700: "#774f1f"}


def palette(name: str) -> tuple[dict[int, str], str, str]:
    """(primary scale, ivory, paper) for a preset name."""
    p = PALETTES[name]
    return dict(zip(_STEPS, p["primary"])), p["ivory"], p["paper"]


NAVY, IVORY, PAPER = palette("navy-gold")


# --------------------------------------------------------------------------- emblem

def emblem_parts(variant: str = "full") -> list[str]:
    """SVG elements (no fill attribute) for the emblem in a 120 x 120 box.

    full    - beam, pans, M, two steps (logo, covers, large sizes)
    compact - beam, M, one step (app icon, avatars)
    tiny    - heavier beam and M only (favicons 16-48 px)
    """
    m = "M36 88 V42 H48 L60 61 L72 42 H84 V88 H73 V60 L60 80 L47 60 V88 Z"
    if variant == "tiny":
        return [
            '<rect x="14" y="18" width="92" height="12" rx="3"/>',
            "<path d=\"M26 104 V40 H46 L60 62 L74 40 H94 V104 H77 V70 L60 94 L43 70 V104 Z\"/>",
        ]
    parts = [
        '<circle cx="60" cy="15.5" r="5.2"/>',
        '<rect x="58" y="19" width="4" height="8"/>',
        # column capitals and bases on the pillars of the M
        '<rect x="33" y="38.5" width="15" height="4.5" rx="0.8"/>',
        '<rect x="72" y="38.5" width="15" height="4.5" rx="0.8"/>',
        '<rect x="33" y="85.5" width="16" height="4.5" rx="0.8"/>',
        '<rect x="71" y="85.5" width="16" height="4.5" rx="0.8"/>',
    ]
    if variant == "full":
        parts += [
            '<rect x="10" y="26" width="100" height="6" rx="3"/>',
            # left pan: two cords and a bowl
            '<path d="M18.4 31 L9.2 58 H11.8 L19 36.6 L26.2 58 H28.8 L19.6 31 Z"/>',
            '<path d="M6 59 H32 C31 66.5 26 71 19 71 C12 71 7 66.5 6 59 Z"/>',
            # right pan
            '<path d="M100.4 31 L91.2 58 H93.8 L101 36.6 L108.2 58 H110.8 L101.6 31 Z"/>',
            '<path d="M88 59 H114 C113 66.5 108 71 101 71 C94 71 89 66.5 88 59 Z"/>',
            f'<path d="{m}"/>',
            '<rect x="28" y="92" width="64" height="5" rx="1"/>',
            '<rect x="20" y="100" width="80" height="5" rx="1"/>',
        ]
    else:  # compact
        parts += [
            '<rect x="22" y="26" width="76" height="7" rx="3.5"/>',
            f'<path d="{m}"/>',
            '<rect x="26" y="93" width="68" height="6" rx="1.5"/>',
        ]
    return parts


def emblem_group(color: str, variant: str = "full", x: float = 0, y: float = 0, size: float = 120, opacity: float = 1) -> str:
    scale = size / 120
    op = f' opacity="{opacity}"' if opacity != 1 else ""
    return f'<g transform="translate({x:.2f} {y:.2f}) scale({scale:.5f})" fill="{color}"{op}>' + "".join(emblem_parts(variant)) + "</g>"


# --------------------------------------------------------------------------- text to outlines

_fonts: dict[str, tuple[hb.Font, int]] = {}


def _font(name: str) -> tuple[hb.Font, int]:
    if name not in _fonts:
        blob = hb.Blob.from_file_path(str(FONTS / name))
        face = hb.Face(blob)
        _fonts[name] = (hb.Font(face), face.upem)
    return _fonts[name]


def text_path(text: str, font: str, size: float, weight: int = 400, tracking: float = 0.0, direction: str = "ltr", features: dict | None = None) -> tuple[str, float, tuple[float, float, float, float]]:
    """Outlines for `text` at `size` px. Returns (path d with baseline at y=0, advance width, ink bbox x0 y0 x1 y1).

    tracking is in em (0.12 = 12% of the size between letters, Latin only).
    """
    hbfont, upem = _font(font)
    hbfont.set_variations({"wght": weight})
    buf = hb.Buffer()
    buf.add_str(text)
    buf.guess_segment_properties()
    if direction == "rtl":
        buf.direction = "rtl"
    hb.shape(hbfont, buf, features or {"kern": True, "liga": True})
    scale = size / upem
    pen_x = 0.0
    out: list[str] = []
    box = [1e9, 1e9, -1e9, -1e9]
    infos, positions = buf.glyph_infos, buf.glyph_positions
    for i, (info, pos) in enumerate(zip(infos, positions)):
        pen = SVGPathPen(None)
        hbfont.draw_glyph_with_pen(info.codepoint, pen)
        d = pen.getCommands()
        if d:
            gx = pen_x + pos.x_offset * scale
            gy = -pos.y_offset * scale
            out.append(_transform(d, scale, gx, gy))
            ext = hbfont.get_glyph_extents(info.codepoint)
            if ext and ext.width:
                x0 = gx + ext.x_bearing * scale
                y0 = gy - ext.y_bearing * scale
                x1 = x0 + ext.width * scale
                y1 = y0 - ext.height * scale
                box = [min(box[0], x0), min(box[1], y0), max(box[2], x1), max(box[3], y1)]
        pen_x += pos.x_advance * scale + (tracking * size if direction == "ltr" and i < len(infos) - 1 else 0)
    return " ".join(out), pen_x, tuple(box)


def _transform(d: str, scale: float, dx: float, dy: float) -> str:
    """Scales font-unit path commands (y up) to pixels (y down) and moves them by (dx, dy)."""
    import re

    tokens = re.findall(r"[MLHVQCZmlhvqcz]|-?\d*\.?\d+(?:e-?\d+)?", d)
    res: list[str] = []
    nums: list[float] = []
    cmd = ""

    def flush() -> None:
        if not cmd:
            return
        if cmd == "H":
            res.append("H" + " ".join(f"{n * scale + dx:.2f}" for n in nums))
            return
        if cmd == "V":
            res.append("V" + " ".join(f"{-n * scale + dy:.2f}" for n in nums))
            return
        pts = []
        for j in range(0, len(nums), 2):
            pts.append(f"{nums[j] * scale + dx:.2f} {-nums[j + 1] * scale + dy:.2f}")
        res.append(cmd + " ".join(pts))

    for tok in tokens:
        if tok.isalpha():
            flush()
            cmd, nums = tok, []
            if tok in "Zz":
                res.append("Z")
                cmd = ""
        else:
            nums.append(float(tok))
    flush()
    return "".join(res)


# --------------------------------------------------------------------------- lockups

WORD_FONT = "CormorantGaramond[wght].ttf"
SANS_FONT = "Inter[opsz,wght].ttf"
URDU_FONT = "NotoNastaliqUrdu[wght].ttf"


class Text:
    """Outlined text: path data with the baseline at y=0 and its ink box."""

    def __init__(self, text: str, font: str, size: float, weight: int = 400, tracking: float = 0.0, direction: str = "ltr"):
        self.d, self.advance, self.box = text_path(text, font, size, weight, tracking, direction)

    @property
    def width(self) -> float:
        return self.box[2] - self.box[0]

    @property
    def height(self) -> float:
        return self.box[3] - self.box[1]

    def at(self, left: float, top: float, fill: str) -> str:
        """Places the ink box's top-left corner at (left, top)."""
        return f'<path transform="translate({left - self.box[0]:.2f} {top - self.box[1]:.2f})" fill="{fill}" d="{self.d}"/>'


def word(size: float) -> Text:
    return Text("MUNSIFI", WORD_FONT, size, weight=700, tracking=0.14)


def serif(text: str, size: float, weight: int = 700) -> Text:
    return Text(text, WORD_FONT, size, weight=weight, tracking=0.0)


def sans(text: str, size: float, weight: int = 500, tracking: float = 0.0) -> Text:
    return Text(text, SANS_FONT, size, weight=weight, tracking=tracking)


def sans_fit(text: str, size: float, width: float, weight: int = 600) -> Text:
    """Sans caps tracked so the ink spans exactly `width`."""
    base = sans(text, size, weight)
    gaps = max(len(text) - 1, 1)
    return sans(text, size, weight, tracking=max((width - base.width) / (gaps * size), 0))


def urdu(text: str, size: float, weight: int = 600) -> Text:
    return Text(text, URDU_FONT, size, weight=weight, direction="rtl")


# Tight ink boxes of the emblem variants in the 120 box: (x0, y0, x1, y1).
EMBLEM_BOX = {"full": (6, 10.3, 114, 105), "compact": (22, 10.3, 98, 99), "tiny": (14, 18, 106, 104)}


def emblem_fit(fill: str, variant: str, left: float, top: float, height: float, opacity: float = 1) -> tuple[str, float]:
    """Emblem whose ink box starts at (left, top) and is `height` tall. Returns (svg, ink width)."""
    x0, y0, x1, y1 = EMBLEM_BOX[variant]
    s = height / (y1 - y0)
    return emblem_group(fill, variant, left - x0 * s, top - y0 * s, 120 * s, opacity), (x1 - x0) * s
