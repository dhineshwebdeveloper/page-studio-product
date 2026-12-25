<?php

namespace App\Data;

/**
 * Reads CSV text from any source (Google Sheets, Excel, other tools) into columns and rows.
 * Handles , ; and tab separators, Excel's byte mark and old Windows text encoding.
 */
class CsvTable
{
    public const MAX_ROWS = 5000;

    public const MAX_COLUMNS = 100;

    public const MAX_BYTES = 5_000_000;

    /**
     * @param  list<string>  $columns
     * @param  list<array{line: int, cells: array<string, string>}>  $rows
     */
    private function __construct(public readonly array $columns, public readonly array $rows) {}

    public static function parse(string $csv): self
    {
        if (str_starts_with($csv, "\xFF\xFE") || str_starts_with($csv, "\xFE\xFF")) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'UTF-16');
        } elseif (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $csv = preg_replace('/^\x{FEFF}/u', '', $csv);
        if (str_contains($csv, "\0")) {
            throw new DataException('This is not a CSV file. In Excel, use "Save as" and pick CSV.');
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);
        $separator = self::separator($csv);

        $columns = null;
        $rows = [];
        // $line is the row number as a spreadsheet shows it: blank rows count, line breaks inside a cell do not.
        for ($line = 1; ($cells = fgetcsv($stream, null, $separator, '"', '')) !== false; $line++) {
            $cells = array_map(fn ($c) => trim((string) $c), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            if ($columns === null) {
                $columns = self::columnNames($cells);

                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new DataException('This has more than '.number_format(self::MAX_ROWS).' rows. Split it and bring in one part at a time.');
            }
            $row = [];
            foreach ($columns as $i => $name) {
                $row[$name] = $cells[$i] ?? '';
            }
            $rows[] = ['line' => $line, 'cells' => $row];
        }
        fclose($stream);

        if ($columns === null) {
            throw new DataException('This is empty. The first row must hold the column names.');
        }
        if (! $rows) {
            throw new DataException('Only the column names were found. Add at least one row under them.');
        }

        return new self($columns, $rows);
    }

    private static function separator(string $csv): string
    {
        $first = strtok(ltrim($csv), "\r\n") ?: '';
        $counts = [];
        foreach ([',', ';', "\t"] as $s) {
            $counts[$s] = count(str_getcsv($first, $s, '"', ''));
        }
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /** Every column gets a name of its own: empty ones "Column 3", repeats "City (2)". */
    private static function columnNames(array $cells): array
    {
        while ($cells && end($cells) === '') {
            array_pop($cells);
        }
        if (count($cells) > self::MAX_COLUMNS) {
            throw new DataException('This has more than '.self::MAX_COLUMNS.' columns.');
        }
        $names = [];
        foreach (array_values($cells) as $i => $name) {
            $base = $name = $name === '' ? 'Column '.($i + 1) : mb_substr($name, 0, 120);
            for ($n = 2; in_array($name, $names, true); $n++) {
                $name = "$base ($n)";
            }
            $names[] = $name;
        }

        return $names;
    }
}
