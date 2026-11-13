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
