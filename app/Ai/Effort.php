<?php

namespace App\Ai;

use App\Models\ProviderModel;

/**
 * Seberapa dalam model berpikir. Nilainya sama dengan yang dikenal penyedia.
 */
enum Effort: string
{
    case Off = 'off';
    /** Laporan model yang hanya bisa berpikir atau tidak. Pengguna memilih tingkat di bawah ini sebagai gantinya. */
    case On = 'on';

    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case ExtraHigh = 'xhigh';
    case Max = 'max';

    /**
     * Tingkat yang dikenal aplikasi ini, dari yang paling ringan.
     *
     * @param  array<int, mixed>  $reported  nama tingkat menurut penyedia
     * @return list<self>
     */
    public static function known(array $reported): array
    {
        return array_values(array_filter(self::cases(), fn (self $effort): bool => in_array($effort->value, $reported, true)));
    }

    /**
     * Isian tambahan di permintaan ke penyedia yang lewat SDK.
     *
     * @return array<string, mixed>
     */
    public function requestOptions(ProviderModel $model): array
    {
        return match (true) {
            $model->provider->driver === ProviderDriver::Anthropic => ['output_config' => ['effort' => $this->value]],
            $this === self::Off => ['reasoning_effort' => 'none'],
            // Model ini mengabaikan nama tingkat, tetapi mematuhi batas token. Tanpa batas, model berpikir selama yang dibutuhkannya.
            $model->onlyTogglesThinking() => array_filter(['thinking_budget_tokens' => config("chat.thinking_tokens.{$this->value}")]),
            default => ['reasoning_effort' => $this->value],
        };
    }
}
