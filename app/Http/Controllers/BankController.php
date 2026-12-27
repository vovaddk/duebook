<?php

namespace App\Http\Controllers;

use App\Actions\Bank\ImportStatement;
use App\Actions\Bank\SettleTransaction;
use App\Enums\BankTransactionStatus;
use App\Http\Presenters\InvoicePresenter;
use App\Models\BankImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\BankMatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BankController extends Controller
{
    public function index(Request $request, Company $company, BankMatcher $matcher): Response
    {
        Gate::authorize('viewAny', BankTransaction::class);
        $status = BankTransactionStatus::tryFrom($request->string('status')->toString()) ?? BankTransactionStatus::Pending;
        $invoices = Invoice::query()->outstanding()->withBalance()->with('customer')->orderBy('due_date')->orderBy('id')->get();

        return Inertia::render('bank/index', [
            'status' => $status->value,
            'transactions' => BankTransaction::query()->where('status', $status)->orderByDesc('booked_on')->orderBy('id')->paginate(20)->withQueryString()
                ->through(static fn (BankTransaction $transaction): array => [
                    ...$transaction->only(['id', 'amount_minor', 'counterparty', 'counterparty_tax_id', 'description', 'payment_id']),
                    'booked_on' => $transaction->booked_on->toDateString(),
                    'suggestions' => $status !== BankTransactionStatus::Pending ? [] : array_map(static fn (array $suggestion): array => [
                        'invoice' => InvoicePresenter::row($suggestion['invoice'], $company),
                        'reasons' => $suggestion['reasons'],
                        // Naming the invoice is strong evidence; an equal amount alone is not.
                        'strong' => $suggestion['score'] >= 60,
                    ], $matcher->suggest($transaction, $invoices)),
                ]),
            'invoices' => $invoices->map(static fn (Invoice $invoice): array => InvoicePresenter::row($invoice, $company)),
            'customers' => Customer::query()->orderBy('name')->get()->map(static fn (Customer $customer): array => $customer->only(['id', 'name'])),
            'imports' => BankImport::query()->orderByDesc('id')->limit(5)->get()->map(static fn (BankImport $import): array => [
                ...$import->only(['id', 'filename', 'rows_added', 'rows_duplicate', 'rows_outgoing']), 'created_at' => $import->created_at->toIso8601String(),
            ]),
        ]);
    }

    public function import(Request $request, Company $company, ImportStatement $import): RedirectResponse
    {
        Gate::authorize('create', BankTransaction::class);
        $request->validate(['statement' => ['required', 'file', 'extensions:csv,txt', 'max:2048']]);
        $file = $request->file('statement');
        $import->handle($company, $this->actor($request), $file->getClientOriginalName(), (string) $file->get());
        $this->notice('statement_imported');

        return to_route('bank.index', $company);
    }

    public function confirm(Request $request, Company $company, BankTransaction $transaction, SettleTransaction $settle): RedirectResponse
    {
        Gate::authorize('update', $transaction);
        $data = $request->validate([
            'key' => ['required', 'uuid'],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('company_id', $company->id)],
            'invoice_id' => ['nullable', 'integer', Rule::exists('invoices', 'id')->where('company_id', $company->id)],
        ]);
        $settle->confirm(
            $company, $this->actor($request), $data['key'], $transaction,
            (int) $data['customer_id'], isset($data['invoice_id']) ? (int) $data['invoice_id'] : null,
        );
        $this->notice('payment_recorded');

        return back();
    }

    public function ignore(Request $request, Company $company, BankTransaction $transaction, SettleTransaction $settle): RedirectResponse
    {
        Gate::authorize('update', $transaction);
        $settle->ignore($transaction, $this->actor($request));

        return back();
    }

    public function restore(Request $request, Company $company, BankTransaction $transaction, SettleTransaction $settle): RedirectResponse
    {
        Gate::authorize('update', $transaction);
        $settle->restore($transaction, $this->actor($request));

        return back();
    }
}
