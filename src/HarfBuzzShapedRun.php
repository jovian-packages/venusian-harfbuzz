<?php

namespace Jovian\Typography\HarfBuzz;

use hb_buffer_t;
use Surface\Contracts\Typography\ShapedRun;
use Surface\NutsAndBolts\ShapedMemory;

/**
 * A run HarfBuzz shaped, in a buffer of its own, read where HarfBuzz keeps it: glyph numbers and clusters in the
 * buffer's hb_glyph_info_t records, advances and offsets in its hb_glyph_position_t records, each record five 32-bit
 * fields. Nothing changes the buffer once shaped; it is destroyed when nothing holds the run.
 */
final class HarfBuzzShapedRun implements ShapedRun
{
    /** Bytes from one record to the next, in either array. */
    private const int RECORD = 20;

    private readonly ShapedMemory $memory;

    /**
     * @param int $unit how many of HarfBuzz's position integers make one drawing unit: the font's scale over the size
     */
    public function __construct(
        private readonly hb_buffer_t $buffer,
        private readonly int $from,
        private readonly int $to,
        int $unit,
    ) {
        $infos = hb_buffer_get_glyph_infos($buffer, $count);
        $positions = hb_buffer_get_glyph_positions($buffer, $count);
        $this->memory = new ShapedMemory(
            $count,
            $infos, self::RECORD,           // codepoint, which hb_shape() leaves as the glyph number
            $infos + 8, self::RECORD,       // cluster
            $positions, self::RECORD,       // x_advance
            $positions + 4, self::RECORD,   // y_advance
            $positions + 8, self::RECORD,   // x_offset
            $positions + 12, self::RECORD,  // y_offset
            $unit,
            $this,
        );
    }

    public function from(): int
    {
        return $this->from;
    }

    public function to(): int
    {
        return $this->to;
    }

    public function count(): int
    {
        return $this->memory->count;
    }

    public function memory(): ShapedMemory
    {
        return $this->memory;
    }

    public function __destruct()
    {
        hb_buffer_destroy($this->buffer);
    }
}
