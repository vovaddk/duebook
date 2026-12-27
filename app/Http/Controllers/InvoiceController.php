<?php

namespace App\Http\Controllers;

use App\Actions\Invoices\DeleteInvoiceDraft;
use App\Actions\Invoices\IssueInvoice;
use App\Actions\Invoices\SaveInvoiceDraft;
use App\Enums\DiscountType;
use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Http\Presenters\InvoicePresenter;
use App\Http\Requests\InvoiceDraftRequest;
use App\Models\Allocation;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLink;
use App\Models\Reminder;
use App\Services\DebtReport;
use App\Services\InvoiceCalculator;
use App\Services\InvoicePdf;
use App\Support\Money\Decimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class InvoiceController extends Controller
{
    private const array FILTERS = ['all', 'draft', 'unpaid', 'overdue', 'paid'];

    public function index(Request $request, Company $company): Response
    {
        Gate::authorize('viewAny', Invoice::class);
        $search = trim($request->string('search')->toString());
        $status = in_array($request->query('status'), self::FILTERS, true) ? $request->query('status') : 'all';

        $invoices = Invoice::query()->withBalance()->with('customer')->where('invoices.kind', InvoiceKind::Invoice)
            ->when($search !== '', static function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(static fn ($query) => $query->whereLike('number', $like)
                    ->orWhereHas('customer', static fn ($query) => $query->whereLike('name', $like)));
            });

        match ($status) {
            'draft' => $invoices->where('invoices.status', InvoiceStatus::Draft),
            'unpaid' => $invoices->outstanding(),
            'overdue' => $invoices->outstanding()->where('due_date', '<', $company->today()->toDateString()),
            'paid' => $invoices->where('invoices.status', InvoiceStatus::Issued)->whereRaw(Invoice::BALANCE_SQL.' <= 0'),
            default => null,
        };

        return Inertia::render('invoices/index', [
            'filters' => ['search' => $search, 'status' => $status],
            'invoices' => $invoices->orderByDesc('invoices.id')->paginate(25)->withQueryString()
                ->through(static fn (Invoice $invoice): array => InvoicePresenter::row($invoice, $company)),
        ]);
    }

    public function create(Request $request, Company $company): Response
    {
        Gate::authorize('create', Invoice::class);

        return Inertia::render('invoices/form', [
            ...$this->formOptions($company),
            'invoice' => null,
            'customerId' => $request->integer('customer') ?: null,
        ]);
    }

    public function store(InvoiceDraftRequest $request, Company $company, SaveInvoiceDraft $save): RedirectResponse
    {
        $invoice = $save->create($company, $this->actor($request), $request->string('key')->toString(), $request->draft());

        return to_route('invoices.show', [$company, $invoice]);
    }

    public function show(Company $company, Invoice $invoice, DebtReport $report): Response
    {
        Gate::authorize('view', $invoice);
        $invoice = Invoice::query()->withBalance()->with(['lines', 'customer', 'correctedInvoice'])->findOrFail($invoice->id);

        return Inertia::render('invoices/show', [
            'invoice' => [
                ...InvoicePresenter::row($invoice, $company),
                'document' => InvoicePresenter::document($invoice),
                'lock_version' => $invoice->lock_version,
                'credited_minor' => $invoice->creditedMinor(),
                'paid_minor' => $invoice->allocatedMinor(),
                'corrects' => $invoice->correctedInvoice?->only(['id', 'number']),
            ],
            'credit_minor' => $report->forCustomer($company, $invoice->customer_id)['credit_minor'],
            'entries' => $this->entries($invoice),
            'credit_notes' => $invoice->creditNotes()->orderBy('id')->get()->map(static fn (Invoice $note): array => [
                ...$note->only(['id', 'number', 'total_minor', 'correction_reason']), 'issue_date' => $note->issue_date?->toDateString(),
            ]),
            'links' => $invoice->links()->orderByDesc('id')->limit(20)->get()->map(static fn (InvoiceLink $link): array => [
                'id' => $link->id, 'active' => $link->isActive(), 'revoked' => $link->revoked_at !== null, 'views' => $link->views,
                'expires_at' => $link->expires_at->toIso8601String(), 'automatic' => $link->created_by === null,
            ]),
            'reminders' => $invoice->reminders()->orderBy('offset_days')->get()->map(static fn (Reminder $reminder): array => [
                'id' => $reminder->id, 'offset_days' => $reminder->offset_days, 'status' => $reminder->status->value,
                'sent_at' => $reminder->sent_at?->toIso8601String(),
            ]),
        ]);
    }

    public function edit(Company $company, Invoice $invoice): Response|RedirectResponse
    {
        Gate::authorize('update', $invoice);

        if (! $invoice->isDraft()) {
            return to_route('invoices.show', [$company, $invoice]);
        }

        return Inertia::render('invoices/form', [
            ...$this->formOptions($company, $invoice->customer_id),
            'invoice' => ['id' => $invoice->id, ...InvoicePresenter::form($invoice->load('lines'))],
            'customerId' => null,
        ]);
    }

    public function update(InvoiceDraftRequest $request, Company $company, Invoice $invoice, SaveInvoiceDraft $save): RedirectResponse
    {
        $save->update($invoice, $this->actor($request), $request->integer('lock_version'), $request->draft());
        $this->notice('saved');

        return to_route('invoices.show', [$company, $invoice]);
    }

    public function destroy(Request $request, Company $company, Invoice $invoice, DeleteInvoiceDraft $delete): RedirectResponse
    {
        Gate::authorize('delete', $invoice);
        $delete->handle($invoice, $this->actor($request));
        $this->notice('draft_deleted');

        return to_route('invoices.index', $company);
    }

    public function issue(Request $request, Company $company, Invoice $invoice, IssueInvoice $issue): RedirectResponse
    {
        Gate::authorize('issue', $invoice);
        $version = $request->validate(['lock_version' => ['required', 'integer']])['lock_version'];
        $issue->handle($invoice, $this->actor($request), (int) $version);
        $this->notice('invoice_issued');

        return to_route('invoices.show', [$company, $invoice]);
    }

    /** Totals for the form while it is being filled in, so the browser never does money arithmetic. */
    public function preview(Request $request, Company $company, InvoiceCalculator $calculator): JsonResponse
    {
        Gate::authorize('create', Invoice::class);
        $data = $request->validate(InvoiceDraftRequest::amountRules($request->input('discount_type')));

        return new JsonResponse($calculator->calculate(
            array_values(array_map(InvoiceDraftRequest::amounts(...), $data['lines'])),
            DiscountType::from($data['discount_type']),
            Decimal::parse($data['discount_value'], 2),
        ));
    }

    public function pdf(Company $company, Invoice $invoice, InvoicePdf $pdf): HttpResponse
    {
        Gate::authorize('view', $invoice);

        return response($pdf->render($invoice), headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.rawurlencode($pdf->filename($invoice)).'"',
        ]);
    }

    /** @return array<string, mixed> */
    private function formOptions(Company $company, ?int $including = null): array
    {
        return [
            'customers' => Customer::query()->where(static fn ($query) => $query->whereNull('archived_at')->orWhere('id', $including))
                ->orderBy('name')->get()->map(static fn (Customer $customer): array => [
                    'id' => $customer->id, 'name' => $customer->name, 'terms' => $customer->payment_terms_days ?? $company->payment_terms_days,
                ]),
            'defaults' => ['terms' => $company->payment_terms_days, 'tax_rate' => Decimal::toString($company->default_tax_rate_bp, 2, trim: true)],
        ];
    }

    /** @return list<array<string, mixed>> Every movement of money on this invoice, oldest first. */
    private function entries(Invoice $invoice): array
    {
        return array_values($invoice->allocations()->with('payment')->orderBy('id')->get()->map(static fn (Allocation $allocation): array => [
            'id' => $allocation->id, 'payment_id' => $allocation->payment_id, 'amount_minor' => $allocation->amount_minor,
            'reason' => $allocation->reason->value, 'date' => $allocation->created_at->toIso8601String(),
        ])->all());
    }
}
