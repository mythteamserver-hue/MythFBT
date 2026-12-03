<?php

use App\Services\Forum\ForumInstaller;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('forum:check-version')->everySixHours()->withoutOverlapping();
Schedule::command('forum:plugins:check')->hourly()->withoutOverlapping();

Artisan::command('forum:install', function (ForumInstaller $installer): int {
    if (! $installer->pending()) {
        $this->error('目前沒有待完成的論壇安裝。');

        return 1;
    }

    $installer->complete([
        'install_token' => $this->secret('安裝代碼'),
        'name' => $this->ask('管理員名稱'),
        'email' => $this->ask('電子郵件'),
        'password' => $this->secret('管理員密碼'),
    ]);
    $this->info('論壇安裝完成。');

    return 0;
})->purpose('建立獨立論壇的第一位管理員');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
