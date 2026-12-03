<?php

namespace B2BMarket\ForumCore;

use B2BMarket\ForumCore\Events\ForumPermissionsChanged;
use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\Models\ForumCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ForumBoardTree
{
    public const MAX_DEPTH = 8;

    public function __construct(private Request $request) {}

    public function clear(): void
    {
        foreach (array_keys($this->request->attributes->all()) as $key) {
            if (str_starts_with($key, 'forum.permissions.')) {
                $this->request->attributes->remove($key);
            }
        }
    }

    public function graph(): Collection
    {
        $key = 'forum.permissions.tree';
        if (! $this->request->attributes->has($key)) {
            $this->request->attributes->set($key, DB::table('forum_boards as boards')
                ->join('forum_categories as categories', 'categories.id', '=', 'boards.forum_category_id')
                ->select('boards.*', 'categories.is_active as category_active')->orderBy('boards.sort_order')->orderBy('boards.id')->get()->keyBy('id'));
        }

        return $this->request->attributes->get($key);
    }

    /** @return list<object> Root first; invalid trees fail closed. */
    public function chain(int $id): array
    {
        $graph = $this->graph();
        $chain = [];
        $seen = [];
        do {
            if (isset($seen[$id]) || count($chain) > self::MAX_DEPTH || ! $graph->has($id)) {
                return [];
            }
            $node = $graph[$id];
            $seen[$id] = true;
            $chain[] = $node;
            $id = (int) $node->parent_id;
        } while ($id !== 0);

        return array_reverse($chain);
    }

    public function descendants(int $id): array
    {
        $children = $this->graph()->groupBy('parent_id');
        $pending = [$id];
        $seen = [];
        while ($pending !== []) {
            $current = array_pop($pending);
            if (isset($seen[$current])) {
                continue;
            }
            $seen[$current] = true;
            foreach ($children->get($current, collect()) as $child) {
                $pending[] = $child->id;
            }
        }

        return array_map('intval', array_keys($seen));
    }

    public function flags(int $id, array $base, array $overrides): array
    {
        $flags = $base;
        $view = true;
        $chain = $this->chain($id);
        foreach ($chain as $node) {
            if ($node->independent_permissions) {
                $flags = $base;
                $view = true;
            }
            $flags = $overrides[$node->id] ?? $flags;
            $view = $view && (bool) ($flags['view'] ?? false);
        }
        $flags['view'] = $chain !== [] && $view;

        return $flags;
    }

    public function structurallyReadable(int $id, array $roles, ?array $ages = null): bool
    {
        $chain = $this->chain($id);
        foreach ($chain as $node) {
            if (! $node->is_active || ! $node->category_active || ! in_array($node->minimum_role, $roles, true)
                || ($ages !== null && ! in_array($node->age_requirement, $ages, true))) {
                return false;
            }
        }

        return $chain !== [];
    }

    public function safety(int $id): array
    {
        $age = 0;
        $role = 0;
        $enabled = true;
        $chain = $this->chain($id);
        foreach ($chain as $node) {
            $age = max($age, ['none' => 0, 'declared' => 1, 'verified' => 2][$node->age_requirement] ?? 3);
            $role = max($role, ['guest' => 0, 'member' => 1, 'moderator' => 2, 'admin' => 3, 'super_admin' => 4][$node->minimum_role] ?? 5);
            $enabled = $enabled && $node->is_active && $node->category_active;
        }

        return [$age, $role, $chain !== [] && $enabled];
    }

    public function breadcrumbs(int $id, array $readable): array
    {
        return array_values(array_map(fn ($node) => ['id' => $node->id, 'name' => $node->name, 'slug' => $node->slug],
            array_filter($this->chain($id), fn ($node) => in_array($node->id, $readable, true))));
    }

    public function indexIds(array $readable): array
    {
        return array_map(fn ($row) => $row['board']->id, $this->ordered($this->graph()->only($readable), true));
    }

    public function lockStructure(): object
    {
        DB::table('forum_settings')->insertOrIgnore(['key' => 'structure', 'value' => '{}', 'revision' => 0, 'updated_at' => now()]);

        return DB::table('forum_settings')->where('key', 'structure')->lockForUpdate()->firstOrFail();
    }

    public function structureChanged(ForumActor $actor): void
    {
        DB::table('forum_settings')->where('key', 'structure')->increment('revision', 1, ['updated_by' => $actor->id, 'updated_at' => now()]);
        $this->clear();
        event(new ForumPermissionsChanged);
    }

    public function ordered(Collection $boards, bool $index = false): array
    {
        $nodes = $boards->keyBy('id');
        if ($index) {
            $nodes = $nodes->filter(fn ($board) => collect($this->chain($board->id))->every(fn ($ancestor) => (bool) $ancestor->show_on_index));
        }
        $children = $nodes->groupBy(fn ($board) => $nodes->has($board->parent_id) ? $board->parent_id : 0);
        $rows = [];
        $visit = function (int $parent, int $level, int $remaining, array $seen = []) use (&$visit, &$rows, $children, $index): void {
            foreach ($children->get($parent, collect()) as $board) {
                if (isset($seen[$board->id]) || $level > self::MAX_DEPTH || $remaining < 0) {
                    continue;
                }
                $rows[] = ['board' => $board, 'level' => $level];
                $visit($board->id, $level + 1, $index ? min($remaining, (int) $board->index_depth) - 1 : self::MAX_DEPTH, $seen + [$board->id => true]);
            }
        };
        $visit(0, 0, self::MAX_DEPTH);

        return $rows;
    }

    public function saveCategory(?int $id, array $data, ForumActor $actor): int
    {
        return $this->change($actor, 'category', $data, function () use ($id, $data): int {
            $category = $id ? ForumCategory::query()->findOrFail($id) : new ForumCategory;
            abort_if(ForumCategory::query()->where('slug', $data['slug'])->when($id !== null, fn ($q) => $q->where('id', '<>', $id))->exists(), 422, '分類識別名稱已被使用。');
            $category->forceFill(array_intersect_key($data, array_flip(['name', 'slug', 'description', 'sort_order', 'is_active'])));
            if (! $id) {
                $category->uuid = Str::uuid()->toString();
            }
            $category->save();

            return $category->id;
        });
    }

    public function saveBoard(?int $id, array $data, ForumActor $actor): int
    {
        return $this->change($actor, 'board', $data, function () use ($id, $data): int {
            $board = $id ? ForumBoard::query()->findOrFail($id) : new ForumBoard;
            abort_if(ForumBoard::query()->where('slug', $data['slug'])->when($id !== null, fn ($q) => $q->where('id', '<>', $id))->exists(), 422, '版面識別名稱已被使用。');
            abort_if($id && $board->slug !== $data['slug'], 422, '既有版面識別名稱不可更改，以保留文章網址。');
            $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;
            $descendants = $id ? $this->descendants($id) : [];
            abort_if($parentId !== null && in_array($parentId, $descendants, true), 422, '不能將版面移至自己或自己的子版面。');
            $parentChain = $parentId ? $this->chain($parentId) : [];
            if ($parentId) {
                abort_unless($parentChain !== [] && (int) end($parentChain)->forum_category_id === (int) $data['forum_category_id'], 422, '上層版面必須位於相同分類。');
            }
            $height = 0;
            foreach ($descendants as $descendant) {
                $height = max($height, count($this->chain($descendant)) - count($this->chain($id)));
            }
            abort_if(count($parentChain) + $height > self::MAX_DEPTH, 422, '階層最多支援 '.self::MAX_DEPTH.' 層子版面。');
            $board->forceFill(array_intersect_key($data, array_flip(['forum_category_id', 'name', 'slug', 'description', 'icon', 'sort_order', 'is_active', 'is_read_only', 'minimum_role', 'age_requirement', 'requires_review', 'independent_permissions', 'show_on_index', 'index_depth', 'children_layout'])));
            $board->parent_id = $parentId;
            if (! $id) {
                $board->uuid = Str::uuid()->toString();
            }
            $board->save();
            if ($descendants !== []) {
                DB::table('forum_boards')->whereIn('id', $descendants)->update(['forum_category_id' => $board->forum_category_id, 'updated_at' => now()]);
            }

            return $board->id;
        });
    }

    private function change(ForumActor $actor, string $target, array $data, callable $save): int
    {
        abort_unless($actor->role === ForumRole::SuperAdmin, 403);

        return DB::transaction(function () use ($actor, $target, $data, $save): int {
            $state = $this->lockStructure();
            abort_unless((int) $state->revision === (int) $data['revision'], 409, '版面結構已更新，請重新載入後再修改。');
            DB::table('forum_boards')->orderBy('id')->lockForUpdate()->get(['id']);
            $this->clear();
            $id = $save();
            DB::table('forum_settings')->where('key', 'structure')->update(['revision' => $state->revision + 1, 'updated_by' => $actor->id, 'updated_at' => now()]);
            DB::table('forum_moderation_logs')->insert(['admin_id' => $actor->id, 'action' => 'structure.'.$target, 'target_type' => $target, 'target_id' => $id,
                'reason' => $data['reason'], 'metadata' => json_encode(['revision' => $state->revision + 1, 'settings' => array_diff_key($data, ['reason' => true])]), 'ip' => $this->request->ip(), 'created_at' => now()]);
            $this->clear();
            event(new ForumPermissionsChanged);

            return $id;
        });
    }
}
