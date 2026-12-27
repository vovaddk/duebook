<?php

namespace App\Http\Controllers;

use App\Actions\Companies\ManageTeam;
use App\Enums\Role;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\Membership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function index(Company $company): Response
    {
        Gate::authorize('manageTeam', $company);

        return Inertia::render('settings/team', [
            'members' => $company->memberships()->with('user')->orderBy('id')->get()->map(static fn (Membership $membership): array => [
                'id' => $membership->id, 'role' => $membership->role->value, ...$membership->user->only(['name', 'email']),
                'user_id' => $membership->user_id,
            ]),
            'invitations' => $company->invitations()->whereNull('accepted_at')->orderBy('id')->get()->map(static fn (Invitation $invitation): array => [
                ...$invitation->only(['id', 'email']), 'role' => $invitation->role->value,
                'expires_at' => $invitation->expires_at->toIso8601String(), 'expired' => ! $invitation->isOpen(),
            ]),
        ]);
    }

    public function invite(Request $request, Company $company, ManageTeam $team): RedirectResponse
    {
        Gate::authorize('manageTeam', $company);
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'role' => ['required', Rule::enum(Role::class)]]);
        Inertia::flash('url', $team->invite($company, $this->actor($request), $data['email'], Role::from($data['role'])));

        return back();
    }

    public function withdraw(Company $company, Invitation $invitation): RedirectResponse
    {
        Gate::authorize('manageTeam', $company);
        $invitation->delete();
        $this->notice('invitation_withdrawn');

        return back();
    }

    public function update(Request $request, Company $company, Membership $membership, ManageTeam $team): RedirectResponse
    {
        Gate::authorize('manageTeam', $company);
        $data = $request->validate(['role' => ['required', Rule::enum(Role::class)]]);
        $team->changeRole($company, $this->actor($request), $membership, Role::from($data['role']));
        $this->notice('saved');

        // An owner who has just stepped down may no longer see this page.
        return $membership->user_id === $request->user()?->id ? to_route('dashboard', $company) : back();
    }

    public function remove(Request $request, Company $company, Membership $membership, ManageTeam $team): RedirectResponse
    {
        Gate::authorize('manageTeam', $company);
        $team->remove($company, $this->actor($request), $membership);
        $this->notice('member_removed');

        return $membership->user_id === $request->user()?->id ? to_route('home') : back();
    }
}
