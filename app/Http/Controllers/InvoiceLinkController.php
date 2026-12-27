<?php

namespace App\Http\Controllers;

use App\Exceptions\RuleViolation;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceLink;
use App\Services\InvoiceLinks;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class InvoiceLinkController extends Controller
{
    public function store(Request $request, Company $company, Invoice $invoice, InvoiceLinks $links, Audit $audit): RedirectResponse
    {
        Gate::authorize('share', $invoice);

        if ($invoice->isDraft()) {
            throw new RuleViolation('only_issued_invoices_are_shared');
        }

        $days = (int) $request->validate(['days' => ['required', Rule::in([7, 30, 90])]])['days'];
        $created = $links->create($invoice, now()->toImmutable()->addDays($days), $this->actor($request));
        $audit->record('link.created', $invoice, $this->actor($request), ['days' => $days]);
        Inertia::flash('url', $created['url']);

        return back();
    }

    public function destroy(Request $request, Company $company, Invoice $invoice, InvoiceLink $link, Audit $audit): RedirectResponse
    {
        Gate::authorize('share', $invoice);
        abort_unless($link->invoice_id === $invoice->id, 404);

        if ($link->revoked_at === null) {
            $link->update(['revoked_at' => now()]);
            $audit->record('link.revoked', $invoice, $this->actor($request));
        }

        $this->notice('link_revoked');

        return back();
    }
}
