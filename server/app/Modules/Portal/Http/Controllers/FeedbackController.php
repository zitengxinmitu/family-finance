<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notification\Models\Feedback;
use App\Modules\Notification\Services\FeedbackService;
use App\Modules\Portal\Http\Requests\StoreFeedbackRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class FeedbackController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::guard('web')->user();
        $feedbacks = Feedback::query()
            ->with('repliedByAdmin')
            ->where('user_id', (int) $user->id)
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('portal.feedback.index', [
            'feedbacks' => $feedbacks,
        ]);
    }

    public function store(StoreFeedbackRequest $request): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FeedbackService::submit($user, $request->validated());

        return redirect()
            ->route('portal.feedback.index')
            ->with('success', '反馈已提交，我们会尽快处理');
    }
}
