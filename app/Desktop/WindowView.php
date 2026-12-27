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

    /**
     * @param  list<string>  $lines
     * @param  array<int, WindowElement>  $elements  menurut nomornya
     */
    private function __construct(public AppWindow $window, array $lines, public array $elements)
    {
        parent::__construct($window->title, $lines);
    }

    /**
     * @param  Closure(string): int  $number  nomor untuk sebuah elemen, yang tetap sama selama elemennya ada
     */
    public static function of(WindowState $state, Closure $number): self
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

        if (array_filter($elements, fn (WindowElement $element): bool => $element->key !== 'Close') === []) {
            $lines[] = '(Aplikasi ini tidak memberi tahu Windows apa isi jendelanya, jadi tidak bisa dibaca atau dipakai. Beri tahu pengguna.)';
        }

        if ($state->isCut) {
            $lines[] = '(Isi jendelanya terlalu banyak, jadi sebagian tidak terbaca.)';
        }

        return new self($state->window, $lines, $elements);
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
