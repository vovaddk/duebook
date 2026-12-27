<?php

namespace App\Http\Controllers;

use App\Http\Presenters\InvoicePresenter;
use App\Http\Presenters\PaymentPresenter;
use App\Http\Requests\CustomerRequest;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\DebtReport;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request, Company $company, DebtReport $report): Response
    {
        Gate::authorize('viewAny', Customer::class);
        $search = trim($request->string('search')->toString());
        $archived = $request->boolean('archived');
        $balances = array_column($report->debtors($company), null, 'customer_id');

        return Inertia::render('customers/index', [
            'filters' => ['search' => $search, 'archived' => $archived],
            'customers' => Customer::query()
                ->when($archived, static fn ($query) => $query->whereNotNull('archived_at'), static fn ($query) => $query->whereNull('archived_at'))
                ->when($search !== '', static function ($query) use ($search): void {
                    $like = '%'.addcslashes($search, '%_\\').'%';
                    $query->where(static fn ($query) => $query->whereLike('name', $like)->orWhereLike('email', $like)->orWhereLike('tax_id', $like));
                })
                ->orderBy('name')->orderBy('id')->paginate(25)->withQueryString()
                ->through(static fn (Customer $customer): array => [
                    ...$customer->only(['id', 'name', 'email', 'tax_id']),
                    'debt_minor' => $balances[$customer->id]['debt_minor'] ?? 0,
                    'overdue_minor' => $balances[$customer->id]['overdue_minor'] ?? 0,
                    'credit_minor' => $balances[$customer->id]['credit_minor'] ?? 0,
                ]),
        ]);
    }

    public function create(Company $company): Response
    {
        Gate::authorize('create', Customer::class);

        return Inertia::render('customers/form', ['customer' => null, 'defaultTerms' => $company->payment_terms_days]);
    }

    public function store(CustomerRequest $request, Company $company, Audit $audit): RedirectResponse
    {
        $customer = Customer::create($request->validated());
        $audit->record('customer.created', $customer, $this->actor($request));
        $this->notice('customer_created');

        return to_route('customers.show', [$company, $customer]);
    }

    public function show(Company $company, Customer $customer, DebtReport $report): Response
    {
        Gate::authorize('view', $customer);

        return Inertia::render('customers/show', [
            'customer' => [
                ...$customer->only(['id', 'name', 'email', 'tax_id', 'address', 'locale', 'reminders_enabled']),
                'payment_terms_days' => $customer->payment_terms_days ?? $company->payment_terms_days,
                'archived' => $customer->archived_at !== null,
            ],
            'balance' => $report->debtors($company, $customer->id)[0] ?? null,
            // The page shows the latest 100 of each and says so when there are more.
            'invoices_count' => Invoice::query()->where('kind', 'invoice')->where('customer_id', $customer->id)->count(),
            'payments_count' => Payment::query()->where('customer_id', $customer->id)->count(),
            'invoices' => Invoice::query()->withBalance()->with('customer')->where('kind', 'invoice')->where('customer_id', $customer->id)
                ->orderByDesc('id')->limit(100)->get()->map(static fn (Invoice $invoice): array => InvoicePresenter::row($invoice, $company)),
            'payments' => Payment::query()->withRemainder()->with('customer')->where('customer_id', $customer->id)
                ->orderByDesc('received_on')->orderByDesc('id')->limit(100)->get()->map(PaymentPresenter::row(...)),
        ]);
    }

    public function edit(Company $company, Customer $customer): Response
    {
        Gate::authorize('update', $customer);

        return Inertia::render('customers/form', [
            'customer' => $customer->only(['id', 'name', 'email', 'tax_id', 'address', 'locale', 'payment_terms_days', 'reminders_enabled']),
            'defaultTerms' => $company->payment_terms_days,
        ]);
    }

    public function update(CustomerRequest $request, Company $company, Customer $customer, Audit $audit): RedirectResponse
    {
        $customer->update($request->validated());
        $audit->record('customer.updated', $customer, $this->actor($request), [
            'fields' => array_values(array_diff(array_keys($customer->getChanges()), ['updated_at'])),
        ]);
        $this->notice('saved');

        return to_route('customers.show', [$company, $customer]);
    }

    public function archive(Request $request, Company $company, Customer $customer, Audit $audit): RedirectResponse
    {
        Gate::authorize('update', $customer);
        $archived = $request->validate(['archived' => ['required', 'boolean']])['archived'];
        $customer->update(['archived_at' => $archived ? now() : null]);
        $audit->record($archived ? 'customer.archived' : 'customer.restored', $customer, $this->actor($request));
        $this->notice($archived ? 'customer_archived' : 'customer_restored');

        return back();
    }
}
