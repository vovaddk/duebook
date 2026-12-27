import { Head, Link, router, usePage } from '@inertiajs/react';
import clsx from 'clsx';
import { TriangleAlert } from 'lucide-react';
import {
    type ComponentProps,
    type FormEvent,
    type InputHTMLAttributes,
    type ReactNode,
    type SelectHTMLAttributes,
    type TextareaHTMLAttributes,
    useEffect,
    useId,
    useRef,
    useState,
} from 'react';
import { useText } from '@/i18n';
import type { InvoiceState, Paginated } from '@/types';

export function Page({ title, actions, children }: { title: string; actions?: ReactNode; children: ReactNode }) {
    return (
        <>
            <Head title={title} />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">{title}</h1>
                {actions !== undefined && <div className="flex flex-wrap gap-2">{actions}</div>}
            </div>
            {children}
        </>
    );
}

export function Section({ title, children, className }: { title: string; children: ReactNode; className?: string }) {
    const id = useId();

    return (
        <section aria-labelledby={id} className={className}>
            <h2 id={id} className="mb-3 text-lg font-bold">
                {title}
            </h2>
            {children}
        </section>
    );
}

type Variant = 'primary' | 'plain' | 'danger';

const variants: Record<Variant, string> = {
    primary: 'button button-primary',
    plain: 'button',
    danger: 'button button-danger',
};

export function Button({
    variant = 'plain',
    className,
    type = 'button',
    ...props
}: ComponentProps<'button'> & { variant?: Variant }) {
    return <button type={type} className={clsx(variants[variant], className)} {...props} />;
}

export function ButtonLink({
    variant = 'plain',
    className,
    ...props
}: ComponentProps<typeof Link> & { variant?: Variant }) {
    return <Link className={clsx(variants[variant], className)} {...props} />;
}

/** True from a request that got no answer until the next one starts. */
function useConnectionLost() {
    const [lost, setLost] = useState(false);

    useEffect(() => {
        const stops = [
            router.on('start', () => setLost(false)),
            router.on('networkError', (event) => {
                event.preventDefault();
                setLost(true);
            }),
        ];

        return () => stops.forEach((stop) => stop());
    }, []);

    return lost;
}

/** Messages of the business rules, as opposed to errors of single fields, and of a lost connection. */
export function RuleError({ except }: { except?: object }) {
    const t = useText();
    const { errors } = usePage().props;
    const { rule } = errors as Record<string, string | undefined>;
    const lost = useConnectionLost();
    const message = lost ? t.common.connectionLost : errors === except ? undefined : rule;

    if (message === undefined) {
        return null;
    }

    return (
        <div
            role="alert"
            data-rule-error
            tabIndex={-1}
            className="mb-5 flex items-start gap-3 border border-red bg-blush px-4 py-3"
        >
            <TriangleAlert aria-hidden className="mt-0.5 size-5 shrink-0 text-red" />
            <p>{message}</p>
        </div>
    );
}

interface FieldProps {
    label: string;
    error?: string;
    hint?: string;
    optional?: boolean;
    /** Keeps the label for screen readers only, where a column heading already shows it. */
    hideLabel?: boolean;
}

function Field({
    label,
    error,
    hint,
    optional = false,
    hideLabel = false,
    children,
    className,
}: FieldProps & {
    className?: string;
    children: (control: { id: string; 'aria-invalid'?: true; 'aria-describedby'?: string }) => ReactNode;
}) {
    const t = useText();
    const id = useId();
    const described = [hint !== undefined && `${id}-hint`, error !== undefined && `${id}-error`].filter(Boolean);

    return (
        <div className={className}>
            <label htmlFor={id} className={hideLabel ? 'sr-only' : 'mb-1 block font-medium'}>
                {label}
                {optional && <span className="font-normal text-soft"> ({t.common.optional})</span>}
            </label>
            {children({
                id,
                ...(error !== undefined && { 'aria-invalid': true as const }),
                ...(described.length > 0 && { 'aria-describedby': described.join(' ') }),
            })}
            {hint !== undefined && (
                <p id={`${id}-hint`} className="mt-1 text-sm text-soft">
                    {hint}
                </p>
            )}
            {error !== undefined && (
                <p id={`${id}-error`} className="mt-1 text-sm font-medium text-red">
                    {error}
                </p>
            )}
        </div>
    );
}

interface Editable {
    value: string;
    onValue: (value: string) => void;
}

export function TextField({
    label,
    error,
    hint,
    optional,
    hideLabel,
    className,
    onValue,
    numeric = false,
    ...input
}: FieldProps & Editable & { numeric?: boolean } & Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange'>) {
    return (
        <Field {...{ label, error, hint, optional, hideLabel, className }}>
            {(control) => (
                <input
                    {...control}
                    {...(numeric && { inputMode: 'decimal' as const, autoComplete: 'off' })}
                    {...input}
                    className={clsx('control', numeric && 'number text-right')}
                    onChange={(event) => onValue(event.target.value)}
                />
            )}
        </Field>
    );
}

export function TextArea({
    label,
    error,
    hint,
    optional,
    className,
    onValue,
    ...area
}: FieldProps & Editable & Omit<TextareaHTMLAttributes<HTMLTextAreaElement>, 'value' | 'onChange'>) {
    return (
        <Field {...{ label, error, hint, optional, className }}>
            {(control) => (
                <textarea
                    rows={3}
                    {...control}
                    {...area}
                    className="control"
                    onChange={(event) => onValue(event.target.value)}
                />
            )}
        </Field>
    );
}

export function SelectField({
    label,
    error,
    hint,
    optional,
    hideLabel,
    className,
    onValue,
    ...select
}: FieldProps & Editable & Omit<SelectHTMLAttributes<HTMLSelectElement>, 'value' | 'onChange'>) {
    return (
        <Field {...{ label, error, hint, optional, hideLabel, className }}>
            {(control) => (
                <select
                    {...control}
                    {...select}
                    className="control"
                    onChange={(event) => onValue(event.target.value)}
                />
            )}
        </Field>
    );
}

export function Checkbox({
    label,
    checked,
    onValue,
}: {
    label: string;
    checked: boolean;
    onValue: (checked: boolean) => void;
}) {
    const id = useId();

    return (
        <div className="flex items-start gap-3">
            <input
                id={id}
                type="checkbox"
                checked={checked}
                onChange={(event) => onValue(event.target.checked)}
                className="mt-0.5 size-5 shrink-0 accent-green"
            />
            <label htmlFor={id}>{label}</label>
        </div>
    );
}

export function Radios<Value extends string>({
    legend,
    options,
    value,
    onValue,
    error,
}: {
    legend: string;
    options: Record<Value, string>;
    value: Value;
    onValue: (value: Value) => void;
    error?: string;
}) {
    const name = useId();

    return (
        <fieldset>
            <legend className="mb-1 font-medium">{legend}</legend>
            <div className="flex flex-wrap gap-x-5 gap-y-1">
                {(Object.entries(options) as [Value, string][]).map(([option, label]) => (
                    <label key={option} className="flex min-h-11 items-center gap-2">
                        <input
                            type="radio"
                            name={name}
                            checked={value === option}
                            onChange={() => onValue(option)}
                            className="size-5 accent-green"
                        />
                        {label}
                    </label>
                ))}
            </div>
            {error !== undefined && <p className="mt-1 text-sm font-medium text-red">{error}</p>}
        </fieldset>
    );
}

/** The server checks every field and answers in the person's language, so browser bubbles are off. */
export function Form({
    onSubmit,
    children,
    className,
    label,
}: {
    onSubmit: () => void;
    children: ReactNode;
    className?: string;
    label?: string;
}) {
    return (
        <form
            noValidate
            aria-label={label}
            className={className}
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                onSubmit();
            }}
        >
            {children}
        </form>
    );
}

/** A button that opens a native modal. The contents exist only while it is open, so they start fresh. */
export function Dialog({
    trigger,
    variant,
    title,
    children,
}: {
    trigger: ReactNode;
    variant?: Variant;
    title: string;
    children: (close: () => void) => ReactNode;
}) {
    const { errors } = usePage().props;
    const [open, setOpen] = useState(false);
    // What went wrong before the dialog was opened has nothing to do with it.
    const [earlier, setEarlier] = useState<object>();
    const dialog = useRef<HTMLDialogElement>(null);
    const heading = useId();

    useEffect(() => {
        if (open) {
            dialog.current?.showModal();
        } else {
            // Closing, rather than removing the element, lets the browser return focus to the button.
            dialog.current?.close();
        }
    }, [open]);

    return (
        <>
            <Button
                variant={variant}
                onClick={() => {
                    setEarlier(errors);
                    setOpen(true);
                }}
            >
                {trigger}
            </Button>
            <dialog
                ref={dialog}
                aria-labelledby={heading}
                onClose={() => setOpen(false)}
                className="m-auto w-[min(34rem,calc(100vw-2rem))] border-t-4 border-green bg-sheet p-6 text-left text-ink"
            >
                {open && (
                    <>
                        <h2 id={heading} className="mb-3 text-xl font-bold">
                            {title}
                        </h2>
                        <RuleError except={earlier} />
                        {children(() => setOpen(false))}
                    </>
                )}
            </dialog>
        </>
    );
}

export function DialogActions({
    close,
    submit,
    processing,
    danger = false,
}: {
    close: () => void;
    submit: string;
    processing: boolean;
    danger?: boolean;
}) {
    const t = useText();

    return (
        <div className="mt-6 flex flex-wrap justify-end gap-2">
            <Button onClick={close} disabled={processing}>
                {t.common.cancel}
            </Button>
            <Button type="submit" variant={danger ? 'danger' : 'primary'} disabled={processing}>
                {submit}
            </Button>
        </div>
    );
}

export interface Column<Row> {
    label: string;
    numeric?: boolean;
    cell: (row: Row) => ReactNode;
}

/** The first column is the row's heading. On a narrow screen each row turns into a card. */
export function Ledger<Row extends { id: number }>({
    caption,
    columns,
    rows,
}: {
    caption: string;
    columns: Column<Row>[];
    rows: Row[];
}) {
    return (
        // eslint-disable-next-line jsx-a11y/no-noninteractive-tabindex -- a wide table scrolls, and the keyboard has to reach it
        <div className="ledger" role="group" aria-label={caption} tabIndex={0}>
            <table>
                <caption className="sr-only">{caption}</caption>
                <thead>
                    <tr>
                        {columns.map((column) => (
                            <th key={column.label} scope="col" className={clsx(column.numeric && 'numeric')}>
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <tr key={row.id}>
                            {columns.map((column, index) =>
                                index === 0 ? (
                                    <th key={column.label} scope="row">
                                        {column.cell(row)}
                                    </th>
                                ) : (
                                    <td
                                        key={column.label}
                                        data-label={column.label}
                                        className={clsx(column.numeric && 'numeric number')}
                                    >
                                        {column.cell(row)}
                                    </td>
                                ),
                            )}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function Empty({ children }: { children: ReactNode }) {
    return <div className="sheet px-6 py-10 text-center text-soft">{children}</div>;
}

/** Says that a list is not complete, so nobody adds up half of it. */
export function ShownOf({ shown, total }: { shown: number; total: number }) {
    const t = useText();

    return total > shown && <p className="mt-3 text-soft">{t.common.shownOf(shown, total)}</p>;
}

export function Pagination({ of }: { of: Paginated<unknown> }) {
    const t = useText();

    if (of.last_page === 1) {
        return null;
    }

    return (
        <nav aria-label={t.common.page(of.current_page, of.last_page)} className="mt-4 flex items-center gap-4">
            {of.prev_page_url !== null && <ButtonLink href={of.prev_page_url}>{t.common.previous}</ButtonLink>}
            <span className="number text-soft">{t.common.page(of.current_page, of.last_page)}</span>
            {of.next_page_url !== null && <ButtonLink href={of.next_page_url}>{t.common.next}</ButtonLink>}
        </nav>
    );
}

export function Tabs({ label, tabs }: { label: string; tabs: { href: string; label: string; current: boolean }[] }) {
    return (
        <nav aria-label={label} className="flex flex-wrap gap-1">
            {tabs.map((tab) => (
                <Link
                    key={tab.href}
                    href={tab.href}
                    aria-current={tab.current ? 'page' : undefined}
                    className="flex min-h-10 items-center border-b-3 border-transparent px-3 hover:bg-band aria-[current]:border-green aria-[current]:font-bold"
                >
                    {tab.label}
                </Link>
            ))}
        </nav>
    );
}

const badges: Record<InvoiceState, string> = {
    draft: 'border border-dashed border-edge text-soft',
    open: 'border border-edge bg-sheet',
    partial: 'bg-sand text-brown',
    overdue: 'bg-red text-white',
    paid: 'bg-green text-white',
    credited: 'border border-edge bg-sheet text-soft',
};

export function StateBadge({ state }: { state: InvoiceState }) {
    const t = useText();

    return (
        <span className={clsx('inline-block rounded-sm px-2 py-0.5 text-sm whitespace-nowrap', badges[state])}>
            {t.states[state]}
        </span>
    );
}

/** Label and value pairs. */
export function Facts({ children, className }: { children: ReactNode; className?: string }) {
    return <dl className={clsx('grid gap-x-6 gap-y-2', className)}>{children}</dl>;
}

export function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex flex-wrap justify-between gap-x-6">
            <dt className="text-soft">{label}</dt>
            <dd className="text-right font-medium wrap-anywhere">{children}</dd>
        </div>
    );
}

/** An address that is shown once: only its hash is kept on the server. */
export function OneTimeLink({ url, text }: { url: string; text: string }) {
    const t = useText();
    const [copied, setCopied] = useState(false);
    const input = useRef<HTMLInputElement>(null);

    const copy = async () => {
        input.current?.select();

        try {
            await navigator.clipboard.writeText(url);
            setCopied(true);
        } catch {
            // No clipboard outside HTTPS. The address is selected, so it can be copied by hand.
        }
    };

    return (
        <div role="status" className="mb-4 border border-green bg-band p-4">
            <p className="mb-2">{text}</p>
            <div className="flex gap-2">
                <input ref={input} readOnly value={url} aria-label={t.invoices.linkUrl} className="control" />
                <Button onClick={() => void copy()}>{copied ? t.common.copied : t.common.copy}</Button>
            </div>
        </div>
    );
}
