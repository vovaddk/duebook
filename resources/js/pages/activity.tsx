import { Empty, Page, Pagination } from '@/components/ui';
import { useText } from '@/i18n';
import { useFormat } from '@/lib/format';
import type { Paginated, Role } from '@/types';

interface Event {
    id: number;
    action: string;
    subject_label: string | null;
    details: {
        amount_minor?: number;
        total_minor?: number;
        from?: Role;
        to?: Role;
        role?: Role;
        reason?: string;
        invoice?: string | null;
    };
    actor: string | null;
    created_at: string;
}

export default function Activity({ events }: { events: Paginated<Event> }) {
    const t = useText();
    const { money, dateTime } = useFormat();

    const describe = ({ details }: Event) => {
        const amount = details.amount_minor ?? details.total_minor;

        return [
            details.invoice,
            amount !== undefined && money(amount),
            details.role !== undefined && t.roles[details.role],
            details.from !== undefined &&
                details.to !== undefined &&
                `${t.roles[details.from]} → ${t.roles[details.to]}`,
            details.reason,
        ]
            .filter(Boolean)
            .join(', ');
    };

    return (
        <Page title={t.activity.title}>
            {events.data.length === 0 ? (
                <Empty>{t.activity.none}</Empty>
            ) : (
                <ol className="sheet feed">
                    {events.data.map((event) => (
                        <li
                            key={event.id}
                            className="grid gap-x-6 px-4 py-2.5 odd:bg-band sm:grid-cols-[11rem_minmax(0,1fr)_12rem] sm:px-6"
                        >
                            <time dateTime={event.created_at} className="number text-soft">
                                {dateTime(event.created_at)}
                            </time>
                            <span className="wrap-anywhere">
                                {t.activity.actions[event.action] ?? event.action}
                                {event.subject_label !== null && (
                                    <strong className="ml-1.5">{event.subject_label}</strong>
                                )}
                                <span className="ml-1.5 text-soft">{describe(event)}</span>
                            </span>
                            <span className="sm:text-right">{event.actor ?? t.activity.system}</span>
                        </li>
                    ))}
                </ol>
            )}
            <Pagination of={events} />
        </Page>
    );
}
