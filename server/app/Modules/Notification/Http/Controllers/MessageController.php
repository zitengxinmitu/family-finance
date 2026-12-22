<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notification\Http\Requests\MessageIndexRequest;
use App\Modules\Notification\Models\UserMessage;
use App\Modules\Notification\Services\MessageService;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    public function index(MessageIndexRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $perPage = (int) ($data['per_page'] ?? 20);
        $page = (int) ($data['page'] ?? 1);

        $paginator = MessageService::queryForUser($user)
            ->paginate($perPage, ['*'], 'page', $page);

        $items = collect($paginator->items())
            ->map(fn (UserMessage $message) => MessageService::present($message))
            ->all();

        return ApiResponse::success([
            'items' => $items,
            'unread_count' => MessageService::unreadCount($user),
            'total' => $paginator->total(),
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'last_page' => $paginator->lastPage(),
        ]);
    }

    public function markRead(Request $request, UserMessage $message): JsonResponse
    {
        $user = $request->user();

        if (! MessageService::belongsTo($message, $user)) {
            throw new BusinessException(ApiResponse::CODE_FORBIDDEN, '无权限操作该消息', 403);
        }

        $message = MessageService::markRead($message, $user);

        return ApiResponse::success(MessageService::present($message));
    }
}
