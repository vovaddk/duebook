export type Locale = 'en' | 'uk';
export type Role = 'owner' | 'accountant' | 'viewer';
export type InvoiceState = 'draft' | 'open' | 'partial' | 'overdue' | 'paid' | 'credited';
export type PaymentKind = 'payment' | 'refund' | 'reversal';
export type PaymentMethod = 'bank_transfer' | 'card' | 'cash';
export type EntryReason = 'payment' | 'credit_applied' | 'credit_note' | 'refund' | 'reversal';
export type ReminderStatus = 'queued' | 'sending' | 'sent' | 'failed' | 'uncertain' | 'skipped';
export type BankStatus = 'pending' | 'matched' | 'ignored';

export interface Company {
    name: string;
    slug: string;
    currency: string;
    today: string;
    role: Role;
    can: { manage: boolean; administer: boolean };
}

export interface SharedProps {
    locale: Locale;
    user: { id: number; name: string; email: string } | null;
    company: Company | null;
    companies: { name: string; slug: string }[];
}

export interface Reference {
    id: number;
    name: string;
}

/** Amounts are whole numbers of minor units (kopiykas, cents). */
export interface Buckets {
    current: number;
    d1_30: number;
    d31_60: number;
    d61_90: number;
    d90_plus: number;
}

export interface Balance {
    customer_id: number;
    debt_minor: number;
    overdue_minor: number;
    credit_minor: number;
    invoices: number;
    oldest_due: string | null;
    buckets: Buckets;
}

export interface InvoiceRow {
    id: number;
    number: string | null;
    customer: Reference;
    issue_date: string | null;
    due_date: string | null;
    state: InvoiceState;
    days_overdue: number;
    total_minor: number;
    balance_minor: number;
}

export interface Party {
    name: string;
    tax_id: string | null;
    address: string | null;
    email: string | null;
    iban?: string | null;
    locale?: Locale;
}

export interface TaxGroup {
    rate_bp: number;
    base_minor: number;
    tax_minor: number;
}

export interface InvoiceDocument {
    kind: 'invoice' | 'credit_note';
    number: string | null;
    currency: string;
    issue_date: string | null;
    due_date: string | null;
    payment_terms_days: number;
    seller: Party;
    buyer: Party;
    notes: string | null;
    correction_reason: string | null;
    subtotal_minor: number;
    discount_minor: number;
    tax_minor: number;
    total_minor: number;
    tax_breakdown: TaxGroup[];
    lines: {
        id: number;
        position: number;
        description: string;
        quantity_milli: number;
        unit: string | null;
        unit_price_minor: number;
        tax_rate_bp: number;
        gross_minor: number;
    }[];
}

export interface PaymentRow {
    id: number;
    kind: PaymentKind;
    customer: Reference;
    amount_minor: number;
    credit_minor: number;
    received_on: string;
    method: PaymentMethod;
    reference: string | null;
}

export interface Paginated<Row> {
    data: Row[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}
