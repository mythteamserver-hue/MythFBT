<?php

namespace B2BMarket\ForumCore\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PrivateForumResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        foreach (['threadId', 'postId', 'boardId', 'categoryId', 'reportId', 'reviewId'] as $parameter) {
            $id = $request->route($parameter);
            abort_if($id !== null && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false, 404);
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
