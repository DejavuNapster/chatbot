import { describe, expect, it } from 'vitest';
import { calledSkill, suggestSkills } from './skill';

const skill = (name, when_to_use = '') => ({ name, when_to_use });
const RAPIKAN = skill('Rapikan', 'Saat meja kerja berantakan');
const UNDUHAN = skill('Rapikan Unduhan', 'Saat folder Unduhan penuh');
const LAPORAN = skill('Buat laporan (akhir-bulan)', 'Tutup buku');
const ALL = [LAPORAN, RAPIKAN, UNDUHAN];

describe('calledSkill', () => {
    it.each([
        ['/Rapikan Unduhan', UNDUHAN],
        ['  /rapikan  UNDUHAN, PDF biarkan', UNDUHAN],
        ['/Rapikan Unduhanku', RAPIKAN],
        ['/Rapikan\nmeja', RAPIKAN],
        ['/buat laporan (akhir-bulan) Juni', LAPORAN],
        ['/Rapi', null],
        ['tolong /Rapikan', null],
        ['', null],
    ])('mengenali skill di awal %j', (text, expected) => {
        expect(calledSkill(text, ALL)).toBe(expected);
    });
});

describe('suggestSkills', () => {
    it.each([
        ['semua skill setelah garis miring', '/', ALL],
        ['nama yang cocok di awal didahulukan', '/r', [RAPIKAN, UNDUHAN, LAPORAN]],
        ['kata dari kapan dipakai', '/penuh', [UNDUHAN]],
        ['nama lengkap yang juga awal nama lain', '/rapikan', [RAPIKAN, UNDUHAN]],
        ['nama lengkap tanpa kemungkinan lain', '/rapikan unduhan', []],
        ['catatan setelah nama', '/rapikan yang penuh', []],
        ['tidak ada yang cocok', '/etc/hosts', []],
        ['baris berikutnya', '/\nrapikan', []],
        ['bukan di awal', 'tolong /', []],
    ])('%s', (_, text, expected) => {
        expect(suggestSkills(text, ALL)).toEqual(expected);
    });
});
