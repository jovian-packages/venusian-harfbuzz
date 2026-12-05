# jovian/venusian-harfbuzz

HarfBuzz for Venusian Topside's Typography: the `harfbuzz` text shaper. HarfBuzz turns text into positioned glyphs: ligatures, kerning, mark placement and the scripts a font's OpenType tables shape. A run is read where HarfBuzz keeps it.

## Requirements

- Linux or macOS, PHP 8.4+.
- [ext-harfbuzz](https://github.com/php-io-extensions/harfbuzz) 0.11 with `hb_face_count`, `hb_font_set_variations`, `hb_script_from_string`, and `hb_buffer_get_glyph_infos()` and `hb_buffer_get_glyph_positions()` answering addresses, built against HarfBuzz 8.3.0 or later. ext-freetype is not needed.
- The test suite also needs ext-posi, and the package does not. ext-posi reads the glyphs and positions a run lends by address; it is in `require-dev` and `suggest`, never `require`. A test that needs it is skipped where it is not loaded.

## Install

```bash
composer require jovian/venusian-harfbuzz
```

The provider registers `harfbuzz` on Typography's shapers manager. Name it in `config/typography.php`:

```php
'shaper' => 'harfbuzz',
```

## Usage

Nothing changes in application code. Text is set through Typography, and its glyphs and positions are HarfBuzz's:

```php
use Surface\Typography\Typography;

$text = Typography::set('Office affairs', Typography::font('body'));   // 'ffi' and 'ff' as ligatures, where the font has them
```

A shaper on its own:

```php
use Surface\Contracts\Typography\TextDirection;
use Surface\NutsAndBolts\FontSource;

$shaper = app('typography.shapers')->driver('harfbuzz')->shaper();
$run = $shaper->shape('AV', 0, 2, new FontSource('/Library/Fonts/SF-Pro.ttf', 0, ['wght' => 650]), 14.0, TextDirection::LEFT_TO_RIGHT, null, 'en');

$run->count();              // 2
$run->memory()->glyphs;     // the address of glyph 19's number, in the run's own HarfBuzz buffer
$run->memory()->unit;       // 65536 of HarfBuzz's positions to a drawing unit
```

## Behaviour

- **HarfBuzz opens the font itself** (`hb_blob_create_from_file`, `hb_face_create`, `hb_font_create`).
- **One font a source,** kept for the shaper's life. A source is a file, a face index and, for a variable font, its variation coordinates.
- **Variable fonts.** A source's coordinates are set on its font (`hb_font_set_variations`). HarfBuzz clamps each value to its axis and ignores an axis the font lacks.
- **A paragraph and a range.** The whole paragraph is handed to `hb_buffer_add_utf8()` with the range as its item offset and length, so HarfBuzz reads the characters around the range as context and each cluster is a byte of the paragraph.
- **Direction, script and language** are set as handed in. With no script, `hb_buffer_guess_segment_properties()` takes the script of the first character of the range that has one. A right-to-left run comes back in visual order, as HarfBuzz lays it out.
- **Size.** The font's scale is the size in 1/65536ths, so 65536 of HarfBuzz's positions make one drawing unit. Sizes above 0 up to 32767 are shaped; others are refused.
- **A buffer a run.** Each run is shaped in an `hb_buffer_t` of its own, and its `ShapedMemory` lies in that buffer's `hb_glyph_info_t` and `hb_glyph_position_t` records, five 32-bit fields each. A later run does not change it. The buffer is destroyed when nothing holds the run.
- **Refusals.** A `TypographyException` names a range not inside the text, a size outside HarfBuzz's scale, and a source HarfBuzz cannot read: a missing file, a file that is not a font, or a face index the file does not have (`hb_face_count`). HarfBuzz alone would shape those as the missing glyph.

## Testing

See [.okf/runbooks/testing.md](.okf/runbooks/testing.md). The tests write their own fonts, so they need no font installed.

## License

MIT. See [LICENSE](LICENSE).
