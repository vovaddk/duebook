import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Button, Form, TextField } from '@/components/ui';
import { useText } from '@/i18n';
import { login } from '@/routes';
import { store } from '@/routes/register';

export default function Register() {
    const t = useText();
    const { locale } = usePage().props;
    const form = useForm({ name: '', email: '', password: '', password_confirmation: '', locale });

    return (
        <>
            <Head title={t.auth.register} />
            <h1 className="mb-6 text-3xl font-bold tracking-tight">{t.auth.register}</h1>
            <Form
                className="grid gap-5"
                onSubmit={() =>
                    form.submit(store(), { onFinish: () => form.reset('password', 'password_confirmation') })
                }
            >
                <TextField
                    label={t.auth.yourName}
                    autoComplete="name"
                    value={form.data.name}
                    onValue={(value) => form.setData('name', value)}
                    error={form.errors.name}
                />
                <TextField
                    type="email"
                    label={t.common.email}
                    autoComplete="username"
                    value={form.data.email}
                    onValue={(value) => form.setData('email', value)}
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
                    {t.auth.register}
                </Button>
            </Form>
            <p className="mt-6">
                {t.auth.haveAccount}{' '}
                <Link href={login()} className="link">
                    {t.auth.login}
                </Link>
            </p>
        </>
    );
}
