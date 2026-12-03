# Forum 前後台串接手冊與三欄配置設計

日期：2026-12-02。對應目前 `b2bmarket/forum-core` 開發版與既有插件 API 0.1。

本手冊的「既有」介面以目前程式碼為準；「提案」尚未實作，不能直接註冊使用。操作者的 `1u/4` 為未完成輸入，不代表任何欄寬比例；欄寬、手機順序與視覺樣式保留待補充。

2026-12-04 補充：版面卡片每列 2／3／4／5 格與圖牌已實作，操作與接口名稱見 [版面排列與圖牌](plugins/board-grid.md)。這不代表下文全頁左／中／右 slot 已實作。

## 1. 串接名稱與用途登錄

插件識別碼為 `vendor/plugin-name`，例如 `b2bmarket/shop`。掛載名稱是 `ForumHook` 的 value，不是路由名稱，也不是權限名稱。插件 manifest 必須宣告對應 enum，停用插件不應繼續提供功能。

| 掛載名稱（既有） | enum 名稱 | 用途／位置 | 處理器 |
| --- | --- | --- | --- |
| `site.navigation` | PublicNavigation | 前台共用導覽，例如店鋪目錄 | PluginSurfaces |
| `member.navigation` | MemberNavigation | 登入會員的導覽，例如我的店鋪 | PluginSurfaces |
| `member.dashboard.widgets` | MemberDashboard | 會員中心內容區塊 | PluginSurfaces |
| `forum.index.widgets` | ForumIndex | 論壇首頁插件區塊 | PluginSurfaces |
| `member.profile.widgets` | PublicProfile | 公開個人頁相關區塊 | PluginSurfaces |
| `admin.dashboard.widgets` | AdminDashboard | 管理員主控頁統計/功能卡片 | PluginSurfaces |
| `forum.admin.navigation` | AdminNavigation | 後台左側導覽插件入口 | PluginSurfaces |
| `forum.thread.sidebar` | ThreadSidebar | 主題側欄擴充，沿用原有專用合約 | ThreadSidebarPlugin |
| `site.header.content` | PageHeader | 前台頁首內容，例如二級橫幅 | PluginViews |
| `forum.thread.author` | ThreadAuthor | 發文者資訊，例如勳章、橫牌與 HP/MP/EXP | PluginViews |
| `forum.board.icon` | BoardIcon | 版面圖片與圖示 | PluginViews |
| `forum.appearance.fields` | AppearanceFields | 後台風格編輯器的插件設定欄位 | PluginViews／AppearancePlugin |
| `forum.appearance.script` | AppearanceScript | 部署插件提供的風格編輯器腳本 | PluginViews／AppearancePlugin |

「script」掛載點只供受信任、經部署的插件使用，不代表管理員可貼上任意 JavaScript，也不授權執行使用者提供的程式碼。網站可見頁面不顯示上述技術鍵名；管理預覽可顯示鍵名、用途與狀態，方便配置。

相關程式碼：

- [ForumHook](../src/packages/forum-core/src/Plugins/ForumHook.php)：名稱唯一來源。
- [PluginSurfaces](../src/packages/forum-core/src/Plugins/PluginSurfaces.php)：卡片/導覽與 audience、route、permission 核對。
- [PluginRoutes](../src/packages/forum-core/src/Plugins/PluginRoutes.php)：URL 與路由名稱生成。
- [PluginViews](../src/packages/forum-core/src/Plugins/PluginViews.php)：部署插件 Blade 掛載；不同於自動完成資源授權。
- [ForumAppearance](../src/packages/forum-core/src/ForumAppearance.php)：既有草稿/發布、revision 與審核紀錄模式。

## 2. 前台、會員與管理端路由對照

PluginRoutes 產生的名稱：

```text
forum.extensions.{vendor}.{plugin}.{audience}.{route-name}
```

| audience | URI 模式 | 用途與限制 |
| --- | --- | --- |
| public | `/extensions/{vendor}/{plugin}/{path}` | 公開入口；插件路由合約只接受 GET，不宣告 private permission |
| member | `/member/extensions/{vendor}/{plugin}/{path}` | 會員功能；必須宣告 member permission，Controller 再驗證資源所有權 |
| admin | `/admin/extensions/{vendor}/{plugin}/{path}` | 管理功能；必須宣告 admin permission，不取得會員身分或會員資源所有權 |

URI 最後的 `{path}` 可以為空。surfaces() 裡使用 `public.index`、`member.manage` 等定義鍵，不填 URL，也不填完整 Laravel route name。

以既有 Shop 為例：

| 串接名稱 | 實際 URL | Laravel route name | 用途 |
| --- | --- | --- | --- |
| `public.index` | `/extensions/b2bmarket/shop` | `forum.extensions.b2bmarket.shop.public.index` | 公開店鋪目錄 |
| `member.manage` | `/member/extensions/b2bmarket/shop` | `forum.extensions.b2bmarket.shop.member.manage` | 申請與管理本人店鋪 |
| `admin.review` | `/admin/extensions/b2bmarket/shop` | `forum.extensions.b2bmarket.shop.admin.review` | 店鋪審核列表 |

Shop 權限局部鍵 `manage` 的 audience 為 member，`review` 的 audience 為 admin；它們由 `PluginAccess` 在 `b2bmarket/shop` 命名空間內判定。不能將顯示條件當作真正的後端授權。

## 3. 既有插件開發範例

下列片段摘取現有 Shop 的串接方式，僅說明方法內回傳值；不是可單獨安裝的完整插件：

```php
// manifest()：先宣告將使用的掛載點。
return new PluginManifest(
    self::ID,
    '1.0.0',
    '^0.1',
    [ForumHook::PublicNavigation, ForumHook::AdminNavigation],
);
```

```php
// surfaces(PluginContext $context, array $settings)：按掛載點提供入口。
return match ($context->hook) {
    ForumHook::PublicNavigation => [
        ['label' => '店鋪目錄', 'route' => 'public.index'],
    ],
    ForumHook::AdminNavigation => [
        ['label' => '店鋪審核', 'route' => 'admin.review'],
    ],
    default => [],
};
```

完整可參考 [ShopPlugin](../src/app/Services/Shop/ShopPlugin.php)，包含 permissions()、routes()、surfaces() 與 health()。一般步驟：

1. 以受控部署方式放入插件程式並實作既有 ForumPlugin/SurfacePlugin 等合約；不經後台上傳任意 PHP。
2. 在宿主 `forum.plugins` 註冊類別，確認 plugin id、版本與 API 相容性。
3. 由超級管理員在既有插件管理入口安裝/設定/啟用，於插件權限頁分配角色或群組權限。
4. 確認前台入口、會員入口與管理入口各自使用正確 audience；測試直接 URL 存取，而非只看按鈕顯示。
5. 針對本人/他人資源、停用插件、停權帳號、未登入、無權限及過期表單驗證拒絕行為。

## 4. 左／中／右三欄串接提案

前台顯示與後台操作介面共用名稱規則，但配置資料分開，不讓後台工具出現在公開頁面。

```text
前台：左側區域          中間主要內容            右側區域
      版面導覽          版面／文章／列表        公告／公開插件卡片

後台：左側管理導覽      目前功能的操作內容      預覽／欄位說明／檢查結果
```

以上是區域責任，不是已核定的內容、欄寬或排序。主題發文者資訊卡與頁面側欄分開，既有 ThreadAuthor 不直接改成全站左側欄。

| 提案 slot 名稱 | 用途 | 預計可放內容 | 狀態 |
| --- | --- | --- | --- |
| `forum.layout.left` | 前台左側區域 | 公開版面導覽、登入後個人捷徑 | 未實作 |
| `forum.layout.center` | 前台主要內容區域 | 核心版面/文章與核准的插件區塊 | 未實作；核心內容不可被插件隱藏 |
| `forum.layout.right` | 前台右側區域 | 公告、公開統計、公開插件卡片 | 未實作 |
| `admin.layout.left` | 後台左側區域 | 保留既有 AdminNavigation 的管理入口 | 未實作的配置名稱；既有導覽本身已存在 |
| `admin.layout.center` | 後台操作區域 | 表單、表格、審核及儀表板 | 未實作的配置名稱 |
| `admin.layout.right` | 後台輔助區域 | 預覽、說明、儲存狀態 | 未實作 |

這些 slot 不是現在的 ForumHook enum。實作前需定義 widget 合約、版本相容性與 migration plan，不能把字串直接傳入現有 PluginSurfaces::items()，也不能宣稱已支援三欄拖放。

## 5. 後台控制與前台讀取提案

配置模型建議每個 placement 使用下列具名欄位：

| 名稱 | 用途／限制 |
| --- | --- |
| `placement_id` | 穩定 UUID，用於排序、編輯與審核追蹤 |
| `plugin_id` | 已安裝/啟用的插件識別碼，不是任意 PHP 類別 |
| `widget_id` | 插件部署時宣告的區塊鍵，不接受後台任意 Blade 路徑 |
| `slot` | 上表六個提案名稱的 allowlist |
| `scope` | forum index/board/thread/member/admin 等已定義頁面範圍 |
| `sort_order`, `enabled` | 顯示順序與啟用狀態 |
| `audience` | public/member/admin；不能以後台設定擴大插件原本的權限 |
| `settings` | 依 widget 的型別與 allowlist 驗證；禁止 raw PHP、JS、SQL |

建議在既有 `forum_settings` 中使用獨立 `layout` key，沿用 draft/published/revision 模式，不另建 CMS 或身分系統。不能直接把任意 layout JSON 塞入現有 appearance：ForumAppearance 目前會以預設鍵清單過濾，尚不接受此配置。

擬議流程：

```text
後台配置 → backend authorization → 設定/掛載相容性校驗
    → 儲存草稿（revision）→ 有權限的預覽 → 發布並寫 moderation log
    → 交易提交後失效 layout cache → 前台只讀 published 配置
    → 每次渲染再查插件狀態、身分與資源權限 → 輸出區塊
```

擬議管理入口 `/admin/forum/layout` 與 `forum.admin.layout.*` 尚未建立。設定權限可先沿用 admin/super_admin 的風格管理政策；具體權限鍵需在實作前確認，不把不存在的 permission 當成已可設定。

快取只共用公開配置與 placement 清單。個人資料、待審核數與私有 HTML 不放進公開快取；插件停用/權限撤回必須於渲染及目標 Controller 再檢查。發布衝突拒絕舊 revision，禁止覆蓋別位管理員的修改。

## 6. 串接手冊的後續維護規則

每新增一個接口，同步更新本手冊的「名稱、用途、實作檔案、版本/狀態、audience、權限、輸入輸出、設定入口、驗證案例」。改名需提供舊名稱相容或明確升級說明，不能只改畫面名稱。

三欄實作前必須驗收：草稿不外洩、未登入/無權限/不同所有者直接 URL 被拒、跨 audience placement 被拒、插件停用立即不渲染、惡意設定/XSS 被拒、手機主要內容順序、發布 revision 衝突、快取不混用不同身分。欄寬與手機排列待操作者補充後再定版。

本次只建立手冊與串接設計，不新增上述 slot、route、widget 合約、資料欄位或前台版型。
