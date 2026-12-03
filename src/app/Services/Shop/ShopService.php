<?php

namespace App\Services\Shop;

use App\Models\Listing;
use App\Models\SellerProfile;
use App\Models\User;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Plugins\PluginAccess;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShopService
{
    public function __construct(private ForumAccess $access, private PluginAccess $permissions) {}

    public function actor(bool $admin = false): ForumActor
    {
        $actor = $admin ? $this->access->requireModerator() : $this->access->requireMember();
        abort_unless($this->permissions->allows(ShopPlugin::ID, $admin ? 'review' : 'manage', $actor), 403);

        return $actor;
    }

    public function limit(string $key, int $maximum, int $seconds): void
    {
        $limiter = new RateLimiter(Cache::store(config('forum.rate_limit_store')));
        if ($limiter->increment('shop:'.$key, $seconds) > $maximum) {
            abort(429, '操作過於頻繁，請稍後再試。', ['Retry-After' => (string) $limiter->availableIn('shop:'.$key)]);
        }
    }

    public function publicShops(): Builder
    {
        return SellerProfile::query()->where('status', 'approved')->whereHas('user', fn ($query) => $query->where('status', 'active'));
    }

    public function publicListings(int $userId): Builder
    {
        return Listing::query()->where('user_id', $userId)->where('status', 'published')->where('published_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('category_id')->orWhereHas('category', fn ($category) => $category->where('is_active', true)));
    }

    public function save(array $input): SellerProfile
    {
        $actor = $this->actor();
        $this->limit('apply:'.$actor->id, 5, 600);
        try {
            return DB::transaction(function () use ($actor, $input): SellerProfile {
                User::whereKey($actor->id)->where('status', 'active')->lockForUpdate()->firstOrFail();
                $shop = SellerProfile::where('user_id', $actor->id)->lockForUpdate()->first();
                abort_if($shop?->status === 'suspended', 403, '店鋪已停權，請聯絡管理員。');
                $data = Validator::make($input, [
                    'shop_name' => ['required', 'string', 'max:100'], 'content' => ['required', 'string', 'max:20000'],
                    'revision' => ['required', 'integer', 'min:0'],
                    'shop_slug' => $shop ? ['prohibited'] : ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', Rule::unique('seller_profiles', 'shop_slug')],
                    'user_id' => ['prohibited'], 'status' => ['prohibited'], 'shop_id' => ['prohibited'],
                    'seller_type' => ['prohibited'], 'verified_at' => ['prohibited'], 'reviewed_by' => ['prohibited'],
                ])->validated();
                abort_unless((int) $data['revision'] === ($shop?->revision ?? 0), 409, '店鋪資料已更新，請重新載入。');
                $shop ??= new SellerProfile(['user_id' => $actor->id, 'shop_slug' => $data['shop_slug'], 'seller_type' => 'individual']);
                $shop->forceFill(['shop_name' => $data['shop_name'], 'description' => $data['content'], 'status' => 'pending',
                    'revision' => ($shop->revision ?? 0) + 1, 'verified_at' => null])->save();

                return $shop;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['shop_slug' => '店鋪網址已被使用，請重新載入後選擇其他名稱。']);
        }
    }

    public function review(SellerProfile $shop, array $input, ?string $ip): void
    {
        $actor = $this->actor(true);
        $this->limit('review:'.$actor->id, 30, 60);
        $data = Validator::make($input, ['action' => ['required', Rule::in(['approve', 'reject', 'suspend'])],
            'revision' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'max:1000']])->validated();
        DB::transaction(function () use ($shop, $data, $actor, $ip): void {
            $locked = SellerProfile::whereKey($shop->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->revision === (int) $data['revision'], 409, '店鋪資料已更新，請重新載入。');
            $from = match ($data['action']) {
                'approve' => ['pending', 'suspended'], 'reject' => ['pending'], 'suspend' => ['approved']
            };
            abort_unless(in_array($locked->status, $from, true), 409, '目前狀態不適用此操作。');
            if ($data['action'] === 'approve') {
                User::whereKey($locked->user_id)->where('status', 'active')->firstOrFail();
            }
            $status = match ($data['action']) {
                'approve' => 'approved', 'reject' => 'rejected', 'suspend' => 'suspended'
            };
            $previous = $locked->status;
            $locked->forceFill(['status' => $status, 'review_reason' => $data['reason'], 'reviewed_by' => $actor->id, 'reviewed_at' => now(),
                'verified_at' => $status === 'approved' ? now() : null, 'revision' => $locked->revision + 1])->save();
            DB::table('forum_moderation_logs')->insert(['admin_id' => $actor->id, 'action' => 'shop.'.$data['action'], 'target_type' => 'seller_profile',
                'target_id' => $locked->id, 'reason' => $data['reason'], 'metadata' => json_encode(['from' => $previous, 'to' => $status, 'revision' => $locked->revision]), 'ip' => $ip, 'created_at' => now()]);
        });
    }

    public static function statusLabel(string $status): string
    {
        return ['pending' => '待審核', 'approved' => '已公開', 'rejected' => '未通過', 'suspended' => '已停權'][$status] ?? '待管理員確認';
    }
}
