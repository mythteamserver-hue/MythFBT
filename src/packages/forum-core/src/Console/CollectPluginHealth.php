<?php

namespace B2BMarket\ForumCore\Console;

use B2BMarket\ForumCore\Plugins\PluginHealth;
use Illuminate\Console\Command;

class CollectPluginHealth extends Command
{
    protected $signature = 'forum:plugins:check {--plugin= : 僅檢查指定插件 vendor/name}';

    protected $description = '在有逾時限制的子行程執行插件自檢並保存健康快照';

    public function handle(PluginHealth $health): int
    {
        $only = $this->option('plugin');
        if ($only !== null && preg_match('~^[a-z0-9][a-z0-9-]*/[a-z0-9][a-z0-9-]*$~D', $only) !== 1) {
            $this->error('插件識別名稱不正確。');

            return self::FAILURE;
        }
        $result = $health->collect($only);
        $this->info('已更新 '.$result['checked'].' 個插件；失敗 '.$result['failed'].' 個。');

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
