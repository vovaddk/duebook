<?php

use App\Models\AuditEvent;
use App\Models\Invoice;
use App\Models\InvoiceLink;
use App\Models\Payment;
use App\Services\InvoicePdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Smalot\PdfParser\Parser;

beforeEach(function () {
    [$this->company, $this->user] = company();
    $this->customer = customerOf($this->company, ['name' => 'ТОВ «Їжак і Ґанок»', 'locale' => 'uk']);
    $this->actingAs($this->user);
});

function invoiceForm(array $overrides = []): array
{
    return [
        'key' => (string) Str::uuid(), 'customer_id' => test()->customer->id, 'payment_terms_days' => 14, 'discount_type' => 'percent',
        'discount_value' => '10', 'notes' => 'Дякуємо', 'lines' => [
            ['description' => 'Розробка сайту', 'quantity' => '1,5', 'unit' => 'год', 'unit_price' => '1 000,50', 'tax_rate' => '20'],
            ['description' => 'Hosting', 'quantity' => '1', 'unit' => '', 'unit_price' => '99.99', 'tax_rate' => '0'],
        ], ...$overrides,
    ];
}

test('the full path through the browser routes', function () {
    $this->post(route('invoices.store', $this->company), invoiceForm())->assertSessionHasNoErrors();
    $invoice = Invoice::sole();
    // 1.5 × 1000.50 = 1500.75, with 99.99 that is 1600.74. The 10% discount is 160.07, of which
    // 150.07 falls on the first line, so tax is 20% of 1350.68 = 270.14.
    expect([$invoice->subtotal_minor, $invoice->discount_minor, $invoice->tax_minor, $invoice->total_minor])->toBe([160074, 16007, 27014, 171081]);

    $this->post(route('invoices.issue', [$this->company, $invoice]), ['lock_version' => 1])->assertSessionHasNoErrors();
    $this->post(route('payments.store', $this->company), [
        'key' => (string) Str::uuid(), 'customer_id' => $this->customer->id, 'invoice_id' => $invoice->id, 'amount' => '1 000',
        'received_on' => $this->company->today()->toDateString(), 'method' => 'bank_transfer',
    ])->assertSessionHasNoErrors()->assertRedirect(route('invoices.show', [$this->company, $invoice]));

    $this->get(route('invoices.show', [$this->company, $invoice]))->assertInertia(fn (Assert $page) => $page
        ->component('invoices/show')->where('invoice.state', 'partial')->where('invoice.balance_minor', 71081)->etc());
    $this->get(route('dashboard', $this->company))->assertInertia(fn (Assert $page) => $page
        ->where('totals.debt_minor', 71081)->where('debtors.0.name', $this->customer->name)->etc());

    expect(AuditEvent::query()->orderBy('id')->pluck('action')->all())->toBe(['invoice.drafted', 'invoice.issued', 'payment.recorded']);
    expectLedgerToAddUp();
});

test('a form sent twice makes one payment', function () {
    $form = ['key' => (string) Str::uuid(), 'customer_id' => $this->customer->id, 'amount' => '5', 'received_on' => $this->company->today()->toDateString(), 'method' => 'cash'];
    $this->post(route('payments.store', $this->company), $form)->assertSessionHasNoErrors();
    $this->post(route('payments.store', $this->company), $form)->assertSessionHasNoErrors();

    expect(Payment::count())->toBe(1);
});

test('the preview gives the same totals as the saved invoice', function () {
    $form = invoiceForm();
    $this->post(route('invoices.store', $this->company), $form);

    $this->postJson(route('invoices.preview', $this->company), $form)->assertOk()->assertJson(Invoice::sole()->only(['subtotal_minor', 'discount_minor', 'tax_minor', 'total_minor']));
});

test('unclear numbers are refused, not guessed', function (string $field, string $value) {
    $form = invoiceForm();
    data_set($form, $field, $value);

    $this->post(route('invoices.store', $this->company), $form)->assertSessionHasErrors($field);
    expect(Invoice::count())->toBe(0);
})->with([
    ['lines.0.unit_price', '1.005'], ['lines.0.unit_price', '-5'], ['lines.0.unit_price', '1e5'], ['lines.0.quantity', '0'],
    ['lines.0.quantity', '1.0005'], ['discount_value', '100.01'], ['lines.0.tax_rate', '101'], ['lines.0.unit_price', '99999999999'],
]);

test('the PDF holds the Cyrillic text and the totals', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(123456, 1000, 2000, 'Послуги з «ґанком» та їжею')]);
    $response = $this->get(route('invoices.pdf', [$this->company, $invoice]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $text = preg_replace('/\s+/u', ' ', (new Parser)->parseContent($response->getContent())->getText());

    expect($text)->toContain('Рахунок INV-'.now()->year.'-0001')->toContain('ТОВ «Їжак і Ґанок»')->toContain('Послуги з «ґанком» та їжею')->toContain('1 481,47 UAH');
});

test('a draft PDF says that it is a draft', function () {
    $draft = draftInvoice($this->company, $this->user, $this->customer, [line(100)]);

    expect((new Parser)->parseContent(app(InvoicePdf::class)->render($draft))->getText())->toContain('ЧЕРНЕТКА');
});

test('markup in a description is printed, not run', function () {
    $draft = draftInvoice($this->company, $this->user, $this->customer, [line(100, description: '<img src="http://127.0.0.1:1/x"><b>bold</b>')]);

    expect((new Parser)->parseContent(app(InvoicePdf::class)->render($draft))->getText())->toContain('<b>bold</b>');
});

test('a public link opens one invoice until it expires or is withdrawn', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(100)]);
    $this->post(route('invoice-links.store', [$this->company, $invoice]), ['days' => 7])->assertSessionHasNoErrors()->assertInertiaFlash('url');
    $url = session('inertia.flash_data.url');
    auth()->logout();

    $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'same-origin')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page->component('public/invoice')->where('document.number', $invoice->number)
            ->where('company', null)->where('user', null)->where('companies', [])->where('locale', 'uk')->etc());
    $this->get("{$url}/pdf")->assertOk();
    $this->get(Str::replaceLast(substr($url, -1), 'x', $url).'y')->assertGone();

    $this->travel(8)->days();
    $this->get($url)->assertGone();
    $this->travelBack();

    $link = InvoiceLink::query()->withoutGlobalScopes()->sole();
    $this->actingAs($this->user)->delete(route('invoice-links.destroy', [$this->company, $invoice, $link]))->assertSessionHasNoErrors();
    $this->get($url)->assertGone();
});

test('a broken activity log does not stop a payment', function () {
    AuditEvent::creating(fn () => throw new RuntimeException('The log is down.'));
    Exceptions::fake();

    pay($this->company, $this->user, $this->customer, 500);

    expect(Payment::count())->toBe(1);
    Exceptions::assertReported(fn (RuntimeException $exception) => $exception->getMessage() === 'The log is down.');
});

test('a broken mail queue does not stop an invitation', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Mail is down.'));
    Exceptions::fake();

    $this->post(route('team.invite', $this->company), ['email' => 'new@example.com', 'role' => 'viewer'])->assertSessionHasNoErrors();
    expect($this->company->invitations()->count())->toBe(1);
    Exceptions::assertReported(RuntimeException::class);
});

test('rolled back work leaves nothing in the activity log', function () {
    try {
        DB::transaction(function () {
            pay($this->company, $this->user, $this->customer, 500);
            throw new RuntimeException('Later failure.');
        });
    } catch (RuntimeException) {
    }

    expect(AuditEvent::count())->toBe(0)->and(Payment::count())->toBe(0);
});

test('validation messages follow the user\'s language', function () {
    $this->user->update(['locale' => 'uk']);
    $this->post(route('customers.store', $this->company), [])->assertSessionHasErrors(['name' => 'Заповніть це поле.']);
});

test('a draft shows the details it would be issued with', function () {
    [$company, $user] = company(attributes: ['legal_name' => 'Seller Ltd']);
    $draft = draftInvoice($company, $user, customerOf($company, ['name' => 'Buyer Ltd']), [line(1000)]);

    $this->actingAs($user)->get(route('invoices.show', [$company, $draft]))->assertInertia(fn ($page) => $page
        ->where('invoice.document.seller.name', 'Seller Ltd')
        ->where('invoice.document.buyer.name', 'Buyer Ltd'));
});
