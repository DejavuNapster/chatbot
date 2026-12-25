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

    public function shortName(): string
    {
        return match ($this) {
            self::Anthropic => 'Claude',
            self::Gemini => 'Gemini',
            self::OpenAi => 'OpenAI',
            self::OpenAiCompatible => 'OpenAI-compatible',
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

    /**
     * Halaman tempat pengguna melihat kredit dan tagihannya.
     */
    public function billingUrl(): ?string
    {
        return match ($this) {
            self::Anthropic => 'https://platform.claude.com/spending/billing',
            self::Gemini => 'https://aistudio.google.com/billing',
            self::OpenAi, self::OpenAiCompatible => null,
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
