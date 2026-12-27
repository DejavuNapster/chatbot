<?php

namespace App\Http\Requests;

use App\Mcp\ServerRules;
use App\Models\ToolServer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ToolServerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::squish($this->input('name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = ServerRules::for($this->changing());

        // Sakelarnya bisa diganti tanpa mengirim isinya.
        return $this->hasContent() ? $rules : array_intersect_key($rules, ['is_active' => true, 'local_only' => true]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ServerRules::messages();
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return $this->hasContent() ? ServerRules::details($this->validated(), $this->changing()) : $this->validated();
    }

    private function hasContent(): bool
    {
        return $this->isMethod('post') || $this->has('transport');
    }

    private function changing(): ?ToolServer
    {
        return $this->route('server');
    }
}
