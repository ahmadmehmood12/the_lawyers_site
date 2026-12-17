# Munsifi brand assets

Munsifi (منصفی, "the one who does justice"). The emblem is a balance beam with a finial and two pans. Its "M" is built like court columns, and the V of the M is the pointer of the scale. It stands on two court steps.

All the files are generated from `source/` and follow the live theme, **forest green and gold** (Admin, Settings, Branding, preset "White & green").

## Colours
| Role | Hex | Use |
|---|---|---|
| Primary 900 | `#0f2c1e` | backgrounds, the logo on light backgrounds |
| Primary 950 | `#081a11` | deep background, dark splash |
| Primary 800 | `#193426` | background texture, the watermark emblem |
| Primary 200 | `#c8d6cd` | tagline on dark backgrounds |
| Gold 400 | `#cfa33b` | the emblem on dark backgrounds (flat) |
| Gold 300 → 500 | `#dcbb5f` → `#b8892b` | emblem gradient on icons and covers |
| Gold 600 | `#966a22` | Urdu name on light backgrounds |
| White / Paper | `#ffffff` / `#f6f7f4` | light backgrounds |

## Type
- **Wordmark:** Cormorant Garamond Bold, tracked 14%.
- **Tagline and body:** Inter.
- **Urdu:** Noto Nastaliq Urdu.
- All three are SIL Open Font License; the files and licences are in `fonts/`.
- In every SVG the text is converted to outlines, so no font is needed to open them.

## Files
| Folder | What |
|---|---|
| `logo/` | SVG masters. Shapes: `horizontal`, `horizontal-bilingual` (with منصفی), `stacked`, `wordmark`. Each comes as `-primary` (for light backgrounds) and `-reversed` (for dark backgrounds, gold emblem, white word). The emblem alone (`munsifi-mark-{primary,gold,white,black}`) is also here. |
| `logo/png/` | The same files as 2400 px wide transparent PNGs (emblem PNGs are 1200 px). |
| `favicon/` | `favicon.ico` (16/32/48), `favicon.svg`, 16/32/48 PNGs, `apple-touch-icon.png` (180), `android-chrome-192/512`, `maskable-512x512.png`, `safari-pinned-tab.svg`, `site.webmanifest` |
| `app-icon/ios/` | `AppIcon-1024.png` (full bleed, no transparency; iOS rounds the corners) |
| `app-icon/android/` | Play Store icon 512, adaptive foreground / background / monochrome (1024), Play feature graphic 1024×500 |
| `app-icon/expo/` | Drop-in replacements for `mobile/assets/`: `icon.png`, `adaptive-icon.png`, `adaptive-monochrome.png`, `splash-icon.png`, `notification-icon.png` (white, Android), `favicon.png`. `app.json-snippet.json` has the matching colours. |
| `social/facebook/` | Cover 1640×624, profile 720 and 1080, post 1080 |
| `social/x/` | Header 1500×500 (and a 3000×1000 version), profile 400 and 1080 |
| `social/instagram/` | Profile 1080, post 1080×1080, portrait post 1080×1350, story 1080×1920 |
| `social/threads/` | Profile 1080, post 1080×1350 (light and dark) |
| `og/` | Open Graph 1200×630 (English and Urdu), Twitter card 1200×600, 2400×1260 high-density |

Instagram and Threads have no cover photo, so they get a profile picture and ready-made posts instead. The covers keep their text in the centre, because Facebook and X place the profile picture over the bottom-left corner and phones crop the sides.

## Website `<head>`
Copy the `favicon/` files to `public/`, then add:
```html
<link rel="icon" href="/favicon.ico" sizes="48x48">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest">
<meta name="theme-color" content="#0f2c1e">
<meta property="og:image" content="https://YOUR-DOMAIN/og-default-1200x630.png">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
```

## Rules
- Keep clear space around the logo equal to the height of the emblem's beam-to-finial (about 1/6 of the emblem height).
- Do not recolour, stretch, outline or add shadows. On photos, use the reversed logo on a dark overlay.
- Smallest size: horizontal logo 120 px wide; emblem 24 px. Below 48 px the favicon uses its simplified form (beam and M only).

## Rebuild
```bash
python3 -m venv .venv && .venv/bin/pip install uharfbuzz fonttools pillow
.venv/bin/python source/build.py                                   # forest green and gold (live theme)
.venv/bin/python source/build.py --palette navy-gold --out navy-gold   # the navy and gold preset
```
Rendering uses Google Chrome (headless). Copy, taglines and sizes are at the top of `source/build.py`; the emblem geometry is in `source/brand.py`.
