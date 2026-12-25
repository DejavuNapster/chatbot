<?php

namespace App\Files;

/**
 * Perbedaan dua teks baris demi baris, untuk pratinjau.
 *
 * @phpstan-type Row array{type: 'same'|'remove'|'add'|'gap', text: string}
 */
class LineDiff
{
    /** Baris tidak berubah yang tetap ditampilkan di sekitar perubahan. */
    private const CONTEXT = 3;

    private const MAX_ROWS = 400;

    private const MAX_LINE_LENGTH = 500;

    /** Di atas ini, mencari baris yang sama terlalu lama. */
    private const MAX_COMPARISONS = 1_000_000;

    /**
     * @param  int  $maxLineLength  baris yang lebih panjang dipotong
     * @return list<Row>
     */
    public static function between(string $before, string $after, int $maxLineLength = self::MAX_LINE_LENGTH): array
    {
        $old = $before === '' ? [] : explode("\n", $before);
        $new = $after === '' ? [] : explode("\n", $after);
        $shortest = min(count($old), count($new));

        for ($start = 0; $start < $shortest && $old[$start] === $new[$start]; $start++);
        for ($end = 0; $end < $shortest - $start && $old[count($old) - 1 - $end] === $new[count($new) - 1 - $end]; $end++);

        $rows = [
            ...self::rows('same', array_slice($old, 0, $start)),
            ...self::changed(array_slice($old, $start, count($old) - $start - $end), array_slice($new, $start, count($new) - $start - $end)),
            ...self::rows('same', $end === 0 ? [] : array_slice($old, -$end)),
        ];

        return self::shortened($rows, $maxLineLength);
    }

    /**
     * @param  list<string>  $old
     * @param  list<string>  $new
     * @return list<Row>
     */
    private static function changed(array $old, array $new): array
    {
        [$height, $width] = [count($old), count($new)];

        if ($height * $width > self::MAX_COMPARISONS) {
            return [...self::rows('remove', $old), ...self::rows('add', $new)];
        }

        // Panjang bagian terpanjang yang sama, dihitung dari belakang.
        $common = array_fill(0, $height + 1, array_fill(0, $width + 1, 0));

        for ($i = $height - 1; $i >= 0; $i--) {
            for ($j = $width - 1; $j >= 0; $j--) {
                $common[$i][$j] = $old[$i] === $new[$j] ? $common[$i + 1][$j + 1] + 1 : max($common[$i + 1][$j], $common[$i][$j + 1]);
            }
        }

        $rows = [];

        for ($i = $j = 0; $i < $height || $j < $width;) {
            if ($i < $height && $j < $width && $old[$i] === $new[$j]) {
                $rows[] = ['type' => 'same', 'text' => $old[$i++]];
                $j++;
            } elseif ($j === $width || ($i < $height && $common[$i + 1][$j] >= $common[$i][$j + 1])) {
                $rows[] = ['type' => 'remove', 'text' => $old[$i++]];
            } else {
                $rows[] = ['type' => 'add', 'text' => $new[$j++]];
            }
        }

        return $rows;
    }

    /**
     * Ringkas baris yang jauh dari perubahan, dan batasi panjang keseluruhannya.
     *
     * @param  list<Row>  $rows
     * @return list<Row>
     */
    private static function shortened(array $rows, int $maxLineLength): array
    {
        $near = [];

        foreach ($rows as $index => $row) {
            if ($row['type'] !== 'same') {
                $near += array_fill_keys(range($index - self::CONTEXT, $index + self::CONTEXT), true);
            }
        }

        $short = [];
        $hidden = 0;

        foreach ($rows as $index => $row) {
            if (! isset($near[$index]) || count($short) >= self::MAX_ROWS) {
                $hidden++;

                continue;
            }

            if ($hidden > 0) {
                $short[] = self::gap($hidden);
                $hidden = 0;
            }

            $short[] = [...$row, 'text' => mb_strimwidth($row['text'], 0, $maxLineLength, '…')];
        }

        return $hidden > 0 ? [...$short, self::gap($hidden)] : $short;
    }

    /**
     * @param  list<string>  $lines
     * @return list<Row>
     */
    private static function rows(string $type, array $lines): array
    {
        return array_map(fn (string $line): array => ['type' => $type, 'text' => $line], $lines);
    }

    /**
     * @return Row
     */
    private static function gap(int $count): array
    {
        return ['type' => 'gap', 'text' => "{$count} baris lain"];
    }
}
