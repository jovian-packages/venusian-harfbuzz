<?php

namespace Jovian\Typography\HarfBuzz;

use hb_font_t;
use hb_variation_t;
use Surface\Contracts\Typography\FontShaper;
use Surface\Contracts\Typography\ShapedRun;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;

/**
 * Shapes with HarfBuzz through ext-harfbuzz: HarfBuzz opens the file itself (blob, face, font), and shapes with its
 * OpenType tables (GSUB, GPOS, and the 'kern' table when the face has no GPOS). A source that names an instance of a
 * variable font is shaped at it: each source has its own font, with the source's variation coordinates set.
 *
 * The whole paragraph goes into the buffer with the range as its item, so HarfBuzz reads the characters around the
 * range as context and each cluster is a byte of the paragraph. Direction and language are set as handed in, and the
 * script when one is; with none, hb_buffer_guess_segment_properties() takes the script of the first character of the
 * range that has one. The font's scale is the size in 1/65536ths, so 65536 of HarfBuzz's positions make one drawing
 * unit.
 */
final class HarfBuzzFontShaper implements FontShaper
{
    /** The scale is a 32-bit int: sizes up to this, in drawing units. */
    public const float LARGEST_SIZE = 32767.0;

    /** @var array<string, hb_font_t> */
    private array $fonts = [];

    /**
     * @throws TypographyException When the range is not inside the text, the size is outside what HarfBuzz's scale
     *                             holds, or the source cannot be opened.
     */
    public function shape(string $text, int $from, int $to, FontSource $source, float $size, TextDirection $direction, ?string $script, string $language): ShapedRun
    {
        if ($from < 0 || $from > $to || $to > strlen($text)) {
            throw new TypographyException(sprintf('A run is shaped from bytes inside its text: %d up to %d of %d.', $from, $to, strlen($text)));
        }
        if (! ($size > 0.0 && $size <= self::LARGEST_SIZE)) {
            throw new TypographyException(sprintf('HarfBuzz shapes at sizes above 0 up to %s; got %s.', self::LARGEST_SIZE, $size));
        }
        $font = $this->font($source);
        $scale = (int) round($size * 65536);
        hb_font_set_scale($font, $scale, $scale);

        $buffer = hb_buffer_create();
        hb_buffer_add_utf8($buffer, $text, strlen($text), $from, $to - $from);
        hb_buffer_set_direction($buffer, $direction === TextDirection::RIGHT_TO_LEFT ? HB_DIRECTION_RTL : HB_DIRECTION_LTR);
        hb_buffer_set_language($buffer, hb_language_from_string($language, strlen($language)));
        if (! is_null($script)) {
            hb_buffer_set_script($buffer, hb_script_from_string($script, strlen($script)));
        }
        hb_buffer_guess_segment_properties($buffer);
        hb_shape($font, $buffer, null, 0);

        return new HarfBuzzShapedRun($buffer, $from, $to, 65536);
    }

    /** Destroys the fonts it made. */
    public function __destruct()
    {
        foreach ($this->fonts as $font) {
            hb_font_destroy($font);
        }
    }

    /**
     * The source's font, made once: the font holds its face and the face its blob. HarfBuzz reads a file it cannot
     * open, or one that is not a font, as an empty face, and takes any face index of a single font as its one face;
     * hb_face_count() tells those apart.
     *
     * @throws TypographyException When the file is not a font HarfBuzz reads, or has no such face.
     */
    private function font(FontSource $source): hb_font_t
    {
        $key = $source->key();
        if (isset($this->fonts[$key])) {
            return $this->fonts[$key];
        }
        $blob = hb_blob_create_from_file($source->path);
        $faces = hb_face_count($blob);
        if ($faces === 0 || $source->index >= $faces) {
            hb_blob_destroy($blob);
            throw new TypographyException($faces === 0
                ? "{$source->path} is not a font HarfBuzz can read."
                : sprintf('%s has %d %s; there is no face %d.', $source->path, $faces, $faces === 1 ? 'face' : 'faces', $source->index));
        }
        $face = hb_face_create($blob, $source->index);
        hb_blob_destroy($blob);
        $font = hb_font_create($face);
        hb_face_destroy($face);
        if ($source->variations !== []) {
            // the instance of a variable font: HarfBuzz clamps each value to its axis and ignores an axis the font lacks
            $variations = [];
            foreach ($source->variations as $tag => $value) {
                $variation = new hb_variation_t();
                $variation->tag = unpack('N', $tag)[1];
                $variation->value = $value;
                $variations[] = $variation;
            }
            hb_font_set_variations($font, $variations, count($variations));
        }

        return $this->fonts[$key] = $font;
    }
}
