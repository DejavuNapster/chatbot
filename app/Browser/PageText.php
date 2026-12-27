<?php

namespace App\Browser;

use Closure;
use Illuminate\Support\Str;

/**
 * Mengubah pohon aksesibilitas sebuah halaman menjadi baris teks. Elemen yang bisa dipakai diberi nomor dari browser,
 * yang tidak berubah selama elemennya masih ada.
 */
class PageText
{
    private const ELEMENTS = [
        'link' => 'tautan', 'button' => 'tombol', 'textbox' => 'kolom', 'searchbox' => 'kolom cari', 'combobox' => 'pilihan', 'listbox' => 'pilihan',
        'checkbox' => 'centang', 'switch' => 'sakelar', 'radio' => 'radio', 'menuitem' => 'menu', 'menuitemcheckbox' => 'menu', 'menuitemradio' => 'menu',
        'tab' => 'tab', 'option' => 'opsi', 'spinbutton' => 'kolom angka', 'slider' => 'penggeser', 'DisclosureTriangle' => 'buka-tutup', 'Date' => 'kolom tanggal',
        'DateTime' => 'kolom tanggal', 'InputTime' => 'kolom waktu', 'ColorWell' => 'kolom warna', 'treeitem' => 'menu',
    ];

    private const FIELDS = ['textbox', 'searchbox', 'combobox', 'spinbutton', 'slider', 'Date', 'DateTime', 'InputTime', 'ColorWell'];

    /** Bagian yang selalu mulai di baris baru. */
    private const BLOCKS = [
        'paragraph', 'heading', 'listitem', 'row', 'article', 'region', 'main', 'navigation', 'banner', 'contentinfo', 'complementary', 'form', 'search',
        'list', 'table', 'blockquote', 'figure', 'dialog', 'alert', 'status', 'term', 'definition', 'LineBreak', 'separator', 'group', 'Section', 'LayoutTableRow', 'code', 'Pre',
    ];

    private const MAX_LABEL = 120;

    private const MAX_OPTIONS = 15;

    /** @var array<string, array<string, mixed>> */
    private array $nodes;

    /** @var list<string> */
    private array $lines = [];

    private string $line = '';

    private ?string $main = null;

    /** @var list<string> */
    private array $mainLines = [];

    /**
     * @param  list<array<string, mixed>>  $nodes  dari Accessibility.getFullAXTree
     * @param  Closure(int): bool  $isPrivate  benar kalau isi kolom bernomor ini tidak boleh dilihat model
     */
    private function __construct(array $nodes, private readonly Closure $isPrivate)
    {
        $this->nodes = array_column($nodes, null, 'nodeId');
    }

    /**
     * Isi utama halaman didahulukan, supaya menu yang panjang tidak menghabiskan bagian pertama.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @param  Closure(int): bool  $isPrivate
     * @return list<string>
     */
    public static function lines(array $nodes, Closure $isPrivate): array
    {
        if ($nodes === []) {
            return [];
        }

        $text = new self($nodes, $isPrivate);
        $text->main = array_find($nodes, fn (array $node): bool => ! ($node['ignored'] ?? false) && ($node['role']['value'] ?? '') === 'main')['nodeId'] ?? null;
        $text->walk($nodes[0]['nodeId']);
        $text->flush();

        if ($text->mainLines === []) {
            return $text->lines;
        }

        return [...$text->mainLines, ...$text->lines === [] ? [] : ['--- Di luar isi utama ---', ...$text->lines]];
    }

    private function walk(string $id): void
    {
        $node = $this->nodes[$id] ?? null;

        if ($node === null) {
            return;
        }

        $role = ($node['ignored'] ?? false) ? '' : (string) ($node['role']['value'] ?? '');

        if ($id === $this->main) {
            $this->collectMain($node);

            return;
        }

        if ($role === 'StaticText') {
            $this->line .= (string) ($node['name']['value'] ?? '');

            return;
        }

        if ($role === 'InlineTextBox') {
            return;
        }

        if (isset(self::ELEMENTS[$role]) || $this->isFocusableBox($node, $role)) {
            $this->element($node, $role);

            return;
        }

        if ($role === 'image' && $this->label($node) !== '') {
            $this->line .= " (gambar: {$this->label($node)}) ";

            return;
        }

        if (in_array($role, ['cell', 'gridcell', 'columnheader', 'rowheader', 'LayoutTableCell'], true)) {
            $this->line .= $this->line === '' ? '' : ' | ';
            $this->children($node);

            return;
        }

        $isBlock = in_array($role, self::BLOCKS, true) || ($role === 'generic' && $this->holdsBlocks($node));

        if ($isBlock) {
            $this->flush();
        }

        if ($role === 'heading') {
            $this->line = str_repeat('#', min(6, max(1, (int) ($this->property($node, 'level') ?? 2)))).' ';
        } elseif ($role === 'listitem') {
            $this->line = '- ';
        } elseif ($role === 'dialog') {
            $this->line = "[Jendela di halaman: {$this->label($node)}]";
            $this->flush();
        } elseif ($role === 'Iframe') {
            $this->line .= ' [bingkai dari situs lain, tidak dibaca] ';
        }

        $this->children($node);

        if ($isBlock) {
            $this->flush();
        } elseif ($role === 'generic') {
            $this->line .= ' ';
        }
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function collectMain(array $node): void
    {
        $this->flush();
        $before = $this->lines;
        $this->lines = [];
        $this->main = null;
        $this->children($node);
        $this->flush();
        $this->mainLines = $this->lines;
        $this->lines = $before;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function children(array $node): void
    {
        foreach ($node['childIds'] ?? [] as $child) {
            $this->walk($child);
        }
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function element(array $node, string $role): void
    {
        $number = (int) ($node['backendDOMNodeId'] ?? 0);
        $label = $this->label($node);

        // Gambar dan judul di dalam tautan sudah menjadi namanya.
        if ($number === 0 || ($role === 'link' && $label === '' && $this->property($node, 'url') === null)) {
            $this->children($node);

            return;
        }

        $states = array_keys(array_filter([
            'dicentang' => in_array($this->property($node, 'checked'), ['true', 'mixed', true], true),
            'terpilih' => $this->property($node, 'selected') === true && $role !== 'option',
            'terbuka' => $this->property($node, 'expanded') === true,
            'mati' => $this->property($node, 'disabled') === true,
        ]));

        $this->line .= ' ['.$number.' '.(self::ELEMENTS[$role] ?? 'elemen').': '.($label === '' ? $this->nameless($node) : $label)
            .(in_array($role, self::FIELDS, true) ? ' = '.$this->value($node, $number) : '')
            .$this->options($node, $role)
            .($states === [] ? '' : ' ('.implode(', ', $states).')').'] ';

        if (in_array($role, self::FIELDS, true) || in_array($role, ['radio', 'checkbox', 'button'], true)) {
            $this->flush();
        }
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function value(array $node, int $number): string
    {
        $value = Str::squish((string) ($node['value']['value'] ?? ''));

        return match (true) {
            $value === '' => '(kosong)',
            ($this->isPrivate)($number) => '(isi disembunyikan)',
            default => Str::limit($value, self::MAX_LABEL, '…'),
        };
    }

    /**
     * Isi pilihan bawaan browser. Pilihan buatan situs tampil sebagai opsi tersendiri setelah diklik.
     *
     * @param  array<string, mixed>  $node
     */
    private function options(array $node, string $role): string
    {
        if (! in_array($role, ['combobox', 'listbox'], true)) {
            return '';
        }

        $names = [];
        $queue = $node['childIds'] ?? [];

        while ($queue !== []) {
            $child = $this->nodes[array_shift($queue)] ?? [];
            ($child['role']['value'] ?? '') === 'option' ? $names[] = $this->label($child) : $queue = [...$queue, ...$child['childIds'] ?? []];
        }

        return $names === [] ? '' : '; opsi: '.implode(', ', array_slice($names, 0, self::MAX_OPTIONS)).(count($names) > self::MAX_OPTIONS ? ', dan '.(count($names) - self::MAX_OPTIONS).' lainnya' : '');
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function label(array $node): string
    {
        return Str::limit(self::clean((string) ($node['name']['value'] ?? '')), self::MAX_LABEL, '…');
    }

    /** Ikon dari huruf khusus dan huruf yang tidak terlihat tidak berguna untuk model. */
    private static function clean(string $text): string
    {
        return Str::squish((string) preg_replace('~[\p{Co}\p{Cf}\p{Cn}]+~u', ' ', $text));
    }

    /**
     * Tautan yang hanya berisi gambar dinamai menurut alamatnya.
     *
     * @param  array<string, mixed>  $node
     */
    private function nameless(array $node): string
    {
        $path = rawurldecode(basename((string) parse_url((string) $this->property($node, 'url'), PHP_URL_PATH)));

        return $path === '' ? '(tanpa nama)' : '(tanpa nama, '.Str::limit(self::clean($path), 60, '…').')';
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function property(array $node, string $name): mixed
    {
        return array_find($node['properties'] ?? [], fn (array $property): bool => $property['name'] === $name)['value']['value'] ?? null;
    }

    /**
     * Tombol buatan situs yang tidak menyebut dirinya tombol.
     *
     * @param  array<string, mixed>  $node
     */
    private function isFocusableBox(array $node, string $role): bool
    {
        return $role === 'generic' && $this->property($node, 'focusable') === true && $this->label($node) !== '';
    }

    /**
     * Kotak yang hanya berisi teks dan tautan biasanya bagian dari kalimat.
     *
     * @param  array<string, mixed>  $node
     */
    private function holdsBlocks(array $node): bool
    {
        return array_any($node['childIds'] ?? [], function (string $id): bool {
            $child = $this->nodes[$id] ?? [];
            $role = (string) ($child['role']['value'] ?? '');

            return in_array($role, self::BLOCKS, true) || ($role === 'generic') || (($child['ignored'] ?? false) && $this->holdsBlocks($child));
        });
    }

    private function flush(): void
    {
        $line = self::clean($this->line);
        $this->line = '';

        if ($line !== '' && $line !== '-' && trim($line, '# ') !== '') {
            $this->lines[] = $line;
        }
    }
}
