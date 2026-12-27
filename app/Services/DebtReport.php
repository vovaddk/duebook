<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who owes how much and for how long. Always summed from invoices and the ledger.
 *
 * @phpstan-type Buckets array{current: int, d1_30: int, d31_60: int, d61_90: int, d90_plus: int}
 * @phpstan-type Debtor array{customer_id: int, debt_minor: int, overdue_minor: int, credit_minor: int, invoices: int, oldest_due: string|null, buckets: Buckets}
 */
final class DebtReport
{
    /** @return list<Debtor> Customers with a debt or a credit, the largest overdue debt first. */
    public function debtors(Company $company, ?int $customerId = null): array
    {
        $credits = $this->credits($customerId);
        $debtors = [];

        foreach ($this->debts($company, $customerId)->get() as $row) {
            $id = (int) $row->customer_id;
            $buckets = [
                'current' => (int) $row->current_minor, 'd1_30' => (int) $row->d1_30, 'd31_60' => (int) $row->d31_60,
                'd61_90' => (int) $row->d61_90, 'd90_plus' => (int) $row->d90_plus,
            ];
            $debtors[$id] = [
                'customer_id' => $id,
                'debt_minor' => array_sum($buckets),
                'overdue_minor' => array_sum($buckets) - $buckets['current'],
                'credit_minor' => $credits[$id] ?? 0,
                'invoices' => (int) $row->invoices,
                'oldest_due' => substr((string) $row->oldest_due, 0, 10),
                'buckets' => $buckets,
            ];
        }

        foreach (array_diff_key($credits, $debtors) as $id => $credit) {
            $debtors[$id] = [
                'customer_id' => $id, 'debt_minor' => 0, 'overdue_minor' => 0, 'credit_minor' => $credit, 'invoices' => 0,
                'oldest_due' => null, 'buckets' => ['current' => 0, 'd1_30' => 0, 'd31_60' => 0, 'd61_90' => 0, 'd90_plus' => 0],
            ];
        }

        usort($debtors, static fn (array $a, array $b): int => [$b['overdue_minor'], $b['debt_minor'], $a['customer_id']] <=> [$a['overdue_minor'], $a['debt_minor'], $b['customer_id']]);

        return $debtors;
    }

    /** @return array{debt_minor: int, credit_minor: int} */
    public function forCustomer(Company $company, int $customerId): array
    {
        $debtor = $this->debtors($company, $customerId)[0] ?? null;

        return ['debt_minor' => $debtor['debt_minor'] ?? 0, 'credit_minor' => $debtor['credit_minor'] ?? 0];
    }

    private function debts(Company $company, ?int $customerId): Builder
    {
        $today = $company->today();
        $balances = Invoice::query()->outstanding()
            ->when($customerId !== null, static fn ($query) => $query->where('customer_id', $customerId))
            ->select(['customer_id', 'due_date'])->selectRaw(Invoice::BALANCE_SQL.' as balance');

        $query = DB::query()->fromSub($balances, 'open')->groupBy('customer_id')
            ->selectRaw('customer_id, count(*) as invoices, min(due_date) as oldest_due')
            ->selectRaw('sum(case when due_date >= ? then balance else 0 end) as current_minor', [$today->toDateString()]);

        foreach (['d1_30' => [1, 30], 'd31_60' => [31, 60], 'd61_90' => [61, 90]] as $name => [$from, $to]) {
            $query->selectRaw("sum(case when due_date between ? and ? then balance else 0 end) as {$name}", [
                $today->subDays($to)->toDateString(), $today->subDays($from)->toDateString(),
            ]);
        }

        return $query->selectRaw('sum(case when due_date < ? then balance else 0 end) as d90_plus', [$today->subDays(90)->toDateString()]);
    }

    /** @return array<int, int> Unused money by customer id. */
    private function credits(?int $customerId): array
    {
        $credits = [];
        $rows = Payment::query()->withCredit()
            ->when($customerId !== null, static fn ($query) => $query->where('customer_id', $customerId))
            ->groupBy('customer_id')->selectRaw('customer_id, sum('.Payment::UNALLOCATED_SQL.') as credit')->toBase()->get();

        foreach ($rows as $row) {
            $credits[(int) $row->customer_id] = (int) $row->credit;
        }

        return $credits;
    }
}
