# 本地網站開發

下列是新開發環境指引；不是在既有正式站執行重建資料的命令。本次文件整理沒有安裝依賴、啟動服務或執行 migration。

## 1. 環境與原始碼

使用 Git、PowerShell 7、Composer 2、Node/npm 及相容 PHP。`src/composer.json` 宣告 PHP ^8.3、Laravel ^13.17，實際版本以 composer.lock 為準；本機曾確認 PHP 8.5.12，容器 Dockerfile 為 PHP 8.4。使用 `composer check-platform-reqs` 確認完整依賴與擴充，不只檢查 php --version。

套件需要 mbstring、XML、intl 等依賴；Workbench/隔離測試需要 PDO SQLite，圖片測試另需 GD。現有正式 app Dockerfile 有 PDO PostgreSQL、GD，但不能據此假設也有 PDO SQLite。

從儲存庫根目錄：

```powershell
Set-Location src
composer install --no-interaction
composer check-platform-reqs
npm ci --ignore-scripts
npm run build:forum-editor
```

這些命令會下載/寫入本機依賴；只在操作者明確建立開發環境時執行，不在受限本地 AI 任務中自動執行。不要使用 composer setup 對現有站點初始化，該 script 包含 key/migration 等副作用。

## 2. 先使用隔離 Workbench

由 `src` 執行：

```powershell
& ./packages/forum-core/workbench/Start-ForumWorkbench.ps1
```

入口 `http://127.0.0.1:8014/forum`。啟動腳本會在測試站內建立專用金鑰、SQLite 資料庫、執行測試站 migration/示範 seed，並開啟 loopback PHP 服務。請先確認 8014 未被使用；不調整為 0.0.0.0，不使用真實會員或正式資料。

此站用示範身分及特定範例插件，適合核心閱讀/發文流程；宿主的 Shop、個人頁等整合不能全部用 Workbench 驗收。

核心 path repository 使用 symlink=false；修改核心後，依核心 README 以 `composer reinstall b2bmarket/forum-core --no-scripts --no-interaction` 同步 vendor 副本。若需 Workbench 使用更新後的編輯器資產，亦需在 build 後同步；原始碼修改未同步時不應判定新版已生效。

## 3. 宿主 PostgreSQL／Redis 開發

根 `.env.example` 是 Compose 參數；`src/.env.example` 是 Laravel 框架範例。兩者用途不同，後者預設 SQLite，不能直接當 PostgreSQL 宿主設定。

在獨立新開發副本複製範例，切勿覆蓋既有 .env。填入各自產生的本機密碼，根 Compose 使用 `APP_PORT=8013`；Laravel 連線採 DB_HOST=postgres、DB_PORT=5432、DB_CONNECTION=pgsql、與 Compose 相同的 database/user/password，Redis 採 REDIS_HOST=redis 及相同密碼。APP_KEY 在新站個別產生，不複製正式站金鑰。

Docker Compose 啟動、宿主 migration 與 seed 屬另一個明確授權的環境初始化步驟；先確認使用專用 Compose project／資料卷，不從本機 AI 自動觸發。資料服務保持內部網路，禁止為方便測試而公開 PostgreSQL／Redis。

## 4. 檢查與測試

在根目錄驗證交接工具：

```powershell
pwsh -NoProfile -File tools/ai/tests/Handoff.Tests.ps1 -Group All
pwsh -NoProfile -File tools/ai/Handoff.ps1 -Action Status
git diff --check
```

在 `src`、必要擴充及 vendor 已存在的隔離開發環境執行：

```powershell
php artisan route:list --path=forum
php artisan test --compact --filter=ForumPublicReadTest
```

`phpunit.xml` 使用 SQLite :memory:，但執行前仍要確認 APP_ENV/DB_URL 等沒有覆寫到正式連線。缺 PDO SQLite/GD 等條件時記錄未驗證，不偷偷換正式資料庫。migration status 僅在已初始化且確認是開發資料庫的環境查詢。

2026-12-04 首次來源提交前，已在既有 PHP 8.4.26/GD 容器、SQLite :memory: 重跑完整 PHPUnit：146 項、1545 assertions 通過，另完成編輯器建置。這不等於已在乾淨新機器完成 clone 到啟動的 end-to-end 重建；詳細紀錄見 [發布檢查表](../releases/github-preparation.md)。

## 5. 對應文件

- [本地模型操作](local-ai.md)、[實際除錯紀錄](local-ai-history.md)、[交接操作](handoff.md)。
- [插件開發](../plugins/README.md)、[安裝發行版](../../release/安裝說明.md)。
