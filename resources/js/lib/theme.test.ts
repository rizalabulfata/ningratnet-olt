import { describe, expect, it } from 'vitest';
import { APP_THEMES, THEME_OPTIONS, isAppTheme } from './theme.svelte';

describe('theme options', () => {
    it('exposes default and two additional visual themes', () => {
        expect(APP_THEMES).toEqual([
            'default',
            'noc-emerald',
            'midnight-telemetry',
        ]);
        expect(THEME_OPTIONS).toHaveLength(3);
        expect(THEME_OPTIONS.map((option) => option.value)).toEqual([
            ...APP_THEMES,
        ]);
    });

    it('validates allowed theme names with isAppTheme', () => {
        expect(isAppTheme('default')).toBe(true);
        expect(isAppTheme('noc-emerald')).toBe(true);
        expect(isAppTheme('midnight-telemetry')).toBe(true);
        expect(isAppTheme('unknown')).toBe(false);
        expect(isAppTheme(null)).toBe(false);
        expect(isAppTheme(undefined)).toBe(false);
    });

    it('defines both light and dark preview palettes for every theme', () => {
        for (const option of THEME_OPTIONS) {
            expect(option.preview.light.background).toBeTruthy();
            expect(option.preview.light.primary).toBeTruthy();
            expect(option.preview.dark.background).toBeTruthy();
            expect(option.preview.dark.primary).toBeTruthy();
        }
    });
});
