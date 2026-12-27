<?php

namespace App\Http\Controllers;

use App\Http\Presenters\InvoicePresenter;
use App\Models\Invoice;
use App\Services\InvoiceLinks;
use App\Services\InvoicePdf;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** What a customer sees through a link. Nothing here depends on being signed in. */
class PublicInvoiceController extends Controller
{
    public function __construct(private readonly InvoiceLinks $links) {}

    public function show(string $token): Response
    {
        $invoice = $this->invoice($token);
        app()->setLocale($invoice->buyer['locale'] ?? 'en');

        return Inertia::render('public/invoice', [
            'token' => $token,
            'document' => InvoicePresenter::document($invoice),
            'balance_minor' => $invoice->isCreditNote() ? 0 : $invoice->balanceMinor(),
            'state' => $invoice->state($invoice->company->today())->value,
        ]);
    }

    public function pdf(string $token, InvoicePdf $pdf): HttpResponse
    {
        $invoice = $this->invoice($token);

        return response($pdf->render($invoice), headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.rawurlencode($pdf->filename($invoice)).'"',
        ]);
    }

    private function invoice(string $token): Invoice
    {
        // Unknown, expired and withdrawn links look the same from outside.
        return $this->links->open($token) ?? abort(410);
    }
}
