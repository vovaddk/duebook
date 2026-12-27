import { Link, router, useForm, usePage } from '@inertiajs/react';
import { InvoiceDocument } from '@/components/invoice-document';
import {
    Button,
    ButtonLink,
    Dialog,
    DialogActions,
    Fact,
    Facts,
    Form,
    OneTimeLink,
    Page,
    Section,
    SelectField,
    StateBadge,
} from '@/components/ui';
import { useText } from '@/i18n';
import { useFormat } from '@/lib/format';
import { newKey, useCompany } from '@/lib/hooks';
import { create as createCreditNote } from '@/routes/credit-notes';
import { show as showCustomer } from '@/routes/customers';
import { destroy as revokeLink, store as createLink } from '@/routes/invoice-links';
import { applyCredit, destroy, edit, issue, pdf, show } from '@/routes/invoices';
import { create as createPayment, show as showPayment } from '@/routes/payments';
import type { EntryReason, InvoiceDocument as Document, InvoiceRow, ReminderStatus } from '@/types';

interface Props {
    invoice: InvoiceRow & {
        document: Document;
        lock_version: number;
        credited_minor: number;
        paid_minor: number;
        corrects: { id: number; number: string } | null;
    };
    credit_minor: number;
    entries: { id: number; payment_id: number; amount_minor: number; reason: EntryReason; date: string }[];
    credit_notes: { id: number; number: string; total_minor: number; correction_reason: string; issue_date: string }[];
    links: { id: number; active: boolean; revoked: boolean; views: number; expires_at: string; automatic: boolean }[];
    reminders: { id: number; offset_days: number; status: ReminderStatus; sent_at: string | null }[];
}

function DraftActions({ invoice }: { invoice: Props['invoice'] }) {
    const t = useText();
    const company = useCompany();
    const issuing = useForm({ lock_version: invoice.lock_version });
    const deleting = useForm({});

    return (
        <>
            <Dialog trigger={t.invoices.issue} variant="primary" title={t.invoices.issueTitle}>
                {(close) => (
                    <Form onSubmit={() => issuing.submit(issue([company.slug, invoice.id]), { onSuccess: close })}>
                        <p>{t.invoices.issueText}</p>
                        <DialogActions close={close} submit={t.invoices.issue} processing={issuing.processing} />
                    </Form>
                )}
            </Dialog>
            <ButtonLink href={edit([company.slug, invoice.id])}>{t.common.edit}</ButtonLink>
            <Dialog trigger={t.invoices.deleteDraft} variant="danger" title={t.invoices.deleteTitle}>
                {(close) => (
                    <Form onSubmit={() => deleting.submit(destroy([company.slug, invoice.id]))}>
                        <p>{t.invoices.deleteText}</p>
                        <DialogActions
                            close={close}
                            submit={t.invoices.deleteDraft}
                            processing={deleting.processing}
                            danger
                        />
                    </Form>
                )}
            </Dialog>
        </>
    );
}

function IssuedActions({ invoice, creditMinor }: { invoice: Props['invoice']; creditMinor: number }) {
    const t = useText();
    const { money } = useFormat();
    const company = useCompany();
    const credit = useForm({ key: newKey() });

    return (
        <>
            {invoice.balance_minor > 0 && (
                <ButtonLink variant="primary" href={createPayment(company.slug, { query: { invoice: invoice.id } })}>
                    {t.invoices.recordPayment}
                </ButtonLink>
            )}
            {invoice.balance_minor > 0 && creditMinor > 0 && (
                <Button
                    disabled={credit.processing}
                    onClick={() =>
                        credit.submit(applyCredit([company.slug, invoice.id]), {
                            preserveScroll: true,
                            onSuccess: () => credit.setData('key', newKey()),
                        })
                    }
                >
                    {t.invoices.applyCredit(money(Math.min(creditMinor, invoice.balance_minor)))}
                </Button>
            )}
            {invoice.credited_minor < invoice.total_minor && (
                <ButtonLink href={createCreditNote([company.slug, invoice.id])}>{t.invoices.correct}</ButtonLink>
            )}
        </>
    );
}

function CustomerLinks({ invoice, links }: { invoice: Props['invoice']; links: Props['links'] }) {
    const t = useText();
    const { dateTime } = useFormat();
    const company = useCompany();
    const { flash } = usePage();
    const form = useForm({ days: '30' });

    return (
        <Section title={t.invoices.links}>
            {flash.url !== undefined && <OneTimeLink key={flash.url} url={flash.url} text={t.invoices.newLink} />}
            <div className="sheet p-5">
                <p className="mb-3 text-sm text-soft">{t.invoices.linksHint}</p>
                {links.length > 0 && (
                    <ul className="mb-4 divide-y divide-line border-y border-line">
                        {links.map((link) => (
                            <li key={link.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2">
                                <span className="mr-auto">
                                    {link.revoked
                                        ? t.invoices.linkRevoked
                                        : link.active
                                          ? `${t.invoices.linkActive} ${dateTime(link.expires_at)}`
                                          : t.invoices.linkExpired}
                                    <span className="block text-sm text-soft">
                                        {t.invoices.views(link.views)}
                                        {link.automatic && `, ${t.invoices.linkAutomatic}`}
                                    </span>
                                </span>
                                {link.active && company.can.manage && (
                                    <Button
                                        onClick={() =>
                                            router.delete(revokeLink([company.slug, invoice.id, link.id]).url, {
                                                preserveScroll: true,
                                            })
                                        }
                                    >
                                        {t.invoices.revoke}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                {company.can.manage && (
                    <Form
                        className="flex flex-wrap items-end gap-2"
                        onSubmit={() => form.submit(createLink([company.slug, invoice.id]), { preserveScroll: true })}
                    >
                        <SelectField
                            label={t.invoices.linkDays}
                            value={form.data.days}
                            onValue={(value) => form.setData('days', value)}
                            className="w-36"
                        >
                            {[7, 30, 90].map((option) => (
                                <option key={option} value={option}>
                                    {t.days(option)}
                                </option>
                            ))}
                        </SelectField>
                        <Button type="submit" className="min-h-11" disabled={form.processing}>
                            {t.invoices.createLink}
                        </Button>
                    </Form>
                )}
            </div>
        </Section>
    );
}

export default function InvoicePage({ invoice, credit_minor, entries, credit_notes, links, reminders }: Props) {
    const t = useText();
    const { money, date, dateTime } = useFormat();
    const company = useCompany();
    const { locale } = usePage().props;
    const isDraft = invoice.state === 'draft';
    const isCreditNote = invoice.document.kind === 'credit_note';
    const title = isDraft ? t.invoices.draft : (invoice.number ?? '');

    return (
        <Page
            title={isCreditNote ? `${t.invoices.creditNote} ${title}` : title}
            actions={
                <>
                    {company.can.manage && isDraft && <DraftActions invoice={invoice} />}
                    {company.can.manage && !isDraft && !isCreditNote && (
                        <IssuedActions invoice={invoice} creditMinor={credit_minor} />
                    )}
                    <a href={pdf([company.slug, invoice.id]).url} target="_blank" rel="noreferrer" className="button">
                        {t.common.openPdf}
                    </a>
                </>
            }
        >
            <div className="mb-6 flex flex-wrap items-center gap-x-6 gap-y-2">
                {!isCreditNote && <StateBadge state={invoice.state} />}
                <Link href={showCustomer([company.slug, invoice.customer.id])} className="link">
                    {invoice.customer.name}
                </Link>
                {isDraft && <span className="text-soft">{t.invoices.draftBanner}</span>}
                {invoice.state === 'overdue' && (
                    <span className="font-semibold text-red">{t.invoices.late(invoice.days_overdue)}</span>
                )}
                {invoice.corrects !== null && (
                    <span>
                        {t.invoices.corrects}{' '}
                        <Link href={show([company.slug, invoice.corrects.id])} className="link number">
                            {invoice.corrects.number}
                        </Link>
                    </span>
                )}
            </div>

            <div className="grid items-start gap-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <InvoiceDocument document={invoice.document} locale={locale} />

                {!isDraft && !isCreditNote && (
                    <div className="grid gap-8">
                        <Section title={t.invoices.money}>
                            <div className="sheet p-5">
                                <Facts>
                                    <Fact label={t.common.total}>
                                        <span className="number">{money(invoice.total_minor)}</span>
                                    </Fact>
                                    {invoice.credited_minor > 0 && (
                                        <Fact label={t.invoices.credited}>
                                            <span className="number">{money(-invoice.credited_minor)}</span>
                                        </Fact>
                                    )}
                                    <Fact label={t.invoices.paid}>
                                        <span className="number">{money(-invoice.paid_minor)}</span>
                                    </Fact>
                                    <div className="flex flex-wrap items-baseline justify-between gap-x-6 border-t-2 border-ink pt-2 text-xl font-bold">
                                        <dt>{t.invoices.balance}</dt>
                                        <dd className="number">{money(invoice.balance_minor)}</dd>
                                    </div>
                                </Facts>
                                {entries.length > 0 && (
                                    <>
                                        <h3 className="mt-6 mb-2 text-sm text-soft">{t.invoices.trail}</h3>
                                        <ul className="divide-y divide-line border-y border-line">
                                            {entries.map((entry) => (
                                                <li
                                                    key={entry.id}
                                                    className="flex flex-wrap justify-between gap-x-4 py-2"
                                                >
                                                    <Link
                                                        href={showPayment([company.slug, entry.payment_id])}
                                                        className="link"
                                                    >
                                                        {t.invoices.entryReasons[entry.reason]}
                                                    </Link>
                                                    <span className="number font-medium">
                                                        {money(entry.amount_minor)}
                                                    </span>
                                                    <span className="w-full text-sm text-soft">
                                                        {dateTime(entry.date)}
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                    </>
                                )}
                            </div>
                        </Section>

                        {credit_notes.length > 0 && (
                            <Section title={t.invoices.creditNotes}>
                                <ul className="sheet divide-y divide-line px-5">
                                    {credit_notes.map((note) => (
                                        <li key={note.id} className="flex flex-wrap justify-between gap-x-4 py-3">
                                            <Link href={show([company.slug, note.id])} className="link number">
                                                {note.number}
                                            </Link>
                                            <span className="number font-medium">{money(note.total_minor)}</span>
                                            <span className="w-full text-sm text-soft">
                                                {date(note.issue_date)}, {note.correction_reason}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                        )}

                        <CustomerLinks invoice={invoice} links={links} />

                        <Section title={t.invoices.reminders}>
                            {reminders.length === 0 ? (
                                <p className="text-soft">{t.invoices.noReminders}</p>
                            ) : (
                                <ul className="sheet divide-y divide-line px-5">
                                    {reminders.map((reminder) => (
                                        <li key={reminder.id} className="flex flex-wrap justify-between gap-x-4 py-3">
                                            <span>{t.reminders.offset(reminder.offset_days)}</span>
                                            <span className="font-medium">{t.reminders.statuses[reminder.status]}</span>
                                            {reminder.sent_at !== null && (
                                                <span className="w-full text-sm text-soft">
                                                    {dateTime(reminder.sent_at)}
                                                </span>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Section>
                    </div>
                )}
            </div>
        </Page>
    );
}
