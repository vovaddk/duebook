<?php

namespace App\Providers;

use App\Mail\PasswordResetMail;
use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request or job, so a long-running worker cannot carry a company over.
        $this->app->scoped(Tenancy::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRouting();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);
        ResetPassword::toMailUsing(fn (User $user, string $token) => new PasswordResetMail(
            route('password.reset', ['token' => $token, 'email' => $user->email]), $user->locale,
        )->to($user->email));

        Model::shouldBeStrict(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Entering a company happens here and nowhere else in HTTP. This runs before any other record
     * in the address is looked up, so those lookups are already limited to the company.
     */
    protected function configureRouting(): void
    {
        Route::bind('company', function (string $slug): Company {
            $user = request()->user();
            $company = Company::query()->where('slug', $slug)->first();
            $membership = $user instanceof User && $company !== null ? $user->membershipIn($company) : null;

            // Not a member and no such company give the same answer.
            abort_if($company === null || $membership === null, 404);
            app(Tenancy::class)->enter($company, $membership);

            return $company;
        });

        // A membership is not tenant-scoped, because users list their own across companies.
        Route::bind('membership', fn (string $id) => app(Tenancy::class)->company()->memberships()->findOrFail((int) $id));

        // PostgreSQL answers a non-numeric id with an error instead of finding nothing.
        Route::patterns(array_fill_keys(
            ['customer', 'invoice', 'link', 'payment', 'transaction', 'reminder', 'invitation', 'membership'], '[0-9]{1,18}',
        ));

        RateLimiter::for('invitations', fn (Request $request) => Limit::perHour(30)->by((string) $request->user()?->id));
        RateLimiter::for('public-links', fn (Request $request) => Limit::perMinute(60)->by((string) $request->ip()));
    }
}
