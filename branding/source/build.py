"""
Builds every Munsifi brand asset into branding/ from brand.py: logos, favicons, app icons,
social profile pictures and covers, and Open Graph images.

    python build.py                    # live theme: forest green and gold
    python build.py --palette navy-gold --out ../navy-gold

Needs: uharfbuzz, fonttools, pillow (pip) and Google Chrome (renders SVG to PNG).
"""

from __future__ import annotations

import argparse
import json
import shutil
import subprocess
import tempfile
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

from PIL import Image

from brand import GOLD, emblem_fit, palette, sans, sans_fit, serif, urdu, word

CHROME = "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
HERE = Path(__file__).resolve().parent

EN_TAGLINE = "LEGAL PRACTICE PLATFORM"
UR_NAME = "منصفی"
EN_LINE = "Every case. Every hearing. In order."
UR_LINE = "ہر مقدمہ، ہر پیشی، ترتیب سے"
EN_SUB = "Case diary, hearings, clients and court reminders for Pakistan's advocates and law firms."
UR_SUB = "پاکستان کے وکلاء اور لا فرمز کے لیے کیس ڈائری، پیشیاں، کلائنٹس اور یاددہانیاں"


class Builder:
    def __init__(self, palette_name: str, out: Path):
        self.P, self.ivory, self.paper = palette(palette_name)
        self.name = palette_name
        self.out = out
        self.jobs: list[tuple[str, Path, int, int, bool]] = []
        self.tmp = Path(tempfile.mkdtemp(prefix="munsifi-"))

    # ------------------------------------------------------------------ helpers

    def defs(self) -> str:
        return (
            "<defs>"
            f'<linearGradient id="goldE" gradientUnits="userSpaceOnUse" x1="0" y1="8" x2="0" y2="106"><stop offset="0" stop-color="{GOLD[300]}"/><stop offset=".55" stop-color="{GOLD[400]}"/><stop offset="1" stop-color="{GOLD[500]}"/></linearGradient>'
            f'<linearGradient id="goldT" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{GOLD[200]}"/><stop offset="1" stop-color="{GOLD[400]}"/></linearGradient>'
            f'<linearGradient id="bg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="{self.P[950]}"/><stop offset=".6" stop-color="{self.P[900]}"/><stop offset="1" stop-color="{self.P[800]}"/></linearGradient>'
            f'<radialGradient id="glow" cx=".5" cy=".38" r=".75"><stop offset="0" stop-color="{self.P[800]}"/><stop offset=".7" stop-color="{self.P[900]}"/><stop offset="1" stop-color="{self.P[950]}"/></radialGradient>'
            f'<linearGradient id="rule" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="{GOLD[400]}" stop-opacity="0"/><stop offset=".2" stop-color="{GOLD[400]}"/><stop offset=".8" stop-color="{GOLD[400]}"/><stop offset="1" stop-color="{GOLD[400]}" stop-opacity="0"/></linearGradient>'
            "</defs>"
        )

    def svg(self, w: float, h: float, body: str) -> str:
        return f'<svg xmlns="http://www.w3.org/2000/svg" width="{w:.0f}" height="{h:.0f}" viewBox="0 0 {w:.2f} {h:.2f}">{self.defs()}{body}</svg>'

    def save_svg(self, rel: str, w: float, h: float, body: str) -> str:
        doc = self.svg(w, h, body)
        path = self.out / rel
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(doc)
        return doc

    def png(self, rel: str, w: int, h: int, body: str, vw: float | None = None, vh: float | None = None, transparent: bool = False) -> None:
        """Queues a PNG render of `body` (drawn in a vw x vh box) at w x h pixels."""
        vw, vh = vw or w, vh or h
        doc = f'<svg xmlns="http://www.w3.org/2000/svg" width="{w}" height="{h}" viewBox="0 0 {vw:.2f} {vh:.2f}" preserveAspectRatio="xMidYMid meet">{self.defs()}{body}</svg>'
        self.jobs.append((doc, self.out / rel, w, h, transparent))

    def render_all(self) -> None:
        def run(job: tuple[str, Path, int, int, bool]) -> None:
            doc, target, w, h, transparent = job
            target.parent.mkdir(parents=True, exist_ok=True)
            html = self.tmp / (target.name + ".html")
            bg = "transparent" if transparent else "#ffffff"
            html.write_text(f'<!doctype html><html><head><meta charset="utf-8"><style>html,body{{margin:0;padding:0;background:{bg};overflow:hidden}}svg{{display:block}}</style></head><body>{doc}</body></html>')
            shot = self.tmp / (target.name + ".shot.png")
            args = [CHROME, "--headless=new", "--disable-gpu", "--hide-scrollbars", "--force-device-scale-factor=1", f"--window-size={w},{h}", f"--screenshot={shot}"]
            if transparent:
                args.append("--default-background-color=00000000")
            subprocess.run(args + [html.as_uri()], check=True, capture_output=True, timeout=90)
            image = Image.open(shot)
            image = image.convert("RGBA") if transparent else image.convert("RGB")
            if image.size != (w, h):
                image = image.crop((0, 0, w, h))
            image.save(target, optimize=True)

        with ThreadPoolExecutor(max_workers=6) as pool:
            list(pool.map(run, self.jobs))
        self.jobs.clear()

    # ------------------------------------------------------------------ lockups

    def horizontal(self, mark: str, ink: str, tag: str, accent: str, bilingual: bool = False, tagline: bool = True) -> tuple[str, float, float]:
        """Emblem + MUNSIFI (+ tagline) (+ gold rule + منصفی). Returns (svg, width, height)."""
        eh = 200.0
        emblem, ew = emblem_fit(mark, "full", 0, 0, eh)
        w = word(152)
        gap = 54
        parts = [emblem]
        if tagline:
            t = sans_fit(EN_TAGLINE, 27, w.width, 600)
            block = w.height + 28 + t.height
            top = (eh - block) / 2
            parts += [w.at(ew + gap, top, ink), t.at(ew + gap, top + w.height + 28, tag)]
        else:
            top = (eh - w.height) / 2
            parts.append(w.at(ew + gap, top, ink))
        width = ew + gap + w.width
        if bilingual:
            rx = width + 52
            parts.append(f'<rect x="{rx:.2f}" y="{eh * 0.16:.2f}" width="2.4" height="{eh * 0.68:.2f}" fill="{accent}"/>')
            base = urdu(UR_NAME, 100)
            u = urdu(UR_NAME, 100 * (eh * 0.86) / base.height)
            parts.append(u.at(rx + 54, (eh - u.height) / 2, accent))
            width = rx + 54 + u.width
        return "".join(parts), width, eh

    def stacked(self, mark: str, ink: str, tag: str, accent: str, bilingual: bool = True) -> tuple[str, float, float]:
        eh = 230.0
        w = word(132)
        t = sans_fit(EN_TAGLINE, 25, w.width, 600)
        u = urdu(UR_NAME, 100)
        u = urdu(UR_NAME, 100 * 120 / u.height)
        width = max(w.width, u.width)
        _, ew = emblem_fit(mark, "full", 0, 0, eh)
        emblem, _ = emblem_fit(mark, "full", (width - ew) / 2, 0, eh)
        y = eh + 56
        parts = [emblem, w.at((width - w.width) / 2, y, ink)]
        y += w.height + 26
        parts.append(t.at((width - t.width) / 2, y, tag))
        y += t.height
        if bilingual:
            y += 34
            parts.append(u.at((width - u.width) / 2, y, accent))
            y += u.height
        return "".join(parts), width, y

    @staticmethod
    def place(content: tuple[str, float, float], cx: float, top: float, width: float) -> tuple[str, float]:
        """Scales a lockup to `width`, centred on cx. Returns (svg, scaled height)."""
        svg, w, h = content
        s = width / w
        return f'<g transform="translate({cx - width / 2:.2f} {top:.2f}) scale({s:.5f})">{svg}</g>', h * s

    @staticmethod
    def place_left(content: tuple[str, float, float], left: float, top: float, width: float) -> tuple[str, float]:
        svg, w, h = content
        s = width / w
        return f'<g transform="translate({left:.2f} {top:.2f}) scale({s:.5f})">{svg}</g>', h * s

    def dark_canvas(self, w: float, h: float, ghost: str = "right", lines: bool = True) -> str:
        P = self.P
        out = [f'<rect width="{w}" height="{h}" fill="url(#bg)"/>']
        if lines:
            step = max(h / 13, 26)
            y = step
            rows = []
            while y < h:
                rows.append(f'<rect x="0" y="{y:.1f}" width="{w}" height="1" fill="{P[800]}" opacity=".55"/>')
                y += step
            out += rows
        gh = h * 1.12
        if ghost == "right":
            g, gw = emblem_fit(P[800], "full", 0, 0, gh)
            out.append(f'<g opacity=".7">{emblem_fit(P[800], "full", w - gw * 0.78, h * 0.14, gh)[0]}</g>')
        elif ghost == "left":
            g, gw = emblem_fit(P[800], "full", 0, 0, gh)
            out.append(f'<g opacity=".7">{emblem_fit(P[800], "full", -gw * 0.22, h * 0.14, gh)[0]}</g>')
        elif ghost == "center":
            g, gw = emblem_fit(P[800], "full", 0, 0, h * 0.9)
            out.append(f'<g opacity=".55">{emblem_fit(P[800], "full", (w - gw) / 2, h * 0.05, h * 0.9)[0]}</g>')
        band = max(h * 0.008, 3)
        out.append(f'<rect x="0" y="0" width="{w}" height="{band:.1f}" fill="url(#rule)"/>')
        out.append(f'<rect x="0" y="{h - band:.1f}" width="{w}" height="{band:.1f}" fill="url(#rule)"/>')
        return "".join(out)

    def light_canvas(self, w: float, h: float) -> str:
        P = self.P
        out = [f'<rect width="{w}" height="{h}" fill="{self.ivory}"/>', f'<rect x="{w * 0.04:.1f}" y="{h * 0.03:.1f}" width="{w * 0.92:.1f}" height="{h * 0.94:.1f}" fill="{self.paper}"/>']
        step = max(h / 16, 26)
        y = h * 0.03 + step
        while y < h * 0.97:
            out.append(f'<rect x="{w * 0.04:.1f}" y="{y:.1f}" width="{w * 0.92:.1f}" height="1" fill="{P[100]}"/>')
            y += step
        out.append(f'<rect x="{w * 0.04 + 46:.1f}" y="{h * 0.03:.1f}" width="2" height="{h * 0.94:.1f}" fill="{GOLD[300]}" opacity=".7"/>')
        out.append(f'<rect x="{w * 0.04 + 52:.1f}" y="{h * 0.03:.1f}" width="2" height="{h * 0.94:.1f}" fill="{GOLD[300]}" opacity=".7"/>')
        return "".join(out)

    # ------------------------------------------------------------------ assets

    def logos(self) -> None:
        P = self.P
        on_light = (P[900], P[900], P[600], GOLD[600])
        on_dark = ("url(#goldE)", self.ivory, P[200], GOLD[300])
        flat_dark = (GOLD[400], self.ivory, P[200], GOLD[300])
        pad = 40
        for tone, flat in [("primary", on_light), ("reversed", flat_dark)]:
            for kind, content in [
                ("horizontal", self.horizontal(*flat)),
                ("horizontal-bilingual", self.horizontal(*flat, bilingual=True)),
                ("stacked", self.stacked(*flat)),
                ("wordmark", self.horizontal(*flat, tagline=False)),
            ]:
                svg, w, h = content
                body = f'<g transform="translate({pad} {pad})">{svg}</g>'
                self.save_svg(f"logo/munsifi-logo-{kind}-{tone}.svg", w + 2 * pad, h + 2 * pad, body)
                rich = body.replace(GOLD[400], "url(#goldE)") if tone == "reversed" else body
                pw = 2400
                self.png(f"logo/png/munsifi-logo-{kind}-{tone}.png", pw, round(pw * (h + 2 * pad) / (w + 2 * pad)), rich, w + 2 * pad, h + 2 * pad, transparent=True)
        # emblem alone
        for tone, fill in [("primary", P[900]), ("gold", GOLD[400]), ("white", "#ffffff"), ("black", "#000000")]:
            body, ew = emblem_fit(fill, "full", 0, 0, 240)
            self.save_svg(f"logo/munsifi-mark-{tone}.svg", ew, 240, body)
            self.png(f"logo/png/munsifi-mark-{tone}.png", 1200, round(1200 * 240 / ew), body, ew, 240, transparent=True)
        # previews on backgrounds
        for tone, bg, colors in [("primary", self.ivory, on_light), ("reversed", P[900], on_dark)]:
            svg, w, h = self.horizontal(*colors, bilingual=True)
            W, H = 1600, 600
            g, gh = self.place((svg, w, h), W / 2, 0, W * 0.8)
            self.png(f"logo/preview-{tone}.png", W, H, f'<rect width="{W}" height="{H}" fill="{bg}"/><g transform="translate(0 {(H - gh) / 2:.1f})">{g}</g>')

    def favicon_body(self, size: float, variant: str, radius: float = 0.2, fill: str | None = None, scale: float = 0.72, bg: str | None = None) -> str:
        P = self.P
        x0, y0, x1, y1 = {"full": (6, 10.3, 114, 105), "compact": (22, 10.3, 98, 99), "tiny": (14, 18, 106, 104)}[variant]
        eh = size * scale
        ew = eh * (x1 - x0) / (y1 - y0)
        if ew > size * scale:
            ew = size * scale
            eh = ew * (y1 - y0) / (x1 - x0)
        emblem, _ = emblem_fit(fill or GOLD[400], variant, (size - ew) / 2, (size - eh) / 2 + size * 0.005, eh)
        rect = f'<rect width="{size}" height="{size}" rx="{size * radius:.2f}" fill="{bg or P[900]}"/>' if bg != "none" else ""
        return rect + emblem

    def favicons(self) -> None:
        P = self.P
        tiny = self.favicon_body(32, "tiny", 0.22, scale=0.74)
        self.save_svg("favicon/favicon.svg", 32, 32, tiny)
        for s in (16, 32, 48):
            self.png(f"favicon/favicon-{s}x{s}.png", s, s, tiny, 32, 32, transparent=True)
        apple = self.favicon_body(180, "full", 0, fill="url(#goldE)", scale=0.68, bg="url(#glow)")
        self.png("favicon/apple-touch-icon.png", 180, 180, apple)
        rounded = self.favicon_body(512, "full", 0.22, fill="url(#goldE)", scale=0.68, bg="url(#glow)")
        self.png("favicon/android-chrome-192x192.png", 192, 192, rounded, 512, 512, transparent=True)
        self.png("favicon/android-chrome-512x512.png", 512, 512, rounded, 512, 512, transparent=True)
        maskable = self.favicon_body(512, "full", 0, fill="url(#goldE)", scale=0.56, bg="url(#glow)")
        self.png("favicon/maskable-512x512.png", 512, 512, maskable)
        pinned = self.favicon_body(32, "tiny", 0, fill="#000000", scale=0.9, bg="none")
        self.save_svg("favicon/safari-pinned-tab.svg", 32, 32, pinned)
        (self.out / "favicon").mkdir(parents=True, exist_ok=True)
        (self.out / "favicon/site.webmanifest").write_text(json.dumps({
            "name": "Munsifi", "short_name": "Munsifi", "theme_color": P[900], "background_color": P[900], "display": "standalone",
            "icons": [
                {"src": "/android-chrome-192x192.png", "sizes": "192x192", "type": "image/png"},
                {"src": "/android-chrome-512x512.png", "sizes": "512x512", "type": "image/png"},
                {"src": "/maskable-512x512.png", "sizes": "512x512", "type": "image/png", "purpose": "maskable"},
            ],
        }, indent=2) + "\n")

    def app_icons(self) -> None:
        P = self.P
        icon = self.favicon_body(1024, "full", 0, fill="url(#goldE)", scale=0.66, bg="url(#glow)")
        self.png("app-icon/ios/AppIcon-1024.png", 1024, 1024, icon)
        self.png("app-icon/expo/icon.png", 1024, 1024, icon)
        self.png("app-icon/android/play-store-icon-512.png", 512, 512, icon, 1024, 1024)
        fg = self.favicon_body(1024, "full", 0, fill="url(#goldE)", scale=0.46, bg="none")
        self.png("app-icon/expo/adaptive-icon.png", 1024, 1024, fg, transparent=True)
        self.png("app-icon/android/adaptive-foreground-1024.png", 1024, 1024, fg, transparent=True)
        self.png("app-icon/android/adaptive-background-1024.png", 1024, 1024, '<rect width="1024" height="1024" fill="url(#glow)"/>')
        mono = self.favicon_body(1024, "full", 0, fill="#ffffff", scale=0.46, bg="none")
        self.png("app-icon/android/adaptive-monochrome-1024.png", 1024, 1024, mono, transparent=True)
        splash = self.favicon_body(1024, "full", 0, fill="url(#goldE)", scale=0.92, bg="none")
        self.png("app-icon/expo/splash-icon.png", 1024, 1024, splash, transparent=True)
        note = self.favicon_body(96, "tiny", 0, fill="#ffffff", scale=0.86, bg="none")
        self.png("app-icon/expo/notification-icon.png", 96, 96, note, transparent=True)
        self.png("app-icon/expo/favicon.png", 196, 196, self.favicon_body(512, "full", 0.22, fill="url(#goldE)", scale=0.68, bg="url(#glow)"), 512, 512, transparent=True)
        # Google Play feature graphic
        W, H = 1024, 500
        lock = self.horizontal("url(#goldE)", self.ivory, P[200], GOLD[300], bilingual=True)
        g, gh = self.place(lock, W / 2, 0, W * 0.78)
        self.png("app-icon/android/play-feature-graphic-1024x500.png", W, H, self.dark_canvas(W, H, "center") + f'<g transform="translate(0 {(H - gh) / 2:.1f})">{g}</g>')
        (self.out / "app-icon/expo").mkdir(parents=True, exist_ok=True)
        (self.out / "app-icon/expo/app.json-snippet.json").write_text(json.dumps({
            "icon": "./assets/icon.png",
            "android": {"adaptiveIcon": {"foregroundImage": "./assets/adaptive-icon.png", "monochromeImage": "./assets/adaptive-monochrome.png", "backgroundColor": P[900]}},
            "splash (expo-splash-screen plugin)": {"image": "./assets/splash-icon.png", "imageWidth": 140, "backgroundColor": P[900], "dark": {"backgroundColor": P[950]}},
            "expo-notifications plugin": {"icon": "./assets/notification-icon.png", "color": P[900]},
        }, indent=2, ensure_ascii=False) + "\n")

    def profile(self, rel: str, size: int) -> None:
        body = self.favicon_body(1080, "full", 0, fill="url(#goldE)", scale=0.64, bg="url(#glow)")
        self.png(rel, size, size, body, 1080, 1080)

    def cover(self, rel: str, W: int, H: int, content_width: float, ghost: str = "right", shift: float = 0) -> None:
        """Banner: bilingual lockup, English line, Urdu line, centred (shift moves it right)."""
        P = self.P
        lock = self.horizontal("url(#goldE)", self.ivory, P[200], GOLD[300], bilingual=True)
        en = sans(EN_LINE, 100, 500)
        ur = urdu(UR_LINE, 100, 500)
        cx = W / 2 + shift
        lw = content_width
        lh = lw * lock[2] / lock[1]
        en_h = lh * 0.23
        en_s = en_h / en.height * 100
        en = sans(EN_LINE, en_s, 500, tracking=0.01)
        ur = urdu(UR_LINE, en_s * 1.05, 500)
        gap1, gap2 = lh * 0.26, lh * 0.18
        total = lh + gap1 + en.height + gap2 + ur.height
        top = (H - total) / 2
        g, _ = self.place(lock, cx, top, lw)
        y = top + lh + gap1
        body = self.dark_canvas(W, H, ghost) + g + en.at(cx - en.width / 2, y, P[100])
        y += en.height + gap2
        body += ur.at(cx - ur.width / 2, y, GOLD[300])
        self.save_svg(rel.replace(".png", ".svg"), W, H, body)
        self.png(rel, W, H, body)

    def portrait(self, rel: str, W: int, H: int, light: bool = False, top_safe: float = 0, bottom_safe: float = 0, scale: float = 0.56) -> None:
        """Square / portrait / story: stacked lockup with the English and Urdu lines."""
        P = self.P
        if light:
            colors = (P[900], P[900], P[600], GOLD[600])
            canvas, en_fill, ur_fill = self.light_canvas(W, H), P[700], GOLD[600]
        else:
            colors = ("url(#goldE)", self.ivory, P[200], GOLD[300])
            canvas, en_fill, ur_fill = self.dark_canvas(W, H, "none"), P[100], GOLD[300]
        lock = self.stacked(*colors)
        lw = W * scale
        lh = lw * lock[2] / lock[1]
        en = sans(EN_LINE, W * 0.042, 500)
        ur = urdu(UR_LINE, W * 0.046, 500)
        rule_w = W * 0.12
        gap = W * 0.07
        total = lh + gap + 3 + gap * 0.8 + en.height + gap * 0.5 + ur.height
        avail_top, avail_h = top_safe, H - top_safe - bottom_safe
        top = avail_top + (avail_h - total) / 2
        g, _ = self.place(lock, W / 2, top, lw)
        y = top + lh + gap
        body = canvas + g + f'<rect x="{(W - rule_w) / 2:.1f}" y="{y:.1f}" width="{rule_w:.1f}" height="3" fill="{GOLD[400]}"/>'
        y += 3 + gap * 0.8
        body += en.at((W - en.width) / 2, y, en_fill)
        y += en.height + gap * 0.5
        body += ur.at((W - ur.width) / 2, y, ur_fill)
        self.save_svg(rel.replace(".png", ".svg"), W, H, body)
        self.png(rel, W, H, body)

    def social(self) -> None:
        # Facebook: cover 1640x624 (shown 820x312 desktop, centre ~1110 px on phones); profile shown as a circle.
        self.cover("social/facebook/facebook-cover-1640x624.png", 1640, 624, 980, shift=90)
        self.profile("social/facebook/facebook-profile-720.png", 720)
        self.profile("social/facebook/facebook-profile-1080.png", 1080)
        self.portrait("social/facebook/facebook-post-1080x1080.png", 1080, 1080)
        # X (Twitter): header 1500x500, profile 400x400 (circle).
        self.cover("social/x/x-header-1500x500.png", 1500, 500, 760, shift=80)
        self.cover("social/x/x-header-3000x1000.png", 3000, 1000, 1520, shift=160)
        self.profile("social/x/x-profile-400.png", 400)
        self.profile("social/x/x-profile-1080.png", 1080)
        # Instagram: no cover photo; profile, posts, story.
        self.profile("social/instagram/instagram-profile-1080.png", 1080)
        self.portrait("social/instagram/instagram-post-1080x1080.png", 1080, 1080)
        self.portrait("social/instagram/instagram-post-portrait-1080x1350.png", 1080, 1350)
        self.portrait("social/instagram/instagram-story-1080x1920.png", 1080, 1920, top_safe=250, bottom_safe=340, scale=0.68)
        # Threads: no cover photo; profile and posts (light and dark).
        self.profile("social/threads/threads-profile-1080.png", 1080)
        self.portrait("social/threads/threads-post-1080x1350.png", 1080, 1350, light=True)
        self.portrait("social/threads/threads-post-dark-1080x1350.png", 1080, 1350)

    def og(self, rel: str, W: int, H: int, lang: str) -> None:
        P = self.P
        pad = W * 0.06
        lock = self.horizontal("url(#goldE)", self.ivory, P[200], GOLD[300], tagline=True)
        g, lh = self.place_left(lock, pad, pad, W * 0.34)
        body = self.dark_canvas(W, H, "right" if lang == "en" else "left")
        if lang == "ur":
            g, lh = self.place_left(lock, W - pad - W * 0.34, pad, W * 0.34)
        body += g
        if lang == "en":
            l1, l2 = serif("Every case. Every hearing.", W * 0.062), serif("In order.", W * 0.062)
            y = pad + lh + H * 0.12
            body += l1.at(pad, y, self.ivory)
            y += l1.height + H * 0.045
            body += l2.at(pad, y, GOLD[300])
            y += l2.height + H * 0.07
            for line in ["Case diary, hearings, clients and court reminders", "for Pakistan's advocates and law firms."]:
                t = sans(line, W * 0.022, 400)
                body += t.at(pad, y, P[200])
                y += W * 0.022 * 1.5
        else:
            right = W - pad
            l1, l2 = urdu("ہر مقدمہ، ہر پیشی", W * 0.05, 600), urdu("ترتیب سے", W * 0.05, 600)
            y = pad + lh + H * 0.08
            body += l1.at(right - l1.width, y, self.ivory)
            y += l1.height + H * 0.01
            body += l2.at(right - l2.width, y, GOLD[300])
            y += l2.height + H * 0.03
            for line in ["پاکستان کے وکلاء اور لا فرمز کے لیے", "کیس ڈائری، پیشیاں، کلائنٹس اور یاددہانیاں"]:
                t = urdu(line, W * 0.021, 400)
                body += t.at(right - t.width, y, P[200])
                y += t.height + H * 0.012
        self.save_svg(rel.replace(".png", ".svg"), W, H, body)
        self.png(rel, W, H, body)

    def og_images(self) -> None:
        self.og("og/og-default-1200x630.png", 1200, 630, "en")
        self.og("og/og-urdu-1200x630.png", 1200, 630, "ur")
        self.og("og/twitter-card-1200x600.png", 1200, 600, "en")
        self.og("og/og-default-2400x1260.png", 2400, 1260, "en")

    def finish(self) -> None:
        fav = self.out / "favicon"
        images = [Image.open(fav / f"favicon-{s}x{s}.png").convert("RGBA") for s in (48, 32, 16)]
        images[0].save(fav / "favicon.ico", format="ICO", sizes=[(48, 48), (32, 32), (16, 16)], append_images=images[1:])
        shutil.rmtree(self.tmp, ignore_errors=True)


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--palette", default="green-gold")
    parser.add_argument("--out", default=str(HERE.parent))
    args = parser.parse_args()
    b = Builder(args.palette, Path(args.out).resolve())
    b.logos()
    b.favicons()
    b.app_icons()
    b.social()
    b.og_images()
    b.render_all()
    mono = b.out / "app-icon/android/adaptive-monochrome-1024.png"
    if mono.exists():
        shutil.copy(mono, b.out / "app-icon/expo/adaptive-monochrome.png")
    b.finish()
    print(f"built {args.palette} into {b.out}")


if __name__ == "__main__":
    main()
