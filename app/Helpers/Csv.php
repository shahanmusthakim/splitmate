<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * RFC 4180 CSV encoder with spreadsheet formula-injection protection and UTF-8 BOM.
 */
final class Csv
{
    private const UTF8_BOM = "\xEF\xBB\xBF";

    /**
     * Neutralize spreadsheet formula triggers (=, +, -, @, tab, CR, or spaces before =/+/-/@)
     * by prefixing untrusted text cells with a single quote.
     */
    public static function sanitizeCell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text === '') {
            return '';
        }

        if (preg_match('/^(?:[\t\r]| *[=+\-@])/', $text)) {
            return "'" . $text;
        }

        return $text;
    }

    /**
     * Encode headers and rows into an Excel-compatible UTF-8 CSV string.
     *
     * @param array<int, string> $headers
     * @param array<int, array<int, string>> $rows
     * @param array<int, int> $numericColumns Column indices holding verified numeric decimals (left unprefixed)
     */
    public static function encode(array $headers, array $rows, array $numericColumns = []): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return '';
        }

        fwrite($stream, self::UTF8_BOM);
        fputcsv($stream, array_map([self::class, 'sanitizeCell'], $headers), ',', '"', '');

        foreach ($rows as $row) {
            $safeRow = [];
            foreach ($row as $index => $cell) {
                if (in_array($index, $numericColumns, true) && preg_match('/^\d+(?:\.\d{1,2})?$/', (string) $cell)) {
                    $safeRow[] = (string) $cell;
                } else {
                    $safeRow[] = self::sanitizeCell($cell);
                }
            }
            fputcsv($stream, $safeRow, ',', '"', '');
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    /**
     * Build a safe Content-Disposition filename containing the group slug and export date.
     */
    public static function safeFilename(string $groupName, ?string $date = null): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9]+/', '-', strtolower(trim($groupName))) ?? '';
        $clean = trim($clean, '-');
        if ($clean === '') {
            $clean = 'group';
        }
        $clean = substr($clean, 0, 50);
        $exportDate = $date ?? date('Y-m-d');

        return sprintf('splitmate-%s-%s.csv', $clean, $exportDate);
    }
}
