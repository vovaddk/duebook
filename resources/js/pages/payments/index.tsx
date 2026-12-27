import { PaymentTable } from '@/components/payment-table';
import { ButtonLink, Empty, Page, Pagination } from '@/components/ui';
import { useText } from '@/i18n';
import { useCompany } from '@/lib/hooks';
import { create } from '@/routes/payments';
import type { Paginated, PaymentRow } from '@/types';

export default function Payments({ payments }: { payments: Paginated<PaymentRow> }) {
    const t = useText();
    const company = useCompany();

    return (
        <Page
            title={t.payments.title}
            actions={
                company.can.manage && (
                    <ButtonLink variant="primary" href={create(company.slug)}>
                        {t.payments.add}
                    </ButtonLink>
                )
            }
        >
            {payments.data.length === 0 ? (
                <Empty>{t.payments.none}</Empty>
            ) : (
                <div className="sheet">
                    <PaymentTable caption={t.payments.title} rows={payments.data} />
                </div>
            )}
            <Pagination of={payments} />
        </Page>
    );
}
