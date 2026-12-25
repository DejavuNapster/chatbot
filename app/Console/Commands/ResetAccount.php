<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Signature('account:reset')]
#[Description('Hapus nama dan kata sandi login supaya bisa dibuat lagi. Data lain tidak berubah.')]
class ResetAccount extends Command
{
    public function handle(): int
    {
        $this->line('Nama dan kata sandi login akan dihapus. Percakapan, ingatan, dan pengaturan tidak berubah.');

        if (! $this->confirm('Lanjutkan?')) {
            $this->line('Dibatalkan. Tidak ada yang berubah.');

            return self::SUCCESS;
        }

        DB::transaction(function (): void {
            User::owner()->update(['password' => Str::random(40)]);
            Setting::forgetAccount();
            DB::table(config('session.table'))->delete();
        });

        $this->info('Selesai. Buka lagi aplikasinya untuk membuat nama dan kata sandi baru.');

        return self::SUCCESS;
    }
}
