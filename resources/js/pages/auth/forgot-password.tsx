import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Form, TextField } from '@/components/ui';
import { useText } from '@/i18n';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status: string | null }) {
    const t = useText();
    const form = useForm({ email: '' });

    return (
        <>
            <Head title={t.auth.forgotTitle} />
            <h1 className="mb-3 text-3xl font-bold tracking-tight">{t.auth.forgotTitle}</h1>
            <p className="mb-6">{t.auth.forgotText}</p>
            {status !== null && (
                <p role="status" className="mb-5 border border-green bg-mint px-4 py-3">
                    {status}
                </p>
            )}
            <Form className="grid gap-5" onSubmit={() => form.submit(email())}>
                <TextField
                    type="email"
                    label={t.common.email}
                    autoComplete="username"
                    value={form.data.email}
                    onValue={(value) => form.setData('email', value)}
                    error={form.errors.email}
                />
                <Button type="submit" variant="primary" disabled={form.processing}>
                    {t.auth.sendLink}
                </Button>
            </Form>
            <p className="mt-6">
                <Link href={login()} className="link">
                    {t.auth.backToLogin}
                </Link>
            </p>
        </>
    );
}
