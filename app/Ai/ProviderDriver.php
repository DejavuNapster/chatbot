<?php

namespace App\Ai;

enum ProviderDriver: string
{
    case Anthropic = 'anthropic';
    case ClaudeSubscription = 'claude-subscription';
    case Gemini = 'gemini';
    case GeminiSubscription = 'gemini-subscription';
    case OpenAi = 'openai';
    case OpenAiCompatible = 'openai-compatible';

    public function label(): string
    {
        return match ($this) {
            self::Anthropic => 'Claude (Anthropic)',
            self::ClaudeSubscription => 'Claude langganan, lewat Claude Code',
            self::Gemini => 'Gemini (Google)',
            self::GeminiSubscription => 'Gemini langganan, lewat Antigravity',
            self::OpenAi => 'OpenAI',
            self::OpenAiCompatible => 'OpenAI-compatible (LM Studio dan lainnya)',
        };
    }

    public function shortName(): string
    {
        return match ($this) {
            self::Anthropic => 'Claude',
            self::ClaudeSubscription => 'Claude (langganan)',
            self::Gemini => 'Gemini',
            self::GeminiSubscription => 'Gemini (langganan)',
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
            self::OpenAiCompatible, self::ClaudeSubscription, self::GeminiSubscription => null,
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
            self::OpenAi, self::OpenAiCompatible, self::ClaudeSubscription, self::GeminiSubscription => null,
        };
    }

    public function requiresApiKey(): bool
    {
        return $this !== self::OpenAiCompatible && ! $this->usesAccount();
    }

    /**
     * Penyedia yang dipakai lewat program resminya dengan akun pengguna, bukan lewat alamat dan API key.
     */
    public function usesAccount(): bool
    {
        return in_array($this, [self::ClaudeSubscription, self::GeminiSubscription], true);
    }

    public function supportsImagesByDefault(): bool
    {
        return $this !== self::OpenAiCompatible;
    }
}
