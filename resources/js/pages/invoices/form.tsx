import { useForm } from '@inertiajs/react';
import clsx from 'clsx';
import { Plus, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { Totals } from '@/components/invoice-document';
import {
    Button,
    ButtonLink,
    Empty,
    Form,
    Page,
    Radios,
    Section,
    SelectField,
    TextArea,
    TextField,
} from '@/components/ui';
import { useText } from '@/i18n';
import { useFormat } from '@/lib/format';
import { newKey, useCompany, usePreview } from '@/lib/hooks';
import { create as createCustomer } from '@/routes/customers';
import { index, preview, show, store, update } from '@/routes/invoices';
import type { TaxGroup } from '@/types';

interface Line {
    description: string;
    quantity: string;
    unit: string;
    unit_price: string;
    tax_rate: string;
}

interface Props {
    customers: { id: number; name: string; terms: number }[];
    defaults: { terms: number; tax_rate: string };
    invoice: {
        id: number;
        customer_id: number;
        payment_terms_days: number;
        discount_type: 'percent' | 'amount';
        discount_value: string;
        notes: string;
        lock_version: number;
        lines: Line[];
    } | null;
    customerId: number | null;
}

interface PreviewTotals {
    lines: { gross_minor: number }[];
    tax_breakdown: TaxGroup[];
    subtotal_minor: number;
    discount_minor: number;
    total_minor: number;
}

export default function InvoiceForm({ customers, defaults, invoice, customerId }: Props) {
    const t = useText();
    const format = useFormat();
    const company = useCompany();
    const preselected = customers.find((customer) => customer.id === customerId);
    const emptyLine = (): Line => ({
        description: '',
        quantity: '1',
        unit: '',
        unit_price: '',
        tax_rate: defaults.tax_rate,
    });
    // Rows can be removed from the middle, so they need identities of their own.
    const [ids, setIds] = useState(() => (invoice?.lines ?? [null]).map(newKey));
    const form = useForm({
        key: newKey(),
        lock_version: invoice?.lock_version ?? 0,
        customer_id: (invoice?.customer_id ?? preselected?.id)?.toString() ?? '',
        payment_terms_days: (invoice?.payment_terms_days ?? preselected?.terms ?? defaults.terms).toString(),
        discount_type: invoice?.discount_type ?? 'percent',
        discount_value: invoice?.discount_value ?? '0',
        notes: invoice?.notes ?? '',
        lines: invoice?.lines ?? [emptyLine()],
    });
    const { data, setData } = form;
    const addButton = useRef<HTMLButtonElement>(null);
    // Names of nested errors such as "lines.0.quantity" come from the server.
    const errors = form.errors as Record<string, string | undefined>;

    const { result, stale, error } = usePreview<PreviewTotals>(preview(company.slug).url, {
        discount_type: data.discount_type,
        discount_value: data.discount_value,
        lines: data.lines.map(({ quantity, unit_price, tax_rate }) => ({ quantity, unit_price, tax_rate })),
    });

    const setLine = (position: number, change: Partial<Line>) =>
        setData(
            'lines',
            data.lines.map((line, at) => (at === position ? { ...line, ...change } : line)),
        );

    const chooseCustomer = (id: string) => {
        const customer = customers.find((candidate) => candidate.id.toString() === id);
        setData({
            ...data,
            customer_id: id,
            payment_terms_days: (customer?.terms ?? defaults.terms).toString(),
        });
    };

    if (customers.length === 0) {
        return (
            <Page title={t.invoices.add}>
                <Empty>
                    <p className="mb-4">{t.invoices.noCustomers}</p>
                    <ButtonLink variant="primary" href={createCustomer(company.slug)}>
                        {t.customers.add}
                    </ButtonLink>
                </Empty>
            </Page>
        );
    }

    return (
        <Page title={invoice === null ? t.invoices.add : t.invoices.editTitle}>
            <Form
                onSubmit={() =>
                    form.submit(invoice === null ? store(company.slug) : update([company.slug, invoice.id]))
                }
            >
                <div className="sheet mb-8 grid gap-5 p-5 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] sm:p-6">
                    <SelectField
                        label={t.common.customer}
                        value={data.customer_id}
                        onValue={chooseCustomer}
                        error={errors.customer_id}
                    >
                        <option value="">{t.common.chooseOne}</option>
                        {customers.map((customer) => (
                            <option key={customer.id} value={customer.id}>
                                {customer.name}
                            </option>
                        ))}
                    </SelectField>
                    <TextField
                        label={t.invoices.terms}
                        inputMode="numeric"
                        value={data.payment_terms_days}
                        onValue={(value) => setData('payment_terms_days', value)}
                        error={errors.payment_terms_days}
                    />
                </div>

                <Section title={t.invoices.lines} className="mb-8">
                    <ol className="sheet">
                        {data.lines.map((line, position) => (
                            <li key={ids[position]} className="border-b border-line p-4 odd:bg-band sm:px-6">
                                <fieldset className="grid grid-cols-2 items-start gap-3 md:grid-cols-[minmax(0,3fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.3fr)_minmax(0,1fr)_minmax(6.5rem,1.2fr)_2.75rem]">
                                    <legend className="sr-only">{t.invoices.line(position + 1)}</legend>
                                    <TextField
                                        className="col-span-2 md:col-span-1"
                                        label={t.invoices.description}
                                        value={line.description}
                                        onValue={(description) => setLine(position, { description })}
                                        error={errors[`lines.${position}.description`]}
                                    />
                                    <TextField
                                        numeric
                                        label={t.invoices.quantity}
                                        value={line.quantity}
                                        onValue={(quantity) => setLine(position, { quantity })}
                                        error={errors[`lines.${position}.quantity`]}
                                    />
                                    <TextField
                                        label={t.invoices.unit}
                                        value={line.unit}
                                        onValue={(unit) => setLine(position, { unit })}
                                        error={errors[`lines.${position}.unit`]}
                                    />
                                    <TextField
                                        numeric
                                        label={t.invoices.unitPrice}
                                        value={line.unit_price}
                                        onValue={(unit_price) => setLine(position, { unit_price })}
                                        error={errors[`lines.${position}.unit_price`]}
                                    />
                                    <TextField
                                        numeric
                                        label={t.invoices.taxRate}
                                        value={line.tax_rate}
                                        onValue={(tax_rate) => setLine(position, { tax_rate })}
                                        error={errors[`lines.${position}.tax_rate`]}
                                    />
                                    <div className="md:text-right">
                                        <p className="mb-1 font-medium">{t.common.amount}</p>
                                        <p className={clsx('number py-2.5 font-semibold', stale && 'opacity-50')}>
                                            {result?.lines[position] === undefined
                                                ? '—'
                                                : format.amount(result.lines[position].gross_minor)}
                                        </p>
                                    </div>
                                    {data.lines.length > 1 && (
                                        <button
                                            type="button"
                                            aria-label={t.invoices.removeLine(position + 1)}
                                            className="grid size-11 place-items-center justify-self-end rounded-md hover:bg-blush md:mt-7"
                                            onClick={() => {
                                                // Errors are named by position, and the positions change now.
                                                form.clearErrors(
                                                    ...(Object.keys(errors).filter((name) =>
                                                        name.startsWith('lines.'),
                                                    ) as (keyof typeof data)[]),
                                                );
                                                addButton.current?.focus();
                                                setIds(ids.filter((_, at) => at !== position));
                                                setData(
                                                    'lines',
                                                    data.lines.filter((_, at) => at !== position),
                                                );
                                            }}
                                        >
                                            <X aria-hidden className="size-5" />
                                        </button>
                                    )}
                                </fieldset>
                            </li>
                        ))}
                    </ol>
                    {data.lines.length < 100 && (
                        <Button
                            ref={addButton}
                            className="mt-3"
                            onClick={() => {
                                setIds([...ids, newKey()]);
                                setData('lines', [...data.lines, emptyLine()]);
                            }}
                        >
                            <Plus aria-hidden className="size-4" />
                            {t.invoices.addLine}
                        </Button>
                    )}
                </Section>

                <div className="grid gap-8 lg:grid-cols-2">
                    <div className="grid content-start gap-5">
                        <div className="flex flex-wrap items-start gap-5">
                            <Radios
                                legend={t.invoices.discountType}
                                options={t.invoices.discountTypes}
                                value={data.discount_type}
                                onValue={(value) => setData('discount_type', value)}
                            />
                            <TextField
                                numeric
                                className="w-40"
                                label={`${t.invoices.discount}, ${data.discount_type === 'percent' ? '%' : company.currency}`}
                                value={data.discount_value}
                                onValue={(value) => setData('discount_value', value)}
                                error={errors.discount_value}
                            />
                        </div>
                        <TextArea
                            label={t.invoices.notes}
                            optional
                            value={data.notes}
                            onValue={(value) => setData('notes', value)}
                            error={errors.notes}
                        />
                    </div>
                    <section aria-label={t.invoices.totals} className="sheet p-5 sm:p-6">
                        {error !== null && <p className="font-medium text-red">{error}</p>}
                        {result === null && error === null && <p className="text-soft">{t.invoices.totalsWaiting}</p>}
                        {result !== null && (
                            <div className={clsx(stale && 'opacity-50')} aria-busy={stale}>
                                <Totals totals={result} format={format} />
                            </div>
                        )}
                    </section>
                </div>

                <div className="mt-8 flex gap-2">
                    <Button type="submit" variant="primary" disabled={form.processing}>
                        {t.invoices.saveDraft}
                    </Button>
                    <ButtonLink href={invoice === null ? index(company.slug) : show([company.slug, invoice.id])}>
                        {t.common.cancel}
                    </ButtonLink>
                </div>
            </Form>
        </Page>
    );
}
