import { router } from '@inertiajs/react';
import { AgeingBar, AgeingLegend } from '@/components/ageing-bar';
import { InvoiceTable } from '@/components/invoice-table';
import { PaymentTable } from '@/components/payment-table';
import { Button, ButtonLink, Empty, Fact, Facts, Page, Section, ShownOf } from '@/components/ui';
import { useText } from '@/i18n';
import { useFormat } from '@/lib/format';
import { useCompany } from '@/lib/hooks';
import { archive, edit } from '@/routes/customers';
import { create as createInvoice } from '@/routes/invoices';
import { create as createPayment } from '@/routes/payments';
import type { Balance, InvoiceRow, Locale, PaymentRow } from '@/types';

interface Props {
    customer: {
        id: number;
        name: string;
        email: string | null;
        tax_id: string | null;
        address: string | null;
        locale: Locale;
        reminders_enabled: boolean;
        payment_terms_days: number;
        archived: boolean;
    };
    balance: Balance | null;
    invoices: InvoiceRow[];
    payments: PaymentRow[];
    invoices_count: number;
    payments_count: number;
}

export default function CustomerPage({ customer, balance, invoices, payments, invoices_count, payments_count }: Props) {
    const t = useText();
    const { money } = useFormat();
    const company = useCompany();

    return (
        <Page
            title={customer.name}
            actions={
                company.can.manage && (
                    <>
                        {!customer.archived && (
                            <ButtonLink
                                variant="primary"
                                href={createInvoice(company.slug, { query: { customer: customer.id } })}
                            >
                                {t.invoices.add}
                            </ButtonLink>
                        )}
                        <ButtonLink href={createPayment(company.slug, { query: { customer: customer.id } })}>
                            {t.payments.add}
                        </ButtonLink>
                        <ButtonLink href={edit([company.slug, customer.id])}>{t.common.edit}</ButtonLink>
                        <Button
                            onClick={() =>
                                router.put(
                                    archive([company.slug, customer.id]).url,
                                    { archived: !customer.archived },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {customer.archived ? t.customers.restore : t.customers.archive}
                        </Button>
                    </>
                )
            }
        >
            {customer.archived && (
                <p className="mb-5 border border-brown bg-sand px-4 py-3">{t.customers.isArchived}</p>
            )}
            <div className="mb-10 grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <section aria-label={t.ageing.label} className="sheet p-5 sm:p-6">
                    <dl className="mb-5 flex flex-wrap items-end gap-x-10 gap-y-3">
                        <div className="mr-auto">
                            <dt className="text-soft">{t.customers.debt}</dt>
                            <dd className="number text-4xl font-bold tracking-tight">
                                {money(balance?.debt_minor ?? 0)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-soft">{t.customers.overdue}</dt>
                            <dd className={`number text-xl font-bold ${balance?.overdue_minor ? 'text-red' : ''}`}>
                                {money(balance?.overdue_minor ?? 0)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-soft">{t.customers.credit}</dt>
                            <dd className="number text-xl font-bold">{money(balance?.credit_minor ?? 0)}</dd>
                        </div>
                    </dl>
                    {balance !== null && balance.debt_minor > 0 ? (
                        <>
                            <AgeingBar buckets={balance.buckets} size="large" />
                            <AgeingLegend buckets={balance.buckets} />
                        </>
                    ) : (
                        <p className="text-soft">{t.customers.noDebt}</p>
                    )}
                </section>
                <section aria-label={t.customers.details} className="sheet p-5 sm:p-6">
                    <Facts>
                        <Fact label={t.common.email}>{customer.email ?? '—'}</Fact>
                        <Fact label={t.customers.taxId}>{customer.tax_id ?? '—'}</Fact>
                        <Fact label={t.customers.address}>
                            <span className="whitespace-pre-line">{customer.address ?? '—'}</span>
                        </Fact>
                        <Fact label={t.customers.terms}>{customer.payment_terms_days}</Fact>
                        <Fact label={t.common.language}>{customer.locale === 'uk' ? 'Українська' : 'English'}</Fact>
                    </Facts>
                </section>
            </div>
            <Section title={t.invoices.title} className="mb-10">
                {invoices.length === 0 ? (
                    <Empty>{t.customers.noInvoices}</Empty>
                ) : (
                    <div className="sheet">
                        <InvoiceTable caption={t.invoices.title} rows={invoices} withCustomer={false} />
                    </div>
                )}
                <ShownOf shown={invoices.length} total={invoices_count} />
            </Section>
            <Section title={t.payments.title}>
                {payments.length === 0 ? (
                    <Empty>{t.customers.noPayments}</Empty>
                ) : (
                    <div className="sheet">
                        <PaymentTable caption={t.payments.title} rows={payments} withCustomer={false} />
                    </div>
                )}
                <ShownOf shown={payments.length} total={payments_count} />
            </Section>
        </Page>
    );
}
