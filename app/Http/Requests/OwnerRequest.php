<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Nama dan kata sandi pemilik aplikasi, saat akunnya dibuat atau diubah.
 */
class OwnerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->name)) {
            $this->merge(['name' => Str::squish($this->name)]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $name = ['required', 'string', 'max:50'];
        // Bcrypt hanya membaca 72 byte pertama.
        $password = ['required', 'string', 'min:8', 'max:72', 'confirmed'];

        return match ($this->route()?->getName()) {
            'panel.account.name' => ['name' => $name],
            'panel.account.password' => ['current_password' => ['required', 'current_password'], 'password' => $password],
            default => ['name' => $name, 'password' => $password],
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Isi nama Anda.',
            'name.max' => 'Nama maksimal :max huruf.',
            'current_password.required' => 'Isi kata sandi Anda yang sekarang.',
            'current_password.current_password' => 'Kata sandi yang sekarang salah.',
            'password.required' => 'Isi kata sandi baru.',
            'password.min' => 'Kata sandi minimal :min huruf.',
            'password.max' => 'Kata sandi maksimal :max huruf.',
            'password.confirmed' => 'Kedua kata sandi tidak sama.',
        ];
    }
}
