<?php

namespace App\Http\Controllers;

use App\Enums\BankTransactionStatus;
use App\Enums\InvoiceStatus;
use App\Enums\ReminderStatus;
use App\Http\Presenters\InvoicePresenter;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\DebtReport;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Company $company, DebtReport $report): Response
    {
        Gate::authorize('view', $company);

        $debtors = $report->debtors($company);
        $names = Customer::query()->whereIn('id', array_column($debtors, 'customer_id'))->pluck('name', 'id');
        $buckets = ['current' => 0, 'd1_30' => 0, 'd31_60' => 0, 'd61_90' => 0, 'd90_plus' => 0];

        foreach ($debtors as $debtor) {
            foreach ($debtor['buckets'] as $name => $amount) {
                $buckets[$name] += $amount;
            }
        }

        $dueSoon = Invoice::query()->outstanding()
            ->whereBetween('due_date', [$company->today()->toDateString(), $company->today()->addDays(7)->toDateString()]);

        return Inertia::render('dashboard', [
            // Customers with only a credit owe nothing. Their money still counts in the totals.
            'debtors' => array_values(array_map(
                static fn (array $debtor): array => [...$debtor, 'name' => $names[$debtor['customer_id']]],
                array_filter($debtors, static fn (array $debtor): bool => $debtor['debt_minor'] > 0),
            )),
            'totals' => [
                'debt_minor' => array_sum(array_column($debtors, 'debt_minor')),
                'overdue_minor' => array_sum(array_column($debtors, 'overdue_minor')),
                'credit_minor' => array_sum(array_column($debtors, 'credit_minor')),
                'buckets' => $buckets,
            ],
            'due_soon_count' => (clone $dueSoon)->count(),
            'due_soon' => $dueSoon->withBalance()->with('customer')
                ->orderBy('due_date')->orderBy('id')->limit(5)->get()
                ->map(static fn (Invoice $invoice): array => InvoicePresenter::row($invoice, $company)),
            'todo' => [
                'drafts' => Invoice::query()->where('status', InvoiceStatus::Draft)->count(),
                'bank' => $company->bankTransactions()->where('status', BankTransactionStatus::Pending)->count(),
                'reminders' => $company->reminders()->whereIn('status', [ReminderStatus::Failed, ReminderStatus::Uncertain])->count(),
            ],
        ]);
    }
}
