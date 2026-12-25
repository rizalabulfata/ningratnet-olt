import { beforeEach, describe, expect, it } from 'vitest';
import {
    DEFAULT_LOCALE,
    getLocale,
    setLocale,
    t,
} from '@/lib/i18n.svelte';
import { en } from '@/locales/en';
import { id } from '@/locales/id';

describe('i18n', () => {
    beforeEach(() => {
        setLocale(DEFAULT_LOCALE, { persist: false });
    });

    it('has full key parity between en and id dictionaries', () => {
        const enKeys = Object.keys(en).sort();
        const idKeys = Object.keys(id).sort();

        expect(idKeys).toEqual(enKeys);

        for (const key of enKeys) {
            expect(en[key as keyof typeof en].trim().length).toBeGreaterThan(0);
            expect(id[key as keyof typeof id].trim().length).toBeGreaterThan(0);
        }
    });

    it('switches locale reactively and translates keys', () => {
        expect(getLocale()).toBe('en');
        expect(t('nav.dashboard')).toBe('Dashboard');

        setLocale('id', { persist: false });
        expect(getLocale()).toBe('id');
        expect(t('nav.dashboard')).toBe('Dasbor');
        expect(t('settings.appearance.title')).toBe('Pengaturan tampilan');
    });

    it('interpolates named parameters cleanly', () => {
        expect(
            t('common.page_of', { current: 2, last: 5, total: 48 }),
        ).toBe('Page 2 of 5 (48 total)');

        setLocale('id', { persist: false });
        expect(
            t('common.page_of', { current: 2, last: 5, total: 48 }),
        ).toBe('Halaman 2 dari 5 (48 total)');
    });

    it('preserves placeholders when params are missing and falls back to key for unknown keys', () => {
        expect(t('common.page_of', { current: 1 })).toBe(
            'Page 1 of {last} ({total} total)',
        );
        expect(t('untranslated.raw.label')).toBe('untranslated.raw.label');
    });
});
