import { Head, useForm } from '@inertiajs/react';
import { Button, Form, TextField } from '@/components/ui';
import { useText } from '@/i18n';
import { update } from '@/routes/password';

export default function ResetPassword({ email, token }: { email: string; token: string }) {
    const t = useText();
    const form = useForm({ email, token, password: '', password_confirmation: '' });

    return (
        <>
            <Head title={t.auth.resetTitle} />
            <h1 className="mb-6 text-3xl font-bold tracking-tight">{t.auth.resetTitle}</h1>
            <Form
                className="grid gap-5"
                onSubmit={() =>
                    form.submit(update(), { onFinish: () => form.reset('password', 'password_confirmation') })
                }
            >
                <TextField
                    type="email"
                    label={t.common.email}
                    autoComplete="username"
                    readOnly
                    value={form.data.email}
                    onValue={() => undefined}
                    error={form.errors.email}
                />
                <TextField
                    type="password"
                    label={t.common.password}
                    autoComplete="new-password"
                    value={form.data.password}
                    onValue={(value) => form.setData('password', value)}
                    error={form.errors.password}
                />
                <TextField
                    type="password"
                    label={t.auth.passwordRepeat}
                    autoComplete="new-password"
                    value={form.data.password_confirmation}
                    onValue={(value) => form.setData('password_confirmation', value)}
                    error={form.errors.password_confirmation}
                />
                <Button type="submit" variant="primary" disabled={form.processing}>
                    {t.profile.change}
                </Button>
            </Form>
        </>
    );
}
