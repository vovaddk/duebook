<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    public function __invoke(Company $company): Response
    {
        Gate::authorize('view', $company);

        // Team events name invited people by email, and only owners may see the team.
        $events = AuditEvent::query()->with('actor')
            ->unless(Gate::allows('manageTeam', $company), fn (Builder $query) => $query->whereNotLike('action', 'member.%'));

        return Inertia::render('activity', [
            'events' => $events->orderByDesc('id')->paginate(40)
                ->through(static fn (AuditEvent $event): array => [
                    ...$event->only(['id', 'action', 'subject_type', 'subject_id', 'subject_label', 'details']),
                    'actor' => $event->actor?->name,
                    'created_at' => $event->created_at->toIso8601String(),
                ]),
        ]);
    }
}
