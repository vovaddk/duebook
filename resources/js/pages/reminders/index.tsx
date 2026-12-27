import { Link, router } from '@inertiajs/react';
import { Button, type Column, Empty, Ledger, Page, Pagination } from '@/components/ui';
import { useText } from '@/i18n';
import { useFormat } from '@/lib/format';
import { useCompany } from '@/lib/hooks';
import { show as showInvoice } from '@/routes/invoices';
import { retry } from '@/routes/reminders';
import type { Paginated, Reference, ReminderStatus } from '@/types';

interface Row {
    id: number;
    offset_days: number;
    attempts: number;
    skip_reason: string | null;
    email: string | null;
    status: ReminderStatus;
    sent_at: string | null;
    created_at: string;
    invoice: { id: number; number: string };
    customer: Reference;
}

interface Props {
    enabled: boolean;
    offsets: number[];
    reminders: Paginated<Row>;
}

export default function Reminders({ enabled, offsets, reminders }: Props) {
    const t = useText();
    const { dateTime } = useFormat();
    const company = useCompany();
    const columns: Column<Row>[] = [
        {
            label: t.common.invoice,
            cell: (row) => (
                <Link href={showInvoice([company.slug, row.invoice.id])} className="link number">
                    {row.invoice.number}
                </Link>
            ),
        },
        { label: t.common.customer, cell: (row) => row.customer.name },
        { label: t.reminders.stage, cell: (row) => t.reminders.offset(row.offset_days) },
        {
            label: t.common.status,
            cell: (row) => (
                <span>
                    <span
                        className={
                            row.status === 'failed' || row.status === 'uncertain'
                                ? 'font-semibold text-red'
                                : 'font-medium'
                        }
                    >
                        {t.reminders.statuses[row.status]}
                    </span>
                    <span className="block max-w-72 text-sm text-soft">
                        {row.status === 'sent' && row.sent_at !== null && dateTime(row.sent_at)}
                        {row.status === 'uncertain' && t.reminders.uncertainHint}
                        {row.status === 'skipped' && t.reminders.skipReasons[row.skip_reason ?? '']}
                        {(row.status === 'failed' || row.status === 'queued') &&
                            row.attempts > 0 &&
                            t.reminders.attempts(row.attempts)}
                    </span>
                </span>
            ),
        },
        ...(company.can.manage
            ? [
                  {
                      label: t.reminders.action,
                      cell: (row: Row) =>
                          (row.status === 'failed' || row.status === 'uncertain') && (
                              <Button
                                  aria-label={`${t.reminders.retry}: ${row.invoice.number}`}
                                  onClick={() =>
                                      router.post(retry([company.slug, row.id]).url, {}, { preserveScroll: true })
                                  }
                              >
                                  {t.reminders.retry}
                              </Button>
                          ),
                  },
              ]
            : []),
    ];

    return (
        <Page title={t.reminders.title}>
            <p className="mb-5">
                {!enabled && t.reminders.off}
                {enabled && offsets.length === 0 && t.reminders.noStages}
                {enabled && offsets.length > 0 && `${t.reminders.on} ${offsets.map(t.reminders.offset).join('; ')}.`}
            </p>
            {reminders.data.length === 0 ? (
                <Empty>{t.reminders.none}</Empty>
            ) : (
                <div className="sheet">
                    <Ledger caption={t.reminders.title} columns={columns} rows={reminders.data} />
                </div>
            )}
            <Pagination of={reminders} />
        </Page>
    );
}
