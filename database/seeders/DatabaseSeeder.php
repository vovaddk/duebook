<?php

namespace Database\Seeders;

use App\Actions\Bank\ImportStatement;
use App\Actions\Companies\CreateCompany;
use App\Actions\Invoices\IssueCreditNote;
use App\Actions\Invoices\IssueInvoice;
use App\Actions\Invoices\SaveInvoiceDraft;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\ReturnPayment;
use App\Actions\Reminders\PlanReminders;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\ReminderStatus;
use App\Enums\Role;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money\Decimal;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Demo data. Every company, person, address and number here is made up.
 *
 * Nothing is written past the application: the seeder moves the clock back and does what a
 * person would do, so numbers, balances and the activity log come out the way they do in use.
 */
class DatabaseSeeder extends Seeder
{
    public const string PASSWORD = 'password';

    private User $actor;

    public function __construct(private readonly Tenancy $tenancy) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo accounts have a known password and must not exist in production.');
        }

        // Reminders are sent right here and go nowhere.
        config(['queue.default' => 'sync', 'mail.default' => 'array']);

        $owner = $this->user('Marta Example', 'owner@duebook.test', 'en');
        $accountant = $this->user('Pavlo Zrazok', 'accountant@duebook.test', 'uk');
        $viewer = $this->user('Robin Sample', 'viewer@duebook.test', 'en');

        try {
            $this->printShop($owner, $accountant, $viewer);
            $this->workshop($accountant, $owner);
        } finally {
            Carbon::setTestNow();
        }
    }

    private function printShop(User $owner, User $accountant, User $viewer): void
    {
        $company = $this->company($owner, 150, [
            'name' => 'Kestrel Print', 'legal_name' => 'Kestrel Print (demo company)', 'currency' => 'EUR', 'timezone' => 'Europe/Kyiv',
        ], [
            'tax_id' => '00000001', 'address' => "1 Example Street\nLviv 00000", 'email' => 'billing@kestrel.example',
            'iban' => 'UA000000000000000000000000001', 'default_tax_rate_bp' => 2000,
        ]);
        Membership::create(['company_id' => $company->id, 'user_id' => $accountant->id, 'role' => Role::Accountant]);
        Membership::create(['company_id' => $company->id, 'user_id' => $viewer->id, 'role' => Role::Viewer]);

        $cafe = $this->customer('Blue Door Café', 'accounts@bluedoor.example', '00000011', "12 Harbour Lane\nOdesa 00000");
        $books = $this->customer('Harbour Books', 'office@harbourbooks.example', '00000012', "3 Quay Road\nOdesa 00000");
        $bakery = $this->customer('Пекарня «Сонях»', 'buh@soniakh.example', '00000013', "вул. Прикладна, 7\nКиїв 00000", 'uk');
        $garden = $this->customer('Moss & Fern', 'hello@mossfern.example', '00000014', "88 Garden Row\nLviv 00000");
        $architects = $this->customer('Oakline Architects', 'finance@oakline.example', '00000015', "5 Tower Square\nKyiv 00000", terms: 30);
        $yoga = $this->customer('Tidewater Yoga', null, null, null);

        $this->at(130);
        $old = $this->invoice($garden, [['Garden catalogue, 48 pages', 300, 485], ['Delivery', 1, 4500]], 14);
        $this->at(112);
        $paid = $this->invoice($cafe, [['Menu cards, A5, laminated', 60, 320], ['Table numbers', 24, 150]], 14);
        $this->at(103);
        $this->payment($cafe, $paid->total_minor, $paid, $paid->number);
        $this->at(84);
        $catalogue = $this->invoice($architects, [['Project portfolio, hardcover', 25, 6400], ['Colour proof', 2, 3500]], 30, discount: 500);
        $this->at(70);
        $sacks = $this->invoice($bakery, [['Пакети з логотипом', 2000, 38], ['Наліпки, рулон', 4, 2750]], 14);
        $this->at(66);
        $this->payment($bakery, 40000, $sacks, 'Часткова оплата');
        $this->at(52);
        $this->payment($architects, 100000, $catalogue, $catalogue->number);
        $this->at(45);
        $bookmarks = $this->invoice($books, [['Bookmarks, 6 designs', 3000, 12], ['Window poster, A1', 8, 1890]], 14);
        $this->at(41);
        app(IssueCreditNote::class)->handle($bookmarks, $this->actor, (string) Str::uuid(), [
            (int) $bookmarks->lines()->reorder('position', 'desc')->value('id') => 2000,
        ], 'Two posters arrived damaged');
        $this->at(33);
        $flyers = $this->invoice($cafe, [['Autumn flyers, A6', 1500, 9]], 14);
        $this->at(29);
        $twice = $this->payment($cafe, $flyers->total_minor, $flyers, $flyers->number);
        $this->at(28);
        app(ReturnPayment::class)->reverse($company, $twice, $this->actor, (string) Str::uuid(), 'Entered for the wrong customer');
        $this->at(20);
        $this->invoice($yoga, [['Class schedule, A3', 40, 260]], 14);
        $this->at(16);
        $cards = $this->invoice($books, [['Gift cards, numbered', 500, 64], ['Card envelopes', 500, 11]], 14);
        $this->at(12);
        $labels = $this->invoice($bakery, [['Етикетки для хліба', 6000, 7], ['Дизайн, години', 3, 4200]], 14);
        $this->at(9);
        $brochure = $this->invoice($architects, [['Brochure, 16 pages', 200, 395]], 30);
        $this->at(6);
        $this->payment($yoga, 20000, null, 'Deposit for the spring season');
        $this->at(2);
        $this->invoice($garden, [['Seed packets, 12 designs', 2400, 14], ['Cutting tool', 1, 18000]], 14);

        $this->at(1);
        app(PlanReminders::class)->handle($company);
        // As if the connection to the mail server broke halfway through.
        $company->reminders()->where('invoice_id', $flyers->id)->update(['status' => ReminderStatus::Uncertain, 'sent_at' => null]);

        $this->at(0);
        $this->draft($cafe, [['Winter menu, folded', 80, 290]], 14);
        app(ImportStatement::class)->handle($company, $this->actor, 'statement.csv', $this->statement([
            [1, $cards->total_minor, 'HARBOUR BOOKS LLC', '00000012', "Payment for {$cards->number}"],
            [1, 25000, 'Oakline Architects', '00000015', 'Project portfolio, part 2'],
            [2, 7300, 'Unknown payer', '', 'Transfer'],
        ]));

        // A second file to try the import with. It overlaps the first one on purpose.
        File::put(storage_path('app/demo-statement.csv'), $this->statement([
            [1, $cards->total_minor, 'HARBOUR BOOKS LLC', '00000012', "Payment for {$cards->number}"],
            [0, $labels->total_minor, 'ТОВ СОНЯХ', '00000013', "Оплата за {$labels->number}"],
            [0, $old->total_minor, 'Moss and Fern', '', 'Garden catalogue'],
            [0, $brochure->total_minor + 1000, 'Oakline Architects', '00000015', 'Brochure'],
            [0, -12500, 'Paper supplier', '', 'Outgoing payment'],
        ]));
    }

    /** The second company: another currency, another team, Ukrainian documents. */
    private function workshop(User $owner, User $viewer): void
    {
        $company = $this->company($owner, 60, [
            'name' => 'Майстерня «Дуб»', 'legal_name' => 'ТОВ «Майстерня Дуб» (вигадана компанія)', 'currency' => 'UAH', 'timezone' => 'Europe/Kyiv',
        ], [
            'tax_id' => '00000002', 'address' => "вул. Зразкова, 21\nЧернівці 00000", 'email' => 'rahunky@dub.example',
            'iban' => 'UA000000000000000000000000002', 'default_tax_rate_bp' => 2000,
        ]);
        Membership::create(['company_id' => $company->id, 'user_id' => $viewer->id, 'role' => Role::Viewer]);

        $school = $this->customer('Школа танцю «Крок»', 'krok@example.com', '00000021', "вул. Умовна, 2\nЧернівці 00000", 'uk');
        $hotel = $this->customer('Готель «Верховина»', 'office@example.com', '00000022', "вул. Уявна, 14\nЯремче 00000", 'uk');

        $this->at(40);
        $this->invoice($hotel, [['Стіл дубовий', 6, 1240000], ['Доставка', 1, 180000]], 14);
        $this->at(18);
        $mirrors = $this->invoice($school, [['Рама для дзеркала', 4, 385000]], 14);
        $this->at(10);
        $this->payment($school, 1000000, $mirrors, 'Перша частина');
    }

    private function user(string $name, string $email, string $locale): User
    {
        return User::factory()->create(['name' => $name, 'email' => $email, 'locale' => $locale, 'password' => Hash::make(self::PASSWORD)]);
    }

    /**
     * @param  array{name: string, legal_name: string, currency: string, timezone: string}  $data
     * @param  array<string, mixed>  $details
     */
    private function company(User $owner, int $daysAgo, array $data, array $details): Company
    {
        $this->at($daysAgo);
        $this->actor = $owner;
        $company = app(CreateCompany::class)->handle($owner, $data);
        // A fixed address, so links in the README and in the browser tests stay valid.
        $company->update([...$details, 'slug' => Str::slug($data['name'])]);
        $this->tenancy->enter($company);

        return $company;
    }

    private function customer(string $name, ?string $email, ?string $taxId, ?string $address, string $locale = 'en', ?int $terms = null): Customer
    {
        return Customer::create([
            'name' => $name, 'email' => $email, 'tax_id' => $taxId, 'address' => $address, 'locale' => $locale,
            'payment_terms_days' => $terms, 'reminders_enabled' => true,
        ]);
    }

    /** Ten in the morning, so many days ago. */
    private function at(int $daysAgo): void
    {
        Carbon::setTestNow();
        Carbon::setTestNow(CarbonImmutable::parse('today 10:00', 'Europe/Kyiv')->subDays($daysAgo)->utc());
    }

    /** @param list<array{string, int, int}> $lines Description, whole units, price in minor units. */
    private function draft(Customer $customer, array $lines, int $terms, int $discount = 0): Invoice
    {
        return app(SaveInvoiceDraft::class)->create($this->tenancy->company(), $this->actor, (string) Str::uuid(), [
            'customer_id' => $customer->id, 'payment_terms_days' => $terms, 'discount_type' => DiscountType::Percent, 'discount_value' => $discount,
            'notes' => null,
            'lines' => array_map(static fn (array $line): array => [
                'description' => $line[0], 'quantity_milli' => $line[1] * 1000, 'unit' => null, 'unit_price_minor' => $line[2], 'tax_rate_bp' => 2000,
            ], $lines),
        ])->refresh();
    }

    /** @param list<array{string, int, int}> $lines */
    private function invoice(Customer $customer, array $lines, int $terms, int $discount = 0): Invoice
    {
        $draft = $this->draft($customer, $lines, $terms, $discount);

        return app(IssueInvoice::class)->handle($draft, $this->actor, $draft->lock_version);
    }

    private function payment(Customer $customer, int $amount, ?Invoice $invoice, ?string $reference): Payment
    {
        return app(RecordPayment::class)->handle($this->tenancy->company(), $this->actor, (string) Str::uuid(), [
            'customer_id' => $customer->id, 'invoice_id' => $invoice?->id, 'amount_minor' => $amount,
            'received_on' => $this->tenancy->company()->today()->toDateString(), 'method' => PaymentMethod::BankTransfer,
            'reference' => $reference, 'note' => null,
        ]);
    }

    /** @param list<array{int, int, string, string, string}> $rows Days ago, amount, payer, tax number, details. */
    private function statement(array $rows): string
    {
        $lines = ['Date;Amount;Payer;Tax ID;Details'];

        foreach ($rows as [$daysAgo, $amount, $payer, $taxId, $details]) {
            $lines[] = implode(';', [now()->subDays($daysAgo)->toDateString(), Decimal::toString($amount, 2), $payer, $taxId, $details]);
        }

        return implode("\n", $lines)."\n";
    }
}
