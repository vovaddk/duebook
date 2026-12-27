import { Head } from '@inertiajs/react';
import { useText } from '@/i18n';
import { Logo } from '@/layouts/logo';
import { home } from '@/routes';

type Status = 403 | 404 | 410 | 413 | 429 | 500 | 503;

export default function ErrorPage({ status }: { status: Status }) {
    const t = useText();
    const { title, text } = t.errors[status];

    return (
        <main className="mx-auto grid min-h-dvh max-w-2xl content-center gap-8 px-5 py-10">
            <Head title={title} />
            <div className="text-deep">
                <Logo />
            </div>
            <div className="sheet feed">
                <div className="p-6 sm:p-10">
                    <p className="number text-soft">{status}</p>
                    <h1 className="mb-3 text-3xl font-bold tracking-tight">{title}</h1>
                    <p className="mb-6">{text}</p>
                    {/* A full page load: whatever went wrong should not survive in the open page. */}
                    <a href={home().url} className="button">
                        {t.errors.home}
                    </a>
                </div>
            </div>
        </main>
    );
}
