<?php

namespace App\Support;

use Closure;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvExport
{
    /**
     * 生成带 UTF-8 BOM 与中文表头的 CSV 下载响应。
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, string|int|float|null>>|Closure(): iterable<int, array<int, string|int|float|null>>  $rows
     */
    public static function download(string $filename, array $headers, iterable|Closure $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $handle = fopen('php://output', 'w');

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers, ',', '"', '');

            $source = $rows instanceof Closure ? $rows() : $rows;

            foreach ($source as $row) {
                fputcsv($handle, $row, ',', '"', '');
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
