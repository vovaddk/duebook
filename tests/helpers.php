<?php

use App\Actions\Invoices\IssueInvoice;
use App\Actions\Invoices\SaveInvoiceDraft;
use App\Actions\Payments\RecordPayment;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Exceptions\RuleViolation;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\LedgerCheck;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Str;

function tenancy(): Tenancy
{
    return app(Tenancy::class);
}

/**
 * A company with a member, set as the current one.
 *
 * @param  array<string, mixed>  $attributes
 * @return array{Company, User}
 */
function company(Role $role = Role::Owner, array $attributes = []): array
{
    $user = User::factory()->create();
    $company = Company::factory()->withMember($user, $role)->create($attributes);
    tenancy()->enter($company);

    return [$company, $user];
}

/** @param array<string, mixed> $attributes */
function customerOf(Company $company, array $attributes = []): Customer
{
    return Customer::factory()->create(['company_id' => $company->id, ...$attributes]);
}

function line(int $price, int $quantity = 1000, int $tax = 0, string $description = 'Work'): array
{
    return ['description' => $description, 'quantity_milli' => $quantity, 'unit' => null, 'unit_price_minor' => $price, 'tax_rate_bp' => $tax];
}

/**
 * @param  list<array<string, mixed>>  $lines
 * @param  array<string, mixed>  $overrides
 */
function draftInvoice(Company $company, User $user, Customer $customer, array $lines, array $overrides = []): Invoice
{
    return app(SaveInvoiceDraft::class)->create($company, $user, (string) Str::uuid(), [
        'customer_id' => $customer->id, 'payment_terms_days' => 14, 'discount_type' => DiscountType::Percent,
        'discount_value' => 0, 'notes' => null, 'lines' => $lines, ...$overrides,
    ])->refresh();
}

/**
 * @param  list<array<string, mixed>>  $lines
 * @param  array<string, mixed>  $overrides
 */
function issuedInvoice(Company $company, User $user, Customer $customer, array $lines, array $overrides = []): Invoice
{
    $draft = draftInvoice($company, $user, $customer, $lines, $overrides);

    return app(IssueInvoice::class)->handle($draft, $user, $draft->lock_version);
}

/** @return array<string, mixed> */
function paymentData(Customer $customer, int $amount, ?Invoice $invoice = null): array
{
    return [
        'customer_id' => $customer->id, 'invoice_id' => $invoice?->id, 'amount_minor' => $amount,
        'received_on' => now()->toDateString(), 'method' => PaymentMethod::BankTransfer, 'reference' => null, 'note' => null,
    ];
}

function pay(Company $company, User $user, Customer $customer, int $amount, ?Invoice $invoice = null, ?string $key = null): Payment
{
    return app(RecordPayment::class)->handle($company, $user, $key ?? (string) Str::uuid(), paymentData($customer, $amount, $invoice));
}

function balance(Invoice $invoice): int
{
    return Invoice::query()->withBalance()->findOrFail($invoice->id)->balanceMinor();
}

function expectLedgerToAddUp(): void
{
    expect(app(LedgerCheck::class)->problems())->toBe([]);
}

function expectRule(string $rule, Closure $callback): void
{
    try {
        $callback();
    } catch (RuleViolation $violation) {
        expect($violation->rule)->toBe($rule);

        return;
    }

    test()->fail("Expected the rule [{$rule}] to refuse this.");
}
