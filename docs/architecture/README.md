# 架構與資料夾導覽

## 程式責任

| 路徑 | 責任 |
| --- | --- |
| `src/app/Models` | 宿主共用身分、Marketplace 及個人資料模型 |
| `src/app/Services/Forum` | 宿主論壇通知、健康、版本及安裝整合 |
| `src/app/Services/Portal` | Portal 資料與快取 |
| `src/app/Services/Shop` | Shop 插件與店鋪服務 |
| `src/app/Services/Community` | 會員名牌、勳章、狀態與二級橫幅插件 |
| `src/packages/forum-core/src` | 論壇模型、權限、發文／審核、搜尋與插件 SDK |
| `src/packages/forum-core/database/migrations` | 核心 forum_* schema |
| `src/database/migrations` | 宿主與宿主插件 schema |
| `src/packages/forum-core/resources` | 核心 Blade、編輯器原始碼 |
| `src/resources/views` | 宿主 Portal、會員／管理員、店鋪與社群畫面 |
| `src/tests/Feature` | 宿主整合、權限與所有權測試 |
| `src/packages/forum-core/workbench` | 隔離開發測試站、SQLite 與示範身分 |

Laravel 宿主載入核心套件，身分與資料服務共用。公告、更新與論壇主題使用同一份 forum_threads；Portal 引用既有來源與快取，不建立第二份 CMS 內容。

## 入口與身分

| 入口 | 用途 |
| --- | --- |
| `/` | 宿主 Portal；獨立論壇發行模式可能使用不同首頁入口 |
| `/forum` | 論壇分類／版面首頁 |
| `/announcements`、`/updates` | 公告與更新 |
| `/member/dashboard`、`/member/profile` | 會員中心與個人資料 |
| `/members/{uuid}` | 主動公開且啟用帳號的公開個人頁 |
| `/admin/dashboard`、`/admin/profile` | 管理員主控頁與個人資料 |
| `/admin/forum`、`/admin/plugins` | 論壇審核與插件管理 |

會員使用 web guard，管理員使用 admin guard。兩者共用應用程式但不是同一登入 Session 身分；只有管理員登入不等於取得會員資源所有權。所有私人路由需後端授權，公開畫面隱藏按鈕不構成保護。

## 開發／安裝環境分開

- 宿主 Compose 預設開發入口 `127.0.0.1:8013`，PostgreSQL／Redis 不對主機開放埠號。
- Workbench 是 `127.0.0.1:8014/forum`，有示範身分，不可公開。
- MSI／ZIP 預設 `127.0.0.1:8015`；安裝後設定與資料卷不屬於 Git 原始碼。
- 已安裝發行環境與開發目錄可以不是同一路徑；修改開發程式不代表已部署。正式環境停用時間戳檢查的 OPcache 需按升級流程重建/重啟應用容器。

插件細節見 [串接手冊](../forum-integration-manual.md)。三欄與拼圖系統尚未實作，現有個人狀態卡尚未組成首頁完整狀態欄。
