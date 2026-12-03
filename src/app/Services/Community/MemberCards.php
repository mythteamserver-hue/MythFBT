<?php

namespace App\Services\Community;

use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Plugins\PluginAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class MemberCards
{
    public const DEFAULTS = ['enabled' => true, 'auto_exp' => true, 'hp_default' => 100, 'mp_default' => 100, 'exp_per_level' => 100,
        'thread_exp' => 10, 'reply_exp' => 2, 'daily_cap' => 50, 'show_hp' => true, 'show_mp' => true, 'show_exp' => true,
        'hp_color' => '#ce4055', 'mp_color' => '#3478c4', 'exp_color' => '#8055ba'];

    public function actor(bool $super = false): ForumActor
    {
        $actor = app(ForumAccess::class)->requireModerator();
        abort_unless(MemberCardsPlugin::enabled(), 404);
        abort_unless(app(PluginAccess::class)->allows(MemberCardsPlugin::ID, 'manage', $actor), 403);
        abort_unless(in_array($actor->role, $super ? [ForumRole::SuperAdmin] : [ForumRole::Admin, ForumRole::SuperAdmin], true), 403);

        return $actor;
    }

    public function state(): array
    {
        $row = DB::table('forum_settings')->where('key', 'member_cards')->first();

        return ['settings' => array_replace(self::DEFAULTS, $row ? json_decode($row->value, true, flags: JSON_THROW_ON_ERROR) : []), 'revision' => (int) ($row?->revision ?? 0)];
    }

    public function settings(array $input, ?string $ip): void
    {
        $actor = $this->actor(true);
        $rules = ['revision' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'max:1000']];
        foreach (self::DEFAULTS as $key => $value) {
            $rules[$key] = is_bool($value) ? ['required', 'boolean'] : (is_int($value)
                ? ['required', 'integer', 'min:'.(in_array($key, ['thread_exp', 'reply_exp', 'daily_cap'], true) ? 0 : 1), 'max:1000000']
                : ['required', 'regex:/^#[0-9a-fA-F]{6}$/D']);
        }
        $data = Validator::make($input, $rules)->validated();
        DB::transaction(function () use ($data, $actor, $ip): void {
            DB::table('forum_settings')->insertOrIgnore(['key' => 'member_cards', 'value' => '{}', 'revision' => 0, 'updated_at' => now()]);
            $row = DB::table('forum_settings')->where('key', 'member_cards')->lockForUpdate()->first();
            abort_unless((int) $row->revision === (int) $data['revision'], 409, '設定已更新，請重新載入。');
            $settings = array_intersect_key($data, self::DEFAULTS);
            foreach (self::DEFAULTS as $key => $value) {
                $settings[$key] = is_bool($value) ? (bool) $settings[$key] : (is_int($value) ? (int) $settings[$key] : $settings[$key]);
            }
            DB::table('forum_settings')->where('key', 'member_cards')->update(['value' => json_encode($settings), 'revision' => $row->revision + 1, 'updated_by' => $actor->id, 'updated_at' => now()]);
            $this->log($actor, 'settings', 0, $data['reason'], ['settings' => $settings], $ip);
        });
    }

    public function cards(array $ids): array
    {
        if ($ids === [] || ! MemberCardsPlugin::enabled()) {
            return [];
        }
        $settings = $this->state()['settings'];
        if (! $settings['enabled']) {
            return [];
        }
        $members = DB::table('users as u')->leftJoin('user_profiles as p', 'p.user_id', '=', 'u.id')
            ->leftJoin('forum_group_members as gm', 'gm.user_id', '=', 'u.id')->leftJoin('forum_groups as g', 'g.id', '=', 'gm.forum_group_id')
            ->whereIn('u.id', array_unique($ids))->where('u.status', 'active')->get(['u.id', 'u.uuid', 'u.name as account_name', 'p.display_name', 'p.is_public', 'p.avatar_path', 'g.name as group_name']);
        $stats = DB::table('forum_member_stats')->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $decorations = DB::table('forum_member_decorations as m')->join('forum_decorations as d', 'd.id', '=', 'm.decoration_id')
            ->whereIn('m.user_id', $ids)->where('d.is_active', true)->where(fn ($q) => $q->whereNull('m.expires_at')->orWhere('m.expires_at', '>', now()))
            ->orderBy('m.sort_order')->orderBy('d.sort_order')->orderBy('d.id')->get(['m.user_id', 'd.id', 'd.name', 'd.kind', 'd.color', 'd.background', 'd.image_path', 'd.display_width', 'd.display_height', 'd.builtin_asset'])->groupBy('user_id');
        $defaultGroup = DB::table('forum_groups')->where('slug', 'member')->value('name') ?? '會員';
        $cards = [];
        foreach ($members as $member) {
            $row = $stats->get($member->id);
            $exp = (int) ($row?->exp ?? 0);
            $threshold = (int) $settings['exp_per_level'];
            $bars = [];
            foreach (['hp', 'mp', 'exp'] as $key) {
                if (! $settings['show_'.$key]) {
                    continue;
                }
                $max = $key === 'exp' ? $threshold : (int) ($row?->{$key.'_max'} ?? $settings[$key.'_default']);
                $value = $key === 'exp' ? $exp % $threshold : (int) ($row?->{$key} ?? $max);
                $bars[$key] = ['value' => max(0, min($value, $max)), 'max' => max(1, $max), 'color' => $settings[$key.'_color']];
            }
            $cards[$member->id] = ['name' => $member->is_public ? ($member->display_name ?: $member->account_name) : '會員 #'.$member->id,
                'url' => $member->is_public ? route('member.public-profile', $member->uuid) : null,
                'avatar' => $member->is_public && $member->avatar_path ? route('member.avatar', $member->uuid) : null,
                'group' => $member->group_name ?? $defaultGroup, 'level' => intdiv($exp, $threshold) + 1, 'bars' => $bars,
                'decorations' => ($decorations->get($member->id) ?? collect())->take(8)->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'kind' => $d->kind,
                    'color' => $d->color, 'background' => $d->background, 'display_width' => (int) $d->display_width, 'display_height' => (int) $d->display_height,
                    'image' => $d->image_path ? route('forum.member-card.asset', $d->id) : null, 'art' => DecorationCatalog::art($d->builtin_asset)])->all()];
        }

        return $cards;
    }

    public function stats(int $memberId, array $input, ?string $ip): void
    {
        $actor = $this->actor();
        $data = Validator::make($input, ['hp' => ['required', 'integer', 'min:0', 'lte:hp_max'], 'hp_max' => ['required', 'integer', 'between:1,1000000'],
            'mp' => ['required', 'integer', 'min:0', 'lte:mp_max'], 'mp_max' => ['required', 'integer', 'between:1,1000000'],
            'exp' => ['required', 'integer', 'between:0,1000000000'], 'revision' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'max:1000']])->validated();
        DB::transaction(function () use ($memberId, $data, $actor, $ip): void {
            DB::table('users')->where('id', $memberId)->lockForUpdate()->firstOrFail();
            $row = DB::table('forum_member_stats')->where('user_id', $memberId)->lockForUpdate()->first();
            abort_unless((int) ($row?->revision ?? 0) === (int) $data['revision'], 409, '會員數值已更新，請重新載入。');
            DB::table('forum_member_stats')->updateOrInsert(['user_id' => $memberId], array_intersect_key($data, array_flip(['hp', 'hp_max', 'mp', 'mp_max', 'exp']))
                + ['revision' => ($row?->revision ?? 0) + 1, 'created_at' => $row?->created_at ?? now(), 'updated_at' => now()]);
            $this->log($actor, 'stats', $memberId, $data['reason'], ['before' => $row, 'after' => array_diff_key($data, ['reason' => 0])], $ip);
        });
    }

    public function decoration(?int $id, array $input, ?string $ip): void
    {
        $actor = $this->actor(true);
        $data = Validator::make($input, ['name' => ['required', 'string', 'max:80'], 'kind' => ['required', Rule::in(['title', 'badge'])],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/D'], 'background' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'sort_order' => ['required', 'integer', 'between:-10000,10000'], 'is_active' => ['required', 'boolean'],
            'display_width' => ['sometimes', 'integer', 'between:12,256'], 'display_height' => ['sometimes', 'integer', 'between:12,128'],
            'revision' => [$id ? 'required' : 'nullable', 'integer', 'min:0'], 'image' => ['nullable', 'file', 'mimes:png,webp,gif', 'max:1024', 'dimensions:max_width=512,max_height=256'],
            'builtin_asset' => ['nullable', Rule::in(array_keys(DecorationCatalog::all()))], 'remove_image' => ['nullable', 'boolean'], 'reason' => ['required', 'string', 'max:1000']])->validated();
        if (! empty($data['builtin_asset'])) {
            abort_unless(DecorationCatalog::all()[$data['builtin_asset']]['kind'] === $data['kind'], 422, '請選擇相同類型的素材。');
            abort_if(isset($data['image']), 422, '內建素材與自訂上傳請擇一。');
        }
        $path = null;
        try {
            if (isset($data['image'])) {
                $path = $data['image']->store('forum-member-cards', 'local');
                abort_unless(is_string($path), 500);
            }
            DB::transaction(function () use ($id, $data, $path, $actor, $ip): void {
                $row = $id ? DB::table('forum_decorations')->where('id', $id)->lockForUpdate()->firstOrFail() : null;
                abort_if($row && (int) $row->revision !== (int) $data['revision'], 409, '牌子已更新，請重新載入。');
                abort_if($row && $row->kind !== $data['kind'], 422, '牌子類型建立後固定，請另外建立新牌子。');
                $fields = array_intersect_key($data, array_flip(['name', 'kind', 'color', 'background', 'sort_order', 'is_active']));
                $fields['display_width'] = $data['display_width'] ?? $row?->display_width ?? ($data['kind'] === 'badge' ? 48 : 160);
                $fields['display_height'] = $data['display_height'] ?? $row?->display_height ?? ($data['kind'] === 'badge' ? 48 : 40);
                $fields['image_path'] = $path ?? (! empty($data['remove_image']) ? null : $row?->image_path);
                $fields['builtin_asset'] = $path || ! empty($data['remove_image']) ? null : ($data['builtin_asset'] ?? (array_key_exists('builtin_asset', $data) ? null : $row?->builtin_asset));
                if ($fields['builtin_asset']) {
                    $fields['image_path'] = null;
                }
                $fields += ['revision' => $row ? $row->revision + 1 : 0, 'updated_at' => now()];
                if ($row) {
                    DB::table('forum_decorations')->where('id', $id)->update($fields);
                } else {
                    $id = DB::table('forum_decorations')->insertGetId($fields + ['created_at' => now()]);
                }
                $this->log($actor, $row ? 'decoration.update' : 'decoration.create', $id, $data['reason'], ['name' => $data['name']], $ip);
                if ($row?->image_path && $row->image_path !== $fields['image_path']) {
                    DB::afterCommit(fn () => Storage::disk('local')->delete($row->image_path));
                }
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

    public function grant(int $memberId, array $input, ?string $ip): void
    {
        $actor = $this->actor();
        $data = Validator::make($input, ['action' => ['required', Rule::in(['grant', 'revoke'])], 'decoration_id' => ['required', 'integer', 'exists:forum_decorations,id'],
            'expires_at' => ['nullable', 'date', 'after:now'], 'sort_order' => ['required', 'integer', 'between:-10000,10000'], 'reason' => ['required', 'string', 'max:1000']])->validated();
        DB::transaction(function () use ($memberId, $data, $actor, $ip): void {
            DB::table('users')->where('id', $memberId)->lockForUpdate()->firstOrFail();
            $decoration = DB::table('forum_decorations')->find($data['decoration_id']);
            if ($data['action'] === 'grant') {
                abort_unless($decoration->is_active, 422, '牌子已停用。');
                if ($decoration->kind === 'title') {
                    DB::table('forum_member_decorations')->where('user_id', $memberId)->whereIn('decoration_id', DB::table('forum_decorations')->where('kind', 'title')->select('id'))->delete();
                }
                DB::table('forum_member_decorations')->updateOrInsert(['user_id' => $memberId, 'decoration_id' => $decoration->id], ['expires_at' => $data['expires_at'] ?? null,
                    'sort_order' => $data['sort_order'], 'created_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('forum_member_decorations')->where(['user_id' => $memberId, 'decoration_id' => $decoration->id])->delete();
            }
            $this->log($actor, 'decoration.'.$data['action'], $memberId, $data['reason'], ['decoration_id' => $decoration->id], $ip);
        });
    }

    private function log(ForumActor $actor, string $action, int $target, string $reason, array $metadata, ?string $ip): void
    {
        DB::table('forum_moderation_logs')->insert(['admin_id' => $actor->id, 'action' => 'member_cards.'.$action, 'target_type' => 'member_card', 'target_id' => $target,
            'reason' => $reason, 'metadata' => json_encode($metadata), 'ip' => $ip, 'created_at' => now()]);
    }
}
