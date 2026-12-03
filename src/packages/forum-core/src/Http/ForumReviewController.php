<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\ForumBoardTree;
use B2BMarket\ForumCore\ForumMarkdown;
use B2BMarket\ForumCore\ForumReview;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Models\ForumBoard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ForumReviewController
{
    public function preview(Request $request, ForumAccess $access, ForumReview $review, int $reviewId): JsonResponse
    {
        $row = $review->queue()->where('reviews.id', $reviewId)->where('reviews.user_id', $access->requireMember()->id)->firstOrFail();
        $board = ForumBoard::query()->readableBy($access)->findOrFail($row->forum_board_id);
        abort_unless($access->can($board, match ($row->kind) {
            'thread' => 'create', 'reply' => 'reply', default => 'edit'
        }), 403);
        $data = $request->validate(['content' => ['nullable', 'string', 'max:20000']]);
        $content = $data['content'] ?? '';

        return response()->json(['html' => app(ForumMarkdown::class)->render($content, $board->allowsImages()), 'length' => mb_strlen($content), 'limit' => 20000]);
    }

    public function index(ForumAccess $access, ForumReview $review): View
    {
        $actor = $access->requireModerator();
        $scope = $access->moderatorBoards();
        $reviews = $review->queue()->where('reviews.status', 'pending')
            ->when($scope !== null, fn ($q) => $q->whereIn('threads.forum_board_id', $scope))
            ->oldest('reviews.updated_at')->paginate(15);
        $boards = ForumBoard::query()->when($scope !== null, fn ($q) => $q->whereIn('id', $scope))->orderBy('name')->get();

        return view('forum-core::reviews', compact('actor', 'reviews', 'boards'));
    }

    public function resolve(Request $request, ForumReview $review, ForumAccess $access, int $reviewId): RedirectResponse
    {
        $access->requireModerator();
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1'],
            'action' => ['required', Rule::in(['approve', 'reject'])], 'reason' => ['required', 'string', 'max:1000']]);
        $review->resolve($reviewId, $data['revision'], $data['action'], $data['reason']);

        return redirect()->route('forum.admin.reviews')->with('success', '審核結果已記錄。');
    }

    public function board(Request $request, ForumAccess $access, int $boardId): RedirectResponse
    {
        $actor = $access->requireModerator();
        abort_if($actor->role === ForumRole::Moderator, 403);
        $data = $request->validate(['requires_review' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:1000']]);
        DB::transaction(function () use ($boardId, $data, $actor, $request): void {
            app(ForumBoardTree::class)->lockStructure();
            $board = ForumBoard::query()->lockForUpdate()->findOrFail($boardId);
            $previous = (bool) $board->requires_review;
            $board->forceFill(['requires_review' => (bool) $data['requires_review']])->save();
            DB::table('forum_moderation_logs')->insert(['admin_id' => $actor->id, 'action' => 'review.board',
                'target_type' => 'board', 'target_id' => $boardId, 'reason' => $data['reason'],
                'metadata' => json_encode(['from' => $previous, 'to' => (bool) $data['requires_review']]),
                'ip' => $request->ip(), 'created_at' => now()]);
            app(ForumBoardTree::class)->structureChanged($actor);
        });

        return redirect()->route('forum.admin.reviews')->with('success', '版面送審設定已更新，既有送審仍須處理。');
    }

    public function submissions(ForumAccess $access, ForumReview $review): View
    {
        $member = $access->requireMember();
        $reviews = $review->queue()->where('reviews.user_id', $member->id)->latest('reviews.updated_at')->paginate(15);

        return view('forum-core::submissions', compact('reviews'));
    }

    public function update(Request $request, ForumAccess $access, ForumReview $review, int $reviewId): RedirectResponse
    {
        $access->requireMember();
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1'],
            'content' => ['required', 'string', 'max:20000'], 'title' => ['nullable', 'string', 'max:180']]);
        $review->resubmit($reviewId, $data['revision'], $data['content'], $data['title'] ?? null);

        return redirect()->route('forum.member.submissions')->with('success', '已重新送審。');
    }

    public function withdraw(Request $request, ForumReview $review, ForumAccess $access, int $reviewId): RedirectResponse
    {
        $access->requireMember();
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $review->resolve($reviewId, $data['revision'], 'withdraw', '作者撤回');

        return redirect()->route('forum.member.submissions')->with('success', '已撤回送審。');
    }
}
