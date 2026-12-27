<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

test('a new user registers, creates a company and lands on its dashboard', function () {
    $this->withHeader('Accept-Language', 'uk')->post('/register', [
        'name' => 'Олена', 'email' => 'olena@example.com', 'password' => 'correct horse', 'password_confirmation' => 'correct horse',
    ])->assertRedirect('/');
    expect(User::sole()->locale)->toBe('uk');

    $this->get('/')->assertRedirect(route('companies.create'));
    $this->post(route('companies.store'), ['name' => 'Майстерня', 'legal_name' => 'ФОП Олена', 'currency' => 'UAH', 'timezone' => 'Europe/Kyiv']);
    $company = Company::sole();
    expect($company->slug)->toStartWith('maisternia-');
    $this->get('/')->assertRedirect(route('dashboard', $company));
    $this->get(route('dashboard', $company))->assertOk();
});

test('sign-in is limited after five wrong passwords', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $ignored) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertTooManyRequests();
    $this->assertGuest();
});

test('someone already signed in is sent home from the sign-in page', function () {
    $this->actingAs(User::factory()->create())->get('/login')->assertRedirect('/');
});

test('a forgotten password can be reset', function () {
    Notification::fake();
    $user = User::factory()->create();
    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        $this->get("/reset-password/{$notification->token}?email={$user->email}")->assertOk();
        $this->post('/reset-password', ['token' => $notification->token, 'email' => $user->email, 'password' => 'new password', 'password_confirmation' => 'new password'])
            ->assertSessionHasNoErrors();

        return true;
    });
    $this->post('/login', ['email' => $user->email, 'password' => 'new password']);
    $this->assertAuthenticatedAs($user);
});

test('changing the password needs the current one', function () {
    $this->actingAs(User::factory()->create());
    $new = ['password' => 'another one', 'password_confirmation' => 'another one'];

    $this->put(route('profile.password'), ['current_password' => 'wrong', ...$new])->assertSessionHasErrors('current_password');
    $this->put(route('profile.password'), ['current_password' => 'password', ...$new])->assertSessionHasNoErrors();
});

test('both languages have the same messages', function () {
    foreach (['mail', 'messages', 'pdf', 'rules'] as $file) {
        expect(array_keys(Arr::dot(require lang_path("uk/{$file}.php"))))
            ->toBe(array_keys(Arr::dot(require lang_path("en/{$file}.php"))));
    }

    expect(array_diff_key(Arr::dot(require lang_path('en/validation.php')), Arr::dot(require lang_path('uk/validation.php'))))->toBe([]);
});

test('a password reset signs out every session and the email speaks the user\'s language', function () {
    $user = User::factory()->create(['locale' => 'uk']);
    DB::table('sessions')->insert(['id' => 'stolen', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();

    $email = Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    expect($email->getSubject())->toBe('Новий пароль для Duebook')->and($email->getTo()[0]->getAddress())->toBe($user->email)
        ->and($email->getFrom()[0]->getName())->toBe('Duebook')->and($email->getTextBody())->toContain('60 хв');

    preg_match('~https?://\S+/reset-password/([^?\s]+)\S*~', $email->getTextBody(), $match);
    $this->get($match[0])->assertOk();
    $this->post(route('password.update'), [
        'token' => $match[1], 'email' => $user->email, 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password',
    ])->assertSessionHasNoErrors();

    expect(DB::table('sessions')->where('id', 'stolen')->exists())->toBeFalse()
        ->and(Hash::check('a-new-password', $user->refresh()->password))->toBeTrue();
});

test('a refused form returns to its page when the browser sends no Referer', function () {
    [$company, $user] = company();
    $this->actingAs($user)->get(route('profile.edit'));
    // Null without a built frontend; Inertia then expects an empty header.
    $version = (string) app(HandleInertiaRequests::class)->version(request());
    $this->get(route('customers.create', $company), ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $version])->assertOk();

    $this->post(route('customers.store', $company), [])->assertRedirect(route('customers.create', $company));
});

test('invitations are limited and their address is encrypted in the queue', function () {
    config(['queue.default' => 'database']);
    [$company, $user] = company();
    $this->actingAs($user);

    foreach (range(1, 30) as $number) {
        $this->post(route('team.invite', $company), ['email' => "person{$number}@example.com", 'role' => 'viewer'])->assertRedirect();
    }

    $this->post(route('team.invite', $company), ['email' => 'one-more@example.com', 'role' => 'viewer'])->assertTooManyRequests();
    expect(DB::table('jobs')->count())->toBe(30)->and(DB::table('jobs')->where('payload', 'like', '%invitations%')->exists())->toBeFalse();
});
