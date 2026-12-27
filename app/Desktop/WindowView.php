<?php

namespace App\Desktop;

use App\Ai\TextView;
use Closure;
use Illuminate\Support\Str;

/**
 * Isi jendela aplikasi sebagai teks. Tombol dan kolomnya diberi nomor, misalnya [12 tombol: Simpan].
 */
final readonly class WindowView extends TextView
{
    private const LABELS = [
        'Button' => 'tombol', 'SplitButton' => 'tombol', 'CheckBox' => 'centang', 'RadioButton' => 'pilihan', 'Edit' => 'kolom', 'Document' => 'dokumen',
        'ComboBox' => 'daftar', 'Hyperlink' => 'tautan', 'MenuItem' => 'menu', 'TabItem' => 'tab', 'ListItem' => 'item', 'TreeItem' => 'item', 'DataItem' => 'sel',
        'Slider' => 'penggeser', 'Spinner' => 'angka', 'HeaderItem' => 'judul kolom',
    ];

    private const STATES = ['On' => 'menyala', 'Off' => 'mati', 'Indeterminate' => 'sebagian', 'Selected' => 'terpilih', 'Expanded' => 'terbuka'];

    /** Bagian bingkai jendela yang tidak berguna untuk model. */
    private const FRAME = ['Minimize', 'Maximize', 'Restore', 'Minimize-Restore', 'Maximize-Restore', 'SystemMenuBar'];

    /** Tombol panah milik daftar dan kolom angka. Model memakai pilih dan ketik. */
    private const WHOLE = ['ComboBox', 'Spinner'];

    private const MAX_VALUE = 200;

    /** Elemen yang lebih luas dari ini hanya wadah, jadi tidak menggantikan yang terlihat di gambar. */
    private const MAX_KNOWN_AREA = 60_000;

    /**
     * @param  list<string>  $lines
     * @param  array<int, WindowElement>  $elements  menurut nomornya
     */
    private function __construct(public AppWindow $window, array $lines, public array $elements, public ?WindowPicture $picture = null)
    {
        parent::__construct($window->title, $lines);
    }

    /**
     * @param  Closure(string): int  $number  nomor untuk sebuah elemen, yang tetap sama selama elemennya ada
     * @param  bool  $canSee  modelnya juga menerima gambarnya
     */
    public static function of(WindowState $state, Closure $number, bool $canSee = false): self
    {
        $lines = $elements = $above = [];

        foreach ($state->elements as $index => $raw) {
            $level = (int) ($raw['level'] ?? 0);
            $parents = array_filter($above, fn (int $key): bool => $key < $level, ARRAY_FILTER_USE_KEY);
            $type = (string) $raw['type'];
            $name = Str::squish((string) ($raw['name'] ?? ''));
            $above = $parents + [$level => ['type' => $type, 'name' => $name, 'key' => (string) ($raw['key'] ?? '')]];

            if (self::isFrame($raw, $parents) || array_any($parents, fn (array $parent): bool => in_array($parent['type'], self::WHOLE, true))) {
                continue;
            }

            if (isset(self::LABELS[$type]) || ($raw['isClickable'] ?? false)) {
                $element = self::element($raw, $number);
                $elements[$element->number] = $element;
                array_push($lines, ...self::describe($element));

                continue;
            }

            $isRepeated = array_any($parents, fn (array $parent): bool => $parent['name'] === $name) || Str::squish((string) ($state->elements[$index + 1]['name'] ?? '')) === $name;

            $line = match (true) {
                $name === '' => null,
                $type === 'Window' && $level === 0 => "== Dialog: {$name} ==",
                $type === 'Text' && ! $isRepeated => $name,
                $type === 'Group' && ! $isRepeated => "-- {$name} --",
                $type === 'ProgressBar' => $name.(($raw['value'] ?? '') === '' ? '' : ": {$raw['value']}"),
                default => null,
            };

            if ($line !== null) {
                $lines[] = $line;
            }
        }

        if ($state->picture !== null) {
            foreach (self::pictured($state, $number, $canSee) as $part) {
                $lines[] = is_string($part) ? $part : implode(' ', array_map(self::describePictured(...), $part));
                $elements += is_string($part) ? [] : array_column($part, null, 'number');
            }
        } elseif (array_filter($elements, fn (WindowElement $element): bool => $element->key !== 'Close') === []) {
            $lines[] = '(Aplikasi ini tidak memberi tahu Windows apa isi jendelanya, dan tangkapan layar dimatikan pengguna, jadi tidak bisa dibaca atau dipakai. Beri tahu pengguna bahwa tangkapan layar bisa dinyalakan lewat tombol +, lalu Izin PC.)';
        }

        if ($state->isCut) {
            $lines[] = '(Isi jendelanya terlalu banyak, jadi sebagian tidak terbaca.)';
        }

        return new self($state->window, $lines, $elements, $state->picture);
    }

    /**
     * Benar kalau aplikasinya sendiri sudah menerangkan bagian ini.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function isNamed(array $raw): bool
    {
        return ($raw['box'][2] ?? 0) * ($raw['box'][3] ?? 0) <= self::MAX_KNOWN_AREA
            && (isset(self::LABELS[$raw['type']]) || $raw['type'] === 'Text')
            && trim(($raw['name'] ?? '').($raw['value'] ?? '')) !== '';
    }

    /**
     * Yang sudah terisi di jendela ini, tanpa yang rahasia. Untuk kartu persetujuan.
     *
     * @return list<array{name: string, value: string}>
     */
    public function filled(): array
    {
        $filled = array_filter($this->elements, fn (WindowElement $element): bool => self::isFilledIn($element) && ! $element->isPrivate() && trim((string) $element->value) !== '');

        return array_map(
            fn (WindowElement $element): array => ['name' => $element->name === '' ? 'Isi' : Str::limit(Str::squish($element->name), 80, '…'), 'value' => Str::limit(trim((string) $element->value), 400, '…')],
            array_slice(array_values($filled), 0, 6),
        );
    }

    protected function noun(): string
    {
        return 'jendela';
    }

    protected function reader(): string
    {
        return 'baca_aplikasi';
    }

    protected function place(): string
    {
        return $this->window->name;
    }

    protected function isSamePlace(TextView $other): bool
    {
        return $other instanceof self && $other->window->handle === $this->window->handle;
    }

    /**
     * Isi tangkapannya: keterangan untuk model, dan baris yang berisi elemen.
     *
     * @param  Closure(string): int  $number
     * @return list<string|non-empty-list<WindowElement>>
     */
    private static function pictured(WindowState $state, Closure $number, bool $canSee): array
    {
        if ($state->picture->isBlank) {
            return ['(Tangkapan jendelanya kosong. Mungkin isinya dilindungi atau masih dimuat. Coba baca sekali lagi, lalu beri tahu pengguna.)'];
        }

        $rows = $state->picture->rows($number, $state->elements);
        $isSeen = fn (WindowElement $element): bool => $canSee || $element->type !== WindowPicture::ICON;
        $unseen = count(array_filter(array_merge(...$rows), fn (WindowElement $element): bool => ! $isSeen($element)));

        return array_values(array_filter([
            '(Dari tangkapan layar, jadi beberapa huruf bisa salah baca. Aksi ketik menambahkan teks di kursor tanpa menghapus isi lama.'
                .($canSee ? ' Nomor merah di gambar sama dengan nomor ikon dan kotak di sini.' : '').')',
            $state->picture->canRead ? null : '(Windows ini belum punya pembaca tulisan. Pengguna bisa menambah bahasa di Pengaturan Windows, bagian Waktu & bahasa.)',
            $unseen === 0 ? null : "(Ada {$unseen} ikon tanpa tulisan yang tidak bisa kamu lihat atau klik, dan menggulir tidak membantu. Kalau pengguna meminta salah satunya, akhiri jawabanmu sekarang dan sarankan memakai model yang bisa melihat gambar.)",
            ...array_map(fn (array $row): array => array_values(array_filter($row, $isSeen)), $rows),
        ]));
    }

    private static function describePictured(WindowElement $element): string
    {
        return "[{$element->number} ".match ($element->type) {
            WindowPicture::ICON => 'ikon]',
            WindowPicture::BOX => 'kotak kosong'.($element->near === '' ? '' : ' dekat "'.Str::limit($element->near, 60, '…').'"').']'.($element->isPrivate() ? ' (rahasia, hanya diisi pengguna)' : ''),
            default => 'tulisan: '.Str::limit($element->name, self::MAX_VALUE, '…').']',
        };
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  Closure(string): int  $number
     */
    private static function element(array $raw, Closure $number): WindowElement
    {
        return new WindowElement(
            $number((string) $raw['id']),
            (string) $raw['id'],
            (string) $raw['type'],
            // Nama aslinya, supaya bisa dicocokkan lagi oleh skrip.
            (string) ($raw['name'] ?? ''),
            (string) ($raw['key'] ?? ''),
            (string) ($raw['inside'] ?? ''),
            isset($raw['value']) ? (string) $raw['value'] : null,
            $raw['state'] ?? null,
            (bool) ($raw['isPassword'] ?? false),
            (bool) ($raw['isEnabled'] ?? true),
            (bool) ($raw['isReadOnly'] ?? false),
        );
    }

    /**
     * @return non-empty-list<string>
     */
    private static function describe(WindowElement $element): array
    {
        $name = Str::limit(Str::squish($element->name), self::MAX_VALUE, '…');
        $notes = implode(', ', array_filter([
            $element->isPrivate() ? 'rahasia, hanya diisi pengguna' : null,
            self::STATES[$element->state ?? ''] ?? null,
            $element->isEnabled ? null : 'tidak bisa dipakai',
            $element->isReadOnly && $element->isText() ? 'hanya dibaca' : null,
            // Tanpa ini, tulisan di bawahnya bisa dikira isinya.
            ! $element->isPrivate() && self::isFilledIn($element) && $element->value !== null && trim($element->value) === '' ? 'kosong' : null,
        ]));
        $line = "[{$element->number} ".(self::LABELS[$element->type] ?? 'elemen').': '.($name === '' ? '(tanpa nama)' : $name).']'.($notes === '' ? '' : " ({$notes})");
        $value = $element->isPrivate() ? '' : trim((string) $element->value);

        if ($value === '' || $value === $name) {
            return [$line];
        }

        if (mb_strlen($value) <= self::MAX_VALUE && preg_match('/\R/u', $value) !== 1) {
            return ["{$line} = \"{$value}\""];
        }

        // Dokumen panjang ditulis per baris, supaya bisa dicari dan dibaca per bagian.
        return ["{$line} berisi:", ...array_values(array_filter(array_map(rtrim(...), preg_split('/\R/u', $value) ?: []), fn (string $text): bool => $text !== '')), "[akhir isi {$element->number}]"];
    }

    /** Diisi atau dipilih oleh pengguna. */
    private static function isFilledIn(WindowElement $element): bool
    {
        return $element->isText() || $element->type === 'ComboBox';
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  array<int, array{type: string, name: string, key: string}>  $parents
     */
    private static function isFrame(array $raw, array $parents): bool
    {
        return in_array($raw['key'] ?? '', self::FRAME, true)
            || array_any($parents, fn (array $parent): bool => $parent['key'] === 'SystemMenuBar')
            // Aplikasi gaya lama memberi nama menu bingkainya tanpa penanda lain.
            || ($raw['type'] === 'MenuItem' && in_array($raw['name'] ?? '', ['System', 'Sistem'], true) && in_array($raw['key'] ?? '', ['', 'Item 1'], true));
    }
}
