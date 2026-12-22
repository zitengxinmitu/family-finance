<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notification\Models\HelpArticle;
use App\Modules\Notification\Services\HelpArticleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HelpController extends Controller
{
    public function index(Request $request): View
    {
        $category = trim((string) $request->query('category', ''));
        $keyword = trim((string) $request->query('q', ''));

        $query = HelpArticleService::publishedQuery();

        if ($category !== '') {
            $query->where('category', $category);
        }

        if ($keyword !== '') {
            $query->where(function (Builder $inner) use ($keyword) {
                $inner->where('title', 'like', '%'.$keyword.'%')
                    ->orWhere('content', 'like', '%'.$keyword.'%');
            });
        }

        $articles = $query->paginate(10)->withQueryString();

        return view('portal.help.index', [
            'articles' => $articles,
            'categories' => HelpArticleService::categories(),
            'category' => $category,
            'keyword' => $keyword,
        ]);
    }

    public function show(HelpArticle $article): View
    {
        if (! $article->isPublished()) {
            abort(404);
        }

        return view('portal.help.show', [
            'article' => $article,
        ]);
    }
}
