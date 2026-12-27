<?php

use App\Actions\Companies\ManageTeam;
use App\Enums\Role;
use App\Mail\InvitationMail;
use App\Models\BankImport;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InvoiceLink;
use App\Models\Membership;
use App\Models\Reminder;
use App\Models\User;
use App\Support\Tenancy\MissingTenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/** Everything one company can own, so that every route has something to point at. */
function everythingIn(Company $company, User $user): array
{
    tenancy()->enter($company);
    $customer = customerOf($company);
    $invoice = issuedInvoice($company, $user, $customer, [line(1000)]);
    $import = BankImport::create(['filename' => 'a.csv', 'rows_added' => 1, 'rows_duplicate' => 0, 'rows_outgoing' => 0, 'created_by' => $user->id]);

    return [
        'company' => $company->slug,
        'customer' => $customer->id,
        'invoice' => $invoice->id,
        'payment' => pay($company, $user, $customer, 100, $invoice)->id,
        'link' => InvoiceLink::create(['invoice_id' => $invoice->id, 'token_hash' => hash('sha256', Str::random()), 'expires_at' => now()->addDay()])->id,
        'transaction' => BankTransaction::create(['bank_import_id' => $import->id, 'booked_on' => '2026-01-01', 'amount_minor' => 1, 'fingerprint' => Str::random(64), 'status' => 'pending'])->id,
        'reminder' => Reminder::create(['invoice_id' => $invoice->id, 'offset_days' => 1, 'status' => 'failed'])->id,
        'membership' => $company->memberships()->value('id'),
        'invitation' => $company->invitations()->create(['email' => 'x@example.com', 'role' => Role::Viewer, 'token_hash' => Str::random(64), 'invited_by' => $user->id, 'expires_at' => now()->addDay()])->id,
    ];
}

function companyRoutes(): array
{
    return array_values(array_filter(iterator_to_array(Route::getRoutes()), fn ($route) => str_starts_with($route->uri(), 'c/{company}')));
}

test('every company route is closed to people outside the company', function () {
    [$company, $owner] = company();
    $mine = everythingIn($company, $owner);
    $stranger = User::factory()->create();
    company(); // The stranger's neighbour, so ids are not all 1.
    $checked = 0;

    foreach (companyRoutes() as $route) {
        $url = route($route->getName(), array_intersect_key($mine, array_flip($route->parameterNames())));

        foreach (array_diff($route->methods(), ['HEAD', 'PATCH']) as $method) {
            $this->actingAs($stranger)->call($method, $url)->assertNotFound();
            $checked++;
        }
    }

    expect($checked)->toBeGreaterThan(40);
});

test('a member cannot reach another company\'s records through their own address', function () {
    [$other, $otherOwner] = company();
    $theirs = everythingIn($other, $otherOwner);
    [$company, $owner] = company();
    $mine = everythingIn($company, $owner);
    $checked = 0;

    foreach (companyRoutes() as $route) {
        foreach (array_diff($route->parameterNames(), ['company']) as $foreign) {
            // My own company and records, except for one that belongs to the other company.
            $parameters = [...array_intersect_key($mine, array_flip($route->parameterNames())), $foreign => $theirs[$foreign]];

            foreach (array_diff($route->methods(), ['HEAD', 'PATCH']) as $method) {
                $this->actingAs($owner)->call($method, route($route->getName(), $parameters))->assertNotFound();
                $checked++;
            }
        }
    }

    expect($checked)->toBeGreaterThan(20);
});

test('ids from another company are refused in form fields', function () {
    [$other, $otherOwner] = company();
    $theirs = everythingIn($other, $otherOwner);
    [$company, $owner] = company();
    $mine = everythingIn($company, $owner);
    $this->actingAs($owner);
    $key = (string) Str::uuid();

    $this->post(route('payments.store', $company), ['key' => $key, 'customer_id' => $theirs['customer'], 'amount' => '1', 'received_on' => '2026-01-01', 'method' => 'cash'])
        ->assertSessionHasErrors('customer_id');
    $this->post(route('payments.store', $company), ['key' => $key, 'customer_id' => $mine['customer'], 'invoice_id' => $theirs['invoice'], 'amount' => '1', 'received_on' => '2026-01-01', 'method' => 'cash'])
        ->assertSessionHasErrors('invoice_id');
    $this->post(route('bank.confirm', [$company, $mine['transaction']]), ['key' => $key, 'customer_id' => $theirs['customer']])
        ->assertSessionHasErrors('customer_id');
    $this->post(route('invoices.store', $company), [
        'key' => $key, 'customer_id' => $theirs['customer'], 'payment_terms_days' => 1, 'discount_type' => 'percent', 'discount_value' => '0',
        'lines' => [['description' => 'x', 'quantity' => '1', 'unit_price' => '1', 'tax_rate' => '0']],
    ])->assertSessionHasErrors('customer_id');

    $foreignLine = DB::table('invoice_lines')->where('invoice_id', $theirs['invoice'])->value('id');
    $this->post(route('credit-notes.store', [$company, $mine['invoice']]), ['key' => $key, 'reason' => 'x', 'lines' => [['id' => $foreignLine, 'quantity' => '1']]])
        ->assertSessionHasErrors('rule');
});

test('the database refuses to link records of two companies', function () {
    [$other] = company();
    $foreign = customerOf($other);
    [$company, $owner] = company();
    $invoice = issuedInvoice($company, $owner, customerOf($company), [line(100)]);
    $row = [...$invoice->getAttributes(), 'number' => null, 'number_seq' => null, 'status' => 'draft', 'customer_id' => $foreign->id];
    unset($row['id']);

    expect(fn () => DB::transaction(fn () => DB::table('invoices')->insert($row)))->toThrow(QueryException::class);
});

test('company data cannot be read before a company is chosen', function () {
    [$company] = company();
    customerOf($company);
    tenancy()->leave();

    expect(fn () => Customer::query()->count())->toThrow(MissingTenant::class);
});

test('a guest is sent to sign in', function () {
    [$company] = company();
    $this->get(route('dashboard', $company))->assertRedirect(route('login'));
});

test('each role can do exactly what it should', function (Role $role, array $allowed) {
    [$company, $user] = company($role);
    $owner = User::factory()->create();
    Membership::create(['company_id' => $company->id, 'user_id' => $owner->id, 'role' => Role::Owner]);
    $records = everythingIn($company, $user);
    $this->actingAs($user);
    $refused = [];

    foreach (companyRoutes() as $route) {
        // Deleting oneself or one's own role would change the answers that follow.
        if (in_array($route->getName(), ['team.update', 'team.remove'], true)) {
            continue;
        }

        $url = route($route->getName(), array_intersect_key($records, array_flip($route->parameterNames())));
        $method = array_values(array_diff($route->methods(), ['HEAD', 'PATCH']))[0];

        if ($this->call($method, $url)->status() === 403) {
            $refused[] = $route->getName();
        }
    }

    $writes = [
        'customers.archive', 'customers.create', 'customers.store', 'customers.edit', 'customers.update', 'invoices.preview', 'invoices.issue',
        'credit-notes.create', 'credit-notes.store', 'credit-notes.preview', 'invoices.apply-credit', 'invoice-links.store',
        'invoice-links.destroy', 'invoices.create', 'invoices.store', 'invoices.edit', 'invoices.update', 'invoices.destroy',
        'payments.refund', 'payments.reverse', 'payments.create', 'payments.store', 'bank.import', 'bank.confirm', 'bank.ignore',
        'bank.restore', 'reminders.retry',
    ];
    $administration = ['settings.edit', 'settings.update', 'team.index', 'team.invite', 'team.withdraw'];
    $expected = [...(in_array('books', $allowed, true) ? [] : $writes), ...(in_array('administration', $allowed, true) ? [] : $administration)];

    expect($refused)->toEqualCanonicalizing($expected);
})->with([
    'owner' => [Role::Owner, ['books', 'administration']],
    'accountant' => [Role::Accountant, ['books']],
    'viewer' => [Role::Viewer, []],
]);

test('a role in one company gives nothing in another', function () {
    [$first, $user] = company(Role::Owner);
    $second = Company::factory()->withMember($user, Role::Viewer)->create();

    $this->actingAs($user)->get(route('customers.create', $first))->assertOk();
    $this->get(route('customers.create', $second))->assertForbidden();
});

test('an invitation works once, for its own address', function () {
    Mail::fake();
    [$company, $owner] = company();
    $this->actingAs($owner)->post(route('team.invite', $company), ['email' => 'New@Example.com', 'role' => 'accountant'])->assertSessionHasNoErrors();
    $url = null;
    Mail::assertQueued(InvitationMail::class, function (InvitationMail $mail) use (&$url) {
        $url = $mail->url;

        return $mail->hasTo('new@example.com');
    });
    expect(DB::table('invitations')->where('token_hash', Str::afterLast($url, '/'))->exists())->toBeFalse();

    $wrong = User::factory()->create();
    $this->actingAs($wrong)->post($url)->assertSessionHasErrors('rule');
    $this->get(route('dashboard', $company))->assertNotFound();

    $right = User::factory()->create(['email' => 'new@example.com']);
    $this->actingAs($right)->get($url)->assertOk();
    $this->post($url)->assertRedirect(route('dashboard', $company));
    expect($right->membershipIn($company)->role)->toBe(Role::Accountant);
    $this->post($url)->assertSessionHasErrors('rule');
});

test('an expired invitation is refused', function () {
    Mail::fake();
    [$company, $owner] = company();
    $url = app(ManageTeam::class)->invite($company, $owner, 'late@example.com', Role::Viewer);
    $this->travel(8)->days();

    $this->actingAs(User::factory()->create(['email' => 'late@example.com']))->post($url)->assertSessionHasErrors('rule');
});

test('the last owner cannot leave or step down', function () {
    [$company, $owner] = company();
    $membership = $owner->membershipIn($company);
    $this->actingAs($owner)->put(route('team.update', [$company, $membership]), ['role' => 'viewer'])->assertSessionHasErrors('rule');
    $this->delete(route('team.remove', [$company, $membership]))->assertSessionHasErrors('rule');

    expect($membership->refresh()->role)->toBe(Role::Owner);
});

test('the invitations of an owner stop working once they lose the role', function (string $change) {
    Mail::fake();
    [$company, $owner] = company();
    $leaving = User::factory()->create();
    $membership = Membership::create(['company_id' => $company->id, 'user_id' => $leaving->id, 'role' => Role::Owner]);
    $url = app(ManageTeam::class)->invite($company, $leaving, 'second-address@example.com', Role::Owner);
    $kept = app(ManageTeam::class)->invite($company, $owner, 'colleague@example.com', Role::Viewer);

    $this->actingAs($owner);
    $change === 'removed'
        ? $this->delete(route('team.remove', [$company, $membership]))->assertSessionHasNoErrors()
        : $this->put(route('team.update', [$company, $membership]), ['role' => 'viewer'])->assertSessionHasNoErrors();

    $this->actingAs(User::factory()->create(['email' => 'second-address@example.com']))->post($url)->assertNotFound();
    $this->actingAs(User::factory()->create(['email' => 'colleague@example.com']))->post($kept)->assertRedirect(route('dashboard', $company));
})->with(['removed', 'demoted']);

test('an invitation from someone who is no longer an owner is refused', function () {
    Mail::fake();
    [$company] = company();
    $url = app(ManageTeam::class)->invite($company, User::factory()->create(), 'late@example.com', Role::Owner);

    $this->actingAs(User::factory()->create(['email' => 'late@example.com']))->post($url)->assertSessionHasErrors('rule');
});

test('only owners see who was invited in the activity log', function () {
    Mail::fake();
    [$company, $owner] = company();
    app(ManageTeam::class)->invite($company, $owner, 'private@example.com', Role::Viewer);
    $viewer = User::factory()->create();
    Membership::create(['company_id' => $company->id, 'user_id' => $viewer->id, 'role' => Role::Viewer]);

    $this->actingAs($owner)->get(route('activity', $company))->assertOk()->assertSee('private@example.com');
    $this->actingAs($viewer)->get(route('activity', $company))->assertOk()->assertDontSee('private@example.com');
});
