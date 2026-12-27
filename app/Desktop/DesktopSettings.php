<?php

namespace App\Desktop;

use App\Models\DesktopApp;
use App\Models\Setting;

/**
 * Keadaan akses aplikasi untuk halaman pengaturannya.
 */
class DesktopSettings
{
    /**
     * @param  ?string  $conversationId  percakapan yang sedang dibuka, untuk menampilkan aplikasi yang diizinkan di sana
     * @return array{access: string, pictures: bool, apps: list<array{id: int, name: string, for_online: bool}>}
     */
    public static function summary(?string $conversationId = null): array
    {
        return [
            'access' => Setting::desktopAccess()->value,
            'pictures' => Setting::usesPictures(),
            'apps' => $conversationId === null ? [] : DesktopApp::summaries($conversationId),
        ];
    }
}
