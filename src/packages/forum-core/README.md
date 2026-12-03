# Forum Core 開發版

B2BMarket 內的 `b2bmarket/forum-core` 是可單獨發版的 Laravel 套件。C1 以 Composer path repository 鎖定 `0.1.0-dev`。核心與宿主同一工作樹，日後可將套件發布到 Composer repository，再由宿主鎖定發行版本。C1 的套件版本與插件 API 版本分別管理。

## 宿主與資料表

- 核心擁有 `forum_*` 的 migrations、版面可見性與論壇權限規則。宿主提供 `ForumIdentity`，分別解析會員與管理員。B2BMarket 從既有 `web`、`admin` guards 解析 `users`、`admins`，只接受 active 帳號及明確對應的管理員角色。
- 所有權同時驗證身分類型與主鍵。版面角色、內容狀態及限流由後續操作的政策與服務檢查。公開路由、會員寫入及管理路由分別沿用宿主既有 middleware。管理路由置於 `/admin/forum`，沿用管理員專用 Session。
- C2 在相同 PostgreSQL 連線建立論壇資料表。B2BMarket 使用既有的 bigint `users.id`、`admins.id` 與可選的 `listings.id`。測試站使用對應的本地測試資料表。核心 migration 以宿主提供的關聯設定建立外鍵，商品關聯可由宿主選用。
- 依序建立分類、版面、主題、貼文、訂閱、反應、檢舉與審核紀錄，再補主題的末篇關聯。主題及貼文作者必須二選一。引用貼文與末篇貼文須屬同一主題。PostgreSQL 驗證外鍵、作者互斥、複合唯一鍵及回滾後重跑。
- C2 公開閱讀只顯示啟用分類、公開啟用版面及已發布可見內容。版面依唯一 slug 尋找，主題依 ID 尋找。通過可見性檢查後才導向 canonical，並安全呈現 Markdown。PostgreSQL 與 SQLite 測試都使用隔離資料庫。

## 插件介面

- 插件實作 `ForumPlugin` 並回傳 `PluginManifest`，提供唯一識別碼、套件版本、相容 API 版本約束、插件依賴與掛載點。識別碼採 `vendor/plugin-name`。版本與相容約束使用 Composer 的語意版本格式。
- 首批掛載點為 `forum.thread.sidebar` 與 `forum.admin.navigation`。主題掛載點取得已通過權限檢查的主題資料，管理掛載點繼承管理權限。C3 寫入功能完成時加入交易提交後的主題發布及回覆事件。
- C4 實作描述檔校驗、安裝／升級、啟停、設定與掛載註冊，並用版規提示插件驗收。插件程式碼由 Composer 部署。管理端操作設定與啟停，停用保留資料，插件路由與排隊工作執行前都檢查狀態。

## 啟動核心測試站

在 `B2BMarket/src` 使用已安裝的 Composer 依賴。修改核心 PHP 原始碼後，執行 `composer reinstall b2bmarket/forum-core --no-scripts --no-interaction` 重新同步本地套件副本。

```powershell
& ./packages/forum-core/workbench/Start-ForumWorkbench.ps1
```

`http://127.0.0.1:8014/` 顯示插件 API 版本及測試角色。從 `http://127.0.0.1:8014/forum` 可瀏覽示範分類、版面及主題。測試站使用獨立 SQLite 資料庫及測試身分。

C2 在測試站開放論壇閱讀，PostgreSQL 驗證使用隔離資料庫。

C3 測試站支援會員發文、引用回覆、編輯及軟刪除。從 `http://127.0.0.1:8014/admin/forum` 可審核內容或調整版面年齡限制。本機測試站使用示範身分、獨立 Session 與檔案限流，請維持 loopback 綁定。啟動腳本只會初始化測試站本身的 SQLite、金鑰及示範資料。B2BMarket 設定沿用既有 guards 並以 Redis 限流。

版面可要求登入後自我聲明，或要求宿主提供可信的年齡驗證結果。自我聲明綁定當前會員 Session。未取得讀取權限的主題回傳 404，且不會產生舊 slug 導向。年齡受限版面只渲染文字 Markdown，驗證插件排在 C4。

## 階段紀錄

C1 開工基準採操作者提供的 2026-11-13 `/status` 截圖。5 小時剩餘 52%（下午 4:34 重設），7 天剩餘 48%（11 月 16 日重設），上下文剩餘 79%。C2 已預先授權，開工前另記新的讀數。

C2 開工讀數為 5 小時剩餘 40%（下午 4:34 重設）、7 天剩餘 46%（11 月 16 日重設），上下文剩餘 75%。

C3 開工讀數為 5 小時剩餘 100%（晚上 8:52 重設）、7 天剩餘 100%（11 月 20 日重設），上下文剩餘 65%。

## C4 插件開發版

- 用 Composer 部署套件，將插件類別加到宿主的 `forum.plugins`。構造函式保持無副作用。插件自己的 Laravel migrations 隨程式碼部署執行，後台安裝管理插件版本與啟用狀態。
- 超級管理員可從 `/admin/plugins` 安裝、設定、啟用、停用、升級及移除安裝紀錄。升級保留設定並停用插件，重新啟用前會檢查核心版本及已啟用的依賴。移除安裝紀錄會清除該筆設定，插件自有資料表和操作紀錄由部署端另行管理。
- `ThreadSidebarPlugin` 僅在主題可見性通過後取得主題，回傳文字由 Blade 跳脫。`AdminNavigationPlugin` 將管理區連結指向啟用插件的公開資訊頁。`PluginPage` 的入口是 `/forum-plugins/{vendor}/{name}`，適合公開資訊。外部插件若另加路由或排隊工作，可用 `PluginRegistry::enabledPlugin()` 每次查驗啟用狀態，再執行自己的身分與資源授權。
- `AdultVerificationProvider` 回傳已驗證、失敗或撤銷。宿主只指定一個插件識別碼；指定的插件停用或失效時，已驗證版面會拒絕存取。開發站使用模擬插件，結果設定只用來測試固定示範帳號。
- `packages/forum-board-rules` 是獨立 Composer 範例。到插件管理安裝 `b2bmarket/board-rules`，設定版面 slug 為 `general` 與版規提示後啟用，可到示範主題驗證顯示。

C4 開工讀數為 5 小時剩餘 74%（晚上 8:52 重設）、7 天剩餘 96%（11 月 20 日重設），上下文剩餘 57%。

## I1 B2BMarket 整合

B2BMarket 在 `127.0.0.1:8013` 提供 `/forum`、`/admin/forum` 與 `/admin/plugins`。會員和管理員沿用既有登入及 Session，插件管理限超級管理員。部署時先執行 migration，再以 `php artisan db:seed --class=ForumFoundationSeeder --force` 建立預設分類和版面。可用 `FORUM_ENABLED=false` 暫停掛載論壇路由，若已快取設定和路由，須重新建立快取。

預設版面包含唯讀的官方公告與系統更新，發布流程在 I2 接上。開發站的示範帳號與模擬插件維持在獨立測試站。B2BMarket 的插件清單由宿主設定，初始為空。

I1 開工讀數為 5 小時剩餘 53%（晚上 8:52 重設）、7 天剩餘 93%（11 月 20 日重設），上下文剩餘 53%。

## I2 官方發布與 Portal

管理員可到 `/admin/forum/publish` 發布公告、更新及維護公告。文章正文儲存在論壇首篇貼文，公開列表與首頁以同一條主題網址呈現。已發布內容可從論壇審核頁隱藏或恢復。

Portal 資料分為論壇、商品與會員統計，沿用宿主快取設定，資料有效期限 60 秒。論壇與商品經 Eloquent 寫入並完成交易後更新各自的快取版本；批次 SQL 更新由 60 秒期限刷新。維護區塊顯示最近一則可公開的維護公告，處理完畢可由審核頁隱藏。精選商品暫依公開商品的瀏覽數排序，商品詳情與搜尋入口隨後續階段接入。

I2 開工讀數為 5 小時剩餘 35%（晚上 8:52 重設）、7 天剩餘 90%（11 月 20 日重設），上下文剩餘 49%。

## I3 論壇互動與搜尋

會員可在主題頁追蹤及取消追蹤，也可對主題或貼文送出反應和檢舉。版主在 `/admin/forum/reports` 處理檢舉，處理結果與理由會寫入審核紀錄。檢舉限每個會員一小時五次。

B2BMarket 的 `/member/notifications` 提供站內回覆通知。回覆提交後會通知主題作者與追蹤會員，略過回覆者並合併重複收件人。顯示時重新檢查版面、主題與回覆的可見性。部署 I3 時執行宿主 migrations，建立 Laravel 共用的通知表。

`/search` 支援公開論壇的標題、首篇和回覆文字比對。繁中可用部分字串查找。Portal 與論壇導覽都提供搜尋入口。搜尋目前涵蓋公開論壇內容。

I3 開工讀數為 5 小時剩餘 100%（凌晨 2:07 重設）、7 天剩餘 85%（11 月 20 日重設），上下文剩餘 39%。

## P1 插件 SDK（0.9.8）

插件程式仍透過可信任的 Composer／部署流程提供，再把 `ForumPlugin` 類別加到宿主 `config/forum.php` 的 `plugins`。建構函式與 `manifest()` 只提供中繼資料，禁止在建構時查資料庫或執行外部服務；資料庫 migrations、Blade views 由插件自己的 Laravel ServiceProvider 載入。這是可信任的 PHP 擴充機制，不能當成不可信任程式碼的沙箱。

### 路由與身分

實作 `RoutablePlugin::routes(): array`，回傳宣告式路由：

```php
public function routes(): array
{
    return [
        ['name' => 'catalog', 'path' => 'catalog', 'audience' => 'public',
            'methods' => ['GET'], 'action' => [ShopController::class, 'index']],
        ['name' => 'manage', 'path' => 'settings', 'audience' => 'member',
            'methods' => ['GET', 'POST'], 'permission' => 'manage',
            'action' => [ShopController::class, 'settings']],
        ['name' => 'review', 'path' => 'applications', 'audience' => 'admin',
            'methods' => ['GET', 'POST'], 'permission' => 'review',
            'action' => [ShopAdminController::class, 'applications']],
    ];
}
```

以插件 ID `acme/shop` 為例，三種路由分別位於：

- `/extensions/acme/shop/catalog`
- `/member/extensions/acme/shop/settings`
- `/admin/extensions/acme/shop/applications`

命名為 `forum.extensions.acme.shop.public.catalog`、`forum.extensions.acme.shop.member.manage`、`forum.extensions.acme.shop.admin.review`，或使用 `PluginRoutes::name('acme/shop', 'member', 'manage')` 取得名稱。

公開路由只接受 GET（Laravel 同時提供 HEAD）；私有路由接受 GET、POST、PUT、PATCH、DELETE，且必須宣告同一 audience 的權限。路徑可用 `catalog/{slug}`，不接受前導斜線、`..`、任意正規式或主站保留入口。只接受範例列出的路由欄位；不接受自訂 `middleware`、`where` 或 closure handler，避免誤以為安全政策已自動套用。每個插件最多 100 條路由。

核心每次請求都重新檢查插件版本、依賴、啟用狀態與路由定義，即使已執行 `route:cache` 也會檢查。停用或程式版本與安裝版本不符時，路由停止服務。私有路由套用宿主既有 member/admin middleware 與 active 身分，完成權限檢查後才執行模型綁定。

**資源所有權仍由插件控制器／Policy 檢查。** 例如修改店鋪時，使用目前會員的 `user_id` 查詢店鋪，而不是信任表單送來的所有人 ID。高成本寫入也須在控制器使用合適的 Laravel RateLimiter；交易與通知沿用宿主共用服務。禁止另建會員或管理員系統。

### 插件權限

實作 `PermissionPlugin::permissions(): array`：

```php
public function permissions(): array
{
    return [
        'manage' => ['label' => '管理本人店鋪', 'audience' => 'member'],
        'review' => ['label' => '審核店鋪申請', 'audience' => 'admin'],
    ];
}
```

每個插件最多 32 個權限；識別名稱可包含小寫英文字、數字、點與連字號，最長 80 字元。會員群組及管理員角色分開授權，預設拒絕。超級管理員可在插件管理的「設定插件權限」分配權限，變更會寫入共用審核紀錄；同時開啟的舊表單會被版本檢查拒絕。停用群組會停止該群組的私有插件權限。超級管理員可使用已啟用插件的 admin 權限，但不會因此取得會員身分。

### 前後台擴充位置

實作 `SurfacePlugin`（包含 `RoutablePlugin`），並在 `PluginManifest::hooks` 宣告要使用的 `ForumHook`：

- `PublicNavigation`：前台主導覽。
- `MemberNavigation`：登入會員導覽。
- `MemberDashboard`：會員中心資訊區塊。
- `ForumIndex`：論壇首頁資訊區塊。
- `PublicProfile`：已公開的會員個人頁。
- `AdminNavigation`：管理側欄。
- `AdminDashboard`：管理 Dashboard 資訊區塊。

原有 `ThreadSidebarPlugin` 與 `AdminNavigationPlugin` 仍保持相容。

```php
public function surfaces(PluginContext $context, array $settings): array
{
    return [[
        'label' => '我的店鋪',
        'text' => '管理店鋪資料與商品。',
        'route' => 'member.manage',
        'parameters' => [],
    ]];
}
```

插件應依 `$context->hook` 回傳對應內容。`PluginContext` 僅提供目前會員、管理員的 `ForumActor`，以及個人頁的 `profileUserId`；個人頁必須先通過宿主公開／active 檢查。公開掛載點只能連結本插件的 public 路由，會員與管理掛載點則分別檢查對應私有權限。每次最多採用 20 個項目，標籤最長 120、說明最長 2,000 字元。文字由 Blade 跳脫，不接受 raw HTML 或任意外部網址；完整頁面由插件自己的控制器與已註冊 Blade view 提供。

### 健康自檢

選用 `PluginHealthCheck::health(array $settings): array`，回傳 `status`（`pass`、`degraded`、`fail`、`unknown`）及最長 160 字元的 `detail`。檢查應唯讀，說明不得包含密鑰或個資。

```php
public function health(array $settings): array
{
    $ready = Schema::hasTable('seller_profiles');

    return [
        'status' => $ready ? 'pass' : 'fail',
        'detail' => $ready ? '店鋪資料表可用' : '店鋪資料表尚未建立',
    ];
}
```

執行 `php artisan forum:plugins:check` 收集全部已安裝插件，或加上 `--plugin=acme/shop`。自檢在子行程執行，每個插件上限 8 秒。Dashboard 讀取資料庫快照；設定／權限／版本變更，或結果超過兩小時，均不會沿用舊的正常狀態。未實作自檢的插件顯示未驗證。收集期間設定被變更時，會略過該次舊結果。Laravel Scheduler 已排每小時收集，部署者須另行啟用 Scheduler。

### 部署與停用

1. 部署可信任套件及 ServiceProvider，更新宿主 `forum.plugins`。
2. 執行 migrations，清除設定與路由快取，再按部署慣例重建 `route:cache`。
3. 超級管理員在 `/admin/plugins` 安裝插件、設定私有權限，再啟用。
4. 執行健康收集命令，確認前台、會員中心及後台操作與所有權。

停用保留設定與插件業務資料；升級保留設定並先停用，須重新確認權限與相容版本後啟用。移除安裝紀錄會移除該插件的權限及健康快照，但不會刪除插件自己的資料表。程式檔缺失或建構失敗時，後台提供未部署程式的停用／移除入口。此 SDK 不會從網頁下載或執行任意 ZIP 套件。

## S1 內附 Shop 插件（0.9.9）

宿主以 `App\Services\Shop\ShopPlugin` 提供第一個一方插件，ID 為 `b2bmarket/shop`，版本 1.0.0。它使用共用 users、admins、seller_profiles、listings、listing_images 與 forum_moderation_logs；不建立第二套會員或商品資料。核心套件與 workbench 不依賴宿主 Shop 類別，第三方插件仍依 P1 SDK 契約擴充。

正式版內附程式，預設未安裝、未啟用。超級管理員在 `/admin/plugins` 安裝，設定一般會員群組的 `manage` 權限、需要審核的管理員角色之 `review` 權限，再啟用。超級管理員可使用已啟用插件的管理入口。一般會員不會自動取得申請權限。

| 功能 | URL |
| --- | --- |
| 公開店鋪目錄 | `/extensions/b2bmarket/shop` |
| 公開店鋪 | `/extensions/b2bmarket/shop/shops/{slug}` |
| 商品展示 | `/extensions/b2bmarket/shop/shops/{slug}/items/{listing}` |
| 會員申請與維護 | `/member/extensions/b2bmarket/shop` |
| 管理員審核 | `/admin/extensions/b2bmarket/shop` |

會員只能維護自己的店鋪。首次申請、修改、退件後重送均為 pending，核准後 approved 才公開；管理員可退件 rejected、停權 suspended 或恢復停權店鋪。已停權會員店鋪及未公開／尚未到發布時間／已刪除／分類已停用的商品不提供公開展示。店鋪 slug 建立後固定，店鋪修改後重新審核；審核使用 revision 防止舊表單覆寫。

店鋪介紹沿用 Milkdown 所見即所得編輯器，保存 Markdown、以共用安全渲染器顯示。公司資料、Email、審核理由僅提供受權私有頁面。公開圖片每次檢查店鋪、商品與圖片歸屬，只提供 JPEG、PNG、WebP，使用 no-store 與 nosniff，停權立即停止提供圖片。

申請／修改每會員 5 次／10 分鐘、預覽 60 次／分鐘、審核每管理員 30 次／分鐘，沿用 `forum.rate_limit_store`（正式設定 Redis）。審核寫入共用管理紀錄；停用／移除插件安裝紀錄保留 seller_profiles 與商品資料。

執行 `php artisan forum:plugins:check --plugin=b2bmarket/shop` 可收集真實資料表健康快照。Shop 尚不含訂單、付款、獨立 Seller Forum 或第三方套件上傳安裝介面。

## D6 會員名牌與 HP／MP／EXP（0.9.11）

B2BMarket 宿主提供 `/admin/forum/member-cards` 管理頁。超級管理員維護顯示開關、三條配色、預設 HP／MP 上限、每級 EXP、主題／回覆加分與每日上限，並建立或編輯稱號牌與勳章；管理員可調整會員數值、發放與撤銷牌子。版主及一般會員沒有管理權限。所有變更寫入共用 moderation logs，數值與設定表單均檢查 revision。

資料沿用 users／admins，新增 forum_decorations、forum_member_decorations、forum_member_stats、forum_exp_events。稱號與勳章為裝飾，不改變身份、群組或任何操作權限。牌子類型建立後固定，可修改名稱、顏色、圖片、排序或停用；一位會員同時保留一個稱號，前台最多顯示八個有效牌子，可設定到期時間。圖片僅接受 PNG／WebP／GIF，最多 1 MB、512×256；儲存在私有磁碟，以受控圖片路由提供，禁用 SVG／HTML，回應附 nosniff、sandbox 及 no-store。

HP／MP 初始為 100／100，可個別調整，目前沒有自動回復或戰鬥消耗。EXP 預設主題 10、回覆 2、每日 50，每 100 EXP 升一級；計算依網站時區，後台可調整或關閉。僅在內容提交後公開、審核通過時獎勵，每 post_id 留一筆計分紀錄，編輯／重播事件不重複加分，交易回滾不計分。刪文不自動回收既得 EXP，管理員可附理由人工調整。每日上限採 user row lock 與日期索引保護。

文章側欄批次載入會員資料、群組、數值與牌子，不按每篇回覆各自查詢；GET 不建立數值紀錄。姓名／頭像／個人頁連結遵守既有公開個人頁選擇，私人資料使用會員編號，不顯示 Email、電話或私人簡介。本人資料頁、公開個人頁與文章共用卡片版型，手機版改為緊湊排列。核心 workbench 未綁定宿主資料時維持原本作者顯示，論壇核心不依賴 App 模型。

## 裝飾與橫幅插件（0.9.13）

0.9.17 正式 Docker 安裝版以唯讀 release 掛載 PHP 程式，FPM 使用 opcache.validate_timestamps=0，減少 Windows 掛載目錄的逐檔時間檢查。升級會切換至新的 release 目錄並重建 app 容器，載入新程式；手動更新已部署的 PHP 檔案後也須重新啟動 app。後台設定與插件狀態每次請求讀取資料庫，開發站保留原本 PHP 更新偵測。

0.9.16 優化內建 PNG 傳輸：保留 resources/community 原圖，以現有 GD 產生公告圖牌最多 500×170、勳章圖集 512×256、橫牌圖集 1024×384 的透明縮圖，供約 2 倍顯示密度使用。縮圖以來源內容雜湊及尺寸為鍵存於私有磁碟 forum-image-cache，先寫暫存檔再原子改名，重複請求不重做縮圖；缺少 GD 時回退原圖。所有勳章共用同一圖集網址，所有橫牌亦同，避免每種牌子重傳同一圖集。

內建圖片使用 RevalidatingImageResponse、ETag 與 private/no-cache/must-revalidate：瀏覽器可以存圖片，但每次使用都須重新驗證，未變更回傳 304。核心 PluginRouteMiddleware 只對公開路由的此種 PNG 檔案回應允許重新驗證；其他插件頁面與私有回應仍為 no-store。停用、移除或版本不相容時先拒絕請求，不能以舊 ETag 繞過。會員自訂上傳、未發布橫幅及敏感內容的快取規則不變。

0.9.14 增加通用 `BoardIcon` 視圖掛載點，清單每頁載入一次。橫幅插件內附原創「官方公告」圖牌，於版面管理將 `icon` 設為 `official-announcement` 即可在論壇首頁顯示 250×85 圖片及原文字連結；清空恢復原樣。圖片走插件公開唯讀路由，固定素材白名單，未知素材或停用插件時回傳 404。無新增資料表，不改變原版面權限。素材位於宿主 resources/community/official-announcement.png。

獎牌／會員橫牌與 HP／MP／EXP 由宿主一方插件 `b2bmarket/member-cards`（1.0.0）提供；論壇頁面二級橫幅由 `b2bmarket/secondary-banner`（1.0.0）提供。兩者與 Shop 一樣經可信任部署流程內附，超級管理員在 `/admin/plugins` 分別安裝、啟用、停用及移除安裝紀錄。新插件預設尚未安裝；停用或移除安裝紀錄不刪除牌子、發放、會員數值、EXP、圖片及風格草稿／發布資料。重新安裝並啟用後可繼續使用原資料。一般管理員須取得插件 `manage` 權限；牌子模板及成長規則仍限超級管理員。

核心新增 `ViewPlugin::view(ForumHook): ?string` 與 `PluginViews`，僅載入已啟用且版本相容的可信任插件 Blade view。掛載點為 `PageHeader`、`ThreadAuthor`、`AppearanceFields`、`AppearanceScript`；文章作者的 view 清單每頁取得一次。`AppearancePlugin` 提供風格預設值與驗證；已部署插件的預設值用於保留停用中的設定，欄位與驗證只在啟用且有權限時生效。這是可信任 PHP 擴充機制，不是任意 HTML 或不可信任程式的沙箱。

橫幅服務、版型、專用樣式及歷史 migration 移至宿主，保留原 migration 名稱，已安裝站點不會重建 forum_banner_images。既有管理／圖片網址為受插件狀態與權限保護的相容入口。停用會員卡插件停止新 EXP 計分，不回補停用期間貼文；停用橫幅插件立即停止圖片與上傳服務，保留已發布設定。

內附原創透明 PNG 圖集：8 款勳章（初心之星、熱心助人、優質創作、技術達人、交易信譽、活動紀念、元老會員、榮耀典藏）及 6 款會員橫牌（見習旅人、星光行者、翡翠守望、紫晶賢者、黃金領航、神話典藏）。後台素材選單提供即時預覽，不自動建立或發放正式會員牌子。固定白名單以 CSS sprite 顯示 14 個可選項，並非 14 個獨立 PNG。保留自訂上傳；內建素材與上傳擇一，拒絕任意路徑與類型不符的素材。

## 論壇二級橫幅與自訂獎牌（0.9.12）

二級橫幅是前台導覽下方的論壇頁面橫幅，不是會員資訊卡中的第二個稱號。管理員及超級管理員在 `/admin/forum/appearance` 上傳圖片、設定連結、替代文字、桌面／手機高度、完整顯示／填滿裁切及顯示範圍（論壇首頁、版面與文章／僅首頁／全部前台）。管理後台不顯示橫幅。預設關閉，沿用風格草稿、即時預覽與發布流程；舊版風格表單及快取仍可使用，不會清空已設定的橫幅。

橫幅素材使用 forum_banner_images，沿用共用 admins 並記錄上傳操作。只接受 JPG／PNG／WebP／GIF，最多 2 MB、2560×1024，存於私有磁碟。未發布、已替換或停用的圖片不對訪客提供；管理員可預覽素材。沙箱中的草稿預覽採內嵌安全圖片資料，避免依賴 iframe 的登入 Cookie。公開圖片使用受控 UUID 路由並附 nosniff、sandbox 與 no-store，不使用任意外部圖片來源。

自訂獎牌與稱號仍在 `/admin/forum/member-cards` 管理，新增顯示寬高與即時圖片／文字／配色預覽。圖片顯示寬度 12–256、高度 12–128 px，超出會員欄寬度會自動縮小；上傳限制仍為 PNG／WebP／GIF、1 MB、512×256。新獎牌預設 48×48，稱號 160×40；原有資料新增欄位保留舊版 120×60 範圍。舊表單未帶尺寸時保留現有值，並沿用既有權限、發放、期限、撤銷與審核紀錄，不改動 HP／MP／EXP。
