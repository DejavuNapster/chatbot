<?php

namespace App\Chat;

/**
 * Isi pikiran model selama satu giliran, dan lamanya. Waktu memuat model dan menjalankan alat tidak dihitung.
 */
class Thinking
{
    private string $text;

    private float $seconds;

    private ?float $startedAt = null;

    private bool $startsNewPart = true;

    /**
     * @param  array{text: string, seconds: ?int}|null  $earlier  pikiran sebelum jawabannya dijeda
     */
    public function __construct(?array $earlier = null)
    {
        $this->text = $earlier['text'] ?? '';
        $this->seconds = $earlier['seconds'] ?? 0;
    }

    /**
     * @param  string  $delta  kosong kalau penyedianya tidak mengirim isinya
     * @return string yang perlu ditambahkan ke tampilan
     */
    public function add(string $delta): string
    {
        $this->startedAt ??= $this->now();

        if ($delta === '') {
            return '';
        }

        $added = ($this->startsNewPart && $this->text !== '' ? "\n\n" : '').$delta;
        $this->startsNewPart = false;
        $this->text .= $added;

        return $added;
    }

    /**
     * @return ?int lama berpikir sejauh ini dalam detik, atau kosong kalau modelnya memang tidak sedang berpikir
     */
    public function end(): ?int
    {
        if ($this->startedAt === null) {
            return null;
        }

        $this->seconds += $this->now() - $this->startedAt;
        $this->startedAt = null;
        $this->startsNewPart = true;

        return $this->wholeSeconds();
    }

    /**
     * @return array{thinking?: array{text: string, seconds: int}}
     */
    public function meta(): array
    {
        $this->end();

        return $this->text === '' && $this->seconds === 0.0 ? [] : ['thinking' => ['text' => trim($this->text), 'seconds' => $this->wholeSeconds()]];
    }

    private function wholeSeconds(): int
    {
        return max(1, (int) round($this->seconds));
    }

    private function now(): float
    {
        return now()->getPreciseTimestamp() / 1_000_000;
    }
}
