<?php

/**
 * One of several processes that do the same thing at the same moment. Started by the tests in
 * this folder: boots the application, reports that it is ready, waits for the starting gun (an
 * advisory lock held by the test), does its job and prints the outcome as JSON.
 */

use App\Actions\Bank\SettleTransaction;
use App\Actions\Companies\ManageTeam;
use App\Actions\Invoices\IssueCreditNote;
use App\Actions\Invoices\IssueInvoice;
use App\Actions\Payments\ApplyCredit;
use App\Actions\Payments\ReturnPayment;
use App\Actions\Reminders\PlanReminders;
use App\Enums\Role;
use App\Exceptions\RuleViolation;
use App\Jobs\SendReminder;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
require_once __DIR__.'/../helpers.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** @var array<string, mixed> $task */
$task = json_decode((string) base64_decode($argv[1]), true, 512, JSON_THROW_ON_ERROR);
$company = Company::query()->findOrFail($task['company']);
$user = User::query()->findOrFail($task['user']);
app(Tenancy::class)->enter($company);

$jobs = [
    'issue' => fn () => array_map(
        fn (int $id) => app(IssueInvoice::class)->handle(Invoice::query()->findOrFail($id), $user, 1)->number,
        $task['invoices'],
    ),
    'pay' => fn () => pay($company, $user, Customer::query()->findOrFail($task['customer']), $task['amount'], Invoice::query()->findOrFail($task['invoice']), $task['key'])->id,
    'refund' => fn () => app(ReturnPayment::class)->refund($company, Payment::query()->findOrFail($task['payment']), $user, $task['key'], $task['amount'], $company->today()->toDateString(), null)->id,
    'credit' => fn () => app(IssueCreditNote::class)->handle(Invoice::query()->findOrFail($task['invoice']), $user, $task['key'], $task['quantities'], 'x')->id,
    'apply' => fn () => app(ApplyCredit::class)->handle(Invoice::query()->findOrFail($task['invoice']), $user, $task['key'])->id,
    'confirm' => fn () => app(SettleTransaction::class)->confirm($company, $user, $task['key'], BankTransaction::query()->findOrFail($task['transaction']), $task['customer'], null)->id,
    'step-down' => fn () => app(ManageTeam::class)->changeRole($company, $user, Membership::query()->findOrFail($task['membership']), Role::Viewer),
    'plan' => fn () => app(PlanReminders::class)->handle($company),
    'send' => fn () => app()->call([new SendReminder($task['reminder'], $company->id), 'handle']),
];

fwrite(STDOUT, "ready\n");
DB::select('select pg_advisory_lock_shared(?)', [$task['gate']]);

try {
    $outcome = ['result' => $jobs[$task['job']]()];
} catch (RuleViolation $violation) {
    $outcome = ['refused' => $violation->rule];
} catch (Throwable $exception) {
    $outcome = ['error' => $exception::class.': '.$exception->getMessage()];
}

fwrite(STDOUT, json_encode($outcome, JSON_THROW_ON_ERROR)."\n");
