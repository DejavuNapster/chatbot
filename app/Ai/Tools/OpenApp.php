<?php

namespace App\Ai\Tools;

use App\Desktop\AppCatalog;
use App\Desktop\AppGuard;
use App\Desktop\DesktopKind;
use App\Desktop\DesktopRunner;
use App\Desktop\InvalidDesktopAction;
use App\Desktop\PictureStore;
use App\Desktop\TurnDesktop;
use App\Models\DesktopAction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

class OpenApp extends DesktopTool
{
    public function __construct(TurnDesktop $turn, DesktopRunner $runner, PictureStore $pictures, private readonly AppCatalog $catalog)
    {
        parent::__construct($turn, $runner, $pictures);
    }

    public function name(): string
    {
        return 'buka_aplikasi';
    }

    public function description(): string
    {
        return 'Buka aplikasi di PC pengguna, atau pindah ke aplikasi yang sudah terbuka, lalu terima isi jendelanya. Aplikasi yang belum diizinkan ditanyakan dulu ke pengguna lewat tombol.';
    }

    public function schema(JsonSchema $schema): array
    {
        return ['nama' => $schema->string()->description('Nama aplikasi seperti di menu Start, misalnya Kalkulator, atau nama dokumen yang sedang terbuka')->required()];
    }

    protected function draft(Request $request): DesktopAction
    {
        $this->turn->ensureNotGuessing();

        try {
            $app = $this->catalog->find(is_string($request['nama'] ?? null) ? $request['nama'] : '');
        } catch (InvalidDesktopAction $exception) {
            $this->turn->missApp();

            throw $exception;
        }

        $refusal = AppGuard::refusal($app);

        if ($refusal !== null) {
            throw new InvalidDesktopAction("Tidak bisa dikerjakan. {$refusal}");
        }

        return new DesktopAction([
            'kind' => DesktopKind::Open,
            'asks' => $this->turn->allows($app->key) ? null : DesktopAction::ASKS_APP,
            'app' => $app->key,
            'app_name' => $app->name,
            'launch' => $app->launch,
            'handle' => $app->handle,
            'window' => $app->handle === null ? null : $app->title,
        ]);
    }
}
