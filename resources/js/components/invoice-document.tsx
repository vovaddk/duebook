import { useText } from '@/i18n';
import { createFormatters } from '@/lib/format';
import type { InvoiceDocument as Document, Locale, Party, TaxGroup } from '@/types';
import { type Column, Fact, Facts, Ledger } from './ui';

export function Totals({
    totals,
    format,
}: {
    totals: {
        subtotal_minor: number;
        discount_minor: number;
        tax_breakdown: TaxGroup[];
        total_minor: number;
    };
    format: ReturnType<typeof createFormatters>;
}) {
    const t = useText();

    return (
        <Facts>
            <Fact label={t.invoices.subtotal}>
                <span className="number">{format.money(totals.subtotal_minor)}</span>
            </Fact>
            {totals.discount_minor > 0 && (
                <Fact label={t.invoices.discount}>
                    <span className="number">{format.money(-totals.discount_minor)}</span>
                </Fact>
            )}
            {totals.tax_breakdown.map((group) => (
                <Fact
                    key={group.rate_bp}
                    label={t.invoices.taxOn(format.percent(group.rate_bp), format.money(group.base_minor))}
                >
                    <span className="number">{format.money(group.tax_minor)}</span>
                </Fact>
            ))}
            <div className="flex flex-wrap items-baseline justify-between gap-x-6 border-t-2 border-ink pt-2 text-xl font-bold">
                <dt>{t.common.total}</dt>
                <dd className="number">{format.money(totals.total_minor)}</dd>
            </div>
        </Facts>
    );
}

function PartyBlock({ title, party }: { title: string; party: Party }) {
    const t = useText();

    return (
        <div>
            <h2 className="text-sm text-soft">{title}</h2>
            <p className="font-semibold">{party.name}</p>
            {party.tax_id !== null && (
                <p>
                    {t.customers.taxId}: <span className="number">{party.tax_id}</span>
                </p>
            )}
            {party.address !== null && <p className="whitespace-pre-line">{party.address}</p>}
            {party.email !== null && <p className="wrap-anywhere">{party.email}</p>}
            {party.iban != null && (
                <p>
                    {t.invoices.iban}: <span className="tabular-nums wrap-anywhere">{party.iban}</span>
                </p>
            )}
        </div>
    );
}

/** The invoice as the customer sees it: inside the app and behind a public link. */
export function InvoiceDocument({ document, locale }: { document: Document; locale: Locale }) {
    const t = useText();
    const format = createFormatters(locale, document.currency);
    const columns: Column<Document['lines'][number]>[] = [
        { label: t.invoices.description, cell: (line) => <span className="wrap-anywhere">{line.description}</span> },
        {
            label: t.invoices.quantity,
            numeric: true,
            cell: (line) => `${format.quantity(line.quantity_milli)} ${line.unit ?? ''}`.trim(),
        },
        { label: t.invoices.unitPrice, numeric: true, cell: (line) => format.amount(line.unit_price_minor) },
        { label: t.invoices.tax, numeric: true, cell: (line) => format.percent(line.tax_rate_bp) },
        {
            label: `${t.common.amount}, ${document.currency}`,
            numeric: true,
            cell: (line) => format.amount(line.gross_minor),
        },
    ];

    return (
        <article className="sheet feed">
            <div className="grid gap-6 p-5 sm:grid-cols-2 sm:p-7">
                <PartyBlock title={t.invoices.seller} party={document.seller} />
                <PartyBlock title={t.invoices.buyer} party={document.buyer} />
            </div>
            <dl className="flex flex-wrap gap-x-10 gap-y-3 border-t border-line px-5 py-4 sm:px-7">
                <div>
                    <dt className="text-sm text-soft">{t.invoices.issued}</dt>
                    <dd className="number font-medium">{format.date(document.issue_date)}</dd>
                </div>
                {document.kind === 'invoice' && (
                    <div>
                        <dt className="text-sm text-soft">{t.common.due}</dt>
                        <dd className="number font-medium">
                            {document.due_date === null
                                ? t.days(document.payment_terms_days)
                                : format.date(document.due_date)}
                        </dd>
                    </div>
                )}
                {document.correction_reason !== null && (
                    <div>
                        <dt className="text-sm text-soft">{t.invoices.reason}</dt>
                        <dd className="font-medium">{document.correction_reason}</dd>
                    </div>
                )}
            </dl>
            <Ledger caption={t.invoices.lines} columns={columns} rows={document.lines} />
            <div className="flex flex-wrap justify-between gap-6 p-5 sm:p-7">
                <p className="max-w-prose flex-1 basis-60 whitespace-pre-line">{document.notes}</p>
                <div className="flex-1 basis-72 sm:max-w-sm">
                    <Totals totals={document} format={format} />
                </div>
            </div>
        </article>
    );
}
