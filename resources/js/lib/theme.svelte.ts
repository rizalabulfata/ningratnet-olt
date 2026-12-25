import type { Appearance, AppTheme, ResolvedAppearance } from '@/types';

export type { Appearance, AppTheme, ResolvedAppearance };

export type ThemePreviewPalette = {
    background: string;
    sidebar: string;
    card: string;
    primary: string;
    accent: string;
    foreground: string;
    border: string;
};

export type ThemeOption = {
    value: AppTheme;
    label: string;
    tagline: string;
    description: string;
    radius: string;
    preview: {
        light: ThemePreviewPalette;
        dark: ThemePreviewPalette;
    };
};

export const APP_THEMES: readonly AppTheme[] = [
    'default',
    'noc-emerald',
    'midnight-telemetry',
] as const;

export const THEME_OPTIONS: readonly ThemeOption[] = [
    {
        value: 'default',
        label: 'Default',
        tagline: 'Vintage Telecom / CRT',
        description:
            'Aged paper & patch-cable teal in light mode; phosphor CRT terminal in dark mode.',
        radius: '0.25rem',
        preview: {
            light: {
                background: 'oklch(0.935 0.03 85)',
                sidebar: 'oklch(0.9 0.04 82)',
                card: 'oklch(0.955 0.028 87)',
                primary: 'oklch(0.42 0.07 195)',
                accent: 'oklch(0.84 0.07 80)',
                foreground: 'oklch(0.27 0.04 60)',
                border: 'oklch(0.73 0.05 75)',
            },
            dark: {
                background: 'oklch(0.17 0.02 150)',
                sidebar: 'oklch(0.14 0.02 150)',
                card: 'oklch(0.2 0.025 150)',
                primary: 'oklch(0.82 0.17 145)',
                accent: 'oklch(0.85 0.15 85)',
                foreground: 'oklch(0.84 0.17 145)',
                border: 'oklch(0.38 0.07 150)',
            },
        },
    },
    {
        value: 'noc-emerald',
        label: 'Fiber NOC',
        tagline: 'Optical Precision',
        description:
            'Crisp slate-graphite consoles, optical emerald & cyan signals, and sharp technical geometry.',
        radius: '0.375rem',
        preview: {
            light: {
                background: 'oklch(0.975 0.006 210)',
                sidebar: 'oklch(0.955 0.01 215)',
                card: 'oklch(0.998 0.002 210)',
                primary: 'oklch(0.54 0.145 162)',
                accent: 'oklch(0.62 0.12 198)',
                foreground: 'oklch(0.2 0.02 225)',
                border: 'oklch(0.87 0.014 215)',
            },
            dark: {
                background: 'oklch(0.145 0.014 225)',
                sidebar: 'oklch(0.125 0.014 225)',
                card: 'oklch(0.185 0.016 225)',
                primary: 'oklch(0.72 0.165 162)',
                accent: 'oklch(0.74 0.12 198)',
                foreground: 'oklch(0.93 0.01 210)',
                border: 'oklch(0.29 0.018 225)',
            },
        },
    },
    {
        value: 'midnight-telemetry',
        label: 'Midnight Telemetry',
        tagline: 'Nordic Mission Control',
        description:
            'Deep midnight navy & indigo-porcelain surfaces with electric violet and warm amber signals.',
        radius: '0.625rem',
        preview: {
            light: {
                background: 'oklch(0.975 0.008 265)',
                sidebar: 'oklch(0.952 0.015 268)',
                card: 'oklch(0.998 0.003 265)',
                primary: 'oklch(0.51 0.21 268)',
                accent: 'oklch(0.76 0.14 78)',
                foreground: 'oklch(0.21 0.035 268)',
                border: 'oklch(0.87 0.02 268)',
            },
            dark: {
                background: 'oklch(0.145 0.028 268)',
                sidebar: 'oklch(0.125 0.028 268)',
                card: 'oklch(0.19 0.032 268)',
                primary: 'oklch(0.69 0.19 272)',
                accent: 'oklch(0.82 0.15 80)',
                foreground: 'oklch(0.94 0.012 265)',
                border: 'oklch(0.3 0.038 268)',
            },
        },
    },
] as const;

export type ThemeState = {
    appearance: {
        value: Appearance;
    };
    theme: {
        value: AppTheme;
    };
    resolvedAppearance: () => ResolvedAppearance;
    updateAppearance: (value: Appearance) => void;
    updateTheme: (value: AppTheme) => void;
};

const appearance = $state<{ value: Appearance }>({ value: 'system' });
const theme = $state<{ value: AppTheme }>({ value: 'default' });
const systemPrefersDark = $state<{ value: boolean }>({ value: false });

let themeChangeMediaQuery: MediaQueryList | null = null;

export const isAppTheme = (value: unknown): value is AppTheme => {
    return (
        typeof value === 'string' &&
        (APP_THEMES as readonly string[]).includes(value)
    );
};

const prefersDark = (): boolean => {
    if (typeof window === 'undefined') {
        return false;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

const isDarkMode = (value: Appearance): boolean => {
    return value === 'dark' || (value === 'system' && systemPrefersDark.value);
};

const getResolvedAppearance = (): ResolvedAppearance => {
    return isDarkMode(appearance.value) ? 'dark' : 'light';
};

const setCookie = (name: string, value: string, days = 365): void => {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;
    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const applyAppearance = (value: Appearance): void => {
    if (typeof document === 'undefined') {
        return;
    }

    const isDark = isDarkMode(value);
    document.documentElement.classList.toggle('dark', isDark);
    document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';
};

const applyColorTheme = (value: AppTheme): void => {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.dataset.theme = value;
};

const getStoredAppearance = (): Appearance => {
    if (typeof window === 'undefined') {
        return 'system';
    }

    const stored = localStorage.getItem('appearance');

    return stored === 'light' || stored === 'dark' || stored === 'system'
        ? stored
        : 'system';
};

const getStoredTheme = (): AppTheme => {
    if (typeof window === 'undefined') {
        return 'default';
    }

    const stored = localStorage.getItem('theme');

    return isAppTheme(stored) ? stored : 'default';
};

const handleSystemThemeChange = (): void => {
    systemPrefersDark.value = prefersDark();
    applyAppearance(appearance.value);
};

const detachThemeChangeListener = (): void => {
    if (!themeChangeMediaQuery) {
        return;
    }

    themeChangeMediaQuery.removeEventListener(
        'change',
        handleSystemThemeChange,
    );
    themeChangeMediaQuery = null;
};

export function initializeTheme(): () => void {
    if (typeof window === 'undefined') {
        return () => {};
    }

    systemPrefersDark.value = prefersDark();

    if (!localStorage.getItem('appearance')) {
        localStorage.setItem('appearance', 'system');
        setCookie('appearance', 'system');
    }

    if (!localStorage.getItem('theme')) {
        localStorage.setItem('theme', 'default');
        setCookie('theme', 'default');
    }

    appearance.value = getStoredAppearance();
    theme.value = getStoredTheme();

    applyAppearance(appearance.value);
    applyColorTheme(theme.value);

    detachThemeChangeListener();
    themeChangeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
    themeChangeMediaQuery.addEventListener('change', handleSystemThemeChange);

    return detachThemeChangeListener;
}

export function updateAppearance(value: Appearance): void {
    appearance.value = value;

    if (typeof window !== 'undefined') {
        localStorage.setItem('appearance', value);
    }

    setCookie('appearance', value);
    applyAppearance(value);
}

export function updateTheme(value: AppTheme): void {
    const nextTheme = isAppTheme(value) ? value : 'default';
    theme.value = nextTheme;

    if (typeof window !== 'undefined') {
        localStorage.setItem('theme', nextTheme);
    }

    setCookie('theme', nextTheme);
    applyColorTheme(nextTheme);
}

export function themeState(): ThemeState {
    return {
        appearance,
        theme,
        resolvedAppearance: getResolvedAppearance,
        updateAppearance,
        updateTheme,
    };
}
