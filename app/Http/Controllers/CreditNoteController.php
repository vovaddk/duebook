<?php

namespace App\Http\Controllers;

use App\Actions\Invoices\IssueCreditNote;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Rules\DecimalInput;
use App\Services\CreditNoteCalculator;
use App\Support\Money\Decimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CreditNoteController extends Controller
{
    public function create(Company $company, Invoice $invoice, CreditNoteCalculator $calculator): Response|RedirectResponse
    {
        Gate::authorize('credit', $invoice);

        if ($invoice->isDraft() || $invoice->isCreditNote()) {
            return to_route('invoices.show', [$company, $invoice]);
        }

        $credited = $calculator->creditedQuantities($invoice);

        return Inertia::render('invoices/credit', [
            'invoice' => [...$invoice->only(['id', 'number', 'total_minor']), 'currency' => $invoice->currency],
            'lines' => $invoice->lines()->get()->map(static fn (InvoiceLine $line): array => [
                ...$line->only(['id', 'description', 'unit', 'unit_price_minor', 'quantity_milli']),
                'left_milli' => $line->quantity_milli - ($credited[$line->id] ?? 0),
            ]),
        ]);
    }

    public function store(Request $request, Company $company, Invoice $invoice, IssueCreditNote $issue): RedirectResponse
    {
        Gate::authorize('credit', $invoice);
        $data = $request->validate([
            ...$this->lineRules(), 'key' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:500'],
        ]);
        $note = $issue->handle($invoice, $this->actor($request), $data['key'], $this->quantities($data['lines']), $data['reason']);
        $this->notice('credit_note_issued');

        return to_route('invoices.show', [$company, $note]);
    }

    public function preview(Request $request, Company $company, Invoice $invoice, CreditNoteCalculator $calculator): JsonResponse
    {
        Gate::authorize('credit', $invoice);
        $totals = $calculator->calculate($invoice, $this->quantities($request->validate($this->lineRules())['lines']));
        unset($totals['lines']);

        return new JsonResponse($totals);
    }

    /** @return array<string, mixed> */
    private function lineRules(): array
    {
        return [
            'lines' => ['required', 'array', 'list', 'max:100'],
            'lines.*.id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', DecimalInput::quantity(min: 0)],
        ];
    }

    /**
     * @param  list<array{id: int|string, quantity: string}>  $lines
     * @return array<int, int>
     */
    private function quantities(array $lines): array
    {
        $quantities = [];

        foreach ($lines as $line) {
            $quantities[(int) $line['id']] = Decimal::parse($line['quantity'], 3);
        }

        return array_filter($quantities);
    }
}
