<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Models\DataRequest;
use App\Modules\Auth\Services\DataRequestService;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Portal\Http\Requests\StoreDataRequestRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class DataRequestController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::guard('web')->user();

        $dataRequests = DataRequest::query()
            ->with(['family', 'handledByAdmin'])
            ->where('user_id', (int) $user->id)
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $families = FamilyMember::query()
            ->where('user_id', (int) $user->id)
            ->with('family')
            ->orderBy('family_id')
            ->get()
            ->pluck('family')
            ->filter()
            ->values();

        return view('portal.data-requests.index', [
            'dataRequests' => $dataRequests,
            'families' => $families,
        ]);
    }

    public function store(StoreDataRequestRequest $request): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        $dataRequest = DataRequestService::submit($user, $request->validated());

        $message = $dataRequest->type === DataRequest::TYPE_DELETE
            ? '数据删除申请已提交。删除申请仅进入人工处理流程，系统不会自动删除任何数据。'
            : '数据导出申请已提交，我们会尽快处理。';

        return redirect()
            ->route('portal.data-requests.index')
            ->with('success', $message);
    }

    public function download(Request $request, DataRequest $dataRequest): Response|BinaryFileResponse
    {
        $user = Auth::guard('web')->user();

        if ((int) $dataRequest->user_id !== (int) $user->id) {
            return response()->view('errors.error', [
                'status' => 403,
                'message' => '无权下载该导出文件',
            ], 403);
        }

        if ($dataRequest->type !== DataRequest::TYPE_EXPORT) {
            abort(404, '导出文件不存在');
        }

        $filePath = trim((string) ($dataRequest->file_path ?? ''));

        if ($filePath === '') {
            abort(404, '导出文件尚未生成');
        }

        $relativePath = self::normalizeExportPath($filePath);
        $disk = Storage::disk('local');

        if ($relativePath === null || ! $disk->exists($relativePath)) {
            abort(404, '导出文件不存在或已失效');
        }

        $absolutePath = $disk->path($relativePath);

        if (! is_file($absolutePath)) {
            abort(404, '导出文件不存在或已失效');
        }

        return response()->download($absolutePath, basename($relativePath), [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
        ]);
    }

    private static function normalizeExportPath(string $filePath): ?string
    {
        $normalized = str_replace('\\', '/', trim($filePath));

        if ($normalized === '' || str_contains($normalized, '..') || str_starts_with($normalized, '/')) {
            return null;
        }

        if (! str_starts_with($normalized, DataRequestService::EXPORT_DIRECTORY.'/')) {
            return null;
        }

        return $normalized;
    }
}
