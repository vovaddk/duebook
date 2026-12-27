<?php

namespace App\Actions\Companies;

use App\Enums\Role;
use App\Exceptions\RuleViolation;
use App\Mail\InvitationMail;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use App\Support\Audit\Audit;
use App\Support\Tenancy\Tenancy;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

final readonly class ManageTeam
{
    private const int INVITATION_DAYS = 7;

    public function __construct(private Audit $audit, private Tenancy $tenancy) {}

    /** Inviting the same address again replaces the earlier invitation and its link. */
    public function invite(Company $company, User $actor, string $email, Role $role): string
    {
        $email = Str::lower($email);

        if ($company->memberships()->whereHas('user', fn ($query) => $query->where('email', $email))->exists()) {
            throw new RuleViolation('already_a_member');
        }

        $token = Str::random(48);
        $invitation = Invitation::query()->updateOrCreate(['company_id' => $company->id, 'email' => $email], [
            'role' => $role, 'token_hash' => hash('sha256', $token), 'invited_by' => $actor->id,
            'expires_at' => now()->addDays(self::INVITATION_DAYS), 'accepted_at' => null,
        ]);
        $this->audit->record('member.invited', $invitation, $actor, ['role' => $role->value], $email);
        $url = route('invitations.show', $token);

        // The owner also sees the link on screen, so a mail failure does not undo the invitation.
        try {
            Mail::to($email)->queue(new InvitationMail($company->name, $actor->name, $url, $actor->locale));
        } catch (Throwable $exception) {
            report($exception);
        }

        return $url;
    }

    public function accept(Invitation $invitation, User $user): Company
    {
        $company = $this->tenancy->acrossCompanies(fn () => $invitation->company()->firstOrFail());

        return $this->tenancy->run($company, fn () => DB::transaction(function () use ($invitation, $user, $company): Company {
            $invitation = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);

            if (! $invitation->isOpen()) {
                throw new RuleViolation('invitation_expired');
            }

            // Covers an invitation sent at the very moment its author lost the role.
            if ($company->memberships()->where('user_id', $invitation->invited_by)->where('role', Role::Owner)->doesntExist()) {
                throw new RuleViolation('invitation_expired');
            }

            if (Str::lower($user->email) !== $invitation->email) {
                throw new RuleViolation('invitation_for_someone_else', ['email' => $invitation->email]);
            }

            Membership::query()->firstOrCreate(['company_id' => $company->id, 'user_id' => $user->id], ['role' => $invitation->role]);
            $invitation->update(['accepted_at' => now()]);
            $this->audit->record('member.joined', $invitation, $user, ['role' => $invitation->role->value], $user->name);

            return $company;
        }, attempts: 3));
    }

    public function changeRole(Company $company, User $actor, Membership $membership, Role $role): void
    {
        $this->keepingAnOwner($company, $membership, function (Membership $membership) use ($actor, $role): void {
            $previous = $membership->role;
            $membership->update(['role' => $role]);

            if ($role !== Role::Owner) {
                $this->withdrawInvitationsBy($membership);
            }

            $this->audit->record('member.role_changed', $membership, $actor, [
                'from' => $previous->value, 'to' => $role->value,
            ], $membership->user()->firstOrFail()->name);
        });
    }

    public function remove(Company $company, User $actor, Membership $membership): void
    {
        $this->keepingAnOwner($company, $membership, function (Membership $membership) use ($actor): void {
            $membership->delete();
            $this->withdrawInvitationsBy($membership);
            $this->audit->record('member.removed', $membership, $actor, [], $membership->user()->firstOrFail()->name);
        });
    }

    /** Without this, an owner could invite a second address of their own and come back after being removed. */
    private function withdrawInvitationsBy(Membership $membership): void
    {
        Invitation::query()->where('invited_by', $membership->user_id)->whereNull('accepted_at')->delete();
    }

    /**
     * The company row is locked first, so two owners stepping down at once cannot both succeed.
     *
     * @param  Closure(Membership): void  $change
     */
    private function keepingAnOwner(Company $company, Membership $membership, Closure $change): void
    {
        DB::transaction(function () use ($company, $membership, $change): void {
            Company::query()->lockForUpdate()->findOrFail($company->id);
            $change($company->memberships()->findOrFail($membership->id));

            if ($company->memberships()->where('role', Role::Owner)->doesntExist()) {
                throw new RuleViolation('company_needs_an_owner');
            }
        }, attempts: 3);
    }
}
