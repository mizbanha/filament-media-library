# Image editor

Opened from a file's details. Rendered in the browser by one pipeline used for both the preview and the saved
file — so what you see is what is saved, text in any script (Persian and Arabic shaping included).

| Tab | |
|---|---|
| Crop | free or fixed ratios, rotate 90°, flip, straighten (±45°) |
| Adjust | exposure, brightness, contrast, gamma, saturation, hue, warmth, tint, sharpen, blur, vignette, sepia, black & white, invert |
| Filters | presets with live thumbnails (vivid, warm, cool, vintage, fade, dramatic, mono, noir, sepia) |
| Draw | text (font, size, colour, background), box, ellipse, line, arrow, pen; select to move, Delete to remove |
| Watermark | a logo from `watermark.gallery` or text; position grid, tiled, size, opacity, margin |
| Resize | exact width/height, proportions locked or not |
| Crops | the named crops (see [conversions](./conversions#named-crops-curations)) |

Undo / redo (Ctrl+Z / Ctrl+Y), **Save** (over the file, everywhere it is used) or **Save as copy**. The output
format can be kept or changed; the server re-encodes at `processing.quality`.

## Versions

Saving over a file, replacing it or restoring an old one keeps the previous file in the **Versions** tab:
preview, restore, delete. `versions.keep` (10) and `versions.days` bound how many are kept. URLs get `?v=` so
caches and CDNs serve the new file.

Fonts for text: `editor.fonts` (CSS font-family names available in the panel).
