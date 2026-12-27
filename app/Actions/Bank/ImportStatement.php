<?php

namespace App\Actions\Bank;

use App\Enums\BankTransactionStatus;
use App\Models\BankImport;
use App\Models\Company;
use App\Models\User;
use App\Services\StatementParser;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

final readonly class ImportStatement
{
    public function __construct(private StatementParser $parser, private Audit $audit) {}

    public function handle(Company $company, User $actor, string $filename, string $contents): BankImport
    {
        $statement = $this->parser->parse($contents);

        return DB::transaction(function () use ($company, $actor, $filename, $statement): BankImport {
            // One import at a time per company, so the counts below are exact.
            Company::query()->lockForUpdate()->findOrFail($company->id);

            $known = [];

            foreach (array_chunk(array_column($statement['rows'], 'fingerprint'), 500) as $chunk) {
                $known += array_flip($company->bankTransactions()->whereIn('fingerprint', $chunk)->pluck('fingerprint')->all());
            }

            $new = array_values(array_filter($statement['rows'], static fn (array $row): bool => ! isset($known[$row['fingerprint']])));
            $import = BankImport::create([
                'filename' => mb_substr($filename, 0, 255), 'rows_added' => count($new),
                'rows_duplicate' => count($statement['rows']) - count($new), 'rows_outgoing' => $statement['outgoing'],
                'created_by' => $actor->id,
            ]);
            $now = now();

            foreach (array_chunk($new, 200) as $chunk) {
                DB::table('bank_transactions')->insert(array_map(static fn (array $row): array => [
                    ...$row, 'company_id' => $company->id, 'bank_import_id' => $import->id,
                    'status' => BankTransactionStatus::Pending->value, 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
            }

            $this->audit->record('bank.imported', $import, $actor, ['added' => count($new)], $import->filename);

            return $import;
        }, attempts: 3);
    }
}
