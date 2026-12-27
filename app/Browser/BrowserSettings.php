<?php

namespace App\Browser;

use App\Models\BrowserSite;
use App\Models\Setting;

/**
 * Keadaan browser untuk halaman pengaturannya.
 */
class BrowserSettings
{
    /**
     * @param  ?string  $conversationId  percakapan yang sedang dibuka, untuk menampilkan situs yang diizinkan di sana
     * @return array{access: string, is_installed: bool, has_data: bool, sites: list<array{id: int, site: string, for_online: bool}>}
     */
    public static function summary(?string $conversationId = null): array
    {
        $program = app(BrowserProgram::class);

        return [
            'access' => Setting::browserAccess()->value,
            'is_installed' => $program->isInstalled(),
            'has_data' => $program->hasData(),
            'sites' => $conversationId === null ? [] : BrowserSite::summaries($conversationId),
        ];
    }
}
