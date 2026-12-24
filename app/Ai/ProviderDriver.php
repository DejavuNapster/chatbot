<?php

namespace App\Ai;

enum ProviderDriver: string
{
    case Anthropic = 'anthropic';
    case Gemini = 'gemini';
    case OpenAi = 'openai';
    case OpenAiCompatible = 'openai-compatible';

    public function label(): string
    {
        return match ($this) {
            self::Anthropic => 'Claude (Anthropic)',
            self::Gemini => 'Gemini (Google)',
            self::OpenAi => 'OpenAI',
            self::OpenAiCompatible => 'OpenAI-compatible (LM Studio dan lainnya)',
        };
    }

    public function defaultUrl(): ?string
    {
        return match ($this) {
            self::Anthropic => 'https://api.anthropic.com/v1',
            self::Gemini => 'https://generativelanguage.googleapis.com/v1beta',
            self::OpenAi => 'https://api.openai.com/v1',
            self::OpenAiCompatible => null,
        };
    }

    public function requiresApiKey(): bool
    {
        return $this !== self::OpenAiCompatible;
    }

    public function supportsImagesByDefault(): bool
    {
        return $this !== self::OpenAiCompatible;
    }
}
