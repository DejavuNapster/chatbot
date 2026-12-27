<?php

namespace App\Ai\Tools;

use App\Desktop\DesktopKind;
use App\Desktop\DesktopRisk;
use App\Desktop\InvalidDesktopAction;
use App\Desktop\KeyCombo;
use App\Desktop\WindowElement;
use App\Models\DesktopAction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;

class UseApp extends DesktopTool
{
    public function name(): string
    {
        return 'pakai_aplikasi';
    }

    public function description(): string
    {
        return 'Klik, ketik, pilih, gulir, atau tekan pintasan di jendela aplikasi yang terakhir dibuka. Nomornya diambil dari tanda kurung siku di isi jendela, misalnya [12 tombol: Simpan].';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'aksi' => $schema->string()->enum(DesktopKind::inWindow())
                ->description('klik: tekan tombol, menu, centang, atau item; ketik: ganti seluruh isi kolom; pilih: pilih opsi di daftar; gulir: lihat ke bawah; pintasan: tekan tombol keyboard')->required(),
            'nomor' => $schema->integer()->description('Nomor elemen, untuk klik, ketik, dan pilih'),
            'teks' => $schema->string()->description('Teks untuk ketik, nama opsi untuk pilih, pintasan misalnya ctrl+s, atau atas untuk menggulir ke atas'),
            'enter' => $schema->boolean()->description('Untuk ketik: tekan Enter sesudahnya'),
        ];
    }

    protected function draft(Request $request): DesktopAction
    {
        $kind = DesktopKind::tryFrom(Str::lower(trim((string) ($request['aksi'] ?? ''))));

        if ($kind === null || $kind === DesktopKind::Open) {
            throw new InvalidDesktopAction('Belum dikerjakan. Pilih aksi: '.implode(', ', DesktopKind::inWindow()).'.');
        }

        $window = $this->turn->current();
        $action = new DesktopAction(['kind' => $kind, 'arguments' => $request->all(), 'app' => $window->key, 'app_name' => $window->name, 'handle' => $window->handle, 'window' => $window->title]);

        if ($kind->needsText() && ($action->text() === '' || mb_strlen($action->text()) > (int) config('chat.desktop.max_text'))) {
            throw new InvalidDesktopAction('Belum dikerjakan. Isi teks, paling panjang '.config('chat.desktop.max_text').' huruf.');
        }

        if ($kind->needsElement() || ($kind === DesktopKind::Scroll && $action->number() > 0)) {
            $this->aim($action, $kind);
        } elseif ($kind === DesktopKind::Shortcut) {
            $this->ask($action->fill(['label' => KeyCombo::from($action->text())->label]), 'Pintasan keyboard bisa melakukan apa saja di aplikasi ini.');
        }

        return $action;
    }

    private function aim(DesktopAction $action, DesktopKind $kind): void
    {
        throw_if($action->number() < 1, InvalidDesktopAction::class, 'Belum dikerjakan. Isi nomor elemennya, seperti yang tertulis di isi jendela.');

        $element = $this->turn->view()->elements[$action->number()] ?? throw new InvalidDesktopAction("Belum dikerjakan. Nomor {$action->number()} tidak ada di jendela ini sekarang. Baca lagi dengan baca_aplikasi.");
        $this->ensureUsable($element, $kind);
        $action->fill(['target' => $element->target(), 'label' => $element->label()]);

        $reason = match ($kind) {
            DesktopKind::Click => DesktopRisk::ofClick($action->app, $element),
            DesktopKind::Type => ($element->isFromPicture() ? $this->reasonToCheckText($action) : null) ?? DesktopRisk::ofFilling($action->app, $element) ?? ($action->sends() ? DesktopRisk::ofEnter($element) : null) ?? $this->reasonToCheckText($action),
            DesktopKind::Choose => DesktopRisk::ofFilling($action->app, $element),
            default => null,
        };

        if ($reason !== null) {
            $this->ask($action, $reason);
        }
    }

    /** Yang sudah terisi ikut di kartunya, karena tombolnya bisa mengirim atau menyimpan semua itu. */
    private function ask(DesktopAction $action, string $reason): void
    {
        $action->fill([
            'asks' => DesktopAction::ASKS_ACTION,
            'reason' => $reason,
            'fields' => $action->kind === DesktopKind::Choose || ($action->kind === DesktopKind::Type && ! $action->sends()) ? [] : $this->turn->view()->filled(),
        ]);
    }

    /** Aplikasinya bisa mengirim teks ke luar, misalnya aplikasi pesan. */
    private function reasonToCheckText(DesktopAction $action): ?string
    {
        return match (true) {
            $this->turn->files->isSecret() => 'Percakapan ini memuat data khusus model lokal. Pastikan teksnya memang boleh ditulis di aplikasi ini.',
            $this->turn->files->hasReadOutside(exceptApp: $action->app) => 'Diminta setelah AI membaca halaman web atau aplikasi lain. Pastikan teksnya memang yang Anda minta.',
            default => null,
        };
    }

    /**
     * @throws InvalidDesktopAction
     */
    private function ensureUsable(WindowElement $element, DesktopKind $kind): void
    {
        $problem = match (true) {
            ! $element->isEnabled => 'Elemen ini sedang mati. Mungkin ada isian lain yang harus dilengkapi dulu.',
            $element->isPrivate() && $kind === DesktopKind::Type => 'Kolom ini hanya boleh diisi pengguna. Minta pengguna mengisinya sendiri di jendela aplikasinya, lalu selesaikan jawabanmu dan tunggu sampai pengguna bilang sudah.',
            $kind === DesktopKind::Type && $element->isReadOnly => 'Kolom ini hanya bisa dibaca.',
            $kind === DesktopKind::Type && ! $element->canBeTyped() => 'Elemen ini bukan kolom tulisan. Pakai klik atau pilih.',
            $kind === DesktopKind::Choose && ! in_array($element->type, ['ComboBox', 'Custom'], true) => 'Elemen ini bukan daftar pilihan. Klik saja item yang diinginkan.',
            $kind === DesktopKind::Click && $element->type === 'ComboBox' => 'Ini daftar pilihan. Pakai aksi pilih dengan nama opsinya di teks.',
            default => null,
        };

        if ($problem !== null) {
            throw new InvalidDesktopAction("Belum dikerjakan. {$problem}");
        }
    }
}
