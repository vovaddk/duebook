<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;

/** Copies both parties' details onto a document, so later edits do not rewrite history. */
final class PartySnapshot
{
    /**
     * The details frozen on an issued document; for a draft, the ones it would get today.
     *
     * @return array{seller: array<string, string|null>, buyer: array<string, string|null>}
     */
    public static function of(Invoice $invoice): array
    {
        return [
            'seller' => $invoice->seller ?? self::seller($invoice->company),
            'buyer' => $invoice->buyer ?? self::buyer($invoice->customer),
        ];
    }

    /** @return array<string, string|null> */
    public static function seller(Company $company): array
    {
        return [
            'name' => $company->legal_name, 'tax_id' => $company->tax_id, 'address' => $company->address,
            'email' => $company->email, 'iban' => $company->iban,
        ];
    }

    /** @return array<string, string|null> */
    public static function buyer(Customer $customer): array
    {
        return [
            'name' => $customer->name, 'tax_id' => $customer->tax_id, 'address' => $customer->address,
            'email' => $customer->email, 'locale' => $customer->locale,
        ];
    }
}
