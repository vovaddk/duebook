import { useForm } from '@inertiajs/react';
import { Button, ButtonLink, Form, Page, Radios, SelectField, TextArea, TextField } from '@/components/ui';
import { useText } from '@/i18n';
import { toDecimal, useFormat } from '@/lib/format';
import { newKey, useCompany } from '@/lib/hooks';
import { index, store } from '@/routes/payments';
import type { InvoiceRow, PaymentMethod, Reference } from '@/types';

interface Props {
    customers: Reference[];
    invoices: InvoiceRow[];
    customerId: number | null;
    invoiceId: number | null;
}

export default function PaymentForm({ customers, invoices, customerId, invoiceId }: Props) {
    const t = useText();
    const { money } = useFormat();
    const company = useCompany();
    const chosen = invoices.find((invoice) => invoice.id === invoiceId);
    const form = useForm({
        key: newKey(),
        customer_id: (chosen?.customer.id ?? customerId)?.toString() ?? '',
        invoice_id: chosen?.id.toString() ?? '',
        amount: chosen === undefined ? '' : toDecimal(chosen.balance_minor, 2),
        received_on: company.today,
        method: 'bank_transfer' as PaymentMethod,
        reference: '',
        note: '',
    });
    const { data, setData, errors } = form;
    const open = invoices.filter((invoice) => invoice.customer.id.toString() === data.customer_id);

    const chooseInvoice = (id: string) => {
        const invoice = invoices.find((candidate) => candidate.id.toString() === id);
        setData({
            ...data,
            invoice_id: id,
            amount: invoice === undefined ? data.amount : toDecimal(invoice.balance_minor, 2),
        });
    };

    return (
        <Page title={t.payments.add}>
            <Form
                className="sheet grid max-w-3xl gap-5 p-5 sm:grid-cols-2 sm:p-6"
                onSubmit={() => form.submit(store(company.slug))}
            >
                <SelectField
                    label={t.common.customer}
                    value={data.customer_id}
                    onValue={(value) => setData({ ...data, customer_id: value, invoice_id: '' })}
                    error={errors.customer_id}
                >
                    <option value="">{t.common.chooseOne}</option>
                    {customers.map((customer) => (
                        <option key={customer.id} value={customer.id}>
                            {customer.name}
                        </option>
                    ))}
                </SelectField>
                <SelectField
                    label={t.payments.forInvoice}
                    value={data.invoice_id}
                    onValue={chooseInvoice}
                    error={errors.invoice_id}
                >
                    <option value="">{t.payments.oldestFirst}</option>
                    {open.map((invoice) => (
                        <option key={invoice.id} value={invoice.id}>
                            {invoice.number}, {t.payments.owed(money(invoice.balance_minor))}
                        </option>
                    ))}
                </SelectField>
                <TextField
                    numeric
                    label={`${t.common.amount}, ${company.currency}`}
                    hint={t.payments.overpayHint}
                    value={data.amount}
                    onValue={(value) => setData('amount', value)}
                    error={errors.amount}
                />
                <TextField
                    type="date"
                    label={t.payments.receivedOn}
                    max={company.today}
                    value={data.received_on}
                    onValue={(value) => setData('received_on', value)}
                    error={errors.received_on}
                />
                <div className="sm:col-span-2">
                    <Radios
                        legend={t.payments.method}
                        options={t.payments.methods}
                        value={data.method}
                        onValue={(value) => setData('method', value)}
                        error={errors.method}
                    />
                </div>
                <TextField
                    className="sm:col-span-2"
                    label={t.payments.reference}
                    optional
                    value={data.reference}
                    onValue={(value) => setData('reference', value)}
                    error={errors.reference}
                />
                <TextArea
                    className="sm:col-span-2"
                    label={t.common.note}
                    optional
                    value={data.note}
                    onValue={(value) => setData('note', value)}
                    error={errors.note}
                />
                <div className="flex flex-wrap gap-2 sm:col-span-2">
                    <Button type="submit" variant="primary" disabled={form.processing}>
                        {t.payments.add}
                    </Button>
                    <ButtonLink href={index(company.slug)}>{t.common.cancel}</ButtonLink>
                </div>
            </Form>
        </Page>
    );
}
