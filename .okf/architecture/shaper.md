---
type: Module
title: Shaper
description: HarfBuzzFontShaperDriver, HarfBuzzFontShaper and HarfBuzzShapedRun, Typography's harfbuzz text shaper.
resource: src/HarfBuzzFontShaper.php
tags: [harfbuzz, typography, shaping]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-04T00:00:00-05:00 }
sources:
  - id: shaper
    resource: src/HarfBuzzFontShaper.php
    title: HarfBuzzFontShaper
  - id: run
    resource: src/HarfBuzzShapedRun.php
    title: HarfBuzzShapedRun
  - id: driver
    resource: src/HarfBuzzFontShaperDriver.php
    title: HarfBuzzFontShaperDriver
  - id: provider
    resource: src/Providers/VenusianHarfBuzzServiceProvider.php
    title: VenusianHarfBuzzServiceProvider
---

# Driver

Registered as `harfbuzz` on `app('typography.shapers')`.[^provider] The driver answers one `HarfBuzzFontShaper`.[^driver]

# Fonts

One `hb_font_t` a `FontSource::key()` (path, index, coordinates), kept until the shaper is destroyed. Made by `hb_blob_create_from_file` → `hb_face_count` → `hb_face_create(blob, index)` → `hb_font_create`; the blob and face are destroyed straight after, since the font holds its face and the face its blob. `hb_face_count` 0 → "<path> is not a font HarfBuzz can read."; index ≥ count → "<path> has <n> faces; there is no face <i>." Both are `TypographyException`s. Variations: one `hb_variation_t` an entry (tag packed big-endian, value as given) to `hb_font_set_variations`.[^shaper]

# Shaping

`shape($text, $from, $to, $source, $size, $direction, $script, $language)`: a range with `$from` below 0, past `$to`, or `$to` past the text is refused, then sizes above 0 up to 32767, else refused. `hb_font_set_scale(size × 65536)` on both axes, so positions come back in 1/65536ths of a drawing unit and the shaper never needs the em. A new `hb_buffer_t`: `hb_buffer_add_utf8(text, strlen, from, to - from)`, direction `HB_DIRECTION_LTR` or `_RTL`, `hb_language_from_string($language)`, `hb_script_from_string($script)` when one is handed in, then `hb_buffer_guess_segment_properties` for what is still unset (the script, when none was), `hb_shape` with no features.[^shaper]

# The run

`HarfBuzzShapedRun` holds the buffer, `from` and `to`, and a `ShapedMemory` over the addresses `hb_buffer_get_glyph_infos()` and `hb_buffer_get_glyph_positions()` answer, every step 20 bytes: glyph at info + 0 (the `codepoint` field, which `hb_shape` leaves as the glyph number), cluster at + 8; x advance at position + 0, y advance + 4, x offset + 8, y offset + 12; unit 65536; the run as owner. Nothing changes the buffer once shaped; `__destruct` destroys it.[^run]

# Measured

HarfBuzz 15.1.0 (Homebrew), 10.2 (Debian 13), 8.3.0 (Ubuntu 24.04), unless one is named:

* A missing file, a file that is not a font: `hb_blob_create_from_file` answers the empty blob, `hb_face_count` 0, and shaping gives glyph 0 for every character.
* A single font at any face index is its one face. Only a collection has a face past its last, and that face has no glyphs.
* A variation value outside its axis is clamped; an axis tag the font lacks is ignored.
* SF-Pro.ttf at `wght` 650, size 14, "AV": glyphs 19 and 301, advances 8.35 and 9.39 (the pair is kerned through GPOS; unkerned 'A' is 9.56).
* 15.1.0: two Hebrew letters shaped `HB_DIRECTION_RTL` come back in visual order, clusters 2 then 0; shaped `_LTR`, 0 then 2.

[^shaper]: HarfBuzzFontShaper
[^run]: HarfBuzzShapedRun
[^driver]: HarfBuzzFontShaperDriver
[^provider]: VenusianHarfBuzzServiceProvider
