<?php

use App\Enums\InvoiceKind;
use App\Models\Company;
use App\Models\Invoice;
use Database\Seeders\DatabaseSeeder;

test('the demo data is built by the application itself and its ledger adds up', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Company::query()->orderBy('id')->pluck('slug')->all())->toBe(['kestrel-print', 'maisternia-dub']);
    $this->artisan('ledger:check')->assertSuccessful();

    tenancy()->run(Company::firstOrFail(), function () {
        // Two posters at 18.90 with 20% tax.
        expect(Invoice::query()->where('kind', InvoiceKind::CreditNote)->sole()->total_minor)->toBe(4536);
    });
});

test('the demo data refuses to run in production', function () {
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => app(DatabaseSeeder::class)->run())->toThrow(RuntimeException::class);
    expect(Company::count())->toBe(0);
});
