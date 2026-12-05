<?php

declare(strict_types=1);

use Surface\Contracts\Typography\ShapedRun;

if (! extension_loaded('harfbuzz')) {
    throw new RuntimeException('ext-harfbuzz is not loaded: build and enable php-io-extensions/harfbuzz for this PHP.');
}

/** A directory for the fonts one test writes, removed after the test. */
function fontDirectory(): string
{
    $directory = sys_get_temp_dir().'/venusian-harfbuzz-'.getmypid().'-'.bin2hex(random_bytes(4));
    mkdir($directory);
    register_shutdown_function(function () use ($directory): void {
        array_map('unlink', glob($directory.'/*') ?: []);
        @rmdir($directory);
    });

    return $directory;
}

/** The 32-bit integer at $address, unpacked by $format (L unsigned, l signed): copied into memory ext-posi holds and read there. */
function integerAt(int $address, string $format): int
{
    $copy = posi_mem_alloc(4);
    memcpy($copy, $address, 4);
    $value = unpack($format, posi_mem_read($copy, 4))[1];
    posi_mem_free($copy);

    return $value;
}

/** Glyph $i's number, read where the run keeps it. */
function glyphAt(ShapedRun $run, int $i): int
{
    $memory = $run->memory();

    return integerAt($memory->glyphs + $i * $memory->glyphStep, 'L');
}

/** Glyph $i's cluster: the byte of the paragraph it came from. */
function clusterAt(ShapedRun $run, int $i): int
{
    $memory = $run->memory();

    return integerAt($memory->clusters + $i * $memory->clusterStep, 'L');
}

/** Glyph $i's x advance in drawing units. */
function advanceAt(ShapedRun $run, int $i): float
{
    $memory = $run->memory();

    return integerAt($memory->xAdvances + $i * $memory->xAdvanceStep, 'l') / $memory->unit;
}

/** Glyph $i's x offset in drawing units. */
function offsetAt(ShapedRun $run, int $i): float
{
    $memory = $run->memory();

    return integerAt($memory->xOffsets + $i * $memory->xOffsetStep, 'l') / $memory->unit;
}

/**
 * Glyph $i's y advance and y offset in drawing units.
 *
 * @return array{float, float}
 */
function verticalAt(ShapedRun $run, int $i): array
{
    $memory = $run->memory();

    return [
        (float) integerAt($memory->yAdvances + $i * $memory->yAdvanceStep, 'l') / $memory->unit,
        (float) integerAt($memory->yOffsets + $i * $memory->yOffsetStep, 'l') / $memory->unit,
    ];
}
