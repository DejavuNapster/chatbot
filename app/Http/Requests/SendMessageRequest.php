<?php

namespace App\Http\Requests;

use App\Ai\Effort;
use App\Models\ProviderModel;
use App\Models\Upload;
use App\Skills\SkillCall;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SendMessageRequest extends FormRequest
{
    protected const UNREADABLE_IMAGE = 'Model ini tidak bisa membaca gambar. Pilih model lain atau hapus gambarnya.';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'conversation_id' => ['nullable', 'string', 'exists:agent_conversations,id'],
            'model_id' => ['required', 'integer'],
            'effort' => ['nullable', Rule::enum(Effort::class)],
            // Hanya berlaku untuk percakapan baru. Sesudahnya mode izinnya tersimpan di percakapannya.
            'is_automatic' => ['boolean'],
            'text' => ['required', 'string'],
            'upload_ids' => ['array', 'max:'.config('chat.uploads.max_per_message')],
            'upload_ids.*' => ['uuid', 'distinct'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->chosenModel() === null) {
                    $validator->errors()->add('model_id', 'Model ini tidak tersedia. Pilih model lain.');
                } elseif ($this->chosenEffort() !== null && ! $this->chosenModel()->accepts($this->chosenEffort())) {
                    $validator->errors()->add('effort', 'Model ini tidak mendukung tingkat effort itu. Pilih tingkat lain.');
                } elseif ($this->hasLostUploads()) {
                    $validator->errors()->add('upload_ids', 'Ada lampiran yang sudah tidak tersedia. Unggah ulang filenya.');
                } elseif (! $this->chosenModel()->supports_images && $this->chosenUploads()->contains(fn (Upload $upload) => $upload->isImage())) {
                    $validator->errors()->add('model_id', static::UNREADABLE_IMAGE);
                } elseif ($problem = SkillCall::problemFor($this->string('text')->toString(), $this->chosenModel())) {
                    $validator->errors()->add('text', $problem);
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'conversation_id.exists' => 'Percakapan ini sudah tidak ada.',
            'model_id.required' => 'Pilih model terlebih dahulu.',
            'text.required' => 'Tulis pesan terlebih dahulu.',
            'effort' => 'Tingkat effort ini tidak dikenal.',
            'upload_ids.max' => 'Maksimal :max file per pesan.',
        ];
    }

    public function chosenModel(): ?ProviderModel
    {
        return once(fn () => ProviderModel::usable()->with('provider')->find($this->integer('model_id')));
    }

    public function chosenEffort(): ?Effort
    {
        return $this->enum('effort', Effort::class);
    }

    /**
     * @return Collection<int, Upload>
     */
    public function chosenUploads(): Collection
    {
        return once(fn () => Upload::query()
            ->whereKey($this->input('upload_ids', []))
            ->whereNull('conversation_id')
            ->orderBy('id')
            ->get());
    }

    protected function hasLostUploads(): bool
    {
        return $this->chosenUploads()->count() !== count($this->input('upload_ids', []));
    }
}
