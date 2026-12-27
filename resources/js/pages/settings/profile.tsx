import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button, Form, Page, Section, SelectField, TextField } from '@/components/ui';
import { useText } from '@/i18n';
import { password, update } from '@/routes/profile';
import type { Locale } from '@/types';

export default function Profile() {
    const t = useText();
    const { user, locale } = usePage().props;
    const form = useForm({ name: user?.name ?? '', locale });
    const [shownLocale, setShownLocale] = useState(locale);
    const secret = useForm({ current_password: '', password: '', password_confirmation: '' });

    // The language can also be switched in the menu. Saving this form must not switch it back.
    if (locale !== shownLocale) {
        setShownLocale(locale);
        form.setData('locale', locale);
    }

    return (
        <Page title={t.profile.title}>
            <div className="grid max-w-xl gap-10">
                <Form
                    className="sheet grid gap-5 p-5 sm:p-6"
                    onSubmit={() => form.submit(update(), { preserveScroll: true })}
                >
                    <p className="text-soft">{user?.email}</p>
                    <TextField
                        label={t.auth.yourName}
                        autoComplete="name"
                        value={form.data.name}
                        onValue={(value) => form.setData('name', value)}
                        error={form.errors.name}
                    />
                    <SelectField
                        label={t.common.language}
                        value={form.data.locale}
                        onValue={(value) => form.setData('locale', value as Locale)}
                        error={form.errors.locale}
                    >
                        <option value="en">English</option>
                        <option value="uk">Українська</option>
                    </SelectField>
                    <div>
                        <Button type="submit" variant="primary" disabled={form.processing}>
                            {t.common.save}
                        </Button>
                    </div>
                </Form>
                <Section title={t.profile.passwordTitle}>
                    <Form
                        className="sheet grid gap-5 p-5 sm:p-6"
                        onSubmit={() =>
                            secret.submit(password(), { preserveScroll: true, onSuccess: () => secret.reset() })
                        }
                    >
                        <TextField
                            type="password"
                            label={t.profile.current}
                            autoComplete="current-password"
                            value={secret.data.current_password}
                            onValue={(value) => secret.setData('current_password', value)}
                            error={secret.errors.current_password}
                        />
                        <TextField
                            type="password"
                            label={t.profile.new}
                            autoComplete="new-password"
                            value={secret.data.password}
                            onValue={(value) => secret.setData('password', value)}
                            error={secret.errors.password}
                        />
                        <TextField
                            type="password"
                            label={t.profile.repeat}
                            autoComplete="new-password"
                            value={secret.data.password_confirmation}
                            onValue={(value) => secret.setData('password_confirmation', value)}
                            error={secret.errors.password_confirmation}
                        />
                        <div>
                            <Button type="submit" variant="primary" disabled={secret.processing}>
                                {t.profile.change}
                            </Button>
                        </div>
                    </Form>
                </Section>
            </div>
        </Page>
    );
}
