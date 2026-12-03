<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Listing;
use App\Models\User;
use App\Services\Community\AwardForumExperience;
use App\Services\Community\MemberCards;
use App\Services\Forum\B2BMarketForumIdentity;
use App\Services\Forum\SendForumReplyNotifications;
use App\Services\Portal\PortalContent;
use B2BMarket\ForumCore\Events\ForumContentPublished;
use B2BMarket\ForumCore\Events\ForumPermissionsChanged;
use B2BMarket\ForumCore\Identity\ForumIdentity;
use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\Models\ForumCategory;
use B2BMarket\ForumCore\Models\ForumPost;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(ForumIdentity::class, B2BMarketForumIdentity::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(ForumContentPublished::class, SendForumReplyNotifications::class);
        Event::listen(ForumContentPublished::class, AwardForumExperience::class);
        View::composer('forum-core::thread', function ($view): void {
            $ids = $view->getData()['posts']->getCollection()->pluck('user_id')->filter()->unique()->all();
            $view->with('authorCards', app(MemberCards::class)->cards($ids));
        });
        Event::listen(ForumPermissionsChanged::class, static fn () => Cache::forever('portal:forum:revision', (string) Str::uuid()));

        foreach ([
            'forum' => [ForumBoard::class, ForumCategory::class, ForumPost::class, ForumThread::class],
            'market' => [Listing::class, Category::class],
            'members' => [User::class],
        ] as $group => $models) {
            foreach ($models as $model) {
                $invalidate = static fn (Model $record) => PortalContent::invalidate($group, $record);
                $model::saved(static function (Model $record) use ($group, $invalidate): void {
                    if ($group !== 'members' || $record->wasRecentlyCreated || $record->wasChanged('status')) {
                        $invalidate($record);
                    }
                });
                $model::deleted($invalidate);
            }
        }
    }
}
