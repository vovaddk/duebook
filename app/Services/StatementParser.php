<?php

namespace App\Services;

use App\Exceptions\RuleViolation;
use App\Support\Money\Decimal;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Reads a bank statement in CSV. Detects the separator and the encoding (UTF-8 or Windows-1251)
 * and finds the columns by their English or Ukrainian names.
 *
 * A file with a bad row is refused as a whole and every problem row is named. A half-imported
 * statement is worse than none, because nobody can tell what is missing.
 *
 * @phpstan-type StatementRow array{booked_on: string, amount_minor: int, counterparty: string|null, counterparty_tax_id: string|null, description: string|null, fingerprint: string}
 */
final class StatementParser
{
    public const int MAX_ROWS = 5000;

    private const array COLUMNS = [
        'date' => ['date', 'booking date', 'value date', 'дата', 'дата операції', 'дата проводки'],
        'amount' => ['amount', 'credit', 'sum', 'сума у валюті рахунку', 'сума', 'кредит', 'сума операції'],
        'counterparty' => ['counterparty', 'payer', 'name', 'контрагент', 'платник', 'назва контрагента', 'кореспондент'],
        'tax_id' => ['tax id', 'payer tax id', 'counterparty tax id', 'єдрпоу', 'іпн', 'код єдрпоу', 'код контрагента', 'єдрпоу контрагента'],
        'description' => ['description', 'details', 'reference', 'purpose', 'призначення', 'призначення платежу', 'опис', 'коментар'],
        'id' => ['id', 'transaction id', 'document number', 'номер документа', 'референс', '№ документа'],
    ];

    /** Statements with separate debit and credit columns leave this one empty for outgoing money. */
    private const array CREDIT_COLUMNS = ['credit', 'кредит'];

    /** @return array{rows: list<StatementRow>, outgoing: int} */
    public function parse(string $contents): array
    {
        $records = $this->records($this->toUtf8($contents));
        $header = array_shift($records) ?? throw new RuleViolation('statement_no_rows');
        $columns = $this->columns($header);
        $creditOnly = in_array($this->name($header[$columns['amount']]), self::CREDIT_COLUMNS, true);

        if ($records === []) {
            throw new RuleViolation('statement_no_rows');
        }

        $rows = [];
        $outgoing = 0;
        $broken = [];
        $seen = [];

        foreach ($records as $index => $record) {
            $value = static function (string $column) use ($columns, $record): ?string {
                $text = isset($columns[$column]) ? trim($record[$columns[$column]] ?? '') : '';

                return $text === '' ? null : $text;
            };

            try {
                $date = $this->date((string) $value('date'));
                $amount = Decimal::parseStatementAmount($value('amount') ?? ($creditOnly ? '0' : ''));
            } catch (InvalidArgumentException) {
                // Row 1 is the header, and people count from one.
                $broken[] = $index + 2;

                continue;
            }

            if ($amount <= 0) {
                $outgoing++;

                continue;
            }

            $row = [
                'booked_on' => $date,
                'amount_minor' => $amount,
                'counterparty' => $this->limit($value('counterparty'), 255),
                'counterparty_tax_id' => $this->limit($value('tax_id'), 32),
                'description' => $this->limit($value('description'), 1000),
            ];

            // Two equal payments on one day are both real, so repeats inside a file are counted.
            // The same file uploaded again counts them the same way and adds nothing.
            $content = json_encode([...$row, 'id' => $value('id')], JSON_THROW_ON_ERROR);
            $seen[$content] = ($seen[$content] ?? 0) + 1;
            $rows[] = [...$row, 'fingerprint' => hash('sha256', $content.'#'.$seen[$content])];
        }

        if ($broken !== []) {
            $listed = implode(', ', array_slice($broken, 0, 10)).(count($broken) > 10 ? '…' : '');

            throw new RuleViolation('statement_bad_rows', ['rows' => $listed]);
        }

        return ['rows' => $rows, 'outgoing' => $outgoing];
    }

    private function toUtf8(string $contents): string
    {
        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }

        return mb_check_encoding($contents, 'UTF-8') ? $contents : mb_convert_encoding($contents, 'UTF-8', 'Windows-1251');
    }

    /** @return list<list<string>> */
    private function records(string $contents): array
    {
        $header = strtok($contents, "\r\n") ?: '';
        $separator = ';';

        foreach ([',', "\t"] as $candidate) {
            if (substr_count($header, $candidate) > substr_count($header, $separator)) {
                $separator = $candidate;
            }
        }

        $stream = fopen('php://temp', 'r+') ?: throw new RuleViolation('statement_no_rows');
        fwrite($stream, $contents);
        rewind($stream);
        $records = [];

        while (($record = fgetcsv($stream, null, $separator, '"', '')) !== false) {
            if ($record !== [null] && trim(implode('', $record)) !== '') {
                $records[] = array_map(strval(...), $record);
            }

            // Checked while reading, so a long file is refused before it fills the memory. The header is not a row.
            if (count($records) > self::MAX_ROWS + 1) {
                throw new RuleViolation('statement_too_long', ['max' => self::MAX_ROWS]);
            }
        }

        fclose($stream);

        return $records;
    }

    /**
     * @param  list<string>  $header
     * @return array<string, int>
     */
    private function columns(array $header): array
    {
        $names = array_map($this->name(...), $header);
        $found = [];

        foreach (self::COLUMNS as $column => $aliases) {
            foreach ($aliases as $alias) {
                $position = array_search($alias, $names, true);

                if ($position !== false) {
                    $found[$column] = $position;

                    break;
                }
            }
        }

        $missing = array_diff(['date', 'amount'], array_keys($found));

        if ($missing !== []) {
            throw new RuleViolation('statement_missing_columns', ['columns' => implode(', ', array_map(static fn (string $column): string => __("rules.statement_columns.{$column}"), $missing))]);
        }

        return $found;
    }

    private function name(string $header): string
    {
        return mb_strtolower(trim($header));
    }

    private function date(string $value): string
    {
        // Some banks add a time after the date.
        $value = (string) preg_replace('/[ T]\d{1,2}:\d{2}(:\d{2})?$/', '', $value);

        foreach (['Y-m-d', 'd.m.Y', 'd/m/Y'] as $format) {
            $date = CarbonImmutable::canBeCreatedFromFormat($value, $format) ? CarbonImmutable::createFromFormat($format, $value) : null;

            // The round trip rejects 31.02.2026, which PHP would otherwise turn into 3 March.
            if ($date !== null && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        throw new InvalidArgumentException('Not a valid date.');
    }

    private function limit(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }
}
