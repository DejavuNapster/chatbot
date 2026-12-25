<?php

namespace App\Http\Requests;

use App\Memory\MemoryStore;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class MemoryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('text')) {
            $this->merge(['text' => Str::squish((string) $this->input('text'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'text' => [
                ...$this->isMethod('patch') ? ['sometimes'] : [],
                'bail', 'required', 'string', 'max:'.config('chat.memory.max_fact_length'), $this->canBeRemembered(...),
            ],
            'local_only' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'text.required' => 'Isi ingatannya.',
            'text.max' => 'Maksimal :max huruf.',
        ];
    }

    private function canBeRemembered(string $attribute, string $text, Closure $fail): void
    {
        $store = app(MemoryStore::class);
        $memory = $this->route('memory');

        if ($store->findSame($text, except: $memory) !== null) {
            $fail('Ini sudah diingat.');
        } elseif (! $store->hasRoomFor($text, replacing: $memory)) {
            $fail('Ingatan penuh. Hapus atau persingkat ingatan lain dulu.');
        }
    }
}
