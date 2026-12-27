<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Kata sandi cadangan, saat membuat atau membuka filenya.
 */
class BackupRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return $this->routeIs('panel.backup.preview')
            ? ['file' => ['bail', 'required', 'file', 'max:'.config('chat.backup.max_kilobytes')], 'password' => ['required', 'string', 'max:200']]
            : ['password' => ['required', 'string', 'min:12', 'max:200', 'confirmed']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Pilih file cadangannya dulu.',
            'file.max' => 'File cadangan maksimal '.intdiv((int) config('chat.backup.max_kilobytes'), 1024).' MB.',
            'file.*' => 'File gagal diunggah. Coba lagi.',
            'password.required' => 'Isi kata sandi cadangan.',
            'password.min' => 'Kata sandi cadangan minimal :min huruf.',
            'password.max' => 'Kata sandi cadangan maksimal :max huruf.',
            'password.confirmed' => 'Kedua kata sandi tidak sama.',
        ];
    }
}
