# CampusOne — Brand assets

The selected CampusOne logo features a geometric C1 emblem above an open book, with a two-tone wordmark. This kit includes the original transparent raster artwork and cleaned, scalable vector reconstructions. SVG wordmarks are outlined paths (no font dependencies). SVG shapes are traced approximations, not the original editable design source.

## Asset guide
- `logos/`: horizontal, stacked and wordmark-only versions, each in light-background, dark-background, black monochrome and white monochrome variants; SVG and PNG.
- `symbols/`: transparent C1/book marks without text, in four color variants.
- `app-icons/`: dark and light tiles, SVG and PNG at 64, 128, 256, 512 and 1024 pixels.
- `favicons/`: SVG, multi-resolution ICO, PNGs and 180px Apple touch icon.
- `pwa/`: regular and maskable icons at 192 and 512 pixels plus a sample web app manifest. Place these files in the same public directory, adjust start_url to your deployment, and link the manifest.
- `original/`: original transparent image and cropped raster logo, symbol, wordmark and app tile.
- `guidelines/`: CSS brand tokens.

## Palette
Ink #141414 · Purple #6247D4 · Violet #836EEC · White #FFFFFF · Light lavender #F4F1FF.
Colors are sampled/standardized from the reference; light lavender is a new supporting color.

## Web integration
```html
<link rel="icon" href="/favicons/favicon.svg" type="image/svg+xml">
<link rel="alternate icon" href="/favicons/favicon.ico">
<link rel="apple-touch-icon" href="/favicons/apple-touch-icon.png">
<link rel="manifest" href="/pwa/manifest.webmanifest">
```
Use `campusone-horizontal-light.svg` on white/light surfaces and `campusone-horizontal-dark.svg` on dark surfaces. Keep the logo proportional; do not stretch or add effects. The app tile intentionally has a colored background with transparent rounded corners; standalone symbols and logos have transparent backgrounds. Maskable icons are intentionally opaque.
