import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Button,
    ButtonLink,
    Checkbox,
    type Column,
    Empty,
    Form,
    Ledger,
    Page,
    Pagination,
    TextField,
} from '@/components/ui';
import { useText } from '@/i18n';
import { useFormat } from '@/lib/format';
import { useCompany } from '@/lib/hooks';
import { create, index, show } from '@/routes/customers';
import type { Paginated } from '@/types';

interface Row {
    id: number;
    name: string;
    email: string | null;
    tax_id: string | null;
    debt_minor: number;
    overdue_minor: number;
    credit_minor: number;
}

interface Props {
    filters: { search: string; archived: boolean };
    customers: Paginated<Row>;
}

export default function Customers({ filters, customers }: Props) {
    const t = useText();
    const { amount } = useFormat();
    const company = useCompany();
    const [search, setSearch] = useState(filters.search);
    const [archived, setArchived] = useState(filters.archived);
    const amountOrDash = (minor: number) => (minor > 0 ? amount(minor) : '—');
    const columns: Column<Row>[] = [
        {
            label: t.common.customer,
            cell: (row) => (
                <Link href={show([company.slug, row.id])} className="link">
                    {row.name}
                </Link>
            ),
        },
        { label: t.common.email, cell: (row) => <span className="wrap-anywhere">{row.email ?? '—'}</span> },
        {
            label: `${t.customers.credit}, ${company.currency}`,
            numeric: true,
            cell: (row) => amountOrDash(row.credit_minor),
        },
        {
            label: `${t.customers.overdue}, ${company.currency}`,
            numeric: true,
            cell: (row) => (
                <span className={row.overdue_minor > 0 ? 'font-semibold text-red' : ''}>
                    {amountOrDash(row.overdue_minor)}
                </span>
            ),
        },
        {
            label: `${t.customers.debt}, ${company.currency}`,
            numeric: true,
            cell: (row) => <span className="font-semibold">{amountOrDash(row.debt_minor)}</span>,
        },
    ];

    return (
        <Page
            title={t.customers.title}
            actions={
                company.can.manage && (
                    <ButtonLink variant="primary" href={create(company.slug)}>
                        {t.customers.add}
                    </ButtonLink>
                )
            }
        >
            <search>
                <Form
                    className="mb-5 flex flex-wrap items-end gap-x-5 gap-y-3"
                    onSubmit={() =>
                        router.get(index(company.slug).url, {
                            ...(search !== '' && { search }),
                            ...(archived && { archived: 1 }),
                        })
                    }
                >
                    <TextField
                        type="search"
                        label={t.customers.searchLabel}
                        value={search}
                        onValue={setSearch}
                        className="w-full sm:w-80"
                    />
                    <div className="py-2.5">
                        <Checkbox label={t.customers.archived} checked={archived} onValue={setArchived} />
                    </div>
                    <Button type="submit" className="min-h-11">
                        {t.common.search}
                    </Button>
                </Form>
            </search>
            {customers.data.length === 0 ? (
                <Empty>
                    {filters.search !== ''
                        ? t.customers.noneFound
                        : filters.archived
                          ? t.customers.noneArchived
                          : t.customers.none}
                </Empty>
            ) : (
                <div className="sheet">
                    <Ledger caption={t.customers.title} columns={columns} rows={customers.data} />
                </div>
            )}
            <Pagination of={customers} />
        </Page>
    );
}
