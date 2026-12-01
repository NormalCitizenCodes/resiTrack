import { usePage } from '@inertiajs/react';
import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useState,
} from 'react';
import type { ReactNode } from 'react';
import { translate } from '@/lib/translations';
import type { Language } from '@/lib/translations';

const COOKIE_NAME = 'app_lang';

function persistCookie(value: Language): void {
    document.cookie = `${COOKIE_NAME}=${value}; path=/; max-age=${60 * 60 * 24 * 365}; SameSite=Lax`;
}

type TranslationContextValue = {
    language: Language;
    setLanguage: (language: Language) => void;
    t: (key: string, vars?: Record<string, string | number>) => string;
};

const TranslationContext = createContext<TranslationContextValue | null>(null);

/**
 * Mounted once around every authenticated page so residents and barangay
 * officials share the same persisted language preference.
 */
export function LanguageProvider({ children }: { children: ReactNode }) {
    const initialLanguage =
        (usePage().props.language as Language | undefined) ?? 'en';
    const [language, setLanguageState] = useState<Language>(initialLanguage);

    const setLanguage = useCallback((next: Language) => {
        setLanguageState(next);
        persistCookie(next);
    }, []);

    const t = useCallback(
        (key: string, vars?: Record<string, string | number>) =>
            translate(language, key, vars),
        [language],
    );

    // Screen readers pick the voice from this; the server sets it for the first page only.
    useEffect(() => {
        document.documentElement.lang = language;

        return () => {
            document.documentElement.lang = 'en';
        };
    }, [language]);

    const value = useMemo(
        () => ({ language, setLanguage, t }),
        [language, setLanguage, t],
    );

    return (
        <TranslationContext.Provider value={value}>
            {children}
        </TranslationContext.Provider>
    );
}

export function useTranslation(): TranslationContextValue {
    const ctx = useContext(TranslationContext);

    if (!ctx) {
        throw new Error(
            'useTranslation must be used within a LanguageProvider',
        );
    }

    return ctx;
}
