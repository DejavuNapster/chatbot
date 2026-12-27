<?php

namespace App\Console\Commands;

use App\Installation\DataFolder;
use App\Installation\PreparationFailed;
use App\Updates\SetupFolder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:prepare {--timezone=UTC : Zona waktu Windows, dipakai saat pertama kali}')]
#[Description('Siapkan folder data aplikasi hasil pemasangan. Dijalankan Chatbot.exe sebelum server menyala.')]
class PrepareApp extends Command
{
    public function handle(DataFolder $data, SetupFolder $setups): int
    {
        $folder = config('chat.data_folder');

        if (! is_string($folder)) {
            $this->line('Perintah ini hanya untuk aplikasi hasil pemasangan.');

            return self::FAILURE;
        }

        try {
            $data->prepare($folder, (string) $this->option('timezone'));
        } catch (PreparationFailed $exception) {
            $this->line($exception->getMessage());

            return self::FAILURE;
        }

        $setups->cleanUp();

        return self::SUCCESS;
    }
}
