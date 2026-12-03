# 插件設定與開發

主要入口：[前後台串接手冊與三欄配置提案](../forum-integration-manual.md)。手冊列出確切 hook、用途、audience、路由名稱與既有 Shop 範例；不要直接使用尚未實作的 slot。

已實作的 [版面 2／3／4／5 格排列與圖牌](board-grid.md) 是版面卡片設定，與上述全頁三欄提案分開。

| 資料 | 唯一來源 |
| --- | --- |
| 核心 API／開發站與歷史 | [Forum Core README](../../src/packages/forum-core/README.md) |
| 掛載名稱 | [ForumHook enum](../../src/packages/forum-core/src/Plugins/ForumHook.php) |
| 路由合約與生成規則 | [PluginRoutes](../../src/packages/forum-core/src/Plugins/PluginRoutes.php) |
| 參考插件 | [ShopPlugin](../../src/app/Services/Shop/ShopPlugin.php) |
| 會員名牌與狀態 | [MemberCardsPlugin](../../src/app/Services/Community/MemberCardsPlugin.php) |
| 二級橫幅／版面圖片 | [SecondaryBannerPlugin](../../src/app/Services/Community/SecondaryBannerPlugin.php) |
| 套件級範例 | [版規插件](../../src/packages/forum-board-rules) |
| 整合測試 | [ForumPluginSdkTest](../../src/tests/Feature/ForumPluginSdkTest.php)、[ShopPluginTest](../../src/tests/Feature/ShopPluginTest.php) |

插件是部署程式碼，透過宿主註冊後再由後台管理啟停與權限；不是上傳任意 PHP 的入口。不另外建立會員資料庫，資源操作仍需所有權政策。前台卡片、後台設定與實際 API 要各自驗證 audience／permission。

協作系統可協助撰寫/驗證插件；拼圖式配置器的方向是組合已核准的區塊，不代表現在支援拖放產生任意功能。
