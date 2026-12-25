import { en } from '@/locales/en';
import { id } from '@/locales/id';

export type Locale = 'en' | 'id';
export type TranslationParams = Record<string, string | number>;

export const SUPPORTED_LOCALES: readonly Locale[] = ['en', 'id'] as const;
export const DEFAULT_LOCALE: Locale = 'en';

const STORAGE_KEY = 'locale';

const dictionaries: Record<Locale, Record<string, string>> = {
    en,
    id,
};

const localeState = $state<{ value: Locale }>({ value: DEFAULT_LOCALE });

export const locale = localeState;

export function isSupportedLocale(value: unknown): value is Locale {
    return value === 'en' || value === 'id';
}

export function getLocale(): Locale {
    return localeState.value;
}

function readXsrfToken(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.split('=').slice(1).join('=')) : '';
}

function applyHtmlLang(value: Locale): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.lang = value;
}

export function initializeLocale(serverLocale?: unknown): Locale {
    let resolved: Locale = DEFAULT_LOCALE;

    if (typeof window !== 'undefined') {
        const stored = window.localStorage.getItem(STORAGE_KEY);
        if (isSupportedLocale(stored)) {
            resolved = stored;
        } else if (isSupportedLocale(serverLocale)) {
            resolved = serverLocale;
        } else if (
            typeof document !== 'undefined' &&
            isSupportedLocale(document.documentElement.lang)
        ) {
            resolved = document.documentElement.lang;
        }
    } else if (isSupportedLocale(serverLocale)) {
        resolved = serverLocale;
    }

    localeState.value = resolved;
    applyHtmlLang(resolved);

    return resolved;
}

export function setLocale(
    next: Locale,
    options: { persist?: boolean } = {},
): void {
    if (!isSupportedLocale(next)) {
        return;
    }

    localeState.value = next;

    if (typeof window !== 'undefined') {
        try {
            window.localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // Ignore storage quota or private-mode errors
        }
        applyHtmlLang(next);

        if (options.persist !== false && typeof fetch === 'function') {
            const headers: Record<string, string> = {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            };
            const xsrf = readXsrfToken();
            if (xsrf) {
                headers['X-XSRF-TOKEN'] = xsrf;
            }
            const csrfMeta =
                typeof document !== 'undefined'
                    ? document
                          .querySelector('meta[name="csrf-token"]')
                          ?.getAttribute('content')
                    : null;
            if (csrfMeta) {
                headers['X-CSRF-TOKEN'] = csrfMeta;
            }

            void fetch('/settings/locale', {
                method: 'POST',
                headers,
                credentials: 'same-origin',
                body: JSON.stringify({ locale: next }),
            }).catch(() => {});
        }
    }
}

export function t(key: string, params?: TranslationParams): string {
    const activeDict = dictionaries[localeState.value] ?? dictionaries.en;
    const template = activeDict[key] ?? dictionaries.en[key] ?? key;

    if (!params) {
        return template;
    }

    return template.replace(/\{(\w+)\}/g, (match, token: string) => {
        return token in params ? String(params[token]) : match;
    });
}

export function i18nState() {
    return {
        locale: localeState,
        setLocale,
        t,
    };
}
