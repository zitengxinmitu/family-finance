<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Services\TransactionImportService;
use App\Support\AdminPermissions;
use App\Support\CsvExport;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public function template(): StreamedResponse
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_IMPORTS);

        return CsvExport::download(
            'transaction-import-template.csv',
            TransactionImportService::TEMPLATE_HEADERS,
            [],
        );
    }

    public function errorReport(string $file): BinaryFileResponse
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_IMPORTS);

        if (preg_match('/^[A-Za-z0-9_\-]+\.csv$/', $file) !== 1) {
            abort(404);
        }

        $relativePath = TransactionImportService::ERROR_REPORT_DIRECTORY.'/'.$file;
        $disk = Storage::disk('local');

        if (! $disk->exists($relativePath)) {
            abort(404);
        }

        return response()->download($disk->path($relativePath), 'transaction-import-errors-'.date('Ymd').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
