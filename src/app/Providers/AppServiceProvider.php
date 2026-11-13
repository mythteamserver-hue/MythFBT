<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Listing;
use App\Models\User;
use App\Services\Forum\B2BMarketForumIdentity;
use App\Services\Forum\SendForumReplyNotifications;
use App\Services\Portal\PortalContent;
use B2BMarket\ForumCore\Events\ForumContentPublished;
use B2BMarket\ForumCore\Identity\ForumIdentity;
use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\Models\ForumCategory;
use B2BMarket\ForumCore\Models\ForumPost;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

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
