<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HomeController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        $company = $this->actor($request)->companies()->orderBy('memberships.id')->first();

        return $company === null ? to_route('companies.create') : to_route('dashboard', $company);
    }

    public function locale(Request $request): RedirectResponse
    {
        $data = $request->validate(['locale' => ['required', Rule::in(SetLocale::LOCALES)]]);
        $request->session()->put('locale', $data['locale']);
        $request->user()?->update($data);

        return back();
    }
}
