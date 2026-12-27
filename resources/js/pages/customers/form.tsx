import { useForm, usePage } from '@inertiajs/react';
import { Button, ButtonLink, Checkbox, Form, Page, SelectField, TextArea, TextField } from '@/components/ui';
import { useText } from '@/i18n';
import { useCompany } from '@/lib/hooks';
import { index, show, store, update } from '@/routes/customers';
import type { Locale } from '@/types';

interface Props {
    customer: {
        id: number;
        name: string;
        email: string | null;
        tax_id: string | null;
        address: string | null;
        locale: Locale;
        payment_terms_days: number | null;
        reminders_enabled: boolean;
    } | null;
    defaultTerms: number;
}

export default function CustomerForm({ customer, defaultTerms }: Props) {
    const t = useText();
    const company = useCompany();
    const { locale } = usePage().props;
    const form = useForm({
        name: customer?.name ?? '',
        email: customer?.email ?? '',
        tax_id: customer?.tax_id ?? '',
        address: customer?.address ?? '',
        locale: customer?.locale ?? locale,
        payment_terms_days: customer?.payment_terms_days?.toString() ?? '',
        reminders_enabled: customer?.reminders_enabled ?? true,
    });

    return (
        <Page title={customer === null ? t.customers.add : t.customers.editTitle}>
            <Form
                className="sheet grid max-w-3xl gap-5 p-6 sm:grid-cols-2"
                onSubmit={() =>
                    form.submit(customer === null ? store(company.slug) : update([company.slug, customer.id]))
                }
            >
                <TextField
                    className="sm:col-span-2"
                    label={t.common.name}
                    autoComplete="off"
                    value={form.data.name}
                    onValue={(value) => form.setData('name', value)}
                    error={form.errors.name}
                />
                <TextField
                    label={t.common.email}
                    optional
                    type="email"
                    autoComplete="off"
                    value={form.data.email}
                    onValue={(value) => form.setData('email', value)}
                    error={form.errors.email}
                />
                <TextField
                    label={t.customers.taxId}
                    optional
                    autoComplete="off"
                    value={form.data.tax_id}
                    onValue={(value) => form.setData('tax_id', value)}
                    error={form.errors.tax_id}
                />
                <TextArea
                    className="sm:col-span-2"
                    label={t.customers.address}
                    optional
                    value={form.data.address}
                    onValue={(value) => form.setData('address', value)}
                    error={form.errors.address}
                />
                <SelectField
                    label={t.customers.locale}
                    value={form.data.locale}
                    onValue={(value) => form.setData('locale', value as Locale)}
                    error={form.errors.locale}
                >
                    <option value="en">English</option>
                    <option value="uk">Українська</option>
                </SelectField>
                <TextField
                    label={t.customers.terms}
                    optional
                    hint={t.customers.termsHint(defaultTerms)}
                    inputMode="numeric"
                    value={form.data.payment_terms_days}
                    onValue={(value) => form.setData('payment_terms_days', value)}
                    error={form.errors.payment_terms_days}
                />
                <div className="sm:col-span-2">
                    <Checkbox
                        label={t.customers.reminders}
                        checked={form.data.reminders_enabled}
                        onValue={(value) => form.setData('reminders_enabled', value)}
                    />
                </div>
                <div className="flex gap-2 sm:col-span-2">
                    <Button type="submit" variant="primary" disabled={form.processing}>
                        {t.common.save}
                    </Button>
                    <ButtonLink href={customer === null ? index(company.slug) : show([company.slug, customer.id])}>
                        {t.common.cancel}
                    </ButtonLink>
                </div>
            </Form>
        </Page>
    );
}
