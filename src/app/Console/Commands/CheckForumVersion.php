<?php

namespace App\Console\Commands;

use App\Services\Forum\ForumVersion;
use Illuminate\Console\Command;

class CheckForumVersion extends Command
{
    protected $signature = 'forum:check-version {--force : 忽略六小時檢查間隔}';

    protected $description = '唯讀檢查已設定 GitHub 專案的最新正式發布版本';

    public function handle(ForumVersion $version): int
    {
        $state = $version->refresh((bool) $this->option('force'));
        $this->info('版本檢查：'.$state['status']);

        return $state['status'] === 'error' ? self::FAILURE : self::SUCCESS;
    }
}
