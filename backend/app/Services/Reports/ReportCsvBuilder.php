<?php

namespace App\Services\Reports;

use RuntimeException;

/**
 * Fixed-column CSV renderer (T15 contract §0/§5, AC-T15-1/4).
 *
 * Only server-defined columns are emitted; there is no user-supplied column,
 * formula, or filter in the file. Cells that a spreadsheet could interpret as
 * a formula are prefixed with an apostrophe (CSV injection defence) before
 * `fputcsv()` quotes them.
 */
final class ReportCsvBuilder
{
    /**
     * Stream a header + row chunks into an already-open file handle.
     *
     * @param  resource  $handle
     * @param  list<string>  $header
     * @param  iterable<list<string|int|float>>  $rows
     */
    public function write($handle, array $header, iterable $rows): void
    {
        fputcsv($handle, array_map($this->sanitize(...), $header), ',', '"', '\\');

        foreach ($rows as $row) {
            fputcsv(
                $handle,
                array_map(fn (mixed $value): string => $this->sanitize($value), $row),
                ',',
                '"',
                '\\',
            );
        }
    }

    /**
     * @param  list<string>  $header
     * @param  list<list<string|int|float>>  $rows
     */
    public function build(array $header, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new RuntimeException('Tidak dapat membuat buffer CSV.');
        }

        try {
            $this->write($handle, $header, $rows);

            rewind($handle);
            $contents = stream_get_contents($handle);
        } finally {
            fclose($handle);
        }

        if (! is_string($contents)) {
            throw new RuntimeException('Tidak dapat membaca buffer CSV.');
        }

        return $contents;
    }

    /**
     * Neutralise spreadsheet formula prefixes without changing normal text.
     */
    public function sanitize(mixed $value): string
    {
        $text = (string) $value;

        if ($text === '') {
            return '';
        }

        return str_contains("=+-@\t\r", $text[0]) ? "'".$text : $text;
    }
}
