import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Checkbox, Form, TextField } from '@/components/ui';
import { useText } from '@/i18n';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

export default function Login({ status }: { status: string | null }) {
    const t = useText();
    const form = useForm({ email: '', password: '', remember: false });

    return (
        <>
            <Head title={t.auth.login} />
            <h1 className="mb-6 text-3xl font-bold tracking-tight">{t.auth.login}</h1>
            {status !== null && (
                <p role="status" className="mb-5 border border-green bg-mint px-4 py-3">
                    {status}
                </p>
            )}
            <Form
                className="grid gap-5"
                onSubmit={() => form.submit(store(), { onFinish: () => form.reset('password') })}
            >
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
                    autoComplete="current-password"
                    value={form.data.password}
                    onValue={(value) => form.setData('password', value)}
                    error={form.errors.password}
                />
                <Checkbox
                    label={t.auth.remember}
                    checked={form.data.remember}
                    onValue={(value) => form.setData('remember', value)}
                />
                <Button type="submit" variant="primary" disabled={form.processing}>
                    {t.auth.login}
                </Button>
            </Form>
            <p className="mt-6">
                <Link href={request()} className="link">
                    {t.auth.forgot}
                </Link>
            </p>
            <p className="mt-2">
                {t.auth.noAccount}{' '}
                <Link href={register()} className="link">
                    {t.auth.register}
                </Link>
            </p>
        </>
    );
}
