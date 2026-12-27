import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Dialog, DialogActions, Fact, Facts, Form, Page, Section, TextField } from '@/components/ui';
import { useText } from '@/i18n';
import { toDecimal, useFormat } from '@/lib/format';
import { newKey, useCompany } from '@/lib/hooks';
import { show as showCustomer } from '@/routes/customers';
import { show as showInvoice } from '@/routes/invoices';
import { refund, reverse, show } from '@/routes/payments';
import type { EntryReason, PaymentKind, PaymentRow } from '@/types';

interface Props {
    payment: PaymentRow & {
        note: string | null;
        author: string;
        refundable_minor: number;
        reversible: boolean;
        original_id: number | null;
    };
    entries: {
        id: number;
        invoice: { id: number; number: string };
        amount_minor: number;
        reason: EntryReason;
        date: string;
    }[];
    returns: { id: number; kind: PaymentKind; amount_minor: number; received_on: string; note: string | null }[];
}

/**
 * The key comes from the page, not from the dialog. If the answer to a refund got lost, opening the
 * dialog again and sending the same refund repeats the first request instead of paying twice.
 */
function RefundForm({
    payment,
    requestKey,
    onDone,
    close,
}: {
    payment: Props['payment'];
    requestKey: string;
    onDone: () => void;
    close: () => void;
}) {
    const t = useText();
    const { money } = useFormat();
    const company = useCompany();
    const form = useForm({
        key: requestKey,
        amount: toDecimal(payment.refundable_minor, 2),
        date: company.today,
        note: '',
    });

    return (
        <Form
            className="grid gap-4"
            onSubmit={() => form.submit(refund([company.slug, payment.id]), { onSuccess: onDone })}
        >
            <p>{t.payments.refundText(money(payment.refundable_minor))}</p>
            <TextField
                numeric
                label={`${t.common.amount}, ${company.currency}`}
                value={form.data.amount}
                onValue={(value) => form.setData('amount', value)}
                error={form.errors.amount}
            />
            <TextField
                type="date"
                label={t.payments.refundDate}
                max={company.today}
                value={form.data.date}
                onValue={(value) => form.setData('date', value)}
                error={form.errors.date}
            />
            <TextField
                label={t.common.note}
                optional
                value={form.data.note}
                onValue={(value) => form.setData('note', value)}
                error={form.errors.note}
            />
            <DialogActions close={close} submit={t.payments.refund} processing={form.processing} />
        </Form>
    );
}

function ReverseForm({ payment, close }: { payment: Props['payment']; close: () => void }) {
    const t = useText();
    const company = useCompany();
    const form = useForm({ key: newKey(), note: '' });

    return (
        <Form
            className="grid gap-4"
            onSubmit={() => form.submit(reverse([company.slug, payment.id]), { onSuccess: close })}
        >
            <p>{t.payments.reverseText}</p>
            <TextField
                label={t.common.note}
                optional
                value={form.data.note}
                onValue={(value) => form.setData('note', value)}
                error={form.errors.note}
            />
            <DialogActions close={close} submit={t.payments.reverse} processing={form.processing} danger />
        </Form>
    );
}

export default function PaymentPage({ payment, entries, returns }: Props) {
    const t = useText();
    const { money, date, dateTime } = useFormat();
    const company = useCompany();
    const [refundKey, setRefundKey] = useState(newKey);

    return (
        <Page
            title={payment.kind === 'payment' ? t.payments.show(payment.id) : t.payments.kinds[payment.kind]}
            actions={
                company.can.manage && (
                    <>
                        {payment.refundable_minor > 0 && (
                            <Dialog trigger={t.payments.refund} title={t.payments.refundTitle}>
                                {(close) => (
                                    <RefundForm
                                        payment={payment}
                                        requestKey={refundKey}
                                        close={close}
                                        onDone={() => {
                                            setRefundKey(newKey());
                                            close();
                                        }}
                                    />
                                )}
                            </Dialog>
                        )}
                        {payment.reversible && (
                            <Dialog trigger={t.payments.reverse} variant="danger" title={t.payments.reverseTitle}>
                                {(close) => <ReverseForm payment={payment} close={close} />}
                            </Dialog>
                        )}
                    </>
                )
            }
        >
            <div className="grid items-start gap-8 lg:grid-cols-2">
                <div className="sheet p-5 sm:p-6">
                    <p className="number mb-5 text-4xl font-bold tracking-tight">{money(payment.amount_minor)}</p>
                    <Facts>
                        <Fact label={t.common.customer}>
                            <Link href={showCustomer([company.slug, payment.customer.id])} className="link">
                                {payment.customer.name}
                            </Link>
                        </Fact>
                        {payment.original_id !== null && (
                            <Fact label={t.payments.original}>
                                <Link href={show([company.slug, payment.original_id])} className="link">
                                    {t.payments.show(payment.original_id)}
                                </Link>
                            </Fact>
                        )}
                        <Fact label={t.common.date}>{date(payment.received_on)}</Fact>
                        <Fact label={t.payments.method}>{t.payments.methods[payment.method]}</Fact>
                        {payment.reference !== null && <Fact label={t.payments.reference}>{payment.reference}</Fact>}
                        {payment.note !== null && <Fact label={t.common.note}>{payment.note}</Fact>}
                        <Fact label={t.payments.author}>{payment.author}</Fact>
                        {payment.credit_minor > 0 && (
                            <Fact label={t.payments.unused}>
                                <span className="number">{money(payment.credit_minor)}</span>
                            </Fact>
                        )}
                    </Facts>
                </div>
                <div className="grid gap-8">
                    <Section title={t.payments.where}>
                        {entries.length === 0 ? (
                            <p className="text-soft">{t.payments.whereNone}</p>
                        ) : (
                            <ul className="sheet divide-y divide-line px-5">
                                {entries.map((entry) => (
                                    <li key={entry.id} className="flex flex-wrap justify-between gap-x-4 py-3">
                                        <Link
                                            href={showInvoice([company.slug, entry.invoice.id])}
                                            className="link number"
                                        >
                                            {entry.invoice.number}
                                        </Link>
                                        <span className="number font-medium">{money(entry.amount_minor)}</span>
                                        <span className="w-full text-sm text-soft">
                                            {t.invoices.entryReasons[entry.reason]}, {dateTime(entry.date)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Section>
                    {returns.length > 0 && (
                        <Section title={t.payments.returns}>
                            <ul className="sheet divide-y divide-line px-5">
                                {returns.map((entry) => (
                                    <li key={entry.id} className="flex flex-wrap justify-between gap-x-4 py-3">
                                        <Link href={show([company.slug, entry.id])} className="link">
                                            {t.payments.kinds[entry.kind]}
                                        </Link>
                                        <span className="number font-medium">{money(entry.amount_minor)}</span>
                                        <span className="w-full text-sm text-soft">
                                            {date(entry.received_on)}
                                            {entry.note !== null && `, ${entry.note}`}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Section>
                    )}
                </div>
            </div>
        </Page>
    );
}
