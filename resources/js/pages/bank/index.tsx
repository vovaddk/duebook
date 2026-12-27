import { Link, router, useForm } from '@inertiajs/react';
import { type FormEvent, useId, useState } from 'react';
import { Button, Empty, Form, Page, Pagination, Section, SelectField, Tabs } from '@/components/ui';
import { useText } from '@/i18n';
import { useFormat } from '@/lib/format';
import { newKey, useCompany } from '@/lib/hooks';
import { confirm, ignore, importMethod, index, restore } from '@/routes/bank';
import { show as showPayment } from '@/routes/payments';
import type { BankStatus, InvoiceRow, Paginated, Reference } from '@/types';

interface Transaction {
    id: number;
    amount_minor: number;
    counterparty: string | null;
    counterparty_tax_id: string | null;
    description: string | null;
    payment_id: number | null;
    booked_on: string;
    suggestions: { invoice: InvoiceRow; reasons: string[]; strong: boolean }[];
}

interface Props {
    status: BankStatus;
    transactions: Paginated<Transaction>;
    invoices: InvoiceRow[];
    customers: Reference[];
    imports: {
        id: number;
        filename: string;
        rows_added: number;
        rows_duplicate: number;
        rows_outgoing: number;
        created_at: string;
    }[];
}

const statuses: BankStatus[] = ['pending', 'matched', 'ignored'];

function ImportForm() {
    const t = useText();
    const id = useId();
    const company = useCompany();
    const form = useForm<{ statement: File | null }>({ statement: null });

    return (
        <form
            noValidate
            className="sheet p-5"
            onSubmit={(event: FormEvent<HTMLFormElement>) => {
                event.preventDefault();
                const element = event.currentTarget;
                form.submit(importMethod(company.slug), {
                    preserveScroll: true,
                    onSuccess: () => {
                        form.reset();
                        element.reset();
                    },
                });
            }}
        >
            <label htmlFor={id} className="mb-1 block font-medium">
                {t.bank.file}
            </label>
            <input
                id={id}
                type="file"
                accept=".csv,.txt,text/csv"
                aria-describedby={`${id}-hint`}
                aria-invalid={form.errors.statement === undefined ? undefined : true}
                className="w-full file:mr-3 file:min-h-10 file:rounded-md file:border file:border-solid file:border-edge file:bg-sheet file:px-4"
                onChange={(event) => form.setData('statement', event.target.files?.[0] ?? null)}
            />
            <p id={`${id}-hint`} className="mt-1 mb-4 text-sm text-soft">
                {t.bank.fileHint}
            </p>
            {form.errors.statement !== undefined && (
                <p role="alert" className="mb-4 text-sm font-medium text-red">
                    {form.errors.statement}
                </p>
            )}
            <Button type="submit" variant="primary" disabled={form.processing}>
                {t.bank.upload}
            </Button>
        </form>
    );
}

/** Suggestions first; a person can always overrule them by hand. */
function Matcher({
    transaction,
    invoices,
    customers,
}: {
    transaction: Transaction;
    invoices: InvoiceRow[];
    customers: Reference[];
}) {
    const t = useText();
    const { money, date } = useFormat();
    const company = useCompany();
    const form = useForm({ key: newKey(), customer_id: '', invoice_id: '' });
    const open = invoices.filter((invoice) => invoice.customer.id.toString() === form.data.customer_id);

    const settle = (customerId: string, invoiceId: string) => {
        form.transform((data) => ({ ...data, customer_id: customerId, invoice_id: invoiceId }));
        form.submit(confirm([company.slug, transaction.id]), { preserveScroll: true });
    };

    return (
        <div className="grid gap-3">
            {transaction.suggestions.length === 0 ? (
                <p className="text-soft">{t.bank.noSuggestions}</p>
            ) : (
                <ul aria-label={t.bank.suggestions} className="grid gap-2">
                    {transaction.suggestions.map(({ invoice, reasons, strong }) => (
                        <li
                            key={invoice.id}
                            className="flex flex-wrap items-center gap-x-4 gap-y-2 border border-line bg-band px-3 py-2"
                        >
                            <span className="mr-auto">
                                <span className="number font-semibold">{invoice.number}</span>, {invoice.customer.name}
                                <span className="block text-sm text-soft">
                                    {strong && <strong className="text-green">{t.bank.strong}: </strong>}
                                    {reasons.map((reason) => t.bank.reasons[reason] ?? reason).join(', ')};{' '}
                                    {t.payments.owed(money(invoice.balance_minor))}, {date(invoice.due_date)}
                                </span>
                            </span>
                            <Button
                                variant={strong ? 'primary' : 'plain'}
                                aria-label={t.bank.confirmFor(invoice.number ?? '')}
                                disabled={form.processing}
                                onClick={() => settle(invoice.customer.id.toString(), invoice.id.toString())}
                            >
                                {t.bank.confirm}
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            <details>
                <summary className="link w-fit">{t.bank.manual}</summary>
                <Form
                    className="mt-3 grid items-end gap-3 sm:grid-cols-[1fr_1fr_auto]"
                    onSubmit={() => settle(form.data.customer_id, form.data.invoice_id)}
                >
                    <SelectField
                        label={t.common.customer}
                        value={form.data.customer_id}
                        onValue={(value) => form.setData((data) => ({ ...data, customer_id: value, invoice_id: '' }))}
                        error={form.errors.customer_id}
                    >
                        <option value="">{t.common.chooseOne}</option>
                        {customers.map((customer) => (
                            <option key={customer.id} value={customer.id}>
                                {customer.name}
                            </option>
                        ))}
                    </SelectField>
                    <SelectField
                        label={t.payments.forInvoice}
                        value={form.data.invoice_id}
                        onValue={(value) => form.setData('invoice_id', value)}
                        error={form.errors.invoice_id}
                    >
                        <option value="">{t.payments.oldestFirst}</option>
                        {open.map((invoice) => (
                            <option key={invoice.id} value={invoice.id}>
                                {invoice.number}, {t.payments.owed(money(invoice.balance_minor))}
                            </option>
                        ))}
                    </SelectField>
                    <Button type="submit" className="min-h-11" disabled={form.processing}>
                        {t.bank.confirm}
                    </Button>
                </Form>
            </details>
        </div>
    );
}

export default function Bank({ status, transactions, invoices, customers, imports }: Props) {
    const t = useText();
    const { money, date, dateTime } = useFormat();
    const company = useCompany();
    const [busy, setBusy] = useState(false);
    const send = (url: string) =>
        router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <Page title={t.bank.title}>
            <p className="mb-6 max-w-prose">{t.bank.intro}</p>
            <div className="grid items-start gap-8 lg:grid-cols-[minmax(0,2.2fr)_minmax(0,1fr)]">
                <div>
                    <div className="mb-4">
                        <Tabs
                            label={t.bank.statusLabel}
                            tabs={statuses.map((option) => ({
                                href: index(company.slug, { query: { status: option } }).url,
                                label: t.bank.statuses[option],
                                current: option === status,
                            }))}
                        />
                    </div>
                    {transactions.data.length === 0 ? (
                        <Empty>{t.bank.none[status]}</Empty>
                    ) : (
                        <ul className="grid gap-4">
                            {transactions.data.map((transaction) => (
                                <li key={transaction.id} className="sheet p-4 sm:p-5">
                                    <div className="mb-3 flex flex-wrap items-baseline gap-x-6 gap-y-1">
                                        <h2 className="mr-auto font-bold">
                                            {transaction.counterparty ?? t.bank.unknownPayer}
                                        </h2>
                                        <span className="number text-soft">{date(transaction.booked_on)}</span>
                                        <span className="number text-xl font-bold">
                                            {money(transaction.amount_minor)}
                                        </span>
                                        {transaction.description !== null && (
                                            <p className="w-full wrap-anywhere text-soft">{transaction.description}</p>
                                        )}
                                    </div>
                                    {status === 'pending' && company.can.manage && (
                                        <>
                                            <Matcher
                                                transaction={transaction}
                                                invoices={invoices}
                                                customers={customers}
                                            />
                                            <Button
                                                className="mt-3"
                                                disabled={busy}
                                                onClick={() => send(ignore([company.slug, transaction.id]).url)}
                                            >
                                                {t.bank.ignore}
                                            </Button>
                                        </>
                                    )}
                                    {transaction.payment_id !== null && (
                                        <Link
                                            href={showPayment([company.slug, transaction.payment_id])}
                                            className="link"
                                        >
                                            {t.bank.openPayment}
                                        </Link>
                                    )}
                                    {status === 'ignored' && company.can.manage && (
                                        <Button
                                            disabled={busy}
                                            onClick={() => send(restore([company.slug, transaction.id]).url)}
                                        >
                                            {t.bank.restore}
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination of={transactions} />
                </div>
                <div className="grid gap-8">
                    {company.can.manage && (
                        <Section title={t.bank.import}>
                            <ImportForm />
                        </Section>
                    )}
                    {imports.length > 0 && (
                        <Section title={t.bank.imports}>
                            <ul className="sheet divide-y divide-line px-5">
                                {imports.map((item) => (
                                    <li key={item.id} className="py-3">
                                        <span className="font-medium wrap-anywhere">{item.filename}</span>
                                        <span className="block text-sm text-soft">
                                            {dateTime(item.created_at)}
                                            <br />
                                            {t.bank.importResult(
                                                item.rows_added,
                                                item.rows_duplicate,
                                                item.rows_outgoing,
                                            )}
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
