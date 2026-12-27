import { Link } from '@inertiajs/react';
import { type Column, Ledger } from '@/components/ui';
import { useText } from '@/i18n';
import { useFormat } from '@/lib/format';
import { useCompany } from '@/lib/hooks';
import { show } from '@/routes/payments';
import type { PaymentRow } from '@/types';

export function PaymentTable({
    caption,
    rows,
    withCustomer = true,
}: {
    caption: string;
    rows: PaymentRow[];
    withCustomer?: boolean;
}) {
    const t = useText();
    const { amount, date } = useFormat();
    const company = useCompany();
    const columns: Column<PaymentRow>[] = [
        {
            label: t.common.date,
            cell: (row) => (
                <Link href={show([company.slug, row.id])} className="link number">
                    {date(row.received_on)}
                </Link>
            ),
        },
        ...(withCustomer ? [{ label: t.common.customer, cell: (row: PaymentRow) => row.customer.name }] : []),
        {
            label: t.payments.method,
            cell: (row) => (row.kind === 'payment' ? t.payments.methods[row.method] : t.payments.kinds[row.kind]),
        },
        {
            label: `${t.payments.unused}, ${company.currency}`,
            numeric: true,
            cell: (row) => (row.credit_minor > 0 ? amount(row.credit_minor) : '—'),
        },
        {
            label: `${t.common.amount}, ${company.currency}`,
            numeric: true,
            // Money that went back to the customer is shown with a minus.
            cell: (row) => (
                <span className="font-semibold">
                    {amount(row.kind === 'payment' ? row.amount_minor : -row.amount_minor)}
                </span>
            ),
        },
    ];

    return <Ledger caption={caption} columns={columns} rows={rows} />;
}
