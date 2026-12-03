<?php

namespace B2BMarket\ForumCore;

use B2BMarket\ForumCore\Events\ForumPermissionsChanged;
use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Models\ForumBoard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ForumPermissions
{
    public const ABILITIES = ['view' => '閱讀', 'create' => '發表主題', 'reply' => '回覆', 'edit' => '編輯／刪除本人內容', 'react' => '反應', 'subscribe' => '追蹤', 'report' => '檢舉'];

    public function __construct(private Request $request) {}

    public function context(?ForumActor $member): array
    {
        $key = 'forum.permissions.'.($member?->id ?? 'guest');
        if ($this->request->attributes->has($key)) {
            return $this->request->attributes->get($key);
        }
        $assigned = $member ? DB::table('forum_group_members')->where('user_id', $member->id)->value('forum_group_id') : null;
        $group = DB::table('forum_groups')->when($assigned !== null, fn ($q) => $q->where('id', $assigned), fn ($q) => $q->where('slug', $member ? 'member' : 'guest'))->first();
        $context = ['id' => $group?->id, 'active' => (bool) $group?->is_active, 'permissions' => $group ? json_decode($group->permissions, true, flags: JSON_THROW_ON_ERROR) : []];
        $this->request->attributes->set($key, $context);

        return $context;
    }

    public function scopeRead(Builder $query, ?ForumActor $member, array $ages = ['none']): void
    {
        $query->whereIn($query->qualifyColumn('id'), $this->readableIds($member, $ages));
    }

    public function readableIds(?ForumActor $member, array $ages): array
    {
        $group = $this->context($member);
        $key = 'forum.permissions.readable.'.($group['id'] ?? 'none').'.'.implode('-', $ages).'.'.($member ? 'member' : 'guest');
        if (! $this->request->attributes->has($key)) {
            $tree = app(ForumBoardTree::class);
            $roles = $member ? ['guest', 'member'] : ['guest'];
            $ids = $group['active'] ? $tree->graph()->filter(fn ($board) => $tree->structurallyReadable($board->id, $roles, $ages)
                && ($this->effective($board->id, $group)['view'] ?? false))->keys()->map('intval')->all() : [];
            $this->request->attributes->set($key, $ids);
        }

        return $this->request->attributes->get($key);
    }

    public function effective(int $board, array $group): array
    {
        $key = 'forum.permissions.board.'.$group['id'];
        if (! $this->request->attributes->has($key)) {
            $this->request->attributes->set($key, DB::table('forum_board_permissions')->where('forum_group_id', $group['id'])->pluck('permissions', 'forum_board_id')->map(fn ($p) => json_decode($p, true, flags: JSON_THROW_ON_ERROR))->all());
        }

        return app(ForumBoardTree::class)->flags($board, $group['permissions'], $this->request->attributes->get($key));
    }

    public function allowed(ForumBoard $board, string $ability, ?ForumActor $member): bool
    {
        if (! isset(self::ABILITIES[$ability]) || ($member === null && $ability !== 'view')) {
            return false;
        }
        $group = $this->context($member);
        if (! $group['active'] || ! app(ForumBoardTree::class)->structurallyReadable($board->id, $member ? ['guest', 'member'] : ['guest'])) {
            return false;
        }
        $permissions = $this->effective($board->id, $group);

        return (bool) ($permissions['view'] ?? false) && (bool) ($permissions[$ability] ?? false)
            && (! in_array($ability, ['create', 'reply', 'edit'], true) || ! $board->is_read_only);
    }

    public function moderatorBoards(ForumActor $actor): ?array
    {
        abort_unless(in_array($actor->role, [ForumRole::Moderator, ForumRole::Admin, ForumRole::SuperAdmin], true), 403);
        if ($actor->role !== ForumRole::Moderator) {
            return null;
        }
        $scope = DB::table('forum_moderator_scopes')->where('admin_id', $actor->id)->first();
        if ($scope === null || $scope->all_boards) {
            return null;
        }

        $boards = DB::table('forum_board_moderators')->where('admin_id', $actor->id)->pluck('forum_board_id')->map('intval')->all();
        if ($scope->include_descendants) {
            $boards = array_merge($boards, ...array_map(fn ($id) => app(ForumBoardTree::class)->descendants($id), $boards));
        }

        return array_values(array_unique($boards));
    }

    public function scopeReports(Query $query, ForumActor $actor, string $alias = 'forum_reports'): void
    {
        $boards = $this->moderatorBoards($actor);
        if ($boards === null) {
            return;
        }
        $query->whereExists(function (Query $q) use ($boards, $alias): void {
            $q->selectRaw('1')->from('forum_threads as reported_thread')->whereIn('reported_thread.forum_board_id', $boards)
                ->where(function (Query $target) use ($alias): void {
                    $target->where(fn (Query $thread) => $thread->where($alias.'.reportable_type', 'thread')->whereColumn($alias.'.reportable_id', 'reported_thread.id'))
                        ->orWhere(fn (Query $post) => $post->where($alias.'.reportable_type', 'post')->whereExists(fn (Query $p) => $p->selectRaw('1')->from('forum_posts as reported_post')->whereColumn('reported_post.id', $alias.'.reportable_id')->whereColumn('reported_post.thread_id', 'reported_thread.id')));
                });
        });
    }

    public function sameAudience(int $source, int $destination): bool
    {
        $tree = app(ForumBoardTree::class);
        if ($tree->safety($source) !== $tree->safety($destination)) {
            return false;
        }
        $overrides = DB::table('forum_board_permissions')->get()->groupBy('forum_group_id');
        foreach (DB::table('forum_groups')->orderBy('id')->lockForUpdate()->get() as $group) {
            $base = json_decode($group->permissions, true, flags: JSON_THROW_ON_ERROR);
            $flags = ($overrides[$group->id] ?? collect())->mapWithKeys(fn ($row) => [$row->forum_board_id => json_decode($row->permissions, true, flags: JSON_THROW_ON_ERROR)])->all();
            if ($tree->flags($source, $base, $flags)['view'] !== $tree->flags($destination, $base, $flags)['view']) {
                return false;
            }
        }

        return true;
    }

    public function saveGroup(?int $id, array $data, ForumActor $actor, string $reason): int
    {
        return $this->change($actor, 'permissions.group', $id ?? 0, $reason, function () use ($id, $data): array {
            $old = $id ? DB::table('forum_groups')->where('id', $id)->lockForUpdate()->firstOrFail() : null;
            if ($old && (int) $old->revision !== (int) $data['revision']) {
                $this->conflict();
            }
            $flags = array_map(fn ($value) => (bool) $value, $data['permissions']);
            if (($old?->slug ?? $data['slug']) === 'guest' && array_filter(array_diff_key($flags, ['view' => true]))) {
                throw ValidationException::withMessages(['permissions' => '訪客只能設定閱讀權限。']);
            }
            $values = ['name' => $data['name'], 'slug' => $old?->is_system ? $old->slug : $data['slug'], 'is_active' => (bool) $data['is_active'], 'permissions' => json_encode($flags), 'revision' => ($old?->revision ?? 0) + 1, 'updated_at' => now()];
            if ($old) {
                DB::table('forum_groups')->where('id', $id)->update($values);
            } else {
                $id = DB::table('forum_groups')->insertGetId($values + ['created_at' => now()]);
            }

            return ['id' => $id, 'previous' => (array) $old, 'settings' => $values];
        });
    }

    public function assignMember(int $user, ?int $group, ForumActor $actor, string $reason): int
    {
        return $this->change($actor, 'permissions.member', $user, $reason, function () use ($user, $group): array {
            DB::table(config('forum.tables.members'))->where('id', $user)->lockForUpdate()->firstOrFail();
            $previous = DB::table('forum_group_members')->where('user_id', $user)->value('forum_group_id');
            if ($group !== null) {
                $target = DB::table('forum_groups')->where('id', $group)->firstOrFail();
                abort_if($target->slug === 'guest', 422, '會員不能指派為訪客群組。');
                DB::table('forum_group_members')->updateOrInsert(['user_id' => $user], ['forum_group_id' => $group, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('forum_group_members')->where('user_id', $user)->delete();
            }

            return ['id' => $user, 'previous' => $previous, 'group_id' => $group];
        });
    }

    public function saveBoard(int $board, int $group, ?array $flags, int $revision, ForumActor $actor, string $reason): int
    {
        return $this->change($actor, 'permissions.board', $board, $reason, function () use ($board, $group, $flags, $revision): array {
            $target = DB::table('forum_boards')->where('id', $board)->lockForUpdate()->firstOrFail();
            if ((int) $target->permissions_revision !== $revision) {
                $this->conflict();
            }
            $g = DB::table('forum_groups')->where('id', $group)->firstOrFail();
            if ($g->slug === 'guest' && $flags !== null && array_filter(array_diff_key($flags, ['view' => true]))) {
                throw ValidationException::withMessages(['permissions' => '訪客只能設定閱讀權限。']);
            }
            $key = ['forum_board_id' => $board, 'forum_group_id' => $group];
            $previous = DB::table('forum_board_permissions')->where($key)->first();
            if ($flags === null) {
                DB::table('forum_board_permissions')->where($key)->delete();
            } else {
                DB::table('forum_board_permissions')->updateOrInsert($key, ['permissions' => json_encode(array_map(fn ($v) => (bool) $v, $flags)), 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('forum_boards')->where('id', $board)->increment('permissions_revision');

            return ['id' => $board, 'group_id' => $group, 'previous' => (array) $previous, 'permissions' => $flags];
        });
    }

    public function saveModerator(int $admin, bool $all, array $boards, ForumActor $actor, string $reason, bool $includeDescendants = false): int
    {
        return $this->change($actor, 'permissions.moderator', $admin, $reason, function () use ($admin, $all, $boards, $includeDescendants): array {
            DB::table(config('forum.tables.administrators'))->where('id', $admin)->lockForUpdate()->firstOrFail();
            $previous = ['scope' => DB::table('forum_moderator_scopes')->where('admin_id', $admin)->first(), 'boards' => DB::table('forum_board_moderators')->where('admin_id', $admin)->pluck('forum_board_id')->all()];
            DB::table('forum_moderator_scopes')->updateOrInsert(['admin_id' => $admin], ['all_boards' => $all, 'include_descendants' => $includeDescendants, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('forum_board_moderators')->where('admin_id', $admin)->delete();
            foreach ($all ? [] : array_unique($boards) as $board) {
                DB::table('forum_board_moderators')->insert(['admin_id' => $admin, 'forum_board_id' => $board]);
            }

            return ['id' => $admin, 'previous' => $previous, 'all_boards' => $all, 'include_descendants' => $includeDescendants, 'boards' => $boards];
        });
    }

    private function change(ForumActor $actor, string $action, int $target, string $reason, callable $save): int
    {
        abort_unless($actor->role === ForumRole::SuperAdmin, 403);

        return DB::transaction(function () use ($actor, $action, $target, $reason, $save): int {
            $metadata = $save();
            DB::table('forum_moderation_logs')->insert(['admin_id' => $actor->id, 'action' => $action, 'target_type' => 'permissions', 'target_id' => $metadata['id'] ?? $target, 'reason' => $reason, 'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'ip' => $this->request->ip(), 'created_at' => now()]);
            foreach (array_keys($this->request->attributes->all()) as $key) {
                if (str_starts_with($key, 'forum.permissions.')) {
                    $this->request->attributes->remove($key);
                }
            }
            event(new ForumPermissionsChanged);

            return $metadata['id'] ?? $target;
        });
    }

    private function conflict(): never
    {
        throw ValidationException::withMessages(['revision' => '權限已被更新，請重新載入頁面後再操作。']);
    }
}
