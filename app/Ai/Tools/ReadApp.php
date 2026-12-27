<?php

namespace App\Ai\Tools;

use App\Desktop\DesktopProblem;
use App\Desktop\DesktopStopped;
use App\Desktop\InvalidDesktopAction;
use App\Desktop\TurnDesktop;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ReadApp implements Tool
{
    public function __construct(private readonly TurnDesktop $turn) {}

    public function name(): string
    {
        return 'baca_aplikasi';
    }

    public function description(): string
    {
        return 'Baca lagi jendela aplikasi yang terakhir dibuka, bagian lainnya, atau hanya baris yang memuat kata tertentu.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'bagian' => $schema->integer()->description('Nomor bagian, mulai dari 1'),
            'cari' => $schema->string()->description('Kata yang dicari di seluruh jendela'),
            'gambar' => $schema->boolean()->description('Baca juga dari tangkapan layar, hanya kalau yang dibutuhkan tidak ada di teksnya'),
        ];
    }

    public function handle(Request $request): string
    {
        $words = is_string($request['cari'] ?? null) ? trim($request['cari']) : '';

        try {
            $window = $this->turn->read(filter_var($request['gambar'] ?? false, FILTER_VALIDATE_BOOL));
        } catch (DesktopProblem|InvalidDesktopAction $exception) {
            return $exception->getMessage();
        } catch (DesktopStopped) {
            return 'Pengguna menghentikan jawaban ini.';
        }

        $size = (int) config('chat.desktop.characters_per_part');

        return $words === '' ? $window->part((int) ($request['bagian'] ?? 1), $size) : $window->search($words, $size);
    }
}
