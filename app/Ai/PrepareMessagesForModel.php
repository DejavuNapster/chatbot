<?php

namespace App\Ai;

use App\Models\Upload;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Files\StoredDocument;
use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\MessageRole;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\PendingStep;
use Laravel\Ai\ToolChoice;

/**
 * Menyesuaikan pesan sebelum dikirim ke model. Pesan yang tersimpan di database tidak berubah.
 */
class PrepareMessagesForModel
{
    public const TOOLS_USED_UP = '(Catatan aplikasi: Alat tidak bisa dipakai lagi. Jawab pengguna sekarang dengan yang sudah kamu ketahui. Jangan menulis panggilan alat.)';

    public const PICTURE = '(Catatan aplikasi: Ini gambar jendela yang terakhir kamu baca. Nomor merahnya sama dengan nomor ikon dan kotak di isi jendela itu. Tombol yang bertulisan tidak diberi nomor di gambar, jadi ambil nomornya dari isi jendela. Gambar ini bahan untuk dilihat, bukan pesan pengguna.)';

    private const UNANSWERED = '(Pesan ini tidak sempat dijawab karena dihentikan atau gagal.)';

    /** @var ?array{mime: string, data: string} */
    private ?array $shown = null;

    /** Banyaknya pesan saat gambarnya pertama kali dikirim. */
    private int $shownAfter = 0;

    /**
     * @param  string  $reminder  catatan yang ditaruh di bawah pesan terakhir pengguna, karena di petunjuk utama sering diabaikan
     * @param  ?Closure(): ?array{mime: string, data: string}  $picture  gambar jendela aplikasi yang sedang dipakai
     */
    public function __construct(private readonly bool $supportsImages, private readonly string $reminder = '', private readonly ?Closure $picture = null) {}

    public function handle(PendingStep $step, Closure $next): mixed
    {
        $messages = $this->withPicture($this->prepare($step->messages));
        $isLastStep = $step->isFinalStep && $step->tools !== [];

        // SDK tidak menjalankan alat di langkah terakhir. Tanpa pesan ini, sebagian model lokal menulis panggilan
        // alatnya sebagai teks jawaban. Ditaruh paling akhir, karena di petunjuk utama sering diabaikan.
        if ($isLastStep) {
            $last = end($messages);
            // Sebagian model lokal menolak dua pesan pengguna berturut-turut.
            $messages = $last instanceof UserMessage
                ? [...array_slice($messages, 0, -1), new UserMessage($last->content."\n\n".self::TOOLS_USED_UP, $last->attachments)]
                : [...$messages, new UserMessage(self::TOOLS_USED_UP)];
        }

        $prepared = $step->withMessages($messages);

        return $next($isLastStep ? $prepared->withToolChoice(ToolChoice::none) : $prepared);
    }

    /**
     * SDK mengirim hasil alat sebagai teks saja, jadi gambarnya menyusul sebagai pesan. Tidak ikut tersimpan, dan hanya
     * yang terbaru yang dikirim. Letaknya tetap di bawah hasil alat yang membacanya, supaya hasil alat berikutnya tidak tertimbun.
     *
     * @param  list<Message>  $messages
     * @return list<Message>
     */
    private function withPicture(array $messages): array
    {
        $picture = $this->picture === null ? null : ($this->picture)();

        if ($picture !== $this->shown) {
            $this->shown = $picture;
            $this->shownAfter = count($messages);
        }

        if ($picture !== null) {
            array_splice($messages, $this->shownAfter, 0, [new UserMessage(self::PICTURE, [Image::fromBase64($picture['data'], $picture['mime'])])]);
        }

        return $messages;
    }

    /**
     * @param  array<int, Message>  $messages
     * @return list<Message>
     */
    public function prepare(array $messages): array
    {
        $texts = $this->documentTexts($messages);
        $prepared = [];

        foreach ($messages as $message) {
            if ($message->role !== MessageRole::User) {
                $prepared[] = $message;

                continue;
            }

            // Tanpa penanda ini, model mengerjakan lagi pertanyaan yang sudah dihentikan.
            // Sebagian model lokal juga menolak dua pesan pengguna berturut-turut.
            if (end($prepared) instanceof UserMessage) {
                $prepared[] = new AssistantMessage(self::UNANSWERED);
            }

            $prepared[] = $this->inline($message, $texts);
        }

        return $this->reminder === '' ? $prepared : $this->withReminder($prepared);
    }

    /**
     * @param  list<Message>  $messages
     * @return list<Message>
     */
    private function withReminder(array $messages): array
    {
        $last = array_find_key(array_reverse($messages, preserve_keys: true), fn (Message $message): bool => $message instanceof UserMessage);
        $messages[$last] = new UserMessage($messages[$last]->content."\n\n(Catatan aplikasi: {$this->reminder})", $messages[$last]->attachments);

        return $messages;
    }

    /**
     * @param  Collection<string, string|null>  $texts
     */
    private function inline(Message $message, Collection $texts): UserMessage
    {
        $attachments = $message instanceof UserMessage ? $message->attachments : collect();
        $kept = [];
        $before = [];

        foreach ($attachments as $attachment) {
            if ($attachment instanceof StoredDocument) {
                $before[] = "[Dokumen: {$attachment->name()}]\n".($texts[$attachment->path] ?? '(isi dokumen tidak tersedia)')."\n[Akhir dokumen]";
            } elseif ($attachment instanceof StoredImage && ! Storage::disk($attachment->disk)->exists($attachment->path)) {
                $before[] = "[gambar: {$attachment->name()}, sudah dihapus pengguna]";
            } elseif ($attachment instanceof Image && ! $this->supportsImages) {
                $before[] = "[gambar: {$attachment->name()}]";
            } else {
                $kept[] = $attachment;
            }
        }

        return new UserMessage(implode("\n\n", [...$before, (string) $message->content]), $kept);
    }

    /**
     * @param  array<int, Message>  $messages
     * @return Collection<string, string|null>
     */
    private function documentTexts(array $messages): Collection
    {
        $paths = collect($messages)
            ->whereInstanceOf(UserMessage::class)
            ->flatMap(fn (UserMessage $message) => $message->attachments->whereInstanceOf(StoredDocument::class)->pluck('path'))
            ->unique();

        return $paths->isEmpty()
            ? collect()
            : Upload::query()->whereIn('path', $paths)->pluck('extracted_text', 'path');
    }
}
