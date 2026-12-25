<?php

namespace App\Http\Requests;

use App\Ai\ProviderDriver;
use App\Models\Provider;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConnectionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'driver' => [
                'bail',
                'required',
                Rule::enum(ProviderDriver::class)->only([ProviderDriver::Gemini, ProviderDriver::Anthropic, ProviderDriver::ClaudeSubscription, ProviderDriver::GeminiSubscription]),
                function (string $attribute, string $value, Closure $fail): void {
                    $driver = ProviderDriver::from($value);

                    if (Provider::query()->where('driver', $driver)->exists()) {
                        $fail($driver->shortName().' sudah ada di halaman Model.'.($driver->usesAccount() ? '' : ' Ganti key-nya lewat tombol Ubah.'));
                    }
                },
            ],
            // Baris baru di dalam key akan menambah header lain ke permintaannya.
            'api_key' => [Rule::excludeIf($this->enum('driver', ProviderDriver::class)?->usesAccount() ?? false), 'bail', 'required', 'string', 'max:1000', 'regex:/^[\x21-\x7E]+$/D'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'driver.required' => 'Pilih penyedia yang akan dihubungkan.',
            'driver.enum' => 'Penyedia ini belum punya panduan. Pakai Tambah provider.',
            'api_key.required' => 'Tempel API key-nya dulu.',
            'api_key.regex' => 'API key tidak boleh berisi spasi atau baris baru.',
        ];
    }
}
