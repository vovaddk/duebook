import { useForm } from '@inertiajs/react';
import clsx from 'clsx';
import { Totals } from '@/components/invoice-document';
import { Button, ButtonLink, type Column, Empty, Form, Ledger, Page, TextArea, TextField } from '@/components/ui';
import { useText } from '@/i18n';
import { toInput, useFormat } from '@/lib/format';
import { newKey, useCompany, usePreview } from '@/lib/hooks';
import { preview, store } from '@/routes/credit-notes';
import { show } from '@/routes/invoices';
import type { TaxGroup } from '@/types';

interface Line {
    id: number;
    description: string;
    unit: string | null;
    unit_price_minor: number;
    quantity_milli: number;
    left_milli: number;
}

interface Props {
    invoice: { id: number; number: string; total_minor: number; currency: string };
    lines: Line[];
}

interface PreviewTotals {
    tax_breakdown: TaxGroup[];
    subtotal_minor: number;
    discount_minor: number;
    total_minor: number;
}

export default function CreditNoteForm({ invoice, lines }: Props) {
    const t = useText();
    const format = useFormat();
    const company = useCompany();
    const target = [company.slug, invoice.id] as [string, number];
    const form = useForm({
        key: newKey(),
        reason: '',
        lines: lines.map((line) => ({ id: line.id, quantity: '0' })),
    });
    const errors = form.errors as Record<string, string | undefined>;
    const { result, stale, error } = usePreview<PreviewTotals>(preview(target).url, { lines: form.data.lines });
    const nothingLeft = lines.every((line) => line.left_milli === 0);

    const columns: Column<Line>[] = [
        { label: t.invoices.description, cell: (line) => <span className="wrap-anywhere">{line.description}</span> },
        { label: t.invoices.unitPrice, numeric: true, cell: (line) => format.amount(line.unit_price_minor) },
        {
            label: t.credit.invoiced,
            numeric: true,
            cell: (line) => `${format.quantity(line.quantity_milli)} ${line.unit ?? ''}`.trim(),
        },
        { label: t.credit.left, numeric: true, cell: (line) => format.quantity(line.left_milli) },
        {
            label: t.credit.take,
            numeric: true,
            cell: (line) => {
                const position = lines.indexOf(line);

                return (
                    <TextField
                        numeric
                        hideLabel
                        className="ml-auto w-28"
                        label={t.credit.takeLine(line.description)}
                        disabled={line.left_milli === 0}
                        value={form.data.lines[position]!.quantity}
                        onValue={(quantity) =>
                            form.setData(
                                'lines',
                                form.data.lines.map((entry, at) => (at === position ? { ...entry, quantity } : entry)),
                            )
                        }
                        error={errors[`lines.${position}.quantity`]}
                    />
                );
            },
        },
    ];

    return (
        <Page title={t.credit.title(invoice.number)}>
            {nothingLeft ? (
                <Empty>
                    <p className="mb-4">{t.credit.nothing}</p>
                    <ButtonLink href={show(target)}>{invoice.number}</ButtonLink>
                </Empty>
            ) : (
                <Form onSubmit={() => form.submit(store(target))}>
                    <p className="mb-5 max-w-prose">{t.credit.intro}</p>
                    <div className="sheet mb-3">
                        <Ledger caption={t.invoices.lines} columns={columns} rows={lines} />
                    </div>
                    <Button
                        className="mb-8"
                        onClick={() =>
                            form.setData(
                                'lines',
                                lines.map((line) => ({ id: line.id, quantity: toInput(line.left_milli, 3) })),
                            )
                        }
                    >
                        {t.credit.all}
                    </Button>
                    <div className="grid gap-8 lg:grid-cols-2">
                        <TextArea
                            label={t.credit.reason}
                            hint={t.credit.reasonHint}
                            value={form.data.reason}
                            onValue={(value) => form.setData('reason', value)}
                            error={errors.reason}
                        />
                        <section aria-label={t.invoices.totals} className="sheet p-5 sm:p-6">
                            {error !== null && <p className="font-medium text-red">{error}</p>}
                            {result !== null && (
                                <div className={clsx(stale && 'opacity-50')} aria-busy={stale}>
                                    <Totals totals={result} format={format} />
                                </div>
                            )}
                        </section>
                    </div>
                    <div className="mt-8 flex flex-wrap gap-2">
                        <Button type="submit" variant="primary" disabled={form.processing}>
                            {t.credit.submit}
                        </Button>
                        <ButtonLink href={show(target)}>{t.common.cancel}</ButtonLink>
                    </div>
                </Form>
            )}
        </Page>
    );
}
