/** Panduan untuk penyedia yang bisa disambungkan langkah demi langkah. */
export const GUIDES = [
    {
        driver: 'gemini',
        name: 'Gemini',
        keyPage: 'Google AI Studio',
        keyUrl: 'https://aistudio.google.com/apikey',
        credit: 'Langganan Google AI Pro dan Ultra memuat kredit API bulanan. Kredit itu harus diklaim dulu di Google AI Studio.',
        creditUrl: 'https://aistudio.google.com/docs/google-ai-plans',
        warning: 'Di tingkat gratis, Google memakai isi percakapan untuk mengembangkan produknya. Jangan kirim hal pribadi kalau tagihannya belum aktif.',
    },
    {
        driver: 'anthropic',
        name: 'Claude',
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
