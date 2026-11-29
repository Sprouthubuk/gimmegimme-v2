<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV downloads for the admin reports. Cells a spreadsheet would run as a formula (= + - @) are made plain text. */
final class Csv
{
    public static function cell(string $v): string
    {
        return $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
    }

    /**
     * @param  list<string>  $header  @param iterable<list<string|int|float|null>> $rows
     * @param  list<int>  $phoneColumns  columns holding a +44 phone number, kept as typed (never a formula: digits only)
     */
    public static function download(string $name, array $header, iterable $rows, array $phoneColumns = []): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows, $phoneColumns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads £ correctly
            fputcsv($out, $header, escape: '');
            foreach ($rows as $r) {
                $cells = [];
                foreach ($r as $i => $v) {
                    $cells[] = ! is_string($v) ? $v : (in_array($i, $phoneColumns, true) && preg_match('/^\+\d{8,15}$/', $v) === 1 ? $v : self::cell($v));
                }
                fputcsv($out, $cells, escape: '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
