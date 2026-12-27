import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { AgeingBar, AgeingLegend } from '@/components/ageing-bar';
import { ButtonLink, type Column, Empty, Ledger, Page, Section, ShownOf } from '@/components/ui';
import { useText } from '@/i18n';
import { useFormat } from '@/lib/format';
import { useCompany } from '@/lib/hooks';
import { index as bankIndex } from '@/routes/bank';
import { show as showCustomer } from '@/routes/customers';
import { create, index as invoiceIndex, show as showInvoice } from '@/routes/invoices';
import { index as reminderIndex } from '@/routes/reminders';
import type { Balance, Buckets, InvoiceRow } from '@/types';

interface Props {
    debtors: (Balance & { name: string })[];
    totals: { debt_minor: number; overdue_minor: number; credit_minor: number; buckets: Buckets };
    due_soon: InvoiceRow[];
    due_soon_count: number;
    todo: { drafts: number; bank: number; reminders: number };
}

export default function Dashboard({ debtors, totals, due_soon, due_soon_count, todo }: Props) {
    const t = useText();
    const { money, amount, date } = useFormat();
    const company = useCompany();
    const rows = debtors.map((debtor) => ({ ...debtor, id: debtor.customer_id }));
    const columns: Column<(typeof rows)[number]>[] = [
        {
            label: t.common.customer,
            cell: (row) => (
                <>
                    <Link href={showCustomer([company.slug, row.id])} className="link">
                        {row.name}
                    </Link>
                    {row.invoices > 0 && (
                        <span className="block text-sm font-normal text-soft">
                            {t.dashboard.invoices(row.invoices)}
                        </span>
                    )}
                </>
            ),
        },
        {
            label: t.dashboard.ageing,
            cell: (row) => (row.debt_minor > 0 ? <AgeingBar buckets={row.buckets} /> : '—'),
        },
        { label: t.dashboard.oldest, cell: (row) => <span className="number">{date(row.oldest_due)}</span> },
        {
            label: `${t.dashboard.overdue}, ${company.currency}`,
            numeric: true,
            cell: (row) =>
                row.overdue_minor > 0 ? (
                    <span className="font-semibold text-red">{amount(row.overdue_minor)}</span>
                ) : (
                    '—'
                ),
        },
        {
            label: `${t.dashboard.debt}, ${company.currency}`,
            numeric: true,
            cell: (row) => <span className="font-semibold">{amount(row.debt_minor)}</span>,
        },
    ];
    const tasks = [
        {
            count: todo.drafts,
            text: t.dashboard.drafts,
            href: invoiceIndex(company.slug, { query: { status: 'draft' } }),
        },
        { count: todo.bank, text: t.dashboard.bank, href: bankIndex(company.slug) },
        { count: todo.reminders, text: t.dashboard.reminders, href: reminderIndex(company.slug) },
    ].filter((task) => task.count > 0);

    return (
        <Page
            title={t.dashboard.title}
            actions={
                company.can.manage && (
                    <ButtonLink variant="primary" href={create(company.slug)}>
                        {t.invoices.add}
                    </ButtonLink>
                )
            }
        >
            <section aria-label={t.ageing.label} className="sheet feed mb-10">
                <div className="p-5 sm:p-8">
                    <dl className="mb-6 flex flex-wrap items-end gap-x-12 gap-y-4">
                        <div className="mr-auto">
                            <dt className="text-soft">{t.dashboard.owed}</dt>
                            <dd className="number text-4xl leading-tight font-bold tracking-tight sm:text-5xl">
                                {money(totals.debt_minor)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-soft">{t.dashboard.overdue}</dt>
                            <dd className={`number text-2xl font-bold ${totals.overdue_minor > 0 ? 'text-red' : ''}`}>
                                {money(totals.overdue_minor)}
                            </dd>
                        </div>
                        <div title={t.dashboard.creditHint}>
                            <dt className="text-soft">{t.dashboard.credit}</dt>
                            <dd className="number text-2xl font-bold">{money(totals.credit_minor)}</dd>
                        </div>
                    </dl>
                    {totals.debt_minor > 0 && (
                        <>
                            <AgeingBar buckets={totals.buckets} size="large" />
                            <AgeingLegend buckets={totals.buckets} />
                        </>
                    )}
                </div>
                {rows.length > 0 ? (
                    <Ledger caption={t.dashboard.title} columns={columns} rows={rows} />
                ) : (
                    <div className="border-t border-line p-8 text-center text-soft">
                        <p className="font-medium text-ink">{t.dashboard.nobody}</p>
                        <p>{t.dashboard.nobodyHint}</p>
                    </div>
                )}
            </section>

            <div className="grid gap-10 lg:grid-cols-2">
                <Section title={t.dashboard.dueSoon}>
                    {due_soon.length === 0 ? (
                        <Empty>{t.dashboard.dueSoonNone}</Empty>
                    ) : (
                        <ul className="sheet divide-y divide-line">
                            {due_soon.map((invoice) => (
                                <li key={invoice.id} className="flex flex-wrap items-baseline gap-x-4 px-4 py-3">
                                    <Link href={showInvoice([company.slug, invoice.id])} className="link number">
                                        {invoice.number}
                                    </Link>
                                    <span className="mr-auto">{invoice.customer.name}</span>
                                    <span className="number text-soft">{date(invoice.due_date)}</span>
                                    <span className="number font-semibold">{money(invoice.balance_minor)}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                    <ShownOf shown={due_soon.length} total={due_soon_count} />
                </Section>
                <Section title={t.dashboard.todo}>
                    {tasks.length === 0 ? (
                        <Empty>{t.dashboard.todoNone}</Empty>
                    ) : (
                        <ul className="sheet divide-y divide-line">
                            {tasks.map((task) => (
                                <li key={task.href.url}>
                                    <Link
                                        href={task.href}
                                        className="flex items-center justify-between px-4 py-3 font-medium hover:bg-band"
                                    >
                                        {task.text(task.count)}
                                        <ArrowRight aria-hidden className="size-4" />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>
            </div>
        </Page>
    );
}
