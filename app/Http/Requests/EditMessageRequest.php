<?php

namespace App\Http\Requests;

use App\Models\Upload;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Pesan lama yang teksnya diubah. Lampirannya tetap yang semula.
 */
class EditMessageRequest extends SendMessageRequest
{
    public const MISSING = 'Pesan ini sudah tidak ada. Muat ulang halaman.';

    protected const UNREADABLE_IMAGE = 'Model ini tidak bisa membaca gambar. Pilih model lain untuk mengirim ulang pesan ini.';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return Arr::only(parent::rules(), ['model_id', 'effort', 'text']);
    }

    public function question(): ConversationMessage
    {
        return once(fn () => $this->route('conversation')->messages()->where('role', 'user')->find($this->route('message'))
            ?? throw ValidationException::withMessages(['conversation_id' => self::MISSING]));
    }

    /**
     * @return Collection<int, Upload>
     */
    public function chosenUploads(): Collection
    {
        return once(fn () => Upload::attachedTo($this->question()));
    }

    /** Lampiran yang sudah dihapus pengguna dilewati, seperti saat mengirim ulang. */
    protected function hasLostUploads(): bool
    {
        return false;
    }
}
