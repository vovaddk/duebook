<?php

namespace App\Http\Controllers;

use App\Actions\Payments\ApplyCredit;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\ReturnPayment;
use App\Enums\PaymentKind;
use App\Http\Presenters\InvoicePresenter;
use App\Http\Presenters\PaymentPresenter;
use App\Http\Requests\PaymentRequest;
use App\Models\Allocation;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Rules\DecimalInput;
use App\Support\Money\Decimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function index(Company $company): Response
    {
        Gate::authorize('viewAny', Payment::class);

        return Inertia::render('payments/index', [
            'payments' => Payment::query()->withRemainder()->with('customer')->orderByDesc('received_on')->orderByDesc('payments.id')
                ->paginate(25)->through(PaymentPresenter::row(...)),
        ]);
    }

    public function create(Request $request, Company $company): Response
    {
        Gate::authorize('create', Payment::class);

        return Inertia::render('payments/form', [
            'customers' => Customer::query()->orderBy('name')->get()->map(static fn (Customer $customer): array => $customer->only(['id', 'name'])),
            'invoices' => Invoice::query()->outstanding()->withBalance()->with('customer')->orderBy('due_date')->orderBy('id')->get()
                ->map(static fn (Invoice $invoice): array => InvoicePresenter::row($invoice, $company)),
            'customerId' => $request->integer('customer') ?: null,
            'invoiceId' => $request->integer('invoice') ?: null,
        ]);
    }

    public function store(PaymentRequest $request, Company $company, RecordPayment $record): RedirectResponse
    {
        $data = $request->payment();
        $record->handle($company, $this->actor($request), $request->string('key')->toString(), $data);
        $this->notice('payment_recorded');

        return $data['invoice_id'] === null
            ? to_route('customers.show', [$company, $data['customer_id']])
            : to_route('invoices.show', [$company, $data['invoice_id']]);
    }

    public function show(Company $company, Payment $payment): Response
    {
        Gate::authorize('view', $payment);
        $payment = Payment::query()->withRemainder()->with(['customer', 'author', 'original'])->findOrFail($payment->id);

        return Inertia::render('payments/show', [
            'payment' => [
                ...PaymentPresenter::row($payment),
                'note' => $payment->note,
                'author' => $payment->author->name,
                'refundable_minor' => $payment->refundableMinor(),
                'reversible' => $payment->kind === PaymentKind::Payment && $payment->returnedMinor() === 0,
                'original_id' => $payment->refund_of_id,
            ],
            'entries' => $payment->allocations()->with('invoice')->orderBy('id')->get()->map(static fn (Allocation $allocation): array => [
                'id' => $allocation->id, 'invoice' => $allocation->invoice->only(['id', 'number']),
                'amount_minor' => $allocation->amount_minor, 'reason' => $allocation->reason->value,
                'date' => $allocation->created_at->toIso8601String(),
            ]),
            'returns' => $payment->returns()->orderBy('id')->get()->map(static fn (Payment $entry): array => [
                'id' => $entry->id, 'kind' => $entry->kind->value, 'amount_minor' => $entry->amount_minor,
                'received_on' => $entry->received_on->toDateString(), 'note' => $entry->note,
            ]),
        ]);
    }

    public function refund(Request $request, Company $company, Payment $payment, ReturnPayment $return): RedirectResponse
    {
        Gate::authorize('giveBack', $payment);
        $data = $request->validate([
            'key' => ['required', 'uuid'], 'amount' => ['required', DecimalInput::payment()],
            'date' => ['required', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:500'],
        ]);
        $return->refund($company, $payment, $this->actor($request), $data['key'], Decimal::parse($data['amount'], 2), $data['date'], $data['note'] ?? null);
        $this->notice('refund_recorded');

        return back();
    }

    public function reverse(Request $request, Company $company, Payment $payment, ReturnPayment $return): RedirectResponse
    {
        Gate::authorize('giveBack', $payment);
        $data = $request->validate(['key' => ['required', 'uuid'], 'note' => ['nullable', 'string', 'max:500']]);
        $return->reverse($company, $payment, $this->actor($request), $data['key'], $data['note'] ?? null);
        $this->notice('payment_reversed');

        return back();
    }

    public function applyCredit(Request $request, Company $company, Invoice $invoice, ApplyCredit $apply): RedirectResponse
    {
        Gate::authorize('create', Payment::class);
        $apply->handle($invoice, $this->actor($request), $request->validate(['key' => ['required', 'uuid']])['key']);
        $this->notice('credit_applied');

        return back();
    }
}
