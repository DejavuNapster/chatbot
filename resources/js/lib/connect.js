/** Panduan untuk penyedia yang bisa disambungkan langkah demi langkah. */
export const GUIDES = [
    {
        driver: 'claude-subscription',
        name: 'Claude',
        steps: ['account', 'model'],
        usage: 'Ini memakai sedikit jatah langganan.',
    },
    {
        driver: 'gemini',
        name: 'Gemini',
        steps: ['key', 'paste', 'model'],
        usage: 'Ini memakai sedikit kredit.',
        keyPage: 'Google AI Studio',
        keyUrl: 'https://aistudio.google.com/apikey',
        credit: 'Langganan Google AI Pro dan Ultra memuat kredit API bulanan. Kredit itu harus diklaim dulu di Google AI Studio.',
        creditUrl: 'https://aistudio.google.com/docs/google-ai-plans',
        warning: 'Di tingkat gratis, Google memakai isi percakapan untuk mengembangkan produknya. Jangan kirim hal pribadi kalau tagihannya belum aktif.',
    },
    {
        driver: 'anthropic',
        name: 'Claude',
        button: 'Claude dengan API key',
        steps: ['key', 'paste', 'model'],
        usage: 'Ini memakai sedikit kredit.',
        keyPage: 'Claude Console',
        keyUrl: 'https://platform.claude.com/settings/keys',
        credit: 'Langganan Max dan Ultra memuat kredit API bulanan yang harus diklaim dulu. Langganan Pro tidak memuatnya, jadi kreditnya dibeli terpisah.',
        creditUrl: 'https://platform.claude.com/docs/en/about-claude/api-credits-for-subscribers',
        warning: '',
    },
];

export function availableGuides(providers) {
    return GUIDES.filter((guide) => !providers.some(({ driver }) => driver === guide.driver));
}

/** Panduan API key Claude ditawarkan di dalam panduan langganannya, supaya tombolnya tidak ganda. */
export function guideButtons(guides) {
    return guides.filter(({ driver }) => driver !== 'anthropic' || !guides.some((guide) => guide.driver === 'claude-subscription'));
}

/** Keadaan Claude Code menurut server, atau null kalau belum diperiksa. */
export function signInState(status) {
    if (!status) {
        return null;
    }

    if (!status.installed) {
        return 'missing';
    }

    if (status.signed_in) {
        return 'ready';
    }

    return status.other_account ? 'other-account' : 'signed-out';
}

export function planName(plan) {
    return plan ? `Claude ${plan[0].toUpperCase()}${plan.slice(1)}` : 'Claude';
}
