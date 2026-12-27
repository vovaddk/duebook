import { router, usePage } from '@inertiajs/react';
import { locale as setLocale } from '@/routes';
import type { Locale } from '@/types';

const names: Record<Locale, string> = { en: 'English', uk: 'Українська' };

export function LocaleSwitch({ className }: { className?: string }) {
    const { locale } = usePage().props;

    return (
        <div className={className}>
            {(Object.keys(names) as Locale[]).map((option) => (
                <button
                    key={option}
                    type="button"
                    lang={option}
                    aria-pressed={option === locale}
                    className="min-h-10 px-3 underline-offset-4 hover:underline aria-pressed:font-bold aria-pressed:underline"
                    onClick={() => router.post(setLocale().url, { locale: option }, { preserveScroll: true })}
                >
                    {names[option]}
                </button>
            ))}
        </div>
    );
}
