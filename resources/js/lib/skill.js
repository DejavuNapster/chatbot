import { matches } from './search';

const escaped = (text) => text.replace(/[\\^$.*+?()[\]{}|/]/g, '\\$&');

/** Skill yang dipanggil di awal pesan. Aturannya sama dengan SkillCall di server. */
export function calledSkill(text, skills) {
    return (
        skills
            .toSorted((a, b) => b.name.length - a.name.length)
            .find(({ name }) => new RegExp(`^\\s*/${name.split(' ').map(escaped).join('\\s+')}(?![\\p{L}\\p{N}])`, 'iu').test(text)) ?? null
    );
}

/** Skill yang ditawarkan selama pengguna masih mengetik namanya. */
export function suggestSkills(text, skills) {
    if (!text.startsWith('/') || text.includes('\n')) {
        return [];
    }

    const typed = text.slice(1).toLowerCase();
    const beginning = skills.filter(({ name }) => name.toLowerCase().startsWith(typed));

    if (calledSkill(text, skills)) {
        // Namanya sudah lengkap. Yang ditulis sesudahnya adalah catatan, kecuali masih bisa menjadi nama lain.
        return beginning.length > 1 ? beginning : [];
    }

    return [...beginning, ...skills.filter((skill) => !beginning.includes(skill) && matches(typed, skill.name, skill.when_to_use))];
}
