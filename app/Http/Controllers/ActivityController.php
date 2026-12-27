<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Company;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    public function __invoke(Company $company): Response
    {
        Gate::authorize('view', $company);

        return Inertia::render('activity', [
            'events' => AuditEvent::query()->with('actor')->orderByDesc('id')->paginate(40)
                ->through(static fn (AuditEvent $event): array => [
                    ...$event->only(['id', 'action', 'subject_type', 'subject_id', 'subject_label', 'details']),
                    'actor' => $event->actor?->name,
                    'created_at' => $event->created_at->toIso8601String(),
                ]),
        ]);
    }
}
