import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Button,
    type Column,
    Dialog,
    DialogActions,
    Form,
    Ledger,
    OneTimeLink,
    Page,
    Section,
    SelectField,
    TextField,
} from '@/components/ui';
import { useText } from '@/i18n';
import { useFormat } from '@/lib/format';
import { useCompany } from '@/lib/hooks';
import { invite, remove, update, withdraw } from '@/routes/team';
import type { Role } from '@/types';

interface Member {
    id: number;
    user_id: number;
    name: string;
    email: string;
    role: Role;
}

interface Props {
    members: Member[];
    invitations: { id: number; email: string; role: Role; expires_at: string; expired: boolean }[];
}

function RoleOptions() {
    const t = useText();

    return (Object.keys(t.roles) as Role[]).map((role) => (
        <option key={role} value={role}>
            {t.roles[role]}
        </option>
    ));
}

function RoleForm({ member }: { member: Member }) {
    const t = useText();
    const company = useCompany();
    const [role, setRole] = useState<Role>(member.role);

    return (
        <Form
            className="flex flex-wrap items-center gap-2"
            onSubmit={() =>
                router.put(
                    update([company.slug, member.id]).url,
                    { role },
                    {
                        preserveScroll: true,
                        onError: () => setRole(member.role),
                    },
                )
            }
        >
            <SelectField
                hideLabel
                className="w-40"
                label={t.team.roleOf(member.name)}
                value={role}
                onValue={(value) => setRole(value as Role)}
            >
                <RoleOptions />
            </SelectField>
            {role !== member.role && <Button type="submit">{t.common.save}</Button>}
        </Form>
    );
}

export default function Team({ members, invitations }: Props) {
    const t = useText();
    const { dateTime } = useFormat();
    const company = useCompany();
    const { flash, props } = usePage();
    const form = useForm({ email: '', role: 'accountant' as Role });
    const removal = useForm({});
    const columns: Column<Member>[] = [
        {
            label: t.team.person,
            cell: (member) => (
                <>
                    {member.name}
                    {member.user_id === props.user?.id && (
                        <span className="font-normal text-soft"> ({t.team.you})</span>
                    )}
                    <span className="block text-sm font-normal wrap-anywhere text-soft">{member.email}</span>
                </>
            ),
        },
        { label: t.team.role, cell: (member) => <RoleForm key={member.role} member={member} /> },
        {
            label: t.common.remove,
            cell: (member) => (
                <Dialog trigger={t.common.remove} title={t.team.removeTitle(member.name)}>
                    {(close) => (
                        <Form onSubmit={() => removal.submit(remove([company.slug, member.id]), { onSuccess: close })}>
                            <p>{t.team.removeText}</p>
                            <DialogActions
                                close={close}
                                submit={t.common.remove}
                                processing={removal.processing}
                                danger
                            />
                        </Form>
                    )}
                </Dialog>
            ),
        },
    ];

    return (
        <Page title={t.team.title}>
            <div className="sheet mb-10">
                <Ledger caption={t.team.title} columns={columns} rows={members} />
            </div>
            <div className="grid items-start gap-10 lg:grid-cols-2">
                <Section title={t.team.invite}>
                    {flash.url !== undefined && (
                        <OneTimeLink key={flash.url} url={flash.url} text={t.team.inviteLink} />
                    )}
                    <Form
                        className="sheet grid gap-5 p-5 sm:p-6"
                        onSubmit={() =>
                            form.submit(invite(company.slug), {
                                preserveScroll: true,
                                onSuccess: () => form.reset(),
                            })
                        }
                    >
                        <TextField
                            type="email"
                            label={t.common.email}
                            autoComplete="off"
                            value={form.data.email}
                            onValue={(value) => form.setData('email', value)}
                            error={form.errors.email}
                        />
                        <SelectField
                            label={t.team.role}
                            hint={t.roleHints[form.data.role]}
                            value={form.data.role}
                            onValue={(value) => form.setData('role', value as Role)}
                            error={form.errors.role}
                        >
                            <RoleOptions />
                        </SelectField>
                        <div>
                            <Button type="submit" variant="primary" disabled={form.processing}>
                                {t.team.sendInvite}
                            </Button>
                        </div>
                    </Form>
                </Section>
                {invitations.length > 0 && (
                    <Section title={t.team.waiting}>
                        <ul className="sheet divide-y divide-line px-5">
                            {invitations.map((invitation) => (
                                <li key={invitation.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                                    <span className="mr-auto wrap-anywhere">
                                        {invitation.email}
                                        <span className="block text-sm text-soft">
                                            {t.roles[invitation.role]},{' '}
                                            {invitation.expired
                                                ? t.team.expired.toLowerCase()
                                                : `${t.team.expires.toLowerCase()} ${dateTime(invitation.expires_at)}`}
                                        </span>
                                    </span>
                                    <Button
                                        aria-label={t.team.withdrawFor(invitation.email)}
                                        onClick={() =>
                                            router.delete(withdraw([company.slug, invitation.id]).url, {
                                                preserveScroll: true,
                                            })
                                        }
                                    >
                                        {t.team.withdraw}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </Section>
                )}
            </div>
        </Page>
    );
}
