import { useForm } from '@inertiajs/react';
import { Button, Checkbox, Form, Page, Section, SelectField, TextArea, TextField } from '@/components/ui';
import { useText } from '@/i18n';
import { useCompany } from '@/lib/hooks';
import { update } from '@/routes/settings';

interface Props {
    settings: {
        name: string;
        legal_name: string;
        tax_id: string | null;
        address: string | null;
        email: string | null;
        iban: string | null;
        timezone: string;
        invoice_prefix: string;
        credit_note_prefix: string;
        payment_terms_days: number;
        reminders_enabled: boolean;
        reminder_offsets: number[];
        default_tax_rate: string;
    };
    timezones: string[];
}

export default function CompanySettings({ settings, timezones }: Props) {
    const t = useText();
    const company = useCompany();
    const form = useForm({
        ...settings,
        tax_id: settings.tax_id ?? '',
        address: settings.address ?? '',
        email: settings.email ?? '',
        iban: settings.iban ?? '',
        payment_terms_days: settings.payment_terms_days.toString(),
        reminder_offsets: settings.reminder_offsets.join(', '),
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const offsetError = Object.entries(errors).find(([name]) => name.startsWith('reminder_offsets'))?.[1];

    const save = () => {
        form.transform((values) => ({
            ...values,
            reminder_offsets: values.reminder_offsets
                .split(',')
                // A typed minus is often a dash from the keyboard or from this page's own hint.
                .map((offset) => offset.trim().replace(/^[−–—]/, '-'))
                .filter((offset) => offset !== ''),
        }));
        form.submit(update(company.slug), { preserveScroll: true });
    };

    return (
        <Page title={t.settings.title}>
            <Form className="grid max-w-3xl gap-10" onSubmit={save}>
                <Section title={t.settings.details}>
                    <div className="sheet grid gap-5 p-5 sm:grid-cols-2 sm:p-6">
                        <TextField
                            label={t.settings.displayName}
                            value={data.name}
                            onValue={(value) => setData('name', value)}
                            error={errors.name}
                        />
                        <TextField
                            label={t.settings.legalName}
                            value={data.legal_name}
                            onValue={(value) => setData('legal_name', value)}
                            error={errors.legal_name}
                        />
                        <TextField
                            label={t.customers.taxId}
                            optional
                            value={data.tax_id}
                            onValue={(value) => setData('tax_id', value)}
                            error={errors.tax_id}
                        />
                        <TextField
                            type="email"
                            label={t.common.email}
                            optional
                            value={data.email}
                            onValue={(value) => setData('email', value)}
                            error={errors.email}
                        />
                        <TextField
                            className="sm:col-span-2"
                            label={t.settings.iban}
                            optional
                            spellCheck={false}
                            value={data.iban}
                            onValue={(value) => setData('iban', value)}
                            error={errors.iban}
                        />
                        <TextArea
                            className="sm:col-span-2"
                            label={t.customers.address}
                            optional
                            value={data.address}
                            onValue={(value) => setData('address', value)}
                            error={errors.address}
                        />
                    </div>
                </Section>
                <Section title={t.settings.numbering}>
                    <div className="sheet grid gap-5 p-5 sm:grid-cols-2 sm:p-6">
                        <TextField
                            label={t.settings.invoicePrefix}
                            hint={t.settings.prefixHint}
                            value={data.invoice_prefix}
                            onValue={(value) => setData('invoice_prefix', value)}
                            error={errors.invoice_prefix}
                        />
                        <TextField
                            label={t.settings.creditNotePrefix}
                            value={data.credit_note_prefix}
                            onValue={(value) => setData('credit_note_prefix', value)}
                            error={errors.credit_note_prefix}
                        />
                        <TextField
                            label={t.settings.terms}
                            inputMode="numeric"
                            value={data.payment_terms_days}
                            onValue={(value) => setData('payment_terms_days', value)}
                            error={errors.payment_terms_days}
                        />
                        <TextField
                            label={t.settings.taxRate}
                            inputMode="decimal"
                            value={data.default_tax_rate}
                            onValue={(value) => setData('default_tax_rate', value)}
                            error={errors.default_tax_rate}
                        />
                        <SelectField
                            className="sm:col-span-2"
                            label={t.settings.timezone}
                            hint={t.settings.timezoneHint}
                            value={data.timezone}
                            onValue={(value) => setData('timezone', value)}
                            error={errors.timezone}
                        >
                            {timezones.map((timezone) => (
                                <option key={timezone}>{timezone}</option>
                            ))}
                        </SelectField>
                    </div>
                </Section>
                <Section title={t.settings.reminders}>
                    <div className="sheet grid gap-5 p-5 sm:p-6">
                        <Checkbox
                            label={t.settings.remindersOn}
                            checked={data.reminders_enabled}
                            onValue={(value) => setData('reminders_enabled', value)}
                        />
                        <TextField
                            label={t.settings.offsets}
                            hint={t.settings.offsetsHint}
                            value={data.reminder_offsets}
                            onValue={(value) => setData('reminder_offsets', value)}
                            error={offsetError}
                        />
                    </div>
                </Section>
                <div>
                    <Button type="submit" variant="primary" disabled={form.processing}>
                        {t.common.save}
                    </Button>
                </div>
            </Form>
        </Page>
    );
}
