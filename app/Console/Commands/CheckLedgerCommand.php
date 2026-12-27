<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\LedgerCheck;
use App\Support\Tenancy\Tenancy;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('ledger:check')]
#[Description('Recalculate every company\'s ledger from raw rows and report anything that does not add up')]
class CheckLedgerCommand extends Command
{
    public function handle(Tenancy $tenancy, LedgerCheck $check): int
    {
        $found = 0;

        foreach (Company::query()->lazyById() as $company) {
            foreach ($tenancy->run($company, fn (): array => $check->problems()) as $problem) {
                $this->error("{$company->slug}: {$problem}");
                // Nobody sees the output of the nightly run.
                Log::error("Ledger check: {$company->slug}: {$problem}");
                $found++;
            }
        }

        if ($found === 0) {
            $this->info('The ledger adds up.');
        }

        return $found === 0 ? self::SUCCESS : self::FAILURE;
    }
}
