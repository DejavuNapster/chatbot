/** Panduan untuk penyedia yang bisa disambungkan langkah demi langkah. */
export const GUIDES = [
    {
        driver: 'claude-subscription',
        name: 'Claude',
        steps: ['account', 'model'],
        usage: 'Ini memakai sedikit kuota langganan.',
    },
    {
        driver: 'gemini-subscription',
        name: 'Gemini',
        steps: ['account', 'model'],
        usage: 'Ini memakai sedikit kuota langganan. Yang pertama lebih lama, karena Antigravity diperiksa dulu.',
    },
    {
        driver: 'gemini',
        name: 'Gemini',
        button: 'Gemini dengan API key',
        steps: ['key', 'paste', 'model'],
        usage: 'Ini memakai sedikit kredit.',
        keyPage: 'Google AI Studio',
        keyUrl: 'https://aistudio.google.com/apikey',
        credit: 'Langganan Google AI Pro dan Ultra memuat kredit API bulanan yang harus diklaim dulu. Langganan Plus tidak memuatnya.',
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

/** Panduan API key yang ditawarkan di dalam panduan langganan penyedia yang sama. */
const KEY_GUIDES = { 'claude-subscription': 'anthropic', 'gemini-subscription': 'gemini' };

export function availableGuides(providers) {
    return GUIDES.filter((guide) => !providers.some(({ driver }) => driver === guide.driver));
}

export function keyGuideFor(guide, guides) {
    return guides.find(({ driver }) => driver === KEY_GUIDES[guide.driver]) ?? null;
}

/** Tombol untuk panduan yang belum ditawarkan di dalam panduan lain, supaya tidak ganda. */
export function guideButtons(guides) {
    return guides.filter((guide) => !guides.some((other) => keyGuideFor(other, guides) === guide));
}

/** Program resmi untuk setiap langganan, dan penjelasannya untuk pengguna. */
export const ACCOUNTS = {
    'claude-subscription': {
        program: 'Claude Code',
        intro: 'Claude dipakai lewat Claude Code, program resmi Anthropic di PC ini.',
        page: 'Anthropic',
        install: 'irm https://claude.ai/install.ps1 | iex',
        installUrl: 'https://code.claude.com/docs/en/setup',
        dataNote: 'Kuotanya dibagi dengan pemakaian Claude Anda yang lain. Selain isi obrolan, Claude Code mengirim email akun, tanggal, dan versi Windows ke Anthropic.',
        reportsUsage: false,
    },
    'gemini-subscription': {
        program: 'Antigravity CLI',
        intro: 'Gemini dipakai lewat Antigravity CLI, program resmi Google di PC ini.',
        page: 'Google',
        install: 'irm https://antigravity.google/cli/install.ps1 | iex',
        installUrl: 'https://antigravity.google/docs/install/',
        dataNote: 'Kuotanya dibagi dengan pemakaian Antigravity Anda yang lain. Selama “Enable Telemetry” menyala di pengaturan Antigravity, Google boleh memakai isi obrolan untuk mengembangkan produknya. Matikan di sana kalau tidak mau.',
        reportsUsage: true,
    },
};

/**
 * @param {{ remaining: number, resets_at: number }|null} usage dari server, dengan waktu dalam detik Unix
 */
export function describeUsage(usage) {
    if (!usage) {
        return 'Sisa kuota belum bisa diperiksa.';
    }

    const time = new Date(usage.resets_at * 1000).toLocaleString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' });

    // Dibulatkan ke bawah, supaya kuota yang hampir habis tidak terlihat masih ada.
    return `Sisa kuota ${Math.floor(usage.remaining * 100)}%, pulih ${time}.`;
}

/** Keadaan program resminya menurut server, atau null kalau belum diperiksa. */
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

/** Antigravity tidak menyebutkan nama paketnya. */
export function signedInAs(driver, plan) {
    if (driver === 'gemini-subscription') {
        return 'Sudah login dengan akun Google.';
    }

    return `Sudah login dengan langganan Claude${plan ? ` ${plan[0].toUpperCase()}${plan.slice(1)}` : ''}.`;
}
