import { Head, usePage } from '@inertiajs/react';
import { InvoiceDocument } from '@/components/invoice-document';
import { useText } from '@/i18n';
import { createFormatters } from '@/lib/format';
import { pdf } from '@/routes/public/invoice';
import type { InvoiceDocument as Document, InvoiceState } from '@/types';

interface Props {
    token: string;
    document: Document;
    balance_minor: number;
    state: InvoiceState;
}

/** For the customer. No account, no navigation, nothing about other invoices. */
export default function PublicInvoice({ token, document, balance_minor, state }: Props) {
    const t = useText();
    const { locale } = usePage().props;
    const { money, date } = createFormatters(locale, document.currency);
    const number = document.number ?? '';
    const isCreditNote = document.kind === 'credit_note';
    const title = isCreditNote ? t.public.creditNoteTitle(number) : t.public.title(number);

    return (
        <main className="mx-auto max-w-4xl px-4 py-8 sm:py-12">
            <Head title={title} />
            <div className="mb-8 flex flex-wrap items-end justify-between gap-6">
                <div>
                    <p className="text-soft">{document.seller.name}</p>
                    <h1 className="text-3xl font-bold tracking-tight">{title}</h1>
                </div>
                <a href={pdf(token).url} className="button">
                    {t.common.downloadPdf}
                </a>
            </div>
            {!isCreditNote && (
                <div className="mb-8 border border-green bg-sheet px-5 py-4">
                    {balance_minor > 0 ? (
                        <>
                            <p className="text-soft">{t.public.toPay}</p>
                            <p className="number text-4xl font-bold tracking-tight">{money(balance_minor)}</p>
                            <p className={state === 'overdue' ? 'font-semibold text-red' : ''}>
                                {state === 'overdue'
                                    ? t.public.lateSince(date(document.due_date))
                                    : t.public.dueOn(date(document.due_date))}
                            </p>
                            <p className="mt-2">{t.public.reference(number)}</p>
                        </>
                    ) : (
                        <p className="font-semibold">{state === 'credited' ? t.public.credited : t.public.paid}</p>
                    )}
                </div>
            )}
            <InvoiceDocument document={document} locale={locale} />
        </main>
    );
}
