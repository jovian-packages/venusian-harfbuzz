<?php

declare(strict_types=1);

use Jovian\Typography\HarfBuzz\HarfBuzzFontShaper;
use Jovian\Typography\HarfBuzz\HarfBuzzFontShaperDriver;
use Jovian\Typography\HarfBuzz\Tests\Fixtures\TinyFont;
use Surface\Contracts\Typography\TextDirection;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;

/*
 * The HarfBuzz shaper: each test writes a font (1000 units an em) holding known glyphs, advances and
 * kerning, and checks the run HarfBuzz makes of a text at a size, read where HarfBuzz keeps it.
 */

beforeEach(function (): void {
    $this->directory = fontDirectory();
    $this->shaper = new HarfBuzzFontShaper();
    $this->shape = fn (string $text, FontSource $source, float $size, TextDirection $direction = TextDirection::LEFT_TO_RIGHT) =>
        $this->shaper->shape($text, 0, strlen($text), $source, $size, $direction, null, 'und');
});

it('gives each character its glyph, its advance at the size, and the byte it starts at', function (): void {
    $font = new TinyFont();
    $a = $font->simple(500, []);
    $e = $font->simple(400, []);
    $font->map(0x41, $a)->map(0xE9, $e);
    $run = ($this->shape)("\u{e9}AA", new FontSource($font->write("{$this->directory}/face.ttf")), 20);

    expect([$run->count(), $run->from(), $run->to(), $run->memory()->unit])->toBe([3, 0, 4, 65536])
        ->and([glyphAt($run, 0), glyphAt($run, 1), glyphAt($run, 2)])->toBe([$e, $a, $a])
        ->and([clusterAt($run, 0), clusterAt($run, 1), clusterAt($run, 2)])->toBe([0, 2, 3])
        ->and([advanceAt($run, 0), advanceAt($run, 1), advanceAt($run, 2)])->toBe([8.0, 10.0, 10.0])
        ->and([offsetAt($run, 0), verticalAt($run, 0)])->toBe([0.0, [0.0, 0.0]]);
})->skip(! function_exists('posi_mem_read'), 'needs ext-posi to read a run\'s memory');

it('shapes a range of a paragraph: its clusters are bytes of the paragraph', function (): void {
    $font = new TinyFont();
    $a = $font->simple(500, []);
    $b = $font->simple(300, []);
    $font->map(0x41, $a)->map(0x42, $b);
    $text = 'AABBA';
    $run = $this->shaper->shape($text, 2, 4, new FontSource($font->write("{$this->directory}/face.ttf")), 10, TextDirection::LEFT_TO_RIGHT, 'Latn', 'en');

    expect([$run->count(), $run->from(), $run->to()])->toBe([2, 2, 4])
        ->and([glyphAt($run, 0), glyphAt($run, 1)])->toBe([$b, $b])
        ->and([clusterAt($run, 0), clusterAt($run, 1)])->toBe([2, 3]);
})->skip(! function_exists('posi_mem_read'), 'needs ext-posi to read a run\'s memory');

it('refuses a range that is not inside the text', function (array $range): void {
    $path = (new TinyFont())->write("{$this->directory}/face.ttf");

    expect(fn () => $this->shaper->shape('AB', $range[0], $range[1], new FontSource($path), 10, TextDirection::LEFT_TO_RIGHT, null, 'und'))
        ->toThrow(TypographyException::class, 'from bytes inside its text');
})->with([
    'before the start' => [[-1, 1]],
    'past the end' => [[0, 3]],
    'backwards' => [[2, 1]],
]);

it('applies a kerning pair: the second glyph lands closer by the pair\'s value at the size', function (): void {
    $font = new TinyFont();
    $a = $font->simple(500, []);
    $v = $font->simple(600, []);
    $font->map(0x41, $a)->map(0x56, $v)->kern([[$a, $v, -80]]);
    $run = ($this->shape)('AV', new FontSource($font->write("{$this->directory}/face.ttf")), 20);

    // HarfBuzz may split a pair's value between advance and offset: where V is drawn and where the pen ends are what count
    expect(advanceAt($run, 0) + offsetAt($run, 1))->toEqualWithDelta(10.0 - 1.6, 1e-4)
        ->and(advanceAt($run, 0) + advanceAt($run, 1))->toEqualWithDelta(22.0 - 1.6, 1e-4);
})->skip(! function_exists('posi_mem_read'), 'needs ext-posi to read a run\'s memory');

it('lays a run out in the direction handed in: right to left in visual order, clusters falling', function (): void {
    $font = new TinyFont();
    $alef = $font->simple(500, []);
    $bet = $font->simple(600, []);
    $font->map(0x05D0, $alef)->map(0x05D1, $bet);
    $source = new FontSource($font->write("{$this->directory}/face.ttf"));
    $ltr = ($this->shape)("\u{05D0}\u{05D1}", $source, 10);
    $rtl = ($this->shape)("\u{05D0}\u{05D1}", $source, 10, TextDirection::RIGHT_TO_LEFT);

    expect([glyphAt($ltr, 0), glyphAt($ltr, 1), clusterAt($ltr, 0), clusterAt($ltr, 1)])->toBe([$alef, $bet, 0, 2])
        ->and([glyphAt($rtl, 0), glyphAt($rtl, 1), clusterAt($rtl, 0), clusterAt($rtl, 1)])->toBe([$bet, $alef, 2, 0]);
})->skip(! function_exists('posi_mem_read'), 'needs ext-posi to read a run\'s memory');

it('gives each run a buffer of its own, which a later run does not change', function (): void {
    $font = new TinyFont();
    $a = $font->simple(500, []);
    $b = $font->simple(300, []);
    $font->map(0x41, $a)->map(0x42, $b);
    $source = new FontSource($font->write("{$this->directory}/face.ttf"));
    $first = ($this->shape)('AB', $source, 10);
    $second = ($this->shape)('BBBB', $source, 20);

    expect($first->memory()->glyphs)->not->toBe($second->memory()->glyphs)
        ->and([glyphAt($first, 0), glyphAt($first, 1), advanceAt($first, 0), advanceAt($first, 1)])->toBe([$a, $b, 5.0, 3.0]);
})->skip(! function_exists('posi_mem_read'), 'needs ext-posi to read a run\'s memory');

it('gives a default ignorable character no width and keeps its cluster', function (): void {
    $font = new TinyFont();
    $a = $font->simple(500, []);
    $font->map(0x41, $a)->map(0x20, $font->simple(250, []));
    $run = ($this->shape)("A\u{200B}A", new FontSource($font->write("{$this->directory}/face.ttf")), 10);

    expect([clusterAt($run, 0), clusterAt($run, 1), clusterAt($run, 2)])->toBe([0, 1, 4])
        ->and(advanceAt($run, 1))->toBe(0.0);
})->skip(! function_exists('posi_mem_read'), 'needs ext-posi to read a run\'s memory');

it('refuses a size HarfBuzz\'s integer scale cannot hold', function (): void {
    $path = (new TinyFont())->write("{$this->directory}/face.ttf");

    expect(fn () => ($this->shape)('A', new FontSource($path), 0))->toThrow(TypographyException::class, 'sizes above 0')
        ->and(fn () => ($this->shape)('A', new FontSource($path), 32768))->toThrow(TypographyException::class, 'sizes above 0')
        ->and(($this->shape)('A', new FontSource($path), 32767)->count())->toBe(1);
});

it('refuses a source that is missing, not a font, or a face the file does not have', function (): void {
    $path = (new TinyFont())->write("{$this->directory}/face.ttf");
    file_put_contents("{$this->directory}/text.ttf", 'not a font at all');

    expect(fn () => ($this->shape)('A', new FontSource("{$this->directory}/none.ttf"), 10))->toThrow(TypographyException::class, 'is not a font HarfBuzz can read')
        ->and(fn () => ($this->shape)('A', new FontSource("{$this->directory}/text.ttf"), 10))->toThrow(TypographyException::class, 'is not a font HarfBuzz can read')
        ->and(fn () => ($this->shape)('A', new FontSource($path, 1), 10))->toThrow(TypographyException::class, 'has 1 face; there is no face 1');
});

it('shapes a face of a collection by its index', function (): void {
    $narrow = new TinyFont();
    $narrow->map(0x41, $narrow->simple(300, []));
    $wide = new TinyFont();
    $wide->map(0x41, $wide->simple(700, []));
    $path = TinyFont::collection("{$this->directory}/pair.ttc", $narrow, $wide);

    expect(advanceAt(($this->shape)('A', new FontSource($path, 1), 10), 0))->toBe(7.0)
        ->and(advanceAt(($this->shape)('A', new FontSource($path, 0), 10), 0))->toBe(3.0);
})->skip(! function_exists('posi_mem_read'), 'needs ext-posi to read a run\'s memory');

it('shapes a variable font at the instance its source names, each instance apart, the default with none', function (): void {
    $font = new TinyFont();
    $a = $font->simple(500, []);
    $font->map(0x41, $a);
    $font->axes = [['wght', 100.0, 400.0, 900.0]];
    $font->advanceDeltas = [[[1.0], [$a => 200]], [[-1.0], [$a => -100]]];   // 700 wide at wght 900, 400 at wght 100
    $path = $font->write("{$this->directory}/variable.ttf");
    $advance = fn (array $variations): float => advanceAt(($this->shape)('A', new FontSource($path, 0, $variations), 10), 0);

    expect([$advance(['wght' => 900]), $advance([]), $advance(['wght' => 650]), $advance(['wght' => 100]), $advance(['wght' => 900])])
        ->toBe([7.0, 5.0, 6.0, 4.0, 7.0])
        ->and($advance(['wght' => 5000]))->toBe(7.0)                    // clamped to the axis
        ->and($advance(['wdth' => 50, 'wght' => 650]))->toBe(6.0);      // an axis the font lacks is ignored
})->skip(! function_exists('posi_mem_read'), 'needs ext-posi to read a run\'s memory');

it('hands out one shaper a driver', function (): void {
    $driver = new HarfBuzzFontShaperDriver();

    expect($driver->shaper())->toBe($driver->shaper())
        ->and($driver->driver())->toBe('harfbuzz');
});
