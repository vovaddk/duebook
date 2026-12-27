import { useForm } from '@inertiajs/react';
import { Button, Form, Page, SelectField, TextField } from '@/components/ui';
import { useText } from '@/i18n';
import { store } from '@/routes/companies';

interface Props {
    currencies: string[];
    timezones: string[];
}

/** Browsers may report a name the server does not list, such as the old "Europe/Kiev". */
function guessTimezone(known: string[]): string {
    const local = Intl.DateTimeFormat().resolvedOptions().timeZone;
    const current = local === 'Europe/Kiev' ? 'Europe/Kyiv' : local;

    return known.includes(current) ? current : 'UTC';
}

export default function CreateCompany({ currencies, timezones }: Props) {
    const t = useText();
    const form = useForm({
        name: '',
        legal_name: '',
        currency: currencies[0] ?? '',
        timezone: guessTimezone(timezones),
    });

    return (
        <Page title={t.companies.createTitle}>
            <p className="mb-6 max-w-prose">{t.companies.createIntro}</p>
            <Form className="sheet grid max-w-xl gap-5 p-5 sm:p-6" onSubmit={() => form.submit(store())}>
                <TextField
                    label={t.settings.displayName}
                    value={form.data.name}
                    onValue={(value) => form.setData('name', value)}
                    error={form.errors.name}
                />
                <TextField
                    label={t.settings.legalName}
                    value={form.data.legal_name}
                    onValue={(value) => form.setData('legal_name', value)}
                    error={form.errors.legal_name}
                />
                <SelectField
                    label={t.settings.currency}
                    hint={t.settings.currencyHint}
                    value={form.data.currency}
                    onValue={(value) => form.setData('currency', value)}
                    error={form.errors.currency}
                >
                    {currencies.map((currency) => (
                        <option key={currency}>{currency}</option>
                    ))}
                </SelectField>
                <SelectField
                    label={t.settings.timezone}
                    hint={t.settings.timezoneHint}
                    value={form.data.timezone}
                    onValue={(value) => form.setData('timezone', value)}
                    error={form.errors.timezone}
                >
                    {timezones.map((timezone) => (
                        <option key={timezone}>{timezone}</option>
                    ))}
                </SelectField>
                <div>
                    <Button type="submit" variant="primary" disabled={form.processing}>
                        {t.companies.create}
                    </Button>
                </div>
            </Form>
        </Page>
    );
}
