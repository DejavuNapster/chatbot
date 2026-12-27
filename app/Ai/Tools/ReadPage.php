<?php

namespace App\Ai\Tools;

use App\Browser\BrowserProblem;
use App\Browser\BrowserStopped;
use App\Browser\InvalidBrowserAction;
use App\Browser\TurnBrowser;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ReadPage implements Tool
{
    public function __construct(private readonly TurnBrowser $turn) {}

    public function name(): string
    {
        return 'baca_halaman';
    }

    public function description(): string
    {
        return 'Baca lagi halaman yang sedang terbuka di browser, bagian lainnya, atau hanya baris yang memuat kata tertentu.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'bagian' => $schema->integer()->description('Nomor bagian, mulai dari 1'),
            'cari' => $schema->string()->description('Kata yang dicari di seluruh halaman'),
        ];
    }

    public function handle(Request $request): string
    {
        $words = is_string($request['cari'] ?? null) ? trim($request['cari']) : '';

        try {
            $this->turn->requirePage();
            $page = $this->turn->read();
        } catch (BrowserProblem|InvalidBrowserAction $exception) {
            return $exception->getMessage();
        } catch (BrowserStopped) {
            return 'Pengguna menghentikan jawaban ini.';
        }

        $size = (int) config('chat.browser.characters_per_part');

        return $words === '' ? $page->part((int) ($request['bagian'] ?? 1), $size) : $page->search($words, $size);
    }
}
