import { useForm } from '@inertiajs/react';
import { Button, Form, Page } from '@/components/ui';
import { useText } from '@/i18n';
import { accept } from '@/routes/invitations';
import type { Role } from '@/types';

interface Props {
    token: string;
    email: string;
    role: Role;
    companyName: string;
    open: boolean;
}

export default function InvitationPage({ token, email, role, companyName, open }: Props) {
    const t = useText();
    const form = useForm({});

    return (
        <Page title={t.invitation.title(companyName)}>
            <div className="sheet max-w-xl p-6">
                {open ? (
                    <Form onSubmit={() => form.submit(accept(token))}>
                        <p className="mb-5">{t.invitation.text(email, t.roles[role])}</p>
                        <Button type="submit" variant="primary" disabled={form.processing}>
                            {t.invitation.accept}
                        </Button>
                    </Form>
                ) : (
                    <p>{t.invitation.closed}</p>
                )}
            </div>
        </Page>
    );
}
