import { router } from '@inertiajs/react';
import { useState } from 'react';
import { InvoiceTable } from '@/components/invoice-table';
import { Button, ButtonLink, Empty, Form, Page, Pagination, Tabs, TextField } from '@/components/ui';
import { useText } from '@/i18n';
import { useCompany } from '@/lib/hooks';
import { create, index } from '@/routes/invoices';
import type { InvoiceRow, Paginated } from '@/types';

const filters = ['all', 'draft', 'unpaid', 'overdue', 'paid'] as const;

interface Props {
    filters: { search: string; status: (typeof filters)[number] };
    invoices: Paginated<InvoiceRow>;
}

export default function Invoices({ filters: active, invoices }: Props) {
    const t = useText();
    const company = useCompany();
    const [search, setSearch] = useState(active.search);
    const query = (status: string, text: string) => ({
        ...(status !== 'all' && { status }),
        ...(text !== '' && { search: text }),
    });

    return (
        <Page
            title={t.invoices.title}
            actions={
                company.can.manage && (
                    <ButtonLink variant="primary" href={create(company.slug)}>
                        {t.invoices.add}
                    </ButtonLink>
                )
            }
        >
            <div className="mb-5 flex flex-wrap items-end justify-between gap-4">
                <Tabs
                    label={t.invoices.filterLabel}
                    tabs={filters.map((status) => ({
                        href: index(company.slug, { query: query(status, active.search) }).url,
                        label: t.invoices.filters[status],
                        current: status === active.status,
                    }))}
                />
                <search>
                    <Form
                        className="flex items-end gap-2"
                        onSubmit={() => router.get(index(company.slug).url, query(active.status, search))}
                    >
                        <TextField
                            type="search"
                            label={t.invoices.searchLabel}
                            value={search}
                            onValue={setSearch}
                            className="sm:w-72"
                        />
                        <Button type="submit" className="min-h-11">
                            {t.common.search}
                        </Button>
                    </Form>
                </search>
            </div>
            {invoices.data.length === 0 ? (
                <Empty>{t.invoices.none}</Empty>
            ) : (
                <div className="sheet">
                    <InvoiceTable caption={t.invoices.title} rows={invoices.data} />
                </div>
            )}
            <Pagination of={invoices} />
        </Page>
    );
}
