<?php

namespace App\Ai\Tools;

use App\Browser\ActionKind;
use App\Browser\ActionRisk;
use App\Browser\BrowserRunner;
use App\Browser\InvalidBrowserAction;
use App\Browser\PageElement;
use App\Browser\SiteAddress;
use App\Models\BrowserAction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;

class UsePage extends BrowserTool
{
    public function name(): string
    {
        return 'pakai_halaman';
    }

    public function description(): string
    {
        return 'Klik, ketik, pilih, gulir, atau kembali di halaman yang terbuka. Nomornya diambil dari tanda kurung siku di isi halaman, misalnya [231 tombol: Cari].';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'aksi' => $schema->string()->enum(ActionKind::onPage())
                ->description('klik: tekan tautan, tombol, atau centang; ketik: ganti isi kolom; pilih: pilih opsi di daftar; gulir: lihat ke bawah; kembali: halaman sebelumnya')->required(),
            'nomor' => $schema->integer()->description('Nomor elemen, untuk klik, ketik, dan pilih'),
            'teks' => $schema->string()->description('Teks untuk ketik, atau nama opsi untuk pilih'),
            'enter' => $schema->boolean()->description('Untuk ketik: tekan Enter sesudahnya, misalnya di kolom pencarian'),
        ];
    }

    protected function draft(Request $request): BrowserAction
    {
        $kind = ActionKind::tryFrom(Str::lower(trim((string) ($request['aksi'] ?? ''))));

        if ($kind === null || $kind === ActionKind::Open) {
            throw new InvalidBrowserAction('Belum dikerjakan. Pilih aksi: '.implode(', ', ActionKind::onPage()).'.');
        }

        $url = $this->turn->requirePage();
        $action = new BrowserAction(['kind' => $kind, 'arguments' => $request->all(), 'site' => SiteAddress::host($url), 'url' => $url]);

        if ($kind->needsText() && ($action->text() === '' || mb_strlen($action->text()) > (int) config('chat.browser.max_text'))) {
            throw new InvalidBrowserAction('Belum dikerjakan. Isi teks, paling panjang '.config('chat.browser.max_text').' huruf.');
        }

        if ($kind->needsElement()) {
            $this->aim($action, $kind);
        } elseif ($kind === ActionKind::Back) {
            $this->ensureCanGoBack();
        }

        return $action;
    }

    private function aim(BrowserAction $action, ActionKind $kind): void
    {
        throw_if($action->number() < 1, InvalidBrowserAction::class, 'Belum dikerjakan. Isi nomor elemennya, seperti yang tertulis di isi halaman.');

        $element = $this->turn->tab()->find($action->number());

        if ($element->isPrivate && $kind === ActionKind::Type) {
            // Pengguna yang akan mengisinya, jadi tabnya ditampilkan.
            $this->turn->tab()->show();
        }

        $this->ensureUsable($element, $kind);

        $sends = $element->kind === 'submit' || $action->sends();
        $reason = match ($kind) {
            ActionKind::Click => ActionRisk::ofClick($element),
            ActionKind::Type => $action->sends() ? ActionRisk::ofEnter($element) : null,
            default => null,
        } ?? ($kind === ActionKind::Type && $this->turn->files->isSecret() ? 'Percakapan ini memuat data khusus model lokal. Pastikan teksnya memang boleh dikirim ke situs ini.' : null);

        $action->fill([
            'asks' => $reason === null ? null : BrowserAction::ASKS_ACTION,
            'reason' => $reason,
            'url' => $element->url,
            'label' => $element->label,
            'target' => $element->target,
            'fields' => $reason !== null && $sends ? $element->fields : [],
        ]);
    }

    /**
     * @throws InvalidBrowserAction
     */
    private function ensureUsable(PageElement $element, ActionKind $kind): void
    {
        $scheme = Str::lower(Str::before((string) $element->target, ':'));
        $isWeb = in_array($scheme, ['http', 'https'], true);

        $problem = match (true) {
            $element->isDisabled => 'Elemen ini sedang mati. Mungkin ada isian lain yang harus dilengkapi dulu.',
            $element->kind === 'file' => 'Mengunggah file belum didukung. Minta pengguna melakukannya sendiri di jendela browser.',
            $element->isPrivate && $kind === ActionKind::Type => 'Kolom ini hanya boleh diisi pengguna. Minta pengguna mengisinya sendiri di jendela browser, lalu selesaikan jawabanmu dan tunggu sampai pengguna bilang sudah.',
            $kind === ActionKind::Type && $element->kind !== 'text' => 'Elemen ini bukan kolom tulisan. Pakai klik atau pilih.',
            $kind === ActionKind::Choose && $element->kind !== 'choice' => 'Elemen ini bukan daftar pilihan biasa. Klik dulu elemennya, lalu klik opsinya.',
            $kind === ActionKind::Click && $element->kind === 'choice' => 'Ini daftar pilihan. Pakai aksi pilih dengan nama opsinya di teks.',
            $kind === ActionKind::Click && $element->kind === 'link' && ! $isWeb && $scheme !== 'javascript' => 'Tautan ini bukan halaman web, jadi tidak bisa dibuka.',
            $kind === ActionKind::Click && $element->kind === 'link' && $isWeb && ! $this->turn->allows((string) $element->target) => BrowserRunner::blocked((string) $element->target),
            default => null,
        };

        if ($problem !== null) {
            throw new InvalidBrowserAction("Belum dikerjakan. {$problem}");
        }
    }

    private function ensureCanGoBack(): void
    {
        $previous = $this->turn->tab()->previousUrl();

        if ($previous === null || ! $this->turn->allows($previous)) {
            throw new InvalidBrowserAction('Belum dikerjakan. Tidak ada halaman sebelumnya yang boleh dibuka. Pakai buka_situs.');
        }
    }
}
