<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceLink;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Links that let a customer open one invoice without an account.
 *
 * Unlike a signed URL, a link can be withdrawn. Only a hash of the token is stored, so the full
 * address is known only at the moment it is made.
 */
final readonly class InvoiceLinks
{
    public function __construct(private Tenancy $tenancy) {}

    /** @return array{link: InvoiceLink, url: string} */
    public function create(Invoice $invoice, CarbonImmutable $expiresAt, ?User $actor): array
    {
        $token = Str::random(48);
        $link = InvoiceLink::create([
            'invoice_id' => $invoice->id, 'token_hash' => hash('sha256', $token),
            'expires_at' => $expiresAt, 'created_by' => $actor?->id,
        ]);

        return ['link' => $link, 'url' => route('public.invoice', $token)];
    }

    /** Finds the invoice behind a working link and switches to its company. */
    public function open(string $token): ?Invoice
    {
        $link = $this->tenancy->acrossCompanies(
            fn (): ?InvoiceLink => InvoiceLink::query()->with('company')->where('token_hash', hash('sha256', $token))->first(),
        );

        if ($link === null || ! $link->isActive()) {
            return null;
        }

        $this->tenancy->enter($link->company);
        $link->increment('views', 1, ['last_viewed_at' => now()]);

        return Invoice::query()->withBalance()->with('lines')->findOrFail($link->invoice_id);
    }
}
