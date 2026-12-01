<?php

namespace App\Services\Pos;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams UTF-8 BOM CSV downloads for POS reports, shift Z-reports, and stocktake sheets with spreadsheet formula-injection protection.
 */
class PosCsvExport
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<int, list<string|int|float|null>>  $rows
     */
    public function download(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        $safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '-', $filename) ?: 'export.csv';

        return response()->streamDownload(function () use ($headers, $rows): void {
            $handle = fopen('php://output', 'wb');

            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_map($this->sanitize(...), $headers));

            foreach ($rows as $row) {
                fputcsv($handle, array_map($this->sanitize(...), $row));
            }

            fclose($handle);
        }, $safeFilename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    private function sanitize(string|int|float|null $value): string
    {
        if ($value === null) {
            return '';
        }

        $text = (string) $value;

        if ($text === '') {
            return '';
        }

        $first = $text[0];

        if (in_array($first, ['=', '+', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        // Preserve plain negative numbers (e.g. -12.50) while neutralizing formula-like strings starting with '-'.
        if ($first === '-' && preg_match('/^-\d+(\.\d+)?$/', $text) !== 1) {
            return "'".$text;
        }

        return $text;
    }
}
