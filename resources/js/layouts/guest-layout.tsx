import type { ReactNode } from 'react';
import { RuleError } from '@/components/ui';
import { useText } from '@/i18n';
import { LocaleSwitch } from './locale-switch';
import { Logo } from './logo';

/** Widths of the made-up debts on the sample sheet: how much is late, and how late. */
const sample = [
    { name: 'w-32', bar: ['w-24 bg-age-0', 'w-8 bg-age-1'] },
    { name: 'w-24', bar: ['w-10 bg-age-2', 'w-16 bg-age-4'] },
    { name: 'w-36', bar: ['w-36 bg-age-0'] },
    { name: 'w-20', bar: ['w-6 bg-age-0', 'w-12 bg-age-1', 'w-8 bg-age-3'] },
    { name: 'w-28', bar: ['w-20 bg-age-1'] },
    { name: 'w-24', bar: ['w-28 bg-age-0'] },
    { name: 'w-32', bar: ['w-8 bg-age-0', 'w-10 bg-age-4'] },
];

export function GuestLayout({ children }: { children: ReactNode }) {
    const t = useText();

    return (
        <div className="grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
            <div className="flex flex-col px-5 py-6 sm:px-10">
                <header className="flex flex-wrap items-center justify-between gap-4 text-deep">
                    <Logo />
                    <LocaleSwitch />
                </header>
                <main id="content" tabIndex={-1} className="m-auto w-full max-w-sm py-10 outline-none">
                    <RuleError />
                    {children}
                </main>
            </div>
            <aside className="hidden flex-col justify-center overflow-hidden bg-deep pl-16 text-white lg:flex">
                <p className="mb-10 max-w-md text-4xl leading-tight font-bold text-balance">{t.auth.tagline}</p>
                <div aria-hidden className="sheet feed -mr-10 rotate-[-1.5deg] text-ink">
                    {sample.map((row, index) => (
                        <div key={index} className="flex h-12 items-center gap-8 px-6 odd:bg-band">
                            <span className="w-40">
                                <span className={`block h-2.5 bg-edge/50 ${row.name}`} />
                            </span>
                            <span className="flex gap-px">
                                {row.bar.map((part) => (
                                    <span key={part} className={`h-4 ${part}`} />
                                ))}
                            </span>
                        </div>
                    ))}
                </div>
            </aside>
        </div>
    );
}
