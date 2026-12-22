<?php

namespace App\Modules\Ledger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Http\Requests\UploadRequest;
use App\Modules\Ledger\Models\File;
use App\Modules\Ledger\Services\LedgerService;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class UploadController extends Controller
{
    public function store(UploadRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $family = Family::query()->findOrFail((int) $data['family_id']);
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('upload', $family);

        $uploaded = $request->file('file');
        $disk = (string) config('filesystems.default', 'local');
        $path = $uploaded->store("families/{$family->id}/uploads", $disk);

        if ($path === false) {
            throw new BusinessException(ApiResponse::CODE_SERVER_ERROR, '文件保存失败', 500);
        }

        try {
            $file = File::create([
                'family_id' => $family->id,
                'user_id' => $user->id,
                'disk' => $disk,
                'path' => $path,
                'mime' => $uploaded->getMimeType() ?: 'application/octet-stream',
                'size' => (int) $uploaded->getSize(),
                'original_name' => $this->sanitizeOriginalName($uploaded->getClientOriginalName()),
            ]);
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }

        return ApiResponse::success(LedgerService::presentFile($file), 'ok', 201);
    }

    public function download(Request $request, Family $family, File $file): StreamedResponse
    {
        $user = $request->user();

        FamilyAccess::memberOrFail((int) $user->id, $family);

        if ((int) $file->family_id !== (int) $family->id) {
            throw new BusinessException(ApiResponse::CODE_NOT_FOUND, '文件不存在', 404);
        }

        Gate::authorize('view', $family);

        $disk = Storage::disk($file->disk);
        if (! $disk->exists($file->path)) {
            throw new BusinessException(ApiResponse::CODE_NOT_FOUND, '文件不存在', 404);
        }

        return $disk->download($file->path, $file->original_name);
    }

    private function sanitizeOriginalName(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name);

        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'file';
        }

        return mb_substr($name, 0, 255);
    }
}
