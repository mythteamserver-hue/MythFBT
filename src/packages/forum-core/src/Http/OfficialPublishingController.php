<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\OfficialPublishing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OfficialPublishingController
{
    public function create(ForumAccess $access): View
    {
        abort_if($access->requireModerator()->role === ForumRole::Moderator, 403);

        return view('forum-core::publish');
    }

    public function store(Request $request, ForumAccess $access, OfficialPublishing $publishing): RedirectResponse
    {
        abort_if($access->requireModerator()->role === ForumRole::Moderator, 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(OfficialPublishing::BOARDS))],
            'title' => ['required', 'string', 'max:180'],
            'content' => ['required', 'string', 'max:20000'],
            'version' => ['exclude_unless:type,UPDATE', 'nullable', 'string', 'max:40'],
            'release_type' => ['exclude_unless:type,UPDATE', 'nullable', Rule::in(['FEATURE', 'FIX', 'SECURITY', 'MAINTENANCE'])],
            'maintenance' => ['exclude_unless:type,ANNOUNCEMENT', 'sometimes', 'boolean'],
        ]);

        $metadata = array_filter(array_intersect_key($data, array_flip(['version', 'release_type'])));
        if ($data['type'] === 'ANNOUNCEMENT' && $request->boolean('maintenance')) {
            $metadata['maintenance'] = true;
        }
        $thread = $publishing->publish($data['type'], $data['title'], $data['content'], $metadata);

        return redirect()->route('forum.admin.show', $thread->id)->with('success', '官方文章已發布。');
    }
}
