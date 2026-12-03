<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ForumSearchController
{
    public function __invoke(Request $request, ForumAccess $access): View
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120']]);
        $keyword = trim($data['q'] ?? '');
        $threads = null;

        if ($keyword !== '') {
            $pattern = '%'.strtr(mb_strtolower($keyword), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $threads = ForumThread::query()->publiclyVisible()->readableBy($access)->with('board')
                ->where(function (Builder $query) use ($pattern): void {
                    $query->whereRaw("lower(forum_threads.title) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereHas('posts', fn (Builder $posts) => $posts->publiclyVisible()
                            ->whereRaw("lower(forum_posts.content) LIKE ? ESCAPE '!'", [$pattern]));
                })
                ->latest('published_at')->orderByDesc('id')->simplePaginate(20)->appends(['q' => $keyword]);
        }

        return view('forum-core::search', compact('keyword', 'threads'));
    }
}
