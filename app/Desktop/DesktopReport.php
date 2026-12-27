<?php

namespace App\Desktop;

use App\Models\DesktopAction;
use App\Pc\CommandStatus;

/**
 * Hasil satu tindakan di jendela aplikasi, sebagai jawaban atas panggilan dari model. Isi jendelanya ditambahkan alatnya sendiri.
 */
class DesktopReport
{
    public static function for(DesktopAction $action): string
    {
        return trim(match ($action->status) {
            CommandStatus::Finished => self::done($action).($action->handle === 0 ? ' Jendelanya tertutup sesudahnya.' : ''),
            CommandStatus::Failed => 'Tidak berhasil.',
            CommandStatus::Declined => $action->asks === DesktopAction::ASKS_APP
                ? 'Pengguna tidak mengizinkan aplikasi ini. Jangan memintanya lagi kecuali diminta.'
                : 'Pengguna menolak tindakan ini, jadi tidak dikerjakan. Jangan mengajukannya lagi kecuali diminta.',
            CommandStatus::Stopped => 'Pengguna menghentikan tindakan ini sebelum selesai.',
            CommandStatus::Interrupted => 'Tindakan ini terhenti di tengah jalan karena aplikasinya mati.',
            default => 'Tindakan ini tidak jadi dikerjakan.',
        }.' '.$action->note);
    }

    private static function done(DesktopAction $action): string
    {
        return match ($action->kind) {
            DesktopKind::Open => "{$action->app_name} terbuka.",
            DesktopKind::Click => "Sudah diklik: \"{$action->label}\".",
            DesktopKind::Type => $action->isOnPicture()
                ? "\"{$action->label}\" sudah diklik, lalu teksnya diketik".($action->sends() ? ' dan Enter ditekan' : '').'. Aplikasi ini tidak memastikan hasilnya, jadi periksa di bawah.'
                : "Kolom \"{$action->label}\" sudah diisi".($action->sends() ? ' dan Enter ditekan.' : '. Enter belum ditekan.'),
            DesktopKind::Choose => "Di \"{$action->label}\" sudah dipilih: \"{$action->text()}\".",
            DesktopKind::Scroll => 'Jendelanya digulir.',
            DesktopKind::Shortcut => "Pintasan {$action->label} sudah ditekan.",
        };
    }
}
