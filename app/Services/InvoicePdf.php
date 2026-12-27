<?php

namespace App\Services;

use App\Models\Invoice;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/** Renders a document from the details frozen on it, in the customer's language. */
final class InvoicePdf
{
    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing(['lines', 'customer', 'company', 'correctedInvoice']);
        $cache = storage_path('framework/cache/dompdf');
        File::ensureDirectoryExists($cache);

        // DejaVu Sans ships with Dompdf and covers Cyrillic. Remote files and PHP stay off: line
        // descriptions are typed by people and must not make the server fetch or run anything.
        $dompdf = new Dompdf(new Options([
            'defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'isPhpEnabled' => false,
            'isFontSubsettingEnabled' => true, 'fontCache' => $cache, 'tempDir' => $cache, 'chroot' => $cache,
        ]));
        $dompdf->loadHtml(view('pdf.invoice', [
            'invoice' => $invoice,
            'locale' => $invoice->buyer['locale'] ?? $invoice->customer->locale,
            ...PartySnapshot::of($invoice),
        ])->render(), 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function filename(Invoice $invoice): string
    {
        return ($invoice->number ?? "draft-{$invoice->id}").'.pdf';
    }
}
