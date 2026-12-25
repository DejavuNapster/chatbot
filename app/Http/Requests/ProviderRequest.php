<?php

namespace App\Http\Requests;

use App\Ai\ProviderDriver;
use App\Models\Provider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProviderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Alamat, key, dan tempat berjalannya ditentukan program resminya.
        if ($this->isForAccount()) {
            return ['name' => ['required', 'string', 'max:100'], 'is_active' => ['boolean']];
        }

        $driver = ProviderDriver::tryFrom($this->string('driver')->toString());
        $hasStoredKey = filled($this->route('provider')?->api_key);

        return [
            'name' => ['required', 'string', 'max:100'],
            'driver' => ['required', Rule::enum(ProviderDriver::class)->except([ProviderDriver::ClaudeSubscription, ProviderDriver::GeminiSubscription])],
            'url' => [Rule::requiredIf($driver === ProviderDriver::OpenAiCompatible), 'nullable', 'url:http,https', 'max:255'],
            'api_key' => [Rule::requiredIf(($driver?->requiresApiKey() ?? false) && ! $hasStoredKey), 'nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
            'is_local' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Isi nama provider.',
            'driver.*' => 'Pilih jenis provider.',
            'url.required' => 'Isi alamat server, misalnya http://localhost:1234/v1.',
            'url.url' => 'Alamat server harus diawali http:// atau https://.',
            'api_key.required' => 'Isi API key.',
        ];
    }

    /**
     * API key yang dikosongkan berarti tidak diubah. Tanda lokal mengikuti alamat kalau tidak dikirim.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $details = $this->validated();

        if ($this->isForAccount()) {
            return $details;
        }

        if (blank($details['api_key'] ?? null)) {
            unset($details['api_key']);
        }

        $details['is_local'] ??= Provider::runsOnThisComputer($details['url'] ?? null);

        return $details;
    }

    private function isForAccount(): bool
    {
        return $this->route('provider')?->driver->usesAccount() ?? false;
    }
}
