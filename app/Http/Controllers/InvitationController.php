<?php

namespace App\Http\Controllers;

use App\Actions\Companies\ManageTeam;
use App\Models\Invitation;
use App\Support\Tenancy\Tenancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    public function __construct(private readonly Tenancy $tenancy) {}

    public function show(string $token): Response
    {
        $invitation = $this->find($token);

        return Inertia::render('invitation', [
            'token' => $token, 'email' => $invitation->email, 'role' => $invitation->role->value,
            'companyName' => $invitation->company->name, 'open' => $invitation->isOpen(),
        ]);
    }

    public function accept(Request $request, string $token, ManageTeam $team): RedirectResponse
    {
        return to_route('dashboard', $team->accept($this->find($token), $this->actor($request)));
    }

    private function find(string $token): Invitation
    {
        return $this->tenancy->acrossCompanies(
            fn () => Invitation::query()->with('company')->where('token_hash', hash('sha256', $token))->firstOrFail(),
        );
    }
}
