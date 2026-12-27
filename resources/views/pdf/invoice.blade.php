@php
    use App\Support\Money\MoneyFormatter as Format;
    $t = fn (string $key, array $replace = []) => trans("pdf.{$key}", $replace, $locale);
    $money = fn (int $minor) => Format::money($minor, $invoice->currency, $locale);
    $date = fn ($value) => $value?->format('d.m.Y') ?? '—';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ $t($invoice->kind->value) }} {{ $invoice->number }}</title>
    <style>
        @page { margin: 18mm 16mm 20mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; line-height: 1.35; color: #14251c; }
        h1 { font-size: 17pt; margin: 0 0 1mm; }
        .draft { color: #b3261e; font-weight: bold; }
        .muted { color: #55655c; }
        table { width: 100%; border-collapse: collapse; }
        .parties { margin: 7mm 0; }
        .parties td { width: 50%; vertical-align: top; padding-right: 8mm; }
        .parties strong { display: block; font-size: 10pt; }
        .lines th { text-align: left; font-size: 8pt; border-bottom: 1.2pt solid #14251c; padding: 1.5mm; }
        .lines td { padding: 1.8mm 1.5mm; vertical-align: top; }
        .lines tr.band td { background: #e9f3ec; }
        .number { text-align: right; white-space: nowrap; }
        .lines th.number { text-align: right; }
        .totals { width: 88mm; margin: 5mm 0 0 auto; }
        .totals td { padding: 1mm 1.5mm; }
        .totals .grand td { font-size: 12pt; font-weight: bold; border-top: 1.2pt solid #14251c; padding-top: 2mm; }
        .notes { margin-top: 9mm; white-space: pre-line; }
    </style>
</head>
<body>
    <h1>{{ $t($invoice->kind->value) }} {{ $invoice->number }}</h1>
    @if ($invoice->isDraft())
        <div class="draft">{{ $t('draft') }}</div>
    @else
        <div class="muted">{{ $t('issued') }}: {{ $date($invoice->issue_date) }}@unless ($invoice->isCreditNote()) &nbsp;·&nbsp; {{ $t('due') }}: {{ $date($invoice->due_date) }}@endunless</div>
    @endif
    @if ($invoice->isCreditNote())
        <div>{{ $t('corrects', ['number' => $invoice->correctedInvoice->number]) }}. {{ $t('reason') }}: {{ $invoice->correction_reason }}</div>
    @endif

    <table class="parties">
        <tr>
            @foreach (['seller' => $seller, 'buyer' => $buyer] as $side => $party)
                <td>
                    <span class="muted">{{ $t($side) }}</span>
                    <strong>{{ $party['name'] }}</strong>
                    @if ($party['tax_id'] ?? null) {{ $t('tax_id') }}: {{ $party['tax_id'] }}<br> @endif
                    @if ($party['address'] ?? null) {{ $party['address'] }}<br> @endif
                    @if ($party['email'] ?? null) {{ $party['email'] }}<br> @endif
                    @if ($party['iban'] ?? null) IBAN: {{ $party['iban'] }} @endif
                </td>
            @endforeach
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th>№</th>
                <th>{{ $t('description') }}</th>
                <th class="number">{{ $t('quantity') }}</th>
                <th class="number">{{ $t('price') }}</th>
                <th class="number">{{ $t('tax') }}</th>
                <th class="number">{{ $t('amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->lines as $line)
                <tr class="{{ $loop->even ? 'band' : '' }}">
                    <td>{{ $line->position }}</td>
                    <td>{{ $line->description }}</td>
                    <td class="number">{{ Format::quantity($line->quantity_milli, $locale) }} {{ $line->unit }}</td>
                    <td class="number">{{ Format::amount($line->unit_price_minor, $locale) }}</td>
                    <td class="number">{{ Format::percent($line->tax_rate_bp, $locale) }}</td>
                    <td class="number">{{ Format::amount($line->gross_minor, $locale) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>{{ $t('subtotal') }}</td><td class="number">{{ $money($invoice->subtotal_minor) }}</td></tr>
        @if ($invoice->discount_minor > 0)
            <tr><td>{{ $t('discount') }}</td><td class="number">{{ $money(-$invoice->discount_minor) }}</td></tr>
        @endif
        @foreach ($invoice->tax_breakdown as $group)
            <tr>
                <td>{{ $t('tax_on', ['rate' => Format::percent($group['rate_bp'], $locale), 'base' => Format::amount($group['base_minor'], $locale)]) }}</td>
                <td class="number">{{ $money($group['tax_minor']) }}</td>
            </tr>
        @endforeach
        <tr class="grand"><td>{{ $t($invoice->isCreditNote() ? 'total_credited' : 'total') }}</td><td class="number">{{ $money($invoice->total_minor) }}</td></tr>
    </table>

    @if ($invoice->notes)
        <div class="notes">{{ $invoice->notes }}</div>
    @endif
</body>
</html>
