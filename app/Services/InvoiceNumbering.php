<?php

namespace App\Services;

use App\Enums\InvoiceKind;
use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Hands out document numbers without gaps or repeats.
 *
 * The counter row is locked and advanced in the transaction that issues the document. Two people
 * issuing at once are served one after the other, and a rollback returns the number.
 */
final class InvoiceNumbering
{
    /** @return array{number: string, number_year: int, number_seq: int, issue_date: CarbonImmutable} */
    public function next(Company $company, InvoiceKind $kind): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('A number must be taken in the transaction that issues the document.');
        }

        do {
            $year = $company->today()->year;
            $row = ['company_id' => $company->id, 'kind' => $kind->value, 'year' => $year];

            DB::table('number_sequences')->insertOrIgnore($row);
            $last = (int) DB::table('number_sequences')->where($row)->lockForUpdate()->value('last_value');

            // The date is read again once the lock is held. Otherwise a request that waited past
            // midnight would get a later number with an earlier date.
            $date = $company->today();
        } while ($date->year !== $year);

        $sequence = $last + 1;
        DB::table('number_sequences')->where($row)->update(['last_value' => $sequence]);

        $prefix = $kind === InvoiceKind::Invoice ? $company->invoice_prefix : $company->credit_note_prefix;

        return [
            'number' => sprintf('%s-%d-%04d', $prefix, $year, $sequence),
            'number_year' => $year,
            'number_seq' => $sequence,
            'issue_date' => $date,
        ];
    }
}
