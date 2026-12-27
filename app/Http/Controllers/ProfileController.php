<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    use PasswordValidationRules;

    public function edit(): Response
    {
        return Inertia::render('settings/profile');
    }

    public function update(Request $request): RedirectResponse
    {
        $this->actor($request)->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'locale' => ['required', Rule::in(SetLocale::LOCALES)],
        ]));
        $this->notice('saved');

        return back();
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate(['current_password' => $this->currentPasswordRules(), 'password' => $this->passwordRules()]);
        $user = $this->actor($request);
        $user->update(['password' => $data['password']]);

        // Whoever knew the old password is signed out everywhere else.
        $user->forceFill(['remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        $this->notice('password_changed');

        return back();
    }
}
