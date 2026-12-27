import clsx from 'clsx';
import { useText } from '@/i18n';
import { useFormat } from '@/lib/format';
import type { Buckets } from '@/types';

const order: { key: keyof Buckets; color: string }[] = [
    { key: 'current', color: 'bg-age-0' },
    { key: 'd1_30', color: 'bg-age-1' },
    { key: 'd31_60', color: 'bg-age-2' },
    { key: 'd61_90', color: 'bg-age-3' },
    { key: 'd90_plus', color: 'bg-age-4' },
];

/** One debt split by how late it is. The widths are proportional; the text carries the amounts. */
export function AgeingBar({ buckets, size = 'small' }: { buckets: Buckets; size?: 'small' | 'large' }) {
    const t = useText();
    const { money } = useFormat();
    const parts = order.filter(({ key }) => buckets[key] > 0);

    return (
        <div
            role="img"
            aria-label={parts.map(({ key }) => `${t.ageing[key]}: ${money(buckets[key])}`).join('; ')}
            className={clsx('flex gap-px', size === 'large' ? 'h-9' : 'h-3.5 min-w-32')}
        >
            {parts.map(({ key, color }) => (
                <div
                    key={key}
                    title={`${t.ageing[key]}: ${money(buckets[key])}`}
                    className={clsx(color, 'min-w-1')}
                    style={{ flexGrow: buckets[key], flexBasis: 0 }}
                />
            ))}
        </div>
    );
}

export function AgeingLegend({ buckets }: { buckets: Buckets }) {
    const t = useText();
    const { money } = useFormat();

    return (
        <dl className="mt-3 grid grid-cols-[repeat(auto-fit,minmax(9.5rem,1fr))] gap-x-4 gap-y-3">
            {order.map(({ key, color }) => (
                <div key={key}>
                    <dt className="flex items-center gap-2 text-sm text-soft">
                        <span aria-hidden className={clsx('size-3 shrink-0', color)} />
                        {t.ageing[key]}
                    </dt>
                    <dd className={clsx('number font-semibold', buckets[key] === 0 && 'font-normal text-soft')}>
                        {money(buckets[key])}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
