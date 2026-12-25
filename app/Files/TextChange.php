<?php

namespace App\Files;

use App\Uploads\FileContent;
use Illuminate\Support\Str;

/**
 * Menyusun rencana untuk menulis satu file teks.
 */
class TextChange
{
    private const MAX_BYTES = 1_000_000;

    public function __construct(private readonly TurnFiles $turn) {}

    /**
     * @return list<array<string, mixed>> isi kolom untuk satu item
     *
     * @throws InvalidPlan
     */
    public function write(string $path, string $text, bool $append): array
    {
        return $this->plan($path, function (?string $old) use ($text, $append): string {
            $text = TextFile::unixLines($text);

            if (! $append || (string) $old === '') {
                return $text;
            }

            // File yang diakhiri baris baru tetap diakhiri baris baru.
            return str_ends_with($old, "\n") ? $old.Str::finish($text, "\n") : "{$old}\n{$text}";
        });
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws InvalidPlan
     */
    public function replace(string $path, string $search, string $replacement): array
    {
        return $this->plan($path, function (?string $old, FilePath $file) use ($search, $replacement): string {
            $search = TextFile::unixLines($search);

            if ($old === null) {
                throw InvalidPlan::because(["File {$file->path} tidak ada. Untuk membuat file baru, pakai tulis_file."]);
            }

            $count = $search === '' ? 0 : substr_count($old, $search);

            if ($count !== 1) {
                throw InvalidPlan::because([$count === 0
                    ? "teks_lama tidak ditemukan di {$file->path}. Baca filenya dulu, lalu salin teksnya persis sama."
                    : "teks_lama ditemukan {$count} kali di {$file->path}. Sertakan baris di sekitarnya supaya hanya cocok satu kali."]);
            }

            return str_replace($search, TextFile::unixLines($replacement), $old);
        });
    }

    /**
     * @param  callable(?string, FilePath): string  $edit  menerima isi lama, atau kosong kalau filenya belum ada
     * @return list<array<string, mixed>>
     */
    private function plan(string $path, callable $edit): array
    {
        try {
            $file = $this->turn->open($path);
        } catch (PathNotAllowed $exception) {
            throw InvalidPlan::because([$exception->getMessage()]);
        }

        $problem = match (true) {
            $file->isDirectory() => "{$file->path} adalah folder. Tambahkan nama filenya.",
            ! in_array($file->extension(), TextFile::EXTENSIONS, true) => "Jenis file {$file->path} tidak bisa ditulis. Yang bisa: ".implode(', ', TextFile::EXTENSIONS).'.',
            ! $file->folder->can_write => "Folder {$file->folder->name} hanya boleh dibaca.",
            $file->exists() && filesize($file->real) > self::MAX_BYTES => "File {$file->path} terlalu besar untuk diubah.",
            $file->exists() && ! FileContent::matches($file->real, $file->extension()) => "Isi file {$file->path} bukan teks.",
            default => null,
        };

        if ($problem !== null) {
            throw InvalidPlan::because([$problem]);
        }

        $old = $file->exists() ? TextFile::parse((string) file_get_contents($file->real))->text : null;
        $new = $edit($old, $file);

        if ($new === $old) {
            throw InvalidPlan::because(["Isi {$file->path} sudah sama, jadi tidak ada yang perlu diubah."]);
        }

        return [[
            'action' => FileAction::Write,
            'source' => null,
            'target' => $file->path,
            'size' => $old === null ? null : filesize($file->real),
            'modified_at' => $old === null ? null : filemtime($file->real),
            'content' => $new,
            'diff' => LineDiff::between((string) $old, $new),
            'status' => PlanItemStatus::Pending,
            'note' => $this->turn->isSecret() && ! $file->folder->local_only ? 'memuat data khusus model lokal, dan folder ini bisa dibaca model online' : null,
        ]];
    }
}
