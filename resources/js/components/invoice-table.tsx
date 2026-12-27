import { Link } from '@inertiajs/react';
import { type Column, Ledger, StateBadge } from '@/components/ui';
import { useText } from '@/i18n';
import { useFormat } from '@/lib/format';
import { useCompany } from '@/lib/hooks';
import { show as showCustomer } from '@/routes/customers';
import { show } from '@/routes/invoices';
import type { InvoiceRow } from '@/types';

export function InvoiceTable({
    caption,
    rows,
    withCustomer = true,
}: {
    caption: string;
    rows: InvoiceRow[];
    withCustomer?: boolean;
}) {
    const t = useText();
    const { amount, date } = useFormat();
    const company = useCompany();
    const columns: Column<InvoiceRow>[] = [
        {
            label: t.invoices.number,
            cell: (row) => (
                <Link href={show([company.slug, row.id])} className="link number">
                    {row.number ?? t.invoices.draft}
                </Link>
            ),
        },
        ...(withCustomer
            ? [
                  {
                      label: t.common.customer,
                      cell: (row: InvoiceRow) => (
                          <Link href={showCustomer([company.slug, row.customer.id])} className="hover:underline">
                              {row.customer.name}
                          </Link>
                      ),
                  },
              ]
            : []),
        { label: t.common.due, cell: (row) => <span className="number">{date(row.due_date)}</span> },
        { label: t.common.status, cell: (row) => <StateBadge state={row.state} /> },
        { label: `${t.common.total}, ${company.currency}`, numeric: true, cell: (row) => amount(row.total_minor) },
        {
            label: `${t.invoices.balance}, ${company.currency}`,
            numeric: true,
            cell: (row) => <span className="font-semibold">{amount(row.balance_minor)}</span>,
        },
    ];

    return <Ledger caption={caption} columns={columns} rows={rows} />;
}
