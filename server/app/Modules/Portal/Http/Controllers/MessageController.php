<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notification\Models\UserMessage;
use App\Modules\Notification\Services\MessageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class MessageController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::guard('web')->user();
        $messages = MessageService::queryForUser($user)
            ->paginate(15)
            ->withQueryString();

        return view('portal.messages.index', [
            'messages' => $messages,
            'unreadCount' => MessageService::unreadCount($user),
        ]);
    }

    public function show(Request $request, UserMessage $message): View
    {
        $user = Auth::guard('web')->user();

        if (! MessageService::belongsTo($message, $user)) {
            abort(403, '无权限查看该消息');
        }

        MessageService::markRead($message, $user);
        $message->load(['family', 'admin']);

        return view('portal.messages.show', [
            'message' => $message,
        ]);
    }

    public function read(Request $request, UserMessage $message): RedirectResponse
    {
        $user = Auth::guard('web')->user();

        if (! MessageService::belongsTo($message, $user)) {
            abort(403, '无权限操作该消息');
        }

        MessageService::markRead($message, $user);

        return redirect()
            ->route('portal.messages.index')
            ->with('success', '消息已标记为已读');
    }
}
