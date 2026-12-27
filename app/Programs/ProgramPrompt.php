<?php

namespace App\Programs;

use App\Ai\PrepareMessagesForModel;
use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;

/**
 * Menulis riwayat menjadi satu pesan, karena program resmi hanya menerima pesan pengguna.
 */
class ProgramPrompt
{
    private const HISTORY = '(Catatan aplikasi: Di bawah ini percakapan sejauh ini. [Pengguna] adalah pesan pengguna, [Kamu] adalah jawabanmu, dan [Hasil alat] adalah balasan alat. '
        .'Alat yang hanya membaca atau mencari tidak dicantumkan di jawaban lama, jadi jangan menyimpulkan bahwa kamu tidak memakainya. '
        .'Balas pesan pengguna yang terakhir saja. Jangan menulis tanda dalam kurung siku itu di jawabanmu. Kalau perlu alat, panggil alatnya, jangan menulis panggilannya sebagai teks.)';

    private const CONTINUE = '(Catatan aplikasi: Jawabanmu yang terakhir belum selesai. Lanjutkan memakai hasil alat di atas, tanpa mengulang kalimat yang sudah kamu tulis.)';

    /**
     * @param  list<Message>  $messages  riwayat yang sudah disiapkan, diakhiri pesan yang harus dijawab
     * @param  bool  $isResuming  benar kalau jawaban terakhir dijeda dan sekarang dilanjutkan
     * @param  ?array{mime: string, data: string}  $picture  gambar yang menyertai hasil alat terakhir
     * @return list<array<string, string>> potongan teks, dan gambar dalam base64
     */
    public static function content(array $messages, bool $isResuming = false, ?array $picture = null): array
    {
        if (count($messages) === 1 && $messages[0] instanceof UserMessage) {
            return [...self::images($messages[0]), self::text((string) $messages[0]->content)];
        }

        return [
            self::text(self::HISTORY),
            ...array_merge(...array_map(self::blocks(...), $messages)),
            ...match (true) {
                $picture !== null => self::picture($picture),
                $isResuming => [self::text(self::CONTINUE)],
                default => [],
            },
        ];
    }

    /**
     * Gambar yang menyusul hasil alat, di tengah jawaban yang belum selesai.
     *
     * @param  array{mime: string, data: string}  $picture
     * @return list<array<string, string>>
     */
    public static function picture(array $picture): array
    {
        return [['type' => 'image', ...$picture], self::text(PrepareMessagesForModel::PICTURE), self::text(self::CONTINUE)];
    }

    /**
     * Riwayat tanpa gambarnya, satu teks untuk setiap pesan.
     *
     * @param  list<Message>  $messages
     * @return list<string>
     */
    public static function transcript(array $messages): array
    {
        return array_map(fn (Message $message): string => implode("\n\n", array_column(self::blocks($message), 'text')), $messages);
    }

    /**
     * @return list<array<string, string>>
     */
    private static function blocks(Message $message): array
    {
        return match (true) {
            $message instanceof UserMessage => [...self::images($message), self::text("[Pengguna]\n{$message->content}")],
            $message instanceof ToolResultMessage => $message->toolResults
                ->map(fn (ToolResult $result): array => self::text("[Hasil alat {$result->name}]\n{$result->text()}"))->values()->all(),
            $message instanceof AssistantMessage => [
                ...trim((string) $message->content) === '' ? [] : [self::text("[Kamu]\n{$message->content}")],
                ...$message->toolCalls->map(fn (ToolCall $call): array => self::text(
                    "[Kamu memanggil alat {$call->name}]\n".json_encode((object) $call->arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
                ))->values()->all(),
            ],
            default => [],
        };
    }

    /**
     * @return list<array<string, string>>
     */
    private static function images(UserMessage $message): array
    {
        return $message->attachments->whereInstanceOf(StoredImage::class)->map(fn (StoredImage $image): array => [
            'type' => 'image', 'mime' => $image->mimeType(), 'data' => base64_encode($image->content()),
        ])->values()->all();
    }

    /**
     * @return array{type: string, text: string}
     */
    private static function text(string $text): array
    {
        return ['type' => 'text', 'text' => $text];
    }
}
