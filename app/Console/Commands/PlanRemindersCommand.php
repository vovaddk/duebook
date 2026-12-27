<?php

namespace App\Console\Commands;

use App\Actions\Reminders\PlanReminders;
use App\Models\Company;
use App\Support\Tenancy\Tenancy;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('reminders:plan')]
#[Description('Queue the payment reminders that are due')]
class PlanRemindersCommand extends Command
{
    public function handle(Tenancy $tenancy, PlanReminders $plan): int
    {
        $failed = false;

        foreach (Company::query()->lazyById() as $company) {
            // A problem in one company must not leave the others without reminders.
            try {
                $count = $tenancy->run($company, fn (): int => $plan->handle($company));
                $this->line("{$company->slug}: {$count}");
            } catch (Throwable $exception) {
                report($exception);
                $this->error("{$company->slug}: {$exception->getMessage()}");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
