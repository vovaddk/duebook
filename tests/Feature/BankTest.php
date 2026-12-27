<?php

use App\Actions\Bank\ImportStatement;
use App\Actions\Bank\SettleTransaction;
use App\Actions\Payments\ReturnPayment;
use App\Enums\BankTransactionStatus;
use App\Exceptions\RuleViolation;
use App\Models\BankImport;
use App\Models\BankTransaction;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\BankMatcher;
use App\Services\StatementParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
    [$this->company, $this->user] = company();
    $this->customer = customerOf($this->company, ['name' => 'ТОВ «Соняшник»', 'tax_id' => '12345678']);
});

function import(string $csv): BankImport
{
    return app(ImportStatement::class)->handle(test()->company, test()->user, 'statement.csv', $csv);
}

function suggestions(BankTransaction $transaction): array
{
    return app(BankMatcher::class)->suggest($transaction, Invoice::query()->outstanding()->withBalance()->with('customer')->get());
}

const STATEMENT = "Дата;Сума;Контрагент;ЄДРПОУ;Призначення платежу\n10.06.2026;1 200,00;ТОВ Соняшник;12345678;Оплата за рахунком INV-2026-0001\n10.06.2026;-50,00;Банк;;Комісія\n11.06.2026;300,00;Хтось;;Без призначення\n11.06.2026;300,00;Хтось;;Без призначення\n";

test('a statement is imported once, however often it is uploaded', function () {
    expect(import(STATEMENT)->only(['rows_added', 'rows_duplicate', 'rows_outgoing']))->toBe(['rows_added' => 3, 'rows_duplicate' => 0, 'rows_outgoing' => 1])
        ->and(import(STATEMENT)->only(['rows_added', 'rows_duplicate']))->toBe(['rows_added' => 0, 'rows_duplicate' => 3])
        // An overlapping statement adds only what is new.
        ->and(import(STATEMENT."12.06.2026;1,00;Новий;;\n")->rows_added)->toBe(1);
});

test('Windows-1251, commas and other date formats are understood', function () {
    $rows = app(StatementParser::class)->parse(mb_convert_encoding(STATEMENT, 'Windows-1251', 'UTF-8'))['rows'];
    expect($rows[0]['counterparty'])->toBe('ТОВ Соняшник')->and($rows[0]['amount_minor'])->toBe(120000);

    $rows = app(StatementParser::class)->parse("\u{FEFF}Date,Amount,Payer,Description\n2026-06-10 12:30:00,\"1,234.56\",ACME,\"Invoice, June\"\n")['rows'];
    expect($rows[0])->toMatchArray(['booked_on' => '2026-06-10', 'amount_minor' => 123456, 'description' => 'Invoice, June']);
});

test('a file with bad rows is refused as a whole and the rows are named', function () {
    try {
        import("Date;Amount\n2026-06-10;100\n31.02.2026;100\n2026-06-10;12x\n");
        $this->fail('Expected a refusal.');
    } catch (RuleViolation $violation) {
        expect($violation->rule)->toBe('statement_bad_rows')->and($violation->replace['rows'])->toBe('3, 4');
    }

    expect(BankTransaction::count())->toBe(0);
    expectRule('statement_missing_columns', fn () => import("Date;Total\n2026-06-10;100\n"));
    expectRule('statement_no_rows', fn () => import(''));
});

test('the match is explained', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(120000)]);
    import(STATEMENT);
    [$match] = suggestions(BankTransaction::query()->orderBy('id')->first());

    expect($match['invoice']->id)->toBe($invoice->id)->and($match['reasons'])->toBe(['number', 'amount', 'tax_id'])
        ->and(suggestions(BankTransaction::query()->orderByDesc('id')->first()))->toBe([]);
});

test('an invoice number is recognised in the ways people write it', function (string $text, bool $expected) {
    issuedInvoice($this->company, $this->user, $this->customer, [line(500)]);
    $transaction = new BankTransaction(['amount_minor' => 1, 'description' => $text]);

    expect(in_array('number', suggestions($transaction)[0]['reasons'] ?? [], true))->toBe($expected);
})->with([
    ['INV-2026-0001', true], ['оплата inv 2026 1', true], ['рах.INV2026/0001 від 1.06', true],
    ['INV-2026-00012', false], ['INV-2026-0011', false], ['XINV-2026-0001', false], ['INV-2025-0001', false],
]);

test('nothing is recorded until a person confirms, and then once', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(100000)]);
    import(STATEMENT);
    $transaction = BankTransaction::query()->orderBy('id')->first();
    expect(Payment::count())->toBe(0);

    $confirm = fn (string $key) => app(SettleTransaction::class)->confirm($this->company, $this->user, $key, $transaction, $this->customer->id, $invoice->id);
    $key = (string) Str::uuid();
    $payment = $confirm($key);
    expect($confirm($key)->id)->toBe($payment->id);
    expectRule('transaction_already_handled', fn () => $confirm((string) Str::uuid()));

    // 1200 came in for an invoice of 1000: the rest is the customer's credit.
    expect(balance($invoice))->toBe(0)->and(Payment::query()->withRemainder()->sole()->unallocatedMinor())->toBe(20000)
        ->and($payment->received_on->toDateString())->toBe('2026-06-10');
    expectLedgerToAddUp();
});

test('reversing a wrong match lets the row be matched again', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(120000)]);
    import(STATEMENT);
    $transaction = BankTransaction::query()->orderBy('id')->first();
    $settle = app(SettleTransaction::class);
    $payment = $settle->confirm($this->company, $this->user, (string) Str::uuid(), $transaction, $this->customer->id, $invoice->id);
    app(ReturnPayment::class)->reverse($this->company, $payment, $this->user, (string) Str::uuid(), 'Wrong invoice');

    expect($transaction->refresh()->status)->toBe(BankTransactionStatus::Pending)->and(balance($invoice))->toBe(120000);
    $settle->confirm($this->company, $this->user, (string) Str::uuid(), $transaction, $this->customer->id, null);
    expect(balance($invoice))->toBe(0);
    expectLedgerToAddUp();
});

test('an ignored row can be brought back', function () {
    import(STATEMENT);
    $transaction = BankTransaction::query()->orderBy('id')->first();
    app(SettleTransaction::class)->ignore($transaction, $this->user);
    expectRule('transaction_already_handled', fn () => app(SettleTransaction::class)->ignore($transaction, $this->user));
    app(SettleTransaction::class)->restore($transaction, $this->user);

    expect($transaction->refresh()->status)->toBe(BankTransactionStatus::Pending);
});

test('only text files are accepted', function () {
    $this->actingAs($this->user)->post(route('bank.import', $this->company), ['statement' => UploadedFile::fake()->create('virus.exe', 1)])
        ->assertSessionHasErrors('statement');
    $this->post(route('bank.import', $this->company), ['statement' => UploadedFile::fake()->createWithContent('june.csv', STATEMENT)])
        ->assertSessionHasNoErrors()->assertRedirect(route('bank.index', $this->company));
    $this->get(route('bank.index', $this->company))->assertOk();
});

test('separate debit and credit columns are understood', function () {
    $parsed = app(StatementParser::class)->parse("Дата;Дебет;Кредит;Контрагент\n10.06.2026;50,00;;Банк\n10.06.2026;0;100,00;Хтось\n10.06.2026;20;0;Банк\n");
    expect($parsed['outgoing'])->toBe(2)->and(array_column($parsed['rows'], 'amount_minor'))->toBe([10000]);

    // In an ordinary amount column an empty cell is a mistake in the file.
    expectRule('statement_bad_rows', fn () => import("Date;Amount\n2026-06-10;\n"));
});

test('the amount in the account currency wins over the amount of the operation', function () {
    $rows = app(StatementParser::class)->parse("Дата;Сума операції;Сума у валюті рахунку\n10.06.2026;100,00;4150,00\n")['rows'];
    expect($rows[0]['amount_minor'])->toBe(415000);
});

test('missing columns are named in the reader\'s language', function () {
    app()->setLocale('uk');
    $this->user->update(['locale' => 'uk']);
    $this->actingAs($this->user)->post(route('bank.import', $this->company), ['statement' => UploadedFile::fake()->createWithContent('a.csv', "Дата;Разом\n10.06.2026;1\n")])
        ->assertSessionHasErrors(['rule' => 'Не знайдено стовпців: сума.']);
});

test('a statement may have the largest number of rows and not one more', function () {
    $rows = "Date;Amount\n".str_repeat("2026-06-10;-1\n", StatementParser::MAX_ROWS);

    expect(app(StatementParser::class)->parse($rows)['outgoing'])->toBe(StatementParser::MAX_ROWS);
    expectRule('statement_too_long', fn () => app(StatementParser::class)->parse($rows."2026-06-10;-1\n"));
});
