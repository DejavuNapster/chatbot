<?php

namespace App\Browser;

use App\Models\BrowserAction;
use App\Pc\CommandStatus;

/**
 * Hasil satu tindakan di browser, sebagai jawaban atas panggilan dari model. Isi halamannya ditambahkan alatnya sendiri.
 */
class BrowserReport
{
    public static function for(BrowserAction $action): string
    {
        return trim(match ($action->status) {
            CommandStatus::Finished => self::done($action),
            CommandStatus::Failed => 'Tidak berhasil.',
            CommandStatus::Declined => $action->asks === BrowserAction::ASKS_SITE
                ? 'Pengguna tidak mengizinkan situs ini. Jangan memintanya lagi kecuali diminta.'
                : 'Pengguna menolak tindakan ini, jadi tidak dikerjakan. Jangan mengajukannya lagi kecuali diminta.',
            CommandStatus::Stopped => 'Pengguna menghentikan tindakan ini sebelum selesai.',
            CommandStatus::Interrupted => 'Tindakan ini terhenti di tengah jalan karena aplikasinya mati.',
            default => 'Tindakan ini tidak jadi dikerjakan.',
        }.' '.$action->note);
    }

    private static function done(BrowserAction $action): string
    {
        return match ($action->kind) {
            ActionKind::Open => 'Halaman dibuka.',
            ActionKind::Click => "Sudah diklik: \"{$action->label}\".",
            ActionKind::Type => "Kolom \"{$action->label}\" sudah diisi".($action->sends() ? ' dan Enter ditekan.' : '. Belum dikirim.'),
            ActionKind::Choose => "Di \"{$action->label}\" sudah dipilih: \"{$action->text()}\".",
            ActionKind::Scroll => 'Halaman digulir ke bawah.',
            ActionKind::Back => 'Kembali ke halaman sebelumnya.',
        };
    }
}
