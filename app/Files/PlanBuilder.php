<?php

namespace App\Files;

/**
 * Memeriksa langkah dari model dan menguraikannya menjadi satu item untuk setiap file. Satu objek untuk satu rencana.
 */
class PlanBuilder
{
    private const ACTIONS = [
        'pindah' => FileAction::Move,
        'salin' => FileAction::Copy,
        'hapus' => FileAction::Delete,
        'buat_folder' => FileAction::MakeFolder,
    ];

    /** Jenis file yang dijalankan Windows saat diklik dua kali. */
    private const RUNNABLE = ['bat', 'cmd', 'com', 'cpl', 'exe', 'hta', 'jse', 'lnk', 'msi', 'pif', 'ps1', 'psm1', 'reg', 'scr', 'url', 'vbe', 'vbs', 'wsf', 'wsh'];

    /** @var list<array<string, mixed>> */
    private array $items = [];

    /** @var list<string> */
    private array $problems = [];

    /** @var array<string, true> alamat asli yang dipindahkan atau dihapus oleh langkah sebelumnya */
    private array $leaving = [];

    /** @var array<string, FileAction> alamat asli yang akan ditempati */
    private array $arriving = [];

    public function __construct(private readonly FolderBrowser $browser, private readonly TurnFiles $turn) {}

    /**
     * @param  array<array-key, mixed>  $steps
     * @return list<array<string, mixed>> isi kolom untuk setiap item
     *
     * @throws InvalidPlan
     */
    public function arrange(array $steps): array
    {
        $limit = (int) config('chat.files.max_plan_items');

        foreach ($steps as $step) {
            try {
                $this->add(is_array($step) ? $step : []);
            } catch (PathNotAllowed $exception) {
                $this->problems[] = $exception->getMessage();
            }

            if (count($this->items) > $limit) {
                throw InvalidPlan::because(["Rencananya menyentuh lebih dari {$limit} file. Bagi menjadi beberapa rencana, dan ajukan satu per satu."]);
            }
        }

        if ($this->problems !== []) {
            throw InvalidPlan::because($this->problems);
        }

        $blocked = array_filter($this->items, fn (array $item): bool => $item['status'] === PlanItemStatus::Blocked);

        if (count($blocked) === count($this->items)) {
            throw InvalidPlan::because($blocked === []
                ? ['Tidak ada yang perlu diubah. Semuanya sudah seperti yang diminta.']
                : array_values(array_map(fn (array $item): string => "{$item['source']}: {$item['note']} ({$item['target']})", $blocked)));
        }

        return $this->items;
    }

    /**
     * @param  array<string, mixed>  $step
     *
     * @throws PathNotAllowed
     */
    private function add(array $step): void
    {
        [$name, $from, $to] = array_map(fn (string $key): string => is_string($step[$key] ?? null) ? str_replace('\\', '/', trim($step[$key])) : '', ['aksi', 'dari', 'ke']);
        $action = self::ACTIONS[mb_strtolower($name)] ?? null;

        if ($action === null) {
            $this->problems[] = "Aksi \"{$name}\" tidak dikenal. Pakai pindah, salin, hapus, atau buat_folder.";
        } elseif ($action === FileAction::MakeFolder) {
            $this->makeFolder($to === '' ? $from : $to);
        } elseif ($action === FileAction::Delete) {
            foreach ($this->sources($from === '' ? $to : $from) as $source) {
                $this->delete($source);
            }
        } else {
            $this->transfer($action, $from, $to);
        }
    }

    /**
     * @throws PathNotAllowed
     */
    private function makeFolder(string $path): void
    {
        $folder = $this->turn->open($path);

        if ($folder->isDirectory()) {
            return;
        }

        if ($folder->exists()) {
            $this->problems[] = "Folder {$folder->path} tidak bisa dibuat, karena sudah ada file dengan nama itu.";
        } elseif ($this->canWriteIn($folder)) {
            $this->push(FileAction::MakeFolder, null, $folder);
        }
    }

    private function delete(FilePath $source): void
    {
        if (! $this->canLeave($source)) {
            return;
        }

        $details = null;

        if ($source->isDirectory()) {
            $details = $this->browser->measure($this->turn->access, $source->real, $this->isLeaving(...));

            if ($details === null) {
                $this->problems[] = "Folder {$source->path} memuat file atau folder yang dilindungi, jadi tidak bisa dihapus.";

                return;
            }
        }

        $this->push(FileAction::Delete, $source, null, $details ?? []);
    }

    /**
     * @throws PathNotAllowed
     */
    private function transfer(FileAction $action, string $from, string $to): void
    {
        if ($to === '') {
            $this->problems[] = "Langkah untuk \"{$from}\" belum punya tujuan. Isi ke dengan folder atau nama barunya.";

            return;
        }

        if (str_contains($to, '*')) {
            // Model kadang menulis tujuan Unduhan/PDF/*.pdf untuk maksud Unduhan/PDF/.
            if (! in_array(basename($to), ['*', '*.*', basename($from)], true)) {
                $this->problems[] = "Tujuan \"{$to}\" tidak boleh memakai *. Tulis foldernya saja, atau satu langkah untuk setiap file.";

                return;
            }

            $to = dirname($to).'/';
        }

        $target = $this->turn->open($to);

        $isFolder = str_ends_with($to, '/') || str_contains($from, '*') || $target->isDirectory()
            || ($this->arriving[$this->key($target->real)] ?? null) === FileAction::MakeFolder;

        foreach ($this->sources($from) as $source) {
            $this->transferOne($action, $source, match (true) {
                // Hanya mengganti huruf besar dan kecil. Windows menganggap keduanya alamat yang sama.
                WindowsPath::same($target->real, $source->real) => $target->named(basename($to)),
                $isFolder, $source->isFile() && $source->extension() !== '' && $target->extension() === '' => $this->turn->open("{$target->path}/{$source->name()}"),
                default => $target,
            });
        }
    }

    private function transferOne(FileAction $action, FilePath $source, FilePath $target): void
    {
        if ($source->real === $target->real) {
            return;
        }

        $isRename = WindowsPath::same($source->real, $target->real);
        $isFolder = $source->isDirectory();

        $problem = match (true) {
            $isFolder && $action === FileAction::Copy => "Folder {$source->path} tidak bisa disalin. Salin file di dalamnya dengan {$source->path}/*",
            $isFolder && ! $isRename && WindowsPath::isInside($target->real, $source->real) => "Folder {$source->path} tidak bisa dipindahkan ke dalam dirinya sendiri.",
            $isFolder && mb_strtolower($source->real[0]) !== mb_strtolower($target->real[0]) => "Folder {$source->path} tidak bisa dipindahkan ke drive lain. Pindahkan file di dalamnya dengan {$source->path}/*",
            $isFolder && $this->browser->measure($this->turn->access, $source->real) === null => "Folder {$source->path} memuat file atau folder yang dilindungi, jadi tidak bisa dipindahkan.",
            in_array($target->extension(), self::RUNNABLE, true) && $target->extension() !== $source->extension() => "Nama {$source->path} tidak bisa diganti menjadi .{$target->extension()}, karena jenis itu dijalankan Windows.",
            default => null,
        };

        if ($problem !== null) {
            $this->problems[] = $problem;

            return;
        }

        if (($action === FileAction::Move && ! $this->canLeave($source)) || ! $this->canWriteIn($target)) {
            return;
        }

        $this->push($action, $source, $target, note: match (true) {
            isset($this->arriving[$this->key($target->real)]) => 'ada file lain di rencana ini dengan nama tujuan yang sama',
            ! $isRename && $target->exists() && ! $this->isLeaving($target->real) => 'sudah ada file bernama sama di tujuan',
            default => null,
        });
    }

    /**
     * @param  array{file_count?: int, size?: int}  $details
     * @param  string|null  $note  alasan item ini tidak bisa dijalankan
     */
    private function push(FileAction $action, ?FilePath $source, ?FilePath $target, array $details = [], ?string $note = null): void
    {
        $isFile = $source?->isFile() ?? false;

        $this->items[] = [
            'action' => $action,
            'source' => $source?->path,
            'target' => $target?->path,
            'size' => $isFile ? filesize($source->real) : null,
            'modified_at' => $isFile ? filemtime($source->real) : null,
            'status' => $note === null ? PlanItemStatus::Pending : PlanItemStatus::Blocked,
            'note' => $note ?? ($source?->folder->local_only && $target !== null && ! $target->folder->local_only ? 'keluar dari folder khusus model lokal' : null),
            ...$details,
        ];

        if ($note !== null) {
            return;
        }

        if ($source !== null && $action !== FileAction::Copy) {
            $this->leaving[$this->key($source->real)] = true;
        }

        if ($target !== null) {
            $this->arriving[$this->key($target->real)] = $action;
        }
    }

    /**
     * @return list<FilePath>
     *
     * @throws PathNotAllowed
     */
    private function sources(string $path): array
    {
        if (! str_contains($path, '*')) {
            $source = $this->turn->open($path);

            if ($source->exists() && ! $this->isLeaving($source->real)) {
                return [$source];
            }

            $this->problems[] = $source->exists()
                ? "{$source->path} sudah dipindahkan atau dihapus oleh langkah lain di rencana ini."
                : "{$source->path} tidak ada. Lihat isi foldernya dulu dan pakai nama lengkapnya.";

            return [];
        }

        if (str_contains(dirname($path), '*') || ! str_contains($path, '/')) {
            $this->problems[] = "Tanda * di \"{$path}\" hanya bisa dipakai untuk nama file di dalam satu folder, misalnya Unduhan/*.pdf";

            return [];
        }

        $matches = array_filter(
            $this->browser->match($this->turn->access, $this->turn->open(dirname($path)), basename($path)),
            fn (FilePath $file): bool => ! $this->isLeaving($file->real),
        );

        if ($matches === []) {
            $this->problems[] = "Tidak ada file yang cocok dengan \"{$path}\".";
        }

        return array_values($matches);
    }

    private function canLeave(FilePath $source): bool
    {
        if ($source->isDirectory() && $this->turn->access->holdsOthers($source->real)) {
            $this->problems[] = "Folder {$source->path} adalah folder terdaftar atau memuat folder yang dilindungi, jadi tidak bisa dipindahkan atau dihapus.";

            return false;
        }

        return $this->canWriteIn($source);
    }

    private function canWriteIn(FilePath $path): bool
    {
        if (! $path->folder->can_write) {
            $this->problems[] = "Folder {$path->folder->name} hanya boleh dibaca.";
        }

        return $path->folder->can_write;
    }

    /** Alamat ini, atau folder yang memuatnya, sudah dipindahkan atau dihapus oleh langkah sebelumnya. */
    private function isLeaving(string $real): bool
    {
        for ($path = $this->key($real); ! isset($this->leaving[$path]); $path = dirname($path)) {
            if (dirname($path) === $path) {
                return false;
            }
        }

        return true;
    }

    private function key(string $real): string
    {
        return mb_strtolower($real);
    }
}
