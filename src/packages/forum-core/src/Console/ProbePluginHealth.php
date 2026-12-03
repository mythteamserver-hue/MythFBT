<?php

namespace B2BMarket\ForumCore\Console;

use B2BMarket\ForumCore\Plugins\PluginHealth;
use B2BMarket\ForumCore\Plugins\PluginHealthCheck;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use Illuminate\Console\Command;
use Throwable;

class ProbePluginHealth extends Command
{
    protected $signature = 'forum:plugin-probe {plugin}';

    protected $description = '單一插件自檢子行程';

    protected $hidden = true;

    public function handle(PluginRegistry $plugins): int
    {
        try {
            $enabled = $plugins->enabledPlugin($this->argument('plugin'), PluginHealthCheck::class);
            $result = $enabled ? PluginHealth::validate($enabled[0]->health($enabled[1])) : ['status' => 'unknown', 'detail' => '插件未啟用或不支援自檢'];
        } catch (Throwable) {
            $result = ['status' => 'fail', 'detail' => '插件自檢執行失敗'];
        }
        $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
