<?php

namespace App\Http\Requests;

use App\Models\Skill;
use App\Skills\SkillRules;
use Illuminate\Foundation\Http\FormRequest;

class SkillRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(SkillRules::tidy($this->only(['name', 'when_to_use', 'steps'])));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = SkillRules::for($this->changing());

        return [
            // Tanda "Hanya model lokal" bisa diganti tanpa mengirim isinya.
            ...$this->isMethod('patch') ? array_map(fn (array $rule): array => ['sometimes', ...$rule], $rules) : $rules,
            'local_only' => ['sometimes', 'boolean'],
            ...SkillRules::files(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return SkillRules::messages();
    }

    private function changing(): ?Skill
    {
        return $this->route('skill') ?? $this->route('draft')?->skill;
    }
}
