<?php

namespace App\Desktop;

use Closure;
use Illuminate\Support\Str;

/**
 * Tangkapan sebuah jendela, beserta tulisan, ikon, dan kotak kosong yang ditemukan Windows di gambarnya.
 * Hanya hidup selama satu jawaban, dan tidak pernah ditulis ke disk.
 */
final readonly class WindowPicture
{
    public const TEXT = 'PictureText';

    public const ICON = 'PictureIcon';

    public const BOX = 'PictureBox';

    private const KINDS = ['text' => self::TEXT, 'icon' => self::ICON, 'box' => self::BOX];

    /** Letak dibulatkan, supaya elemen yang bergeser satu piksel biasanya tetap memakai nomor yang sama. */
    private const GRID = 12;

    /** Jarak terjauh antara kotak isian dan tulisan yang menerangkannya. */
    private const NEAR = 240;

    /**
     * @param  string  $png  gambar aslinya
     * @param  list<array{kind: string, text: string, x: int, y: int, w: int, h: int, look: string}>  $items  letaknya dihitung dari sudut gambar
     * @param  array{int, int}  $screen  letak sudut gambar di layar
     * @param  array{int, int}  $shift  letak sudut gambar terhadap sudut jendela utamanya
     * @param  bool  $canRead  Windows punya pembaca tulisan
     * @param  bool  $isBlank  gambarnya polos, misalnya karena jendelanya dilindungi
     */
    public function __construct(
        public string $png,
        public array $items,
        private array $screen = [0, 0],
        private array $shift = [0, 0],
        public bool $canRead = true,
        public bool $isBlank = false,
    ) {}

    /**
     * @param  array<string, mixed>  $result  laporan skrip
     */
    public static function from(array $result): self
    {
        return new self((string) base64_decode((string) $result['png'], true), $result['items'] ?? [], $result['screen'], $result['shift'], (bool) $result['canRead'], (bool) $result['isBlank']);
    }

    /**
     * Isi gambar per baris, dari atas ke bawah.
     *
     * @param  Closure(string): int  $number
     * @param  list<array<string, mixed>>  $known  elemen yang sudah diterangkan aplikasinya sendiri
     * @return list<list<WindowElement>>
     */
    public function rows(Closure $number, array $known = []): array
    {
        $items = array_values(array_filter($this->items, fn (array $item): bool => ! $this->isKnown($item, $known)));
        usort($items, fn (array $a, array $b): int => $a['y'] + $a['h'] / 2 <=> $b['y'] + $b['h'] / 2);
        $rows = [];

        foreach ($items as $item) {
            $first = $rows === [] ? null : $rows[array_key_last($rows)][0];

            if ($first !== null && $item['y'] + $item['h'] / 2 < $first['y'] + $first['h']) {
                $rows[array_key_last($rows)][] = $item;
            } else {
                $rows[] = [$item];
            }
        }

        return array_map(function (array $row) use ($number): array {
            usort($row, fn (array $a, array $b): int => $a['x'] <=> $b['x']);

            return array_map(fn (array $item): WindowElement => $this->element($item, $number), $row);
        }, $rows);
    }

    /** Letak sebuah elemen di gambar ini. */
    public function boxOf(WindowElement $element): PictureBox
    {
        return new PictureBox($element->spot['x'] - $this->shift[0], $element->spot['y'] - $this->shift[1], $element->spot['w'], $element->spot['h']);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  Closure(string): int  $number
     */
    private function element(array $item, Closure $number): WindowElement
    {
        $type = self::KINDS[$item['kind']];
        $spot = ['x' => $item['x'] + $this->shift[0], 'y' => $item['y'] + $this->shift[1], 'w' => $item['w'], 'h' => $item['h']];
        // Ikon yang gambarnya berganti di tempat yang sama adalah elemen lain.
        $id = 'gambar/'.($type === self::TEXT ? $item['text'] : hash('crc32b', $item['look'])).'@'.intdiv($spot['x'], self::GRID).','.intdiv($spot['y'], self::GRID);

        return new WindowElement($number($id), $id, $type, Str::squish($item['text']), near: $type === self::ICON ? '' : $this->near($item), spot: $spot, look: $item['look']);
    }

    /**
     * Tulisan di kiri atau tepat di atasnya, yang biasanya menerangkan isian itu.
     *
     * @param  array<string, mixed>  $item
     */
    private function near(array $item): string
    {
        $nearest = self::NEAR;
        $text = '';

        foreach ($this->items as $other) {
            if ($other['kind'] !== 'text' || $other === $item) {
                continue;
            }

            $left = $item['x'] - ($other['x'] + $other['w']);
            $above = $item['y'] - ($other['y'] + $other['h']);

            $distance = match (true) {
                $left >= -4 && abs($item['y'] + $item['h'] / 2 - $other['y'] - $other['h'] / 2) < max($item['h'], $other['h']) / 2 => $left,
                $above >= -4 && $above < 24 && $other['x'] < $item['x'] + $item['w'] && $item['x'] < $other['x'] + $other['w'] => $above,
                default => self::NEAR,
            };

            if ($distance < $nearest) {
                $nearest = $distance;
                $text = $other['text'];
            }
        }

        return Str::squish($text);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  list<array<string, mixed>>  $known
     */
    private function isKnown(array $item, array $known): bool
    {
        $x = $item['x'] + $item['w'] / 2 + $this->screen[0];
        $y = $item['y'] + $item['h'] / 2 + $this->screen[1];

        return array_any($known, function (array $part) use ($x, $y): bool {
            [$left, $top, $width, $height] = $part['box'] ?? [0, 0, 0, 0];

            return $x >= $left && $x < $left + $width && $y >= $top && $y < $top + $height && WindowView::isNamed($part);
        });
    }
}
